<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_flexbook;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use mod_flexbook\privacy\provider;
use mod_flexbook\tests\fixtures\flexbook_fixture;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests for the privacy provider's export and erasure.
 *
 * Both halves failed quietly: the subject access request came back without any of the learner's
 * answers, and the erasure removed the rows while leaving the files those rows were the only handle
 * on. Neither shows up in core's privacy compliance test, which checks declarations rather than
 * behaviour.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\privacy\provider
 * @covers     \mod_flexbook\util::delete_user_data_for_cm
 */
final class privacy_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity under test. */
    private $flexbook;

    /** @var \stdClass The learner whose data is exported and erased. */
    private $learner;

    /** @var \stdClass A second learner, whose data must survive throughout. */
    private $bystander;

    /**
     * One activity and two learners, each with a completion row, a log row and an attachment.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The writer is static: a test that set up the real writer would leave it to the next one.
        writer::reset();

        $this->flexbook = $this->create_flexbook();
        $this->learner = $this->getDataGenerator()->create_user();
        $this->bystander = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->flexbook->courseid, 'student');
        $this->getDataGenerator()->enrol_user($this->bystander->id, $this->flexbook->courseid, 'student');
    }

    /**
     * Give a learner a completion row, a log row and one file attached to that log row.
     *
     * @param \stdClass $user The learner.
     * @param string $answer The text stored on the log row, used to recognise it later.
     * @return \stdClass The log record, carrying the completion id.
     */
    private function seed_learner(\stdClass $user, string $answer): \stdClass {
        global $DB;

        $item = $this->create_item($this->flexbook);
        $progress = util::get_or_create_progress($this->flexbook->cmid, $user->id, $this->flexbook->courseid);
        $log = (object) [
            'userid' => $user->id,
            'cmid' => $this->flexbook->cmid,
            'annotationid' => $item->id,
            'completionid' => $progress->id,
            'text1' => $answer,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $log->id = $DB->insert_record('flexbook_log', $log);

        get_file_storage()->create_file_from_string([
            'contextid' => $this->flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'attachments',
            'itemid' => $log->id,
            'filepath' => '/',
            'filename' => 'submission.txt',
        ], $answer);

        $log->completionrecordid = $progress->id;
        return $log;
    }

    /**
     * Count the files a learner's log row owns.
     *
     * @param int $logid The flexbook_log row id.
     * @return int The number of files in the attachments area.
     */
    private function attachment_count($logid): int {
        return count(get_file_storage()->get_area_files(
            $this->flexbook->contextid,
            'mod_flexbook',
            'attachments',
            $logid,
            'id',
            false
        ));
    }

    /**
     * The subject access request carries the learner's log rows, not just their completion.
     *
     * @return void
     */
    public function test_export_includes_the_log_rows(): void {
        $log = $this->seed_learner($this->learner, 'the answer I gave');
        $this->setUser($this->learner);

        $context = \context_module::instance($this->flexbook->cmid);
        provider::export_user_data(new approved_contextlist(
            $this->learner,
            'mod_flexbook',
            [$context->id]
        ));

        $writer = writer::with_context($context);
        // The control: the completion half already worked, so its presence shows the export ran at
        // all and the log assertion below is about the log join specifically.
        $this->assertNotEmpty($writer->get_data(['completion']));

        $exported = $writer->get_data(['log']);
        $this->assertNotEmpty($exported, 'The export carried no log rows.');
        $rows = (array) $exported->log;
        $this->assertCount(1, $rows);
        $this->assertEquals($log->id, reset($rows)->itemid);
        $this->assertSame('the answer I gave', reset($rows)->data['text1']);
    }

    /**
     * The export carries the learner's files and points the exported text at them.
     *
     * The bystander's file under the same area is the control that the export is per log row.
     *
     * @return void
     */
    public function test_export_includes_the_log_files_and_rewrites_their_links(): void {
        global $DB;
        $log = $this->seed_learner($this->learner, 'mine');
        $theirs = $this->seed_learner($this->bystander, 'theirs');
        $DB->set_field('flexbook_log', 'text1', '<img src="@@PLUGINFILE@@/drawing.png">', ['id' => $log->id]);
        get_file_storage()->create_file_from_string([
            'contextid' => $this->flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'text1',
            'itemid' => $log->id,
            'filepath' => '/',
            'filename' => 'drawing.png',
        ], 'png');
        $this->setUser($this->learner);

        $context = \context_module::instance($this->flexbook->cmid);
        provider::export_user_data(new approved_contextlist($this->learner, 'mod_flexbook', [$context->id]));
        $writer = writer::with_context($context);

        $this->assertArrayHasKey('submission.txt', $writer->get_files(['log', 'answer_' . $log->id, 'attachments']));
        $this->assertArrayHasKey('drawing.png', $writer->get_files(['log', 'answer_' . $log->id, 'text1']));
        $this->assertEmpty($writer->get_files(['log', 'answer_' . $theirs->id, 'attachments']), 'the bystander\'s file stays');

        $rows = (array) $writer->get_data(['log'])->log;
        $text = reset($rows)->data['text1'];
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $text);
        $this->assertStringContainsString('drawing.png', $text);
    }

    /**
     * The rewritten link points into the folder the file was exported to.
     *
     * The test writer ignores the subcontext of a rewrite, so this goes through the real writer and
     * reads the exported files back: the link must be the path the file was written to.
     *
     * @return void
     */
    public function test_rewritten_log_links_name_the_exported_folder(): void {
        global $DB;
        $log = $this->seed_learner($this->learner, 'mine');
        $DB->set_field('flexbook_log', 'text1', '<img src="@@PLUGINFILE@@/drawing.png">', ['id' => $log->id]);
        get_file_storage()->create_file_from_string([
            'contextid' => $this->flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'text1',
            'itemid' => $log->id,
            'filepath' => '/',
            'filename' => 'drawing.png',
        ], 'png');
        $this->setUser($this->learner);

        writer::reset();
        writer::setup_real_writer_instance();
        $context = \context_module::instance($this->flexbook->cmid);
        provider::export_user_data(new approved_contextlist($this->learner, 'mod_flexbook', [$context->id]));
        $realwriter = writer::with_context($context);
        $property = new \ReflectionProperty($realwriter, 'files');
        $property->setAccessible(true);
        $files = $property->getValue($realwriter);

        $exported = array_filter(array_keys($files), fn($path) => str_ends_with($path, '/drawing.png'));
        $this->assertCount(1, $exported, 'control: the file was exported');
        $exportedfile = reset($exported);
        $this->assertStringContainsString("/log/answer_{$log->id}/text1/", $exportedfile);

        $datafile = array_values(array_filter(array_keys($files), fn($path) => str_ends_with($path, '/log/data.json')));
        $this->assertCount(1, $datafile);
        $data = json_decode(file_get_contents($files[$datafile[0]]));
        $text = reset($data->log)->data->text1;
        // The link is the exported file's own path, folder for folder.
        $this->assertStringContainsString('src="' . $exportedfile . '"', $text);
    }

    /**
     * Erasing a learner takes their uploaded files with the rows.
     *
     * @return void
     */
    public function test_erasure_removes_the_files_too(): void {
        global $DB;

        $mine = $this->seed_learner($this->learner, 'mine');
        $theirs = $this->seed_learner($this->bystander, 'theirs');

        // The precondition: both files exist before anything is erased.
        $this->assertSame(1, $this->attachment_count($mine->id));
        $this->assertSame(1, $this->attachment_count($theirs->id));

        $context = \context_module::instance($this->flexbook->cmid);
        provider::delete_data_for_user(new approved_contextlist(
            $this->learner,
            'mod_flexbook',
            [$context->id]
        ));

        $this->assertFalse($DB->record_exists('flexbook_log', ['id' => $mine->id]));
        $this->assertSame(0, $this->attachment_count($mine->id), 'The erased learner kept their file.');

        // The control: the bystander is untouched, so the erasure targeted a user rather than the
        // whole activity.
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $theirs->id]));
        $this->assertSame(1, $this->attachment_count($theirs->id));
    }

    /**
     * The same for the bulk paths the privacy subsystem uses to clear a whole activity.
     *
     * @return void
     */
    public function test_erasing_the_whole_context_removes_every_file(): void {
        global $DB;

        $mine = $this->seed_learner($this->learner, 'mine');
        $theirs = $this->seed_learner($this->bystander, 'theirs');

        provider::delete_data_for_all_users_in_context(\context_module::instance($this->flexbook->cmid));

        $this->assertSame(0, $DB->count_records('flexbook_log', ['cmid' => $this->flexbook->cmid]));
        $this->assertSame(0, $this->attachment_count($mine->id));
        $this->assertSame(0, $this->attachment_count($theirs->id));
    }

    /**
     * The plugin counts as compliant: it implements the metadata provider and a data provider.
     *
     * Core's own compliance test sweeps every component but is not in the plugin's testsuite, which
     * is all moodle-plugin-ci runs, so the check is repeated here
     * ({@see \core_privacy\manager::component_is_compliant()}).
     *
     * @return void
     */
    public function test_the_component_is_compliant(): void {
        $this->assertTrue((new \core_privacy\manager())->component_is_compliant('mod_flexbook'));
    }

    /**
     * The export is of the request's subject, whoever runs it.
     *
     * Neither the privacy manager nor tool_dataprivacy's task switches $USER to the subject, so an
     * export that read $USER would hand an administrator's own data, or the data of the user who
     * happens to run the task, to the person who asked. Every other export test here runs as the
     * subject and cannot tell the two apart. Here the export runs as the bystander, who holds a
     * completion row, a log row and a file of their own in the same activity: the control that the
     * wrong user's data was there to be exported.
     *
     * @return void
     */
    public function test_export_is_of_the_subject_when_another_user_runs_it(): void {
        global $DB;
        $mine = $this->seed_learner($this->learner, 'mine');
        $theirs = $this->seed_learner($this->bystander, 'theirs');
        $this->setUser($this->bystander);

        // The control: the runner has data of their own in this activity.
        $this->assertSame(1, $DB->count_records('flexbook_log', ['userid' => $this->bystander->id]));
        $this->assertSame(1, $DB->count_records('flexbook_completion', ['userid' => $this->bystander->id]));

        $context = \context_module::instance($this->flexbook->cmid);
        provider::export_user_data(new approved_contextlist($this->learner, 'mod_flexbook', [$context->id]));
        $writer = writer::with_context($context);

        $logs = array_values((array) $writer->get_data(['log'])->log);
        $this->assertCount(1, $logs);
        $this->assertSame((int) $mine->id, (int) $logs[0]->itemid);
        $this->assertSame((int) $this->learner->id, (int) $logs[0]->data['userid']);
        $this->assertSame('mine', $logs[0]->data['text1']);

        $completions = array_values((array) $writer->get_data(['completion'])->completion);
        $this->assertCount(1, $completions);
        $this->assertSame((int) $this->learner->id, (int) $completions[0]->data['userid']);

        $this->assertArrayHasKey('submission.txt', $writer->get_files(['log', 'answer_' . $mine->id, 'attachments']));
        $this->assertEmpty($writer->get_files(['log', 'answer_' . $theirs->id, 'attachments']));
    }
}

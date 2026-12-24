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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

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
 */
#[CoversClass(\mod_flexbook\privacy\provider::class)]
#[CoversMethod(\mod_flexbook\util::class, 'delete_user_data_for_cm')]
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
     * Put a file in every area an author writes, each record naming the author as its uploader.
     *
     * The interaction areas are keyed by the item id, the activity's by its instance id, as the
     * editors store them; the itemid does not decide anything the tests below assert.
     *
     * @param \stdClass $author The teacher who uploads the files.
     * @return array Area name => itemid, one entry per file created.
     */
    private function seed_authored_files(\stdClass $author): array {
        $item = $this->create_item($this->flexbook);
        $areas = array_fill_keys(array_merge(util::ITEM_FILEAREAS, ['public']), (int) $item->id)
            + array_fill_keys(['intro', 'endscreentext', 'posterimage'], (int) $this->flexbook->id);
        foreach ($areas as $area => $itemid) {
            get_file_storage()->create_file_from_string([
                'contextid' => $this->flexbook->contextid,
                'component' => 'mod_flexbook',
                'filearea' => $area,
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => 'image.png',
                'userid' => $author->id,
            ], 'png');
        }
        return $areas;
    }

    /**
     * The areas from {@see seed_authored_files()} that still hold their file.
     *
     * @param array $areas Area name => itemid.
     * @return array The names of the areas whose file survives.
     */
    private function surviving_authored_areas(array $areas): array {
        $fs = get_file_storage();
        return array_keys(array_filter(
            $areas,
            fn($itemid, $area) => $fs->file_exists($this->flexbook->contextid, 'mod_flexbook', $area, $itemid, '/', 'image.png'),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /**
     * An author's uploads are course content: they put the author in no context and on no user list.
     *
     * Core's precedent ({@see provider} says which modules): the uploader's userid on a file record
     * does not make the file the uploader's personal data. The learner in the same activity is the
     * control that the queries ran and do find the people this plugin holds data on.
     *
     * @return void
     */
    public function test_authored_files_give_the_author_no_context(): void {
        $this->seed_learner($this->learner, 'mine');
        $author = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($author->id, $this->flexbook->courseid, 'editingteacher');
        $areas = $this->seed_authored_files($author);
        $context = \context_module::instance($this->flexbook->cmid);

        // The precondition: every authored file exists and names the author as its uploader.
        $this->assertSame(array_keys($areas), $this->surviving_authored_areas($areas));
        foreach ($areas as $area => $itemid) {
            $file = get_file_storage()->get_file($context->id, 'mod_flexbook', $area, $itemid, '/', 'image.png');
            $this->assertSame((int) $author->id, (int) $file->get_userid(), $area);
        }

        $this->assertEquals([$context->id], provider::get_contexts_for_userid($this->learner->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid($author->id)->get_contextids());

        $userlist = new \core_privacy\local\request\userlist($context, 'mod_flexbook');
        provider::get_users_in_context($userlist);
        $this->assertContains((int) $this->learner->id, array_map('intval', $userlist->get_userids()));
        $this->assertNotContains((int) $author->id, array_map('intval', $userlist->get_userids()));

        // No core_files link: the learners' files are this plugin's own areas, exported and deleted here.
        $links = array_map(
            fn($item) => $item->get_name(),
            provider::get_metadata(new \core_privacy\local\metadata\collection('mod_flexbook'))->get_collection()
        );
        $this->assertContains('core_grades', $links, 'control: the subsystem links are read');
        $this->assertNotContains('core_files', $links);
    }

    /**
     * No erasure path takes an author's uploads, while the same calls do take a learner's files.
     *
     * The author is erased by both per-user paths, as the privacy subsystem would if a request named
     * them anyway, and then the whole context is cleared: the learner's attachment going is the
     * control that the last call ran.
     *
     * @return void
     */
    public function test_erasure_leaves_authored_files_in_place(): void {
        $mine = $this->seed_learner($this->learner, 'mine');
        $author = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($author->id, $this->flexbook->courseid, 'editingteacher');
        $areas = $this->seed_authored_files($author);
        $context = \context_module::instance($this->flexbook->cmid);
        $this->assertSame(array_keys($areas), $this->surviving_authored_areas($areas));

        provider::delete_data_for_user(new approved_contextlist($author, 'mod_flexbook', [$context->id]));
        $this->assertSame(array_keys($areas), $this->surviving_authored_areas($areas));

        provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            $context,
            'mod_flexbook',
            [$author->id]
        ));
        $this->assertSame(array_keys($areas), $this->surviving_authored_areas($areas));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $this->attachment_count($mine->id), 'control: the context was cleared');
        $this->assertSame(array_keys($areas), $this->surviving_authored_areas($areas));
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

    /**
     * A time the learner never reached is absent from the export, not dated 1 January 1970.
     *
     * @return void
     */
    public function test_export_leaves_out_the_times_never_reached(): void {
        global $DB;
        $progress = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        $context = \context_module::instance($this->flexbook->cmid);
        $export = function () use ($context): array {
            writer::reset();
            provider::export_user_data(new approved_contextlist($this->learner, 'mod_flexbook', [$context->id]));
            $rows = (array) writer::with_context($context)->get_data(['completion'])->completion;
            return (array) reset($rows)->data;
        };

        $data = $export();
        $this->assertArrayHasKey('timecreated', $data, 'the control: the row was exported');
        $this->assertArrayNotHasKey('timecompleted', $data);
        $this->assertArrayNotHasKey('timeended', $data);

        $DB->update_record('flexbook_completion', (object) [
            'id' => $progress->id,
            'timecompleted' => 1700000000,
            'timeended' => 1700000001,
        ]);
        $data = $export();
        $this->assertSame(\core_privacy\local\request\transform::datetime(1700000000), $data['timecompleted']);
        $this->assertSame(\core_privacy\local\request\transform::datetime(1700000001), $data['timeended']);
    }

    /**
     * The capability that opens the report, with its names, identity fields and answers, warns about personal data.
     *
     * @return void
     */
    public function test_the_report_capability_declares_the_personal_data_risk(): void {
        global $CFG;
        require_once($CFG->libdir . '/accesslib.php');
        $capabilities = load_capability_def('mod_flexbook');
        $this->assertSame(RISK_PERSONAL, $capabilities['mod/flexbook:viewreport']['riskbitmask'] & RISK_PERSONAL);
        $this->assertSame(RISK_XSS, $capabilities['mod/flexbook:viewreport']['riskbitmask'] & RISK_XSS);
    }
}

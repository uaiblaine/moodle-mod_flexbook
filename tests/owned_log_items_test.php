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

use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once(__DIR__ . '/fixtures/ownedlog_contenttype.php');

/**
 * The module's generic log writes leave alone the rows of a content type that keeps its own records there.
 *
 * The fixture type fbtestfixture_ownedlog declares $ownslog; richtext, which does not, is the control
 * throughout. The completion itself is still saved for both.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'save_log')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'upload_recording')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'delete_own_completion_data')]
final class owned_log_items_test extends \advanced_testcase {
    /**
     * An activity with one fixture item and one richtext item, plus a learner.
     *
     * @return array [instance, owned item, richtext item, student]
     */
    private function setup_activity(): array {
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled() . ',ivplugin_richtext,fbtestfixture_ownedlog',
            'mod_flexbook'
        );

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $generator->create_instance(['course' => $course->id, 'grade' => 100]);

        $owned = $generator->create_item($instance, ['type' => 'testownedlog', 'xp' => 10]);
        $plain = $generator->create_item($instance, ['type' => 'richtext', 'xp' => 10]);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        return [$instance, $owned, $plain, $student];
    }

    /**
     * Save a completion the way the save_progress web service does, with details for the log row.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @param \stdClass $item The interaction.
     * @param bool $markdone Mark done or un-mark.
     * @return \stdClass
     */
    private function client_save(\stdClass $instance, int $userid, \stdClass $item, bool $markdone): \stdClass {
        return util::save_progress(
            $instance->cmid,
            $userid,
            json_encode([(string) $item->id]),
            json_encode(['id' => (int) $item->id, 'xp' => 10, 'hasDetails' => true]),
            $markdone,
            $item->type,
            'posted details',
            1,
            100,
            100,
            $instance->id,
            10,
            false,
            $instance->course
        );
    }

    /**
     * Write a log row the way a content type's own service does: before any completion, for this activity.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @param \stdClass $item The interaction.
     * @return int The row id.
     */
    private function own_log_row(\stdClass $instance, int $userid, \stdClass $item): int {
        global $DB;

        return (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $userid,
            'cmid' => $instance->cmid,
            'annotationid' => $item->id,
            'char1' => $item->type,
            'text1' => 'the type wrote this',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * The browser may not write the log row of a log-owning type, through save_log or a recording.
     *
     * Changes that must make it fail: either web service asking only the server-graded question.
     *
     * @return void
     */
    public function test_log_writes_from_the_browser_are_refused_for_a_log_owning_type(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $owned, $plain, $student] = $this->setup_activity();
        $this->setUser($student);

        try {
            external\actions::save_log(0, (int) $student->id, (int) $owned->id, (int) $instance->cmid, '{"text1":"forged"}');
            $this->fail('save_log wrote the log row of a log-owning interaction');
        } catch (\moodle_exception $e) {
            $this->assertSame('ownedlogitem', $e->errorcode);
            $this->assertSame('mod_flexbook', $e->module);
        }
        try {
            external\actions::upload_recording(0, (int) $instance->cmid, (int) $owned->id, 'webm', 'AAAA');
            $this->fail('upload_recording wrote into the log row of a log-owning interaction');
        } catch (\moodle_exception $e) {
            $this->assertSame('ownedlogitem', $e->errorcode);
        }
        $this->assertFalse($DB->record_exists('flexbook_log', ['annotationid' => $owned->id]));

        // Control: the same save_log for a type that does not own its rows writes the row.
        external\actions::save_log(0, (int) $student->id, (int) $plain->id, (int) $instance->cmid, '{"text1":"mine"}');
        $this->assertTrue($DB->record_exists('flexbook_log', ['annotationid' => $plain->id, 'userid' => $student->id]));
    }

    /**
     * A mark-done with details saves the completion of a log-owning type and neither creates nor changes a log row.
     *
     * One learner has no row yet and gets none; another has the row the type wrote and keeps it as written.
     * Change that must make it fail: the completion commit writing the log block whatever the type.
     *
     * @return void
     */
    public function test_mark_done_writes_no_log_row_of_a_log_owning_type(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $owned, $plain, $student] = $this->setup_activity();
        $other = $this->getDataGenerator()->create_and_enrol(get_course($instance->course), 'student');
        $ownrow = $this->own_log_row($instance, (int) $other->id, $owned);
        $before = $DB->get_record('flexbook_log', ['id' => $ownrow]);

        $this->setUser($student);
        $record = $this->client_save($instance, (int) $student->id, $owned, true);
        $this->assertContains((string) $owned->id, json_decode($record->completeditems), 'the completion itself is saved');
        $this->assertFalse(
            $DB->record_exists('flexbook_log', ['annotationid' => $owned->id, 'userid' => $student->id]),
            'the save created a log row of a log-owning type'
        );

        $this->setUser($other);
        $this->client_save($instance, (int) $other->id, $owned, true);
        $this->assertEquals(1, $DB->count_records('flexbook_log', ['annotationid' => $owned->id, 'userid' => $other->id]));
        $after = $DB->get_record('flexbook_log', ['id' => $ownrow]);
        $this->assertSame($before->text1, $after->text1, 'the save overwrote the row the type wrote');
        $this->assertEquals($before->completionid, $after->completionid, 'the save adopted the row the type wrote');

        // Control: the same save for a type that does not own its rows writes the row.
        $this->setUser($student);
        $this->client_save($instance, (int) $student->id, $plain, true);
        $this->assertSame(
            'posted details',
            $DB->get_field('flexbook_log', 'text1', ['annotationid' => $plain->id, 'userid' => $student->id])
        );
    }

    /**
     * An un-mark of a log-owning type deletes none of its log rows, and neither does one of a plain type.
     *
     * Change that must make it fail: the completion commit deleting log rows on an un-mark.
     *
     * @return void
     */
    public function test_unmark_deletes_no_log_row_of_a_log_owning_type(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $owned, $plain, $student] = $this->setup_activity();
        $ownrow = $this->own_log_row($instance, (int) $student->id, $owned);
        $plainrow = $this->own_log_row($instance, (int) $student->id, $plain);
        $this->setUser($student);

        $record = $this->client_save($instance, (int) $student->id, $owned, false);
        $this->assertNotContains((string) $owned->id, json_decode($record->completeditems));
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $ownrow]), 'the un-mark deleted the row the type wrote');

        // Control: the same un-mark for a type that does not own its rows leaves its row as well.
        $this->client_save($instance, (int) $student->id, $plain, false);
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $plainrow]), 'control: the plain row survives');
    }

    /**
     * A file stored under a log row.
     *
     * @param \stdClass $instance The instance.
     * @param int $logid The log row id.
     * @return \stored_file
     */
    private function log_file(\stdClass $instance, int $logid): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($instance->cmid)->id,
            'component' => 'mod_flexbook',
            'filearea' => 'attachments',
            'itemid' => $logid,
            'filepath' => '/',
            'filename' => 'answer.txt',
        ], 'the learner\'s answer');
    }

    /**
     * An un-mark posted with details deletes no log row and no file of the learner, whether or not the interaction is
     * completed; the learner's clear, which the server judges, does delete them, and rows that merely share a number
     * with the interaction are never touched.
     *
     * Change that must make it fail: the completion commit deleting the log rows of an un-mark that carries details.
     *
     * @return void
     */
    public function test_unmark_with_details_keeps_log_rows_and_files(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, , $plain, $student] = $this->setup_activity();
        $other = $this->getDataGenerator()->create_and_enrol(get_course($instance->course), 'student');
        $DB->set_field('flexbook_items', 'completiontracking', 'manual', ['id' => $plain->id]);
        util::invalidate_items_cache($instance->cmid);
        $contextid = \context_module::instance($instance->cmid)->id;
        $this->setUser($student);

        $row = $this->own_log_row($instance, (int) $student->id, $plain);
        $this->log_file($instance, $row);
        // Colliding rows: another learner's for the same interaction.
        $otherrow = $this->own_log_row($instance, (int) $other->id, $plain);
        $this->log_file($instance, $otherrow);
        $files = fn(int $id) => count(
            get_file_storage()->get_area_files($contextid, 'mod_flexbook', 'attachments', $id, 'id', false)
        );

        // Not completed: accepted, and everything stays.
        $this->client_save($instance, (int) $student->id, $plain, false);
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $row]), 'not completed: the row was deleted');
        $this->assertSame(1, $files($row), 'not completed: the file was deleted');

        // Completed, and the setting allows the un-mark: the completion goes, the row and its file stay.
        $record = $this->client_save($instance, (int) $student->id, $plain, true);
        $this->assertContains((string) $plain->id, json_decode($record->completeditems));
        $record = $this->client_save($instance, (int) $student->id, $plain, false);
        $this->assertNotContains((string) $plain->id, json_decode($record->completeditems), 'the completion stayed');
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $row]), 'completed: the row was deleted');
        $this->assertSame(1, $files($row), 'completed: the file was deleted');

        // Control: the learner's clear removes the learner's row and file, and nobody else's.
        util::delete_interaction_logs((int) $student->id, (int) $plain->id, $contextid, (int) $instance->cmid);
        $this->assertFalse($DB->record_exists('flexbook_log', ['id' => $row]), 'control: the clear kept the row');
        $this->assertSame(0, $files($row), 'control: the clear kept the file');
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $otherrow]), 'control: the other learner lost a row');
        $this->assertSame(1, $files($otherrow), 'control: the other learner lost a file');
    }

    /**
     * A learner's own clear of a log-owning interaction is refused, and its completion and log row stay; a plain
     * interaction the activity offers to clear the same way is cleared.
     *
     * Change that must make it fail: the own clear asking only the server-graded question of the stored type.
     *
     * @return void
     */
    public function test_own_clear_of_a_log_owning_type_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $owned, $plain, $student] = $this->setup_activity();
        // Both interactions offer the learner's clear, so only the type tells them apart.
        foreach ([$owned, $plain] as $item) {
            $DB->update_record('flexbook_items', (object) [
                'id' => $item->id,
                'advanced' => json_encode(['deletebeforecomplete' => 1]),
                'completiontracking' => 'complete',
            ]);
        }
        util::invalidate_items_cache($instance->cmid);
        $this->setUser($student);
        $record = $this->client_save($instance, (int) $student->id, $owned, true);
        $this->client_save($instance, (int) $student->id, $plain, true);
        $ownrow = $this->own_log_row($instance, (int) $student->id, $owned);
        $contextid = \context_module::instance($instance->cmid)->id;
        $completed = fn() => json_decode($DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]));

        try {
            external\actions::delete_own_completion_data($contextid, $record->id, $owned->id, $student->id);
            $this->fail('A learner cleared a log-owning interaction');
        } catch (\moodle_exception $e) {
            $this->assertSame('ownedlogitem', $e->errorcode);
        }
        $this->assertContains((string) $owned->id, $completed(), 'the refused clear took the completion away');
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $ownrow]), 'the refused clear deleted the type\'s row');

        // Control: the same clear of the plain interaction goes through.
        $result = external\actions::delete_own_completion_data($contextid, $record->id, $plain->id, $student->id);
        $this->assertSame('success', $result['status']);
        $this->assertNotContains((string) $plain->id, $completed());
        $this->assertContains((string) $owned->id, $completed());
        $this->assertDebuggingNotCalled();
    }
}

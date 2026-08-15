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

use mod_flexbook\tests\fixtures\flexbook_fixture;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests that a course copy carries the learners' progress.
 *
 * The backup filtered flexbook_completion and flexbook_log on the instance id while both tables key
 * on a course_modules.id, so the queries matched nothing and every backup, course copy and archive
 * silently contained no learner data at all. The restore wrote the same column back from the new
 * instance id, so even a correct backup would have landed under a key no reader looks up.
 *
 * Both halves are asserted here, because fixing either one alone is worse than fixing neither.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_flexbook_activity_structure_step
 * @covers     \restore_flexbook_activity_structure_step
 */
final class backup_restore_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Back up a course and restore it into a brand new one, with user data.
     *
     * Follows core's own helper in backup/moodle2/tests/moodle2_test.php: file logging off so the
     * temporary files can be removed, MODE_SAMESITE, and the archive extracted into the plan
     * basepath when the backup produced a zip rather than a directory — without that,
     * restore_controller cannot read moodle_backup.xml.
     *
     * @param int $courseid The course to back up.
     * @return int The id of the course the backup was restored into.
     */
    private function backup_and_restore($courseid): int {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        $bc->execute_plan();
        $results = $bc->get_results();
        $bc->destroy();

        if (!file_exists($basepath . '/moodle_backup.xml')) {
            $results['backup_destination']->extract_to_pathname(
                get_file_packer('application/vnd.moodle.backup'),
                $basepath
            );
        }

        $newcourseid = \restore_dbops::create_new_course('Copy', 'copy_' . $backupid, 1);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * A restored course carries the learners' completion and log rows, keyed to the new activity.
     *
     * @return void
     */
    public function test_progress_survives_a_course_copy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $item = $this->create_item($flexbook);
        $learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');

        // The ids must differ, or "keyed by the instance" and "keyed by the course module" would be
        // indistinguishable in the assertions below.
        $this->assertNotEquals($flexbook->id, $flexbook->cmid);

        $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
        $DB->set_field('flexbook_completion', 'xp', 42, ['id' => $progress->id]);
        $DB->insert_record('flexbook_log', (object) [
            'userid' => $learner->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => $item->id,
            'completionid' => $progress->id,
            'text1' => 'the answer',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $newcourseid = $this->backup_and_restore($course->id);

        // The control: the activity itself and its interaction arrived, so a missing completion row
        // below is the completion step and not a restore that did nothing.
        $newcm = get_coursemodule_from_instance(
            'flexbook',
            $DB->get_field('flexbook', 'id', ['course' => $newcourseid], MUST_EXIST),
            $newcourseid,
            false,
            MUST_EXIST
        );
        $this->assertSame(1, $DB->count_records('flexbook_items', ['cmid' => $newcm->id]));

        $restored = $DB->get_records('flexbook_completion', ['cmid' => $newcm->id]);
        $this->assertCount(1, $restored, 'The copy carried no completion row.');
        $restored = reset($restored);
        $this->assertEquals(42, $restored->xp);
        $this->assertEquals($learner->id, $restored->userid);
        // The courseid column is a declared foreign key, and the restore used to leave the
        // source site's course id in it.
        $this->assertEquals($newcourseid, $restored->courseid);

        $logs = $DB->get_records('flexbook_log', ['cmid' => $newcm->id]);
        $this->assertCount(1, $logs, 'The copy carried no log row.');
        $this->assertSame('the answer', reset($logs)->text1);
    }
}

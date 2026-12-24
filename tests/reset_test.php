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
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests for the course reset path.
 *
 * The defect this guards is silent in both directions: the reset reported success while deleting
 * nothing, and where a {flexbook} instance id happened to equal some course module id it deleted a
 * different activity's rows instead. So the assertions come in pairs — the target rows must go, and
 * a row that merely carries a colliding number must stay.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_reset_userdata')]
final class reset_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Reset removes this course's progress and logs, and nothing else's.
     *
     * @return void
     */
    public function test_reset_removes_this_courses_progress(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $item = $this->create_item($flexbook);
        $learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');

        // The two ids must differ, or "deleted by instance id" and "deleted by course module id"
        // would be the same statement and the test would prove nothing.
        $this->assertNotEquals($flexbook->id, $flexbook->cmid);

        $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
        $log = (object) [
            'userid' => $learner->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => $item->id,
            'completionid' => $progress->id,
            'text1' => 'an answer',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $log->id = $DB->insert_record('flexbook_log', $log);

        // A neighbour in a different course whose rows are keyed by a number that collides with
        // this activity's instance id. Reset must not touch it.
        $other = $this->create_flexbook();
        $survivor = (object) [
            'timecreated' => time(),
            'timecompleted' => 0,
            'userid' => $learner->id,
            'cmid' => $flexbook->id,
            'courseid' => $other->courseid,
            'completeditems' => '[]',
            'completionpercentage' => 0,
            'completiondetails' => '[]',
            'lastviewed' => 0,
        ];
        $survivor->id = $DB->insert_record('flexbook_completion', $survivor);

        flexbook_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_completion' => 1,
            'reset_gradebook_grades' => 0,
        ]);

        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $progress->id]));
        $this->assertFalse($DB->record_exists('flexbook_log', ['id' => $log->id]));
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $survivor->id]));
    }

    /**
     * Without the reset flag nothing is removed, so the deletion is the flag's doing.
     *
     * @return void
     */
    public function test_reset_does_nothing_when_completion_is_not_selected(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_user();
        $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);

        flexbook_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_completion' => 0,
            'reset_gradebook_grades' => 0,
        ]);

        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $progress->id]));
    }

    /**
     * Core's boxes send nothing when they are empty: the grades stand, and nothing is said about them.
     *
     * @return void
     */
    public function test_a_reset_without_the_unticked_boxes_raises_no_warning(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook(['grade' => 100]);

        // Collected here: PHPUnit passes a test that raised a warning unless its command line says otherwise.
        $warnings = [];
        set_error_handler(static function (int $type, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            $this->assertSame([], flexbook_reset_userdata((object) ['courseid' => $flexbook->courseid]));
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $warnings);

        $done = flexbook_reset_userdata((object) ['courseid' => $flexbook->courseid, 'reset_gradebook_grades' => 1]);
        $this->assertCount(1, $done, 'control: the ticked box resets the grades');
    }
}

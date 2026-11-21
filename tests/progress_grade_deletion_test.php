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

/**
 * Deleting a learner's progress takes their gradebook grade with it.
 *
 * Each scenario first proves both learners are graded, and ends with the second learner's grade
 * untouched, so a deletion that cleared every grade, or none, cannot pass.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'delete_progress_by_id')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_progress_by_ids')]
final class progress_grade_deletion_test extends \advanced_testcase {
    /**
     * A graded activity with one interaction and two learners who have each earned it.
     *
     * @return array The instance, the two learners and their completion rows, in that order.
     */
    private function setup_two_graded_learners(): array {
        global $DB;

        $this->setAdminUser();
        set_config('enablecontenttypes', \mod_flexbook\local\installed_contenttypes::get_default_enabled(), 'mod_flexbook');
        $course = $this->getDataGenerator()->create_course();
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $gen->create_instance(['course' => $course->id, 'grade' => 100]);
        $item = $gen->create_interaction(['flexbookid' => $instance->id, 'xp' => 10]);
        $first = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $second = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $rows = [];
        foreach ([$first, $second] as $learner) {
            $this->setUser($learner);
            util::save_progress(
                $instance->cmid,
                $learner->id,
                json_encode([(string) $item->id]),
                json_encode([
                    'id' => $item->id,
                    'xp' => 10,
                    'percent' => 1,
                    'hasDetails' => false,
                    'timecompleted' => time() * 1000,
                ]),
                true,
                'richtext',
                '',
                1,
                100,
                0,
                0,
                10,
                false,
                $instance->course
            );
            $this->assertEqualsWithDelta(100.0, $this->grade($instance, (int) $learner->id), 0.01);
            $rows[] = $DB->get_record(
                'flexbook_completion',
                ['cmid' => $instance->cmid, 'userid' => $learner->id],
                '*',
                MUST_EXIST
            );
        }
        $this->setAdminUser();

        return [$instance, $first, $second, $rows[0], $rows[1]];
    }

    /**
     * A learner's grade on the activity's own grade item.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @return float|null
     */
    private function grade(\stdClass $instance, int $userid): ?float {
        $g = grade_get_grades($instance->course, 'mod', 'flexbook', $instance->id, $userid);
        $grade = $g->items[0]->grades[$userid]->grade ?? null;

        return $grade === null ? null : (float) $grade;
    }

    /**
     * Deleting one progress row clears that learner's grade only.
     *
     * @return void
     */
    public function test_delete_progress_by_id_clears_the_grade(): void {
        $this->resetAfterTest();
        [$instance, $first, $second, $firstrow] = $this->setup_two_graded_learners();

        $contextid = \context_module::instance($instance->cmid)->id;
        util::delete_progress_by_id($contextid, $firstrow->id, $instance->course, $instance->cmid);

        $this->assertNull($this->grade($instance, (int) $first->id));
        $this->assertEqualsWithDelta(100.0, $this->grade($instance, (int) $second->id), 0.01);
    }

    /**
     * Deleting a batch of progress rows clears those learners' grades only.
     *
     * @return void
     */
    public function test_delete_progress_by_ids_clears_the_grades(): void {
        $this->resetAfterTest();
        [$instance, $first, $second, $firstrow] = $this->setup_two_graded_learners();

        $contextid = \context_module::instance($instance->cmid)->id;
        util::delete_progress_by_ids($contextid, [$firstrow->id], $instance->course, $instance->cmid);

        $this->assertNull($this->grade($instance, (int) $first->id));
        $this->assertEqualsWithDelta(100.0, $this->grade($instance, (int) $second->id), 0.01);
    }
}

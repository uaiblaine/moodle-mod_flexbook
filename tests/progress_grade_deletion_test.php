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

use mod_flexbook\external\actions;
use mod_flexbook\tests\fixtures\contended_lock_factory;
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
#[CoversMethod(\mod_flexbook\external\actions::class, 'delete_progress')]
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

    /**
     * A batch stopped at a learner whose save is running has settled the learners before them.
     *
     * @return void
     */
    public function test_a_batch_stopped_half_way_settles_who_was_deleted(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/contended_lock_factory.php');
        $this->resetAfterTest();
        [$instance, $first, $second, $firstrow, $secondrow] = $this->setup_two_graded_learners();
        $contextid = \context_module::instance($instance->cmid)->id;
        $delete = fn(string $ids) => actions::delete_progress($contextid, $instance->cmid, $ids, $instance->course);
        $deleted = function (callable $action): array {
            $sink = $this->redirectEvents();
            $action();
            $events = array_filter($sink->get_events(), fn($event) => $event instanceof event\progress_deleted);
            $sink->close();
            return array_values(array_map(fn($event) => [(int) $event->objectid, (int) $event->relateduserid], $events));
        };

        $CFG->lock_factory = contended_lock_factory::class;
        contended_lock_factory::$busy = ["completion_{$instance->cmid}_{$second->id}"];
        $events = $deleted(function () use ($delete, $firstrow, $secondrow) {
            try {
                $delete("{$firstrow->id},{$secondrow->id}");
                $this->fail('The second learner is busy.');
            } catch (\moodle_exception $e) {
                $this->assertSame('locktimeout', $e->errorcode);
            }
        });
        contended_lock_factory::$busy = [];
        unset($CFG->lock_factory);

        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $firstrow->id]));
        $this->assertNull($this->grade($instance, (int) $first->id));
        $this->assertSame([[(int) $firstrow->id, (int) $first->id]], $events);
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $secondrow->id]));
        $this->assertEqualsWithDelta(100.0, $this->grade($instance, (int) $second->id), 0.01);

        // The control: the retry finishes the rest.
        $events = $deleted(fn() => $delete((string) $secondrow->id));
        $this->assertNull($this->grade($instance, (int) $second->id));
        $this->assertSame([[(int) $secondrow->id, (int) $second->id]], $events);
    }

    /**
     * The XP of a page deleted since does not stand in for a page not done.
     *
     * @return void
     */
    public function test_a_deleted_page_does_not_raise_the_grade(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $first] = $this->setup_two_graded_learners();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $done = $DB->get_record('flexbook_items', ['cmid' => $instance->cmid], '*', MUST_EXIST);
        $second = $generator->create_interaction(['flexbookid' => $instance->id, 'xp' => 10]);
        $generator->create_interaction(['flexbookid' => $instance->id, 'xp' => 10]);
        util::delete_item($done->id, $instance->cmid, \context_module::instance($instance->cmid)->id);

        $this->setUser($first);
        util::save_progress(
            $instance->cmid,
            $first->id,
            json_encode([(string) $second->id]),
            json_encode(['id' => $second->id, 'xp' => 10, 'percent' => 1, 'hasDetails' => false]),
            true,
            'richtext',
            '',
            1,
            50,
            0,
            0,
            10,
            false,
            $instance->course
        );

        $this->assertEqualsWithDelta(50.0, $this->grade($instance, (int) $first->id), 0.01);
    }
}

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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * The gradebook writes still find the activity's own grade item once an outcome is attached.
 *
 * Ticking an outcome on the activity's settings form makes core add a second grade_items row for
 * the same instance (itemtype 'mod', same itemmodule and iteminstance, itemnumber 1000 and up,
 * see edit_module_post_actions() in course/modlib.php). flexbook_supports() does not answer
 * FEATURE_GRADE_OUTCOMES, and plugin_supports() defaults that feature to true, so the form offers
 * outcomes on every graded Flexbook. grade_item::fetch() throws morethanonerecordinfetch on more
 * than one match, so a lookup that omits itemnumber used to fail outright on every XP-driven grade
 * write from the moment an outcome was attached: the learner's save, the learner clearing one
 * interaction, and the teacher's override. The module's gradebook callback had the same hole in
 * SQL: flexbook_get_user_grades() joined {grade_grades} to every item of the instance, so a learner
 * graded on the outcome came back twice under one userid key, and whichever row won was fed back
 * into the module grade. Upstream 1.3.1 pins the override lookup and the SQL; this fork pins the two
 * write paths it added on top (the learner's save and the undo). These tests keep all four pinned.
 *
 * Each scenario first proves the collision is really there — two grade items on the instance, and
 * the learner graded on the outcome — so that it cannot pass by never having created the sibling.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_completion_data')]
#[CoversMethod(\mod_flexbook\util::class, 'push_grade_from_xp')]
#[CoversMethod(\mod_flexbook\util::class, 'override_completion_xp')]
#[CoversClass(\flexbook_update_grades::class)]
#[CoversClass(\flexbook_get_user_grades::class)]
#[CoversMethod(\mod_flexbook\local\cover::class, 'export')]
final class outcome_grade_item_test extends \advanced_testcase {
    /**
     * Build a graded activity with two interactions and one enrolled learner.
     *
     * Two interactions worth 10 XP each, so the activity is worth 20 XP and clearing one of them
     * leaves a grade to check rather than nothing.
     *
     * @return array The course, instance, the two interactions and the learner, in that order.
     */
    private function setup_graded_activity(): array {
        // The items are richtext; a site whose saved list of enabled content types lacks the bundled ones
        // refuses to write their progress.
        set_config('enablecontenttypes', \mod_flexbook\local\installed_contenttypes::get_default_enabled(), 'mod_flexbook');
        $course = $this->getDataGenerator()->create_course();
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $gen->create_instance(['course' => $course->id, 'grade' => 100]);
        $first = $gen->create_interaction(['flexbookid' => $instance->id, 'xp' => 10]);
        $second = $gen->create_interaction(['flexbookid' => $instance->id, 'xp' => 10]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        return [$course, $instance, $first, $second, $student];
    }

    /**
     * Attach a grade outcome to the activity the way saving its settings form with an outcome
     * ticked does: a sibling grade item on the same instance, distinguished only by itemnumber.
     *
     * The learner is then graded on the outcome, which gives the outcome item a {grade_grades} row
     * of its own — the row the module's unscoped grade read used to collide with.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $instance The instance.
     * @param \stdClass $student The learner.
     * @return \grade_item The outcome's grade item.
     */
    private function attach_outcome(\stdClass $course, \stdClass $instance, \stdClass $student): \grade_item {
        global $USER;

        $scale = new \grade_scale([
            'name' => 'Outcome scale',
            'scale' => 'Not yet,Achieved',
            'courseid' => $course->id,
            'userid' => (int) $USER->id,
            'description' => '',
        ], false);
        $scale->insert();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'fboutcome',
            'fullname' => 'Flexbook outcome',
            'scaleid' => $scale->id,
        ]);

        $outcomeitem = new \grade_item([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'iteminstance' => $instance->id,
            'itemnumber' => 1000,
            'itemname' => $outcome->fullname,
            'outcomeid' => $outcome->id,
            'gradetype' => GRADE_TYPE_SCALE,
            'scaleid' => $scale->id,
        ], false);
        $outcomeitem->insert();

        // The precondition every scenario depends on: the lookup now has two candidates.
        $siblings = \grade_item::fetch_all([
            'iteminstance' => $instance->id,
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'courseid' => $course->id,
        ]);
        $this->assertCount(2, $siblings, 'The outcome must add a second grade item on the instance');

        $this->assertTrue($outcomeitem->update_final_grade($student->id, 2, 'test'));
        $this->assertEqualsWithDelta(2.0, $this->outcome_grade($outcomeitem, $student->id), 0.01);

        return $outcomeitem;
    }

    /**
     * Read a learner's grade on the activity's own grade item.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @return float|null
     */
    private function activity_grade(\stdClass $instance, int $userid): ?float {
        $g = grade_get_grades($instance->course, 'mod', 'flexbook', $instance->id, $userid);
        $grade = $g->items[0]->grades[$userid]->grade ?? null;

        return $grade === null ? null : (float) $grade;
    }

    /**
     * Read a learner's grade on the outcome's grade item.
     *
     * @param \grade_item $outcomeitem The outcome's grade item.
     * @param int $userid The learner.
     * @return float|null
     */
    private function outcome_grade(\grade_item $outcomeitem, int $userid): ?float {
        $outcomegrade = \grade_grade::fetch(['itemid' => $outcomeitem->id, 'userid' => $userid]);
        if ($outcomegrade === false || $outcomegrade->finalgrade === null) {
            return null;
        }

        return (float) $outcomegrade->finalgrade;
    }

    /**
     * Record the learner completing an interaction for a given amount of XP, as the player does.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @param \stdClass $item The interaction.
     * @param float $xp Earned XP.
     * @return void
     */
    private function earn(\stdClass $instance, int $userid, \stdClass $item, float $xp): void {
        $this->setUser($userid);
        util::save_progress(
            $instance->cmid,
            $userid,
            json_encode([(string) $item->id]),
            json_encode([
                'id' => $item->id,
                'xp' => $xp,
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
            $xp,
            false,
            $instance->course
        );
    }

    /**
     * The learner's completion row.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @return \stdClass
     */
    private function completion_row(\stdClass $instance, int $userid): \stdClass {
        global $DB;

        return $DB->get_record(
            'flexbook_completion',
            ['cmid' => $instance->cmid, 'userid' => $userid],
            '*',
            MUST_EXIST
        );
    }

    /**
     * The outcome's own grade is left alone by every activity grade write.
     *
     * @param \grade_item $outcomeitem The outcome's grade item.
     * @param int $userid The learner.
     * @return void
     */
    private function assert_outcome_kept(\grade_item $outcomeitem, int $userid): void {
        $this->assertEqualsWithDelta(
            2.0,
            $this->outcome_grade($outcomeitem, $userid),
            0.01,
            'An activity grade write must not land on the outcome item'
        );
    }

    /**
     * A learner's save writes the activity grade although an outcome shares the instance.
     *
     * @return void
     */
    public function test_learner_save_grades_the_activity_item(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance, $first, , $student] = $this->setup_graded_activity();
        $outcomeitem = $this->attach_outcome($course, $instance, $student);

        $this->earn($instance, $student->id, $first, 10);

        $this->assertEqualsWithDelta(50.0, $this->activity_grade($instance, $student->id), 0.01);
        $this->assert_outcome_kept($outcomeitem, $student->id);
    }

    /**
     * A learner clearing one interaction rewrites the activity grade although an outcome shares
     * the instance.
     *
     * @return void
     */
    public function test_undo_grades_the_activity_item(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance, $first, $second, $student] = $this->setup_graded_activity();
        $this->earn($instance, $student->id, $first, 10);
        $this->earn($instance, $student->id, $second, 10);
        $this->assertEqualsWithDelta(100.0, $this->activity_grade($instance, $student->id), 0.01);

        $this->setAdminUser();
        $outcomeitem = $this->attach_outcome($course, $instance, $student);
        $record = $this->completion_row($instance, $student->id);

        $this->setUser($student);
        $result = json_decode(util::delete_completion_data(
            $record->id,
            $first->id,
            $student->id,
            \context_module::instance($instance->cmid)->id
        ), true);

        $this->assertIsArray($result);
        $this->assertArrayNotHasKey('error', $result, 'The undo was refused: ' . json_encode($result));
        $this->assertEqualsWithDelta(50.0, $this->activity_grade($instance, $student->id), 0.01);
        $this->assert_outcome_kept($outcomeitem, $student->id);
    }

    /**
     * A teacher's XP override writes the activity grade although an outcome shares the instance.
     *
     * @return void
     */
    public function test_teacher_override_grades_the_activity_item(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance, $first, , $student] = $this->setup_graded_activity();
        $this->earn($instance, $student->id, $first, 10);
        $this->assertEqualsWithDelta(50.0, $this->activity_grade($instance, $student->id), 0.01);

        $this->setAdminUser();
        $outcomeitem = $this->attach_outcome($course, $instance, $student);
        $record = $this->completion_row($instance, $student->id);

        $result = json_decode(util::override_completion_xp(
            $record->id,
            $first->id,
            $student->id,
            \context_module::instance($instance->cmid)->id,
            5,
            $course->id
        ), true);

        $this->assertIsArray($result);
        $this->assertArrayNotHasKey('error', $result, 'The override was refused: ' . json_encode($result));
        $this->assertEqualsWithDelta(25.0, $this->activity_grade($instance, $student->id), 0.01);
        $this->assert_outcome_kept($outcomeitem, $student->id);
    }

    /**
     * Regrading through the module's gradebook callback keeps the activity grade although the
     * learner is also graded on an outcome of the instance.
     *
     * This is the path grade_update_mod_grades() takes, and the one whose read used to return the
     * outcome's row under the learner's key beside the activity's own.
     *
     * @return void
     */
    public function test_regrade_keeps_the_activity_grade(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance, $first, , $student] = $this->setup_graded_activity();
        $this->earn($instance, $student->id, $first, 10);
        $this->assertEqualsWithDelta(50.0, $this->activity_grade($instance, $student->id), 0.01);

        $this->setAdminUser();
        $outcomeitem = $this->attach_outcome($course, $instance, $student);

        flexbook_update_grades($instance);

        $this->assertEqualsWithDelta(50.0, $this->activity_grade($instance, $student->id), 0.01);
        $this->assert_outcome_kept($outcomeitem, $student->id);
        $this->assertDebuggingNotCalled();
    }

    /**
     * The start-screen cover reads the activity's own maximum grade, not the outcome's.
     *
     * @return void
     */
    public function test_cover_reads_the_activity_item(): void {
        $this->resetAfterTest();
        [$course, $instance, , , $student] = $this->setup_graded_activity();
        $this->attach_outcome($course, $instance, $student);
        $cm = get_fast_modinfo($course)->get_cm(
            get_coursemodule_from_instance('flexbook', $instance->id, 0, false, MUST_EXIST)->id
        );

        $this->setUser($student);
        $expect = \mod_flexbook\local\cover::export($cm, (int) $student->id)['expect'];
        $this->assertContains(
            ['text' => get_string('coverpoints', 'mod_flexbook', format_float(100, -1)), 'isgrade' => true],
            $expect
        );
    }

    /**
     * Every grade item lookup in production code names the item number.
     *
     * The tests above prove the fix on the paths they call; this one keeps view.php (pinned
     * before the bug was found) and any site added later from reintroducing the collision, which
     * the unit tests cannot see because only the paths they call would throw. Structural because a
     * page script has no test reaching it.
     *
     * @return void
     */
    public function test_every_grade_item_fetch_is_scoped_to_the_activity_item(): void {
        $root = realpath(__DIR__ . '/..');
        $skip = ['tests', 'node_modules', 'vendor'];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $file) use ($root, $skip) {
                    $relative = substr($file->getPathname(), strlen($root) + 1);
                    if ($file->isDir()) {
                        // A hidden directory ships nothing, and it can hold a whole copy of the plugin: an agent's
                        // git worktree under .claude/ inside the mounted checkout, whose own tests this scan would read.
                        return !in_array($relative, $skip, true) && !str_starts_with($file->getFilename(), '.');
                    }
                    return $file->getExtension() === 'php';
                }
            )
        );

        $sites = [];
        foreach ($iterator as $file) {
            $source = file_get_contents($file->getPathname());
            $offset = 0;
            while (($start = strpos($source, 'grade_item::fetch(', $offset)) !== false) {
                $end = strpos($source, ']);', $start);
                $this->assertNotFalse($end, 'Unterminated fetch() call in ' . $file->getPathname());
                $call = substr($source, $start, $end - $start);
                $line = substr_count($source, "\n", 0, $start) + 1;
                $sites[] = substr($file->getPathname(), strlen($root) + 1);
                $this->assertStringContainsString(
                    "'itemnumber'",
                    $call,
                    "grade_item::fetch() at {$file->getPathname()}:{$line} does not name the item number, so an"
                        . ' outcome attached to the activity makes it throw morethanonerecordinfetch'
                );
                $offset = $end;
            }
        }

        sort($sites);
        $this->assertSame(
            [
                'classes/local/cover.php',
                'classes/util.php',
                'classes/util.php',
                'classes/util.php',
                'view.php',
            ],
            $sites,
            'A grade_item::fetch() site moved or was added; pin it to itemnumber 0 and update this list'
        );
    }
}

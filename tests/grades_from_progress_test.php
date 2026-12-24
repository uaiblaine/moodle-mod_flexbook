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

use mod_flexbook\task\backfill_grades;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The activity answers the gradebook from the learners' progress, not with what the gradebook already holds.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\task\backfill_grades::class)]
#[CoversFunction('flexbook_get_user_grades')]
#[CoversFunction('flexbook_update_grades')]
#[CoversFunction('flexbook_settle_grades')]
#[CoversFunction('flexbook_update_instance')]
final class grades_from_progress_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass The flexbook. */
    private $flexbook;

    /** @var \stdClass[] Two interactions of 10 XP. */
    private $items;

    /** @var \stdClass The learner. */
    private $student;

    /**
     * An activity with two interactions and one learner.
     *
     * @param int $grade The maximum grade.
     * @return void
     */
    private function activity(int $grade): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_all_contenttypes();
        $this->course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $this->flexbook = $generator->create_instance(['course' => $this->course->id, 'grade' => $grade]);
        $this->items = [$generator->create_item($this->flexbook), $generator->create_item($this->flexbook)];
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Complete an interaction as the learner.
     *
     * @param \stdClass $item The interaction.
     * @return void
     */
    private function complete(\stdClass $item): void {
        util::save_progress(
            $this->flexbook->cmid,
            $this->student->id,
            '[]',
            $this->completion_details($item->id),
            true,
            'richtext',
            '',
            0,
            0,
            0,
            0,
            0,
            false,
            $this->course->id
        );
    }

    /**
     * The learner's grade on the activity.
     *
     * @return float|null
     */
    private function grade(): ?float {
        $grades = grade_get_grades($this->course->id, 'mod', 'flexbook', $this->flexbook->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Save the activity's settings with a maximum grade, as the form does.
     *
     * @param int $grade The maximum grade.
     * @return void
     */
    private function save_settings(int $grade): void {
        $this->setAdminUser();
        $cm = get_coursemodule_from_id('flexbook', $this->flexbook->cmid, 0, false, MUST_EXIST);
        [$cm, , , $data] = get_moduleinfo_data($cm, $this->course);
        $data->grade = $grade;
        $data->endscreentext = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
        $data->introeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
        update_moduleinfo($cm, $data, $this->course);
    }

    /**
     * Work done before grading was switched on is graded by the task the settings save queues.
     *
     * @return void
     */
    public function test_switching_grading_on_grades_the_work_already_done(): void {
        $this->activity(0);
        $this->complete($this->items[0]);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(backfill_grades::class));

        $this->save_settings(100);
        $this->assertNull($this->grade(), 'nothing is computed inside the settings save');
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(backfill_grades::class));

        $this->runAdhocTasks(backfill_grades::class);
        $this->assertSame(50.0, $this->grade());
    }

    /**
     * Any other settings save leaves the grades alone, though the activity is worth something else by now.
     *
     * @return void
     */
    public function test_a_settings_save_moves_no_grade(): void {
        $this->activity(100);
        $this->complete($this->items[0]);
        $this->assertSame(50.0, $this->grade());
        $this->getDataGenerator()->get_plugin_generator('mod_flexbook')->create_item($this->flexbook, ['xp' => 20]);

        $this->save_settings(100);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(backfill_grades::class));
        $this->assertSame(50.0, $this->grade());

        // The control: the gradebook asking for the grades does count the new interaction, 10 XP of 40.
        flexbook_update_grades($this->flexbook, $this->student->id);
        $this->assertSame(25.0, $this->grade());
    }

    /**
     * Work saved while the grade item was locked is graded when it is unlocked.
     *
     * @return void
     */
    public function test_unlocking_brings_the_grade_up_to_the_progress(): void {
        $this->activity(100);
        $this->complete($this->items[0]);
        $item = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'iteminstance' => $this->flexbook->id,
            'itemnumber' => 0,
            'courseid' => $this->course->id,
        ]);
        $item->set_locked(1, false, false);

        $this->complete($this->items[1]);
        $this->assertSame(50.0, $this->grade(), 'the control: the lock kept the older grade');

        $item->set_locked(0, false, true);
        $this->assertSame(100.0, $this->grade());
    }

    /**
     * A grade is taken from the activity's own learners: a course module id is no instance id.
     *
     * @return void
     */
    public function test_only_the_activitys_own_progress_is_graded(): void {
        global $DB;
        $this->activity(100);
        $this->complete($this->items[0]);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        // A row of another activity whose course module id is this one's instance id.
        $DB->insert_record('flexbook_completion', (object) [
            'cmid' => $this->flexbook->id,
            'userid' => $other->id,
            'timecreated' => time(),
            'completeditems' => '[]',
            'completiondetails' => '[]',
            'xp' => 20,
        ]);
        $this->assertNotEquals($this->flexbook->cmid, $this->flexbook->id);

        $grades = flexbook_get_user_grades($this->flexbook);
        $this->assertSame([(int) $this->student->id], array_keys($grades));
        $this->assertSame(50.0, (float) $grades[$this->student->id]->rawgrade);
        $this->assertSame([], flexbook_get_user_grades($this->flexbook, $other->id));
    }

    /**
     * A grade written from progress read before a learner's save is written again from the row stored now.
     *
     * @return void
     */
    public function test_a_grade_overtaken_by_a_save_is_settled(): void {
        $this->activity(100);
        $this->complete($this->items[0]);
        $older = flexbook_get_user_grades($this->flexbook);
        $this->complete($this->items[1]);
        flexbook_grade_item_update($this->flexbook, $older);
        $this->assertSame(50.0, $this->grade(), 'the control: the older grade replaced the newer');

        flexbook_settle_grades($this->flexbook, $older);
        $this->assertSame(100.0, $this->grade());
    }
}

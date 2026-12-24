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
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * "Allow deleting own progress data" is read where the settings form stores it: once for before completion, once after.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\external\actions::class, 'delete_progress')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'delete_own_completion_data')]
#[CoversMethod(\mod_flexbook\util::class, 'own_progress_deletion_allowed')]
#[CoversMethod(\mod_flexbook\util::class, 'require_own_item_deletion_allowed')]
final class own_progress_deletion_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass The learner. */
    private $learner;

    /**
     * A course that tracks completion, with one learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->enable_all_contenttypes();
    }

    /**
     * An activity saved with the option ticked in one group, whose learner has completed its one interaction.
     *
     * Created as the settings form does it, so the option is where flexbook_display_options() puts it.
     *
     * @param string $group beforecompletionbehavior or aftercompletionbehavior.
     * @param int $state Core's completion state of the activity for the learner.
     * @return array The activity, the interaction id and the learner's row id.
     */
    private function activity(string $group, int $state): array {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $options = [
            'beforecompletionbehavior' => ['allowdeleteprogress' => 0],
            'aftercompletionbehavior' => ['allowdeleteprogress' => 0],
        ];
        $options[$group] = ['allowdeleteprogress' => 1];
        $flexbook = $generator->create_instance(
            ['course' => $this->course->id] + $options,
            ['completion' => COMPLETION_TRACKING_MANUAL]
        );
        $stored = json_decode($DB->get_field('flexbook', 'displayoptions', ['id' => $flexbook->id]), true);
        $this->assertArrayNotHasKey('allowdeleteprogress', $stored, 'the control: the form stores it in the groups alone');
        $this->assertEquals(1, $stored[$group]['allowdeleteprogress']);

        $item = $generator->create_item($flexbook, ['completiontracking' => 'complete']);
        $row = util::get_or_create_progress($flexbook->cmid, $this->learner->id, $this->course->id);
        $DB->set_field('flexbook_completion', 'completeditems', json_encode([(string) $item->id]), ['id' => $row->id]);
        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $flexbook->cmid,
            'userid' => $this->learner->id,
            'completionstate' => $state,
            'timemodified' => time(),
        ]);
        \cache::make('core', 'completion')->purge();
        $this->setUser($this->learner);
        return [$flexbook, (int) $item->id, (int) $row->id];
    }

    /**
     * Each group decides in its own state, for the whole progress and for one interaction of it.
     *
     * @return void
     */
    public function test_the_group_of_the_learners_state_decides(): void {
        global $DB;
        $cases = [
            ['beforecompletionbehavior', COMPLETION_INCOMPLETE, true],
            ['beforecompletionbehavior', COMPLETION_COMPLETE, false],
            ['aftercompletionbehavior', COMPLETION_INCOMPLETE, false],
            ['aftercompletionbehavior', COMPLETION_COMPLETE, true],
            ['aftercompletionbehavior', COMPLETION_COMPLETE_FAIL, true],
        ];
        foreach ($cases as [$group, $state, $allowed]) {
            [$flexbook, $itemid, $rowid] = $this->activity($group, $state);
            $contextid = \context_module::instance($flexbook->cmid)->id;
            $doors = [
                'one interaction' => fn() => actions::delete_own_completion_data(
                    $contextid,
                    $rowid,
                    $itemid,
                    $this->learner->id
                ),
                'all of it' => fn() => actions::delete_progress(
                    $contextid,
                    $flexbook->cmid,
                    (string) $rowid,
                    $this->course->id
                ),
            ];
            foreach ($doors as $door => $call) {
                $before = $DB->get_record('flexbook_completion', ['id' => $rowid], '*', MUST_EXIST);
                $refused = null;
                try {
                    $call();
                } catch (\moodle_exception $e) {
                    $refused = $e->errorcode;
                }
                $after = $DB->get_record('flexbook_completion', ['id' => $rowid]);
                $case = "{$group}, state {$state}, {$door}";
                $this->assertSame($allowed ? null : 'nopermission', $refused, $case);
                if ($allowed) {
                    $this->assertNotEquals($before, $after, $case);
                } else {
                    $this->assertEquals($before, $after, $case);
                }
            }
            $this->assertSame(!$allowed, $DB->record_exists('flexbook_completion', ['id' => $rowid]));
        }
    }

    /**
     * Offered only after completion, the clear that follows the learner's own un-mark still goes through.
     *
     * @return void
     */
    public function test_the_clear_after_an_unmark_reads_the_state_it_was_offered_in(): void {
        global $DB;
        [$flexbook, $itemid, $rowid] = $this->activity('aftercompletionbehavior', COMPLETION_INCOMPLETE);
        $contextid = \context_module::instance($flexbook->cmid)->id;
        $clear = fn() => actions::delete_own_completion_data($contextid, $rowid, $itemid, $this->learner->id);
        try {
            $clear();
            $this->fail('A completed interaction was cleared before the activity is complete');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode, 'the control');
        }

        // The un-mark withdrew the completion and took the activity back to incomplete.
        $DB->set_field('flexbook_completion', 'completeditems', '[]', ['id' => $rowid]);
        $this->assertSame('success', $clear()['status']);
    }

    /**
     * Another learner's progress stays out of reach whatever the activity offers.
     *
     * @return void
     */
    public function test_the_option_covers_the_learners_own_row_only(): void {
        global $DB;
        [$flexbook, , $rowid] = $this->activity('beforecompletionbehavior', COMPLETION_INCOMPLETE);
        $contextid = \context_module::instance($flexbook->cmid)->id;
        $delete = fn() => actions::delete_progress($contextid, $flexbook->cmid, (string) $rowid, $this->course->id);

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        try {
            $delete();
            $this->fail('A learner deleted the progress of another');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $rowid]));

        $this->setUser($this->learner);
        $delete();
        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $rowid]), 'the control: the owner');
    }
}

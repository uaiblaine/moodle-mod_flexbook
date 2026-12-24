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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The findings of the security review that go through the plugin's web services.
 *
 * Kept apart from external_authorisation_test for the same reason that file is isolated: the web
 * service tests run in separate processes, and that cost is paid by these files only.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\external\actions::class)]
#[CoversMethod(\mod_flexbook\util::class, 'require_own_item_deletion_allowed')]
final class security_audit_external_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Reset after every test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Act as a user, with a fresh page so an earlier login leaves no course behind.
     *
     * @param \stdClass $user The user.
     * @return void
     */
    private function act_as(\stdClass $user): void {
        global $PAGE;
        $PAGE = new \moodle_page();
        $this->setUser($user);
    }

    /**
     * Assert that a call is refused with one of the given error codes.
     *
     * @param callable $call The call.
     * @param array $codes The acceptable error codes.
     * @param string $message What the refusal is about.
     * @return void
     */
    private function assert_refused(callable $call, array $codes, string $message): void {
        try {
            $call();
            $this->fail($message);
        } catch (\moodle_exception $e) {
            $this->assertContains($e->errorcode, $codes, $message . ': ' . $e->getMessage());
        }
    }

    /**
     * The report data honours separate groups: no "everyone", no other group, no other course's.
     *
     * @return void
     */
    public function test_report_data_group_follows_the_group_mode(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $flexbook = $this->create_flexbook([], $course, ['groupmode' => SEPARATEGROUPS]);
        $mygroup = $generator->create_group(['courseid' => $course->id]);
        $othergroup = $generator->create_group(['courseid' => $course->id]);
        $foreigngroup = $generator->create_group(['courseid' => $generator->create_course()->id]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->create_group_member(['groupid' => $mygroup->id, 'userid' => $teacher->id]);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability(
            'moodle/site:accessallgroups',
            CAP_PROHIBIT,
            $roleid,
            \context_course::instance($course->id)->id,
            true
        );
        $this->act_as($teacher);

        $result = actions::get_report_data($flexbook->contextid, $flexbook->cmid, $mygroup->id, $course->id);
        $this->assertSame('success', $result['status'], 'control: the teacher\'s own group');

        $this->assert_refused(
            fn() => actions::get_report_data($flexbook->contextid, $flexbook->cmid, 0, $course->id),
            ['notingroup'],
            'Everyone was reported to a teacher restricted to their groups'
        );
        foreach ([$othergroup, $foreigngroup] as $group) {
            $this->assert_refused(
                fn() => actions::get_report_data($flexbook->contextid, $flexbook->cmid, $group->id, $course->id),
                ['invalidgroupid'],
                'A group the teacher may not see was reported'
            );
        }
    }

    /**
     * The interaction data beacon stores a JSON map of bounded size and nothing else.
     *
     * @return void
     */
    public function test_interaction_details_must_be_a_bounded_json_map(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->act_as($learner);
        $record = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);

        $map = '{"5":{"t":12,"v":1}}';
        actions::save_interaction_data($flexbook->contextid, $record->id, $map, 0, false);
        $this->assertSame($map, $DB->get_field('flexbook_completion', 'details', ['id' => $record->id]), 'control');

        $oversized = json_encode(['x' => str_repeat('a', util::INTERACTION_DETAILS_MAX_BYTES)]);
        foreach (['not json' => 'nope', 'a scalar' => '"text"', 'oversized' => $oversized] as $name => $details) {
            $this->assert_refused(
                fn() => actions::save_interaction_data($flexbook->contextid, $record->id, $details, 0, false),
                ['invalidparameter'],
                "Stored {$name} as the details"
            );
            $this->assertSame($map, $DB->get_field('flexbook_completion', 'details', ['id' => $record->id]));
        }
    }

    /**
     * A learner clears an interaction's completion only where the activity offers it.
     *
     * @return void
     */
    public function test_own_completion_is_cleared_only_where_offered(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $book = function (array $displayoptions) use ($course) {
            return $this->create_flexbook(['displayoptions' => json_encode($displayoptions)], $course);
        };
        $seed = function (\stdClass $flexbook, array $advanced, string $tracking = 'complete') use ($DB, $learner, $course) {
            $item = $this->create_item($flexbook, ['advanced' => json_encode($advanced), 'completiontracking' => $tracking]);
            $record = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
            $DB->set_field('flexbook_completion', 'completeditems', json_encode([(string) $item->id]), ['id' => $record->id]);
            return [$item, $record];
        };
        $completed = function (\stdClass $record) use ($DB) {
            return json_decode($DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]));
        };

        [$offered, $offeredrecord] = $seed($book([]), ['deletebeforecomplete' => 1]);
        [$closed, $closedrecord] = $seed($book([]), ['deletebeforecomplete' => 0, 'deleteaftercomplete' => 1]);
        $allbook = $book(['beforecompletionbehavior' => ['allowdeleteprogress' => 1]]);
        [$wholeprogress, $wholerecord] = $seed($allbook, []);
        // The player offers no delete control on a manually tracked interaction, whatever it says.
        [$manual, $manualrecord] = $seed($book([]), ['deletebeforecomplete' => 1], 'manual');
        $this->act_as($learner);

        $manualbook = \context_module::instance($manualrecord->cmid)->id;
        $this->assert_refused(
            fn() => actions::delete_own_completion_data($manualbook, $manualrecord->id, $manual->id, $learner->id),
            ['nopermission'],
            'Cleared a manually tracked interaction'
        );
        $this->assertSame([(string) $manual->id], $completed($manualrecord));

        $closedbook = \context_module::instance($closedrecord->cmid)->id;
        $this->assert_refused(
            fn() => actions::delete_own_completion_data($closedbook, $closedrecord->id, $closed->id, $learner->id),
            ['nopermission'],
            'Cleared an interaction whose settings do not offer it before the activity is complete'
        );
        $this->assertSame([(string) $closed->id], $completed($closedrecord));

        $offeredbook = \context_module::instance($offeredrecord->cmid)->id;
        actions::delete_own_completion_data($offeredbook, $offeredrecord->id, $offered->id, $learner->id);
        $this->assertSame([], $completed($offeredrecord), 'control: offered by the interaction');

        actions::delete_own_completion_data($allbook->contextid, $wholerecord->id, $wholeprogress->id, $learner->id);
        $this->assertSame([], $completed($wholerecord), 'control: the activity lets learners delete all progress');
    }

    /**
     * Course-wide defaults need the capability in the course, not in one activity of it.
     *
     * @return void
     */
    public function test_course_defaults_need_the_capability_in_the_course(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $DB->insert_record('flexbook_defaults', (object) [
            'courseid' => $course->id,
            'type' => 'iframe',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        foreach (['mod/flexbook:edit', 'mod/flexbook:manage'] as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $flexbook->contextid, true);
        }
        $defaults = json_encode([['type' => 'richtext', 'xp' => 3]]);

        $this->act_as($student);
        $this->assert_refused(
            fn() => actions::save_defaults($flexbook->contextid, $course->id, $defaults),
            ['nopermission'],
            'Saved course defaults on the strength of one activity'
        );
        $this->assert_refused(
            fn() => actions::delete_default($flexbook->contextid, $course->id, 'iframe'),
            ['nopermission'],
            'Deleted a course default on the strength of one activity'
        );
        $this->assertFalse($DB->record_exists('flexbook_defaults', ['courseid' => $course->id, 'type' => 'richtext']));
        $this->assertTrue($DB->record_exists('flexbook_defaults', ['courseid' => $course->id, 'type' => 'iframe']));

        // Control: the course's teacher, from the same activity context.
        $this->act_as($teacher);
        actions::save_defaults($flexbook->contextid, $course->id, $defaults);
        actions::delete_default($flexbook->contextid, $course->id, 'iframe');
        $this->assertTrue($DB->record_exists('flexbook_defaults', ['courseid' => $course->id, 'type' => 'richtext']));
        $this->assertFalse($DB->record_exists('flexbook_defaults', ['courseid' => $course->id, 'type' => 'iframe']));
    }
}

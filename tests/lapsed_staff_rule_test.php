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

use core_external\external_api;
use mod_flexbook\external\actions;
use mod_flexbook\local\coursestaff;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use mod_flexbook\tests\fixtures\lapsed_staff_fixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/lapsed_staff_fixtures.php');

/**
 * The staff rule, and the doors that ask it, refuse a teacher whose own enrolment lapsed in a guest-open course.
 *
 * Every refusal starts from the convenient facts answering yes (the capability, can_access_course(..., true)) and
 * ends with state unchanged; its control is the same call accepted once the enrolment is active again, in the same
 * method. The doors are entered for real: the web services through call_external_function(), the forms as core's
 * dynamic form submission builds them, the file and fragment callbacks as core calls them. manage.php,
 * report_export.php and interactions.php are scripts PHPUnit cannot run, so their rule is pinned in their text.
 * {@see every_staff_door_test} holds every other staff read of the tree to the same rule.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(coursestaff::class)]
#[CoversClass(actions::class)]
#[CoversClass(\mod_flexbook\form\settings_form::class)]
#[CoversClass(\mod_flexbook\form\base_form::class)]
#[CoversClass(\mod_flexbook\external\get_report_page::class)]
#[CoversClass(\mod_flexbook\external\get_report_export_chunk::class)]
#[CoversMethod(util::class, 'resolve_preview')]
#[CoversMethod(util::class, 'require_user_access')]
#[CoversMethod(util::class, 'require_own_withdrawal_allowed')]
#[CoversMethod(util::class, 'override_completion_xp')]
#[CoversMethod(util::class, 'may_create_content_from_file')]
#[CoversFunction('flexbook_pluginfile_resolve')]
#[CoversFunction('flexbook_can_access_log_file')]
#[CoversFunction('flexbook_output_fragment_format_text')]
final class lapsed_staff_rule_test extends \advanced_testcase {
    use flexbook_fixture;
    use lapsed_staff_fixtures;

    /** @var string The authoring capability of an activity. */
    private const EDIT = 'mod/flexbook:edit';

    /**
     * Drop the session key the service calls plant in $_POST.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset($_POST['sesskey']);
        parent::tearDown();
    }

    /**
     * A course with one Flexbook, the activity and its module context.
     *
     * @return array [\stdClass $course, \stdClass $flexbook, \context_module $context]
     */
    private function book_course(): array {
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        return [$course, $flexbook, \context_module::instance($flexbook->cmid)];
    }

    /**
     * Call a web service as the browser does, and say how it ended.
     *
     * @param string $function The service.
     * @param array $args Its arguments.
     * @return string The error code, or 'allowed'.
     */
    private function call(string $function, array $args): string {
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function($function, $args);
        return $result['error'] ? $result['exception']->errorcode : 'allowed';
    }

    /**
     * Ask for a course-level file the way core calls the plugin; the 404 header PHPUnit cannot send is silenced.
     *
     * @param \stdClass $course The course.
     * @return string 'allowed' when the file is served, else the error code.
     */
    private function serve_course_end_screen(\stdClass $course): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        set_error_handler(fn($errno, $message) => str_starts_with($message, 'Cannot modify header information'), E_WARNING);
        try {
            return $this->answer(fn() => flexbook_pluginfile_resolve(
                $course,
                null,
                \context_course::instance($course->id),
                'endscreentext',
                ['0', 'a.txt']
            ));
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Mark one interaction done for a learner, through the save the player uses.
     *
     * @param \stdClass $flexbook The activity.
     * @param \stdClass $item The interaction.
     * @param \stdClass $learner The learner.
     * @return \stdClass The completion row.
     */
    private function mark_done(\stdClass $flexbook, \stdClass $item, \stdClass $learner): \stdClass {
        global $DB;
        $this->setUser($learner);
        util::save_progress(
            $flexbook->cmid,
            $learner->id,
            json_encode([(string) $item->id]),
            $this->completion_details($item->id, 10),
            true,
            'richtext',
            'the details',
            1,
            100,
            0,
            0,
            10,
            false,
            $flexbook->courseid
        );
        return $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $learner->id], '*', MUST_EXIST);
    }

    /**
     * The rule refuses a lapsed teacher in an activity and in its course, and admits them once active again.
     *
     * Changes that must make it fail: the rule deciding on the capability alone, or on can_access_course().
     *
     * @return void
     */
    public function test_the_rule_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        $this->resetAfterTest();
        [$course, , $context] = $this->book_course();
        $coursecontext = \context_course::instance($course->id);
        $teacher = $this->lapsed_teacher($course, self::EDIT, $context);

        $this->assertSame('requireloginerror', $this->answer(fn() => coursestaff::require_staff($context, self::EDIT)));
        $this->assertSame(
            'requireloginerror',
            $this->answer(fn() => coursestaff::require_staff($coursecontext, 'mod/flexbook:manage'))
        );
        $this->assertFalse(coursestaff::is_staff($context, self::EDIT));
        $this->assertFalse(coursestaff::is_staff($coursecontext, ['mod/flexbook:manage', self::EDIT]));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer(fn() => coursestaff::require_staff($context, self::EDIT)));
        $this->assertSame('allowed', $this->answer(fn() => coursestaff::require_staff($coursecontext, 'mod/flexbook:manage')));
        $this->assertTrue(coursestaff::is_staff($context, self::EDIT));
        $this->assertTrue(coursestaff::is_staff($coursecontext, ['mod/flexbook:manage', self::EDIT]));
    }

    /**
     * An active learner is refused by the capability, as every door refused them before the rule.
     *
     * Changes that must make it fail: require_staff() or is_staff() deciding on the course alone.
     *
     * @return void
     */
    public function test_the_rule_asks_the_capability_first(): void {
        $this->resetAfterTest();
        [$course, , $context] = $this->book_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertTrue(coursestaff::enters($course), 'the learner enters the course');

        $this->assertSame('nopermissions', $this->answer(fn() => coursestaff::require_staff($context, self::EDIT)));
        $this->assertSame(
            'nopermissions',
            $this->answer(fn() => coursestaff::require_staff($context, ['mod/flexbook:viewreport', self::EDIT]))
        );
        $this->assertFalse(coursestaff::is_staff($context, self::EDIT));
        $this->assertTrue(coursestaff::is_staff($context, 'mod/flexbook:view'), 'the control: a capability they hold');
    }

    /**
     * A manager of the category, enrolled nowhere, is staff in its courses: viewing the course is a way in.
     *
     * Changes that must make it fail: the rule asking for an enrolment instead of enters().
     *
     * @return void
     */
    public function test_a_category_manager_without_an_enrolment_is_staff(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $context] = $this->book_course();
        $manager = $this->getDataGenerator()->create_user();
        $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($managerrole, $manager->id, \context_coursecat::instance((int) $course->category)->id);
        $this->setUser($manager);
        $this->assertFalse(is_enrolled(\context_course::instance($course->id), null, '', false));

        $this->assertTrue(coursestaff::is_staff($context, self::EDIT));
        $this->assertSame('allowed', $this->answer(fn() => coursestaff::require_staff($context, self::EDIT)));
    }

    /**
     * A hidden course is entered as staff only with viewhiddencourses, as core lists and opens it.
     *
     * Changes that must make it fail: enters() reading the enrolment without the course's visibility.
     *
     * @return void
     */
    public function test_a_hidden_course_is_not_entered_without_viewhiddencourses(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $context] = $this->book_course();
        $coursecontext = \context_course::instance($course->id);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddencourses', CAP_PROHIBIT, $editingteacher, $coursecontext->id);
        $this->assertTrue(coursestaff::is_staff($context, self::EDIT), 'the control: a visible course is entered');

        $DB->set_field('course', 'visible', 0, ['id' => $course->id]);
        $course = get_course($course->id);
        $this->assertTrue(is_enrolled($coursecontext, null, '', true), 'the enrolment is active');
        $this->assertTrue(has_capability(self::EDIT, $context), 'the capability is held');
        $this->assertFalse(coursestaff::enters($course));
        $this->assertSame('requireloginerror', $this->answer(fn() => coursestaff::require_staff($context, self::EDIT)));

        unassign_capability('moodle/course:viewhiddencourses', $editingteacher, $coursecontext->id);
        $this->assertTrue(coursestaff::enters($course), 'the control: viewhiddencourses enters the hidden course');
    }

    /**
     * Above every course the capability alone decides: a category role has no enrolment to lapse.
     *
     * @return void
     */
    public function test_a_category_context_asks_the_capability_alone(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->book_course();
        $category = \context_coursecat::instance((int) $course->category);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->assertSame(
            'nopermissions',
            $this->answer(fn() => coursestaff::require_staff($category, 'mod/flexbook:addinstance'))
        );

        $manager = $this->getDataGenerator()->create_user();
        $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($managerrole, $manager->id, $category->id);
        $this->setUser($manager);
        $this->assertTrue(coursestaff::is_staff($category, 'mod/flexbook:addinstance'));
        $this->assertSame('allowed', $this->answer(fn() => coursestaff::require_staff($category, 'mod/flexbook:addinstance')));
    }

    /**
     * An editing service leaves a lapsed teacher's interaction in place; a learner still gets "no permission".
     *
     * mod_flexbook_delete is one of the services that authorise through actions::require_in_context(), which every
     * editing, report and course-wide action shares. Changes that must make it fail: require_in_context() asking the
     * capability alone after validate_context().
     *
     * @return void
     */
    public function test_an_editing_service_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $item = $this->create_item($flexbook);
        $args = ['contextid' => $flexbook->contextid, 'id' => (int) $item->id, 'cmid' => $flexbook->cmid];

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertSame('nopermission', $this->call('mod_flexbook_delete', $args), 'a learner keeps the old answer');

        $teacher = $this->lapsed_teacher($course, self::EDIT, $context);
        $this->assertSame('requireloginerror', $this->call('mod_flexbook_delete', $args));
        $this->assertTrue($DB->record_exists('flexbook_items', ['id' => $item->id]));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->call('mod_flexbook_delete', $args));
        $this->assertFalse($DB->record_exists('flexbook_items', ['id' => $item->id]));
    }

    /**
     * The course's defaults are not written by a lapsed teacher.
     *
     * mod_flexbook_save_defaults authorises through actions::require_course_capability(), which enters the course
     * context through require_in_context(). Changes that must make it fail: that rule asking the capability alone.
     *
     * @return void
     */
    public function test_a_course_service_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $flexbook] = $this->book_course();
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:manage');
        $args = [
            'contextid' => $flexbook->contextid,
            'courseid' => (int) $course->id,
            'defaults' => json_encode([['type' => 'richtext', 'xp' => 7]]),
        ];

        $this->assertSame('requireloginerror', $this->call('mod_flexbook_save_defaults', $args));
        $this->assertSame(0, $DB->count_records('flexbook_defaults', ['courseid' => $course->id]));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->call('mod_flexbook_save_defaults', $args));
        $this->assertSame(1, $DB->count_records('flexbook_defaults', ['courseid' => $course->id]));
    }

    /**
     * The door of the editor's own draft area (upload_file, draftupload.php) refuses a lapsed teacher.
     *
     * Changes that must make it fail: validate_edit_context() asking the capability alone.
     *
     * @return void
     */
    public function test_the_draft_area_door_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $teacher = $this->lapsed_teacher($course, self::EDIT, $context);

        $this->assertSame('requireloginerror', $this->answer(fn() => actions::validate_edit_context($flexbook->contextid)));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer(fn() => actions::validate_edit_context($flexbook->contextid)));
    }

    /**
     * The course-management door refuses a lapsed teacher, and keeps "no permission" for who lacks the capability.
     *
     * validate_manage_context() is public, so the class's own callers and subplugins may reach it.
     * Changes that must make it fail: it asking the capability alone.
     *
     * @return void
     */
    public function test_the_manage_door_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        $this->resetAfterTest();
        [$course] = $this->book_course();
        $coursecontextid = \context_course::instance($course->id)->id;

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertSame('nopermission', $this->answer(fn() => actions::validate_manage_context($coursecontextid)));

        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:manage');
        $this->assertSame('requireloginerror', $this->answer(fn() => actions::validate_manage_context($coursecontextid)));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer(fn() => actions::validate_manage_context($coursecontextid)));
    }

    /**
     * The report's paging and export services answer no row to a lapsed teacher.
     *
     * Changes that must make it fail: either service asking viewreport alone after validate_context().
     *
     * @return void
     */
    public function test_the_report_services_refuse_a_lapsed_teacher_let_in_as_a_guest(): void {
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:viewreport', $context);

        $this->assertSame('requireloginerror', $this->call('mod_flexbook_get_report_page', ['cmid' => $flexbook->cmid]));
        $this->assertSame(
            'requireloginerror',
            $this->call('mod_flexbook_get_report_export_chunk', ['cmid' => $flexbook->cmid])
        );

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->call('mod_flexbook_get_report_page', ['cmid' => $flexbook->cmid]));
        $this->assertSame('allowed', $this->call('mod_flexbook_get_report_export_chunk', ['cmid' => $flexbook->cmid]));
    }

    /**
     * A lapsed report editor deletes a learner's progress only as a learner may: not at all here.
     *
     * delete_progress lets anyone with :view delete their own rows where the activity allows it, and whoever edits
     * the report delete anyone's. Changes that must make it fail: the report-editor branch asking the capability
     * alone.
     *
     * @return void
     */
    public function test_delete_progress_treats_a_lapsed_report_editor_as_a_learner(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $row = $this->mark_done($flexbook, $this->create_item($flexbook), $learner);
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:editreport', $context);
        $args = [
            'contextid' => $flexbook->contextid,
            'cmid' => $flexbook->cmid,
            'recordids' => (string) $row->id,
            'courseid' => (int) $course->id,
        ];

        $this->assertSame('nopermission', $this->call('mod_flexbook_delete_progress', $args));
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $row->id]));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->call('mod_flexbook_delete_progress', $args));
        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $row->id]));
    }

    /**
     * A learner's XP is not overridden by a lapsed report editor, even past the service's own door.
     *
     * util::override_completion_xp() asks the rule itself, besides the service. Changes that must make it fail: it
     * asking editreport alone.
     *
     * @return void
     */
    public function test_override_xp_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $item = $this->create_item($flexbook, ['xp' => 10]);
        $row = $this->mark_done($flexbook, $item, $learner);
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:editreport', $context);
        $override = fn() => util::override_completion_xp($row->id, $item->id, $learner->id, $flexbook->contextid, 2);

        $this->assertSame('requireloginerror', $this->answer($override));
        $this->assertEquals(10, $DB->get_field('flexbook_completion', 'xp', ['id' => $row->id]));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer($override));
        $this->assertEquals(2, $DB->get_field('flexbook_completion', 'xp', ['id' => $row->id]));
    }

    /**
     * A lapsed report editor withdraws a learner's completion only as the learner might: not here.
     *
     * Changes that must make it fail: require_own_withdrawal_allowed() asking editreport alone.
     *
     * @return void
     */
    public function test_the_withdrawal_rule_treats_a_lapsed_report_editor_as_a_learner(): void {
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $item = $this->create_item($flexbook, ['completiontracking' => 'manual']);
        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:editreport', $context);
        $withdraw = fn() => util::require_own_withdrawal_allowed($cm, (int) $item->id, (int) $learner->id);

        $this->assertSame('nopermission', $this->answer($withdraw));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer($withdraw));
    }

    /**
     * Another user's data is not reached by a lapsed report reader.
     *
     * Changes that must make it fail: require_user_access() asking the capability alone.
     *
     * @return void
     */
    public function test_another_users_data_refuses_a_lapsed_reporter(): void {
        $this->resetAfterTest();
        [$course, , $context] = $this->book_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:viewreport', $context);

        $this->assertSame('requireloginerror', $this->answer(fn() => util::require_user_access($learner->id, $context)));
        $this->assertSame('allowed', $this->answer(fn() => util::require_user_access($teacher->id, $context)), 'own data');

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer(fn() => util::require_user_access($learner->id, $context)));
    }

    /**
     * A learner's log file is not read by a lapsed report reader.
     *
     * Changes that must make it fail: flexbook_can_access_log_file() asking viewreport alone.
     *
     * @return void
     */
    public function test_a_log_file_is_not_read_by_a_lapsed_reporter(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $logid = (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $learner->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:viewreport', $context);

        $this->assertFalse(flexbook_can_access_log_file($logid, $context, $flexbook->cmid));

        $this->reactivate($teacher, $course);
        $this->assertTrue(flexbook_can_access_log_file($logid, $context, $flexbook->cmid));
    }

    /**
     * The course's default end screen is not served to a lapsed teacher.
     *
     * Changes that must make it fail: the course branch of flexbook_pluginfile_resolve() asking the capability alone.
     *
     * @return void
     */
    public function test_the_course_end_screen_is_not_served_to_a_lapsed_teacher(): void {
        $this->resetAfterTest();
        [$course] = $this->book_course();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'mod_flexbook',
            'filearea' => 'endscreentext',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'a.txt',
        ], 'endscreentext 0');
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:manage');

        $this->assertSame('requireloginerror', $this->serve_course_end_screen($course));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->serve_course_end_screen($course));
    }

    /**
     * The format-text fragment runs no filter in a course for a lapsed teacher.
     *
     * Changes that must make it fail: its course branch asking :manage alone.
     *
     * @return void
     */
    public function test_the_format_text_fragment_refuses_a_lapsed_teacher_in_a_course(): void {
        $this->resetAfterTest();
        [$course] = $this->book_course();
        $coursecontext = \context_course::instance($course->id);
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:manage');
        $format = fn() => flexbook_output_fragment_format_text(['context' => $coursecontext, 'text' => '<p>x</p>']);

        $this->assertSame('requireloginerror', $this->answer($format));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer($format));
    }

    /**
     * The course settings form is not opened for a lapsed teacher: core's dynamic form submission asks its access.
     *
     * Changes that must make it fail: check_access_for_dynamic_submission() asking the capability alone.
     *
     * @return void
     */
    public function test_the_settings_form_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        $this->resetAfterTest();
        [$course] = $this->book_course();
        $teacher = $this->lapsed_teacher($course, 'mod/flexbook:manage');
        $data = ['contextid' => \context_course::instance($course->id)->id, 'courseid' => $course->id, 'id' => 0];
        $build = fn() => new \mod_flexbook\form\settings_form(null, null, 'post', '', null, true, $data, true);

        $this->assertSame('requireloginerror', $this->answer($build));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer($build));
    }

    /**
     * An interaction's form is not opened for a lapsed teacher.
     *
     * Every content type's form extends base_form, whose access check is the one core's dynamic form asks.
     * Changes that must make it fail: base_form asking :edit alone.
     *
     * @return void
     */
    public function test_an_interaction_form_refuses_a_lapsed_teacher_let_in_as_a_guest(): void {
        $this->resetAfterTest();
        [$course, $flexbook, $context] = $this->book_course();
        $item = $this->create_item($flexbook);
        $teacher = $this->lapsed_teacher($course, self::EDIT, $context);
        $data = ['id' => (int) $item->id, 'annotationid' => (int) $flexbook->id];
        $build = fn() => new \ivplugin_richtext\fbform(null, null, 'post', '', null, true, $data, true);

        $this->assertSame('requireloginerror', $this->answer($build));

        $this->reactivate($teacher, $course);
        $this->assertSame('allowed', $this->answer($build));
    }

    /**
     * Preview, which records no view and no progress, is not granted to a lapsed teacher.
     *
     * A boolean door: the rule's twin decides it. Changes that must make it fail: resolve_preview() asking the
     * capabilities alone.
     *
     * @return void
     */
    public function test_preview_is_not_granted_to_a_lapsed_teacher(): void {
        $this->resetAfterTest();
        [$course, , $context] = $this->book_course();
        $teacher = $this->lapsed_teacher($course, self::EDIT, $context);

        $this->assertFalse(util::resolve_preview(true, $context));

        $this->reactivate($teacher, $course);
        $this->assertTrue(util::resolve_preview(true, $context));
    }

    /**
     * A pack's file does not become a content bank item for a lapsed teacher.
     *
     * The pack import's own check; the service in front of it asks :edit through the same rule. Changes that must make
     * it fail: may_create_content_from_file() asking moodle/contentbank:access alone.
     *
     * @return void
     */
    public function test_a_pack_file_is_not_added_to_the_content_bank_by_a_lapsed_teacher(): void {
        $this->resetAfterTest();
        [$course] = $this->book_course();
        $coursecontext = \context_course::instance($course->id);
        $teacher = $this->lapsed_teacher($course, 'moodle/contentbank:access');
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($teacher->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => 'page.h5p',
        ], 'not a package');
        $method = new \ReflectionMethod(util::class, 'may_create_content_from_file');
        $may = fn() => $method->invoke(null, new \core_contentbank\contentbank(), $coursecontext, $file);

        $this->assertFalse($may());

        $this->reactivate($teacher, $course);
        $this->assertTrue($may());
    }

    /**
     * The course-management page, the report export and the interactions editor ask the rule in their text.
     *
     * Scripts PHPUnit cannot run; {@see every_staff_door_test} proves they ask no bare capability, and this that they
     * still ask the rule, after entering the course and before anything else.
     *
     * @return void
     */
    public function test_the_staff_scripts_ask_the_rule(): void {
        global $CFG;
        // Per script: the course entry, the rule, and a line the rule must come before.
        $pins = [
            'manage.php' => [
                'require_course_login($courseid);',
                "coursestaff::require_staff(\$coursecontext, 'mod/flexbook:manage');",
                '$PAGE->set_url(',
            ],
            'report_export.php' => [
                'require_login($course, false, $cm);',
                "coursestaff::require_staff(\$context, 'mod/flexbook:viewreport');",
                'require_sesskey();',
            ],
            'interactions.php' => [
                'require_login($course, true, $cm);',
                "if (!coursestaff::is_staff(\$modulecontext, 'mod/flexbook:edit')) {",
                '$stringman = get_string_manager();',
            ],
        ];
        foreach ($pins as $script => [$entry, $rule, $after]) {
            $text = file_get_contents($CFG->dirroot . '/mod/flexbook/' . $script);
            $positions = array_map(fn($needle) => strpos($text, $needle), [$entry, $rule, $after]);
            $this->assertNotContains(false, $positions, "$script lost a step of its door");
            $this->assertTrue($positions[0] < $positions[1] && $positions[1] < $positions[2], "$script asks the rule in order");
        }
    }
}

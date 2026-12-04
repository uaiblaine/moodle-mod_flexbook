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
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/interactivevideo/locallib.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * The rule for the source of a paste, caller by caller, beside the rule Interactive Video keeps for its import.
 *
 * This module's rule is a copy: the inherited one resolves an Interactive Video instance and asks that
 * module's capability, and no change made there reaches this class. Each case therefore puts one activity
 * of each module in the same course, in the same state, and asks both rules about the same caller. The
 * answer has to be the expected one and the same on both sides, so a rule tightened in one module and
 * not in the other fails here.
 *
 * The door that calls the rule is covered through the web service in external_authorisation_test.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'require_import_source_access')]
final class import_source_rule_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var string The answer of a rule that let the caller through. */
    private const ALLOWED = 'allowed';

    /** @var string The answer for a caller who may not enter the source course. */
    private const NO_COURSE = 'require_login_exception:requireloginerror';

    /** @var string The answer for a caller who cannot see the source activity. */
    private const NOT_VISIBLE = 'moodle_exception:activityiscurrentlyhidden';

    /** @var string The answer for a caller who may not edit the source activity. */
    private const NO_CAPABILITY = 'required_capability_exception:nopermissions';

    /**
     * Callers, the state of the source, and the answer both rules must give.
     *
     * @return array
     */
    public static function callers(): array {
        return [
            'an active editor' => ['editor', 'plain', self::ALLOWED],
            'an editor whose enrolment is suspended' => ['suspendededitor', 'plain', self::NO_COURSE],
            'an editor whose enrolment has ended' => ['endededitor', 'plain', self::NO_COURSE],
            'a category manager who is not enrolled' => ['categorymanager', 'plain', self::ALLOWED],
            'somebody with no enrolment and no role' => ['stranger', 'plain', self::NO_CAPABILITY],
            'a learner' => ['learner', 'plain', self::NO_CAPABILITY],
            'a learner whose role may edit' => ['editinglearner', 'plain', self::ALLOWED],
            'a learner whose role may edit, hidden activity' => ['editinglearner', 'hiddenactivity', self::NOT_VISIBLE],
            'a learner whose role may edit, unmet restriction' => ['editinglearner', 'restrictedactivity', self::NOT_VISIBLE],
            'a learner whose role may edit, hidden course' => ['editinglearner', 'hiddencourse', self::NO_COURSE],
            'an active editor, hidden activity' => ['editor', 'hiddenactivity', self::ALLOWED],
            'an active editor, hidden course' => ['editor', 'hiddencourse', self::ALLOWED],
            'an editor whose enrolment is suspended, guest access open' => ['suspendededitor', 'guestopen', self::NO_COURSE],
            'an editor whose enrolment has ended, guest access open' => ['endededitor', 'guestopen', self::NO_COURSE],
            'somebody with no enrolment and no role, guest access open' => ['stranger', 'guestopen', self::NO_CAPABILITY],
            'an active editor, guest access open' => ['editor', 'guestopen', self::ALLOWED],
            'a category manager who is not enrolled, guest access open' => ['categorymanager', 'guestopen', self::ALLOWED],
        ];
    }

    /**
     * Create the caller of one case.
     *
     * @param string $kind The kind of caller, as the provider names it.
     * @param \stdClass $course The source course.
     * @return \stdClass The user.
     */
    private function caller(string $kind, \stdClass $course): \stdClass {
        global $DB;
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $coursecontext = \context_course::instance($course->id);
        $enrol = function (string $role) use ($generator, $user, $course): int {
            global $DB;
            $generator->enrol_user($user->id, $course->id, $role);
            return (int) $DB->get_field_sql(
                "SELECT ue.id
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = :courseid AND ue.userid = :userid",
                ['courseid' => $course->id, 'userid' => $user->id],
                MUST_EXIST
            );
        };
        switch ($kind) {
            case 'editor':
                $enrol('editingteacher');
                break;
            case 'suspendededitor':
                $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['id' => $enrol('editingteacher')]);
                break;
            case 'endededitor':
                $DB->set_field('user_enrolments', 'timeend', time() - HOURSECS, ['id' => $enrol('editingteacher')]);
                break;
            case 'categorymanager':
                $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
                role_assign($managerrole, $user->id, \context_coursecat::instance($course->category)->id);
                break;
            case 'learner':
                $enrol('student');
                break;
            case 'editinglearner':
                $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
                assign_capability('mod/flexbook:edit', CAP_ALLOW, $studentrole, $coursecontext->id, true);
                assign_capability('mod/interactivevideo:edit', CAP_ALLOW, $studentrole, $coursecontext->id, true);
                $enrol('student');
                break;
            case 'stranger':
                break;
            default:
                throw new \coding_exception("Unknown caller: {$kind}");
        }
        return $user;
    }

    /**
     * Put the source course and its two activities in the state of one case.
     *
     * @param string $state The state, as the provider names it.
     * @param \stdClass $course The source course.
     * @param array $cmids The course module ids of the two activities.
     * @return void
     */
    private function apply_state(string $state, \stdClass $course, array $cmids): void {
        global $DB;
        switch ($state) {
            case 'plain':
                return;
            case 'hiddenactivity':
                foreach ($cmids as $cmid) {
                    set_coursemodule_visible($cmid, 0);
                }
                break;
            case 'restrictedactivity':
                foreach ($cmids as $cmid) {
                    $DB->set_field('course_modules', 'availability', json_encode([
                        'op' => '&',
                        'c' => [['type' => 'date', 'd' => '>=', 't' => time() + DAYSECS]],
                        'showc' => [false],
                    ]), ['id' => $cmid]);
                }
                break;
            case 'hiddencourse':
                $DB->set_field('course', 'visible', 0, ['id' => $course->id]);
                break;
            case 'guestopen':
                // A guest method with no password: core admits anybody without an active enrolment as a temporary
                // guest, an editor whose own enrolment lapsed included.
                $guest = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
                $DB->set_field('enrol', 'password', '', ['id' => $guest->id]);
                enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
                break;
            default:
                throw new \coding_exception("Unknown state: {$state}");
        }
        rebuild_course_cache($course->id, true);
    }

    /**
     * What a rule answers: that it let the caller through, or the exception it threw and its error code.
     *
     * The exception is named without its namespace, which core has moved these classes into.
     *
     * @param callable $rule The call of the rule.
     * @return string
     */
    private function answer(callable $rule): string {
        try {
            $rule();
            return self::ALLOWED;
        } catch (\moodle_exception $e) {
            return (new \ReflectionClass($e))->getShortName() . ':' . $e->errorcode;
        }
    }

    /**
     * This module's rule gives the expected answer, and Interactive Video's gives the same one.
     *
     * @param string $kind The kind of caller.
     * @param string $state The state of the source course and activity.
     * @param string $expected The answer both rules must give.
     * @return void
     */
    #[DataProvider('callers')]
    public function test_the_rule_answers_as_interactive_video_does(string $kind, string $state, string $expected): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['category' => $generator->create_category()->id]);
        $flexbook = $this->create_flexbook([], $course);
        $video = $generator->get_plugin_generator('mod_interactivevideo')->create_instance(['course' => $course->id]);
        $this->apply_state($state, $course, [$flexbook->cmid, $video->cmid]);
        $this->setUser($this->caller($kind, $course));
        $pagecourse = (int) $PAGE->course->id;
        if ($state === 'guestopen' && in_array($kind, ['suspendededitor', 'endededitor'], true)) {
            // The convenient facts answer yes for this editor: the role, and core's way in as a temporary guest.
            $coursecontext = \context_course::instance($course->id);
            $this->assertTrue(has_capability('mod/flexbook:edit', $coursecontext), 'Precondition: the role survives.');
            $this->assertTrue(can_access_course($course, null, '', true), 'Precondition: core lets them in as a guest.');
        }

        $own = $this->answer(fn() => util::require_import_source_access($flexbook->id));
        $twin = $this->answer(fn() => \interactivevideo_util::require_import_source_access($video->id));

        $this->assertSame($expected, $own);
        $this->assertSame(
            $twin,
            $own,
            'Interactive Video answers this caller differently: port the change to util::require_import_source_access().'
        );
        $this->assertSame($pagecourse, (int) $PAGE->course->id, 'The rule moved the page to the source course.');
    }

    /**
     * The rule answers with the source it resolved, and resolves this module's instance, not the host's.
     *
     * An Interactive Video activity created first takes the same instance id in its own table, so a rule
     * that resolved the id there would answer with that activity.
     *
     * @return void
     */
    public function test_the_rule_resolves_a_flexbook_instance(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $video = $generator->get_plugin_generator('mod_interactivevideo')->create_instance(['course' => $course->id]);
        $flexbook = $this->create_flexbook([], $course);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));

        [$cm, $context] = util::require_import_source_access($flexbook->id);

        $this->assertSame((int) $flexbook->cmid, (int) $cm->id);
        $this->assertNotSame((int) $video->cmid, (int) $cm->id);
        $this->assertSame((int) $flexbook->contextid, (int) $context->id);
    }
}

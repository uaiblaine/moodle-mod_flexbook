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
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/lib.php');

/**
 * Under separate groups, another learner's data is reached only across a shared group.
 *
 * The actor is a group tutor: a role holding viewreport and editreport but not
 * moodle/site:accessallgroups, a member of group A. Each web service is refused for the learner of
 * group B and answered for the learner of group A, which is the control. Web service tests run in
 * separate processes, as in external_authorisation_test.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\external\actions::class)]
#[CoversMethod(\mod_flexbook\util::class, 'require_user_access')]
#[CoversMethod(\mod_flexbook\util::class, 'learner_in_visible_group')]
#[CoversMethod(\mod_flexbook\util::class, 'require_learner_in_visible_group')]
#[CoversFunction('flexbook_can_access_log_file')]
final class group_isolation_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass The tutor, a member of group A, without moodle/site:accessallgroups. */
    private $tutor;

    /** @var \stdClass A learner in group A. */
    private $learnera;

    /** @var \stdClass A learner in group B. */
    private $learnerb;

    /** @var \stdClass A learner in no group. */
    private $learnern;

    /** @var int The tutor's role. */
    private $tutorroleid;

    /**
     * Two groups, a tutor and a learner in A, a learner in B, a learner in none.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->course = $generator->create_course();
        $groupa = $generator->create_group(['courseid' => $this->course->id]);
        $groupb = $generator->create_group(['courseid' => $this->course->id]);

        // A role built for the purpose, so nothing but these three capabilities is held.
        $this->tutorroleid = (int) create_role('Group tutor', 'fbgrouptutor', '');
        $system = \context_system::instance()->id;
        foreach (['view', 'viewreport', 'editreport'] as $cap) {
            assign_capability('mod/flexbook:' . $cap, CAP_ALLOW, $this->tutorroleid, $system);
        }

        $this->tutor = $generator->create_user();
        $generator->enrol_user($this->tutor->id, $this->course->id, $this->tutorroleid);
        $this->learnera = $generator->create_and_enrol($this->course, 'student');
        $this->learnerb = $generator->create_and_enrol($this->course, 'student');
        $this->learnern = $generator->create_and_enrol($this->course, 'student');

        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->tutor->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->learnera->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->learnerb->id]);
    }

    /**
     * An activity in a group mode, with one interaction.
     *
     * @param int $groupmode SEPARATEGROUPS, VISIBLEGROUPS or NOGROUPS.
     * @return array [\stdClass flexbook, \context_module context, \stdClass item]
     */
    private function activity(int $groupmode = SEPARATEGROUPS): array {
        $flexbook = $this->create_flexbook([], $this->course, ['groupmode' => $groupmode]);
        $item = $this->create_item($flexbook);
        return [$flexbook, \context_module::instance($flexbook->cmid), $item];
    }

    /**
     * A completion row with the interaction done, and one log row of it with an attached file.
     *
     * @param \stdClass $flexbook The activity.
     * @param \stdClass $item The interaction.
     * @param int $userid The learner.
     * @return array [int completion id, int log id]
     */
    private function seed(\stdClass $flexbook, \stdClass $item, int $userid): array {
        global $DB;
        $completionid = (int) $DB->insert_record('flexbook_completion', (object) [
            'cmid' => $flexbook->cmid,
            'courseid' => $flexbook->courseid,
            'userid' => $userid,
            'timecreated' => time(),
            'completeditems' => json_encode([(string) $item->id]),
            'completiondetails' => json_encode([$this->completion_details($item->id)]),
            'completionpercentage' => 100,
            'xp' => 10,
        ]);
        $logid = (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $userid,
            'cmid' => $flexbook->cmid,
            'annotationid' => $item->id,
            'completionid' => $completionid,
            'char1' => 'richtext',
            'text1' => 'answer',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'attachments',
            'itemid' => $logid,
            'filepath' => '/',
            'filename' => 'answer.txt',
        ], 'answer');
        return [$completionid, $logid];
    }

    /**
     * Run a call and return the error code it was refused with, or null when it was answered.
     *
     * @param callable $call The call.
     * @return string|null
     */
    private function refusal(callable $call): ?string {
        try {
            $call();
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return null;
    }

    /**
     * The row of a completion record, for comparing before and after a refused write.
     *
     * @param int $completionid The record.
     * @return \stdClass
     */
    private function completion_row(int $completionid): \stdClass {
        global $DB;
        return $DB->get_record('flexbook_completion', ['id' => $completionid], '*', MUST_EXIST);
    }

    /**
     * save_progress for another learner: refused across groups, and nothing is written for them.
     *
     * @return void
     */
    public function test_save_progress(): void {
        global $DB;
        [$flexbook, , $item] = $this->activity();
        $this->setUser($this->tutor);
        $save = fn(int $uid) => actions::save_progress(
            $flexbook->contextid,
            $item->id,
            true,
            $uid,
            100,
            0,
            0,
            1,
            10,
            '[]',
            $this->completion_details($item->id),
            '',
            'richtext',
            $flexbook->cmid,
            0,
            0,
            $flexbook->courseid
        );

        $this->assertSame('groupnotamember', $this->refusal(fn() => $save((int) $this->learnerb->id)));
        $this->assertFalse($DB->record_exists('flexbook_completion', ['userid' => $this->learnerb->id]));

        $save((int) $this->learnera->id);
        $this->assertTrue($DB->record_exists('flexbook_completion', ['userid' => $this->learnera->id]), 'control');
    }

    /**
     * save_interaction_data on another learner's record: refused across groups, the record intact.
     *
     * @return void
     */
    public function test_save_interaction_data(): void {
        [$flexbook, , $item] = $this->activity();
        [$completiona] = $this->seed($flexbook, $item, (int) $this->learnera->id);
        [$completionb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $before = $this->completion_row($completionb);
        $this->setUser($this->tutor);
        $save = fn(int $id) => actions::save_interaction_data($flexbook->contextid, $id, '{}', 7);

        $this->assertSame('groupnotamember', $this->refusal(fn() => $save($completionb)));
        $this->assertEquals($before, $this->completion_row($completionb));

        $save($completiona);
        $this->assertEquals(7, (int) $this->completion_row($completiona)->lastviewed, 'control: own group');
    }

    /**
     * get_logs: a list naming a learner of another group is refused whole.
     *
     * @return void
     */
    public function test_get_logs(): void {
        [$flexbook, , $item] = $this->activity();
        $this->seed($flexbook, $item, (int) $this->learnera->id);
        $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $this->setUser($this->tutor);
        $read = fn(array $ids) => actions::get_logs($flexbook->contextid, implode(',', $ids), $item->id);

        $logs = json_decode($read([(int) $this->learnera->id])['data']);
        $this->assertSame([(int) $this->learnera->id], array_map(fn($log) => (int) $log->userid, $logs), 'control');
        $this->assertSame(
            'groupnotamember',
            $this->refusal(fn() => $read([(int) $this->learnera->id, (int) $this->learnerb->id]))
        );
    }

    /**
     * save_log for another learner: refused across groups, and nothing is written for them.
     *
     * @return void
     */
    public function test_save_log(): void {
        global $DB;
        [$flexbook, , $item] = $this->activity();
        $this->setUser($this->tutor);
        $write = fn(int $userid) => actions::save_log(
            $flexbook->contextid,
            $userid,
            $item->id,
            $flexbook->cmid,
            json_encode(['text1' => 'written by the tutor', 'char1' => 'richtext'])
        );

        $this->assertSame('groupnotamember', $this->refusal(fn() => $write((int) $this->learnerb->id)));
        $this->assertFalse($DB->record_exists('flexbook_log', ['userid' => $this->learnerb->id]));

        $write((int) $this->learnera->id);
        $this->assertTrue($DB->record_exists('flexbook_log', ['userid' => $this->learnera->id]), 'control');
    }

    /**
     * delete_progress: a batch naming a learner of another group deletes nothing.
     *
     * @return void
     */
    public function test_delete_progress(): void {
        global $DB;
        [$flexbook, , $item] = $this->activity();
        [$completiona] = $this->seed($flexbook, $item, (int) $this->learnera->id);
        [$completionb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $this->setUser($this->tutor);
        $delete = fn(array $ids) => actions::delete_progress($flexbook->contextid, $flexbook->cmid, implode(',', $ids), 0);

        $this->assertSame('groupnotamember', $this->refusal(fn() => $delete([$completionb])));
        $this->assertSame('groupnotamember', $this->refusal(fn() => $delete([$completiona, $completionb])));
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $completiona]));
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $completionb]));

        $delete([$completiona]);
        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $completiona]), 'control: own group');
    }

    /**
     * delete_completion_data: refused across groups, and the other learner's row is intact.
     *
     * @return void
     */
    public function test_delete_completion_data(): void {
        global $DB;
        [$flexbook, , $item] = $this->activity();
        [$completiona, $loga] = $this->seed($flexbook, $item, (int) $this->learnera->id);
        [$completionb, $logb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $before = $this->completion_row($completionb);
        $this->setUser($this->tutor);
        $clear = fn(int $id, int $userid) => actions::delete_completion_data($flexbook->contextid, $id, $item->id, $userid);

        $this->assertSame('groupnotamember', $this->refusal(fn() => $clear($completionb, (int) $this->learnerb->id)));
        $this->assertEquals($before, $this->completion_row($completionb));
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $logb]));

        $clear($completiona, (int) $this->learnera->id);
        $this->assertFalse($DB->record_exists('flexbook_log', ['id' => $loga]), 'control: own group');
    }

    /**
     * override_completion_xp: refused across groups, and the other learner's XP is intact.
     *
     * @return void
     */
    public function test_override_completion_xp(): void {
        [$flexbook, , $item] = $this->activity();
        [$completiona] = $this->seed($flexbook, $item, (int) $this->learnera->id);
        [$completionb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $before = $this->completion_row($completionb);
        $this->setUser($this->tutor);
        $override = fn(int $id, int $userid) => actions::override_completion_xp($flexbook->contextid, $id, $item->id, $userid, 4);

        $this->assertSame('groupnotamember', $this->refusal(fn() => $override($completionb, (int) $this->learnerb->id)));
        $this->assertEquals($before, $this->completion_row($completionb));

        $override($completiona, (int) $this->learnera->id);
        $this->assertEquals(4, (float) $this->completion_row($completiona)->xp, 'control: own group');
    }

    /**
     * The log file gate: the tutor downloads the files of their group's learner and not the other's.
     *
     * @return void
     */
    public function test_log_files(): void {
        [$flexbook, $context, $item] = $this->activity();
        [, $loga] = $this->seed($flexbook, $item, (int) $this->learnera->id);
        [, $logb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $this->setUser($this->tutor);

        $this->assertTrue(flexbook_can_access_log_file($loga, $context, $flexbook->cmid), 'control');
        $this->assertFalse(flexbook_can_access_log_file($logb, $context, $flexbook->cmid));
    }

    /**
     * Under visible groups the same tutor reaches the other group's learner.
     *
     * @return void
     */
    public function test_visible_groups_restrict_nothing(): void {
        [$flexbook, $context, $item] = $this->activity(VISIBLEGROUPS);
        [$completionb, $logb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $this->setUser($this->tutor);
        $learnerb = (int) $this->learnerb->id;

        $this->assertNull($this->refusal(fn() => util::require_user_access($learnerb, $context)));
        $this->assertTrue(flexbook_can_access_log_file($logb, $context, $flexbook->cmid));
        actions::override_completion_xp($flexbook->contextid, $completionb, $item->id, $learnerb, 4);
        $this->assertEquals(4, (float) $this->completion_row($completionb)->xp);
    }

    /**
     * Under separate groups a learner still reads and writes their own data.
     *
     * @return void
     */
    public function test_learner_keeps_their_own_data(): void {
        [$flexbook, $context, $item] = $this->activity();
        [$completionb, $logb] = $this->seed($flexbook, $item, (int) $this->learnerb->id);
        $this->setUser($this->learnerb);
        $own = (int) $this->learnerb->id;

        // The precondition: a learner cannot see across groups either.
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $context));
        $logs = json_decode(actions::get_logs($flexbook->contextid, (string) $own, $item->id)['data']);
        $this->assertSame([$own], array_map(fn($log) => (int) $log->userid, $logs));
        actions::save_interaction_data($flexbook->contextid, $completionb, '{}', 3);
        $this->assertEquals(3, (int) $this->completion_row($completionb)->lastviewed);
        $this->assertTrue(flexbook_can_access_log_file($logb, $context, $flexbook->cmid));
    }

    /**
     * A learner in no group is out of a tutor's reach, and within reach of one with access to all groups.
     *
     * @return void
     */
    public function test_learner_in_no_group(): void {
        [$flexbook, $context, $item] = $this->activity();
        [, $logn] = $this->seed($flexbook, $item, (int) $this->learnern->id);
        $this->setUser($this->tutor);
        $learnern = (int) $this->learnern->id;

        $this->assertSame('groupnotamember', $this->refusal(fn() => util::require_user_access($learnern, $context)));
        $this->assertFalse(flexbook_can_access_log_file($logn, $context, $flexbook->cmid));

        assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $this->tutorroleid, $context->id, true);
        $this->assertNull($this->refusal(fn() => util::require_user_access($learnern, $context)), 'control');
        $this->assertTrue(flexbook_can_access_log_file($logn, $context, $flexbook->cmid), 'control');
    }

    /**
     * A learner in no group still deletes their own progress, which is checked against the record's owner.
     *
     * @return void
     */
    public function test_learner_in_no_group_keeps_their_own_data(): void {
        global $DB;
        $flexbook = $this->create_flexbook(
            ['displayoptions' => json_encode(['beforecompletionbehavior' => ['allowdeleteprogress' => 1]])],
            $this->course,
            ['groupmode' => SEPARATEGROUPS]
        );
        $item = $this->create_item($flexbook);
        [$completionn] = $this->seed($flexbook, $item, (int) $this->learnern->id);
        $own = (int) $this->learnern->id;
        $this->setUser($this->learnern);

        // The precondition: core hides this learner even from themselves, sharing no group with anyone.
        $cm = get_fast_modinfo($this->course)->get_cm($flexbook->cmid);
        $this->assertFalse(groups_user_groups_visible($this->course, $own, $cm));

        actions::delete_progress($flexbook->contextid, $flexbook->cmid, (string) $completionn, 0);
        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $completionn]));
    }

    /**
     * Preview acts as the guest account, which is nobody's learner and stays reachable.
     *
     * @return void
     */
    public function test_preview_guest_is_not_restricted(): void {
        global $CFG;
        [, $context] = $this->activity();
        $this->setUser($this->tutor);

        $this->assertNull($this->refusal(fn() => util::require_user_access((int) $CFG->siteguest, $context)));
    }

    /**
     * The activity's rule is the host's: both answer the same for every kind of user.
     *
     * @return void
     */
    public function test_rule_is_the_hosts_rule(): void {
        global $CFG;
        [, $context] = $this->activity();
        $this->setUser($this->tutor);

        $users = [
            'same group' => (int) $this->learnera->id,
            'other group' => (int) $this->learnerb->id,
            'no group' => (int) $this->learnern->id,
            'caller' => (int) $this->tutor->id,
            'guest' => (int) $CFG->siteguest,
        ];
        $answers = [];
        foreach ($users as $label => $userid) {
            $answers[$label] = util::learner_in_visible_group($context, $userid);
            $this->assertSame(
                \mod_interactivevideo\local\group_visibility::user_visible($context, $userid),
                $answers[$label],
                $label
            );
        }
        // The control: the answers are not all the same, so agreement is not a constant.
        $this->assertTrue($answers['same group']);
        $this->assertFalse($answers['other group']);
        $this->assertFalse($answers['no group']);
        $this->assertTrue($answers['caller']);
        $this->assertTrue($answers['guest']);
    }
}

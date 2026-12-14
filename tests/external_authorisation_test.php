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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests that every web service write is authorised against the record it lands on.
 *
 * The shape each of these reproduces is the same: the caller holds the capability in one activity
 * and names a record belonging to another. The attacker is deliberately enrolled in the victim's
 * course as a student, so require_login() is satisfied there and the capability check is the only
 * thing that can refuse — otherwise the test would pass for the wrong reason.
 *
 * The isolation is a precaution, not a requirement. mod_flexbook\external\actions imports the
 * namespaced core_external classes, which every supported branch has, and so never reaches
 * lib/externallib.php, the file that from Moodle 4.6 refuses to be included by a test running in
 * the shared process.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\external\actions::class)]
#[CoversMethod(\mod_flexbook\util::class, 'require_import_source_access')]
final class external_authorisation_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity the caller may edit. */
    private $own;

    /** @var \stdClass The activity in another course, which they may not edit. */
    private $victim;

    /** @var \stdClass The interaction belonging to the victim activity. */
    private $victimitem;

    /** @var \stdClass A teacher holding edit on $own and only student access on $victim. */
    private $teacher;

    /**
     * Two courses, one activity in each, and a teacher with editing rights in only one of them.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->own = $this->create_flexbook();
        $this->victim = $this->create_flexbook();
        $this->victimitem = $this->create_item($this->victim, ['title' => 'Untouched']);

        $this->teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->own->courseid, 'editingteacher');
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->victim->courseid, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * Enrol a fresh learner on the caller's own activity.
     *
     * @return \stdClass The user record.
     */
    private function enrolled_learner(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $this->own->courseid, 'student');
        return $user;
    }

    /**
     * Post a progress save through the web service.
     *
     * @param \stdClass $item The interaction being marked done.
     * @param int $uid The user id the request claims the progress belongs to.
     * @return array The web service result.
     */
    private function post_progress(\stdClass $item, $uid): array {
        return actions::save_progress(
            $this->own->contextid,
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
            $this->own->cmid,
            0,
            0,
            $this->own->courseid
        );
    }

    /**
     * The capability the caller holds in their own course must not reach another course's item.
     *
     * @return void
     */
    public function test_quick_edit_refuses_an_item_in_another_course(): void {
        global $DB;

        // The control: the same call against their own activity works, so a refusal below is the
        // authorisation and not a broken fixture.
        $ownitem = $this->create_item($this->own, ['title' => 'Before']);
        actions::quick_edit($this->own->contextid, $ownitem->id, 'title', 'After');
        $this->assertSame('After', $DB->get_field('flexbook_items', 'title', ['id' => $ownitem->id]));

        try {
            actions::quick_edit($this->own->contextid, $this->victimitem->id, 'title', 'Owned');
            $this->fail('Editing an interaction of another course should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame(
                'Untouched',
                $DB->get_field('flexbook_items', 'title', ['id' => $this->victimitem->id])
            );
        }
    }

    /**
     * The reusable API refuses an item of another activity on its own, whoever called it.
     *
     * Called directly, so no caller's check stands in front of it.
     *
     * @return void
     */
    public function test_util_quick_edit_ties_the_item_to_the_context_it_is_given(): void {
        global $DB;

        $item = $this->create_item($this->own, ['title' => 'Before']);

        try {
            util::quick_edit($item->id, 'title', 'Owned', $this->victim->contextid);
            $this->fail('A context of another activity should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
        $this->assertSame('Before', $DB->get_field('flexbook_items', 'title', ['id' => $item->id]));

        // The control: the activity's own context changes the field.
        util::quick_edit($item->id, 'title', 'After', $this->own->contextid);
        $this->assertSame('After', $DB->get_field('flexbook_items', 'title', ['id' => $item->id]));
    }

    /**
     * Run a staff clear through the real door and return the error code, or 'allowed'.
     *
     * @param int $recordid The completion record.
     * @param int $itemid The interaction named.
     * @param \stdClass $learner The record's owner.
     * @return string
     */
    private function staff_clear(int $recordid, int $itemid, \stdClass $learner): string {
        $this->setUser($this->teacher);
        $_POST['sesskey'] = sesskey();
        $result = \core_external\external_api::call_external_function('mod_flexbook_delete_completion_data', [
            'contextid' => $this->own->contextid,
            'id' => $recordid,
            'itemid' => $itemid,
            'userid' => $learner->id,
        ]);
        return $result['error'] ? $result['exception']->errorcode : 'allowed';
    }

    /**
     * A staff clear says the same thing for another activity's interaction and for an id that never existed.
     *
     * Controls: an interaction of the record's own activity, and a deleted one the record names, are cleared.
     *
     * @return void
     */
    public function test_staff_clear_is_no_existence_oracle(): void {
        global $DB;

        $learner = $this->enrolled_learner();
        $record = util::get_or_create_progress($this->own->cmid, $learner->id, $this->own->courseid);
        $ownitem = $this->create_item($this->own);
        $gone = $this->create_item($this->own);
        $details = [json_encode(['id' => (int) $gone->id, 'timecompleted' => 1000])];
        $DB->set_field('flexbook_completion', 'completeditems', json_encode([(string) $gone->id]), ['id' => $record->id]);
        $DB->set_field('flexbook_completion', 'completiondetails', json_encode($details), ['id' => $record->id]);
        $DB->delete_records('flexbook_items', ['id' => $gone->id]);
        $before = $DB->get_record('flexbook_completion', ['id' => $record->id]);

        $never = (int) $DB->get_field_sql('SELECT MAX(id) FROM {flexbook_items}') + 1000;
        $foreign = $this->staff_clear((int) $record->id, (int) $this->victimitem->id, $learner);
        $missing = $this->staff_clear((int) $record->id, $never, $learner);
        $this->assertSame('invalidrecord', $foreign);
        $this->assertSame($foreign, $missing);
        $this->assertEquals($before, $DB->get_record('flexbook_completion', ['id' => $record->id]));

        // Control: a deleted interaction the record names is accepted and its detail becomes a tombstone.
        $this->assertSame('allowed', $this->staff_clear((int) $record->id, (int) $gone->id, $learner));
        $after = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertSame([], json_decode($after->completeditems));
        $detail = json_decode(json_decode($after->completiondetails)[0]);
        $this->assertTrue($detail->deleted);
        $this->assertSame((int) $gone->id, (int) $detail->id);

        // Control: an existing interaction of the record's own activity is accepted.
        $this->assertSame('allowed', $this->staff_clear((int) $record->id, (int) $ownitem->id, $learner));
    }

    /**
     * A malformed completion column names nothing, so a missing id is refused rather than accepted.
     *
     * @return void
     */
    public function test_staff_clear_ignores_malformed_completion_columns(): void {
        global $DB;

        $learner = $this->enrolled_learner();
        $record = util::get_or_create_progress($this->own->cmid, $learner->id, $this->own->courseid);
        $DB->set_field('flexbook_completion', 'completeditems', '{not json', ['id' => $record->id]);
        $DB->set_field('flexbook_completion', 'completiondetails', '"nope"', ['id' => $record->id]);

        $this->assertSame('invalidrecord', $this->staff_clear((int) $record->id, 987654, $learner));
    }

    /**
     * The field name no longer carries anything that could be a statement fragment.
     *
     * The refusal has to come from the parameter declaration rather than from the allowlist behind
     * it. Both raise invalid_parameter_exception, so a test that only names the exception type
     * passes just as well with the parameter left as PARAM_TEXT — which is what an earlier draft of
     * this test did. The allowlist's own message is what tells the two apart.
     *
     * @return void
     */
    public function test_quick_edit_parameter_rejects_statement_punctuation(): void {
        $item = $this->create_item($this->own);

        try {
            actions::quick_edit($this->own->contextid, $item->id, "title'; DROP TABLE x; --", 'x');
            $this->fail('A field name carrying statement punctuation should have been refused.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringNotContainsString(
                'Not a writable interaction field',
                $e->getMessage() . ' ' . (string) $e->debuginfo,
                'The field name reached the allowlist, so the parameter type is still permissive.'
            );
        }
    }

    /**
     * The same for the item duplication and deletion endpoints.
     *
     * @return void
     */
    public function test_duplicate_and_delete_refuse_an_item_in_another_course(): void {
        global $DB;

        $before = $DB->count_records('flexbook_items', ['cmid' => $this->victim->cmid]);

        try {
            actions::duplicate($this->own->contextid, $this->victimitem->id);
            $this->fail('Duplicating an interaction of another course should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame($before, $DB->count_records('flexbook_items', ['cmid' => $this->victim->cmid]));
        }

        try {
            actions::delete($this->own->contextid, $this->victimitem->id, $this->victim->cmid);
            $this->fail('Deleting an interaction of another course should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertTrue($DB->record_exists('flexbook_items', ['id' => $this->victimitem->id]));
        }
    }

    /**
     * The navigation order of another course's activity is not the caller's to rewrite.
     *
     * @return void
     */
    public function test_update_sequence_refuses_another_courses_instance(): void {
        global $DB;

        // The control: their own instance takes the write.
        $ownitem = $this->create_item($this->own);
        actions::update_sequence($this->own->contextid, $this->own->id, (string) $ownitem->id);
        $this->assertSame(
            (string) $ownitem->id,
            (string) $DB->get_field('flexbook', 'sequence', ['id' => $this->own->id])
        );

        try {
            actions::update_sequence($this->own->contextid, $this->victim->id, (string) $this->victimitem->id);
            $this->fail('Rewriting the sequence of another course should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('', (string) $DB->get_field('flexbook', 'sequence', ['id' => $this->victim->id]));
        }
    }

    /**
     * A learner may not post progress under somebody else's user id.
     *
     * @return void
     */
    public function test_save_progress_refuses_another_users_id(): void {
        global $DB;

        $item = $this->create_item($this->own);
        $learner = $this->enrolled_learner();
        $other = $this->enrolled_learner();
        $this->setUser($learner);

        // The control: saving their own progress works, so the refusal below is about the user id.
        $this->post_progress($item, $learner->id);
        $this->assertTrue($DB->record_exists('flexbook_completion', [
            'cmid' => $this->own->cmid,
            'userid' => $learner->id,
        ]));

        try {
            $this->post_progress($item, $other->id);
            $this->fail('Saving progress for another learner should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertFalse($DB->record_exists('flexbook_completion', ['userid' => $other->id]));
        }
    }

    /**
     * A non-editing teacher of the caller's own course who may read the report there and nothing more.
     *
     * Staff with an active enrolment, holding "View report" and not "Edit report" in the activity, so
     * every guard on a write for another learner admits them except the capability it asks.
     *
     * @return \stdClass The user record, already set as the current user.
     */
    private function report_reader(): \stdClass {
        global $DB;
        $reader = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($reader->id, $this->own->courseid, 'teacher');
        $teacherrole = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability(
            'mod/flexbook:viewreport',
            CAP_ALLOW,
            $teacherrole,
            \context_course::instance($this->own->courseid)->id
        );
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($reader);
        $context = \context::instance_by_id($this->own->contextid);
        $this->assertTrue(has_capability('mod/flexbook:viewreport', $context));
        $this->assertFalse(has_capability('mod/flexbook:editreport', $context));
        return $reader;
    }

    /**
     * Give the non-editing teacher role "Edit report" in the caller's own course: the controls' change.
     *
     * @param \stdClass $reader The report reader, set as the current user again.
     * @return void
     */
    private function grant_editreport(\stdClass $reader): void {
        global $DB;
        $teacherrole = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability(
            'mod/flexbook:editreport',
            CAP_ALLOW,
            $teacherrole,
            \context_course::instance($this->own->courseid)->id
        );
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($reader);
        $this->assertTrue(has_capability('mod/flexbook:editreport', \context::instance_by_id($this->own->contextid)));
    }

    /**
     * Assert a call is refused for lacking "Edit report", and nothing else.
     *
     * @param callable $call The web service call.
     * @param string $name The call's name, for the failure message.
     * @return void
     */
    private function assert_refused_without_editreport(callable $call, string $name): void {
        try {
            $call();
            $this->fail("$name for another learner was accepted on View report alone.");
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_capability_string('mod/flexbook:editreport'), $e->a, $name);
        }
    }

    /**
     * Saving progress or a log for another learner is a write on their report: "View report" does not admit it.
     *
     * @return void
     */
    public function test_progress_and_log_for_another_learner_need_editreport(): void {
        global $DB;

        $item = $this->create_item($this->own);
        $learner = $this->enrolled_learner();
        $reader = $this->report_reader();
        $savelog = fn() => actions::save_log(
            $this->own->contextid,
            $learner->id,
            $item->id,
            $this->own->cmid,
            json_encode(['text1' => 'written by the reader'])
        );

        $this->assert_refused_without_editreport(fn() => $this->post_progress($item, $learner->id), 'save_progress');
        $this->assert_refused_without_editreport($savelog, 'save_log');
        $this->assertFalse($DB->record_exists('flexbook_completion', ['userid' => $learner->id]));
        $this->assertFalse($DB->record_exists('flexbook_log', ['userid' => $learner->id]));

        // The control: the same calls by the same reader, once the role may edit the report.
        $this->grant_editreport($reader);
        $this->post_progress($item, $learner->id);
        $savelog();
        $this->assertTrue($DB->record_exists('flexbook_completion', ['cmid' => $this->own->cmid, 'userid' => $learner->id]));
        $this->assertTrue($DB->record_exists('flexbook_log', ['userid' => $learner->id, 'annotationid' => $item->id]));
    }

    /**
     * Writing another learner's interaction data (reading position, time spent, reached the end) needs "Edit report".
     *
     * @return void
     */
    public function test_interaction_data_for_another_learner_needs_editreport(): void {
        global $DB;

        $learner = $this->enrolled_learner();
        $record = util::get_or_create_progress($this->own->cmid, $learner->id, $this->own->courseid);
        $reader = $this->report_reader();
        $write = fn() => actions::save_interaction_data($this->own->contextid, $record->id, '{"views":{"1":2}}', 0, false);

        $this->assert_refused_without_editreport($write, 'save_interaction_data');
        $this->assertNull($DB->get_field('flexbook_completion', 'details', ['id' => $record->id]));

        // The control: the same write by the same reader, once the role may edit the report.
        $this->grant_editreport($reader);
        $write();
        $this->assertSame('{"views":{"1":2}}', $DB->get_field('flexbook_completion', 'details', ['id' => $record->id]));
    }

    /**
     * Nor may they write a log row against somebody else's name.
     *
     * @return void
     */
    public function test_save_log_refuses_another_users_id(): void {
        global $DB;

        $item = $this->create_item($this->own);
        $learner = $this->enrolled_learner();
        $other = $this->enrolled_learner();
        $this->setUser($learner);

        // The control: their own log row is written.
        actions::save_log(
            $this->own->contextid,
            $learner->id,
            $item->id,
            $this->own->cmid,
            json_encode(['text1' => 'mine'])
        );
        $this->assertTrue($DB->record_exists('flexbook_log', [
            'userid' => $learner->id,
            'annotationid' => $item->id,
        ]));

        try {
            actions::save_log(
                $this->own->contextid,
                $other->id,
                $item->id,
                $this->own->cmid,
                json_encode(['text1' => 'theirs'])
            );
            $this->fail('Writing a log row for another learner should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertFalse($DB->record_exists('flexbook_log', ['userid' => $other->id]));
        }
    }

    /**
     * Deleting "your own" completion must check whose the record actually is.
     *
     * @return void
     */
    public function test_delete_own_completion_data_refuses_another_users_record(): void {
        global $DB;

        $item = $this->create_item($this->own);
        $learner = $this->enrolled_learner();
        $other = $this->enrolled_learner();

        $othersrecord = util::get_or_create_progress($this->own->cmid, $other->id, $this->own->courseid);
        $DB->set_field(
            'flexbook_completion',
            'completeditems',
            json_encode([(string) $item->id]),
            ['id' => $othersrecord->id]
        );

        $this->setUser($learner);
        try {
            actions::delete_own_completion_data($this->own->contextid, $othersrecord->id, $item->id, $learner->id);
            $this->fail('Deleting another learner\'s completion should have been refused.');
        } catch (\moodle_exception $e) {
            $stored = $DB->get_field('flexbook_completion', 'completeditems', ['id' => $othersrecord->id]);
            $this->assertSame([(string) $item->id], json_decode($stored));
        }
    }

    /**
     * The lightweight interaction beacon writes to a named completion row, so it must own it.
     *
     * @return void
     */
    public function test_save_interaction_data_refuses_another_users_record(): void {
        global $DB;

        $learner = $this->enrolled_learner();
        $other = $this->enrolled_learner();

        $othersrecord = util::get_or_create_progress($this->own->cmid, $other->id, $this->own->courseid);

        $this->setUser($learner);
        $ownrecord = util::get_or_create_progress($this->own->cmid, $learner->id, $this->own->courseid);

        // The control: their own row takes the write.
        actions::save_interaction_data($this->own->contextid, $ownrecord->id, '{"views":{}}', 0, false);
        $this->assertSame('{"views":{}}', $DB->get_field('flexbook_completion', 'details', ['id' => $ownrecord->id]));

        try {
            actions::save_interaction_data($this->own->contextid, $othersrecord->id, '{"views":{"1":9}}', 0, true);
            $this->fail('Writing another learner\'s interaction data should have been refused.');
        } catch (\moodle_exception $e) {
            $after = $DB->get_record('flexbook_completion', ['id' => $othersrecord->id]);
            $this->assertNull($after->details);
            $this->assertEmpty($after->timeended);
        }
    }

    /**
     * Reading another learner's answers is a report action, wherever the caller says they are.
     *
     * @return void
     */
    public function test_get_logs_refuses_another_users_rows(): void {
        $item = $this->create_item($this->own);
        $learner = $this->enrolled_learner();
        $other = $this->enrolled_learner();

        $this->setUser($learner);
        actions::save_log(
            $this->own->contextid,
            $learner->id,
            $item->id,
            $this->own->cmid,
            json_encode(['text1' => 'mine'])
        );

        // The control: their own rows come back.
        $result = actions::get_logs($this->own->contextid, (string) $learner->id, $item->id, '', $this->own->cmid);
        $this->assertCount(1, json_decode($result['data']));

        $this->expectException(\moodle_exception::class);
        actions::get_logs($this->own->contextid, (string) $other->id, $item->id, '', $this->own->cmid);
    }

    /**
     * A completion row of another activity is not deletable through this activity's capability.
     *
     * @return void
     */
    public function test_delete_progress_refuses_a_record_of_another_activity(): void {
        global $DB;

        $victimlearner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($victimlearner->id, $this->victim->courseid, 'student');
        $foreign = util::get_or_create_progress($this->victim->cmid, $victimlearner->id, $this->victim->courseid);

        $this->setUser($this->teacher);
        try {
            actions::delete_progress(
                $this->own->contextid,
                $this->own->cmid,
                (string) $foreign->id,
                $this->own->courseid
            );
            $this->fail('Deleting a completion row of another activity should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $foreign->id]));
        }
    }

    /**
     * Pasting interactions cannot pull them out of an activity the caller may not edit.
     *
     * The importer copies each source interaction's file areas out of the context its record names,
     * so a payload naming the victim's context used to bring the victim's files along.
     *
     * @return void
     */
    public function test_import_items_refuses_a_source_the_caller_cannot_edit(): void {
        global $DB;

        $victimitem = $this->create_item($this->victim, ['title' => 'Not yours', 'content' => 'secret']);
        $before = $DB->count_records('flexbook_items', ['cmid' => $this->own->cmid]);

        $payload = json_encode([[
            'id' => $victimitem->id,
            'contextid' => $this->victim->contextid,
            'annotationid' => $this->victim->id,
            'title' => 'Not yours',
            'type' => 'richtext',
        ]]);

        try {
            actions::import_items(
                $this->own->contextid,
                $this->victim->courseid,
                $this->own->courseid,
                $this->victim->cmid,
                $this->own->id,
                $this->own->cmid,
                $payload
            );
            $this->fail('Importing from an activity the caller cannot edit should have been refused.');
        } catch (\required_capability_exception $e) {
            // The caller is an active learner of the source course and the source is visible, so the
            // capability is the only refusal left.
            $this->assertSame('nopermissions', $e->errorcode);
            $this->assertSame($before, $DB->count_records('flexbook_items', ['cmid' => $this->own->cmid]));
        }
    }

    /**
     * The control: a source they may edit still imports, so the refusal above is the source check.
     *
     * @return void
     */
    public function test_import_items_accepts_a_source_the_caller_can_edit(): void {
        global $DB;

        $source = $this->create_flexbook([], $this->getDataGenerator()->create_course());
        $this->getDataGenerator()->enrol_user($this->teacher->id, $source->courseid, 'editingteacher');
        $sourceitem = $this->create_item($source, ['title' => 'Mine to copy']);

        actions::import_items(
            $this->own->contextid,
            $source->courseid,
            $this->own->courseid,
            $source->cmid,
            $this->own->id,
            $this->own->cmid,
            json_encode([['id' => $sourceitem->id]])
        );

        $copied = $DB->get_records('flexbook_items', ['cmid' => $this->own->cmid]);
        $this->assertCount(1, $copied);
        $this->assertSame('Mine to copy', reset($copied)->title);
    }

    /**
     * The stored contextid on a row is data, not an authorisation source.
     *
     * A row carries a contextid written when it was created or imported, so it can name a context
     * the row does not belong to. The copy resolves the source context from the row's annotationid
     * instead, which is the only column tying an interaction to an activity.
     *
     * @return void
     */
    public function test_import_items_ignores_the_stored_contextid(): void {
        global $DB;

        $source = $this->create_flexbook([], $this->getDataGenerator()->create_course());
        $this->getDataGenerator()->enrol_user($this->teacher->id, $source->courseid, 'editingteacher');
        $sourceitem = $this->create_item($source, ['title' => 'Mine to copy']);

        // The row lies about where it lives, naming the victim's context.
        $DB->set_field('flexbook_items', 'contextid', $this->victim->contextid, ['id' => $sourceitem->id]);

        $fs = get_file_storage();
        $seed = [
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $sourceitem->id,
            'filepath' => '/',
            'filename' => 'secret.txt',
        ];
        $fs->create_file_from_string(['contextid' => $this->victim->contextid] + $seed, 'not yours');

        actions::import_items(
            $this->own->contextid,
            $source->courseid,
            $this->own->courseid,
            $source->cmid,
            $this->own->id,
            $this->own->cmid,
            json_encode([['id' => $sourceitem->id, 'contextid' => $this->victim->contextid]])
        );

        $copied = $DB->get_records('flexbook_items', ['cmid' => $this->own->cmid]);
        $this->assertCount(1, $copied);
        $new = reset($copied);
        // The control: the interaction itself did arrive, so an empty file area below is the
        // resolved source context and not an import that did nothing.
        $this->assertSame('Mine to copy', $new->title);
        $this->assertCount(
            0,
            $fs->get_area_files($this->own->contextid, 'mod_flexbook', 'content', $new->id, 'id', false),
            'A file was copied out of the context the payload named.'
        );
    }

    /**
     * A source activity with one interaction that carries a file, in a course of its own.
     *
     * @param \stdClass|null $course The course to put it in. A new one is created when null.
     * @return array The activity as create_flexbook() returns it, and its interaction.
     */
    private function source_with_item(?\stdClass $course = null): array {
        $source = $this->create_flexbook([], $course ?? $this->getDataGenerator()->create_course());
        $item = $this->create_item($source, ['title' => 'Answer key', 'content' => 'B']);
        get_file_storage()->create_file_from_string([
            'contextid' => $source->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $item->id,
            'filepath' => '/',
            'filename' => 'key.txt',
        ], 'the key');
        return [$source, $item];
    }

    /**
     * Paste interactions into the caller's own activity, as the editor's paste button does.
     *
     * @param \stdClass $source The activity the request names as the source.
     * @param array $itemids The ids of the interactions pasted, in order.
     * @return array The web service result.
     */
    private function paste(\stdClass $source, array $itemids): array {
        return actions::import_items(
            $this->own->contextid,
            $source->courseid,
            $this->own->courseid,
            $source->cmid,
            $this->own->id,
            $this->own->cmid,
            json_encode(array_map(fn($id) => ['id' => $id], $itemids))
        );
    }

    /**
     * How many interactions and interaction files the caller's own activity holds.
     *
     * @return array The row count, then the file count.
     */
    private function arrived(): array {
        global $DB;
        return [
            $DB->count_records('flexbook_items', ['annotationid' => $this->own->id]),
            $DB->count_records_select(
                'files',
                "contextid = :contextid AND component = :component AND filename <> :dot",
                ['contextid' => $this->own->contextid, 'component' => 'mod_flexbook', 'dot' => '.']
            ),
        ];
    }

    /**
     * The caller's one enrolment in a course.
     *
     * @param int $courseid The course.
     * @return int The user_enrolments row id.
     */
    private function enrolment_id(int $courseid): int {
        global $DB;
        return (int) $DB->get_field_sql(
            "SELECT ue.id
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND ue.userid = :userid",
            ['courseid' => $courseid, 'userid' => $this->teacher->id],
            MUST_EXIST
        );
    }

    /**
     * The two ways an enrolment stops letting its user into the course while its role assignment stays.
     *
     * @return array
     */
    public static function lapsed_enrolment_provider(): array {
        return [
            'suspended' => ['suspended'],
            'ended' => ['ended'],
        ];
    }

    /**
     * An editor whose enrolment in the source course was suspended, or has ended, copies nothing out of it.
     *
     * Core keeps the role assignment an enrolment gave when that enrolment is suspended or ends, so the
     * edit capability on the source still answers yes: the test says so before it asks for the refusal.
     * The control is the same enrolment made active again, and nothing else changed.
     *
     * @param string $lapse Which way the enrolment stopped: suspended or ended.
     * @return void
     */
    #[DataProvider('lapsed_enrolment_provider')]
    public function test_import_items_refuses_a_source_course_the_caller_can_no_longer_enter(string $lapse): void {
        global $DB;

        [$source, $item] = $this->source_with_item();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $source->courseid, 'editingteacher');
        $enrolmentid = $this->enrolment_id($source->courseid);
        $DB->update_record('user_enrolments', match ($lapse) {
            'suspended' => (object) ['id' => $enrolmentid, 'status' => ENROL_USER_SUSPENDED],
            'ended' => (object) ['id' => $enrolmentid, 'timeend' => time() - HOURSECS],
        });

        $sourcecontext = \context_module::instance($source->cmid);
        $this->assertTrue(has_capability('mod/flexbook:edit', $sourcecontext), 'The role went with the enrolment.');
        $this->assertTrue(is_enrolled($sourcecontext, $this->teacher), 'The enrolment row is gone.');
        $this->assertFalse(is_enrolled($sourcecontext, $this->teacher, '', true), 'The enrolment is still active.');

        try {
            $this->paste($source, [$item->id]);
            $this->fail('An editor who can no longer enter the source course copied its interactions.');
        } catch (\require_login_exception $e) {
            $this->assertSame('requireloginerror', $e->errorcode);
        }
        $this->assertSame([0, 0], $this->arrived());

        $DB->update_record('user_enrolments', (object) [
            'id' => $enrolmentid,
            'status' => ENROL_USER_ACTIVE,
            'timeend' => 0,
        ]);
        $this->paste($source, [$item->id]);
        $this->assertSame([1, 1], $this->arrived());
    }

    /**
     * Every source activity of a paste is asked, and all of them before anything is written.
     *
     * The source the caller may still enter holds the interaction with the lower id, and the service
     * asks the sources in the order of their interactions' ids: a rule asked only of the first source,
     * or a copy that starts before the last source is asked, lets that interaction arrive.
     *
     * @return void
     */
    public function test_import_items_asks_every_source_before_copying_any(): void {
        global $DB;

        [$open, $openitem] = $this->source_with_item();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $open->courseid, 'editingteacher');
        [$closed, $closeditem] = $this->source_with_item();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $closed->courseid, 'editingteacher');
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['id' => $this->enrolment_id($closed->courseid)]);

        try {
            $this->paste($open, [$openitem->id, $closeditem->id]);
            $this->fail('The second source of a paste was not asked.');
        } catch (\require_login_exception $e) {
            $this->assertSame('requireloginerror', $e->errorcode);
        }
        $this->assertSame([0, 0], $this->arrived());

        // The control: the same paste without the closed source's interaction.
        $this->paste($open, [$openitem->id]);
        $this->assertSame([1, 1], $this->arrived());
    }

    /**
     * A source activity the caller cannot see, hidden or behind a restriction they do not meet, is refused.
     *
     * The caller is a learner of the source course whose role was given the edit capability, so that
     * only visibility can refuse: an editing teacher also sees hidden activities and ignores restrictions.
     * The control comes first, the same paste while the source is visible and unrestricted.
     *
     * @return void
     */
    public function test_import_items_refuses_a_source_activity_the_caller_cannot_see(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        [$source, $item] = $this->source_with_item();
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/flexbook:edit', CAP_ALLOW, $studentrole, \context_course::instance($source->courseid)->id, true);
        $this->getDataGenerator()->enrol_user($this->teacher->id, $source->courseid, 'student');
        $sourcecontext = \context_module::instance($source->cmid);

        $this->paste($source, [$item->id]);
        $this->assertSame([1, 1], $this->arrived());

        set_coursemodule_visible($source->cmid, 0);
        rebuild_course_cache($source->courseid, true);
        $this->assertTrue(has_capability('mod/flexbook:edit', $sourcecontext), 'Hiding the activity took the capability.');
        try {
            $this->paste($source, [$item->id]);
            $this->fail('A hidden source activity was copied by somebody who cannot see it.');
        } catch (\moodle_exception $e) {
            $this->assertSame('activityiscurrentlyhidden', $e->errorcode);
        }
        $this->assertSame([1, 1], $this->arrived());

        // Visible again, and pasted from again, so that the refusal after this is the restriction's.
        set_coursemodule_visible($source->cmid, 1);
        rebuild_course_cache($source->courseid, true);
        $this->paste($source, [$item->id]);
        $this->assertSame([2, 2], $this->arrived());

        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [['type' => 'date', 'd' => '>=', 't' => time() + DAYSECS]],
            'showc' => [false],
        ]), ['id' => $source->cmid]);
        rebuild_course_cache($source->courseid, true);
        try {
            $this->paste($source, [$item->id]);
            $this->fail('A source activity behind a restriction the caller does not meet was copied.');
        } catch (\moodle_exception $e) {
            $this->assertSame('activityiscurrentlyhidden', $e->errorcode);
        }
        $this->assertSame([2, 2], $this->arrived());
    }

    /**
     * A manager of the source course's category copies from it without an enrolment.
     *
     * The rule asks whether the caller may enter the source course, not whether they are enrolled in
     * it. It also leaves the page on the destination: entering the source course in this request would
     * move it.
     *
     * @return void
     */
    public function test_import_items_accepts_a_category_manager_who_is_not_enrolled(): void {
        global $DB, $PAGE;

        $category = $this->getDataGenerator()->create_category();
        [$source, $item] = $this->source_with_item(
            $this->getDataGenerator()->create_course(['category' => $category->id])
        );
        $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($managerrole, $this->teacher->id, \context_coursecat::instance($category->id)->id);
        $this->assertFalse(is_enrolled(\context_course::instance($source->courseid), $this->teacher));

        $this->paste($source, [$item->id]);

        $this->assertSame([1, 1], $this->arrived());
        $this->assertSame((int) $this->own->courseid, (int) $PAGE->course->id);
    }

    /**
     * Reading logs without naming an interaction stays inside the activity.
     *
     * @return void
     */
    public function test_get_logs_without_an_interaction_stays_in_the_activity(): void {
        global $DB;

        $item = $this->create_item($this->own);
        $learner = $this->enrolled_learner();

        foreach ([[$this->own, 'here'], [$this->victim, 'somewhere else']] as [$book, $text]) {
            $DB->insert_record('flexbook_log', (object) [
                'userid' => $learner->id,
                'cmid' => $book->cmid,
                'annotationid' => $item->id,
                'text1' => $text,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        $this->setUser($this->teacher);
        // Neither an interaction nor a type named — the shape that used to span the site.
        $result = actions::get_logs($this->own->contextid, (string) $learner->id, 0, '', $this->own->cmid);
        $logs = json_decode($result['data']);

        $this->assertCount(1, $logs);
        $this->assertSame('here', $logs[0]->text1);
    }

    /**
     * Course defaults are written for the course the caller was authorised in.
     *
     * @return void
     */
    public function test_save_defaults_ignores_the_course_id_in_the_request(): void {
        global $DB;

        actions::save_defaults(
            $this->own->contextid,
            $this->victim->courseid,
            json_encode([['type' => 'richtext', 'xp' => 3, 'courseid' => $this->victim->courseid]])
        );

        $this->assertFalse($DB->record_exists('flexbook_defaults', ['courseid' => $this->victim->courseid]));
        $this->assertTrue($DB->record_exists('flexbook_defaults', ['courseid' => $this->own->courseid]));
    }

    /**
     * The declared return structure carries the whole interaction, formattedtitle included.
     *
     * Worth going through call_external_function() and clean_returnvalue() rather than calling
     * duplicate() directly: the allowlist only exists at that layer, and a bare call would prove
     * nothing about it. formattedtitle is the field to watch -- it is not a column of
     * {flexbook_items}, get_item() adds it, and the editor renders every title from it, so omitting
     * it from the structure would blank the interaction list without erroring anywhere.
     *
     * @return void
     */
    public function test_duplicate_returns_the_whole_interaction(): void {
        $item = $this->create_item($this->own, ['title' => 'Original', 'xp' => 7]);
        $_POST['sesskey'] = sesskey();

        $raw = \core_external\external_api::call_external_function('mod_flexbook_duplicate', [
            'contextid' => $this->own->contextid,
            'id' => $item->id,
        ]);

        $this->assertFalse($raw['error'], 'The call itself failed, so nothing below is meaningful.');
        $data = $raw['data']['data'];

        // The point of the change: a structure, not a JSON string to be parsed by the client.
        $this->assertIsArray($data);
        $this->assertArrayHasKey('formattedtitle', $data);
        /*
         * copy_item() marks the copy, so this also shows formattedtitle tracks the new row's own
         * title rather than being carried over from the original.
         */
        $this->assertSame('Original (Copy)', $data['formattedtitle']);

        // The id convention survives the round trip: cmid is the course module, annotationid the instance.
        $this->assertSame((int) $this->own->cmid, (int) $data['cmid']);
        $this->assertSame((int) $this->own->id, (int) $data['annotationid']);
        $this->assertSame(7.0, (float) $data['xp']);

        // A nullable column comes back rather than being dropped for being null.
        $this->assertArrayHasKey('text1', $data);

        // The copy is a different row from the original, which is what duplicate means.
        $this->assertNotSame((int) $item->id, (int) $data['id']);
    }

    /**
     * Quick edit still answers with a JSON string, and that is deliberate.
     *
     * It returns the same interaction as duplicate() and could share item_structure(), but
     * local_ivform's fbmain.js does JSON.parse(response.data) on this one: handing it an object
     * throws a SyntaxError there rather than degrading. This test pins the contract that plugin
     * depends on, so converting quick_edit without converting local_ivform fails here first.
     *
     * @return void
     */
    public function test_quick_edit_still_returns_a_json_string(): void {
        $item = $this->create_item($this->own, ['title' => 'Before']);
        $_POST['sesskey'] = sesskey();

        $raw = \core_external\external_api::call_external_function('mod_flexbook_quickedit', [
            'contextid' => $this->own->contextid,
            'id' => $item->id,
            'field' => 'title',
            'value' => 'After',
            'draftitemid' => 0,
            'olddraftitemid' => 0,
        ]);

        $this->assertFalse($raw['error']);
        $data = $raw['data']['data'];

        $this->assertIsString($data, 'local_ivform JSON.parse()s this; an object throws there.');
        $decoded = json_decode($data, true);
        $this->assertSame('After', $decoded['title']);
        $this->assertSame((int) $item->id, (int) $decoded['id']);
    }

    /**
     * Every function db/services.php advertises resolves to something core can actually call.
     *
     * A registration naming a method that does not exist installs happily and is published in the
     * site's service list, so the first sign of it is a client's call failing. This lived in the
     * registry for as long as anyone had looked. The three names core needs are checked, not just
     * the method: external_function_info() reads <method>_parameters() and <method>_returns() too,
     * and a registration missing either is as unusable as one missing the method.
     *
     * It sits in this file because it loads the same class the rest of the file does, and that
     * class can only be loaded in an isolated process.
     *
     * @return void
     */
    public function test_every_registered_service_names_a_callable_method(): void {
        $functions = [];
        require(__DIR__ . '/../db/services.php');

        // The control: a registry that failed to load would make every assertion below vacuous.
        $this->assertNotEmpty($functions, 'db/services.php defined no functions at all.');

        foreach ($functions as $name => $definition) {
            $class = $definition['classname'];
            // Core's default when a definition names only the class: the class-per-function shape.
            $method = $definition['methodname'] ?? 'execute';

            $this->assertTrue(class_exists($class), "$name names a class that does not exist: $class");

            foreach ([$method, $method . '_parameters', $method . '_returns'] as $required) {
                $this->assertTrue(
                    method_exists($class, $required),
                    "$name needs $class::$required(), which does not exist."
                );
            }
        }
    }
}

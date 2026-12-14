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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests the low-severity hardenings of the frozen line and the helpers kept for upstream merges.
 *
 * Each refusal sits beside a control in the same method, so a refusal cannot pass because everything is refused.
 * The attacker holds every capability of the door in their own activity; only the tie to the record differs.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @runTestsInSeparateProcesses
 * @covers     \mod_flexbook\util
 * @covers     \mod_flexbook\external\actions
 */
final class security_low_hardening_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity the caller may edit. */
    private $own;

    /** @var \stdClass A second activity in another course. */
    private $other;

    /** @var \stdClass A teacher with edit rights on $own and student access on $other. */
    private $teacher;

    /** @var \stdClass A learner enrolled on $own. */
    private $learner;

    /**
     * Two activities and a teacher who edits only the first.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->own = $this->create_flexbook();
        $this->other = $this->create_flexbook();
        $this->teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->own->courseid, 'editingteacher');
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->other->courseid, 'student');
        $this->learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->own->courseid, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * Call mod_flexbook_delete_completion_data through the real web service.
     *
     * @param int $recordid The completion record.
     * @param int $itemid The interaction id.
     * @return array The raw call_external_function() result.
     */
    private function call_delete_completion_data(int $recordid, int $itemid): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('mod_flexbook_delete_completion_data', [
            'contextid' => $this->own->contextid,
            'id' => $recordid,
            'itemid' => $itemid,
            'userid' => $this->learner->id,
        ]);
    }

    /**
     * The completion row of the learner on $own, naming the given ids.
     *
     * @param array $completeditems Ids for the completeditems column.
     * @param array $details Ids for the completiondetails column.
     * @return \stdClass The completion record.
     */
    private function learner_record(array $completeditems, array $details): \stdClass {
        global $DB;
        $record = util::get_or_create_progress($this->own->cmid, $this->learner->id, $this->own->courseid);
        $DB->set_field('flexbook_completion', 'completeditems', json_encode($completeditems), ['id' => $record->id]);
        $DB->set_field(
            'flexbook_completion',
            'completiondetails',
            json_encode(array_map(function ($id) {
                return json_encode(['id' => $id, 'xp' => 10]);
            }, $details)),
            ['id' => $record->id]
        );
        return $DB->get_record('flexbook_completion', ['id' => $record->id], '*', MUST_EXIST);
    }

    /**
     * Snapshot of the columns a clear rewrites.
     *
     * @param int $recordid The completion record.
     * @return array The completeditems and completiondetails columns.
     */
    private function snapshot(int $recordid): array {
        global $DB;
        return (array) $DB->get_record('flexbook_completion', ['id' => $recordid], 'completeditems, completiondetails');
    }

    /**
     * Calling the util directly with the context of another activity refuses and leaves the row alone.
     *
     * @return void
     */
    public function test_util_quick_edit_refuses_an_item_outside_the_posted_context(): void {
        global $DB;
        $itema = $this->create_item($this->own, ['title' => 'Before']);

        // The control: the item's own context changes an allowlisted column.
        util::quick_edit($itema->id, 'title', 'After', $this->own->contextid);
        $this->assertSame('After', $DB->get_field('flexbook_items', 'title', ['id' => $itema->id]));

        try {
            util::quick_edit($itema->id, 'title', 'Owned', $this->other->contextid);
            $this->fail('An item of another activity was edited through a foreign context.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
        $this->assertSame('After', $DB->get_field('flexbook_items', 'title', ['id' => $itema->id]));
    }

    /**
     * An interaction of another activity and an id that never existed are refused alike.
     *
     * @return void
     */
    public function test_delete_completion_data_is_not_an_existence_oracle(): void {
        $foreign = $this->create_item($this->other);
        $record = $this->learner_record([], []);
        $before = $this->snapshot($record->id);
        $_POST['sesskey'] = sesskey();

        $codes = [];
        foreach ([$foreign->id, $foreign->id + 100000] as $itemid) {
            $this->setUser($this->teacher);
            $raw = $this->call_delete_completion_data((int) $record->id, (int) $itemid);
            $this->assertTrue($raw['error'], "Item $itemid should have been refused.");
            $codes[] = $raw['exception']->errorcode ?? $raw['exception']['errorcode'];
            $this->assertSame($before, $this->snapshot($record->id));
        }
        $this->assertSame(['invalidrecord', 'invalidrecord'], $codes);
    }

    /**
     * An interaction deleted since keeps its progress when the record names it, and an own one is accepted.
     *
     * @return void
     */
    public function test_delete_completion_data_accepts_own_and_named_deleted_items(): void {
        global $DB;
        $own = $this->create_item($this->own);
        $gone = $this->create_item($this->own);
        $deletedid = (int) $gone->id;
        $DB->delete_records('flexbook_items', ['id' => $deletedid]);
        $record = $this->learner_record([(string) $own->id, (string) $deletedid], [(int) $own->id, $deletedid]);
        $this->setUser($this->teacher);

        // Control: a deleted id the record names becomes a tombstone.
        $raw = $this->call_delete_completion_data((int) $record->id, $deletedid);
        $this->assertFalse($raw['error']);
        $details = array_map('json_decode', json_decode($DB->get_field(
            'flexbook_completion',
            'completiondetails',
            ['id' => $record->id]
        )));
        $tombstones = array_filter($details, function ($entry) use ($deletedid) {
            return (int) $entry->id === $deletedid && !empty($entry->deleted);
        });
        $this->assertCount(1, $tombstones);

        // Control: an existing item of the activity is accepted and leaves the completed list.
        $this->setUser($this->teacher);
        $raw = $this->call_delete_completion_data((int) $record->id, (int) $own->id);
        $this->assertFalse($raw['error']);
        $items = json_decode($DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]));
        $this->assertNotContains((string) $own->id, $items);
    }

    /**
     * A deleted id is also accepted when only completeditems names it; malformed JSON names nothing.
     *
     * @return void
     */
    public function test_require_clearable_item_for_record_reads_both_columns(): void {
        global $DB;
        $context = \context::instance_by_id($this->own->contextid);
        $record = $this->learner_record([777], []);

        // Control: named by completeditems.
        util::require_clearable_item_for_record(777, $record, $context);

        $DB->set_field('flexbook_completion', 'completeditems', 'not json', ['id' => $record->id]);
        $DB->set_field('flexbook_completion', 'completiondetails', '[not json', ['id' => $record->id]);
        $record = $DB->get_record('flexbook_completion', ['id' => $record->id], '*', MUST_EXIST);
        try {
            util::require_clearable_item_for_record(777, $record, $context);
            $this->fail('Malformed JSON must name nothing.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
    }

    /**
     * Acting for oneself needs nothing; acting for another needs the write capability, not viewreport alone.
     *
     * No door of this fork calls resolve_target_userid(); this pins it so it cannot drift unseen.
     *
     * @return void
     */
    public function test_resolve_target_userid_needs_editreport_for_another_user(): void {
        $context = \context::instance_by_id($this->own->contextid);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('mod/flexbook:viewreport', CAP_ALLOW, $roleid, $context->id, true);
        $reader = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($reader->id, $this->own->courseid, 'student');
        role_assign($roleid, $reader->id, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($reader);
        $this->assertTrue(has_capability('mod/flexbook:viewreport', $context));
        $this->assertFalse(has_capability('mod/flexbook:editreport', $context));

        $this->assertSame((int) $reader->id, util::resolve_target_userid($context, $reader->id));
        try {
            util::resolve_target_userid($context, $this->learner->id);
            $this->fail('viewreport alone must not reach another user.');
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_capability_string('mod/flexbook:editreport'), $e->a);
        }

        // Control: a holder of editreport is accepted.
        $this->setUser($this->teacher);
        $this->assertSame((int) $this->learner->id, util::resolve_target_userid($context, $this->learner->id));
    }

    /**
     * A record of another activity or of another user is refused; the control is accepted.
     *
     * @return void
     */
    public function test_require_completion_in_context_ties_the_record(): void {
        $context = \context::instance_by_id($this->own->contextid);
        $record = $this->learner_record([], []);
        $foreign = util::get_or_create_progress($this->other->cmid, $this->learner->id, $this->other->courseid);

        $this->assertSame(
            (int) $record->id,
            (int) util::require_completion_in_context($record->id, $context, $this->learner->id)->id
        );
        try {
            util::require_completion_in_context($foreign->id, $context);
            $this->fail('A record of another activity was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
        try {
            util::require_completion_in_context($record->id, $context, $this->teacher->id);
            $this->fail('A record of another user was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
        }
    }

    /**
     * The item's context comes from its annotationid, even when the contextid column names another one.
     *
     * @return void
     */
    public function test_get_item_context_follows_the_annotationid(): void {
        $item = $this->create_item($this->own, ['contextid' => $this->other->contextid]);
        $this->assertSame((int) $this->own->contextid, (int) util::get_item_context($item)->id);

        // Control: the row's contextid column is what it was made to name.
        $this->assertSame((int) $this->other->contextid, (int) $item->contextid);
    }
}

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
use mod_flexbook\tests\fixtures\unavailable_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/unavailable_lock_factory.php');

/**
 * Tests for the completion writers: their locking, and what they recompute rather than accept.
 *
 * A lock held by another request for longer than the timeout is a state nothing single-threaded can
 * produce, so the tests that turn on the refusal path point $CFG->lock_factory at a factory that
 * never grants. Each of those carries a control run under the real factory, because a test that
 * asserts nothing happened passes just as well when nothing was switched on.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'get_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'get_or_create_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'save_log')]
#[CoversMethod(\mod_flexbook\util::class, 'get_logs_by_userids')]
#[CoversMethod(\mod_flexbook\util::class, 'write_owned_completion_fields')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_progress_by_id')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_completion_data')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_user_data_for_cm')]
#[CoversMethod(\mod_flexbook\util::class, 'get_cached_items')]
#[CoversMethod(\mod_flexbook\util::class, 'get_completion_inputs')]
#[CoversMethod(\mod_flexbook\util::class, 'calculate_completion_percentage')]
#[CoversMethod(\mod_flexbook\util::class, 'quick_edit')]
#[CoversMethod(\mod_flexbook\util::class, 'invalidate_items_cache')]
#[CoversMethod(\mod_flexbook\util::class, 'override_completion_xp')]
#[CoversClass(\flexbook_delete_instance::class)]
final class progress_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity under test. */
    private $flexbook;

    /** @var \stdClass The learner saving progress. */
    private $learner;

    /**
     * One activity with a learner enrolled on it.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->flexbook = $this->create_flexbook();
        $this->learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->flexbook->courseid, 'student');
        $this->setUser($this->learner);
    }

    /**
     * Mark one interaction done for the learner under test.
     *
     * @param \stdClass $item The interaction.
     * @param array $overrides Values to override in the client payload.
     * @return \stdClass The completion record save_progress returned.
     */
    private function mark_done(\stdClass $item, array $overrides = []): \stdClass {
        $args = array_merge([
            'completeditems' => json_encode([(string) $item->id]),
            'xpclaimed' => 10,
            'markdone' => true,
            'hasdetails' => false,
            'percentage' => 100,
        ], $overrides);

        return util::save_progress(
            $this->flexbook->cmid,
            $this->learner->id,
            $args['completeditems'],
            $this->completion_details($item->id, $args['xpclaimed'], $args['hasdetails']),
            $args['markdone'],
            'richtext',
            'the details',
            1,
            $args['percentage'],
            0,
            0,
            $args['xpclaimed'],
            false,
            $this->flexbook->courseid
        );
    }

    /**
     * The stored XP is what the interaction is worth, not what the client claimed.
     *
     * @return void
     */
    public function test_save_progress_clamps_the_claimed_xp(): void {
        global $DB;

        $item = $this->create_item($this->flexbook, ['xp' => 10]);
        $this->mark_done($item, ['xpclaimed' => 999]);

        $stored = $DB->get_record('flexbook_completion', [
            'cmid' => $this->flexbook->cmid,
            'userid' => $this->learner->id,
        ]);
        $this->assertEquals(10, $stored->xp);

        // The control: a genuinely smaller claim is respected, so the clamp is a ceiling and not a
        // constant.
        $second = $this->create_item($this->flexbook, ['xp' => 10]);
        $this->mark_done($second, ['xpclaimed' => 4]);
        $stored = $DB->get_record('flexbook_completion', ['id' => $stored->id]);
        $this->assertEquals(14, $stored->xp);
    }

    /**
     * XP earned now is added to what a legacy completion was worth, not swallowed by it.
     *
     * Details written before per-interaction XP existed carry no xp key, so the shared sum credits
     * them nothing. Guarding that by refusing a lower recomputed total looks safe and is not: with
     * one legacy detail worth 10 and a fresh 10 earned, the recompute yields 10, which is not less
     * than the stored 10, so the new 10 disappears.
     *
     * @return void
     */
    public function test_save_progress_credits_a_legacy_completion_and_the_new_one(): void {
        global $DB;

        $legacy = $this->create_item($this->flexbook, ['xp' => 10]);
        $fresh = $this->create_item($this->flexbook, ['xp' => 10]);

        // What an older version of the plugin stored: completed, worth 10, with no xp in the detail.
        $progress = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        $DB->update_record('flexbook_completion', (object) [
            'id' => $progress->id,
            'completeditems' => json_encode([(string) $legacy->id]),
            'completiondetails' => json_encode([json_encode(['id' => $legacy->id, 'percent' => 1])]),
            'xp' => 10,
        ]);

        $this->mark_done($fresh, ['xpclaimed' => 10, 'completeditems' => json_encode([(string) $legacy->id])]);

        $stored = $DB->get_record('flexbook_completion', ['id' => $progress->id]);
        $this->assertEquals(20, $stored->xp, 'The XP just earned was swallowed by the legacy total.');
    }

    /**
     * And un-marking one interaction leaves the legacy one's worth behind.
     *
     * @return void
     */
    public function test_save_progress_keeps_a_legacy_completion_on_undo(): void {
        global $DB;

        $legacy = $this->create_item($this->flexbook, ['xp' => 10]);
        $fresh = $this->create_item($this->flexbook, ['xp' => 10]);

        $progress = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        $DB->update_record('flexbook_completion', (object) [
            'id' => $progress->id,
            'completeditems' => json_encode([(string) $legacy->id]),
            'completiondetails' => json_encode([json_encode(['id' => $legacy->id, 'percent' => 1])]),
            'xp' => 10,
        ]);

        $this->mark_done($fresh, ['completeditems' => json_encode([(string) $legacy->id])]);
        // The control: both are counted before the undo.
        $this->assertEquals(20, $DB->get_field('flexbook_completion', 'xp', ['id' => $progress->id]));

        $this->mark_done($fresh, ['markdone' => false]);

        $stored = $DB->get_record('flexbook_completion', ['id' => $progress->id]);
        $this->assertEquals(10, $stored->xp, 'Un-marking one interaction wiped the learner\'s whole total.');
        $this->assertSame([(string) $legacy->id], json_decode($stored->completeditems));
    }

    /**
     * An id the activity does not own cannot be completed, however plausible it looks.
     *
     * @return void
     */
    public function test_save_progress_refuses_an_interaction_of_another_activity(): void {
        $other = $this->create_flexbook();
        $foreign = $this->create_item($other);

        $this->expectException(\invalid_parameter_exception::class);
        $this->mark_done($foreign);
    }

    /**
     * A non-gradable interaction is not a completion input either.
     *
     * @return void
     */
    public function test_save_progress_refuses_an_interaction_without_completion(): void {
        $item = $this->create_item($this->flexbook, ['hascompletion' => 0]);

        $this->expectException(\invalid_parameter_exception::class);
        $this->mark_done($item);
    }

    /**
     * The completed list is merged per item, so a stale client snapshot cannot drop what is stored.
     *
     * @return void
     */
    public function test_save_progress_merges_the_completed_list(): void {
        global $DB;

        $first = $this->create_item($this->flexbook);
        $second = $this->create_item($this->flexbook);

        $this->mark_done($first);
        // The second request carries the snapshot the page held before the first one landed.
        $this->mark_done($second, ['completeditems' => json_encode([])]);

        $stored = $DB->get_record('flexbook_completion', [
            'cmid' => $this->flexbook->cmid,
            'userid' => $this->learner->id,
        ]);
        $completed = array_map('intval', json_decode($stored->completeditems));
        sort($completed);
        $this->assertSame([(int) $first->id, (int) $second->id], $completed);
        $this->assertEquals(100, $stored->completionpercentage);
    }

    /**
     * Un-marking removes the item and the percentage follows it back down.
     *
     * @return void
     */
    public function test_save_progress_recomputes_the_percentage_on_undo(): void {
        global $DB;

        $first = $this->create_item($this->flexbook);
        $this->create_item($this->flexbook);

        $this->mark_done($first);
        $stored = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);
        $this->assertEquals(50, $stored->completionpercentage);

        // The client insists it is still complete; the server recomputes from what it stores.
        $this->mark_done($first, ['markdone' => false, 'percentage' => 100]);
        $stored = $DB->get_record('flexbook_completion', ['id' => $stored->id]);
        $this->assertEquals(0, $stored->completionpercentage);
        $this->assertSame([], json_decode($stored->completeditems));
    }

    /**
     * A save that cannot take the learner's lock refuses rather than writing unserialised.
     *
     * @return void
     */
    public function test_save_progress_refuses_without_the_lock(): void {
        global $CFG, $DB;

        $item = $this->create_item($this->flexbook);

        // The control: with the real factory the same call writes, so the refusal below is the lock.
        $this->mark_done($item);
        $before = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);
        $this->assertEquals(10, $before->xp);

        $second = $this->create_item($this->flexbook);
        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            $this->mark_done($second);
            $this->fail('A save that cannot take the completion lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
            $after = $DB->get_record('flexbook_completion', ['id' => $before->id]);
            $this->assertEquals($before->completeditems, $after->completeditems);
            $this->assertEquals($before->xp, $after->xp);
        }
    }

    /**
     * A contended first read serves an unsaved record and creates nothing.
     *
     * @return void
     */
    public function test_get_progress_creates_no_row_under_contention(): void {
        global $CFG, $DB;

        $stranger = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($stranger->id, $this->flexbook->courseid, 'student');

        // The control: with the real factory the read creates exactly one row.
        [$record] = util::get_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        $this->assertNotEmpty($record->id);
        $this->assertSame(1, $DB->count_records('flexbook_completion', ['userid' => $this->learner->id]));

        $CFG->lock_factory = unavailable_lock_factory::class;
        [$contended, $new] = util::get_progress($this->flexbook->cmid, $stranger->id, $this->flexbook->courseid);
        $this->assertTrue($new);
        // Named through property_exists() rather than an assertObjectNotHas* assertion: PHPUnit 9
        // and PHPUnit 11 disagree on which of those two names exists.
        $this->assertFalse(property_exists($contended, 'id'), 'A contended read must not have created a row.');
        $this->assertSame(0, $DB->count_records('flexbook_completion', ['userid' => $stranger->id]));
    }

    /**
     * A repeated read does not mint a second row for the same learner.
     *
     * @return void
     */
    public function test_get_progress_is_idempotent(): void {
        global $DB;

        util::get_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        util::get_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);

        $this->assertSame(1, $DB->count_records('flexbook_completion', [
            'cmid' => $this->flexbook->cmid,
            'userid' => $this->learner->id,
        ]));
    }

    /**
     * Guests and preview mode get the same two-element shape as a learner, which view.php unpacks.
     *
     * @return void
     */
    public function test_get_progress_returns_the_same_shape_in_preview(): void {
        [$progress, $new] = util::get_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid, true);

        $this->assertIsArray($progress);
        $this->assertArrayHasKey('completeditems', $progress);
        $this->assertTrue($new);
    }

    /**
     * save_log decides the completion id itself; the client's is a value it was handed at page load.
     *
     * @return void
     */
    public function test_save_log_resolves_the_completion_id(): void {
        global $DB;

        $item = $this->create_item($this->flexbook);
        $completion = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);

        $log = util::save_log(
            $this->learner->id,
            $item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'draft', 'completionid' => 999999]),
            $this->flexbook->contextid,
            1
        );

        $this->assertEquals($completion->id, $log->completionid);
        $this->assertEquals(
            $completion->id,
            $DB->get_field('flexbook_log', 'completionid', ['id' => $log->id])
        );
    }

    /**
     * Without the lock save_log updates a row that exists and declines to insert one that does not.
     *
     * @return void
     */
    public function test_save_log_declines_to_insert_without_the_lock(): void {
        global $CFG, $DB;

        $item = $this->create_item($this->flexbook);
        $second = $this->create_item($this->flexbook);

        // The control: under the real factory the insert happens.
        $existing = util::save_log(
            $this->learner->id,
            $item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'first']),
            $this->flexbook->contextid,
            1
        );
        $this->assertNotEmpty($existing->id);

        $CFG->lock_factory = unavailable_lock_factory::class;

        // A row that exists is still updated: updating cannot mint a duplicate.
        util::save_log(
            $this->learner->id,
            $item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'second']),
            $this->flexbook->contextid,
            1
        );
        $this->assertSame('second', $DB->get_field('flexbook_log', 'text1', ['id' => $existing->id]));

        // A row that does not is left to whoever holds the lock.
        $declined = util::save_log(
            $this->learner->id,
            $second->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'lost draft']),
            $this->flexbook->contextid,
            1
        );
        $this->assertFalse(property_exists($declined, 'id'), 'A declined draft must not have been inserted.');
        $this->assertSame(0, $DB->count_records('flexbook_log', ['annotationid' => $second->id]));
    }

    /**
     * A locked writer writes the columns it computed and leaves the unlocked ones alone.
     *
     * @return void
     */
    public function test_write_owned_completion_fields_leaves_the_unlocked_columns(): void {
        global $DB;

        $record = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);

        // What a beacon wrote after this record was read.
        $DB->set_field('flexbook_completion', 'lastviewed', 77, ['id' => $record->id]);
        $DB->set_field('flexbook_completion', 'timeended', 12345, ['id' => $record->id]);

        // The stale record still carries the values the row had before that.
        $record->lastviewed = 0;
        $record->timeended = 0;
        $record->completeditems = json_encode(['9']);
        util::write_owned_completion_fields($record, ['completeditems']);

        $stored = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertSame(['9'], json_decode($stored->completeditems));
        $this->assertEquals(77, $stored->lastviewed);
        $this->assertEquals(12345, $stored->timeended);
    }

    /**
     * And it refuses outright to be handed one of those columns.
     *
     * @return void
     */
    public function test_write_owned_completion_fields_refuses_an_unlocked_column(): void {
        $record = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        $record->lastviewed = 3;

        $this->expectException(\coding_exception::class);
        util::write_owned_completion_fields($record, ['lastviewed']);
    }

    /**
     * Deleting a learner's progress refuses while that learner's own writer holds the lock.
     *
     * @return void
     */
    public function test_delete_progress_refuses_without_the_lock(): void {
        global $CFG, $DB;

        $item = $this->create_item($this->flexbook);
        $this->mark_done($item);
        $record = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            util::delete_progress_by_id(
                $this->flexbook->contextid,
                $record->id,
                $this->flexbook->courseid,
                $this->flexbook->cmid
            );
            $this->fail('Deleting progress without the lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
            $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $record->id]));
        }

        // The control: with the real factory the same call deletes, so the refusal was the lock.
        unset($CFG->lock_factory);
        util::delete_progress_by_id(
            $this->flexbook->contextid,
            $record->id,
            $this->flexbook->courseid,
            $this->flexbook->cmid
        );
        $this->assertFalse($DB->record_exists('flexbook_completion', ['id' => $record->id]));
    }

    /**
     * Clearing one interaction leaves the rest of the learner's progress intact.
     *
     * @return void
     */
    public function test_delete_completion_data_keeps_the_other_interactions(): void {
        global $DB;

        $first = $this->create_item($this->flexbook);
        $second = $this->create_item($this->flexbook);
        $this->mark_done($first);
        $this->mark_done($second, ['completeditems' => json_encode([(string) $first->id, (string) $second->id])]);
        $record = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);

        util::delete_completion_data($record->id, $first->id, $this->learner->id, $this->flexbook->contextid);

        $stored = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertSame([(string) $second->id], json_decode($stored->completeditems));
    }

    /**
     * Clearing one interaction brings the row's XP down with it.
     *
     * @return void
     */
    public function test_delete_completion_data_recomputes_the_xp(): void {
        global $DB;

        $first = $this->create_item($this->flexbook, ['xp' => 10]);
        $second = $this->create_item($this->flexbook, ['xp' => 10]);
        $this->mark_done($first);
        $this->mark_done($second, ['completeditems' => json_encode([(string) $first->id])]);
        $record = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);
        // The precondition: both are counted before anything is cleared.
        $this->assertEquals(20, $record->xp);

        util::delete_completion_data($record->id, $first->id, $this->learner->id, $this->flexbook->contextid);

        $stored = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertEquals(10, $stored->xp, 'The cleared interaction kept its XP on the row.');
        $this->assertSame([(string) $second->id], json_decode($stored->completeditems));
    }

    /**
     * Clearing one interaction is a read-modify-write, so it refuses without the lock too.
     *
     * @return void
     */
    public function test_delete_completion_data_refuses_without_the_lock(): void {
        global $CFG, $DB;

        $item = $this->create_item($this->flexbook);
        $this->mark_done($item);
        $record = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            util::delete_completion_data($record->id, $item->id, $this->learner->id, $this->flexbook->contextid);
            $this->fail('Clearing an interaction without the lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
            $stored = $DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]);
            $this->assertSame([(string) $item->id], json_decode($stored));
        }

        // The control: with the real factory the same call clears it.
        unset($CFG->lock_factory);
        util::delete_completion_data($record->id, $item->id, $this->learner->id, $this->flexbook->contextid);
        $stored = $DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]);
        $this->assertSame([], json_decode($stored));
    }

    /**
     * Overriding an interaction's XP is authorised against the activity that owns the record.
     *
     * @return void
     */
    public function test_override_completion_xp_authorises_against_the_owning_activity(): void {
        global $DB;

        $item = $this->create_item($this->flexbook, ['xp' => 10]);
        $this->mark_done($item);
        $record = $DB->get_record('flexbook_completion', ['cmid' => $this->flexbook->cmid]);

        // A teacher of a different course, holding editreport there and nothing here.
        $elsewhere = $this->create_flexbook();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $elsewhere->courseid, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $this->flexbook->courseid, 'student');
        $this->setUser($teacher);

        try {
            util::override_completion_xp($record->id, $item->id, $this->learner->id, $elsewhere->contextid, 2);
            $this->fail('Overriding XP from another course should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertEquals(10, $DB->get_field('flexbook_completion', 'xp', ['id' => $record->id]));
        }

        // The control: a teacher of this activity may override, so the refusal was the course.
        $owner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($owner->id, $this->flexbook->courseid, 'editingteacher');
        $this->setUser($owner);
        util::override_completion_xp($record->id, $item->id, $this->learner->id, $this->flexbook->contextid, 2);
        $this->assertEquals(2, $DB->get_field('flexbook_completion', 'xp', ['id' => $record->id]));
    }

    /**
     * Deleting the activity removes its own rows, and only its own.
     *
     * The three tables were being cleared by the flexbook instance id while completion.cmid and
     * log.cmid hold a course_modules.id, so a neighbour whose course module id happened to equal
     * this instance id lost its learners' progress instead.
     *
     * @return void
     */
    public function test_delete_instance_removes_the_rows_of_this_activity(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/flexbook/lib.php');

        $item = $this->create_item($this->flexbook);
        $this->mark_done($item);

        /* A row belonging to a neighbouring activity whose course module id is this activity's
           instance id — the pair the old code confused. The two ids must actually differ, or the
           row would be this activity's own and its survival would prove nothing. */
        $this->assertNotEquals($this->flexbook->id, $this->flexbook->cmid);
        $neighbour = $this->create_flexbook();
        $survivor = (object) [
            'timecreated' => time(),
            'timecompleted' => 0,
            'userid' => $this->learner->id,
            'cmid' => $this->flexbook->id,
            'courseid' => $neighbour->courseid,
            'completeditems' => '[]',
            'completionpercentage' => 0,
            'completiondetails' => '[]',
            'lastviewed' => 0,
        ];
        $survivor->id = $DB->insert_record('flexbook_completion', $survivor);

        flexbook_delete_instance($this->flexbook->id);

        // This activity's own rows are gone.
        $this->assertSame(0, $DB->count_records('flexbook_completion', ['cmid' => $this->flexbook->cmid]));
        $this->assertSame(0, $DB->count_records('flexbook_items', ['annotationid' => $this->flexbook->id]));
        // The row that merely carried a colliding number is not.
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $survivor->id]));
    }

    /**
     * The privacy erasure refuses rather than racing a save that is already in flight.
     *
     * @return void
     */
    public function test_privacy_erasure_refuses_without_the_lock(): void {
        global $CFG, $DB;

        $item = $this->create_item($this->flexbook);
        $this->mark_done($item);
        $this->assertTrue($DB->record_exists('flexbook_completion', ['userid' => $this->learner->id]));

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            util::delete_user_data_for_cm($this->flexbook->cmid, $this->learner->id);
            $this->fail('Erasing user data without the lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
            $this->assertTrue($DB->record_exists('flexbook_completion', ['userid' => $this->learner->id]));
        }

        // The control.
        unset($CFG->lock_factory);
        util::delete_user_data_for_cm($this->flexbook->cmid, $this->learner->id);
        $this->assertFalse($DB->record_exists('flexbook_completion', ['userid' => $this->learner->id]));
    }

    /**
     * The interaction cache is keyed by the course module id, which is what the rows carry.
     *
     * @return void
     */
    public function test_items_cache_is_keyed_by_course_module_id(): void {
        $item = $this->create_item($this->flexbook, ['title' => 'Mine']);
        $other = $this->create_flexbook();
        $this->create_item($other, ['title' => 'Theirs']);

        $mine = util::get_items($this->flexbook->cmid, $this->flexbook->contextid);
        $this->assertCount(1, $mine);
        $this->assertEquals($item->id, reset($mine)['id']);

        // The instance id addresses nothing, rather than another activity's list.
        $this->assertSame([], util::get_cached_items($this->flexbook->id));
    }

    /**
     * An activity with no interactions caches its empty list instead of querying every time.
     *
     * @return void
     */
    public function test_empty_interaction_list_is_cached(): void {
        global $DB;

        $this->assertSame([], util::get_cached_items($this->flexbook->cmid));

        $before = $DB->perf_get_reads();
        $this->assertSame([], util::get_cached_items($this->flexbook->cmid));
        $this->assertSame($before, $DB->perf_get_reads());
    }

    /**
     * Writing an interaction drops the cached list, so the next reader sees the change.
     *
     * @return void
     */
    public function test_writing_an_interaction_invalidates_the_cache(): void {
        $item = $this->create_item($this->flexbook, ['title' => 'Before']);
        $warm = util::get_items($this->flexbook->cmid, $this->flexbook->contextid);
        $this->assertSame('Before', reset($warm)['title']);

        util::quick_edit($item->id, 'title', 'After', $this->flexbook->contextid);

        $fresh = util::get_items($this->flexbook->cmid, $this->flexbook->contextid);
        $this->assertSame('After', reset($fresh)['title']);
    }

    /**
     * Clearing one interaction touches only this activity's log rows.
     *
     * The caller is authorised against one completion record and then names a userid and an itemid
     * beside it. Neither used to be checked against anything, and the log delete keyed on
     * (userid, annotationid) alone — which spans every Flexbook on the site.
     *
     * @return void
     */
    public function test_delete_completion_data_cannot_reach_another_activity(): void {
        global $DB;

        $mine = $this->create_item($this->flexbook);
        $progress = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);

        // A log row of the SAME learner and the SAME interaction id, but in a different activity.
        $elsewhere = $this->create_flexbook();
        $foreign = (object) [
            'userid' => $this->learner->id,
            'cmid' => $elsewhere->cmid,
            'annotationid' => $mine->id,
            'text1' => 'somewhere else',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $foreign->id = $DB->insert_record('flexbook_log', $foreign);

        $here = (object) [
            'userid' => $this->learner->id,
            'cmid' => $this->flexbook->cmid,
            'annotationid' => $mine->id,
            'completionid' => $progress->id,
            'text1' => 'here',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $here->id = $DB->insert_record('flexbook_log', $here);

        // A bystander's row in THIS activity, for the same interaction. The call below names the
        // bystander's user id; the record's own owner must win, or the caller picks their victim.
        $bystander = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($bystander->id, $this->flexbook->courseid, 'student');
        $bystanderlog = (object) [
            'userid' => $bystander->id,
            'cmid' => $this->flexbook->cmid,
            'annotationid' => $mine->id,
            'text1' => 'not mine to delete',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $bystanderlog->id = $DB->insert_record('flexbook_log', $bystanderlog);

        util::delete_completion_data($progress->id, $mine->id, $bystander->id, $this->flexbook->contextid);

        // The control: the record owner's row in this activity did go, so the two survivals below
        // are the scoping and the ownership, not an inert delete.
        $this->assertFalse($DB->record_exists('flexbook_log', ['id' => $here->id]));
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $foreign->id]));
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $bystanderlog->id]));
    }

    /**
     * Reading logs is scoped to one activity even when no interaction is named.
     *
     * @return void
     */
    public function test_get_logs_are_scoped_to_the_activity(): void {
        global $DB;

        $mine = $this->create_item($this->flexbook);
        $elsewhere = $this->create_flexbook();
        $theirs = $this->create_item($elsewhere);

        foreach ([[$this->flexbook, $mine, 'here'], [$elsewhere, $theirs, 'somewhere else']] as [$book, $item, $text]) {
            $DB->insert_record('flexbook_log', (object) [
                'userid' => $this->learner->id,
                'cmid' => $book->cmid,
                'annotationid' => $item->id,
                'text1' => $text,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        // No interaction and no type named — the shape that used to span the whole site.
        $logs = util::get_logs_by_userids(
            [$this->learner->id],
            0,
            $this->flexbook->contextid,
            '',
            $this->flexbook->cmid
        );

        $this->assertCount(1, $logs);
        $this->assertSame('here', reset($logs)->text1);
    }

    /**
     * A guest writes nothing to the log table.
     *
     * The guest account is shared by every visitor, so there is no learner to attribute a row to and
     * replaceexisting hands the next visitor whatever the last one wrote.
     *
     * @return void
     */
    public function test_save_log_persists_nothing_for_a_guest(): void {
        global $DB;

        $item = $this->create_item($this->flexbook);

        // The control: the same call as an enrolled learner does write a row, so the absence below
        // is the guest branch and not a broken payload.
        $written = util::save_log(
            $this->learner->id,
            $item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'from a learner']),
            $this->flexbook->contextid,
            1
        );
        $this->assertNotEmpty($written->id);

        $this->setGuestUser();
        $guest = util::save_log(
            $guestid = (int) $GLOBALS['USER']->id,
            $item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'from a guest']),
            $this->flexbook->contextid,
            1
        );

        $this->assertFalse(property_exists($guest, 'id'), 'A guest log row was persisted.');
        $this->assertSame(0, $DB->count_records('flexbook_log', ['userid' => $guestid]));
        // And the learner's row is untouched, so the guest call did not overwrite it either.
        $this->assertSame('from a learner', $DB->get_field('flexbook_log', 'text1', ['id' => $written->id]));
    }

    /**
     * The quick edit path may only write the columns the editor edits.
     *
     * @return void
     */
    public function test_quick_edit_refuses_a_field_outside_the_allowlist(): void {
        global $DB;

        $item = $this->create_item($this->flexbook, ['title' => 'Before', 'xp' => 5]);

        // The controls: both allowlisted columns are writable, so a refusal is about the allowlist.
        util::quick_edit($item->id, 'title', 'After', $this->flexbook->contextid);
        util::quick_edit($item->id, 'xp', '7', $this->flexbook->contextid);
        $stored = $DB->get_record('flexbook_items', ['id' => $item->id]);
        $this->assertSame('After', $stored->title);
        $this->assertEquals(7, $stored->xp);

        // A real column that is not inline-editable.
        try {
            util::quick_edit($item->id, 'courseid', '1', $this->flexbook->contextid);
            $this->fail('Writing a column outside the allowlist should have been refused.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertEquals(
                $this->flexbook->courseid,
                $DB->get_field('flexbook_items', 'courseid', ['id' => $item->id])
            );
        }

        // And a name that is no column at all.
        $this->expectException(\invalid_parameter_exception::class);
        util::quick_edit($item->id, 'nosuchcolumn', '1', $this->flexbook->contextid);
    }

    /**
     * view.php reads the interaction list by course module id, not by instance id.
     *
     * Pinned against the source because no runtime assertion can see it: the two ids differ only
     * by coincidence, so a page keyed by the wrong one still renders, and the whole suite stayed
     * green through the original defect. The upstream sync reintroduced `$cm->instance` on this
     * exact line -- it is literally the other side of that merge conflict -- so the regression has
     * now happened once for real.
     *
     * @return void
     */
    public function test_view_reads_the_interaction_list_by_course_module_id(): void {
        global $CFG;

        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $this->assertNotFalse($view);

        $this->assertStringContainsString(
            'util::get_items($cm->id, $modulecontext->id)',
            $view,
            'view.php must key the interaction list by the course module id, which is what '
                . 'flexbook_items.cmid holds and what get_cached_items() is keyed by'
        );
        $this->assertStringNotContainsString(
            'util::get_items($cm->instance',
            $view,
            'the instance id addresses another activity whenever it collides with a course module id'
        );
    }

    /**
     * A posted detail keeps its summary only when it is text, which every reader of the report takes it for.
     *
     * @return void
     */
    public function test_save_progress_drops_a_summary_that_is_not_text(): void {
        global $DB;
        $item = $this->create_item($this->flexbook, ['xp' => 10]);
        $cases = [[7, false], [['a' => 1], false], [true, false], ['<i class="bi"></i>', true]];
        foreach ($cases as [$summary, $kept]) {
            $detail = ['reportView' => $summary] + json_decode($this->completion_details($item->id), true);
            util::save_progress(
                $this->flexbook->cmid,
                $this->learner->id,
                '[]',
                json_encode($detail),
                true,
                'richtext',
                '',
                0,
                0,
                0,
                0,
                10,
                false,
                $this->flexbook->courseid
            );
            $stored = $DB->get_field('flexbook_completion', 'completiondetails', ['userid' => $this->learner->id], MUST_EXIST);
            $stored = json_decode(json_decode($stored)[0], true);
            $this->assertEquals($item->id, $stored['id'], 'the control: the detail was stored');
            $this->assertSame($kept ? $summary : null, $stored['reportView'] ?? null);
        }
    }

    /**
     * A teacher's override of one interaction leaves the worth of a legacy completion beside it.
     *
     * @return void
     */
    public function test_an_override_keeps_a_legacy_completion(): void {
        global $DB;
        $legacy = $this->create_item($this->flexbook, ['xp' => 10]);
        $fresh = $this->create_item($this->flexbook, ['xp' => 10]);
        $progress = util::get_or_create_progress($this->flexbook->cmid, $this->learner->id, $this->flexbook->courseid);
        $DB->update_record('flexbook_completion', (object) [
            'id' => $progress->id,
            'completeditems' => json_encode([(string) $legacy->id, (string) $fresh->id]),
            'completiondetails' => json_encode([
                json_encode(['id' => $legacy->id, 'percent' => 1]),
                json_encode(['id' => $fresh->id, 'percent' => 1, 'xp' => 10]),
            ]),
            'xp' => 20,
        ]);
        $this->setAdminUser();

        $answer = json_decode(util::override_completion_xp(
            $progress->id,
            $fresh->id,
            $this->learner->id,
            $this->flexbook->contextid,
            8
        ), true);

        $this->assertArrayNotHasKey('error', $answer);
        $this->assertEquals(8, $answer['itemxp'], 'the control: the override took');
        $this->assertEquals(18, $answer['xp']);
        $this->assertEquals(18, $DB->get_field('flexbook_completion', 'xp', ['id' => $progress->id]));

        // Overriding the legacy one, the event tells what it was worth until then.
        $sink = $this->redirectEvents();
        util::override_completion_xp($progress->id, $legacy->id, $this->learner->id, $this->flexbook->contextid, 5);
        $events = array_filter($sink->get_events(), fn($event) => $event instanceof event\xp_overridden);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals(['itemid' => (int) $legacy->id, 'oldxp' => 10, 'newxp' => 5], reset($events)->other);
        $this->assertEquals(13, $DB->get_field('flexbook_completion', 'xp', ['id' => $progress->id]));
    }

    /**
     * A replaced log keeps the time it was made, and is still the one a content type resumes from.
     *
     * @return void
     */
    public function test_a_replaced_log_keeps_its_creation_time(): void {
        global $DB;
        $item = $this->create_item($this->flexbook);
        $save = fn(string $text, int $replace) => util::save_log(
            $this->learner->id,
            $item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => $text]),
            $this->flexbook->contextid,
            $replace
        );
        $replaced = $save('first', 0);
        $other = $save('second', 0);
        $made = time() - WEEKSECS;
        // The row a replace picks is the last modified, here the one made first.
        $DB->update_record('flexbook_log', (object) ['id' => $replaced->id, 'timecreated' => $made, 'timemodified' => $made + 20]);
        $DB->update_record('flexbook_log', (object) [
            'id' => $other->id,
            'timecreated' => $made + 10,
            'timemodified' => $made + 10,
        ]);

        $answer = $save('newer', 1);

        $this->assertEquals($replaced->id, $answer->id, 'the control: the newest row was replaced');
        $stored = $DB->get_record('flexbook_log', ['id' => $replaced->id], '*', MUST_EXIST);
        $this->assertEquals($made, $stored->timecreated);
        $this->assertGreaterThan($made + 20, $stored->timemodified);
        $this->assertSame('newer', $stored->text1);
        $this->assertSame(userdate($made, get_string('strftimedatetime', 'langconfig')), $answer->formattedtimecreated);

        $logs = util::get_logs_by_userids([$this->learner->id], $item->id, $this->flexbook->contextid, '', $this->flexbook->cmid);
        $this->assertEquals([$replaced->id, $other->id], array_column($logs, 'id'));
    }

    /**
     * A page whose XP was lowered counts at its new worth, one deleted or no longer tracked for nothing.
     *
     * @return void
     */
    public function test_xp_counts_at_todays_worth(): void {
        global $DB;
        $lowered = $this->create_item($this->flexbook, ['xp' => 10]);
        $deleted = $this->create_item($this->flexbook, ['xp' => 10]);
        $untracked = $this->create_item($this->flexbook, ['xp' => 10]);
        $last = $this->create_item($this->flexbook, ['xp' => 10]);
        foreach ([$lowered, $deleted, $untracked] as $item) {
            $this->mark_done($item);
        }
        $xp = fn() => (float) $DB->get_field('flexbook_completion', 'xp', ['userid' => $this->learner->id], MUST_EXIST);
        $this->assertSame(30.0, $xp(), 'the control: three pages of 10');

        $DB->set_field('flexbook_items', 'xp', 2, ['id' => $lowered->id]);
        $DB->set_field('flexbook_items', 'hascompletion', 0, ['id' => $untracked->id]);
        util::delete_item($deleted->id, $this->flexbook->cmid, $this->flexbook->contextid);

        $this->mark_done($last);
        $this->assertSame(12.0, $xp());
    }

    /**
     * Half the answers of a page stay half of what it is worth after a teacher lowered its XP.
     *
     * @return void
     */
    public function test_a_partial_score_stays_partial_when_the_xp_is_lowered(): void {
        global $DB;
        $quiz = $this->create_item($this->flexbook, ['xp' => 10]);
        $other = $this->create_item($this->flexbook, ['xp' => 10]);
        $save = fn(\stdClass $item, float $earned): float => (float) util::save_progress(
            $this->flexbook->cmid,
            $this->learner->id,
            '[]',
            $this->completion_details($item->id, $earned),
            true,
            'richtext'
        )->xp;
        $worth = function (float $xp) use ($DB, $quiz): void {
            $DB->set_field('flexbook_items', 'xp', $xp, ['id' => $quiz->id]);
            util::invalidate_items_cache($this->flexbook->cmid);
        };
        $this->setUser($this->learner);
        $this->assertSame(5.0, $save($quiz, 5), 'control: half of 10');
        $worth(4);
        $this->assertSame(12.0, $save($other, 10), 'half of 4, and 10');
        $worth(5);
        $this->assertSame(12.5, $save($other, 10), 'half of 5, and 10');
        $worth(20);
        $this->assertSame(15.0, $save($other, 10), 'raised, it counts what was earned');
        $worth(5);
        $this->assertSame(15.0, $save($quiz, 5), 'control: full marks are full');
    }

    /**
     * What a stored detail counts for: its share of the present worth, except where its XP is that share rounded.
     *
     * @param float $xp The stored XP.
     * @param mixed $percent The stored percent.
     * @param float $worth What the page is worth now.
     * @param float $counted The XP that counts.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('stored_detail_provider')]
    public function test_a_stored_detail_counts_for_its_share(float $xp, mixed $percent, float $worth, float $counted): void {
        $detail = (object) ['id' => 1, 'xp' => $xp, 'percent' => $percent];
        $this->assertEqualsWithDelta($counted, util::sum_completed_xp([$detail], ['1'], ['1' => $worth]), 0.0001);
    }

    /**
     * Details as older versions and quizzes stored them.
     *
     * @return array
     */
    public static function stored_detail_provider(): array {
        return [
            'lowered since' => [7, 0.7, 5, 3.5],
            'rounded up by an older quiz' => [7, 2 / 3, 10, 7],
            'rounded down by an older quiz' => [3, 1 / 3, 10, 3],
            'rounded, and lowered since' => [7, 2 / 3, 6, 4],
            'no percent' => [7, null, 5, 5],
            'a percent above all of it' => [7, 1.6, 5, 5],
            'rounded above a worth that is no whole number' => [5, 1, 4.5, 4.5],
        ];
    }

    /**
     * Clearing the only page of the map a learner opened leaves an empty map, not a list.
     *
     * @return void
     */
    public function test_a_clear_leaves_the_map_of_views_a_map(): void {
        global $DB;
        $first = $this->create_item($this->flexbook);
        $second = $this->create_item($this->flexbook);
        $progress = $this->mark_done($first);
        $details = fn() => $DB->get_field('flexbook_completion', 'details', ['id' => $progress->id], MUST_EXIST);
        $view = ['t' => 5, 'v' => 1];
        $DB->set_field(
            'flexbook_completion',
            'details',
            json_encode([$first->id => $view, $second->id => $view]),
            ['id' => $progress->id]
        );

        util::delete_completion_data($progress->id, $first->id, $this->learner->id, $this->flexbook->contextid);
        $this->assertSame(json_encode([$second->id => $view]), $details());
        util::delete_completion_data($progress->id, $second->id, $this->learner->id, $this->flexbook->contextid);
        $this->assertSame('{}', $details());
    }

    /**
     * A list of pages read just before a page was added, and stored just after, is not served.
     *
     * @return void
     */
    public function test_a_list_overtaken_by_a_new_page_is_not_served(): void {
        global $DB;
        $first = $this->create_item($this->flexbook);
        $real = $DB;
        $added = null;
        // The other request adds its page between this one's read and its write to the cache.
        $DB = new class ($real, function () use (&$added) {
            $added = $this->create_item($this->flexbook);
        }) {
            /**
             * Wrap the database.
             *
             * @param \moodle_database $db The real one.
             * @param \Closure|null $meanwhile What another request does once the pages were read.
             */
            public function __construct(
                /** @var \moodle_database The real one. */
                private \moodle_database $db,
                /** @var \Closure|null What another request does once the pages were read. */
                private ?\Closure $meanwhile
            ) {
            }

            /**
             * Pass a call on, and let the other request in after the first read of the pages.
             *
             * @param string $name The method.
             * @param array $arguments Its arguments.
             * @return mixed
             */
            public function __call($name, $arguments) {
                $answer = $this->db->$name(...$arguments);
                if ($name === 'get_records' && $arguments[0] === 'flexbook_items' && $this->meanwhile) {
                    $meanwhile = $this->meanwhile;
                    $this->meanwhile = null;
                    $meanwhile();
                }
                return $answer;
            }
        };
        try {
            $before = util::get_cached_items($this->flexbook->cmid);
        } finally {
            $DB = $real;
        }

        $this->assertNotNull($added);
        $this->assertCount(1, $before, 'the control: the first read had not seen the new page');
        $ids = array_map(fn($item) => (int) $item->id, util::get_cached_items($this->flexbook->cmid));
        $this->assertEqualsCanonicalizing([$first->id, $added->id], $ids);

        // And a list nothing overtook is served from the cache.
        $reads = $DB->perf_get_reads();
        $this->assertCount(2, util::get_cached_items($this->flexbook->cmid));
        $this->assertSame($reads, $DB->perf_get_reads());
    }
}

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

use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/servergraded_contenttype.php');
require_once(__DIR__ . '/fixtures/duplicate_progress.php');

/**
 * What a clear and an un-mark leave on the learner's row: the percentage, the completion instant, core's completion
 * state, the tombstone a merge of duplicate rows weighs, and the completion instant that merge leaves; what the
 * learner's own clear is offered on, what a learner's un-mark may withdraw, and the completion detail a save stores
 * from what the browser posts.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'delete_completion_data')]
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'record_graded_completion')]
#[CoversMethod(\mod_flexbook\util::class, 'require_own_item_deletion_allowed')]
#[CoversMethod(\mod_flexbook\util::class, 'require_own_withdrawal_allowed')]
#[CoversClass(\mod_flexbook\completion_reconciler::class)]
final class clear_and_unmark_test extends \advanced_testcase {
    use duplicate_progress;
    use flexbook_fixture;

    /**
     * Make the pair unique again after a test that needed two rows.
     *
     * @return void
     */
    protected function tearDown(): void {
        $this->forbid_duplicate_progress();
        parent::tearDown();
    }

    /**
     * An activity with a threshold and its interactions, each worth 10 XP.
     *
     * @param int $threshold The completion percentage the activity requires; 0 for none.
     * @param int $count How many interactions.
     * @return array [activity, interaction ids]
     */
    private function activity(int $threshold, int $count): array {
        $flexbook = $this->create_flexbook(['completionpercentage' => $threshold]);
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = (int) $this->create_item($flexbook, ['xp' => 10])->id;
        }
        return [$flexbook, $items];
    }

    /**
     * A learner's completion row holding the given interactions as completed.
     *
     * @param \stdClass $flexbook The activity.
     * @param array $completed The completed interaction ids.
     * @param int $percentage The stored percentage.
     * @param int $timecompleted The stored completion instant.
     * @param int|null $userid The learner, or null for a new one.
     * @return array [row id, learner id]
     */
    private function row(\stdClass $flexbook, array $completed, int $percentage, int $timecompleted, ?int $userid = null): array {
        global $DB;
        $userid = $userid ?? (int) $this->getDataGenerator()->create_user()->id;
        $id = $this->insert_progress_row((object) [
            'cmid' => $flexbook->cmid,
            'userid' => $userid,
            'courseid' => $flexbook->courseid,
            'timecreated' => time(),
            'timecompleted' => $timecompleted,
            'completeditems' => json_encode(array_map('strval', $completed)),
            'completiondetails' => json_encode(array_map(fn($id) => json_encode(['id' => $id, 'xp' => 10]), $completed)),
            'completionpercentage' => $percentage,
            'xp' => 10 * count($completed),
        ]);
        return [$id, $userid];
    }

    /**
     * Mark one interaction done or un-mark it, through the player's save.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $userid The learner.
     * @param int $itemid The interaction.
     * @param bool $markdone True to mark it done, false to un-mark it.
     * @param bool $updatestate Whether core's completion state is updated.
     * @return \stdClass The record save_progress() returned.
     */
    private function save(\stdClass $flexbook, int $userid, int $itemid, bool $markdone, bool $updatestate = false): \stdClass {
        return util::save_progress(
            $flexbook->cmid,
            $userid,
            '[]',
            $this->completion_details($itemid),
            $markdone,
            'richtext',
            '',
            0,
            0,
            0,
            0,
            0,
            $updatestate,
            $flexbook->courseid
        );
    }

    /**
     * The learner's details on one row, keyed by interaction id.
     *
     * @param \stdClass $row The completion row.
     * @return array Interaction id => decoded detail.
     */
    private function details(\stdClass $row): array {
        $details = [];
        foreach (json_decode($row->completiondetails) as $entry) {
            $detail = json_decode($entry);
            $details[(int) $detail->id] = $detail;
        }
        return $details;
    }

    /**
     * A clear that takes a learner below the threshold recomputes the percentage and takes the completion instant
     * away; one that leaves them at the threshold keeps the original instant.
     *
     * @return void
     */
    public function test_a_clear_below_the_threshold_takes_the_completion_away(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(50, 4);
        $instant = time() - DAYSECS;

        [$below] = $this->row($flexbook, [$items[0], $items[1]], 50, $instant);
        [$still] = $this->row($flexbook, [$items[0], $items[1], $items[2]], 75, $instant);
        util::delete_completion_data($below, $items[0], 0, $flexbook->contextid);
        util::delete_completion_data($still, $items[0], 0, $flexbook->contextid);

        $row = $DB->get_record('flexbook_completion', ['id' => $below]);
        $this->assertEquals(25, (int) $row->completionpercentage, 'the percentage was not recomputed');
        $this->assertEquals(0, (int) $row->timecompleted, 'a learner below the threshold kept the completion');
        $row = $DB->get_record('flexbook_completion', ['id' => $still]);
        $this->assertEquals(50, (int) $row->completionpercentage, 'the control: the percentage moves here too');
        $this->assertEquals($instant, (int) $row->timecompleted, 'a learner still at the threshold lost the original instant');
    }

    /**
     * Without a threshold, complete means every reachable interaction, so any clear takes the instant away.
     *
     * @return void
     */
    public function test_a_clear_without_a_threshold_takes_the_completion_away(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(0, 2);
        $instant = time() - DAYSECS;

        [$id] = $this->row($flexbook, $items, 100, $instant);
        util::delete_completion_data($id, $items[1], 0, $flexbook->contextid);

        $row = $DB->get_record('flexbook_completion', ['id' => $id]);
        $this->assertEquals(50, (int) $row->completionpercentage);
        $this->assertEquals(0, (int) $row->timecompleted);
        $this->assertSame([(string) $items[0]], json_decode($row->completeditems));
    }

    /**
     * A clear never stamps a completion: a row saved under a higher threshold can meet today's after the clear, and
     * still has no instant.
     *
     * @return void
     */
    public function test_a_clear_never_stamps_a_completion(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(50, 4);

        // Three of four, saved while the activity asked for 100%: no instant.
        [$id] = $this->row($flexbook, [$items[0], $items[1], $items[2]], 75, 0);
        util::delete_completion_data($id, $items[0], 0, $flexbook->contextid);

        $row = $DB->get_record('flexbook_completion', ['id' => $id]);
        // The control: the clear was written, and the row now meets the rule it was not stamped for.
        $this->assertEquals(50, (int) $row->completionpercentage);
        $this->assertEquals(0, (int) $row->timecompleted, 'a clear stamped a completion');
    }

    /**
     * Core's completion state goes back to incomplete when a clear takes the learner below the percentage rule.
     *
     * @return void
     */
    public function test_a_clear_updates_core_completion(): void {
        global $DB;
        $this->resetAfterTest();
        $this->enable_all_contenttypes();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $flexbook = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercentage' => 50,
        ]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $item = (int) $generator->create_interaction(['flexbookid' => $flexbook->id])->id;
        $generator->create_interaction(['flexbookid' => $flexbook->id]);
        $flexbook->courseid = (int) $course->id;
        $flexbook->contextid = (int) \context_module::instance($flexbook->cmid)->id;
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $state = fn() => (int) $DB->get_field(
            'course_modules_completion',
            'completionstate',
            ['coursemoduleid' => $flexbook->cmid, 'userid' => $learner->id]
        );

        $this->setUser($learner);
        $record = $this->save($flexbook, (int) $learner->id, $item, true, true);
        // The control: the save made the learner complete.
        $this->assertEquals(COMPLETION_COMPLETE, $state());

        $this->setAdminUser();
        util::delete_completion_data($record->id, $item, 0, $flexbook->contextid);

        $this->assertEquals(COMPLETION_INCOMPLETE, $state(), 'core still holds the completion the clear took away');
    }

    /**
     * An un-mark through the player's save leaves the tombstone a clear leaves, dated; a later mark-done replaces
     * it; the XP and the percentage are what an un-mark always left.
     *
     * @return void
     */
    public function test_an_unmark_leaves_a_dated_tombstone(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(0, 2);
        $learner = $this->getDataGenerator()->create_and_enrol(get_course($flexbook->courseid), 'student');
        $this->setUser($learner);
        $userid = (int) $learner->id;

        $this->save($flexbook, $userid, $items[0], true);
        $record = $this->save($flexbook, $userid, $items[1], true);
        $row = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        // The control: before the un-mark the detail is a live one.
        $this->assertEmpty($this->details($row)[$items[0]]->deleted ?? null);
        $this->assertEquals(20, (float) $row->xp);

        $this->save($flexbook, $userid, $items[0], false);

        $row = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $details = $this->details($row);
        $this->assertTrue($details[$items[0]]->deleted ?? false, 'the un-mark left no tombstone');
        $this->assertIsNumeric($details[$items[0]]->timedeleted ?? null, 'the tombstone carries no time');
        $this->assertGreaterThanOrEqual((time() - MINSECS) * 1000, $details[$items[0]]->timedeleted, 'not milliseconds');
        $this->assertSame([(string) $items[1]], json_decode($row->completeditems));
        $this->assertEquals(10, (float) $row->xp);
        $this->assertEquals(50, (int) $row->completionpercentage);

        $this->save($flexbook, $userid, $items[0], true);

        $row = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $entries = array_filter(
            array_map('json_decode', json_decode($row->completiondetails)),
            fn($detail) => (int) $detail->id === $items[0]
        );
        $this->assertCount(1, $entries, 'the tombstone stayed beside the new detail');
        $this->assertEmpty(reset($entries)->deleted ?? null, 'the mark-done did not replace the tombstone');
        $this->assertEquals(20, (float) $row->xp);
    }

    /**
     * A learner's two rows, one with an older completion of an interaction and the other with its un-mark, merge to
     * the interaction not completed; a completion later than the un-mark survives the merge.
     *
     * @return void
     */
    public function test_an_unmark_survives_a_merge_of_duplicate_rows(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(0, 2);
        $course = get_course($flexbook->courseid);
        $cases = [
            'older completion' => (time() - HOURSECS) * 1000,
            'later completion' => (time() + HOURSECS) * 1000,
        ];
        $learners = [];
        foreach ($cases as $case => $completedat) {
            $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $learners[$case] = (int) $learner->id;
            // The save reads the oldest row, so the un-mark lands there and the duplicate keeps the completion.
            $this->row($flexbook, [], 0, 0, (int) $learner->id);
            [$duplicate] = $this->row($flexbook, [$items[0], $items[1]], 100, time(), (int) $learner->id);
            $DB->set_field('flexbook_completion', 'completiondetails', json_encode([
                json_encode(['id' => $items[0], 'xp' => 10, 'timecompleted' => $completedat]),
                json_encode(['id' => $items[1], 'xp' => 10, 'timecompleted' => $completedat]),
            ]), ['id' => $duplicate]);
            $this->setUser($learner);
            $this->save($flexbook, (int) $learner->id, $items[0], true);
            $this->save($flexbook, (int) $learner->id, $items[0], false);
        }
        $this->setAdminUser();

        $this->merge_duplicates();

        foreach ($learners as $case => $userid) {
            $this->assertSame(1, $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $userid]));
            $row = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $userid]);
            $completed = json_decode($row->completeditems);
            $details = $this->details($row);
            if ($case === 'older completion') {
                $this->assertNotContains((string) $items[0], $completed, 'the un-mark was undone by the merge');
                $this->assertTrue($details[$items[0]]->deleted ?? false, 'the merge dropped the tombstone');
                $this->assertEquals(10, (float) $row->xp, "{$case}: the un-marked interaction's XP came back");
            } else {
                $this->assertContains((string) $items[0], $completed, 'a completion after the un-mark was lost');
                $this->assertEquals(20, (float) $row->xp, $case);
            }
        }
    }

    /**
     * A grader's withdrawal of a completed interaction leaves the same dated tombstone an un-mark through the save
     * leaves, and a later graded completion replaces it.
     *
     * @return void
     */
    public function test_a_graders_withdrawal_leaves_a_dated_tombstone(): void {
        global $DB;
        $this->resetAfterTest();
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled() . ',ivplugin_richtext,fbtestfixture_graded',
            'mod_flexbook'
        );
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $generator->create_instance(['course' => $course->id, 'grade' => 100]);
        $graded = $generator->create_item($instance, [
            'type' => 'testgraded',
            'xp' => 10,
            'text2' => 'key',
            'completiontracking' => 'complete',
        ]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cmid = (int) $instance->cmid;
        $userid = (int) $learner->id;

        $record = util::record_graded_completion($cmid, $userid, (int) $graded->id, ['xp' => 10], '{"answer":"B"}');
        // The control: before the withdrawal the detail is a live one and the interaction is completed.
        $row = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertEmpty($this->details($row)[(int) $graded->id]->deleted ?? null);
        $this->assertSame([(string) $graded->id], json_decode($row->completeditems));

        util::record_graded_completion($cmid, $userid, (int) $graded->id, [], '', false);

        $row = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $details = $this->details($row);
        $this->assertCount(1, $details);
        $this->assertTrue($details[(int) $graded->id]->deleted ?? false, 'the withdrawal left no tombstone');
        $this->assertIsNumeric($details[(int) $graded->id]->timedeleted ?? null, 'the tombstone carries no time');
        $this->assertGreaterThanOrEqual((time() - MINSECS) * 1000, $details[(int) $graded->id]->timedeleted, 'not milliseconds');
        $this->assertSame([], json_decode($row->completeditems));
        $this->assertEquals(0, (float) $row->xp);

        util::record_graded_completion($cmid, $userid, (int) $graded->id, ['xp' => 10], '{"answer":"B"}');

        $row = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $details = $this->details($row);
        $this->assertCount(1, $details, 'the tombstone stayed beside the new detail');
        $this->assertEmpty($details[(int) $graded->id]->deleted ?? null, 'the graded completion did not replace the tombstone');
        $this->assertSame([(string) $graded->id], json_decode($row->completeditems));
    }

    /**
     * Merging a learner's duplicate rows takes the completion instant away only when a clear took the merged row
     * below the activity's rule: without a clear the earliest instant survives, and a clear that leaves the row at
     * the threshold keeps it.
     *
     * @return void
     */
    public function test_a_merge_after_a_winning_clear_takes_the_completion_instant_away(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(50, 4);
        $instant = time() - DAYSECS;
        $tombstone = json_encode(['id' => $items[0], 'deleted' => true, 'timedeleted' => (time() + HOURSECS) * 1000]);

        // The 'no clear' case stands below the rule too (saved while the threshold was lower), so only a clear tells it apart.
        // Per case: the first row's completed interactions and percentage, and whether the second row holds the clear.
        $cases = [
            'clear below the threshold' => [[$items[0], $items[1]], 50, true],
            'no clear' => [[$items[0]], 25, false],
            'clear leaving the threshold met' => [[$items[0], $items[1], $items[2]], 75, true],
        ];
        $learners = [];
        foreach ($cases as $case => [$completed, $percentage, $clear]) {
            [, $userid] = $this->row($flexbook, $completed, $percentage, $instant);
            [$second] = $this->row($flexbook, [], 0, 0, $userid);
            if ($clear) {
                $DB->set_field('flexbook_completion', 'completiondetails', json_encode([$tombstone]), ['id' => $second]);
            }
            $learners[$case] = $userid;
        }
        $this->setAdminUser();

        $this->merge_duplicates();

        $expected = [
            'clear below the threshold' => [25, 0],
            'no clear' => [25, $instant],
            'clear leaving the threshold met' => [50, $instant],
        ];
        foreach ($learners as $case => $userid) {
            $criteria = ['cmid' => $flexbook->cmid, 'userid' => $userid];
            $this->assertSame(1, $DB->count_records('flexbook_completion', $criteria), $case);
            $row = $DB->get_record('flexbook_completion', $criteria);
            $this->assertEquals($expected[$case][0], (int) $row->completionpercentage, "{$case}: the percentage");
            $this->assertEquals($expected[$case][1], (int) $row->timecompleted, "{$case}: the completion instant");
        }
    }

    /**
     * Mark one interaction done through the player's save, with a completion detail exactly as given.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $userid The learner.
     * @param array $detail The detail the browser posts.
     * @return \stdClass|array The record save_progress() returned, or the session progress for a guest.
     */
    private function post(\stdClass $flexbook, int $userid, array $detail) {
        return util::save_progress(
            $flexbook->cmid,
            $userid,
            '[]',
            json_encode($detail),
            true,
            'richtext',
            '',
            0,
            0,
            0,
            0,
            0,
            false,
            $flexbook->courseid
        );
    }

    /**
     * A posted detail names its interaction by a positive integer id, stored as an integer; a numeric timecompleted
     * is never stored later than now and any other one is dropped; a posted tombstone is not stored.
     *
     * @return void
     */
    public function test_a_posted_detail_is_stored_as_the_server_owns_it(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(0, 2);
        $learner = (int) $this->getDataGenerator()->create_user()->id;
        $this->setUser($learner);
        $stored = function () use ($DB, $flexbook, $learner): array {
            $row = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $learner], '*', MUST_EXIST);
            return $this->details($row);
        };

        foreach (["{$items[0]}.1", "{$items[0]}.0", $items[0] + 0.5, '0', -$items[0], 'abc', " {$items[0]}", true] as $id) {
            try {
                $this->post($flexbook, $learner, ['id' => $id, 'xp' => 10]);
                $this->fail('A detail was saved under the id ' . json_encode($id));
            } catch (\invalid_parameter_exception $e) {
                $this->assertStringContainsString('positive integer id', $e->getMessage());
            }
        }
        $this->assertFalse(
            $DB->record_exists('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $learner]),
            'a refused save wrote a row'
        );

        // A string of digits, as the player may send it, is the interaction and is stored as an integer.
        $before = time() * 1000;
        $this->post($flexbook, $learner, [
            'id' => (string) $items[0],
            'xp' => 10,
            'timecompleted' => (time() + YEARSECS) * 1000,
            'deleted' => true,
            'timedeleted' => (time() + YEARSECS) * 1000,
        ]);
        $after = time() * 1000;
        $raw = json_decode(json_decode($DB->get_field(
            'flexbook_completion',
            'completiondetails',
            ['cmid' => $flexbook->cmid, 'userid' => $learner]
        ))[0]);
        $this->assertSame($items[0], $raw->id, 'the id was stored as posted');
        $this->assertGreaterThanOrEqual($before, $raw->timecompleted);
        $this->assertLessThanOrEqual($after, $raw->timecompleted, 'a completion time in the future was stored');
        $this->assertFalse(isset($raw->deleted), 'a posted tombstone flag was stored');
        $this->assertFalse(isset($raw->timedeleted), 'a posted clear time was stored');

        // Control: a past time is kept as posted; without one, none is added; a non-numeric one is dropped.
        $past = (time() - HOURSECS) * 1000;
        $this->post($flexbook, $learner, ['id' => $items[0], 'xp' => 10, 'timecompleted' => $past]);
        $this->assertEquals($past, $stored()[$items[0]]->timecompleted);
        $this->post($flexbook, $learner, ['id' => $items[1], 'xp' => 10]);
        $this->assertFalse(property_exists($stored()[$items[1]], 'timecompleted'), 'a completion time was invented');
        $this->post($flexbook, $learner, ['id' => $items[1], 'xp' => 10, 'timecompleted' => 'soon']);
        $this->assertFalse(property_exists($stored()[$items[1]], 'timecompleted'), 'a non-numeric time was stored');
        $this->assertDebuggingNotCalled();
        $row = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $learner]);
        $this->assertEqualsCanonicalizing([(string) $items[0], (string) $items[1]], json_decode($row->completeditems));
    }

    /**
     * A guest's session progress keeps the posted detail cleaned the same way.
     *
     * @return void
     */
    public function test_a_guests_posted_detail_is_cleaned_too(): void {
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(0, 2);
        $this->setGuestUser();
        $guest = (int) guest_user()->id;

        // The session keeps details only once it holds progress.
        $this->post($flexbook, $guest, ['id' => $items[1], 'xp' => 10]);
        $progress = $this->post($flexbook, $guest, [
            'id' => (string) $items[0],
            'xp' => 10,
            'timecompleted' => (time() + YEARSECS) * 1000,
            'deleted' => true,
            'timedeleted' => 1,
        ]);
        $this->assertDebuggingNotCalled();
        $details = array_map('json_decode', json_decode($progress['completiondetails']));
        $this->assertCount(1, $details, 'Precondition: the detail was kept in the session');
        $this->assertSame($items[0], $details[0]->id);
        $this->assertLessThanOrEqual(time() * 1000, $details[0]->timecompleted, 'a completion time in the future was kept');
        $this->assertFalse(isset($details[0]->deleted), 'a posted tombstone flag was kept');
        $this->assertFalse(isset($details[0]->timedeleted), 'a posted clear time was kept');
    }

    /**
     * A completion time posted in the future does not outlive a teacher's clear through a merge of the learner's
     * duplicate rows; the control, a completion the row records after the clear, does.
     *
     * @return void
     */
    public function test_a_posted_future_time_does_not_outlive_a_clear_in_a_merge(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, $items] = $this->activity(0, 2);
        $learners = [];
        foreach (['posted' => true, 'control' => false] as $case => $posted) {
            $learner = (int) $this->getDataGenerator()->create_user()->id;
            $learners[$case] = $learner;
            // The save reads the oldest row; the duplicate holds the completion the teacher clears.
            [$oldest] = $this->row($flexbook, [], 0, 0, $learner);
            [$duplicate] = $this->row($flexbook, [$items[0]], 50, 0, $learner);
            $this->setUser($learner);
            $this->post($flexbook, $learner, ['id' => $items[0], 'xp' => 10, 'timecompleted' => (time() + YEARSECS) * 1000]);
            $this->setAdminUser();
            util::delete_completion_data($duplicate, $items[0], $learner, $flexbook->contextid);
            if (!$posted) {
                // A completion recorded after the clear, which only the server can write.
                $DB->set_field('flexbook_completion', 'completiondetails', json_encode([
                    json_encode(['id' => $items[0], 'xp' => 10, 'timecompleted' => (time() + HOURSECS) * 1000]),
                ]), ['id' => $oldest]);
            }
        }

        $this->merge_duplicates();
        $this->assertDebuggingNotCalled();

        $merged = fn($learner) => $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $learner]);
        $row = $merged($learners['posted']);
        $this->assertNotContains((string) $items[0], json_decode($row->completeditems), 'the posted time outlived the clear');
        $this->assertTrue($this->details($row)[$items[0]]->deleted ?? false);
        $this->assertContains(
            (string) $items[0],
            json_decode($merged($learners['control'])->completeditems),
            'control: a completion after the clear survives the merge'
        );
    }

    /**
     * Once the learner's activity completion is recorded, a failed one included, only deleteaftercomplete offers the
     * learner's own clear, as the player's isCompleted reads it; deletebeforecomplete no longer does.
     *
     * @return void
     */
    public function test_own_clear_follows_the_activity_completion_state(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $seed = function (array $advanced, int $state) use ($DB, $learner, $course) {
            $flexbook = $this->create_flexbook([], $course, ['completion' => COMPLETION_TRACKING_MANUAL]);
            $item = $this->create_item($flexbook, ['advanced' => json_encode($advanced), 'completiontracking' => 'complete']);
            $record = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
            $DB->set_field('flexbook_completion', 'completeditems', json_encode([(string) $item->id]), ['id' => $record->id]);
            $DB->insert_record('course_modules_completion', (object) [
                'coursemoduleid' => $flexbook->cmid,
                'userid' => $learner->id,
                'completionstate' => $state,
                'timemodified' => time(),
            ]);
            return [$flexbook, $item, $record];
        };
        $completed = function (\stdClass $record) use ($DB) {
            return json_decode($DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]));
        };
        $clear = function (array $seeded) use ($learner) {
            global $PAGE;
            // A fresh page per call, as a web service request has.
            $PAGE = new \moodle_page();
            [$flexbook, $item, $record] = $seeded;
            return external\actions::delete_own_completion_data($flexbook->contextid, $record->id, $item->id, $learner->id);
        };

        $cases = [
            'complete, offered before completion' => [['deletebeforecomplete' => 1], COMPLETION_COMPLETE, false],
            'failed, offered before completion' => [['deletebeforecomplete' => 1], COMPLETION_COMPLETE_FAIL, false],
            'complete, offered after completion' => [['deleteaftercomplete' => 1], COMPLETION_COMPLETE, true],
            'failed, offered after completion' => [['deleteaftercomplete' => 1], COMPLETION_COMPLETE_FAIL, true],
        ];
        $seeded = [];
        foreach ($cases as $case => $spec) {
            $seeded[$case] = $seed($spec[0], $spec[1]);
        }
        \cache::make('core', 'completion')->purge();
        $this->setUser($learner);

        foreach ($cases as $case => $spec) {
            $record = $seeded[$case][2];
            $itemid = (string) $seeded[$case][1]->id;
            if ($spec[2]) {
                // The controls: the same states offer the clear through deleteaftercomplete.
                $clear($seeded[$case]);
                $this->assertSame([], $completed($record), "{$case}: not cleared");
                continue;
            }
            try {
                $clear($seeded[$case]);
                $this->fail("{$case}: cleared");
            } catch (\moodle_exception $e) {
                $this->assertSame('nopermission', $e->errorcode, $case);
            }
            $this->assertSame([$itemid], $completed($record), "{$case}: the refused clear took the completion away");
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * The player un-marks an interaction before it asks for the learner's own clear; when that un-mark takes the
     * activity back to incomplete, deleteaftercomplete still offers the clear of what is left. The control: the
     * same setting does not offer the clear of an interaction still completed in an activity that is not complete.
     *
     * @return void
     */
    public function test_own_clear_after_the_players_unmark_is_accepted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->enable_all_contenttypes();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $flexbook = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercentage' => 50,
        ]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $afteronly = [
            'flexbookid' => $flexbook->id,
            'advanced' => json_encode(['deleteaftercomplete' => 1]),
            'completiontracking' => 'complete',
        ];
        $item = (int) $generator->create_interaction($afteronly)->id;
        $kept = (int) $generator->create_interaction($afteronly)->id;
        $generator->create_interaction(['flexbookid' => $flexbook->id]);
        $flexbook->courseid = (int) $course->id;
        $flexbook->contextid = (int) \context_module::instance($flexbook->cmid)->id;
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $state = fn() => (int) $DB->get_field(
            'course_modules_completion',
            'completionstate',
            ['coursemoduleid' => $flexbook->cmid, 'userid' => $learner->id]
        );
        $clear = function (int $itemid, int $recordid) use ($flexbook, $learner) {
            global $PAGE;
            // A fresh page per call, as a web service request has.
            $PAGE = new \moodle_page();
            return external\actions::delete_own_completion_data($flexbook->contextid, $recordid, $itemid, $learner->id);
        };

        $this->setUser($learner);
        $this->save($flexbook, (int) $learner->id, $item, true, true);
        $record = $this->save($flexbook, (int) $learner->id, $kept, true, true);
        $this->assertEquals(COMPLETION_COMPLETE, $state(), 'Precondition: two of three make the activity complete');
        // The player's un-mark, before its clear.
        $record = $this->save($flexbook, (int) $learner->id, $item, false, true);
        $this->assertEquals(COMPLETION_INCOMPLETE, $state(), 'Precondition: the un-mark took the activity back');
        $completed = fn() => json_decode($DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]));
        $this->assertSame([(string) $kept], $completed());

        // The control: an interaction offered only after completion, still completed, in an incomplete activity.
        try {
            $clear($kept, (int) $record->id);
            $this->fail('An interaction still completed was cleared through deleteaftercomplete before completion');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
            // The player shows this to the learner, so it is a sentence and not the key of a missing string.
            $this->assertStringContainsString(get_string('nopermission', 'mod_interactivevideo'), $e->getMessage());
        }
        $this->assertSame([(string) $kept], $completed());

        $result = $clear($item, (int) $record->id);
        $this->assertSame('success', $result['status'], 'the clear the player offered was refused after its un-mark');
        $this->assertTrue($this->details($DB->get_record('flexbook_completion', ['id' => $record->id]))[$item]->deleted);
        $this->assertDebuggingNotCalled();
    }

    /**
     * One interaction of a fresh activity whose completion core tracks, a learner's row and core's state for them.
     *
     * Core's state is written as it stands, so the activity is complete or not whatever the row holds, as the
     * own clear's test seeds it.
     *
     * @param \stdClass $course A course with completion enabled.
     * @param int $userid The learner.
     * @param array $item Overrides for the interaction, most usefully completiontracking and advanced.
     * @param bool $listed Whether the learner's row lists the interaction as completed.
     * @param int $state Core's completion state of the activity for the learner.
     * @param array $displayoptions The activity's display options.
     * @return array [activity, interaction id, row id]
     */
    private function seed_unmark(
        \stdClass $course,
        int $userid,
        array $item,
        bool $listed,
        int $state,
        array $displayoptions = []
    ): array {
        global $DB;
        $flexbook = $this->create_flexbook(
            ['displayoptions' => json_encode($displayoptions)],
            $course,
            ['completion' => COMPLETION_TRACKING_MANUAL]
        );
        $itemid = (int) $this->create_item($flexbook, $item)->id;
        [$rowid] = $this->row($flexbook, $listed ? [$itemid] : [], $listed ? 100 : 0, 0, $userid);
        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $flexbook->cmid,
            'userid' => $userid,
            'completionstate' => $state,
            'timemodified' => time(),
        ]);
        return [$flexbook, $itemid, $rowid];
    }

    /**
     * The columns of a completion row a save writes.
     *
     * @param int $rowid The row.
     * @return array Column => value.
     */
    private function written_columns(int $rowid): array {
        global $DB;
        return (array) $DB->get_record(
            'flexbook_completion',
            ['id' => $rowid],
            'completeditems, completiondetails, xp, completionpercentage, timecompleted',
            MUST_EXIST
        );
    }

    /**
     * A learner's un-mark of an interaction their row lists as completed follows their own clear: accepted on a manual
     * interaction, under the deletion setting for the activity's state, or where the activity lets learners delete
     * their progress; refused otherwise, with the row left as it was. An un-mark of an interaction not completed
     * changes no completion and is accepted. After an accepted un-mark under a deletion setting, the player's own
     * clear that follows it goes through.
     *
     * @return void
     */
    public function test_an_unmark_follows_the_learners_own_clear(): void {
        global $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $userid = (int) $learner->id;
        $auto = ['completiontracking' => 'complete'];
        $before = $auto + ['advanced' => json_encode(['deletebeforecomplete' => 1])];
        $after = $auto + ['advanced' => json_encode(['deleteaftercomplete' => 1])];

        // Per case: the interaction, whether the row lists it, core's state, the activity's options, whether accepted.
        $cases = [
            'automatic without a setting' => [$auto, true, COMPLETION_INCOMPLETE, [], false],
            'automatic without a setting, not completed' => [$auto, false, COMPLETION_INCOMPLETE, [], true],
            'view tracking without a setting' => [['completiontracking' => 'view'], true, COMPLETION_INCOMPLETE, [], false],
            'manual' => [['completiontracking' => 'manual'], true, COMPLETION_COMPLETE, [], true],
            'before completion, activity incomplete' => [$before, true, COMPLETION_INCOMPLETE, [], true],
            'before completion, activity complete' => [$before, true, COMPLETION_COMPLETE, [], false],
            'after completion, activity complete' => [$after, true, COMPLETION_COMPLETE, [], true],
            'after completion, activity incomplete' => [$after, true, COMPLETION_INCOMPLETE, [], false],
            'progress deletable before completion' => [
                $auto, true, COMPLETION_INCOMPLETE, ['beforecompletionbehavior' => ['allowdeleteprogress' => 1]], true,
            ],
            'progress deletable after completion only' => [
                $auto, true, COMPLETION_INCOMPLETE, ['aftercompletionbehavior' => ['allowdeleteprogress' => 1]], false,
            ],
        ];
        $seeded = [];
        foreach ($cases as $case => [$item, $listed, $state, $options]) {
            $seeded[$case] = $this->seed_unmark($course, $userid, $item, $listed, $state, $options);
        }
        \cache::make('core', 'completion')->purge();
        $this->setUser($learner);

        foreach ($cases as $case => [$item, , , , $accepted]) {
            [$flexbook, $itemid, $rowid] = $seeded[$case];
            $stored = $this->written_columns($rowid);
            if (!$accepted) {
                try {
                    $this->save($flexbook, $userid, $itemid, false);
                    $this->fail("{$case}: the un-mark was accepted");
                } catch (\moodle_exception $e) {
                    $this->assertSame('nopermission', $e->errorcode, $case);
                }
                $this->assertSame($stored, $this->written_columns($rowid), "{$case}: the refused un-mark wrote the row");
                continue;
            }
            $this->save($flexbook, $userid, $itemid, false);
            $columns = $this->written_columns($rowid);
            $this->assertSame([], json_decode($columns['completeditems']), "{$case}: still completed");
            // The tombstone is the sign the save ran, for the interaction that was not completed too.
            $details = array_map('json_decode', json_decode($columns['completiondetails']));
            $this->assertTrue(reset($details)->deleted ?? false, "{$case}: the un-mark left no tombstone");
            if (isset($item['advanced'])) {
                // The player's own clear that follows its un-mark.
                $PAGE = new \moodle_page();
                $result = external\actions::delete_own_completion_data($flexbook->contextid, $rowid, $itemid, $userid);
                $this->assertSame('success', $result['status'], "{$case}: the clear after the un-mark was refused");
            }
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * Marking done again an interaction already completed, as a resubmission does, is no un-mark: the rule does not
     * read it, so an interaction without a deletion setting takes the new detail.
     *
     * @return void
     */
    public function test_a_resubmission_is_not_an_unmark(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        [$flexbook, $itemid, $rowid] = $this->seed_unmark(
            $course,
            (int) $learner->id,
            ['completiontracking' => 'complete', 'xp' => 10],
            true,
            COMPLETION_INCOMPLETE
        );
        \cache::make('core', 'completion')->purge();
        $this->setUser($learner);

        util::save_progress(
            $flexbook->cmid,
            (int) $learner->id,
            '[]',
            $this->completion_details($itemid, 7),
            true,
            'richtext',
            '',
            0,
            0,
            0,
            0,
            0,
            false,
            $flexbook->courseid
        );

        $columns = $this->written_columns($rowid);
        $this->assertSame([(string) $itemid], json_decode($columns['completeditems']));
        $this->assertEquals(7, (float) $columns['xp'], 'the resubmission was not stored');
        // The control: an un-mark of the same interaction is refused.
        try {
            $this->save($flexbook, (int) $learner->id, $itemid, false);
            $this->fail('An un-mark without a deletion setting was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
        }
    }

    /**
     * Whoever may edit the report's completions un-marks a learner's completion that the learner could not, as their
     * clear of it would go through.
     *
     * @return void
     */
    public function test_an_unmark_by_a_report_editor_is_accepted(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        [$flexbook, $itemid, $rowid] = $this->seed_unmark(
            $course,
            (int) $learner->id,
            ['completiontracking' => 'complete'],
            true,
            COMPLETION_INCOMPLETE
        );
        \cache::make('core', 'completion')->purge();

        // The control: the learner may not withdraw this completion.
        $this->setUser($learner);
        try {
            $this->save($flexbook, (int) $learner->id, $itemid, false);
            $this->fail('The learner un-marked an interaction without a deletion setting');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
        }
        $this->assertSame([(string) $itemid], json_decode($this->written_columns($rowid)['completeditems']));

        $this->setUser($teacher);
        $this->save($flexbook, (int) $learner->id, $itemid, false);

        $this->assertSame([], json_decode($this->written_columns($rowid)['completeditems']), 'the report editor was refused');
    }

    /**
     * A browser un-mark of a server-graded interaction is refused as before, ahead of the un-mark rule: here the
     * caller could edit the report, which the rule would accept, and the grader's own withdrawal still goes through.
     *
     * @return void
     */
    public function test_an_unmark_of_a_server_graded_interaction_is_refused_first(): void {
        global $DB;
        $this->resetAfterTest();
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled() . ',ivplugin_richtext,fbtestfixture_graded',
            'mod_flexbook'
        );
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $generator->create_instance(['course' => $course->id, 'grade' => 100]);
        $graded = (int) $generator->create_item($instance, [
            'type' => 'testgraded',
            'xp' => 10,
            'text2' => 'key',
            'completiontracking' => 'complete',
        ])->id;
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cmid = (int) $instance->cmid;
        $record = util::record_graded_completion($cmid, (int) $learner->id, $graded, ['xp' => 10], '{"answer":"B"}');
        $stored = $this->written_columns((int) $record->id);

        $this->setAdminUser();
        try {
            util::save_progress(
                $cmid,
                (int) $learner->id,
                '[]',
                $this->completion_details($graded),
                false,
                'testgraded',
                '',
                0,
                0,
                0,
                0,
                0,
                false,
                $course->id
            );
            $this->fail('A browser un-mark of a server-graded interaction was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('servergradeditem', $e->errorcode);
        }
        $this->assertSame($stored, $this->written_columns((int) $record->id));

        util::record_graded_completion($cmid, (int) $learner->id, $graded, [], '', false);
        $this->assertSame([], json_decode($this->written_columns((int) $record->id)['completeditems']), 'the grader was refused');
    }
}

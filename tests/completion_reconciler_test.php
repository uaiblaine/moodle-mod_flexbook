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

use mod_flexbook\tests\fixtures\completion_lock_probe;
use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use mod_flexbook\tests\fixtures\tracking_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/recording_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/tracking_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/completion_lock_probe.php');
require_once(__DIR__ . '/fixtures/duplicate_progress.php');

/**
 * What the merge of a learner's duplicate rows keeps, and what follows it.
 *
 * The merge is also covered by replica_and_locks_test and clear_and_unmark_test, and the upgrade that runs it by
 * unique_progress_test.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\completion_reconciler::class)]
#[CoversMethod(\mod_flexbook\util::class, 'delete_completion_data')]
final class completion_reconciler_test extends \advanced_testcase {
    use duplicate_progress;
    use flexbook_fixture;

    /**
     * Restore the lock factory a test may have swapped.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $CFG;
        unset($CFG->lock_factory);
        $this->forbid_duplicate_progress();
        parent::tearDown();
    }

    /**
     * Insert completion rows for one learner, as replica lag left them behind.
     *
     * @param \stdClass $flexbook The activity, from create_flexbook().
     * @param int $userid The learner.
     * @param int $count How many rows.
     * @param array $fields Column values for every row.
     * @return array The row ids, oldest first.
     */
    private function rows_for(\stdClass $flexbook, int $userid, int $count = 2, array $fields = []): array {
        global $DB;
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = $this->insert_progress_row((object) array_merge([
                'cmid' => $flexbook->cmid,
                'userid' => $userid,
                'courseid' => $flexbook->courseid,
                'timecreated' => time(),
                'timecompleted' => 0,
                'completeditems' => '[]',
                'completiondetails' => '[]',
                'completionpercentage' => 0,
                'xp' => 0,
            ], $fields));
        }
        return $ids;
    }

    /**
     * For an interaction both rows carry, the detail showing more progress wins, field by field.
     *
     * @return void
     */
    public function test_the_detail_showing_more_progress_wins(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $items = [];
        foreach ([1, 2, 3, 4, 5] as $unused) {
            $items[] = (int) $this->create_item($flexbook, ['xp' => 10])->id;
        }
        [$quiz, $quizcontrol, $watched, $xponly, $plain] = $items;
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $encode = function (array $details) use ($items) {
            return [
                'completeditems' => json_encode(array_map('strval', $items)),
                'completiondetails' => json_encode(array_map('json_encode', $details)),
            ];
        };

        $this->rows_for($flexbook, $userid, 1, $encode([
            // A quiz attempt records when it finished: the later one is the learner's latest.
            ['id' => $quiz, 'timecompleted' => 1000000, 'xp' => 8],
            ['id' => $quizcontrol, 'timecompleted' => 3000000, 'xp' => 2],
            // A content type that records how much was watched or answered.
            ['id' => $watched, 'percentage' => 40, 'xp' => 10],
            ['id' => $xponly, 'xp' => 3],
            ['id' => $plain, 'note' => 'survivor'],
        ]));
        $this->rows_for($flexbook, $userid, 1, $encode([
            ['id' => $quiz, 'timecompleted' => 2000000, 'xp' => 5],
            ['id' => $quizcontrol, 'timecompleted' => 2000000, 'xp' => 9],
            ['id' => $watched, 'percentage' => 90, 'xp' => 2],
            ['id' => $xponly, 'xp' => 7],
            ['id' => $plain, 'note' => 'extra'],
        ]));

        $this->merge_duplicates();

        $row = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $userid], '*', MUST_EXIST);
        $details = [];
        foreach (json_decode($row->completiondetails) as $entry) {
            $detail = json_decode($entry);
            $details[(int) $detail->id] = $detail;
        }
        $this->assertEquals(2000000, $details[$quiz]->timecompleted, 'the later attempt lost to the earlier one');
        $this->assertEquals(5, $details[$quiz]->xp, 'timecompleted decides before xp');
        $this->assertEquals(3000000, $details[$quizcontrol]->timecompleted, 'an earlier attempt replaced a later one');
        $this->assertEquals(90, $details[$watched]->percentage, 'the lower percentage won');
        $this->assertEquals(2, $details[$watched]->xp, 'percentage decides before xp');
        $this->assertEquals(7, $details[$xponly]->xp);
        $this->assertSame('survivor', $details[$plain]->note, 'nothing tells these apart, so the survivor stays');
        $this->assertCount(5, $details);
        // The detail with no xp is credited the interaction's configured worth, as save_progress() does.
        $this->assertEquals(5 + 2 + 2 + 7 + 10, (float) $row->xp, 'the XP is the sum of the chosen details');
    }

    /**
     * An empty reading position on the survivor is filled from the newest removed row that has one;
     * a survivor's own is kept.
     *
     * @return void
     */
    public function test_the_reading_position_is_only_filled(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $cases = [
            'empty survivor' => [[0, 42], 42],
            'newest removed row wins' => [[0, 7, 11], 11],
            'a removed row without one is passed over' => [[0, 7, 0], 7],
            // The control: a survivor's own position is never replaced.
            'survivor has one' => [[5, 9], 5],
        ];
        $users = [];
        foreach ($cases as $case => [$positions]) {
            $users[$case] = (int) $this->getDataGenerator()->create_user()->id;
            foreach ($positions as $position) {
                $this->rows_for($flexbook, $users[$case], 1, ['lastviewed' => $position]);
            }
        }

        $this->merge_duplicates();

        foreach ($cases as $case => [, $expected]) {
            $this->assertEquals($expected, $DB->get_field('flexbook_completion', 'lastviewed', [
                'cmid' => $flexbook->cmid, 'userid' => $users[$case],
            ]), $case);
        }
    }

    /**
     * The learner is graded and completed from the merged row, after the merge and with the learner's lock released.
     *
     * @return void
     */
    public function test_the_merge_grades_and_completes_outside_the_lock(): void {
        global $CFG;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $generator->create_instance([
            'course' => $course->id,
            'grade' => 100,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercentage' => 100,
        ]);
        $one = $generator->create_item($instance, ['xp' => 10]);
        $two = $generator->create_item($instance, ['xp' => 10]);
        $flexbook = (object) ['cmid' => (int) $instance->cmid, 'courseid' => (int) $course->id];
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach ([$one, $two] as $item) {
            $this->rows_for($flexbook, (int) $student->id, 1, [
                'completeditems' => json_encode([(string) $item->id]),
                'completiondetails' => json_encode([json_encode(['id' => (int) $item->id, 'xp' => 10])]),
                'completionpercentage' => 50,
                'xp' => 10,
            ]);
        }
        $grade = function () use ($course, $instance, $student) {
            return grade_get_grades($course->id, 'mod', 'flexbook', $instance->id, $student->id)
                ->items[0]->grades[$student->id]->grade;
        };
        $this->assertEmpty($grade(), 'the precondition: nothing graded yet');

        $CFG->lock_factory = '\\' . tracking_lock_factory::class;
        tracking_lock_factory::$held = [];
        completion_lock_probe::$seen = [];
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\core\event\course_module_completion_updated',
            'callback' => '\\' . completion_lock_probe::class . '::observe',
        ]]);

        $merged = $this->merge_duplicates();
        $this->assertSame([[(int) $instance->cmid, (int) $student->id]], $merged);
        $this->assertSame([], completion_lock_probe::$seen, 'the merge itself completes nobody');
        $this->assertEmpty($grade(), 'the merge itself grades nobody');

        completion_reconciler::settle($merged);

        $this->assertNotEmpty(completion_lock_probe::$seen, 'the control: the merge raised no completion event');
        $this->assertSame([[]], completion_lock_probe::$seen, 'the completion event was raised under the learner\'s lock');
        $this->assertEquals(100, (float) $grade(), 'the merged XP was not graded');
    }

    /**
     * Two completion rows for a new learner, each listing the interactions with a live detail for each.
     *
     * @param \stdClass $flexbook The activity.
     * @param array $items The interaction ids both rows list.
     * @param array $older The details of the older row, the survivor.
     * @param array $newer The details of the newer row.
     * @return array [learner id, older row id, newer row id]
     */
    private function two_rows(\stdClass $flexbook, array $items, array $older, array $newer): array {
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $ids = [];
        foreach ([$older, $newer] as $details) {
            $ids[] = $this->rows_for($flexbook, $userid, 1, [
                'completeditems' => json_encode(array_map('strval', $items)),
                'completiondetails' => json_encode(array_map('json_encode', $details)),
                'completionpercentage' => 100,
                'xp' => 10 * count($items),
            ])[0];
        }
        return [$userid, $ids[0], $ids[1]];
    }

    /**
     * The learner's single row after a merge, with its details by interaction id.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $userid The learner.
     * @return array [row, details by id]
     */
    private function merged_row(\stdClass $flexbook, int $userid): array {
        global $DB;
        $row = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $userid], '*', MUST_EXIST);
        $details = [];
        foreach (json_decode($row->completiondetails) as $entry) {
            $detail = json_decode($entry);
            $details[(int) $detail->id] = $detail;
        }
        return [$row, $details];
    }

    /**
     * A clear of one interaction on either of a learner's two rows survives the merge: the interaction stays out
     * of the completed list, keeps its tombstone and its XP stays off the stored total.
     *
     * The control is the same clear without the tombstone, as a grader's withdrawal leaves it: the other row brings the
     * interaction and its XP back, which is what the merge did to every clear before.
     *
     * @return void
     */
    public function test_a_clear_survives_a_merge_of_duplicate_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $cleared = (int) $this->create_item($flexbook, ['xp' => 10])->id;
        $kept = (int) $this->create_item($flexbook, ['xp' => 10])->id;
        $before = (time() - HOURSECS) * 1000;
        $details = [
            ['id' => $cleared, 'xp' => 10, 'timecompleted' => $before],
            ['id' => $kept, 'xp' => 10, 'timecompleted' => $before],
        ];

        // The teacher clears on the survivor for one learner, on the row merged away for another.
        [$onsurvivor, $older] = $this->two_rows($flexbook, [$cleared, $kept], $details, $details);
        util::delete_completion_data($older, $cleared, $onsurvivor, $flexbook->contextid);
        [$onremoved, , $newer] = $this->two_rows($flexbook, [$cleared, $kept], $details, $details);
        util::delete_completion_data($newer, $cleared, $onremoved, $flexbook->contextid);
        // The control: the interaction taken off the survivor with no tombstone left behind.
        [$untombstoned, $older] = $this->two_rows($flexbook, [$cleared, $kept], $details, [$details[0], $details[1]]);
        $DB->update_record('flexbook_completion', (object) [
            'id' => $older,
            'completeditems' => json_encode([(string) $kept]),
            'completiondetails' => json_encode([json_encode($details[1])]),
            'xp' => 10,
        ]);

        $this->merge_duplicates();

        foreach (['on the survivor' => $onsurvivor, 'on the removed row' => $onremoved] as $case => $userid) {
            [$row, $merged] = $this->merged_row($flexbook, $userid);
            $this->assertSame([(string) $kept], json_decode($row->completeditems), "{$case}: the cleared interaction came back");
            $this->assertTrue($merged[$cleared]->deleted, "{$case}: the tombstone was not kept as the detail");
            $this->assertIsNumeric($merged[$cleared]->timedeleted, "{$case}: the clear carried no time");
            $this->assertEquals(10, (float) $row->xp, "{$case}: the cleared interaction's XP came back");
            $this->assertEquals(50, (int) $row->completionpercentage, $case);
        }
        [$row] = $this->merged_row($flexbook, $untombstoned);
        $completed = json_decode($row->completeditems);
        sort($completed);
        $this->assertEquals([$cleared, $kept], $completed, 'the control: without a tombstone the other row brings it back');
        $this->assertEquals(20, (float) $row->xp, 'the control: and its XP');
    }

    /**
     * A row that completed the interaction again after the clear keeps it; a tombstone without a time, as clears
     * before this version wrote them, beats a live detail whatever its time.
     *
     * @return void
     */
    public function test_a_clear_gives_way_only_to_a_later_completion(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $item = (int) $this->create_item($flexbook, ['xp' => 10])->id;
        $other = (int) $this->create_item($flexbook, ['xp' => 10])->id;
        $after = (time() + HOURSECS) * 1000;
        $before = (time() - HOURSECS) * 1000;
        $redone = [['id' => $item, 'xp' => 10, 'timecompleted' => $after], ['id' => $other, 'xp' => 10]];
        $stale = [['id' => $item, 'xp' => 10, 'timecompleted' => $before], ['id' => $other, 'xp' => 10]];

        // The clear on the survivor is stamped now; the other row completed the interaction an hour later.
        [$later, $older] = $this->two_rows($flexbook, [$item, $other], $redone, $redone);
        util::delete_completion_data($older, $item, $later, $flexbook->contextid);
        // The control: the other row's completion is an hour older than the clear.
        [$earlier, $older] = $this->two_rows($flexbook, [$item, $other], $redone, $stale);
        util::delete_completion_data($older, $item, $earlier, $flexbook->contextid);
        // The same clear as a build before clears carried a time wrote it, against the later completion.
        [$untimed, $older] = $this->two_rows($flexbook, [$item, $other], $redone, $redone);
        util::delete_completion_data($older, $item, $untimed, $flexbook->contextid);
        $tombstoned = array_map(function ($entry) use ($item) {
            $detail = json_decode($entry);
            return $detail->id == $item ? json_encode(['id' => $detail->id, 'deleted' => true]) : $entry;
        }, json_decode($DB->get_field('flexbook_completion', 'completiondetails', ['id' => $older])));
        $DB->set_field('flexbook_completion', 'completiondetails', json_encode($tombstoned), ['id' => $older]);

        $this->merge_duplicates();

        [$row, $merged] = $this->merged_row($flexbook, $later);
        $this->assertContains((string) $item, json_decode($row->completeditems), 'a completion after the clear was lost');
        $this->assertEquals($after, $merged[$item]->timecompleted);
        $this->assertEquals(20, (float) $row->xp);
        [$row, $merged] = $this->merged_row($flexbook, $earlier);
        $this->assertNotContains((string) $item, json_decode($row->completeditems), 'a completion before the clear won');
        $this->assertTrue($merged[$item]->deleted);
        $this->assertEquals(10, (float) $row->xp);
        [$row, $merged] = $this->merged_row($flexbook, $untimed);
        $this->assertNotContains((string) $item, json_decode($row->completeditems), 'an untimed clear was undone');
        $this->assertTrue($merged[$item]->deleted);
        $this->assertEquals(10, (float) $row->xp);
    }

    /**
     * The stored XP after a merge that kept a clear is the worth of what is left: a legacy detail with no xp on the
     * other row is credited its configured worth only for the interaction that stays.
     *
     * @return void
     */
    public function test_the_xp_after_a_kept_clear_is_what_is_left(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $cleared = (int) $this->create_item($flexbook, ['xp' => 7])->id;
        $kept = (int) $this->create_item($flexbook, ['xp' => 5])->id;
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        // The survivor is a legacy row: both listed, no xp in either detail, a stored total that holds the cleared 7.
        $this->rows_for($flexbook, $userid, 1, [
            'completeditems' => json_encode([(string) $cleared, (string) $kept]),
            'completiondetails' => json_encode([json_encode(['id' => $cleared]), json_encode(['id' => $kept])]),
            'xp' => 12,
        ]);
        $this->rows_for($flexbook, $userid, 1, [
            'completeditems' => json_encode([(string) $kept]),
            'completiondetails' => json_encode([
                json_encode(['id' => $cleared, 'deleted' => true, 'timedeleted' => time() * 1000]),
                json_encode(['id' => $kept, 'xp' => 5, 'timecompleted' => (time() - HOURSECS) * 1000]),
            ]),
            'xp' => 5,
        ]);

        $this->merge_duplicates();

        [$row, $merged] = $this->merged_row($flexbook, $userid);
        $this->assertSame([(string) $kept], json_decode($row->completeditems));
        $this->assertTrue($merged[$cleared]->deleted);
        $this->assertEquals(5, (float) $row->xp, 'the merge kept the cleared XP of the legacy row\'s total');
    }
}

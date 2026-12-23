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

use mod_flexbook\local\reconciler_state;
use mod_flexbook\tests\fixtures\completion_lock_probe;
use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use mod_flexbook\tests\fixtures\throwing_lock_factory;
use mod_flexbook\tests\fixtures\tracking_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/recording_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/throwing_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/tracking_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/completion_lock_probe.php');
require_once(__DIR__ . '/fixtures/duplicate_progress.php');

/**
 * The reconciler's scheduling at scale: windows, watermark, cursor, retry list, and the command line.
 *
 * The merge itself is also covered by replica_and_locks_test.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\completion_reconciler::class)]
#[CoversClass(\mod_flexbook\task\reconcile_completion::class)]
#[CoversFunction('xmldb_flexbook_upgrade')]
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
        throwing_lock_factory::$failon = [];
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
     * A new learner with duplicate rows in an activity.
     *
     * @param \stdClass $flexbook The activity.
     * @param array $fields Column values for both rows.
     * @return int The learner's id.
     */
    private function duplicated_learner(\stdClass $flexbook, array $fields = []): int {
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $this->rows_for($flexbook, $userid, 2, $fields);
        return $userid;
    }

    /**
     * Whether a learner's rows have been merged into one.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $userid The learner.
     * @return bool
     */
    private function merged(\stdClass $flexbook, int $userid): bool {
        global $DB;
        return $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $userid]) === 1;
    }

    /**
     * The stored retry list.
     *
     * @return array "cmid:userid" => ['n' => int, 'post' => bool]
     */
    private function retry_list(): array {
        return reconciler_state::load()->retry_list();
    }

    /**
     * Store a named value of the reconciler's state, as an earlier run would have left it.
     *
     * @param string $name One of the reconciler_state names.
     * @param int $value A unix time.
     * @return void
     */
    private function set_state(string $name, int $value): void {
        reconciler_state::load()->set($name, (string) $value);
    }

    /**
     * Point the completion locks at the throwing factory, failing for the named learners.
     *
     * @param \stdClass $flexbook The activity.
     * @param array $userids Learners whose lock throws.
     * @return void
     */
    private function fail_locks_for(\stdClass $flexbook, array $userids): void {
        global $CFG;
        $CFG->lock_factory = '\\' . throwing_lock_factory::class;
        throwing_lock_factory::$failon = array_map(function ($userid) use ($flexbook) {
            return "completion_{$flexbook->cmid}_{$userid}";
        }, $userids);
    }

    /**
     * The command line names activities by course, instance or course module, and sets the window.
     *
     * @return void
     */
    public function test_cli_options_name_the_activities_and_the_window(): void {
        global $DB;
        $this->resetAfterTest();
        // Moves the instance ids away from the course module ids, so one cannot pass for the other.
        $DB->insert_record('flexbook', (object) ['course' => SITEID, 'name' => 'Offset', 'intro' => '', 'timemodified' => 0]);
        $course = $this->getDataGenerator()->create_course();
        $one = $this->create_flexbook([], $course);
        $two = $this->create_flexbook([], $course);
        $other = $this->create_flexbook();
        $this->assertNotEquals((int) $other->id, (int) $other->cmid, 'the precondition: the two id spaces differ here');
        $empty = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);

        $cmids = completion_reconciler::options_from_cli(['courseid' => $course->id])['cmids'];
        sort($cmids);
        $this->assertSame([(int) $one->cmid, (int) $two->cmid], $cmids, '--courseid does not name its course modules');
        $this->assertSame([(int) $other->cmid], completion_reconciler::options_from_cli(['instanceid' => $other->id])['cmids']);
        $this->assertSame([(int) $other->cmid], completion_reconciler::options_from_cli(['cmid' => $other->cmid])['cmids']);
        $this->assertNull(completion_reconciler::options_from_cli([])['cmids'], 'no filter is every activity');

        // A course without Flexbooks is nothing, not everything: the duplicates elsewhere stay.
        $userid = $this->duplicated_learner($other);
        $none = completion_reconciler::options_from_cli(['courseid' => $empty->id]);
        $this->assertSame([], $none['cmids']);
        $summary = completion_reconciler::reconcile($none);
        $this->assertSame(0, $summary['windows']);
        $this->assertFalse($this->merged($other, $userid));

        $refused = [
            'instance and course module' => ['instanceid' => $one->id, 'cmid' => $one->cmid],
            'course and instance' => ['courseid' => $course->id, 'instanceid' => $one->id],
            'no such course' => ['courseid' => 999999999],
            'no such instance' => ['instanceid' => 999999999],
            'no such course module' => ['cmid' => 999999999],
            'another module\'s course module' => ['cmid' => $forum->cmid],
            'unreadable since' => ['since' => 'yesterday'],
            'impossible date' => ['since' => '2026-02-30'],
            'full and since' => ['full' => true, 'since' => '2026-10-01'],
            'unreadable time limit' => ['time-limit' => 'soon'],
            // A cast would read each of these as 0, which is every activity on the site.
            'word as instance' => ['instanceid' => 'abc'],
            'negative course' => ['courseid' => '-1'],
            'trailing letters' => ['cmid' => '12abc'],
            'explicit zero' => ['instanceid' => '0'],
        ];
        foreach ($refused as $case => $cli) {
            try {
                completion_reconciler::options_from_cli($cli);
                $this->fail("accepted: {$case}");
            } catch (\moodle_exception $e) {
                $this->assertInstanceOf(\moodle_exception::class, $e, $case);
            }
        }

        $midnight = (new \DateTimeImmutable('2026-10-01', \core_date::get_server_timezone_object()))->getTimestamp();
        $this->assertSame($midnight, completion_reconciler::options_from_cli(['since' => '2026-10-01'])['since']);
        $this->assertSame(1700000000, completion_reconciler::options_from_cli(['since' => '1700000000'])['since']);
        $this->assertSame(120, completion_reconciler::options_from_cli(['time-limit' => '120'])['timelimit']);
        $this->assertTrue(completion_reconciler::options_from_cli(['dry-run' => true])['dryrun']);

        // Without --since or --full, the window starts at the task's watermark less the overlap.
        $this->assertSame(0, completion_reconciler::options_from_cli([])['since'], 'before any run, everything');
        $this->set_state(reconciler_state::LAST_RUN, 1000000);
        $this->assertSame(1000000 - completion_reconciler::WATERMARK_OVERLAP, completion_reconciler::options_from_cli([])['since']);
        $this->assertSame(0, completion_reconciler::options_from_cli(['full' => true])['since']);
    }

    /**
     * The command line script reconciles through options_from_cli() and never touches the task's state.
     *
     * @return void
     */
    public function test_the_cli_never_moves_the_task_state(): void {
        $source = file_get_contents(__DIR__ . '/../cli/reconcile_completion.php');
        $this->assertStringContainsString('completion_reconciler::options_from_cli($options)', $source);
        $this->assertStringContainsString('completion_reconciler::reconcile(', $source);
        foreach (['run_scheduled(', 'set_config(', 'unset_config(', 'reconciler_state'] as $call) {
            $this->assertStringNotContainsString($call, $source, "the command line calls {$call}");
        }
        $this->assertStringContainsString("exit(\$summary['failed'] > 0 ? 1 : 0);", $source);
        $this->assertStringContainsString("if (\$reconcile['cmids'] === []) {", $source);
        $this->assertStringContainsString('No Flexbooks in this course', $source);
        $this->assertStringContainsString('Activity completion is always re-derived after a merge', $source);
    }

    /**
     * An incremental run leaves a pair created before its period alone; a full one reaches it, and
     * the scheduled run makes a full sweep of its own once the last one is a week old.
     *
     * @return void
     */
    public function test_an_untouched_old_pair_is_skipped_incrementally_but_not_by_a_full_run(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $now = time();
        $old = $this->duplicated_learner($flexbook, ['timecreated' => $now - 30 * DAYSECS]);
        $new = $this->duplicated_learner($flexbook, ['timecreated' => $now]);
        $this->set_state(reconciler_state::LAST_RUN, $now - 3 * DAYSECS);
        $this->set_state(reconciler_state::LAST_FULL, $now - DAYSECS);

        $summary = completion_reconciler::run_scheduled(null, function () use ($now) {
            return $now;
        });

        $this->assertFalse($summary['full']);
        $this->assertSame($now - 4 * DAYSECS, $summary['since']);
        $this->assertTrue($this->merged($flexbook, $new), 'the control: the recent pair was merged');
        $this->assertFalse($this->merged($flexbook, $old), 'an incremental run merged rows created before its period');
        $this->assertEquals($now, reconciler_state::read(reconciler_state::LAST_RUN));

        // The command line's --full looks at everyone.
        completion_reconciler::reconcile(completion_reconciler::options_from_cli(['full' => true]));
        $this->assertTrue($this->merged($flexbook, $old));

        $this->set_state(reconciler_state::LAST_FULL, $now - completion_reconciler::FULL_SWEEP_INTERVAL - 1);
        $summary = completion_reconciler::run_scheduled(null, function () use ($now) {
            return $now + 60;
        });
        $this->assertTrue($summary['full']);
        $this->assertSame(0, $summary['since']);
        $this->assertEquals($now + 60, reconciler_state::read(reconciler_state::LAST_FULL));
    }

    /**
     * A run stopped by the time limit or the window cap leaves a cursor; the next finishes the period
     * and only then moves the watermark.
     *
     * @return void
     */
    public function test_a_stopped_run_leaves_a_cursor_the_next_run_resumes(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $learners = [];
        foreach ([1, 2, 3] as $unused) {
            $learners[] = $this->duplicated_learner($flexbook);
        }
        $state = function () use ($flexbook, $learners) {
            return array_map(function ($userid) use ($flexbook) {
                return $this->merged($flexbook, $userid);
            }, $learners);
        };

        // The deadline has passed before the first window.
        $tick = 0;
        $late = completion_reconciler::reconcile(['timelimit' => 10, 'clock' => function () use (&$tick) {
            $tick += 100;
            return $tick;
        }]);
        $this->assertTrue($late['stopped']);
        $this->assertSame(0, $late['windows'], 'a window was read after the deadline');
        $this->assertSame(['t' => 0, 'id' => 0], $late['cursor']);
        $this->assertSame([false, false, false], $state());

        // One row per window, and the cap stops the run after the first.
        $first = completion_reconciler::run_scheduled(null, function () {
            return 1000;
        }, 0, 1, 1);

        $this->assertTrue($first['stopped']);
        $this->assertSame(1, $first['windows']);
        $this->assertSame([true, false, false], $state());
        $this->assertNull(reconciler_state::read(reconciler_state::LAST_RUN), 'a stopped run moved the watermark');
        $this->assertNotEmpty(reconciler_state::read(reconciler_state::CURSOR));

        $second = completion_reconciler::run_scheduled(null, function () {
            return 5000;
        }, 0, 0, 1);

        $this->assertFalse($second['stopped']);
        $this->assertSame(2, $second['pairs']);
        // Merged learners are not pairs any more, so only the windows show a run that started over.
        $this->assertSame(2, $second['windows'], 'the resumed run started over instead of after the cursor');
        $this->assertSame([true, true, true], $state());
        $this->assertNull(reconciler_state::read(reconciler_state::CURSOR), 'a finished period kept its cursor');
        $this->assertEquals(1000, reconciler_state::read(reconciler_state::LAST_RUN), 'the watermark is not the period start');
        $this->assertEquals(1000, reconciler_state::read(reconciler_state::LAST_FULL));
    }

    /**
     * A run that dies resumes after the last window it finished, not from the start.
     *
     * @return void
     */
    public function test_a_run_that_dies_resumes_after_its_last_window(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $learners = [];
        foreach ([1, 2, 3] as $unused) {
            $learners[] = $this->duplicated_learner($flexbook);
        }
        // The clock is read before every window; it fails, like a fatal error would, once the
        // second learner has been merged, which is after the second window.
        $second = $learners[1];
        $dying = function () use ($flexbook, $second) {
            if ($this->merged($flexbook, $second)) {
                throw new \RuntimeException('the run died');
            }
            return 1000;
        };
        try {
            completion_reconciler::run_scheduled(null, $dying, 100000, 0, 1);
            $this->fail('the run did not die');
        } catch (\RuntimeException $e) {
            $this->assertSame('the run died', $e->getMessage());
        }
        $this->assertTrue($this->merged($flexbook, $learners[0]));
        $this->assertFalse($this->merged($flexbook, $learners[2]));

        $next = completion_reconciler::run_scheduled(null, function () {
            return 2000;
        }, 0, 0, 1);

        $this->assertSame(1, $next['pairs']);
        $this->assertSame(1, $next['windows'], 'the run after a crash started over');
        $this->assertTrue($this->merged($flexbook, $learners[2]));
        $this->assertEquals(1000, reconciler_state::read(reconciler_state::LAST_RUN));
    }

    /**
     * The time limit is checked before each duplicated learner, and the cursor stops just before them.
     *
     * @return void
     */
    public function test_the_deadline_is_checked_before_each_learner(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $learners = [];
        foreach ([1, 2, 3] as $unused) {
            $learners[] = $this->duplicated_learner($flexbook);
        }
        $first = $learners[0];
        $clock = function () use ($flexbook, $first) {
            return $this->merged($flexbook, $first) ? 1000000 : 0;
        };

        $summary = completion_reconciler::reconcile(['timelimit' => 100, 'clock' => $clock]);

        $this->assertTrue($summary['stopped'], 'one window ran past its deadline');
        $this->assertSame(1, $summary['windows']);
        $this->assertSame(1, $summary['pairs']);
        $this->assertFalse($this->merged($flexbook, $learners[1]));

        $rest = completion_reconciler::reconcile(['resume' => $summary['cursor']]);
        $this->assertSame(2, $rest['pairs'], 'the cursor is not just before the learner it stopped at');
        $this->assertTrue($this->merged($flexbook, $learners[1]));
        $this->assertTrue($this->merged($flexbook, $learners[2]));
    }

    /**
     * A learner whose merge failed is retried by the next scheduled run, even an incremental one that
     * would not read their rows, and let go after RETRY_ATTEMPTS failures.
     *
     * @return void
     */
    public function test_a_failed_learner_is_retried_by_the_next_run(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $old = ['timecreated' => time() - 30 * DAYSECS];
        $failing = $this->duplicated_learner($flexbook, $old);
        $stuck = $this->duplicated_learner($flexbook, $old);

        $this->fail_locks_for($flexbook, [$failing, $stuck]);
        $first = completion_reconciler::run_scheduled();
        $this->assertSame(2, $first['failed']);
        $this->assertFalse($this->merged($flexbook, $failing));
        $retry = $this->retry_list();
        $this->assertSame(["{$flexbook->cmid}:{$failing}", "{$flexbook->cmid}:{$stuck}"], array_keys($retry));

        // The next run is incremental: the rows are a month old, so only the retry list reaches them.
        throwing_lock_factory::$failon = ["completion_{$flexbook->cmid}_{$stuck}"];
        $second = completion_reconciler::run_scheduled();
        $this->assertFalse($second['full']);
        $this->assertSame(0, $second['windows']);
        $this->assertSame(1, $second['retried']);
        $this->assertTrue($this->merged($flexbook, $failing), 'the retry list did not merge the learner');
        $retry = $this->retry_list();
        $this->assertSame(["{$flexbook->cmid}:{$stuck}"], array_keys($retry));

        $said = [];
        for ($run = 0; $run < completion_reconciler::RETRY_ATTEMPTS; $run++) {
            completion_reconciler::run_scheduled(function ($message) use (&$said) {
                $said[] = $message;
            });
        }
        $this->assertSame([], $this->retry_list(), 'a learner that never succeeds stays forever');
        $this->assertCount(1, array_filter($said, function ($message) {
            return strpos($message, '[DROP]') === 0;
        }));
        $this->assertFalse($this->merged($flexbook, $stuck));
    }

    /**
     * A merge whose completion work failed after the commit is finished by the next run, with that work alone.
     *
     * @return void
     */
    public function test_a_merge_whose_post_commit_work_failed_is_finished_by_the_next_run(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $flexbook = $this->create_flexbook(
            ['completionpercentage' => 100],
            $course,
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $one = $this->create_item($flexbook);
        $two = $this->create_item($flexbook);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach ([$one, $two] as $item) {
            $this->rows_for($flexbook, (int) $student->id, 1, [
                'completeditems' => json_encode([(string) $item->id]),
                'completiondetails' => json_encode([json_encode(['id' => (int) $item->id, 'xp' => 10])]),
                'completionpercentage' => 50,
                'xp' => 10,
            ]);
        }
        // Core's completion work reads the course record; without it, it fails after the merge committed.
        $courserecord = $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        $DB->delete_records('course', ['id' => $course->id]);

        $first = completion_reconciler::run_scheduled();

        $this->assertSame(1, $first['deduped']);
        $this->assertSame(1, $first['failed']);
        $retry = $this->retry_list();
        $this->assertSame(['n' => 0, 'post' => true], $retry["{$flexbook->cmid}:{$student->id}"]);

        $DB->import_record('course', $courserecord);
        $second = completion_reconciler::run_scheduled();

        $this->assertSame(1, $second['retried']);
        $this->assertSame([], $this->retry_list());
        $completion = new \completion_info(get_course($course->id));
        $cminfo = get_fast_modinfo($course->id)->get_cm($flexbook->cmid);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cminfo, false, $student->id)->completionstate);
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

        completion_reconciler::run();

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
     * A learner whose rows span windows is reached once, and a window costs the same few statements
     * however many learners it holds.
     *
     * @return void
     */
    public function test_a_window_decides_once_per_learner_at_a_fixed_cost(): void {
        global $DB;
        $this->resetAfterTest();
        foreach ([1, completion_reconciler::WINDOW_SIZE] as $windowsize) {
            $flexbook = $this->create_flexbook();
            $single = (int) $this->getDataGenerator()->create_user()->id;
            $double = (int) $this->getDataGenerator()->create_user()->id;
            $triple = (int) $this->getDataGenerator()->create_user()->id;
            // Interleaved, so with one row per window every duplicated learner spans windows.
            foreach ([$triple, $double, $single, $triple, $double, $triple] as $userid) {
                $this->rows_for($flexbook, $userid, 1);
            }
            $options = ['cmids' => [(int) $flexbook->cmid], 'windowsize' => $windowsize];

            // A dry run leaves every row in place, so only the run's own memory stops a second visit.
            $dry = completion_reconciler::reconcile(['dryrun' => true] + $options);
            $this->assertSame(2, $dry['pairs'], "window {$windowsize}: a learner was reached twice or not at all");
            $this->assertSame(3, $dry['deduped']);

            $summary = completion_reconciler::reconcile($options);
            $this->assertSame(2, $summary['pairs'], "window {$windowsize}");
            $this->assertSame(3, $summary['deduped'], "window {$windowsize}");
            foreach ([$single, $double, $triple] as $userid) {
                $this->assertTrue($this->merged($flexbook, $userid), "window {$windowsize}");
            }
        }

        // Learners with nothing to merge: one window costs the same however many it holds.
        $queries = [];
        foreach ([20, 40] as $count) {
            $flexbook = $this->create_flexbook();
            for ($i = 0; $i < $count; $i++) {
                $this->rows_for($flexbook, (int) $this->getDataGenerator()->create_user()->id, 1);
            }
            $before = $DB->perf_get_queries();
            $summary = completion_reconciler::reconcile(['cmids' => [(int) $flexbook->cmid]]);
            $queries[$count] = $DB->perf_get_queries() - $before;
            $this->assertSame(0, $summary['pairs']);
            $this->assertSame(1, $summary['windows']);
        }
        $this->assertSame($queries[20], $queries[40], 'a window costs statements per learner');
        // The read and one probe: a recordset is three statements on PostgreSQL (a cursor) and one on MariaDB.
        $this->assertLessThanOrEqual(4, $queries[20], 'a window is its read and one probe');
    }

    /**
     * An incremental walk follows (timecreated, id), so a window of one row still reaches every
     * learner whose rows were created in the period, whatever their ids, and nothing after it.
     *
     * @return void
     */
    public function test_an_incremental_walk_follows_time_then_id(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        // Ids rise while the times fall, so walking by id alone would skip the later rows.
        $inperiod = [];
        foreach ([300, 200, 100] as $created) {
            $inperiod[] = $this->duplicated_learner($flexbook, ['timecreated' => $created]);
        }
        $afterperiod = $this->duplicated_learner($flexbook, ['timecreated' => 2000]);

        $summary = completion_reconciler::reconcile(['since' => 50, 'until' => 1000, 'windowsize' => 1]);

        foreach ($inperiod as $userid) {
            $this->assertTrue($this->merged($flexbook, $userid), 'the walk skipped a learner');
        }
        $this->assertFalse($this->merged($flexbook, $afterperiod), 'the walk went past the end of its period');
        $this->assertSame(3, $summary['pairs']);
    }

    /**
     * The incremental walk has its (timecreated, id) index and the learner lookups their (cmid, userid)
     * one, on a fresh install and through the upgrade step.
     *
     * @return void
     */
    public function test_the_incremental_walk_has_its_index(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/flexbook/db/upgrade.php');
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('flexbook_completion');
        $indexes = [
            'timecreatedid' => ['timecreated', 'id'],
            'cmiduserid' => ['cmid', 'userid'],
        ];
        foreach ($indexes as $name => $fields) {
            $index = new \xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, $fields);
            $this->assertTrue($dbman->index_exists($table, $index), "install: {$name}");
            $dbman->drop_index($table, $index);
        }

        set_config('version', 2026101301, 'mod_flexbook');
        ob_start();
        try {
            xmldb_flexbook_upgrade(2026101301);
        } finally {
            ob_end_clean();
        }

        $xmldb = new \xmldb_file($CFG->dirroot . '/mod/flexbook/db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        foreach ($indexes as $name => $fields) {
            $index = new \xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, $fields);
            $this->assertTrue($dbman->index_exists($table, $index), "upgrade: {$name}");
            $declared = $xmldb->getStructure()->getTable('flexbook_completion')->getIndex($name);
            $this->assertNotNull($declared, "install.xml does not declare {$name}");
            $this->assertSame($fields, $declared->getFields());
        }
        // Every later step ran too, the reconciler state's table among them, up to the last savepoint.
        $this->assertEquals(2026122300, get_config('mod_flexbook', 'version'));
    }

    /**
     * Each keyset predicate of the incremental walk carries a plain range conjunct on timecreated.
     *
     * The results are the same without it, so only the statement's shape can hold it: without it
     * PostgreSQL cannot range-scan the (timecreated, id) index and reads it whole for every window.
     *
     * @return void
     */
    public function test_the_keyset_predicates_can_range_scan_the_index(): void {
        $source = file_get_contents(__DIR__ . '/../classes/completion_reconciler.php');
        $body = function (string $function) use ($source): string {
            $start = strpos($source, "function {$function}(");
            $this->assertNotFalse($start, "{$function}() has been renamed; this test needs updating");
            return substr($source, $start, strpos($source, "\n    /**", $start) - $start);
        };
        $this->assertMatchesRegularExpression(
            '/WHERE timecreated >= :aftertlow AND timecreated <= :until\s+AND \(timecreated > :aftert OR/',
            $body('read_window')
        );
        $this->assertMatchesRegularExpression(
            '/"timecreated >= :fromtlow AND timecreated <= :tothigh\s+AND \(timecreated > :fromt OR/',
            $body('window_rows_sql')
        );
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

        completion_reconciler::run();

        foreach ($cases as $case => [, $expected]) {
            $this->assertEquals($expected, $DB->get_field('flexbook_completion', 'lastviewed', [
                'cmid' => $flexbook->cmid, 'userid' => $users[$case],
            ]), $case);
        }
    }

    /**
     * A run killed after a window that failed a learner still has them on its retry list.
     *
     * @return void
     */
    public function test_a_killed_run_keeps_the_failures_of_its_windows(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $failing = $this->duplicated_learner($flexbook);
        $merged = $this->duplicated_learner($flexbook);
        $this->duplicated_learner($flexbook);
        $this->fail_locks_for($flexbook, [$failing]);
        // Read before every window: dies once the second window's learner is merged.
        $dying = function () use ($flexbook, $merged) {
            if ($this->merged($flexbook, $merged)) {
                throw new \RuntimeException('the run died');
            }
            return 1000;
        };

        try {
            completion_reconciler::run_scheduled(null, $dying, 100000, 0, 1);
            $this->fail('the run did not die');
        } catch (\RuntimeException $e) {
            $this->assertSame('the run died', $e->getMessage());
        }

        $retry = $this->retry_list();
        $this->assertSame(["{$flexbook->cmid}:{$failing}"], array_keys($retry), 'the failure died with the run');
        $this->assertNotEmpty(reconciler_state::read(reconciler_state::CURSOR), 'the control: the cursor was stored');
    }

    /**
     * The retry list shares the run's time limit, and the learners it did not reach stay as they were.
     *
     * @return void
     */
    public function test_the_retries_stop_at_the_deadline(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $learners = [];
        $list = [];
        foreach ([1, 2, 3] as $unused) {
            $userid = $this->duplicated_learner($flexbook);
            $learners[] = $userid;
            $list["{$flexbook->cmid}:{$userid}"] = ['n' => 1, 'post' => false];
        }
        reconciler_state::load()->save_retry_list($list);
        $first = $learners[0];
        $clock = function () use ($flexbook, $first) {
            return $this->merged($flexbook, $first) ? 1000000 : 0;
        };

        $summary = completion_reconciler::run_scheduled(null, $clock, 100);

        $this->assertSame(1, $summary['retried']);
        $this->assertTrue($this->merged($flexbook, $first), 'the control: the first entry was retried');
        $this->assertFalse($this->merged($flexbook, $learners[1]), 'a retry ran past the deadline');
        $this->assertFalse($this->merged($flexbook, $learners[2]), 'the walk ran past the deadline');
        $this->assertTrue($summary['stopped']);
        $this->assertSame(0, $summary['windows']);
        $retry = $this->retry_list();
        $this->assertSame(
            [
                "{$flexbook->cmid}:{$learners[1]}" => ['n' => 1, 'post' => false],
                "{$flexbook->cmid}:{$learners[2]}" => ['n' => 1, 'post' => false],
            ],
            $retry,
            'an entry not reached was changed or lost'
        );
    }

    /**
     * The merge grades and completes the learner from the merged row, after the learner's lock is released.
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

        $summary = completion_reconciler::run();

        $this->assertSame(1, $summary['deduped']);
        $this->assertSame(1, $summary['stateupdated']);
        $this->assertNotEmpty(completion_lock_probe::$seen, 'the control: the merge raised no completion event');
        $this->assertSame([[]], completion_lock_probe::$seen, 'the completion event was raised under the learner\'s lock');
        $this->assertEquals(100, (float) $grade(), 'the merged XP was not graded');
    }

    /**
     * The task reports what it did, the failures included, and leaves its watermark.
     *
     * @return void
     */
    public function test_the_task_reports_failures_and_retries(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $failing = $this->duplicated_learner($flexbook);
        $merged = $this->duplicated_learner($flexbook);
        $this->fail_locks_for($flexbook, [$failing]);

        ob_start();
        try {
            (new task\reconcile_completion())->execute();
        } finally {
            $output = ob_get_clean();
        }

        $this->assertStringContainsString('full run since 0; 2 duplicated pair(s), 1 row(s) merged away', $output);
        $this->assertStringContainsString('1 failed, 0 retried from earlier runs.', $output);
        $this->assertStringContainsString("[FAIL] cmid={$flexbook->cmid} userid={$failing}", $output);
        $this->assertTrue($this->merged($flexbook, $merged));
        $this->assertNotEmpty(reconciler_state::read(reconciler_state::LAST_RUN));
    }

    /**
     * A failure in a window the deadline then stops part-way reaches the retry list by the end-of-run
     * write: that window never reaches its checkpoint.
     *
     * @return void
     */
    public function test_a_failure_before_a_mid_window_stop_is_kept_for_retry(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $failing = $this->duplicated_learner($flexbook);
        $waiting = $this->duplicated_learner($flexbook);
        $this->fail_locks_for($flexbook, [$failing]);
        $failed = false;
        $report = function ($message) use (&$failed) {
            $failed = $failed || strpos($message, '[FAIL]') === 0;
        };
        // The deadline passes as soon as the first learner has failed, before the second.
        $clock = function () use (&$failed) {
            return $failed ? 1000000 : 1000;
        };

        $summary = completion_reconciler::run_scheduled($report, $clock, 100);

        $this->assertTrue($summary['stopped']);
        $this->assertSame(1, $summary['failed']);
        $this->assertFalse($this->merged($flexbook, $waiting), 'the control: the run stopped inside the window');
        $retry = $this->retry_list();
        $this->assertSame(
            ["{$flexbook->cmid}:{$failing}" => ['n' => 0, 'post' => false]],
            $retry,
            'the failure was not kept'
        );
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

        completion_reconciler::run();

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

        completion_reconciler::run();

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

        completion_reconciler::run();

        [$row, $merged] = $this->merged_row($flexbook, $userid);
        $this->assertSame([(string) $kept], json_decode($row->completeditems));
        $this->assertTrue($merged[$cleared]->deleted);
        $this->assertEquals(5, (float) $row->xp, 'the merge kept the cleared XP of the legacy row\'s total');
    }
}

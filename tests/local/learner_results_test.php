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

namespace mod_flexbook\local;

use mod_flexbook\completion_reconciler;
use mod_flexbook\tests\fixtures\contended_lock_factory;
use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\tracking_lock_factory;
use mod_flexbook\util;
use mod_interactivevideo\local\learner_results as shared_results;
use mod_interactivevideo\local\outcome_mapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/recording_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/tracking_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/contended_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/duplicate_progress.php');

/**
 * What follows a learner's progress (grade, outcomes, activity completion) is written from the progress as stored.
 *
 * The other request of each case runs while the first waits for the learner's results lock, so both share one
 * connection: what the locks of two processes do is the lock factory's business.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(learner_results::class)]
#[CoversMethod(util::class, 'save_progress')]
#[CoversMethod(util::class, 'delete_progress_by_id')]
#[CoversMethod(util::class, 'delete_progress_by_ids')]
#[CoversMethod(util::class, 'delete_completion_data')]
#[CoversMethod(util::class, 'override_completion_xp')]
#[CoversMethod(outcome_source::class, 'current_progress')]
final class learner_results_test extends \advanced_testcase {
    use duplicate_progress;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass The flexbook, graded out of 100. */
    private $flexbook;

    /** @var \stdClass An interaction worth 10 XP. */
    private $a;

    /** @var \stdClass Another. */
    private $b;

    /** @var \stdClass The learner. */
    private $student;

    /** @var int The outcome grade item. */
    private $outcomeitemid;

    /** @var array The locks held at each user_graded event, one list of keys per event. */
    public static $held = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enableoutcomes', 1);
        set_config('enablecontenttypes', installed_contenttypes::get_default_enabled(), 'mod_flexbook');
        self::$held = [];
        tracking_lock_factory::$held = [];
        contended_lock_factory::$busy = [];
        contended_lock_factory::$holders = [];
        contended_lock_factory::reset();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $fbgenerator = $generator->get_plugin_generator('mod_flexbook');
        $this->flexbook = $fbgenerator->create_instance(
            ['course' => $this->course->id, 'grade' => 100, 'completionpercentage' => 100],
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $scale = $generator->create_scale(['scale' => 'Low,Mid,High', 'courseid' => $this->course->id]);
        $outcome = $generator->create_grade_outcome([
            'courseid' => $this->course->id,
            'shortname' => 'o1',
            'fullname' => 'Outcome 1',
            'scaleid' => $scale->id,
        ]);
        $this->outcomeitemid = (int) $generator->create_grade_item([
            'courseid' => $this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'iteminstance' => $this->flexbook->id,
            'itemnumber' => 1000,
            'itemname' => $outcome->fullname,
            'outcomeid' => $outcome->id,
        ])->id;
        $mapping = json_encode(['outcomes' => [$outcome->id => ['mode' => 'score', 'thresholds' => [0, 51, 86]]]]);
        $this->a = $fbgenerator->create_item($this->flexbook, ['xp' => 10, 'advanced' => $mapping]);
        $this->b = $fbgenerator->create_item($this->flexbook, ['xp' => 10, 'advanced' => $mapping]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    protected function tearDown(): void {
        global $CFG;
        unset($CFG->lock_factory);
        contended_lock_factory::$busy = [];
        contended_lock_factory::$holders = [];
        $this->forbid_duplicate_progress();
        parent::tearDown();
    }

    /**
     * Note the locks held while a grade is written.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function note_locks(\core\event\base $event): void {
        self::$held[] = array_keys(tracking_lock_factory::$held);
    }

    /**
     * Save an interaction as the learner, or give it up: the first is worth its 10 XP, the second 4 of 10.
     *
     * @param \stdClass $item The interaction.
     * @param bool $markdone Completed, or withdrawn.
     * @return \stdClass The answer.
     */
    private function save(\stdClass $item, bool $markdone = true): \stdClass {
        $xp = $item->id == $this->a->id ? 10 : 4;
        $detail = ['id' => $item->id, 'hasDetails' => true, 'xp' => $xp, 'percent' => $xp / 10];
        return util::save_progress(
            $this->flexbook->cmid,
            $this->student->id,
            '[]',
            json_encode($detail),
            $markdone,
            'richtext',
            'x',
            0,
            0,
            0,
            0,
            0,
            true,
            $this->course->id
        );
    }

    /**
     * The learner's completion row id.
     *
     * @return int
     */
    private function rowid(): int {
        global $DB;
        $conditions = ['cmid' => $this->flexbook->cmid, 'userid' => $this->student->id];
        return (int) $DB->get_field('flexbook_completion', 'id', $conditions, MUST_EXIST);
    }

    /**
     * The final grade stored for the learner.
     *
     * @param int|null $itemid The grade item, or null for the activity's own.
     * @return float|null
     */
    private function grade(?int $itemid = null): ?float {
        global $DB;
        $itemid ??= (int) $DB->get_field('grade_items', 'id', [
            'itemmodule' => 'flexbook',
            'iteminstance' => $this->flexbook->id,
            'itemnumber' => 0,
        ], MUST_EXIST);
        $final = $DB->get_field('grade_grades', 'finalgrade', ['itemid' => $itemid, 'userid' => $this->student->id]);
        return $final === false || $final === null ? null : (float) $final;
    }

    /**
     * Core's stored completion state of the activity for the learner.
     *
     * @return int
     */
    private function corestate(): int {
        global $DB;
        $conditions = ['coursemoduleid' => $this->flexbook->cmid, 'userid' => $this->student->id];
        return (int) $DB->get_field('course_modules_completion', 'completionstate', $conditions);
    }

    /**
     * The learner's results lock.
     *
     * @return string
     */
    private function lock_key(): string {
        return shared_results::lock_key('flexbook', (int) $this->flexbook->id, (int) $this->student->id);
    }

    /**
     * Run something while the next request waits for the learner's results lock: its row is committed by then.
     *
     * @param callable $run The other request.
     * @return void
     */
    private function meanwhile(callable $run): void {
        global $CFG;
        contended_lock_factory::$holders = [$this->lock_key() => $run];
        $CFG->lock_factory = '\\' . contended_lock_factory::class;
    }

    /**
     * A teacher's act on the learner's row.
     *
     * @param string $act override, clear, delete or deletemany.
     * @return void
     */
    private function teacher(string $act): void {
        $rowid = $this->rowid();
        $cmid = (int) $this->flexbook->cmid;
        $contextid = \context_module::instance($cmid)->id;
        $userid = (int) $this->student->id;
        switch ($act) {
            case 'override':
                $answer = util::override_completion_xp($rowid, $this->a->id, $userid, $contextid, 2);
                $this->assertObjectNotHasProperty('error', json_decode($answer));
                break;
            case 'clear':
                util::delete_completion_data($rowid, $this->a->id, $userid, $contextid);
                break;
            case 'delete':
                util::delete_progress_by_id($contextid, $rowid, $this->course->id, $cmid);
                break;
            case 'deletemany':
                util::delete_progress_by_ids($contextid, [$rowid], $this->course->id, $cmid);
                break;
        }
    }

    public function test_two_saves_that_overlap_leave_the_grade_of_both(): void {
        $this->meanwhile(fn() => $this->save($this->b));
        $answer = $this->save($this->a);

        $this->assertSame([], contended_lock_factory::$holders, 'the control: the second save ran inside the first');
        $this->assertSame(70.0, $this->grade());
        $this->assertSame(2.0, $this->grade($this->outcomeitemid));
        $this->assertEquals(70, $answer->grade, 'the player is told the grade that was stored');
        $this->assertSame(COMPLETION_COMPLETE, $this->corestate());
    }

    public function test_an_unmark_takes_the_completion_away(): void {
        $this->save($this->a);
        $this->save($this->b);
        $this->assertSame(COMPLETION_COMPLETE, $this->corestate(), 'the control: the activity was complete');

        $this->save($this->b, false);

        $this->assertSame(50.0, $this->grade());
        $this->assertSame(COMPLETION_INCOMPLETE, $this->corestate());
    }

    /**
     * What a teacher's act leaves when it lands in the middle of the learner's save of a second interaction.
     *
     * @return array act, grade, outcome level, core's completion state.
     */
    public static function teacher_acts(): array {
        return [
            'an override to 2 XP of 10' => ['override', 30.0, 1.0, COMPLETION_COMPLETE],
            'one interaction cleared' => ['clear', 20.0, 1.0, COMPLETION_INCOMPLETE],
            'the progress deleted' => ['delete', null, null, COMPLETION_INCOMPLETE],
            'the progress deleted in bulk' => ['deletemany', null, null, COMPLETION_INCOMPLETE],
        ];
    }

    /**
     * The teacher's act decides the grade when a save it overtook finishes after it.
     *
     * @param string $act The act.
     * @param float|null $grade The grade that stays.
     * @param float|null $level The outcome level that stays.
     * @param int $state Core's completion state.
     */
    #[DataProvider('teacher_acts')]
    public function test_a_save_does_not_put_back_what_a_teacher_changed(
        string $act,
        ?float $grade,
        ?float $level,
        int $state
    ): void {
        $this->save($this->a);
        $this->assertSame(50.0, $this->grade(), 'the control: the learner had a grade');

        $this->meanwhile(fn() => $this->teacher($act));
        $this->save($this->b);

        $this->assertSame([], contended_lock_factory::$holders, 'the control: the act ran inside the save');
        $this->assertSame($grade, $this->grade());
        $this->assertSame($level, $this->grade($this->outcomeitemid));
        $this->assertSame($state, $this->corestate());
    }

    /**
     * Every door that writes a learner's grade or outcomes.
     *
     * @return array
     */
    public static function doors(): array {
        return [
            'save' => ['save'],
            'override' => ['override'],
            'clear' => ['clear'],
            'delete' => ['delete'],
            'deletemany' => ['deletemany'],
            'merge' => ['merge'],
            'rate_all' => ['rate_all'],
        ];
    }

    /**
     * Each door writes under the learner's results lock, and never under the completion lock.
     *
     * @param string $door The door.
     */
    #[DataProvider('doors')]
    public function test_every_door_writes_under_the_results_lock(string $door): void {
        global $CFG, $DB;
        if ($door !== 'save') {
            $this->save($this->a);
            $this->save($this->b);
        }
        if ($door === 'rate_all') {
            // The pass finds something to write: the learner's grades are gone.
            $DB->delete_records('grade_grades', ['userid' => $this->student->id]);
        }
        if ($door === 'merge') {
            $row = $DB->get_record('flexbook_completion', ['id' => $this->rowid()], '*', MUST_EXIST);
            $this->insert_progress_row($row);
            $DB->delete_records('grade_grades', ['userid' => $this->student->id]);
        }
        $CFG->lock_factory = '\\' . tracking_lock_factory::class;
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\core\event\user_graded',
            'callback' => '\\' . self::class . '::note_locks',
        ]]);
        // The saves above were graded too, before the locks were tracked.
        self::$held = [];

        $cmid = (int) $this->flexbook->cmid;
        match ($door) {
            'save' => $this->save($this->a),
            'merge' => $this->assertSame(1, completion_reconciler::merge_pair($cmid, (int) $this->student->id)),
            'rate_all' => outcome_mapping::rate_all('flexbook', (int) $this->flexbook->id),
            default => $this->teacher($door),
        };

        $this->assertNotEmpty(self::$held, 'the control: something was graded');
        foreach (self::$held as $held) {
            $this->assertContains($this->lock_key(), $held);
            $this->assertNotContains("completion_{$this->flexbook->cmid}_{$this->student->id}", $held);
        }
        $this->assertSame([], tracking_lock_factory::$held, 'every lock was released');
    }

    public function test_a_whole_activity_rating_reads_each_learner_again(): void {
        $this->save($this->a);
        $this->assertSame(3.0, $this->grade($this->outcomeitemid), 'the control: the first interaction alone rates High');

        $this->meanwhile(fn() => $this->save($this->b));
        outcome_mapping::rate_all('flexbook', (int) $this->flexbook->id);

        $this->assertSame([], contended_lock_factory::$holders, 'the control: the save ran inside the pass');
        $this->assertSame(2.0, $this->grade($this->outcomeitemid));
    }

    /**
     * No code of the plugin writes a learner's grade, or rates one, past the results lock.
     *
     * A new writer goes through learner_results::derive(), or is added here with the reason it need not.
     */
    public function test_the_writers_of_a_grade_are_the_ones_known(): void {
        global $CFG;
        $root = $CFG->dirroot . '/mod/flexbook';
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() !== 'php' || preg_match('~(^|/)(tests|lang|docs)/~', $path)) {
                continue;
            }
            $code = '';
            foreach (\PhpToken::tokenize(file_get_contents($file->getPathname())) as $token) {
                $code .= $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text;
            }
            $writers = '/(?<!function )(?<![\w])(grade_update|push_grade_from_xp|rate_user|clear_user)\s*\(/';
            if (preg_match_all($writers, $code, $matches)) {
                $found[$path] = array_count_values($matches[1]);
            }
        }
        ksort($found);
        $this->assertSame([
            'classes/local/learner_results.php' => ['push_grade_from_xp' => 1, 'rate_user' => 1],
            // The body of push_grade_from_xp().
            'classes/util.php' => ['grade_update' => 1],
            // The grade item and its deletion, and flexbook_update_grades(), which writes back the grades it read.
            'lib.php' => ['grade_update' => 2],
        ], $found);
    }
}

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
use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use mod_flexbook\tests\fixtures\recording_lock_factory;
use mod_flexbook\tests\fixtures\throwing_lock_factory;
use mod_flexbook\tests\fixtures\unavailable_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/recording_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/unavailable_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/throwing_lock_factory.php');
require_once(__DIR__ . '/fixtures/duplicate_progress.php');

/**
 * Reads that decide a write go to the primary, and the writers that had no lock now hold one.
 *
 * The routing needs a read replica to be observable and this suite has one connection, so it is
 * pinned the way custom_completion_test pins get_state(): by an inventory of the routed reads, per
 * function. What a single connection can observe is asserted on behaviour — the locks through
 * $CFG->lock_factory, each refusal beside a control under the real factory, and the duplicate
 * completion rows that replica lag has already made, built here for real.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'read_progress_from_primary')]
#[CoversMethod(\mod_flexbook\util::class, 'get_or_create_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'get_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'get_course_settings')]
#[CoversMethod(\mod_flexbook\util::class, 'modify_sequence')]
#[CoversMethod(\mod_flexbook\util::class, 'append_to_sequence')]
#[CoversMethod(\mod_flexbook\util::class, 'save_defaults')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_progress_by_id')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'update_sequence')]
#[CoversMethod(\mod_flexbook\util::class, 'get_logs_by_userids')]
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversClass(\mod_flexbook\completion_reconciler::class)]
#[CoversClass(\mod_flexbook\task\reconcile_completion::class)]
final class replica_and_locks_test extends \advanced_testcase {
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
     * The body of one function in a source file, up to the next member's docblock.
     *
     * @param string $source The file contents.
     * @param string $function The function name.
     * @return string The body.
     */
    private function body(string $source, string $function): string {
        $start = strpos($source, "function {$function}(");
        $this->assertNotFalse($start, "{$function}() has been renamed; this test needs updating");
        $end = strpos($source, "\n    /**", $start);
        return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
    }

    /**
     * A completion row inserted directly, as replica lag left it behind.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $userid The learner.
     * @param array $fields Column values.
     * @return int The row id.
     */
    private function insert_completion(\stdClass $flexbook, int $userid, array $fields = []): int {
        global $DB;
        return $this->insert_progress_row((object) array_merge([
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

    /**
     * Every read whose answer decides a write, or is published into a cache, is routed.
     *
     * Counted per file so that unwrapping one goes red, and so does adding one without deciding
     * whether it belongs here; and named per function so the count cannot be met by the wrong reads.
     *
     * @return void
     */
    public function test_every_deciding_read_is_routed_to_the_primary(): void {
        $util = file_get_contents(__DIR__ . '/../classes/util.php');
        $this->assertSame(
            20,
            substr_count($util, 'self::read_from_primary('),
            'a deciding read in util.php is no longer routed to the primary, or one was added'
        );
        $routed = [
            'get_cached_items' => 1,
            'get_course_settings' => 1,
            'read_progress_from_primary' => 1,
            'modify_sequence' => 1,
            'delete_item' => 1,
            'delete_completion_row' => 2,
            'delete_user_data_for_cm' => 1,
            'delete_progress_by_id' => 1,
            'delete_progress_by_ids' => 1,
            'delete_interaction_logs' => 1,
            'delete_completion_data' => 1,
            'override_completion_xp' => 1,
            'save_log' => 1,
            'get_or_create_recording_log' => 1,
            'get_logs_by_userids' => 1,
            'save_defaults' => 1,
            'require_own_item_deletion_allowed' => 1,
            'require_unmark_allowed' => 1,
            'require_clearable_item_for_record' => 1,
        ];
        foreach ($routed as $function => $count) {
            $this->assertSame(
                $count,
                substr_count($this->body($util, $function), 'self::read_from_primary('),
                "a deciding read in {$function}() is no longer routed to the primary"
            );
        }
        // The progress lookups share one routed helper; these are its callers.
        foreach (['get_or_create_progress' => 2, 'get_progress' => 2, 'save_log' => 1] as $function => $count) {
            $this->assertSame(
                $count,
                substr_count($this->body($util, $function), 'self::read_progress_from_primary('),
                "{$function}() reads the completion row past the primary"
            );
        }
        $this->assertStringNotContainsString(
            "get_record('flexbook_completion', ['cmid' => \$cmid, 'userid' => \$userid])",
            $util,
            'an unrouted completion lookup is back in util.php'
        );

        $files = [
            'classes/external/actions.php' => ['util::read_from_primary(', 2],
            'classes/privacy/provider.php' => ['util::read_from_primary(', 1],
            'classes/form/settings_form.php' => ['util::read_from_primary(', 1],
            'classes/form/base_form.php' => ['util::read_from_primary(', 1],
            'classes/completion_reconciler.php' => ['util::read_from_primary(', 1],
            // The reconciler's state decides where a run resumes and whom it retries.
            'classes/local/reconciler_state.php' => ['util::read_from_primary(', 2],
        ];
        foreach ($files as $file => [$needle, $count]) {
            $source = file_get_contents(__DIR__ . '/../' . $file);
            $this->assertNotEmpty($source);
            $this->assertSame($count, substr_count($source, $needle), "a deciding read in {$file} is no longer routed");
        }

        // Both forms read the course settings through the one routed reader.
        foreach (['mod_form.php', 'classes/form/settings_form.php'] as $file) {
            $source = file_get_contents(__DIR__ . '/../' . $file);
            $this->assertStringContainsString('util::get_course_settings(', $source, "{$file} reads fb_settings itself");
            $this->assertStringNotContainsString(
                "get_record('flexbook_settings', ['courseid' => \$courseid])",
                $source,
                "{$file} reads flexbook_settings past the primary"
            );
        }
    }

    /**
     * Every update_state() call is preceded by a pin of the stored completion state.
     *
     * Core reads course_modules_completion inside update_state() to compare against, which the
     * plugin cannot route; only a pin from outside the statement reaches it, on 5.2.
     *
     * @return void
     */
    public function test_every_update_state_is_pinned(): void {
        foreach (
            [
                'classes/util.php' => 0,
                'classes/local/learner_results.php' => 1,
                'classes/external/actions.php' => 1,
                'classes/completion_reconciler.php' => 0,
            ] as $file => $expected
        ) {
            $source = file_get_contents(__DIR__ . '/../' . $file);
            $this->assertSame($expected, substr_count($source, '->update_state('), "{$file}: update_state calls moved");
            $offset = 0;
            while (($at = strpos($source, '->update_state(', $offset)) !== false) {
                $before = substr($source, max(0, $at - 900), min($at, 900));
                $this->assertStringContainsString(
                    "pin_tables_to_primary('flexbook_completion', 'course_modules_completion')",
                    $before,
                    "{$file}: an update_state() call at offset {$at} is not pinned"
                );
                $offset = $at + 1;
            }
        }

        // The sound hint: a markdone can only move towards complete. save_progress() and
        // record_graded_completion() both write through commit_item_completion().
        $util = file_get_contents(__DIR__ . '/../classes/util.php');
        $this->assertStringContainsString(
            '$markdone ? COMPLETION_COMPLETE : COMPLETION_UNKNOWN',
            $this->body($util, 'commit_item_completion')
        );
    }

    /**
     * No sequence writer puts back a whole row, and every one goes through the locked helper.
     *
     * @return void
     */
    public function test_every_sequence_writer_goes_through_the_lock(): void {
        $util = file_get_contents(__DIR__ . '/../classes/util.php');
        $actions = file_get_contents(__DIR__ . '/../classes/external/actions.php');
        foreach ([$util, $actions] as $source) {
            $this->assertStringNotContainsString("update_record('flexbook',", $source);
        }
        $this->assertStringContainsString('self::modify_sequence(', $this->body($util, 'append_to_sequence'));
        $this->assertStringContainsString('self::modify_sequence(', $this->body($util, 'create_instance'));
        $this->assertStringContainsString('util::modify_sequence(', $this->body($actions, 'update_sequence'));
        $this->assertSame(1, substr_count($util, "set_field('flexbook', 'sequence',"));
        $this->assertSame(0, substr_count($actions, "set_field('flexbook', 'sequence',"));
    }

    /**
     * A duplicated learner reads the oldest row, the one the reconciler keeps, without a warning.
     *
     * @return void
     */
    public function test_a_duplicated_learner_reads_the_oldest_row(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $user = $this->getDataGenerator()->create_user();
        $oldest = $this->insert_completion($flexbook, (int) $user->id, ['xp' => 1]);
        $this->insert_completion($flexbook, (int) $user->id, ['xp' => 2]);

        $this->assertSame($oldest, (int) util::get_or_create_progress($flexbook->cmid, $user->id)->id);
        $this->setUser($user);
        [$record, $new] = util::get_progress($flexbook->cmid, $user->id, $flexbook->courseid);
        $this->assertSame($oldest, (int) $record->id);
        $this->assertFalse($new);
        $this->assertDebuggingNotCalled();
    }

    /**
     * The sequence writers serialise on one key per activity, with the short wait.
     *
     * @return void
     */
    public function test_sequence_writers_take_the_activity_lock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $flexbook = $this->create_flexbook();
        $first = $this->create_item($flexbook);
        $second = $this->create_item($flexbook);

        $CFG->lock_factory = recording_lock_factory::class;
        recording_lock_factory::reset();
        $this->assertSame((string) $first->id, util::append_to_sequence($flexbook->id, [$first->id]));
        $this->assertSame(
            [util::EDIT_LOCK_WAIT],
            recording_lock_factory::timeouts_for("sequence_{$flexbook->id}")
        );

        recording_lock_factory::reset();
        actions::update_sequence($flexbook->contextid, $flexbook->id, "{$second->id},{$first->id}");
        $this->assertSame([util::EDIT_LOCK_WAIT], recording_lock_factory::timeouts_for("sequence_{$flexbook->id}"));
        $this->assertSame("{$second->id},{$first->id}", $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));
    }

    /**
     * A sequence write that cannot take the lock refuses and leaves the sequence alone.
     *
     * @return void
     */
    public function test_a_sequence_write_refuses_without_the_lock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $first = $this->create_item($flexbook);
        $second = $this->create_item($flexbook);

        // The control: with the real factory the append lands.
        util::append_to_sequence($flexbook->id, [$first->id]);
        $this->assertSame((string) $first->id, $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            util::append_to_sequence($flexbook->id, [$second->id]);
            $this->fail('An append without the sequence lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('savelocktimeout', $e->errorcode);
        }
        $this->assertSame((string) $first->id, $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));
    }

    /**
     * The editor's reorder refuses without the lock, and lands with it.
     *
     * @return void
     */
    public function test_update_sequence_refuses_without_the_lock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $flexbook = $this->create_flexbook();
        $first = $this->create_item($flexbook);
        $second = $this->create_item($flexbook);
        util::append_to_sequence($flexbook->id, [$first->id, $second->id]);

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            actions::update_sequence($flexbook->contextid, $flexbook->id, "{$second->id},{$first->id}");
            $this->fail('A reorder without the sequence lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('savelocktimeout', $e->errorcode);
        }
        $this->assertSame("{$first->id},{$second->id}", $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));

        // The control: the same reorder with the real factory.
        unset($CFG->lock_factory);
        actions::update_sequence($flexbook->contextid, $flexbook->id, "{$second->id},{$first->id}");
        $this->assertSame("{$second->id},{$first->id}", $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));
    }

    /**
     * A sequence write leaves every other column as it is now, not as it was when read.
     *
     * @return void
     */
    public function test_a_sequence_write_touches_only_the_sequence(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook(['name' => 'Before']);

        $written = util::modify_sequence($flexbook->id, function (array $sequence) use ($DB, $flexbook) {
            // Another request renames the activity while this one holds the sequence.
            $DB->set_field('flexbook', 'name', 'Renamed meanwhile', ['id' => $flexbook->id]);
            $sequence[] = '42';
            return $sequence;
        });

        $this->assertSame('42', $written);
        $row = $DB->get_record('flexbook', ['id' => $flexbook->id]);
        $this->assertSame('42', $row->sequence);
        $this->assertSame('Renamed meanwhile', $row->name);
        $this->assertNull(util::modify_sequence(-1, fn(array $sequence) => $sequence));
    }

    /**
     * Course defaults are written under one lock per (course, type), updating rather than adding.
     *
     * The rows that two unserialised saves already made are tolerated: the oldest is updated, with
     * no multiple-records warning.
     *
     * @return void
     */
    public function test_save_defaults_serialises_per_course_and_type(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $CFG->lock_factory = recording_lock_factory::class;
        recording_lock_factory::reset();
        util::save_defaults([['type' => 'richtext', 'courseid' => $course->id, 'xp' => 3]]);
        util::save_defaults([['type' => 'richtext', 'courseid' => $course->id, 'xp' => 4]]);
        $this->assertSame(
            [util::EDIT_LOCK_WAIT, util::EDIT_LOCK_WAIT],
            recording_lock_factory::timeouts_for("defaults_{$course->id}_" . sha1('richtext'))
        );
        $this->assertSame(1, $DB->count_records('flexbook_defaults', ['courseid' => $course->id]));
        $this->assertEquals(4, $DB->get_field('flexbook_defaults', 'xp', ['courseid' => $course->id]));

        $other = $this->getDataGenerator()->create_course();
        $oldest = $DB->insert_record('flexbook_defaults', (object) ['courseid' => $other->id, 'type' => 'richtext', 'xp' => 1]);
        $DB->insert_record('flexbook_defaults', (object) ['courseid' => $other->id, 'type' => 'richtext', 'xp' => 2]);
        util::save_defaults([['type' => 'richtext', 'courseid' => $other->id, 'xp' => 9]]);
        $this->assertDebuggingNotCalled();
        $this->assertEquals(9, $DB->get_field('flexbook_defaults', 'xp', ['id' => $oldest]));
        $this->assertSame(2, $DB->count_records('flexbook_defaults', ['courseid' => $other->id]));
    }

    /**
     * A defaults save that cannot take the lock refuses and inserts nothing.
     *
     * @return void
     */
    public function test_save_defaults_refuses_without_the_lock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        // The control: with the real factory the save lands.
        util::save_defaults([['type' => 'richtext', 'courseid' => $course->id, 'xp' => 3]]);
        $this->assertSame(1, $DB->count_records('flexbook_defaults', ['courseid' => $course->id]));

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            util::save_defaults([['type' => 'iframe', 'courseid' => $course->id, 'xp' => 3]]);
            $this->fail('A defaults save without the lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('savelocktimeout', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('flexbook_defaults', ['courseid' => $course->id]));
    }

    /**
     * Course settings are cached, a missing row is not, and the caller gets its own copy.
     *
     * @return void
     */
    public function test_course_settings_cache_the_row_but_not_its_absence(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $this->assertFalse(util::get_course_settings($course->id));
        // The restore step inserts without touching the cache, so the miss must not have been cached.
        $DB->insert_record('flexbook_settings', (object) ['courseid' => $course->id, 'displayoptions' => '{"a":1}']);
        $settings = util::get_course_settings($course->id);
        $this->assertSame('{"a":1}', $settings->displayoptions);

        // Cached now: a later change underneath is not seen, which shows the cache is in play.
        $DB->set_field('flexbook_settings', 'displayoptions', '{"a":2}', ['courseid' => $course->id]);
        $settings->displayoptions = 'edited by the caller';
        $this->assertSame('{"a":1}', util::get_course_settings($course->id)->displayoptions);
    }

    /**
     * Deleting a record re-derives its owner's activity completion even when they had no logs.
     *
     * @return void
     */
    public function test_deleting_a_record_rederives_its_owner_completion(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $flexbook = $this->create_flexbook(
            ['extendedcompletion' => json_encode(['reachend' => 1])],
            $course,
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $recordid = $this->insert_completion($flexbook, (int) $user->id, ['timeended' => time()]);

        $cm = get_fast_modinfo($course->id)->get_cm($flexbook->cmid);
        $info = new \completion_info($course);
        $info->update_state($cm, COMPLETION_UNKNOWN, $user->id);
        // Precondition: the reached end is what completed the activity.
        $this->assertEquals(COMPLETION_COMPLETE, $info->get_data($cm, false, $user->id)->completionstate);
        $this->assertSame(0, $DB->count_records('flexbook_log', ['completionid' => $recordid]));

        util::delete_progress_by_id($flexbook->contextid, $recordid, $course->id, $flexbook->cmid);

        $this->assertEquals(COMPLETION_INCOMPLETE, $info->get_data($cm, false, $user->id)->completionstate);
    }

    /**
     * The four counters of a reconciler summary these tests assert, in the order the summary holds them.
     *
     * @param array $summary What completion_reconciler::run() returned.
     * @return array pairs, deduped, skipped and failed.
     */
    private function counts(array $summary): array {
        return array_intersect_key($summary, array_flip(['pairs', 'deduped', 'skipped', 'failed']));
    }

    /**
     * Two activities' worth of duplicated progress, for the reconciler.
     *
     * @return array [flexbook, items, learner, keep id, extra id, log id, bystander id]
     */
    private function duplicated_progress(): array {
        global $DB;
        $flexbook = $this->create_flexbook(['completionpercentage' => 100]);
        $one = $this->create_item($flexbook, ['xp' => 10]);
        $two = $this->create_item($flexbook, ['xp' => 7]);
        $user = $this->getDataGenerator()->create_user();
        $detail = function ($item, $xp) {
            return json_encode(['id' => (int) $item->id, 'xp' => $xp, 'hasDetails' => true]);
        };

        $keep = $this->insert_completion($flexbook, (int) $user->id, [
            'completeditems' => json_encode([(string) $one->id]),
            'completiondetails' => json_encode([$detail($one, 10)]),
            'completionpercentage' => 50,
            'xp' => 10,
            'lastviewed' => 3,
        ]);
        $extra = $this->insert_completion($flexbook, (int) $user->id, [
            'completeditems' => json_encode([(string) $two->id]),
            'completiondetails' => json_encode([$detail($two, 7)]),
            'completionpercentage' => 50,
            'xp' => 7,
            'timecompleted' => 2000,
            'timeended' => 1000,
            'lastviewed' => 9,
        ]);
        $log = (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => $two->id,
            'completionid' => $extra,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $bystander = $this->insert_completion($flexbook, (int) $this->getDataGenerator()->create_user()->id, [
            'completeditems' => json_encode([(string) $one->id]),
            'xp' => 10,
        ]);
        return [$flexbook, [$one, $two], $user, $keep, $extra, $log, $bystander];
    }

    /**
     * Duplicate rows merge into the oldest, which keeps everything either row had earned.
     *
     * @return void
     */
    public function test_the_reconciler_merges_duplicates_into_the_oldest(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, [$one, $two], $user, $keep, $extra, $log, $bystander] = $this->duplicated_progress();
        $bystanderbefore = $DB->get_record('flexbook_completion', ['id' => $bystander]);

        $summary = completion_reconciler::run();

        $this->assertSame(['pairs' => 1, 'deduped' => 1, 'skipped' => 0, 'failed' => 0], $this->counts($summary));
        $rows = $DB->get_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $user->id]);
        $this->assertSame([$keep], array_map('intval', array_keys($rows)));
        $merged = reset($rows);
        $items = json_decode($merged->completeditems);
        sort($items);
        $this->assertSame([(string) $one->id, (string) $two->id], $items);
        $this->assertCount(2, json_decode($merged->completiondetails));
        $this->assertEquals(17, $merged->xp);
        $this->assertEquals(100, $merged->completionpercentage);
        $this->assertEquals(2000, $merged->timecompleted);
        $this->assertEquals(1000, $merged->timeended, 'the reached end on the removed row was dropped');
        $this->assertEquals(3, $merged->lastviewed, 'the survivor keeps its own reading position');
        $this->assertEquals($keep, $DB->get_field('flexbook_log', 'completionid', ['id' => $log]));
        $this->assertEquals($bystanderbefore, $DB->get_record('flexbook_completion', ['id' => $bystander]));

        // Idempotent: nothing left to merge.
        $this->assertSame(
            ['pairs' => 0, 'deduped' => 0, 'skipped' => 0, 'failed' => 0],
            $this->counts(completion_reconciler::run())
        );
    }

    /**
     * A dry run reports the merge and writes nothing; a filter for another activity finds nothing.
     *
     * @return void
     */
    public function test_the_reconciler_dry_run_and_filter_write_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, , $user, , $extra, $log] = $this->duplicated_progress();
        $other = $this->create_flexbook();

        $said = [];
        $summary = completion_reconciler::run(0, true, function ($message) use (&$said) {
            $said[] = $message;
        });
        $this->assertSame(1, $summary['deduped']);
        $this->assertStringStartsWith('[DEDUPE]', $said[0]);
        $this->assertSame(0, completion_reconciler::run($other->cmid)['pairs']);
        $this->assertSame(2, $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $user->id]));
        $this->assertEquals($extra, $DB->get_field('flexbook_log', 'completionid', ['id' => $log]));

        // The control: the same filter naming this activity merges.
        $this->assertSame(1, completion_reconciler::run($flexbook->cmid)['deduped']);
    }

    /**
     * A learner whose lock is busy is skipped and left for the next run.
     *
     * @return void
     */
    public function test_the_reconciler_skips_a_busy_learner(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        [$flexbook, , $user] = $this->duplicated_progress();

        $CFG->lock_factory = unavailable_lock_factory::class;
        $this->assertSame(
            ['pairs' => 1, 'deduped' => 0, 'skipped' => 1, 'failed' => 0],
            $this->counts(completion_reconciler::run())
        );
        $this->assertSame(2, $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $user->id]));

        // The control: the lock free, the same run merges.
        unset($CFG->lock_factory);
        $this->assertSame(1, completion_reconciler::run()['deduped']);
    }

    /**
     * The scheduled task runs the merge.
     *
     * @return void
     */
    public function test_the_task_merges_duplicates(): void {
        global $DB;
        $this->resetAfterTest();
        [$flexbook, , $user] = $this->duplicated_progress();

        $this->expectOutputRegex('/1 duplicated pair\(s\), 1 row\(s\) merged away/');
        (new task\reconcile_completion())->execute();
        $this->assertSame(1, $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $user->id]));
    }

    /**
     * A pair that throws is reported and counted, and the pairs after it are still merged.
     *
     * @return void
     */
    public function test_the_reconciler_carries_on_past_a_failing_pair(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        [$flexbook, , $first] = $this->duplicated_progress();
        $second = $this->getDataGenerator()->create_user();
        $this->insert_completion($flexbook, (int) $second->id);
        $this->insert_completion($flexbook, (int) $second->id);

        $CFG->lock_factory = throwing_lock_factory::class;
        throwing_lock_factory::$failon = ["completion_{$flexbook->cmid}_{$first->id}"];
        $said = [];
        try {
            $summary = completion_reconciler::run(0, false, function ($message) use (&$said) {
                $said[] = $message;
            });
        } finally {
            throwing_lock_factory::$failon = [];
        }

        $this->assertSame(['pairs' => 2, 'deduped' => 1, 'skipped' => 0, 'failed' => 1], $this->counts($summary));
        $this->assertSame(2, $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $first->id]));
        $this->assertSame(1, $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $second->id]));
        $failures = array_values(array_filter($said, fn($message) => strpos($message, '[FAIL]') === 0));
        $this->assertCount(1, $failures);
        $this->assertStringContainsString("userid={$first->id}", $failures[0]);
    }

    /**
     * Two below-threshold rows whose union reaches the threshold leave a completion instant.
     *
     * @return void
     */
    public function test_the_reconciler_stamps_a_completion_the_union_reached(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook(['completionpercentage' => 100]);
        $one = $this->create_item($flexbook, ['xp' => 10]);
        $two = $this->create_item($flexbook, ['xp' => 10]);
        $reached = $this->getDataGenerator()->create_user();
        $below = $this->getDataGenerator()->create_user();
        $detail = fn($item) => json_encode(['id' => (int) $item->id, 'xp' => 10, 'hasDetails' => false]);
        foreach ([[$reached, $one, $two], [$below, $one, $one]] as [$user, $first, $other]) {
            foreach ([$first, $other] as $item) {
                $this->insert_completion($flexbook, (int) $user->id, [
                    'completeditems' => json_encode([(string) $item->id]),
                    'completiondetails' => json_encode([$detail($item)]),
                    'completionpercentage' => 50,
                    'xp' => 10,
                ]);
            }
        }

        $before = time();
        completion_reconciler::run();

        $merged = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $reached->id], '*', MUST_EXIST);
        $this->assertEquals(100, $merged->completionpercentage);
        $this->assertGreaterThanOrEqual($before, (int) $merged->timecompleted, 'a reached threshold has no completion instant');
        // The control: the same rows over the same item stay below the threshold and uncompleted.
        $merged = $DB->get_record('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $below->id], '*', MUST_EXIST);
        $this->assertEquals(50, $merged->completionpercentage);
        $this->assertEquals(0, $merged->timecompleted);
    }

    /**
     * The earliest reached-the-end instant wins, whichever row it is on.
     *
     * @return void
     */
    public function test_the_reconciler_keeps_the_earliest_timeended(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $later = $this->getDataGenerator()->create_user();
        $earlier = $this->getDataGenerator()->create_user();
        // The survivor's is later than the removed row's for one learner, earlier for the other.
        $this->insert_completion($flexbook, (int) $later->id, ['timeended' => 5000]);
        $this->insert_completion($flexbook, (int) $later->id, ['timeended' => 1000]);
        $this->insert_completion($flexbook, (int) $earlier->id, ['timeended' => 500]);
        $this->insert_completion($flexbook, (int) $earlier->id, ['timeended' => 1000]);

        completion_reconciler::run();

        $this->assertEquals(1000, $DB->get_field('flexbook_completion', 'timeended', [
            'cmid' => $flexbook->cmid, 'userid' => $later->id,
        ]));
        $this->assertEquals(500, $DB->get_field('flexbook_completion', 'timeended', [
            'cmid' => $flexbook->cmid, 'userid' => $earlier->id,
        ]));
    }

    /**
     * The outcomes are rated from the merged row.
     *
     * @return void
     */
    public function test_the_reconciler_rates_outcomes_from_the_merged_row(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enableoutcomes', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $scale = $generator->create_scale(['scale' => 'Low,Mid,High', 'courseid' => $course->id]);
        $outcome = $generator->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'o1',
            'fullname' => 'Outcome 1',
            'scaleid' => $scale->id,
        ]);
        $gradeitem = $generator->create_grade_item([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'iteminstance' => $flexbook->id,
            'itemnumber' => 1000,
            'itemname' => $outcome->fullname,
            'outcomeid' => $outcome->id,
        ]);
        $item = $this->create_item($flexbook, [
            'xp' => 10,
            'completiontracking' => 'complete',
            'advanced' => json_encode([
                'outcomes' => [$outcome->id => ['mode' => 'score', 'thresholds' => [0, 51, 86]]],
            ]),
        ]);
        $user = $generator->create_and_enrol($course, 'student');
        $detail = json_encode(['id' => (int) $item->id, 'xp' => 10, 'percent' => 1, 'hasDetails' => false]);
        $this->insert_completion($flexbook, (int) $user->id);
        $this->insert_completion($flexbook, (int) $user->id, [
            'completeditems' => json_encode([(string) $item->id]),
            'completiondetails' => json_encode([$detail]),
            'xp' => 10,
        ]);
        $this->assertFalse($DB->record_exists_select(
            'grade_grades',
            'itemid = :itemid AND userid = :userid AND finalgrade IS NOT NULL',
            ['itemid' => $gradeitem->id, 'userid' => $user->id]
        ));

        completion_reconciler::run();

        $this->assertEquals(3, $DB->get_field('grade_grades', 'finalgrade', [
            'itemid' => $gradeitem->id, 'userid' => $user->id,
        ]));
    }

    /**
     * A log row for an interaction on each of two completion rows.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $userid The learner.
     * @param int $itemid The interaction.
     * @param int $completionid The completion row it belongs to.
     * @param int $modified Its time of modification.
     * @param string $text Its content.
     * @return int The log id.
     */
    private function insert_log(
        \stdClass $flexbook,
        int $userid,
        int $itemid,
        int $completionid,
        int $modified,
        string $text
    ): int {
        global $DB;
        return (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $userid,
            'cmid' => $flexbook->cmid,
            'annotationid' => $itemid,
            'completionid' => $completionid,
            'char1' => 'richtext',
            'text1' => $text,
            'timecreated' => $modified,
            'timemodified' => $modified,
        ]);
    }

    /**
     * Logs for one interaction on both rows all survive the merge, and a replace updates the newest.
     *
     * @return void
     */
    public function test_duplicate_logs_survive_a_merge_and_a_replace_updates_the_newest(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $item = $this->create_item($flexbook);
        $user = $this->getDataGenerator()->create_user();
        $keep = $this->insert_completion($flexbook, (int) $user->id);
        $extra = $this->insert_completion($flexbook, (int) $user->id);
        $old = $this->insert_log($flexbook, (int) $user->id, (int) $item->id, $keep, 100, 'old');
        $new = $this->insert_log($flexbook, (int) $user->id, (int) $item->id, $extra, 200, 'new');

        completion_reconciler::run();

        $logs = $DB->get_records('flexbook_log', ['annotationid' => $item->id], 'id ASC');
        $this->assertSame([$old, $new], array_map('intval', array_keys($logs)));
        $this->assertSame([$keep, $keep], array_map(fn($log) => (int) $log->completionid, array_values($logs)));

        // The replace path finds the newest without the get_record() warning, and updates only it.
        $saved = util::save_log($user->id, $item->id, $flexbook->cmid, json_encode(['text1' => 'saved']), $flexbook->contextid, 1);
        $this->assertDebuggingNotCalled();
        $this->assertSame($new, (int) $saved->id);
        $this->assertSame('saved', $DB->get_field('flexbook_log', 'text1', ['id' => $new]));
        $this->assertSame('old', $DB->get_field('flexbook_log', 'text1', ['id' => $old]));
        $newest = util::newest_log('userid = :u AND annotationid = :a', ['u' => $user->id, 'a' => $item->id]);
        $this->assertSame($new, (int) $newest->id);
    }

    /**
     * A single-user log read, whoever makes it, goes to the primary; a report across users may not.
     *
     * @return void
     */
    public function test_a_single_user_log_read_is_routed_to_the_primary(): void {
        $util = file_get_contents(__DIR__ . '/../classes/util.php');
        $body = $this->body($util, 'get_logs_by_userids');
        $this->assertStringContainsString('if (count($userids) === 1) {', $body);
        $this->assertStringNotContainsString('$USER', $body, 'the route depends on who is asking again');
    }

    /**
     * An interaction added after the editor loaded survives a reorder; a deleted one drops out.
     *
     * @return void
     */
    public function test_update_sequence_merges_with_what_the_activity_holds(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $flexbook = $this->create_flexbook();
        $first = $this->create_item($flexbook);
        $second = $this->create_item($flexbook);
        $global = $this->create_item($flexbook, ['timestamp' => -1]);
        $deleted = $this->create_item($flexbook);
        util::append_to_sequence($flexbook->id, [$first->id, $second->id, $global->id, $deleted->id]);
        // The editor loaded here; then one interaction was added and another deleted.
        $added = $this->create_item($flexbook);
        util::append_to_sequence($flexbook->id, [$added->id]);
        $DB->delete_records('flexbook_items', ['id' => $deleted->id]);

        actions::update_sequence(
            $flexbook->contextid,
            $flexbook->id,
            "{$second->id},{$first->id},{$global->id},{$deleted->id}"
        );

        $this->assertSame(
            "{$global->id},{$second->id},{$first->id},{$added->id}",
            $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id])
        );
    }

    /**
     * An id that belongs to another activity is refused and nothing is written.
     *
     * @return void
     */
    public function test_update_sequence_refuses_an_interaction_of_another_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $flexbook = $this->create_flexbook();
        $first = $this->create_item($flexbook);
        util::append_to_sequence($flexbook->id, [$first->id]);
        $foreign = $this->create_item($this->create_flexbook());

        try {
            actions::update_sequence($flexbook->contextid, $flexbook->id, "{$first->id},{$foreign->id}");
            $this->fail('A foreign id should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidsequence', $e->errorcode);
        }
        $this->assertSame((string) $first->id, $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));
    }

    /**
     * A markdone that completes the activity marks it complete, a repeat keeps it so, and un-marking revokes it.
     *
     * @return void
     */
    public function test_markdone_never_moves_completion_backwards(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $flexbook = $this->create_flexbook(
            ['completionpercentage' => 50],
            $course,
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $one = $this->create_item($flexbook);
        $two = $this->create_item($flexbook);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $info = new \completion_info($course);
        $state = function () use ($info, $course, $flexbook, $user) {
            $cm = get_fast_modinfo($course->id, $user->id)->get_cm($flexbook->cmid);
            return (int) $info->get_data($cm, false, $user->id)->completionstate;
        };
        $save = function ($item, bool $markdone) use ($flexbook, $user) {
            util::save_progress(
                $flexbook->cmid,
                $user->id,
                json_encode([(string) $item->id]),
                $this->completion_details($item->id, 10, false),
                $markdone,
                'richtext',
                '',
                0,
                0,
                0,
                0,
                0,
                true,
                $flexbook->courseid
            );
        };

        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        $save($one, true);
        $this->assertSame(COMPLETION_COMPLETE, $state(), 'a markdone that reaches the threshold did not complete');
        // Every rule held by the activity is still met after a further markdone, a retry included.
        $save($two, true);
        $save($two, true);
        $this->assertSame(COMPLETION_COMPLETE, $state());
        $this->assertEquals(100, $DB->get_field('flexbook_completion', 'completionpercentage', [
            'cmid' => $flexbook->cmid, 'userid' => $user->id,
        ]));
        // Un-marking is the direction that can regress, and it does.
        $save($one, false);
        $save($two, false);
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
    }
}

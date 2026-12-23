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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use mod_flexbook\completion_reconciler;
use mod_flexbook\privacy\provider;
use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use mod_flexbook\tests\fixtures\throwing_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/recording_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/throwing_lock_factory.php');
require_once(dirname(__DIR__) . '/fixtures/duplicate_progress.php');

/**
 * The reconciler's working state in flexbook_reconcile, its move out of plugin config, the window cap, the
 * privacy provider's part in it, and the retry entries going with their activity, course, reset and learner.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(reconciler_state::class)]
#[CoversMethod(completion_reconciler::class, 'run_scheduled')]
#[CoversMethod(completion_reconciler::class, 'max_windows_setting')]
#[CoversMethod(completion_reconciler::class, 'options_from_cli')]
#[CoversClass(\mod_flexbook\task\reconcile_completion::class)]
#[CoversClass(provider::class)]
#[CoversFunction('xmldb_flexbook_upgrade')]
#[CoversFunction('flexbook_delete_instance')]
#[CoversFunction('flexbook_reset_userdata')]
#[CoversClass(\mod_flexbook\hook_callbacks::class)]
final class reconciler_state_test extends \advanced_testcase {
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
     * Give a new learner two completion rows in the activity, the evidence the reconciler merges.
     *
     * @param \stdClass $flexbook The activity, from create_flexbook().
     * @return int The learner.
     */
    private function duplicated_learner(\stdClass $flexbook): int {
        global $DB;
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        foreach ([1, 2] as $unused) {
            $this->insert_progress_row((object) [
                'cmid' => $flexbook->cmid,
                'userid' => $userid,
                'courseid' => $flexbook->courseid,
                'timecreated' => time(),
                'timecompleted' => 0,
                'xp' => 0,
                'completeditems' => '[]',
                'completionpercentage' => 0,
                'completiondetails' => '[]',
            ]);
        }
        return $userid;
    }

    /**
     * The plugin config rows a reconciler run could have written: every name under the old reconcile_ prefix.
     *
     * @return array Name => value.
     */
    private function legacy_config_rows(): array {
        global $DB;
        return array_filter(
            $DB->get_records_menu('config_plugins', ['plugin' => 'mod_flexbook'], '', 'name, value'),
            function ($name) {
                return strpos($name, 'reconcile_') === 0;
            },
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * A sweep stopped part-way resumes from its stored cursor on the next run, and neither run writes plugin
     * config or invalidates the config cache, even with a learner on the retry list.
     *
     * @return void
     */
    public function test_a_resumed_sweep_writes_no_plugin_config(): void {
        global $CFG;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $failing = $this->duplicated_learner($flexbook);
        foreach ([1, 2, 3] as $unused) {
            $this->duplicated_learner($flexbook);
        }
        $CFG->lock_factory = '\\' . throwing_lock_factory::class;
        throwing_lock_factory::$failon = ["completion_{$flexbook->cmid}_{$failing}"];

        // The plugin's config is in the cache now; a set_config() or unset_config() would invalidate it.
        get_config('mod_flexbook');
        $cache = \cache::make('core', 'config');
        $this->assertNotFalse($cache->get('mod_flexbook'), 'the precondition: the config is cached');

        $first = completion_reconciler::run_scheduled(null, fn() => 1000, 0, 2, 1);
        throwing_lock_factory::$failon = [];

        $this->assertTrue($first['stopped']);
        $cursor = json_decode((string) reconciler_state::read(reconciler_state::CURSOR), true);
        $this->assertSame(1000, $cursor['start'], 'the stopped run left no cursor in the table');
        $this->assertSame($first['cursor']['id'], $cursor['id']);
        $this->assertSame(["{$flexbook->cmid}:{$failing}"], array_keys(reconciler_state::load()->retry_list()));
        $this->assertSame([], $this->legacy_config_rows(), 'the run wrote its state to plugin config');
        $this->assertNotFalse($cache->get('mod_flexbook'), 'the run invalidated the config cache');

        $second = completion_reconciler::run_scheduled(null, fn() => 5000, 0, 0, 1);

        $this->assertFalse($second['stopped']);
        $this->assertNull(reconciler_state::read(reconciler_state::CURSOR));
        // The period the first run began, not a new one: the second run resumed the stored cursor.
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN));
        $this->assertSame([], reconciler_state::load()->retry_list(), 'the retry was not taken off the list');
        $this->assertSame(4, $first['deduped'] + $second['deduped'] + $second['retried']);
        $this->assertSame([], $this->legacy_config_rows());
        $this->assertNotFalse($cache->get('mod_flexbook'));
    }

    /**
     * A run with nothing to do writes its watermarks once; another at the same instant writes nothing.
     *
     * @return void
     */
    public function test_an_idle_run_writes_only_its_watermarks(): void {
        global $DB;
        $this->resetAfterTest();
        completion_reconciler::run_scheduled(null, fn() => 1000);
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN), 'the precondition: a first run');

        $writes = $DB->perf_get_writes();
        $summary = completion_reconciler::run_scheduled(null, fn() => 1000);

        $this->assertFalse($summary['full']);
        $this->assertSame(0, $DB->perf_get_writes() - $writes, 'an idle run rewrote a value it did not change');

        $writes = $DB->perf_get_writes();
        completion_reconciler::run_scheduled(null, fn() => 2000);
        $this->assertSame(1, $DB->perf_get_writes() - $writes, 'the control: a later idle run moves its watermark');
    }

    /**
     * Storing the retry list writes only what changed, in the order the learners were added, with the course
     * module and the learner in their own columns.
     *
     * @return void
     */
    public function test_the_retry_list_is_written_as_a_difference(): void {
        global $DB;
        $this->resetAfterTest();
        $list = ['7:1' => ['n' => 0, 'post' => false], '7:2' => ['n' => 1, 'post' => true]];
        reconciler_state::load()->save_retry_list($list);

        $writes = $DB->perf_get_writes();
        reconciler_state::load()->save_retry_list($list);
        $this->assertSame(0, $DB->perf_get_writes() - $writes, 'an unchanged list was written again');

        reconciler_state::load()->save_retry_list(['7:2' => ['n' => 2, 'post' => true], '8:3' => ['n' => 0, 'post' => false]]);
        $this->assertSame(
            ['7:2' => ['n' => 2, 'post' => true], '8:3' => ['n' => 0, 'post' => false]],
            reconciler_state::load()->retry_list()
        );
        $row = $DB->get_record(reconciler_state::TABLE, ['name' => reconciler_state::RETRY_PREFIX . '8:3']);
        $this->assertSame([8, 3], [(int) $row->cmid, (int) $row->userid]);
    }

    /**
     * The upgrade step creates the table as install.xml declares it, moves the cursor, the watermarks and the
     * retry list out of plugin config and removes the config keys; the next scheduled run resumes the period the
     * config held.
     *
     * @return void
     */
    public function test_the_upgrade_moves_the_state_out_of_config(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/flexbook/db/upgrade.php');
        $flexbook = $this->create_flexbook();
        $learner = $this->duplicated_learner($flexbook);
        $lastrow = (int) $DB->get_field_sql('SELECT MAX(id) FROM {flexbook_completion}');
        // A full period that stopped past the learner's rows: only the retry entry can still merge them.
        $cursor = ['start' => 1000, 'since' => 0, 'full' => true, 't' => 0, 'id' => $lastrow];
        $retry = [
            "{$flexbook->cmid}:{$learner}" => ['n' => 2, 'post' => false],
            "{$flexbook->cmid}:99" => ['n' => 0, 'post' => true],
        ];
        set_config('reconcile_cursor', json_encode($cursor), 'mod_flexbook');
        set_config('reconcile_lastrun', 900, 'mod_flexbook');
        set_config('reconcile_lastfull', 800, 'mod_flexbook');
        set_config('reconcile_retry', json_encode($retry), 'mod_flexbook');

        // A site before the step: no table.
        $dbman = $DB->get_manager();
        $table = new \xmldb_table(reconciler_state::TABLE);
        $dbman->drop_table($table);
        set_config('version', 2026112006, 'mod_flexbook');
        ob_start();
        try {
            xmldb_flexbook_upgrade(2026112006);
        } finally {
            ob_end_clean();
        }

        $this->assertTrue($dbman->table_exists($table));
        $this->assertEquals(2026122300, get_config('mod_flexbook', 'version'));
        $xmldb = new \xmldb_file($CFG->dirroot . '/mod/flexbook/db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        $declared = $xmldb->getStructure()->getTable(reconciler_state::TABLE);
        $this->assertNotNull($declared, 'install.xml does not declare the table');
        $this->assertSame(
            array_keys($DB->get_columns(reconciler_state::TABLE)),
            array_map(fn($field) => $field->getName(), $declared->getFields()),
            'the upgrade and install.xml build different tables'
        );

        $this->assertSame($cursor, json_decode((string) reconciler_state::read(reconciler_state::CURSOR), true));
        $this->assertSame('900', reconciler_state::read(reconciler_state::LAST_RUN));
        $this->assertSame('800', reconciler_state::read(reconciler_state::LAST_FULL));
        $this->assertSame($retry, reconciler_state::load()->retry_list());
        $name = reconciler_state::RETRY_PREFIX . "{$flexbook->cmid}:{$learner}";
        $row = $DB->get_record(reconciler_state::TABLE, ['name' => $name]);
        $this->assertSame([(int) $flexbook->cmid, $learner], [(int) $row->cmid, (int) $row->userid]);
        $this->assertSame([], $this->legacy_config_rows(), 'the config keys were left behind');

        // Run again, it finds nothing to move and leaves the table as it is.
        $this->assertSame(0, reconciler_state::migrate_from_config());
        $this->assertSame('900', reconciler_state::read(reconciler_state::LAST_RUN));

        // The period the config held is resumed, not restarted: its start becomes the watermark.
        $summary = completion_reconciler::run_scheduled(null, fn() => 5000);
        $this->assertFalse($summary['stopped']);
        $this->assertSame(0, $summary['pairs'], 'the resumed walk started over');
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN));
        $this->assertSame(
            1,
            $DB->count_records('flexbook_completion', ['cmid' => $flexbook->cmid, 'userid' => $learner]),
            'the migrated retry entry was not retried'
        );
        $this->assertArrayNotHasKey("{$flexbook->cmid}:{$learner}", reconciler_state::load()->retry_list());
    }

    /**
     * The setting caps the windows of one scheduled run, within its bounds.
     *
     * @return void
     */
    public function test_the_window_cap_setting_bounds_a_scheduled_run(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        // One whole window of single rows, so a capped run stops after it with the rest still to read.
        $rows = [];
        for ($i = 1; $i <= completion_reconciler::WINDOW_SIZE; $i++) {
            $rows[] = [
                'cmid' => $flexbook->cmid,
                'userid' => 100000 + $i,
                'courseid' => $flexbook->courseid,
                'timecreated' => 1000,
                'timecompleted' => 0,
                'xp' => 0,
                'completeditems' => '[]',
                'completionpercentage' => 0,
                'completiondetails' => '[]',
            ];
        }
        $DB->insert_records('flexbook_completion', $rows);
        set_config('reconcilemaxwindows', 1, 'mod_flexbook');

        ob_start();
        (new \mod_flexbook\task\reconcile_completion())->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('stopped after 1 windows', $output);
        $this->assertNotNull(reconciler_state::read(reconciler_state::CURSOR), 'the capped run left no cursor');

        // The control: with the default the next run finishes the period.
        unset_config('reconcilemaxwindows', 'mod_flexbook');
        ob_start();
        (new \mod_flexbook\task\reconcile_completion())->execute();
        $output = ob_get_clean();
        $this->assertStringNotContainsString('stopped after', $output);
        $this->assertNull(reconciler_state::read(reconciler_state::CURSOR));

        $cases = [
            'unset' => [null, completion_reconciler::MAX_WINDOWS_PER_RUN],
            'in range' => ['250', 250],
            'zero' => ['0', completion_reconciler::MIN_WINDOWS_SETTING],
            'negative' => ['-5', completion_reconciler::MIN_WINDOWS_SETTING],
            'too large' => ['20000', completion_reconciler::MAX_WINDOWS_SETTING],
            'not a number' => ['abc', completion_reconciler::MAX_WINDOWS_PER_RUN],
            'a fraction' => ['2.5', completion_reconciler::MAX_WINDOWS_PER_RUN],
        ];
        foreach ($cases as $case => [$value, $expected]) {
            if ($value === null) {
                unset_config('reconcilemaxwindows', 'mod_flexbook');
            } else {
                set_config('reconcilemaxwindows', $value, 'mod_flexbook');
            }
            $this->assertSame($expected, completion_reconciler::max_windows_setting(), $case);
        }
    }

    /**
     * The command line caps a run with --max-windows; the site setting, which is the scheduled run's, does not
     * reach it.
     *
     * @return void
     */
    public function test_the_command_line_flag_sets_the_cap(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $this->duplicated_learner($flexbook);
        $this->duplicated_learner($flexbook);
        set_config('reconcilemaxwindows', 1, 'mod_flexbook');

        $this->assertSame(0, completion_reconciler::options_from_cli([])['maxwindows'], 'the setting capped the command line');
        $this->assertSame(3, completion_reconciler::options_from_cli(['max-windows' => '3'])['maxwindows']);
        try {
            completion_reconciler::options_from_cli(['max-windows' => 'x']);
            $this->fail('accepted --max-windows=x');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('--max-windows takes a number of windows', $e->getMessage());
        }

        // One row a window, so two learners' four rows take four windows.
        $capped = completion_reconciler::reconcile(
            completion_reconciler::options_from_cli(['full' => true, 'max-windows' => '1', 'dry-run' => true]) + ['windowsize' => 1]
        );
        $this->assertTrue($capped['stopped']);
        $this->assertSame(1, $capped['windows']);

        $uncapped = completion_reconciler::reconcile(
            completion_reconciler::options_from_cli(['full' => true, 'dry-run' => true]) + ['windowsize' => 1]
        );
        $this->assertFalse($uncapped['stopped'], 'the control: without the flag the command line reads every window');
    }

    /**
     * An erasure of the retry list never reaches the named rows, whatever course module id it is handed.
     *
     * @return void
     */
    public function test_forgetting_learners_keeps_the_named_rows(): void {
        $this->resetAfterTest();
        $store = reconciler_state::load();
        $store->set(reconciler_state::CURSOR, '{"t":0,"id":5}');
        $store->set(reconciler_state::LAST_RUN, '1000');
        $store->save_retry_list(['5:6' => ['n' => 0, 'post' => false]]);

        reconciler_state::forget_learners([0, 5]);

        $this->assertSame('{"t":0,"id":5}', reconciler_state::read(reconciler_state::CURSOR));
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN));
        $this->assertSame([], reconciler_state::load()->retry_list(), 'the control: the retry entry went');
    }

    /**
     * The privacy provider finds a learner through a retry entry alone, and each of its three deletions drops the
     * entries it covers and no other: not another learner's, not another activity's, not the named rows.
     *
     * @return void
     */
    public function test_privacy_deletions_drop_the_retry_entries(): void {
        $this->resetAfterTest();
        $one = $this->create_flexbook();
        $two = $this->create_flexbook();
        $learner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $contextone = \context_module::instance($one->cmid);
        $contexttwo = \context_module::instance($two->cmid);
        $store = reconciler_state::load();
        $store->set(reconciler_state::LAST_RUN, '1000');
        $entry = ['n' => 0, 'post' => false];
        $store->save_retry_list([
            "{$one->cmid}:{$learner->id}" => $entry,
            "{$one->cmid}:{$other->id}" => $entry,
            "{$two->cmid}:{$learner->id}" => $entry,
            "{$two->cmid}:{$other->id}" => $entry,
        ]);
        $keys = fn() => array_keys(reconciler_state::load()->retry_list());

        // Only the retry entries name the learner: no completion or log row does.
        $contexts = provider::get_contexts_for_userid((int) $learner->id)->get_contextids();
        sort($contexts);
        $expected = [(int) $contextone->id, (int) $contexttwo->id];
        sort($expected);
        $this->assertEquals($expected, $contexts);
        $userlist = new userlist($contextone, 'mod_flexbook');
        provider::get_users_in_context($userlist);
        $found = $userlist->get_userids();
        sort($found);
        $users = [(int) $learner->id, (int) $other->id];
        sort($users);
        $this->assertEquals($users, $found);

        provider::delete_data_for_user(new approved_contextlist($learner, 'mod_flexbook', [$contextone->id]));
        $this->assertSame(
            ["{$one->cmid}:{$other->id}", "{$two->cmid}:{$learner->id}", "{$two->cmid}:{$other->id}"],
            $keys(),
            'the learner\'s entry in the activity was kept, or another one went'
        );

        provider::delete_data_for_users(new approved_userlist($contexttwo, 'mod_flexbook', [(int) $other->id]));
        $this->assertSame(["{$one->cmid}:{$other->id}", "{$two->cmid}:{$learner->id}"], $keys());

        provider::delete_data_for_all_users_in_context($contextone);
        $this->assertSame(["{$two->cmid}:{$learner->id}"], $keys());
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN), 'an erasure reached a named row');
    }

    /**
     * Two activities with retry entries for two learners, and a named row beside them.
     *
     * @param \stdClass $one The first activity, with cmid.
     * @param \stdClass $two The second activity, with cmid.
     * @param int $learner One learner.
     * @param int $other Another learner.
     * @return void
     */
    private function seed_retry_entries(\stdClass $one, \stdClass $two, int $learner, int $other): void {
        $store = reconciler_state::load();
        $store->set(reconciler_state::LAST_RUN, '1000');
        $entry = ['n' => 0, 'post' => false];
        $store->save_retry_list([
            "{$one->cmid}:{$learner}" => $entry,
            "{$one->cmid}:{$other}" => $entry,
            "{$two->cmid}:{$learner}" => $entry,
            "{$two->cmid}:{$other}" => $entry,
        ]);
    }

    /**
     * The retry list's keys, in the order they were added.
     *
     * @return array
     */
    private function retry_keys(): array {
        return array_keys(reconciler_state::load()->retry_list());
    }

    /**
     * Deleting an activity drops its retry entries, and only its own.
     *
     * @return void
     */
    public function test_an_activity_deletion_drops_its_retry_entries(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursebinenable', 0, 'tool_recyclebin');
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $one = $generator->create_instance(['course' => $course->id]);
        $two = $generator->create_instance(['course' => $course->id]);
        $learner = (int) $this->getDataGenerator()->create_user()->id;
        $other = (int) $this->getDataGenerator()->create_user()->id;
        $this->seed_retry_entries($one, $two, $learner, $other);

        \core_courseformat\formatactions::cm($course->id)->delete((int) $one->cmid);
        $this->assertDebuggingNotCalled();

        $this->assertSame(["{$two->cmid}:{$learner}", "{$two->cmid}:{$other}"], $this->retry_keys());
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN), 'the deletion reached a named row');
    }

    /**
     * A course reset that resets completion drops the retry entries of its activities; one that keeps completion, and
     * another course's activities, keep theirs.
     *
     * @return void
     */
    public function test_a_completion_reset_drops_the_course_retry_entries(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/flexbook/lib.php');
        $this->resetAfterTest();
        $one = $this->create_flexbook();
        $two = $this->create_flexbook();
        $learner = (int) $this->getDataGenerator()->create_user()->id;
        $other = (int) $this->getDataGenerator()->create_user()->id;
        $this->seed_retry_entries($one, $two, $learner, $other);
        $all = $this->retry_keys();

        flexbook_reset_userdata((object) ['courseid' => $one->courseid, 'reset_completion' => 0, 'reset_gradebook_grades' => 0]);
        $this->assertSame($all, $this->retry_keys(), 'a reset that keeps completion dropped retry entries');

        flexbook_reset_userdata((object) ['courseid' => $one->courseid, 'reset_completion' => 1, 'reset_gradebook_grades' => 0]);
        $this->assertDebuggingNotCalled();
        $this->assertSame(["{$two->cmid}:{$learner}", "{$two->cmid}:{$other}"], $this->retry_keys());
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN), 'the reset reached a named row');
    }

    /**
     * Deleting an account drops its retry entries in every activity, and no one else's.
     *
     * @return void
     */
    public function test_a_user_deletion_drops_their_retry_entries(): void {
        $this->resetAfterTest();
        $one = $this->create_flexbook();
        $two = $this->create_flexbook();
        $learner = $this->getDataGenerator()->create_user();
        $other = (int) $this->getDataGenerator()->create_user()->id;
        $this->seed_retry_entries($one, $two, (int) $learner->id, $other);

        delete_user($learner);
        $this->assertDebuggingNotCalled();

        $this->assertSame(["{$one->cmid}:{$other}", "{$two->cmid}:{$other}"], $this->retry_keys());
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN), 'the deletion reached a named row');
    }

    /**
     * Forgetting learner 0, which the named rows carry, leaves them and every entry alone; a real learner's go.
     *
     * @return void
     */
    public function test_forgetting_a_user_keeps_the_named_rows(): void {
        $this->resetAfterTest();
        $store = reconciler_state::load();
        $store->set(reconciler_state::CURSOR, '{"t":0,"id":5}');
        $store->set(reconciler_state::LAST_RUN, '1000');
        $store->save_retry_list(['5:6' => ['n' => 0, 'post' => false]]);

        reconciler_state::forget_user(0);

        $this->assertSame('{"t":0,"id":5}', reconciler_state::read(reconciler_state::CURSOR));
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN));
        $this->assertSame(['5:6'], $this->retry_keys());

        reconciler_state::forget_user(6);
        $this->assertSame([], $this->retry_keys(), 'the control: the learner\'s entry went');
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN));
    }

    /**
     * Before a course is deleted, the retry entries of its activities go, while its course modules still name them;
     * another course's stay.
     *
     * @return void
     */
    public function test_a_course_deletion_drops_its_retry_entries(): void {
        $this->resetAfterTest();
        $one = $this->create_flexbook();
        $two = $this->create_flexbook();
        $learner = (int) $this->getDataGenerator()->create_user()->id;
        $other = (int) $this->getDataGenerator()->create_user()->id;
        $this->seed_retry_entries($one, $two, $learner, $other);

        \core\di::get(\core\hook\manager::class)->dispatch(
            new \core_course\hook\before_course_deleted(get_course($one->courseid))
        );
        $this->assertDebuggingNotCalled();

        $this->assertSame(["{$two->cmid}:{$learner}", "{$two->cmid}:{$other}"], $this->retry_keys());
        $this->assertSame('1000', reconciler_state::read(reconciler_state::LAST_RUN), 'the deletion reached a named row');
    }
}

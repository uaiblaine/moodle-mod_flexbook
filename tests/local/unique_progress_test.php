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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/upgradelib.php');
require_once($CFG->dirroot . '/mod/flexbook/db/upgrade.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/duplicate_progress.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/recording_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/throwing_lock_factory.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/unavailable_lock_factory.php');

use mod_flexbook\task\settle_merged_progress;
use mod_flexbook\tests\fixtures\duplicate_progress;
use mod_flexbook\tests\fixtures\throwing_lock_factory;
use mod_flexbook\tests\fixtures\unavailable_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;

/**
 * One progress row per learner and activity: the unique index, the upgrade that makes it and the one that removes the
 * nightly search for duplicates, and a create that loses.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_make_progress_unique')]
#[CoversFunction('flexbook_queue_owed_progress')]
#[CoversFunction('xmldb_flexbook_upgrade')]
#[CoversClass(settle_merged_progress::class)]
#[CoversClass(\mod_flexbook\completion_reconciler::class)]
#[CoversMethod(\mod_flexbook\util::class, 'get_or_create_progress')]
final class unique_progress_test extends \advanced_testcase {
    use duplicate_progress;

    /**
     * Reset, and act as admin.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Give the lock factory and the index back.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $CFG;
        unset($CFG->lock_factory);
        throwing_lock_factory::$failon = [];
        $this->forbid_duplicate_progress();
        $this->drop_nightly_schema();
        parent::tearDown();
    }

    /**
     * An activity graded out of 100 and completed at 100 %, with two interactions of 10 XP and a learner holding a row
     * for each: what two first requests left when nothing refused the second.
     *
     * @return \stdClass course, instance, cm, key (the row's cmid), student, rows
     */
    private function duplicated(): \stdClass {
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('mod_flexbook');
        $data = new \stdClass();
        $data->course = $generator->create_course(['enablecompletion' => 1]);
        $data->instance = $plugin->create_instance(
            ['course' => $data->course->id, 'grade' => 100, 'completionpercentage' => 100],
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $data->cm = get_coursemodule_from_instance('flexbook', $data->instance->id, 0, false, MUST_EXIST);
        $data->key = (int) $data->cm->id;
        $data->student = $generator->create_and_enrol($data->course, 'student');
        $data->rows = [];
        foreach ([5, 6] as $timestamp) {
            $item = (int) $plugin->create_item($data->instance, ['xp' => 10, 'timestamp' => $timestamp])->id;
            $data->rows[] = $this->insert_progress_row((object) [
                'cmid' => $data->key,
                'userid' => $data->student->id,
                'courseid' => $data->course->id,
                'timecreated' => 1700000000,
                'timecompleted' => 0,
                'xp' => 10,
                'completeditems' => json_encode([(string) $item]),
                'completionpercentage' => 50,
                'completiondetails' => json_encode([json_encode(['id' => $item, 'xp' => 10, 'hasDetails' => true])]),
            ]);
        }
        return $data;
    }

    /**
     * Whether the table's index on (cmid, userid) is unique; null when it has none.
     *
     * @return bool|null
     */
    private function pair_is_unique(): ?bool {
        global $DB;
        foreach ($DB->get_indexes('flexbook_completion') as $index) {
            if ($index['columns'] === ['cmid', 'userid']) {
                return (bool) $index['unique'];
            }
        }
        return null;
    }

    /**
     * Run the plugin's upgrade, from the version before the unique index unless told otherwise.
     *
     * @param int $from The version the site has.
     * @return void
     */
    private function upgrade(int $from = 2026121001): void {
        set_config('version', $from, 'mod_flexbook');
        ob_start();
        try {
            xmldb_flexbook_upgrade($from);
        } finally {
            ob_end_clean();
            // As core does when the upgrade ends; a merge extends its time limit, which marks the site as upgrading.
            unset_config('upgraderunning');
        }
    }

    /**
     * The table and the index of the nightly search, as a site at 2026122300 has them.
     *
     * @return void
     */
    private function create_nightly_schema(): void {
        global $DB;
        // Changing the schema commits MariaDB's transaction.
        $this->preventResetByRollback();
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('flexbook_reconcile');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('value', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('name', XMLDB_INDEX_UNIQUE, ['name']);
        $dbman->create_table($table);
        $dbman->add_index(new \xmldb_table('flexbook_completion'), $this->nightly_index());
    }

    /**
     * Drop what create_nightly_schema() made and a failed test left; for tearDown().
     *
     * @return void
     */
    private function drop_nightly_schema(): void {
        global $DB;
        $dbman = $DB->get_manager();
        if ($dbman->table_exists('flexbook_reconcile')) {
            $dbman->drop_table(new \xmldb_table('flexbook_reconcile'));
        }
        $table = new \xmldb_table('flexbook_completion');
        if ($dbman->index_exists($table, $this->nightly_index())) {
            $dbman->drop_index($table, $this->nightly_index());
        }
    }

    /**
     * The index the nightly search walked.
     *
     * @return \xmldb_index
     */
    private function nightly_index(): \xmldb_index {
        return new \xmldb_index('timecreatedid', XMLDB_INDEX_NOTUNIQUE, ['timecreated', 'id']);
    }

    /**
     * Where this plugin's tables differ from install.xml, a table of the plugin that it does not declare included.
     *
     * @return array Table name => differences, as core's schema check words them.
     */
    private function schema_differences(): array {
        global $CFG, $DB;
        $xmldb = new \xmldb_file($CFG->dirroot . '/mod/flexbook/db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        return array_filter(
            $DB->get_manager()->check_database_schema($xmldb->getStructure()),
            fn($table) => $table === 'flexbook' || str_starts_with($table, 'flexbook_'),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * A list in order, for a comparison that does not depend on it.
     *
     * @param array $values The values.
     * @return array
     */
    private function sorted(array $values): array {
        sort($values);
        return $values;
    }

    /**
     * The names of the plugin's settings that belonged to the nightly search.
     *
     * @return array
     */
    private function nightly_settings(): array {
        return array_values(array_filter(
            array_keys((array) get_config('mod_flexbook')),
            fn($name) => str_starts_with($name, 'reconcile')
        ));
    }

    /**
     * The learner's grade.
     *
     * @param \stdClass $data As duplicated() returns it.
     * @return float|null
     */
    private function grade(\stdClass $data): ?float {
        $grades = grade_get_grades($data->course->id, 'mod', 'flexbook', $data->instance->id, $data->student->id);
        $grade = $grades->items[0]->grades[$data->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * A new site has the unique index, and it refuses a learner's second row.
     *
     * @return void
     */
    public function test_a_new_site_allows_one_row_per_learner_and_activity(): void {
        global $CFG, $DB;
        $this->assertTrue($this->pair_is_unique());
        // The test site was built from install.xml before any edit of it, so the file is read as well.
        $xmldb = new \xmldb_file($CFG->dirroot . '/mod/flexbook/db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        $declared = $xmldb->getStructure()->getTable('flexbook_completion')->getIndex('cmiduserid');
        $this->assertTrue($declared->getUnique());
        $row = (object) ['cmid' => 4242, 'userid' => 4243, 'timecreated' => 1];
        $DB->insert_record('flexbook_completion', $row);
        $DB->insert_record('flexbook_completion', (object) (['userid' => 4244] + (array) $row));
        $this->expectException(\dml_write_exception::class);
        $DB->insert_record('flexbook_completion', $row);
    }

    /**
     * The upgrade merges the duplicates, makes the pair unique and leaves the grade and the completion to cron.
     *
     * @return void
     */
    public function test_the_upgrade_merges_the_duplicates_and_makes_the_pair_unique(): void {
        global $DB;
        $data = $this->duplicated();
        $bystander = $this->insert_progress_row((object) ['cmid' => $data->key, 'userid' => 4243, 'timecreated' => 1, 'xp' => 3]);
        $this->assertFalse($this->pair_is_unique(), 'the precondition: the index of a site before the upgrade');
        $sink = $this->redirectEvents();

        $this->upgrade();

        $this->assertTrue($this->pair_is_unique());
        $rows = $DB->get_records('flexbook_completion', ['cmid' => $data->key], 'id');
        $this->assertSame([$data->rows[0], $bystander], array_map('intval', array_keys($rows)));
        $this->assertCount(2, json_decode($rows[$data->rows[0]]->completeditems), 'both rows\' interactions are kept');
        $this->assertEquals(100, $rows[$data->rows[0]]->completionpercentage);
        $this->assertGreaterThanOrEqual(2026122300, (int) get_config('mod_flexbook', 'version'));
        $this->assertSame([], $sink->get_events(), 'an upgrade raises no events');
        $sink->close();
        $this->assertNull($this->grade($data), 'the control: nothing has graded the merged row yet');

        $this->run_all_adhoc_tasks();
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(settle_merged_progress::class));
        $this->assertEquals(100.0, $this->grade($data));
        $completion = new \completion_info(get_course($data->course->id));
        $cminfo = get_fast_modinfo($data->course->id)->get_cm($data->cm->id);
        $this->assertEquals(
            COMPLETION_COMPLETE,
            $completion->get_data($cminfo, false, $data->student->id)->completionstate
        );
    }

    /**
     * A site without duplicates gets the index and no task, also when an earlier attempt stopped with no index at all,
     * and running the step again changes nothing.
     *
     * @return void
     */
    public function test_the_step_can_run_again_from_any_point(): void {
        global $DB;
        $this->allow_duplicate_progress();
        $DB->get_manager()->drop_index(
            new \xmldb_table('flexbook_completion'),
            new \xmldb_index('cmiduserid', XMLDB_INDEX_NOTUNIQUE, ['cmid', 'userid'])
        );
        $this->assertNull($this->pair_is_unique());
        foreach (['from no index', 'again'] as $attempt) {
            $this->upgrade();
            $this->assertTrue($this->pair_is_unique(), $attempt);
        }
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(settle_merged_progress::class));
    }

    /**
     * A learner whose rows cannot be merged stops the upgrade with both rows and the old index in place.
     *
     * @return void
     */
    public function test_a_pair_that_cannot_be_merged_stops_the_upgrade_and_loses_nothing(): void {
        global $CFG, $DB;
        $data = $this->duplicated();
        $CFG->lock_factory = '\\' . unavailable_lock_factory::class;
        try {
            $this->upgrade();
            $this->fail('the upgrade went on over two rows');
        } catch (\moodle_exception $e) {
            $this->assertSame('duplicateprogress', $e->errorcode);
            $this->assertStringContainsString((string) $data->student->id, $e->getMessage());
            $this->assertStringContainsString(
                get_string('duplicateprogressbusy', 'mod_flexbook'),
                $e->getMessage(),
                'the reason is not named'
            );
        }
        $this->assertSame(2, $DB->count_records('flexbook_completion', ['cmid' => $data->key]));
        $this->assertFalse($this->pair_is_unique());

        unset($CFG->lock_factory);
        $this->upgrade();
        $this->assertSame(1, $DB->count_records('flexbook_completion', ['cmid' => $data->key]), 'the retry finishes');
        $this->assertTrue($this->pair_is_unique());
    }

    /**
     * The learners merged before the upgrade stopped at another keep their grade work queued: the next attempt no longer
     * sees them as duplicates.
     *
     * @return void
     */
    public function test_an_upgrade_that_stops_half_way_still_owes_every_learner(): void {
        global $CFG, $DB;
        $merged = $this->duplicated();
        $stuck = $this->duplicated();
        $CFG->lock_factory = '\\' . throwing_lock_factory::class;
        throwing_lock_factory::$failon = ["completion_{$stuck->key}_{$stuck->student->id}"];
        try {
            $this->upgrade();
            $this->fail('the upgrade went on over two rows');
        } catch (\moodle_exception $e) {
            $this->assertSame('duplicateprogress', $e->errorcode);
            $this->assertStringContainsString('lock failure for', $e->getMessage(), 'the reason is not named');
        }
        $this->assertSame(2, $DB->count_records('flexbook_completion', ['cmid' => $stuck->key]));

        unset($CFG->lock_factory);
        $this->upgrade();
        $this->run_all_adhoc_tasks();
        foreach ([$merged, $stuck] as $data) {
            $this->assertSame(1, $DB->count_records('flexbook_completion', ['cmid' => $data->key]));
            $this->assertEquals(100.0, $this->grade($data));
        }
    }

    /**
     * One learner whose grade cannot be written does not cost the next one theirs, and the task fails, so core runs it
     * again; a row nobody owns is passed over.
     *
     * @return void
     */
    public function test_the_task_tries_every_learner_and_then_fails(): void {
        global $DB;
        $broken = $this->duplicated();
        $sound = $this->duplicated();
        \mod_flexbook\completion_reconciler::merge_every_duplicate();
        unset_config('upgraderunning');
        $course = $DB->get_record('course', ['id' => $broken->course->id], '*', MUST_EXIST);
        $DB->delete_records('course', ['id' => $course->id]);
        $task = new settle_merged_progress();
        $task->set_custom_data(['pairs' => [
            [$sound->key, 0],
            [$broken->key, (int) $broken->student->id],
            [$sound->key, (int) $sound->student->id],
        ]]);
        $this->expectOutputRegex('/' . $broken->student->id . '/');
        try {
            $task->execute();
            $this->fail('the task reported success');
        } catch (\dml_missing_record_exception $e) {
            $this->assertEquals(100.0, $this->grade($sound));
        }
        $DB->import_record('course', $course);
        $task->execute();
        $this->assertEquals(100.0, $this->grade($broken), 'the run core repeats finishes the first');
    }

    /**
     * The upgrade from the version that made the pair unique removes the nightly search: its table, its index, its
     * settings and, through core, its scheduled task, customised by the site or not. Run again, it changes nothing.
     *
     * @return void
     */
    public function test_the_upgrade_removes_the_nightly_search(): void {
        global $DB;
        $this->assertSame([], $this->schema_differences(), 'the precondition: a new site matches install.xml');
        $this->create_nightly_schema();
        $this->assertSame(['flexbook_completion', 'flexbook_reconcile'], $this->sorted(array_keys($this->schema_differences())));
        $settings = ['reconcile_cursor', 'reconcile_lastfull', 'reconcile_lastrun', 'reconcile_retry', 'reconcilemaxwindows'];
        foreach ($settings as $name) {
            set_config($name, '7', 'mod_flexbook');
        }
        $this->assertSame($settings, $this->sorted($this->nightly_settings()));
        set_config('defaultbehavior', 'kept', 'mod_flexbook');
        $progress = $DB->insert_record('flexbook_completion', (object) ['cmid' => 4242, 'userid' => 4243, 'timecreated' => 1]);
        $DB->insert_record('task_scheduled', (object) [
            'component' => 'mod_flexbook',
            'classname' => '\mod_flexbook\task\reconcile_completion',
            'minute' => '5',
            'hour' => '3',
            'day' => '*',
            'month' => '*',
            'dayofweek' => '*',
            'customised' => 1,
        ]);
        $othertasks = $DB->count_records_select('task_scheduled', "component <> 'mod_flexbook'");

        foreach (['first', 'again'] as $attempt) {
            $this->upgrade(2026122300);
            // What core does for a plugin after its upgrade.
            \core\task\manager::reset_scheduled_tasks_for_component('mod_flexbook');

            $this->assertSame([], $this->schema_differences(), $attempt);
            $this->assertSame([], $this->nightly_settings(), $attempt);
            $this->assertSame(0, $DB->count_records('task_scheduled', ['component' => 'mod_flexbook']), $attempt);
            $this->assertEquals(2026122301, get_config('mod_flexbook', 'version'), $attempt);
        }
        $this->assertSame('kept', get_config('mod_flexbook', 'defaultbehavior'), 'the control: another setting stays');
        $this->assertSame($othertasks, $DB->count_records('task_scheduled'), 'the control: the tasks of others stay');
        $this->assertTrue($DB->record_exists('flexbook_completion', ['id' => $progress]));
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(settle_merged_progress::class), 'nothing was owed');
    }

    /**
     * A learner whose rows the nightly task merged without writing the grade is graded after the upgrade drops the list
     * that names them, wherever the site's version kept it.
     *
     * @return void
     */
    public function test_the_upgrade_does_what_the_retry_list_still_owed(): void {
        global $DB;
        $intable = $this->duplicated();
        $insettings = $this->duplicated();
        $this->merge_duplicates();
        // The work those merges queued is what the nightly task failed to do.
        $DB->delete_records('task_adhoc', ['component' => 'mod_flexbook']);
        $this->create_nightly_schema();
        $DB->insert_record('flexbook_reconcile', (object) ['name' => 'lastrun', 'value' => '1000']);
        $DB->insert_record('flexbook_reconcile', (object) [
            'name' => "retry:{$intable->key}:{$intable->student->id}",
            'cmid' => $intable->key,
            'userid' => $intable->student->id,
            'value' => json_encode(['n' => 1, 'post' => true]),
        ]);
        $list = ["{$insettings->key}:{$insettings->student->id}" => ['n' => 1, 'post' => true]];
        set_config('reconcile_retry', json_encode($list), 'mod_flexbook');

        $this->upgrade(2026122300);

        $this->assertNull($this->grade($intable), 'the control: the upgrade itself grades nobody');
        $this->assertNull($this->grade($insettings));
        $this->run_all_adhoc_tasks();
        $this->assertEquals(100.0, $this->grade($intable), 'the table\'s learner lost the grade owed');
        $this->assertEquals(100.0, $this->grade($insettings), 'the settings\' learner lost the grade owed');
    }

    /**
     * A site from before the plugin had any index on its progress rows ends with the schema of a new site, its duplicates
     * merged; the lookup index is there for the merge when the upgrade stops at it.
     *
     * @return void
     */
    public function test_a_site_from_before_the_indexes_reaches_the_schema_of_a_new_one(): void {
        global $CFG, $DB;
        $data = $this->duplicated();
        $DB->get_manager()->drop_index(
            new \xmldb_table('flexbook_completion'),
            new \xmldb_index('cmiduserid', XMLDB_INDEX_NOTUNIQUE, ['cmid', 'userid'])
        );
        set_config('reconcile_lastrun', '900', 'mod_flexbook');
        $this->assertNull($this->pair_is_unique(), 'the precondition: no index on the pair');
        $this->assertArrayHasKey('flexbook_completion', $this->schema_differences());

        $CFG->lock_factory = '\\' . unavailable_lock_factory::class;
        try {
            $this->upgrade(2026101301);
            $this->fail('the upgrade went on over two rows');
        } catch (\moodle_exception $e) {
            $this->assertSame('duplicateprogress', $e->errorcode);
        }
        $this->assertFalse($this->pair_is_unique(), 'the merge ran without the lookup index');

        unset($CFG->lock_factory);
        $this->upgrade(2026101301);
        $this->assertSame([], $this->schema_differences());
        $this->assertTrue($this->pair_is_unique());
        $this->assertSame([], $this->nightly_settings());
        $this->assertSame(1, $DB->count_records('flexbook_completion', ['cmid' => $data->key]));
        $this->assertEquals(2026122301, get_config('mod_flexbook', 'version'));
    }

    /**
     * Two requests that both found no row: the second insert is refused, and its request goes on with the first's row,
     * inside a transaction too.
     *
     * @return void
     */
    public function test_a_create_that_loses_answers_with_the_row_that_won(): void {
        global $DB;
        $create = new \ReflectionMethod(\mod_flexbook\util::class, 'create_progress');
        $winner = $create->invoke(null, 4242, 4243);
        $DB->set_field('flexbook_completion', 'xp', 7, ['id' => $winner->id]);

        $transaction = $DB->start_delegated_transaction();
        $loser = $create->invoke(null, 4242, 4243);
        $DB->set_field('flexbook_completion', 'lastviewed', 9, ['id' => $loser->id]);
        $transaction->allow_commit();

        $this->assertSame((int) $winner->id, (int) $loser->id);
        $this->assertEquals(7, $loser->xp, 'the stored row, not an empty one with its id');
        $rows = $DB->get_records('flexbook_completion', ['cmid' => 4242, 'userid' => 4243]);
        $this->assertCount(1, $rows);
        $this->assertEquals(9, reset($rows)->lastviewed, 'the transaction went on after the refusal');
    }
}

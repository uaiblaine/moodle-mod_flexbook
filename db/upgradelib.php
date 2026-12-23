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

/**
 * Helpers for the upgrade steps of mod_flexbook.
 *
 * @package    mod_flexbook
 * @category   upgrade
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Make (cmid, userid) unique on flexbook_completion: one progress row per learner and activity.
 *
 * The rows two requests once made for one learner are merged first. What follows a merge (the grade, the outcomes,
 * activity completion and its events) is left to an ad hoc task, since an upgrade raises no events.
 *
 * The non-unique index on the same columns has to go before the unique one is added: index_exists() compares columns
 * and not uniqueness, so add_index() would refuse. Safe to run again after a failure at any point.
 *
 * @return int How many learners' rows were merged.
 */
function flexbook_make_progress_unique(): int {
    global $DB;

    foreach ($DB->get_indexes('flexbook_completion') as $index) {
        if ($index['unique'] && $index['columns'] === ['cmid', 'userid']) {
            return 0;
        }
    }

    $merged = \mod_flexbook\completion_reconciler::merge_every_duplicate();

    $dbman = $DB->get_manager();
    $table = new xmldb_table('flexbook_completion');
    $index = new xmldb_index('cmiduserid', XMLDB_INDEX_UNIQUE, ['cmid', 'userid']);
    if ($dbman->index_exists($table, $index)) {
        $dbman->drop_index($table, $index);
    }
    $dbman->add_index($table, $index);

    return count($merged);
}

/**
 * Queue what follows a merge for the learners the nightly merge had left on its retry list, before the list is dropped.
 *
 * A learner whose rows it merged but whose grade or completion it could not write has one row like anybody else, so the
 * list is the only record that the work is owed. Doing it for a learner who is owed nothing is harmless.
 *
 * @return void
 */
function flexbook_queue_owed_progress(): void {
    global $DB;

    $pairs = [];
    if ($DB->get_manager()->table_exists('flexbook_reconcile')) {
        // The rows that name no learner are the walk's own state.
        foreach ($DB->get_records_select('flexbook_reconcile', 'userid > 0', null, 'id', 'id, cmid, userid') as $row) {
            $pairs[] = [(int) $row->cmid, (int) $row->userid];
        }
    }
    // A site from before 2026112008 has the list as JSON in the plugin's configuration, keyed "cmid:userid".
    $legacy = json_decode((string) get_config('mod_flexbook', 'reconcile_retry'), true);
    foreach (array_keys(is_array($legacy) ? $legacy : []) as $key) {
        [$cmid, $userid] = array_map('intval', explode(':', (string) $key) + [1 => 0]);
        $pairs[] = [$cmid, $userid];
    }
    \mod_flexbook\task\settle_merged_progress::queue($pairs);
}

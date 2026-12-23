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
 * The rows two requests once made for one learner are merged first, by the merge the reconciler runs. What follows a
 * merge (the grade, the outcomes, activity completion and its events) is left to an ad hoc task, since an upgrade
 * raises no events.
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

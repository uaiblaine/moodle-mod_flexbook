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
 * Upgrade steps for Flexbook
 *
 * Documentation: {@link https://moodledev.io/docs/guides/upgrade}
 *
 * @package    mod_flexbook
 * @category   upgrade
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute the plugin upgrade steps from the given old version.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool True if successful.
 */
function xmldb_flexbook_upgrade($oldversion) {
    global $DB, $OUTPUT;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026042000) {
        // Define field details to be added to flexbook_completion.
        $table = new xmldb_table('flexbook_completion');
        $field = new xmldb_field('details', XMLDB_TYPE_TEXT, null, null, null, null, null, 'lastviewed');

        // Conditionally launch add field details.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Flexbook savepoint reached.
        upgrade_mod_savepoint(true, 2026042000, 'flexbook');
    }

    if ($oldversion < 2026062404) {
        upgrade_mod_savepoint(true, 2026062404, 'flexbook');
    }

    if ($oldversion < 2026062405) {
        // Content types catalog uses mod_interactivevideo_get_plugins_catalog with target param.
        upgrade_mod_savepoint(true, 2026062405, 'flexbook');
    }

    if ($oldversion < 2026090201) {
        // Scale was offered in modgrade but never created a grade item; normalise legacy values.
        $DB->execute('UPDATE {flexbook} SET grade = 0 WHERE grade < 0');

        upgrade_mod_savepoint(true, 2026090201, 'flexbook');
    }

    if ($oldversion < 2026090500) {
        /* Re-run of the 2026090201 normalisation above. This fork's own releases numbered
           2026081403..2026090300, all of which sit ABOVE that savepoint, so a site upgrading from
           this fork's 1.2.3 skipped it entirely. The statement is idempotent, so a site that came
           through upstream and already ran it is unaffected. */
        $DB->execute('UPDATE {flexbook} SET grade = 0 WHERE grade < 0');

        upgrade_mod_savepoint(true, 2026090500, 'flexbook');
    }

    if ($oldversion < 2026101400) {
        // The scheduled reconciler walks the rows created since its last run by (timecreated, id).
        $table = new xmldb_table('flexbook_completion');
        $index = new xmldb_index('timecreatedid', XMLDB_INDEX_NOTUNIQUE, ['timecreated', 'id']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_mod_savepoint(true, 2026101400, 'flexbook');
    }

    if ($oldversion < 2026101401) {
        // Every learner lookup, the reconciler's probe included, filters on (cmid, userid).
        $table = new xmldb_table('flexbook_completion');
        $pairindex = new xmldb_index('cmiduserid', XMLDB_INDEX_NOTUNIQUE, ['cmid', 'userid']);
        if (!$dbman->index_exists($table, $pairindex)) {
            $dbman->add_index($table, $pairindex);
        }

        upgrade_mod_savepoint(true, 2026101401, 'flexbook');
    }

    if ($oldversion < 2026112008) {
        // The reconciler's cursor, watermarks and retry list move out of plugin config, where each write invalidated
        // the config cache on every node, into a table of their own. A site upgraded mid-period resumes it there.
        $table = new xmldb_table('flexbook_reconcile');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('value', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('name', XMLDB_INDEX_UNIQUE, ['name']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        \mod_flexbook\local\reconciler_state::migrate_from_config();

        upgrade_mod_savepoint(true, 2026112008, 'flexbook');
    }

    if ($oldversion < 2026112700) {
        // Deleting a course left its settings and interaction defaults behind; remove those of courses already gone.
        \mod_flexbook\local\course_configuration::delete_orphaned();

        upgrade_mod_savepoint(true, 2026112700, 'flexbook');
    }

    if ($oldversion < 2026122300) {
        // One progress row per learner and activity, held by the database rather than by the lock alone.
        require_once(__DIR__ . '/upgradelib.php');
        flexbook_make_progress_unique();

        upgrade_mod_savepoint(true, 2026122300, 'flexbook');
    }

    // Enforcement is otherwise silent: an unactivated content type simply stops appearing.
    // Say so while the administrator is looking at the upgrade output.
    flexbook_report_unactivated_contenttypes($OUTPUT);

    return true;
}

/**
 * Print a warning naming content types that are installed but cannot be used.
 *
 * Shared by install and upgrade. Prints nothing when every installed paid content type is
 * activated, so it does not become noise on a healthy site.
 *
 * @param \renderer_base $output The page renderer.
 * @return void
 */
function flexbook_report_unactivated_contenttypes($output) {
    // Interactive video is a hard dependency, but the class can still be absent when the
    // dependency has not been installed, e.g. a plugin-only CI install. Fail quietly there.
    if (!class_exists('\mod_interactivevideo\local\activation_notice')) {
        return;
    }

    $message = \mod_interactivevideo\local\activation_notice::message(
        \mod_interactivevideo\local\activation_notice::MODULE_FLEXBOOK
    );

    if ($message === null) {
        return;
    }

    echo $output->notification(
        $message,
        \core\output\notification::NOTIFY_WARNING,
        false,
        get_string('activationnoticetitle', 'mod_interactivevideo'),
        'i/warning'
    );
}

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
 * External functions and service declaration for Flexbook
 *
 * Documentation: {@link https://moodledev.io/docs/apis/subsystems/external/description}
 *
 * @package    mod_flexbook
 * @category   webservice
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_flexbook_duplicate' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'duplicate',
        'description' => 'Duplicate a flexbook item',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_delete' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'delete',
        'description' => 'Delete a flexbook item',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_update_sequence' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'update_sequence',
        'description' => 'Update the sequence of a flexbook item',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_quickedit' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'quick_edit',
        'description' => 'Quick edit a flexbook item',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_save_progress' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'save_progress',
        'description' => 'Save progress of a flexbook completion',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_save_interaction_data' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'save_interaction_data',
        'description' => 'Save lightweight interaction data (timespent, views, lastviewed)',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_get_cover' => [
        'classname' => 'mod_flexbook\external\get_cover',
        'description' => 'Get the cover of a start-screen-only flexbook for the current user',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/flexbook:view',
    ],
    'mod_flexbook_get_report_data' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'get_report_data',
        'description' => 'Get report data for a flexbook instance',
        'type' => 'read',
        'ajax' => true,
        /* It writes nothing, session included, so a report that takes long to build holds no lock that the
           teacher's other tabs wait behind. */
        'readonlysession' => true,
    ],
    'mod_flexbook_get_report_page' => [
        'classname' => mod_flexbook\external\get_report_page::class,
        'description' => 'One page of a flexbook report, for its server-side table',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/flexbook:viewreport',
        /* It writes nothing, session included, so a teacher paging a large report holds no lock that their
           other tabs wait behind. Not offered to any service: the report page is the only caller. */
        'readonlysession' => true,
    ],
    'mod_flexbook_get_report_export_chunk' => [
        'classname' => mod_flexbook\external\get_report_export_chunk::class,
        'description' => 'One chunk of a flexbook report export that the browser tab builds itself',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/flexbook:viewreport',
        /* A large export is one call per 5,000 learners while the teacher waits, so none of them may hold the
           lock their other tabs need. It writes nothing, and execute() closes the session for sites without
           read-only sessions. Not offered to any service: the report page is the only caller. */
        'readonlysession' => true,
    ],
    'mod_flexbook_delete_progress' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'delete_progress',
        'description' => 'Delete flexbook completion records',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_delete_completion_data' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'delete_completion_data',
        'description' => 'Delete completion data for a specific item',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_override_completion_xp' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'override_completion_xp',
        'description' => 'Override the earned XP of a completed interaction',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_get_logs' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'get_logs',
        'description' => 'Get logs for multiple users',
        'type' => 'read',
        'ajax' => true,
    ],
    'mod_flexbook_save_log' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'save_log',
        'description' => 'Save interaction log',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_upload_recording' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'upload_recording',
        'description' => 'Store a recording from H5P content as a file of the learner\'s log',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_delete_own_completion_data' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'delete_own_completion_data',
        'description' => 'Delete own completion data for a specific item',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_create_interaction' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'create_interaction',
        'description' => 'Create a new flexbook interaction instance',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_upload_file' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'upload_file',
        'description' => 'Upload a file to the user draft area',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_import_items' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'import_items',
        'description' => 'Import interactions into a flexbook instance (clipboard paste)',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_import_pack' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'import_pack',
        'description' => 'Import interactions from an uploaded .fbz pack',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_download_items' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'download_items',
        'description' => 'Export selected interactions as a downloadable .fbz file',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_save_defaults' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'save_defaults',
        'description' => 'Save interaction-type course defaults',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_flexbook_delete_default' => [
        'classname' => 'mod_flexbook\external\actions',
        'methodname' => 'delete_default',
        'description' => 'Delete an interaction-type course default',
        'type' => 'write',
        'ajax' => true,
    ],
];

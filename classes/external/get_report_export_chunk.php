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
 * Class implementing WS mod_flexbook_get_report_export_chunk
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_flexbook\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use mod_flexbook\local\report_descriptor;
use mod_flexbook\util;
use mod_interactivevideo\external\get_report_export_chunk as shared_chunk;

/**
 * One chunk of a flexbook report export that the browser tab builds itself.
 *
 * Above mod_interactivevideo's reportexportsyncmax the report page builds its export in the tab, one call
 * of this service per chunk (mod_interactivevideo/report_tab_export). The authorisation is this module's
 * own, from the course module id; the chunk, its columns and its returns are {@see shared_chunk}'s with
 * this module's {@see report_descriptor}.
 *
 * It writes nothing, so it is declared readonlysession, and it closes the session itself once the caller
 * is authorised: a teacher waiting on a large export keeps working in their other tabs either way.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_report_export_chunk extends external_api {
    /**
     * Describes the parameters for mod_flexbook_get_report_export_chunk
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return shared_chunk::parameters('cmid', 'The flexbook course module id, not the instance id');
    }

    /**
     * Read one chunk of the export.
     *
     * @param int $cmid The flexbook course module id.
     * @param int $groupid The group, 0 for all participants.
     * @param int $cursor The last user id of the previous chunk, 0 for the first chunk.
     * @param int $chunksize Rows in the chunk.
     * @return array
     * @throws \invalid_parameter_exception On a chunk size below 1 or a negative cursor.
     * @throws \required_capability_exception Without mod/flexbook:viewreport.
     * @throws \moodle_exception When the group is not one the caller may read here.
     */
    public static function execute(
        $cmid,
        $groupid = 0,
        $cursor = 0,
        $chunksize = \mod_interactivevideo\local\report_export::CHUNK_SIZE
    ) {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'cursor' => $cursor,
            'chunksize' => $chunksize,
        ]);
        shared_chunk::require_window($params);

        // The course module decides the context; the group is only a request until the helper resolves it.
        [$cm, $context] = util::resolve_cm_context($params['cmid']);
        self::validate_context($context);
        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:viewreport');
        $groupid = util::resolve_report_group($cm, $context, (int) $params['groupid']);

        /* Everything that reads the session is above. This call must therefore never be batched with a writer
           in one core/ajax request. */
        \core\session\manager::write_close();

        return shared_chunk::respond($cm, $context, $groupid, $params, report_descriptor::get());
    }

    /**
     * Describes the return value for mod_flexbook_get_report_export_chunk
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return shared_chunk::execute_returns();
    }
}

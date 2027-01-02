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
 * Class implementing WS mod_flexbook_get_report_page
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
use mod_interactivevideo\external\get_report_page as shared_page;

/**
 * One page of a flexbook's report, for the report table in server-side mode.
 *
 * The report table pages on the server above mod_interactivevideo's reportmaxlearners, as that module's
 * does, and this service answers each draw. The authorisation is this module's own: the activity comes
 * from the course module id, the capability is mod/flexbook:viewreport and the group goes through
 * resolve_report_group(). Everything after that, the parameters, the rows and the returns, is
 * {@see shared_page}'s with this module's {@see report_descriptor}, which keys the completion rows by
 * the course module id.
 *
 * It writes nothing, so it is declared readonlysession, and it closes the session itself once the caller
 * is authorised, because the declaration only takes effect on a site with read-only sessions.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_report_page extends external_api {
    /**
     * Describes the parameters for mod_flexbook_get_report_page
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return shared_page::parameters('The flexbook course module id, not the instance id');
    }

    /**
     * Read one page of the report.
     *
     * @param int $cmid The flexbook course module id.
     * @param int $groupid The group, 0 for all participants.
     * @param int $draw The DataTables draw counter.
     * @param int $start The offset of the first row.
     * @param int $length Rows on the page.
     * @param string $ordercolumn The sort name.
     * @param string $orderdir asc or desc.
     * @param string $search The global search.
     * @param array $filters The filters.
     * @param bool $withaggregates Whether to add the footer's figures.
     * @param bool $withoptions Whether to add the select filters' options.
     * @return array
     * @throws \invalid_parameter_exception On a length below 1, a negative start, or a value too long.
     * @throws \required_capability_exception Without mod/flexbook:viewreport.
     * @throws \moodle_exception When the group is not one the caller may read here.
     */
    public static function execute(
        $cmid,
        $groupid = 0,
        $draw = 0,
        $start = 0,
        $length = 25,
        $ordercolumn = '',
        $orderdir = 'asc',
        $search = '',
        $filters = [],
        $withaggregates = false,
        $withoptions = false
    ) {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'draw' => $draw,
            'start' => $start,
            'length' => $length,
            'ordercolumn' => $ordercolumn,
            'orderdir' => $orderdir,
            'search' => $search,
            'filters' => $filters,
            'withaggregates' => $withaggregates,
            'withoptions' => $withoptions,
        ]);
        shared_page::require_window($params);

        // The course module decides the context; the group is only a request until the helper resolves it.
        [$cm, $context] = util::resolve_cm_context($params['cmid']);
        self::validate_context($context);
        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:viewreport');
        $groupid = util::resolve_report_group($cm, $context, (int) $params['groupid']);

        /* Everything that reads the session is above. This call must therefore never be batched with a writer
           in one core/ajax request. */
        \core\session\manager::write_close();

        return shared_page::respond($cm, $context, $groupid, $params, report_descriptor::get());
    }

    /**
     * Describe the return structure for mod_flexbook_get_report_page
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return shared_page::execute_returns();
    }
}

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
 * This module's facts for the report classes it shares with mod_interactivevideo.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_flexbook\local;

use mod_interactivevideo\local\report_field_visibility;
use mod_interactivevideo\local\report_module;
use mod_interactivevideo\local\report_page;
use mod_interactivevideo\local\report_rows;

/**
 * The descriptor mod_flexbook hands the shared report classes (report_page, report_rows, report_export).
 *
 * Every id here is the course module id, the inverse of mod_interactivevideo: flexbook_completion.cmid
 * holds course_modules.id, and this module's report services take that id and resolve it through
 * {@see \mod_flexbook\util::resolve_cm_context()}. Outcome grade items stay keyed by the instance id,
 * which the shared classes read from $cm->instance themselves.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_descriptor {
    /**
     * The descriptor.
     *
     * @return report_module
     */
    public static function get(): report_module {
        return new report_module(
            'flexbook',
            'flexbook_completion',
            report_module::KEY_COURSEMODULE,
            report_module::KEY_COURSEMODULE,
            '\\mod_flexbook\\util',
            'mod_flexbook_get_report_page',
            'mod_flexbook_get_report_export_chunk',
            'cmid',
            '/mod/flexbook/report_export.php'
        );
    }

    /**
     * The columns the server-side table may sort by for the current viewer.
     *
     * Only the report fields the viewer may see ({@see report_field_visibility}), so the list report.php
     * hands the page names no column the header and the rows leave out. The page service sorts by the same
     * set ({@see \mod_interactivevideo\local\report_page::sortable()}).
     *
     * @param \context $context The report's context.
     * @return array Column names.
     */
    public static function sortable_columns(\context $context): array {
        return array_keys(report_page::sort_expressions(
            report_field_visibility::filter(report_rows::report_fields(self::get()), $context)
        ));
    }
}

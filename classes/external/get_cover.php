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
 * Class implementing WS mod_flexbook_get_cover
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_flexbook\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_flexbook\local\cover;
use mod_flexbook\util;

/**
 * The cover of a start-screen-only flexbook for the current user, which the page redraws when its popup closes.
 *
 * The activity comes from the course module id and the capability is checked in its own context. The posted
 * contextid authorises nothing: it is accepted because the page sends it, and a value that is not the course
 * module's own context is refused rather than ignored. Guests are refused, because nothing a guest does in the
 * book is stored, so there is nothing newer to draw; the page keeps the cover it loaded with.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_cover extends external_api {
    /**
     * Describes the parameters for mod_flexbook_get_cover
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The flexbook course module id, not the instance id'),
            'contextid' => new external_value(
                PARAM_INT,
                'The module context id; it must be the course module\'s own and decides nothing',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Render the cover as the current user sees it now.
     *
     * @param int $cmid The flexbook course module id.
     * @param int $contextid The module context id, or 0.
     * @return array The overall completion flag and the cover's HTML.
     * @throws \require_login_exception When the caller cannot enter the activity.
     * @throws \required_capability_exception Without mod/flexbook:view.
     * @throws \moodle_exception For a guest, or a contextid that is not the course module's.
     */
    public static function execute($cmid, $contextid = 0): array {
        global $OUTPUT, $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'contextid' => $contextid,
        ]);

        [$cm, $context] = util::resolve_cm_context($params['cmid']);
        self::validate_context($context);
        if (isguestuser()) {
            throw new \moodle_exception('guestsarenotallowed', 'error');
        }
        require_capability('mod/flexbook:view', $context);
        if ($params['contextid'] && (int) $params['contextid'] !== (int) $context->id) {
            throw new \moodle_exception('invalidcoursemodule', 'error');
        }

        $cminfo = get_fast_modinfo($cm->course)->get_cm($cm->id);
        $data = cover::export($cminfo, (int) $USER->id);
        return [
            'overallcompletion' => (bool) $data['overallcompletion'],
            'html' => $OUTPUT->render_from_template('mod_flexbook/cover', ['standalone' => true] + $data),
        ];
    }

    /**
     * Describe the return structure for mod_flexbook_get_cover
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'overallcompletion' => new external_value(PARAM_BOOL, 'Whether the activity is complete'),
            'html' => new external_value(PARAM_RAW, 'The cover, rendered on the server from mod_flexbook/cover'),
        ]);
    }
}

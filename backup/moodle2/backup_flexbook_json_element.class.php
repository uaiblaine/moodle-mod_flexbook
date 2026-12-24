<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * A column that holds JSON, written to the backup with its slashes as they read.
 *
 * The encoders of site links look for an address as it is written, and json_encode() escapes the slashes of one: a link
 * in the instructions of a page would keep leading to the original course.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_flexbook_json_element extends backup_final_element {
    /**
     * Take the stored JSON, unescaping its slashes. JSON means the same either way.
     *
     * @param string|null $value The column's value.
     * @return void
     */
    public function set_value($value) {
        if ($value !== null) {
            // Backslashes escape in pairs: only one left over belongs to the slash.
            $value = preg_replace('~(?<!\\\\)((?:\\\\\\\\)*)\\\\/~', '$1/', $value) ?? $value;
        }
        parent::set_value($value);
    }
}

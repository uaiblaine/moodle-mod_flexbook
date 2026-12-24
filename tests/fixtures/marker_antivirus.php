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

namespace antivirus_fbmarker;

/**
 * An antivirus that finds a threat in whatever holds its marker, in a file and in a string alike.
 *
 * Core's testable antivirus decides from the file name, which a recording has none of.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scanner extends \core\antivirus\scanner {
    /** @var string What it takes for a virus. */
    public const MARKER = 'FLEXBOOK-TEST-VIRUS';

    /**
     * Always configured, so the manager runs it.
     *
     * @return bool
     */
    public function is_configured() {
        return true;
    }

    /**
     * Scan a file; core's scan_data() comes here too, with a temporary one.
     *
     * @param string $file The path.
     * @param string $filename The uploader's name for it.
     * @return int
     */
    public function scan_file($file, $filename) {
        return str_contains(file_get_contents($file), self::MARKER) ? self::SCAN_RESULT_FOUND : self::SCAN_RESULT_OK;
    }
}

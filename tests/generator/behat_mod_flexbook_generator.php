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

// NOTE: no MOODLE_INTERNAL check here. Behat includes the generator classes before config.php has
// been loaded, so a bare die() would take the whole Behat process down silently, for every plugin
// on the site, with exit code 0.

/**
 * Behat data generator for mod_flexbook
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_flexbook_generator extends behat_generator_base {
    /**
     * The entities a feature file may declare.
     *
     * Interactions are keyed by the activity's name, and only by that. The underlying row needs
     * both a course module id and an instance id in columns whose names invite mixing them up, so
     * the generator derives both from one lookup rather than exposing either to a feature file.
     *
     * @return array The entity definitions.
     */
    protected function get_creatable_entities(): array {
        return [
            'interactions' => [
                'singular' => 'interaction',
                'datagenerator' => 'interaction',
                'required' => ['flexbook', 'title'],
                'switchids' => ['flexbook' => 'flexbookid'],
            ],
        ];
    }

    /**
     * Look up a Flexbook instance id from the activity name used in the feature file.
     *
     * @param string $flexbookname The activity name, for example 'Test flexbook'.
     * @return int The {flexbook} instance id.
     */
    protected function get_flexbook_id(string $flexbookname): int {
        $cm = $this->get_cm_by_activity_name('flexbook', $flexbookname);

        return (int) $cm->instance;
    }
}

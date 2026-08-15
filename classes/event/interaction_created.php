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

namespace mod_flexbook\event;

/**
 * Fired when an interaction is added to a Flexbook.
 *
 * Covers both ways one appears: created from the editor, and copied in by duplicate, paste or pack
 * import. The copy flows also carry the source interaction's files into the destination context, so
 * when there is a source the log records where the content came from as well as what was made.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class interaction_created extends \core\event\base {
    /**
     * Init method.
     *
     * @return void
     */
    protected function init() {
        $this->data['objecttable'] = 'flexbook_items';
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Return localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_interaction_created', 'mod_flexbook');
    }

    /**
     * Returns a description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $where = "in the Flexbook with course module id '$this->contextinstanceid'";
        if (empty($this->other['sourceitemid'])) {
            return "The user with id '$this->userid' created the interaction with id '$this->objectid' "
                . "of type '" . ($this->other['type'] ?? '') . "' $where.";
        }

        return "The user with id '$this->userid' copied the interaction with id '"
            . $this->other['sourceitemid'] . "', creating the interaction with id '$this->objectid' $where.";
    }

    /**
     * Get URL related to the action.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/flexbook/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Custom validation.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        /* type is what every path knows and what the description falls back to; sourceitemid is
           present only on the copy flows, and its absence is meaningful rather than an omission. */
        if (!isset($this->other['type'])) {
            throw new \coding_exception('The \'type\' value must be set in other.');
        }
    }

    /**
     * Map the object id for backup and restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'flexbook_items', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Map the other values for backup and restore.
     *
     * @return array
     */
    public static function get_other_mapping() {
        // Only id-bearing keys belong here: a key listed in this map has its value REPLACED on
        // restore, so declaring the interaction type would store -31337 in place of 'richtext'.
        return ['sourceitemid' => ['db' => 'flexbook_items', 'restore' => 'annotationitems']];
    }
}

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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/flexbook/backup/moodle2/backup_flexbook_json_element.class.php');
require_once($CFG->dirroot . '/mod/flexbook/backup/moodle2/backup_flexbook_stepslib.php');
require_once($CFG->dirroot . '/mod/flexbook/backup/moodle2/backup_flexbook_course_settings.php');

/**
 * Provides the steps to perform one complete backup of the Flexbook instance
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_flexbook_activity_task extends backup_activity_task {
    /**
     * No specific settings for this activity
     */
    protected function define_my_settings() {
    }

    /**
     * Defines a backup step to store the instance data in the flexbook.xml file
     */
    protected function define_my_steps() {
        $this->add_step(new backup_flexbook_activity_structure_step('flexbook_structure', 'flexbook.xml'));

        // The course settings belong to the course, so only a course backup carries them.
        if ($this->plan->get_type() !== backup::TYPE_1COURSE) {
            return;
        }

        /* A deselected activity still has its plan built, so without this it would claim the slot
           below and drop the settings from a backup that holds other Flexbooks. */
        if (!$this->get_setting_value('included')) {
            return;
        }

        /* Once per backup, not once per process: cron runs many adhoc backups in one PHP process,
           and a plain flag gave the settings to the first course and silently to no course after
           it. Keyed by the backup, as restore_step::apply_date_offset() keys its own memo. */
        static $emitted = [];
        $backupid = $this->get_backupid();
        if (!empty($emitted[$backupid])) {
            return;
        }
        $this->add_step(new backup_flexbook_course_settings(
            'flexbooksettings_structure',
            'flexbook_settings.xml'
        ));
        $emitted[$backupid] = true;
    }

    /**
     * Encodes URLs to the index.php and view.php scripts
     *
     * @param string $content some HTML text that eventually contains URLs to the activity instance scripts
     * @return string the content with the URLs encoded
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, "/");

        // Link to the list of flexbooks.
        $search = "/(" . $base . "\/mod\/flexbook\/index.php\?id\=)([0-9]+)/";
        $content = preg_replace($search, '$@FLEXBOOKINDEX*$2@$', $content);

        // Link to flexbook view by moduleid.
        $search = "/(" . $base . "\/mod\/flexbook\/view.php\?id\=)([0-9]+)/";
        $content = preg_replace($search, '$@FLEXBOOKVIEWBYID*$2@$', $content);

        return $content;
    }
}

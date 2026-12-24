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
 * Restore step for Flexbook course-level settings and interaction defaults.
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_flexbook_course_settings extends restore_activity_structure_step {
    /** @var bool Whether the one course-settings row of this restore has been processed. */
    private $settingdone = false;

    /** @var bool Whether this restore wrote the settings row of the course. */
    private $settingswritten = false;

    /** @var array The content types whose defaults this restore has already processed. */
    private $defaultsdone = [];

    /** @var bool|null Whether the restoring user may write the course's settings; null until first asked. */
    private $maywrite = null;

    /**
     * Whether the user running this restore may write the destination course's settings and defaults.
     *
     * The same capability the settings form and the defaults service ask for, checked for the restore's
     * own user ($this->task->get_userid()), not $USER: an adhoc restore runs as nobody in particular. A
     * site administrator passes without holding the capability by role, so a whole-course restore by an
     * administrator still brings the settings along; so does one by a user who holds `:manage` in the
     * destination course, which a restore into a new course gives the restoring user through the creator
     * role. Anyone else restores the activity alone.
     *
     * @return bool
     */
    private function user_may_write_settings(): bool {
        if ($this->maywrite === null) {
            $this->maywrite = has_capability(
                'mod/flexbook:manage',
                \context_course::instance($this->get_courseid()),
                (int) $this->task->get_userid()
            );
        }
        return $this->maywrite;
    }

    /**
     * Structure step to restore Flexbook course settings and defaults.
     *
     * @return array
     */
    protected function define_structure() {
        global $DB;
        $paths = [];
        $restoreid = $this->get_restoreid();
        $type = $DB->get_field('backup_controllers', 'type', ['backupid' => $restoreid]);
        if ($type !== 'course') {
            return $this->prepare_activity_structure($paths);
        }

        $paths[] = new restore_path_element(
            'flexbooksetting',
            '/activity/flexbook_container/flexbooksetting'
        );

        $paths[] = new restore_path_element(
            'defaultinfos',
            '/activity/flexbook_container/defaultinfos/defaultinfo'
        );

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process a Flexbook course settings restore.
     *
     * @param array $data
     * @return void
     */
    protected function process_flexbooksetting($data) {
        // Per step object, which is per restore; a function static outlived the controller.
        if (empty($data) || $this->settingdone || !$this->user_may_write_settings()) {
            return;
        }
        $this->settingdone = true;

        if ($data['courseid'] == $this->get_courseid()) {
            return;
        }

        if ($this->get_mappingid('flexbooksetting', $data['courseid'])) {
            return;
        }

        global $DB;
        if ($DB->record_exists('flexbook_settings', ['courseid' => $this->get_courseid()])) {
            return;
        }

        $data = (object) $data;
        $oldrowid = $data->id;
        $oldid = $data->courseid;
        $data->courseid = $this->get_courseid();
        $data->timecreated = time();
        $data->timemodified = time();
        // The row's own mapping, which the link decoder joins on; the one below is keyed by course and only a guard.
        $this->set_mapping('flexbooksettingrow', $oldrowid, $DB->insert_record('flexbook_settings', $data));
        $this->set_mapping('flexbooksetting', $oldid, $data->courseid);
        $this->settingswritten = true;
    }

    /**
     * Process interaction defaults.
     *
     * @param array $data
     * @return void
     */
    protected function process_defaultinfos($data) {
        if (empty($data) || !$this->user_may_write_settings()) {
            return;
        }

        if ($data['courseid'] == $this->get_courseid()) {
            return;
        }

        if (in_array($data['type'], $this->defaultsdone)) {
            return;
        }
        $this->defaultsdone[] = $data['type'];

        global $DB;
        if (
            $DB->record_exists('flexbook_defaults', [
                'courseid' => $this->get_courseid(),
                'type' => $data['type'],
            ])
        ) {
            return;
        }

        $data = (object) $data;
        $oldrowid = $data->id;
        $data->courseid = $this->get_courseid();
        $data->timecreated = time();
        $data->timemodified = time();
        $this->set_mapping('flexbookdefaultrow', $oldrowid, $DB->insert_record('flexbook_defaults', $data));
    }

    /**
     * Bring the files of the settings along, only when this restore wrote the settings they belong to.
     *
     * @return void
     */
    protected function after_execute() {
        if ($this->settingswritten) {
            $oldcontextid = $this->task->get_info()->original_course_contextid;
            $this->add_related_files('mod_flexbook', 'endscreentext', null, $oldcontextid);
        }
    }

    /**
     * Forget the settings cached before the links in them were decoded.
     *
     * @return void
     */
    protected function after_restore() {
        \cache::make('mod_flexbook', 'fb_settings')->delete($this->get_courseid());
    }
}

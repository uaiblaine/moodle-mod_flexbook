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

namespace mod_flexbook;

/**
 * Class hook_callbacks
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Load AMD for Flexbook admin settings pages.
     *
     * @param \core\hook\output\before_http_headers|null $hook Unused; present for hook registration.
     */
    public static function init_plugin_admin_settings(?\core\hook\output\before_http_headers $hook = null): void {
        global $PAGE;

        $allowedpagetypes = [
            'admin-setting-modfbfolder',
            'admin-setting-modsettingflexbook',
            'admin-setting-upgradesettings',
        ];
        if (!in_array($PAGE->pagetype, $allowedpagetypes, true)) {
            return;
        }

        $PAGE->requires->js_call_amd('mod_flexbook/settings', 'init');
    }

    /**
     * Add messaging widgets after the main region content.
     *
     * @param \core\hook\output\after_standard_main_region_html_generation $hook The hook instance.
     * @return void
     */
    public static function launch_player_modal(\core\hook\output\after_standard_main_region_html_generation $hook): void {
        global $PAGE, $CFG;
        if (strpos($PAGE->bodyclasses, 'path-course-view') === false) {
            return;
        }

        require_once($CFG->dirroot . '/mod/flexbook/lib.php');

        $hook->add_html(\mod_flexbook\util::render_moodle_version());
    }

    /**
     * Take a deleted account off the completion reconciler's retry list, in every activity.
     *
     * delete_user() erases no plugin data through the privacy API, so without this the entries outlive the account.
     *
     * @param \core_user\hook\before_user_deleted $hook The hook instance.
     * @return void
     */
    public static function forget_deleted_user(\core_user\hook\before_user_deleted $hook): void {
        \mod_flexbook\local\reconciler_state::forget_user((int) $hook->user->id);
    }

    /**
     * Take the learners of a deleted course's activities off the completion reconciler's retry list.
     *
     * Dispatched while the course modules still exist, which is what the entries are found by.
     *
     * @param \core_course\hook\before_course_deleted $hook The hook instance.
     * @return void
     */
    public static function forget_deleted_course(\core_course\hook\before_course_deleted $hook): void {
        \mod_flexbook\local\reconciler_state::forget_course((int) $hook->course->id);
    }

    /**
     * Remove the activity's configuration of a course that is about to be deleted: its settings, their cached copy and
     * its interaction defaults.
     *
     * They are keyed by the course alone, so the deletion of the course's activities never reaches them. The
     * course-context end screen files go with the course context, which core deletes.
     *
     * @param \core_course\hook\before_course_deleted $hook The hook instance.
     * @return void
     */
    public static function delete_course_configuration(\core_course\hook\before_course_deleted $hook): void {
        \mod_flexbook\local\course_configuration::delete((int) $hook->course->id);
    }
}

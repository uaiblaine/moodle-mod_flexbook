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
 * Hook callbacks for Flexbook
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core\hook\output\before_http_headers::class,
        'callback' => \mod_flexbook\hook_callbacks::class . '::init_plugin_admin_settings',
        'priority' => 0,
    ],
    [
        'hook' => \core\hook\output\after_standard_main_region_html_generation::class,
        'callback' => \mod_flexbook\hook_callbacks::class . '::launch_player_modal',
        'priority' => 0,
    ],
    [
        'hook' => \core_user\hook\before_user_deleted::class,
        'callback' => \mod_flexbook\hook_callbacks::class . '::forget_deleted_user',
        'priority' => 0,
    ],
    [
        'hook' => \core_course\hook\before_course_deleted::class,
        'callback' => \mod_flexbook\hook_callbacks::class . '::forget_deleted_course',
        'priority' => 0,
    ],
    [
        'hook' => \core_course\hook\before_course_deleted::class,
        'callback' => \mod_flexbook\hook_callbacks::class . '::delete_course_configuration',
        'priority' => 0,
    ],
];

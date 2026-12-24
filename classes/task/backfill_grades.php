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

namespace mod_flexbook\task;

/**
 * Grades a flexbook's learners from the progress they had before grading was switched on.
 *
 * Out of band, since it can touch every learner of the activity while a settings form is being saved. Every grade is
 * computed from the stored progress, so a run repeated after a failure is harmless.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backfill_grades extends \core\task\adhoc_task {
    /**
     * Queue the work for one activity, once however often its settings are saved.
     *
     * @param int $instanceid The flexbook instance id.
     * @return void
     */
    public static function queue(int $instanceid): void {
        $task = new self();
        $task->set_component('mod_flexbook');
        $task->set_custom_data(['instanceid' => $instanceid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Write the grades, under the maximum the activity has now.
     *
     * @return void
     */
    public function execute() {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/flexbook/lib.php');

        $instanceid = (int) ($this->get_custom_data()->instanceid ?? 0);
        $instance = \mod_flexbook\util::read_from_primary(
            fn() => $DB->get_record('flexbook', ['id' => $instanceid]),
            'flexbook'
        );
        // Deleted, or grading switched off again, since the task was queued.
        if (!$instance || $instance->grade <= 0) {
            return;
        }
        flexbook_update_grades($instance);
    }
}

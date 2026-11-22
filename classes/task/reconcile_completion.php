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

use mod_flexbook\completion_reconciler;

/**
 * Merge duplicate Flexbook completion rows.
 *
 * Nothing else ever repairs them and nothing surfaces them: while two rows exist for one learner,
 * their progress alternates between the two depending on which a query reaches first.
 *
 * Each run looks only at rows created since the last one, stops at a time limit or after the windows the
 * reconcilemaxwindows setting allows and resumes where it stopped, retries the learners an earlier run
 * failed or skipped, and makes a full sweep weekly: {@see completion_reconciler::run_scheduled()}.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile_completion extends \core\task\scheduled_task {
    /**
     * The name shown in the scheduled tasks list.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_reconcile_completion', 'mod_flexbook');
    }

    /**
     * Merge the duplicate pairs the scheduled period reaches.
     *
     * @return void
     */
    public function execute() {
        $summary = completion_reconciler::run_scheduled(
            function ($message) {
                mtrace($message);
            },
            null,
            completion_reconciler::TASK_TIME_LIMIT,
            completion_reconciler::max_windows_setting()
        );
        mtrace(sprintf(
            'mod_flexbook: %s run since %d; %d duplicated pair(s), %d row(s) merged away, '
                . '%d completion state(s) refreshed, %d skipped as busy, %d failed, %d retried from earlier runs.',
            $summary['full'] ? 'full' : 'incremental',
            $summary['since'],
            $summary['pairs'],
            $summary['deduped'],
            $summary['stateupdated'],
            $summary['skipped'],
            $summary['failed'],
            $summary['retried']
        ));
        if ($summary['stopped']) {
            mtrace(sprintf(
                'mod_flexbook: stopped after %d windows; the next run resumes after row id %d.',
                $summary['windows'],
                $summary['cursor']['id']
            ));
        }
    }
}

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

namespace mod_flexbook\local;

use mod_flexbook\util;
use mod_interactivevideo\local\learner_results as shared_results;
use mod_interactivevideo\local\outcome_mapping;

/**
 * What follows a learner's progress in a flexbook: the grade, the outcome ratings and core's activity completion.
 *
 * The flexbook's side of {@see \mod_interactivevideo\local\learner_results}, which says why the stored row is read
 * again under a lock of its own instead of writing what a writer holds in memory.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class learner_results {
    /**
     * Write a learner's grade, outcome ratings and activity completion from their stored progress.
     *
     * Every writer of a completion row calls it after its commit and with the completion lock released. A learner
     * with no row left has no grade and no evidence for an outcome. The completion state comes last, because a
     * grade condition reads the grade.
     *
     * @param \stdClass|\cm_info $cm The flexbook's course module.
     * @param int $userid The learner.
     * @param float $totalmax The XP the activity's gradable interactions are worth in total.
     * @param int|null $possiblestate Core's completion state is derived again, with this hint for
     *      {@see \completion_info::update_state()}: COMPLETION_COMPLETE where the write can only have moved the
     *      learner towards complete, COMPLETION_UNKNOWN otherwise. Null leaves it alone.
     * @return \stdClass progress (the row read, or null) and graded (as util::push_grade_from_xp() returns it).
     */
    public static function derive(
        \stdClass|\cm_info $cm,
        int $userid,
        float $totalmax,
        ?int $possiblestate = null
    ): \stdClass {
        $instanceid = (int) $cm->instance;
        return shared_results::serialise('flexbook', $instanceid, $userid, function () use (
            $cm,
            $instanceid,
            $userid,
            $totalmax,
            $possiblestate
        ) {
            $progress = util::read_progress_from_primary((int) $cm->id, $userid) ?: null;
            $graded = util::push_grade_from_xp(
                (int) $cm->id,
                $userid,
                $progress ? (float) $progress->xp : 0.0,
                $progress ? $totalmax : 0.0
            );
            [$details, $completed] = $progress ? outcome_mapping::decode_progress($progress) : [[], []];
            $items = outcome_source::gradable_items_for_cm((int) $cm->id);
            outcome_mapping::rate_user('flexbook', $instanceid, $userid, $items, $details, $completed);
            if ($possiblestate !== null) {
                self::update_state($cm, $userid, $possiblestate);
            }
            return (object) ['progress' => $progress, 'graded' => $graded];
        }, util::COMPLETION_LOCK_WAIT);
    }

    /**
     * Have core derive the activity's completion for a learner.
     *
     * @param \stdClass|\cm_info $cm The flexbook's course module.
     * @param int $userid The learner.
     * @param int $possiblestate The hint, as in {@see self::derive()}.
     * @return void
     */
    private static function update_state(\stdClass|\cm_info $cm, int $userid, int $possiblestate): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        if ((int) $cm->completion !== COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        /* For core's read of the stored state it compares against; the plugin's own rules route theirs. Here and not
           earlier, because the grade written before it can outlast the replica-latency window. */
        util::pin_tables_to_primary('flexbook_completion', 'course_modules_completion');
        // A real course record: completion_info reads its cacherev.
        (new \completion_info(get_course($cm->course)))->update_state($cm, $possiblestate, $userid);
    }
}

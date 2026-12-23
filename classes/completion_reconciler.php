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

use mod_flexbook\local\learner_results;
use mod_flexbook\task\settle_merged_progress;
use stdClass;

/**
 * The merge of a learner's duplicate flexbook_completion rows, for a site that comes from before (cmid, userid) was
 * unique.
 *
 * The upgrade step that makes the pair unique runs {@see self::merge_every_duplicate()} first, and the ad hoc task
 * {@see settle_merged_progress} does afterwards what follows a merge ({@see self::settle()}). Nothing else calls it: once
 * the pair is unique there is nothing to merge.
 *
 * The oldest row is the survivor, because that is the one util::read_progress_from_primary() returns while two exist, so
 * the rows a learner has been writing to are the ones kept.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_reconciler {
    /**
     * Merge the rows of every learner who has more than one in an activity, for the upgrade that makes the pair unique.
     *
     * Only the rows: what follows a merge ({@see self::settle()}) is queued for cron, and before the first merge. A
     * learner whose lock stays busy, or whose merge fails, stops the upgrade with the pair and the reason named, because
     * the index cannot be built over two rows and choosing one of them would lose what the other holds; the next attempt
     * no longer finds the learners merged by then, and their work has to be on the queue already.
     *
     * @return array [course module id, user id] of each learner merged.
     * @throws \moodle_exception When a learner's rows cannot be merged.
     */
    public static function merge_every_duplicate(): array {
        global $DB;

        // Read whole before the first merge: the merges write to the table being read.
        $pairs = [];
        $rows = $DB->get_recordset_sql(
            "SELECT cmid, userid
               FROM {flexbook_completion}
           GROUP BY cmid, userid
             HAVING COUNT(1) > 1"
        );
        foreach ($rows as $row) {
            $pairs[] = [(int) $row->cmid, (int) $row->userid];
        }
        $rows->close();
        settle_merged_progress::queue($pairs);

        foreach ($pairs as [$cmid, $userid]) {
            upgrade_set_timeout();
            try {
                $merged = self::merge_rows($cmid, $userid);
            } catch (\Throwable $e) {
                throw self::merge_stopped($cmid, $userid, $e->getMessage(), $e->debuginfo ?? null);
            }
            if (!$merged) {
                throw self::merge_stopped($cmid, $userid, get_string('duplicateprogressbusy', 'mod_flexbook'));
            }
        }
        return $pairs;
    }

    /**
     * The exception that stops the upgrade at a learner whose rows cannot be merged.
     *
     * @param int $cmid The course module id.
     * @param int $userid The learner.
     * @param string $reason What went wrong, for the administrator.
     * @param string|null $debuginfo The detail of the original exception, shown only with debugging on.
     * @return \moodle_exception
     */
    private static function merge_stopped(
        int $cmid,
        int $userid,
        string $reason,
        ?string $debuginfo = null
    ): \moodle_exception {
        $a = (object) ['cmid' => $cmid, 'userid' => $userid, 'reason' => $reason];
        return new \moodle_exception('duplicateprogress', 'mod_flexbook', '', $a, $debuginfo);
    }

    /**
     * Do what follows a merge for the learners merge_every_duplicate() queued, one failing learner not stopping the rest.
     *
     * @param array $pairs [course module id, user id] pairs.
     * @param callable|null $report Called as $report(string $message) for each learner that failed.
     * @return void
     * @throws \Throwable The last failure, once every learner has been tried.
     */
    public static function settle(array $pairs, ?callable $report = null): void {
        $failure = null;
        foreach ($pairs as [$cmid, $userid]) {
            if ((int) $userid <= 0) {
                // A row an old restore stored for a user it could not map: nobody's grade.
                continue;
            }
            try {
                self::after_commit((int) $cmid, (int) $userid);
            } catch (\Throwable $e) {
                if ($report) {
                    $report(sprintf('[FAIL] cmid=%d userid=%d  %s: %s', $cmid, $userid, get_class($e), $e->getMessage()));
                }
                $failure = $e;
            }
        }
        if ($failure) {
            throw $failure;
        }
    }

    /**
     * What follows a committed merge, outside the learner's lock, as save_progress() does it.
     *
     * The grade from the stored XP, the outcomes (the union can earn one neither row had), and core's
     * activity completion. Everything is derived from the committed row, re-read here, so running it
     * again is harmless; that is what lets the task repeat a learner whose work failed.
     *
     * @param int $cmid The course module id.
     * @param int $userid The learner.
     * @return void
     */
    private static function after_commit(int $cmid, int $userid): void {
        global $CFG;

        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm || !util::read_progress_from_primary($cmid, $userid)) {
            return;
        }
        $totalmax = (float) array_sum(util::get_completion_inputs($cmid)['items']);
        learner_results::derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);
    }

    /**
     * Merge one learner's rows in one activity into the oldest, under the learner's lock, with nothing after it.
     *
     * Completed items and per-interaction details are unioned; for an interaction both rows carry a
     * detail for, the one showing more progress wins ({@see self::detail_shows_more_progress()}).
     * A clear survives the merge: an interaction any row holds the tombstone of
     * ({@see util::delete_completion_data()}) leaves the union, with the newest tombstone as its detail,
     * unless another row's live detail was completed after the clear, which only its timecompleted, in
     * milliseconds, later than the clear's can show; a tombstone without a time is later than any
     * completion ({@see self::time_of_clear()}). XP and the percentage are recomputed from the union by
     * the helpers save_progress() uses, with no floor, so a cleared interaction's XP cannot come back
     * through another row's stored total, and the merged row is what a save would have produced. The
     * earliest completion instant and the earliest reached-the-end instant survive, because dropping either revokes
     * a completion already awarded; the one exception is a merged row that a clear left below the activity's
     * completion rule, which loses the completion instant.
     * The logs of the removed rows are repointed at the survivor and none is deleted: two for one
     * interaction are read as the newest by {@see util::newest_log()}. Reading position and time
     * spent stay the survivor's: they are a snapshot, not a sum; a removed row's reading position only
     * fills a survivor that has none.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @return bool Whether the learner has one row now; false when the learner's lock was busy and nothing was written.
     */
    private static function merge_rows(int $cmid, int $userid): bool {
        global $DB;

        /* The same lock save_progress() holds: a merge computed from rows a live save is rewriting
           would write back the pre-save snapshot. */
        $lock = util::get_completion_lock($cmid, $userid);
        if (!$lock) {
            return false;
        }

        try {
            // These rows are what the merge is computed from.
            $rows = util::read_from_primary(
                function () use ($DB, $cmid, $userid) {
                    return $DB->get_records('flexbook_completion', ['cmid' => $cmid, 'userid' => $userid], 'id ASC');
                },
                'flexbook_completion'
            );
            if (count($rows) < 2) {
                // A deletion took a row away while this waited for the lock.
                return true;
            }
            $keep = array_shift($rows);

            $items = [];
            // Per interaction, in the order first seen: its live details in row order, and its newest clear.
            $live = [];
            $tombstones = [];
            $percentage = 0;
            $timecompleted = 0;
            $timeended = 0;
            foreach (array_merge([$keep], $rows) as $row) {
                $decoded = json_decode((string) $row->completeditems);
                foreach (is_array($decoded) ? $decoded : [] as $itemid) {
                    $items[(string) $itemid] = true;
                }
                $decoded = json_decode((string) $row->completiondetails);
                foreach (is_array($decoded) ? $decoded : [] as $entry) {
                    $detail = json_decode((string) $entry);
                    if (!is_object($detail) || !isset($detail->id)) {
                        continue;
                    }
                    $id = (string) $detail->id;
                    $live[$id] = $live[$id] ?? [];
                    if (empty($detail->deleted)) {
                        $live[$id][] = ['entry' => $entry, 'decoded' => $detail];
                        continue;
                    }
                    $clearedat = self::time_of_clear($detail);
                    if (!isset($tombstones[$id]) || $clearedat > $tombstones[$id]['time']) {
                        $tombstones[$id] = ['entry' => $entry, 'decoded' => $detail, 'time' => $clearedat];
                    }
                }
                $percentage = max($percentage, (int) $row->completionpercentage);
                $timecompleted = self::earliest($timecompleted, (int) $row->timecompleted);
                $timeended = self::earliest($timeended, (int) ($row->timeended ?? 0));
            }

            /* A clear in any row decides the interaction unless another row completed it again after the clear,
               which only a live detail's timecompleted (milliseconds) later than the clear's time proves. Otherwise
               the interaction leaves the union, even where a row lists it with no detail at all, and keeps the
               tombstone as its detail, so a clear stays on record. */
            $details = [];
            $cleared = [];
            foreach ($live as $id => $candidates) {
                if (isset($tombstones[$id])) {
                    $time = $tombstones[$id]['time'];
                    $candidates = array_values(array_filter($candidates, function ($candidate) use ($time) {
                        $completed = $candidate['decoded']->timecompleted ?? null;
                        return is_numeric($completed) && (float) $completed > $time;
                    }));
                }
                if (!$candidates) {
                    $details[$id] = $tombstones[$id];
                    $cleared[$id] = true;
                    continue;
                }
                $details[$id] = array_shift($candidates);
                foreach ($candidates as $candidate) {
                    if (self::detail_shows_more_progress($candidate['decoded'], $details[$id]['decoded'])) {
                        $details[$id] = $candidate;
                    }
                }
            }
            // What a clear took out of the union: an interaction some row listed as completed.
            $removedbyclear = array_intersect_key($items, $cleared);
            $items = array_map('strval', array_keys(array_diff_key($items, $cleared)));
            // The newest removed row's reading position, for a survivor that has none.
            $lastviewed = 0;
            foreach (array_reverse($rows) as $extra) {
                if (!empty($extra->lastviewed)) {
                    $lastviewed = (int) $extra->lastviewed;
                    break;
                }
            }
            $detailstrings = array_values(array_column($details, 'entry'));
            $decodeddetails = array_values(array_column($details, 'decoded'));

            $inputs = util::get_completion_inputs($cmid);
            $keep->completeditems = json_encode($items);
            $keep->completiondetails = json_encode($detailstrings);
            $keep->xp = util::sum_completed_xp($decodeddetails, $items, $inputs['items']);
            $keep->completionpercentage = util::calculate_completion_percentage(
                $items,
                $inputs['items'],
                $percentage,
                $inputs['reachable']
            );
            /* The union of two below-threshold rows can cross the threshold, and neither row has an instant
               for it; stamp it as save_progress() does, once, when the merged row meets the threshold. */
            if ($timecompleted === 0 && $inputs['threshold'] > 0 && $keep->completionpercentage >= $inputs['threshold']) {
                $timecompleted = time();
            }
            /* A clear that took a completed interaction out of the union takes away the completion the union no longer
               meets, as delete_completion_data() does on the row it clears; without a clear the earliest instant
               survives, because dropping it revokes a completion already awarded. */
            if ($removedbyclear && !util::meets_completion_rule($inputs, (int) $keep->completionpercentage, $items)) {
                $timecompleted = 0;
            }
            $keep->timecompleted = $timecompleted;

            $transaction = $DB->start_delegated_transaction();
            util::write_owned_completion_fields($keep, [
                'completeditems',
                'completiondetails',
                'xp',
                'completionpercentage',
                'timecompleted',
            ]);
            /* timeended and lastviewed belong to the unlocked beacon writer, so each is written only where
               it cannot undo one of its writes: timeended is only ever lowered (a value the writer has just
               stored survives unless it is later than the earliest of the pair), and the reading position
               only fills a row that has none. */
            if ($timeended > 0) {
                $DB->execute(
                    "UPDATE {flexbook_completion}
                        SET timeended = :timeended
                      WHERE id = :id AND (timeended IS NULL OR timeended = 0 OR timeended > :earliest)",
                    ['timeended' => $timeended, 'earliest' => $timeended, 'id' => $keep->id]
                );
            }
            if ($lastviewed > 0) {
                $DB->execute(
                    "UPDATE {flexbook_completion}
                        SET lastviewed = :lastviewed
                      WHERE id = :id AND (lastviewed IS NULL OR lastviewed = 0)",
                    ['lastviewed' => $lastviewed, 'id' => $keep->id]
                );
            }
            foreach ($rows as $extra) {
                $DB->set_field('flexbook_log', 'completionid', $keep->id, ['completionid' => $extra->id]);
                $DB->delete_records('flexbook_completion', ['id' => $extra->id]);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Rolled back before the lock is released, for the reason save_progress() gives.
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
        return true;
    }

    /**
     * Whether a completion detail shows more progress than the one already chosen for its interaction.
     *
     * Content types store different details, so the comparison is by field, in this order, and only
     * on a field both carry: the later timecompleted (a finished attempt, as the quiz types record),
     * then the higher percentage (how much was watched or answered), then the higher xp. A tie on one
     * field moves to the next; when nothing tells them apart the detail already chosen, the
     * survivor's, stays.
     *
     * @param stdClass $candidate The detail from a later row.
     * @param stdClass $current The detail chosen so far.
     * @return bool
     */
    private static function detail_shows_more_progress(stdClass $candidate, stdClass $current): bool {
        foreach (['timecompleted', 'percentage', 'xp'] as $field) {
            if (!isset($candidate->$field, $current->$field)) {
                continue;
            }
            if (!is_numeric($candidate->$field) || !is_numeric($current->$field)) {
                continue;
            }
            if ((float) $candidate->$field !== (float) $current->$field) {
                return (float) $candidate->$field > (float) $current->$field;
            }
        }
        return false;
    }

    /**
     * When a tombstone says its interaction was cleared, in milliseconds, as details record theirs.
     *
     * @param stdClass $tombstone A detail whose deleted flag is set.
     * @return float The time of the clear; INF for a tombstone written before clears carried one, which is
     *      read as later than any completion, since the clear is the deliberate act.
     */
    private static function time_of_clear(stdClass $tombstone): float {
        return isset($tombstone->timedeleted) && is_numeric($tombstone->timedeleted) ? (float) $tombstone->timedeleted : INF;
    }

    /**
     * The earlier of two instants, where zero means "not set".
     *
     * @param int $current The instant so far, or 0.
     * @param int $candidate Another instant, or 0.
     * @return int The earliest non-zero of the two, or 0 when neither is set.
     */
    private static function earliest(int $current, int $candidate): int {
        if ($candidate <= 0) {
            return $current;
        }
        return $current > 0 ? min($current, $candidate) : $candidate;
    }
}

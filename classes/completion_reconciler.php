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
 * Merges duplicate flexbook_completion rows for one (course module, user).
 *
 * The rows exist because the existence check before an insert was answered by a read replica
 * that had not seen the first row yet; there is no unique index to stop the second. While both
 * exist, which one a learner's save or the report reaches is decided by whichever the query
 * returns first. The oldest row is the survivor, because that is the one
 * util::read_progress_from_primary() returns, so the rows a learner has been writing to since
 * the reads were routed are the ones kept.
 *
 * Only the duplicates are repaired. The sibling's second pass — putting back items whose detail
 * survived a lost write — answers a race this plugin closed differently, and is not ported.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_reconciler {
    /**
     * Find every (course module, user) with more than one completion row and merge each.
     *
     * The scan is not routed to the primary: a stale scan only postpones a merge to the next run,
     * because the rows acted on are re-read from the primary under the learner's lock.
     *
     * @param int $cmidfilter Limit to one course module id (0 = every activity).
     * @param bool $dryrun When true, report what would be merged and write nothing.
     * @param callable|null $report Called as $report(string $message) for each pair handled.
     * @return array Summary keys: pairs (found), deduped (rows removed), skipped (lock busy), failed (threw).
     */
    public static function run($cmidfilter = 0, $dryrun = false, ?callable $report = null): array {
        global $DB;

        $where = '';
        $params = [];
        if ($cmidfilter > 0) {
            $where = 'WHERE cmid = :cmid';
            $params['cmid'] = (int) $cmidfilter;
        }

        // Collected first: the merges below delete from the table the recordset reads.
        $pairs = [];
        $recordset = $DB->get_recordset_sql(
            "SELECT cmid, userid
               FROM {flexbook_completion}
               $where
           GROUP BY cmid, userid
             HAVING COUNT(1) > 1",
            $params
        );
        foreach ($recordset as $pair) {
            $pairs[] = $pair;
        }
        $recordset->close();

        $summary = ['pairs' => count($pairs), 'deduped' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($pairs as $pair) {
            // One learner's bad row must not leave every later pair unmerged until the next run.
            try {
                $removed = self::merge_pair((int) $pair->cmid, (int) $pair->userid, (bool) $dryrun, $report);
            } catch (\Throwable $e) {
                $summary['failed']++;
                if ($report) {
                    $report(sprintf(
                        '[FAIL] cmid=%d userid=%d  %s: %s',
                        $pair->cmid,
                        $pair->userid,
                        get_class($e),
                        $e->getMessage()
                    ));
                }
                continue;
            }
            if ($removed === null) {
                $summary['skipped']++;
            } else {
                $summary['deduped'] += $removed;
            }
        }
        return $summary;
    }

    /**
     * Merge one learner's completion rows in one activity into the oldest.
     *
     * Completed items and per-interaction details are unioned, the oldest row's own detail winning
     * for an interaction both carry; XP and the percentage are recomputed from the union by the
     * helpers save_progress() uses, so the merged row is what a save would have produced. The
     * earliest completion instant and the earliest reached-the-end instant survive, because
     * dropping either revokes a completion already awarded. The logs of the removed rows are
     * repointed at the survivor and none is deleted: two for one interaction are read as the newest by
     * {@see util::newest_log()}. Reading position and time spent stay the survivor's: they are
     * a snapshot, not a sum.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @param bool $dryrun When true, report and write nothing.
     * @param callable|null $report Called as $report(string $message).
     * @return int|null The number of rows removed (0 when there was nothing to merge), or null
     *                  when the learner's lock was busy and the pair was left for the next run.
     */
    public static function merge_pair(int $cmid, int $userid, bool $dryrun = false, ?callable $report = null): ?int {
        global $CFG, $DB;

        /* The same lock save_progress() holds: a merge computed from rows a live save is rewriting
           would write back the pre-save snapshot. */
        $lock = $dryrun ? false : util::get_completion_lock($cmid, $userid);
        if (!$dryrun && !$lock) {
            if ($report) {
                $report(sprintf('[SKIP] cmid=%d userid=%d  busy, could not acquire the lock', $cmid, $userid));
            }
            return null;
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
                // Merged by another run while this one queued for the lock.
                return 0;
            }
            $keep = array_shift($rows);

            $items = [];
            $details = [];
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
                    if (is_object($detail) && isset($detail->id) && !isset($details[(string) $detail->id])) {
                        $details[(string) $detail->id] = $entry;
                    }
                }
                $percentage = max($percentage, (int) $row->completionpercentage);
                $timecompleted = self::earliest($timecompleted, (int) $row->timecompleted);
                $timeended = self::earliest($timeended, (int) ($row->timeended ?? 0));
            }
            $items = array_map('strval', array_keys($items));
            $details = array_values($details);

            $inputs = util::get_completion_inputs($cmid);
            $decodeddetails = array_map(function ($entry) {
                return json_decode($entry);
            }, $details);
            $keep->completeditems = json_encode($items);
            $keep->completiondetails = json_encode($details);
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
            $keep->timecompleted = $timecompleted;

            if ($report) {
                $report(sprintf(
                    '[DEDUPE] cmid=%d userid=%d  merged %d extra row(s) into id=%d',
                    $cmid,
                    $userid,
                    count($rows),
                    $keep->id
                ));
            }
            if ($dryrun) {
                return count($rows);
            }

            $transaction = $DB->start_delegated_transaction();
            util::write_owned_completion_fields($keep, [
                'completeditems',
                'completiondetails',
                'xp',
                'completionpercentage',
                'timecompleted',
            ]);
            if ($timeended > 0) {
                /* timeended belongs to the unlocked beacon writer, so it is only ever lowered here: a value
                   the writer has just stored survives unless it is later than the earliest of the pair. */
                $DB->execute(
                    "UPDATE {flexbook_completion}
                        SET timeended = :timeended
                      WHERE id = :id AND (timeended IS NULL OR timeended = 0 OR timeended > :earliest)",
                    ['timeended' => $timeended, 'earliest' => $timeended, 'id' => $keep->id]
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
            if ($lock) {
                $lock->release();
            }
        }

        // Outside the lock, as in save_progress(): both derive from committed state and can be slow.
        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING);
        if ($cm) {
            util::push_grade_from_xp($cmid, $userid, $keep->xp, array_sum($inputs['items']));
            // The union can earn an outcome neither row had; rated from the merged row, as save_progress() does.
            [$outcomedetails, $outcomecompleted] = \mod_interactivevideo\local\outcome_mapping::decode_progress($keep);
            \mod_interactivevideo\local\outcome_mapping::rate_user(
                'flexbook',
                (int) $cm->instance,
                $userid,
                \mod_flexbook\local\outcome_source::gradable_items_for_cm((int) $cm->id),
                $outcomedetails,
                $outcomecompleted
            );
            if ((int) $cm->completion === COMPLETION_TRACKING_AUTOMATIC) {
                require_once($CFG->libdir . '/completionlib.php');
                if (util::uses_read_replica()) {
                    util::pin_tables_to_primary('flexbook_completion', 'course_modules_completion');
                }
                (new \completion_info(get_course($cm->course)))->update_state($cm, COMPLETION_UNKNOWN, $userid);
            }
        }
        return count($rows);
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

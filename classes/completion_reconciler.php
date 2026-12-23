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
use mod_flexbook\local\reconciler_state;
use mod_flexbook\task\settle_merged_progress;
use stdClass;

/**
 * Merges duplicate flexbook_completion rows for one (course module, user).
 *
 * The rows exist because the existence check before an insert was answered by a read replica
 * that had not seen the first row yet, before (cmid, userid) was unique; the upgrade that makes it
 * unique runs this merge first, and leaves nothing for the nightly run to find. While both
 * exist, which one a learner's save or the report reaches is decided by whichever the query
 * returns first. The oldest row is the survivor, because that is the one
 * util::read_progress_from_primary() returns, so the rows a learner has been writing to since
 * the reads were routed are the ones kept.
 *
 * Only the duplicates are repaired. The sibling's second pass — putting back items whose detail
 * survived a lost write — answers a race this plugin closed differently, and is not ported.
 *
 * Activity completion is always re-derived after a merge, as a learner's save would; unlike
 * mod_interactivevideo's command line, which makes that opt-in, there is no switch for it here.
 *
 * Every pair key here is flexbook_completion's own: cmid is a course_modules.id, as it is in
 * flexbook_log, never an instance id.
 *
 * Nothing here is node-local. The walk reads the database; the cursor, the watermarks and the retry list
 * are rows of flexbook_reconcile ({@see reconciler_state}), read from the primary and written without
 * touching the config cache, which every node would otherwise reload after each window; the learner's
 * completion lock comes from the core lock factory. A cold node, or a cron container that is new on every
 * run, resumes from the stored cursor as the node that left it would, and the scheduled task's own lock
 * keeps two nodes from running it at once.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_reconciler {
    /** @var int Seconds the watermark is moved back by, for clock skew and transactions in flight when it was taken. */
    public const WATERMARK_OVERLAP = DAYSECS;

    /** @var int How old the last full sweep may get before the scheduled run makes a full one. */
    public const FULL_SWEEP_INTERVAL = WEEKSECS;

    /** @var int Rows of the completion table per window; 1000 to 2000 measured cheapest per row on block_feedback_tracker. */
    public const WINDOW_SIZE = 1000;

    /** @var int Windows the scheduled run reads at most, whatever the clock says, unless reconcilemaxwindows says otherwise. */
    public const MAX_WINDOWS_PER_RUN = 500;

    /** @var int The smallest window cap the reconcilemaxwindows setting takes: the least that still makes progress. */
    public const MIN_WINDOWS_SETTING = 1;

    /**
     * @var int The largest window cap the reconcilemaxwindows setting takes. Reaching it inside TASK_TIME_LIMIT
     *      means reading over 11,000 rows a second, so a larger cap would never be the one that stops a run.
     */
    public const MAX_WINDOWS_SETTING = 10000;

    /** @var int Seconds the scheduled run works before it stops and leaves a cursor for the next. */
    public const TASK_TIME_LIMIT = 900;

    /** @var int Learners the retry list keeps at most; the most recently added survive. */
    public const RETRY_CAP = 500;

    /** @var int Scheduled runs a learner is retried in before the list lets go of them. */
    public const RETRY_ATTEMPTS = 5;

    /**
     * Merge every duplicate pair, or those of one course module, in one unbounded full run.
     *
     * The windows are not routed to the primary: a stale window only postpones a merge to the next
     * run, because the rows acted on are re-read from the primary under the learner's lock.
     *
     * @param int $cmidfilter Limit to one course module id (0 = every activity).
     * @param bool $dryrun When true, report what would be merged and write nothing.
     * @param callable|null $report Called as $report(string $message) for each pair handled.
     * @return array The summary {@see self::reconcile()} returns.
     */
    public static function run($cmidfilter = 0, $dryrun = false, ?callable $report = null): array {
        return self::reconcile([
            'cmids' => $cmidfilter > 0 ? [(int) $cmidfilter] : null,
            'dryrun' => (bool) $dryrun,
        ], $report);
    }

    /**
     * The scheduled run: incremental from the watermark, bounded, resumable, retrying what failed.
     *
     * Each run first retries the learners earlier runs failed or skipped (the retry list),
     * within the same time limit as the rest of the run, then looks only at completion rows created
     * since the start of the last completed run, less WATERMARK_OVERLAP; a full sweep is made instead
     * when the last one is older than FULL_SWEEP_INTERVAL. The cursor is stored after every window,
     * with the failures of the windows it has moved past added to the retry list, so a run that dies
     * resumes there and loses nothing; a run stopped by the time limit or the window cap leaves it
     * too. The watermark moves, to the start time of the run that began the period, only when a
     * period is finished.
     *
     * @param callable|null $report Called as $report(string $message).
     * @param callable|null $clock Returns the current unix time; time() when null.
     * @param int $timelimit Seconds to work before stopping (0 = no limit).
     * @param int $maxwindows Windows to read before stopping (0 = no cap). The scheduled task passes
     *             {@see self::max_windows_setting()}; the default is that setting's default.
     * @param int $windowsize Rows per window.
     * @return array The summary {@see self::reconcile()} returns, plus full (bool), since (int) and
     *      retried (learners taken off the retry list).
     */
    public static function run_scheduled(
        ?callable $report = null,
        ?callable $clock = null,
        int $timelimit = self::TASK_TIME_LIMIT,
        int $maxwindows = self::MAX_WINDOWS_PER_RUN,
        int $windowsize = self::WINDOW_SIZE
    ): array {
        $clock = $clock ?? 'time';
        $now = (int) $clock();
        $store = reconciler_state::load();
        $state = json_decode((string) $store->get(reconciler_state::CURSOR), true);
        if (is_array($state) && isset($state['start'], $state['since'], $state['t'], $state['id'])) {
            $start = (int) $state['start'];
            $since = (int) $state['since'];
            $full = !empty($state['full']);
            $resume = ['t' => (int) $state['t'], 'id' => (int) $state['id']];
        } else {
            $start = $now;
            $lastrun = (int) $store->get(reconciler_state::LAST_RUN);
            $lastfull = (int) $store->get(reconciler_state::LAST_FULL);
            $full = $lastrun === 0 || $lastfull <= $now - self::FULL_SWEEP_INTERVAL;
            $since = $full ? 0 : self::watermark($lastrun);
            $resume = null;
        }

        // One budget for the retries and the walk: the retry list must not push a run past its limit.
        $deadline = $timelimit > 0 ? $now + $timelimit : 0;
        $late = function () use ($clock, $deadline) {
            return $deadline > 0 && (int) $clock() >= $deadline;
        };

        $retried = 0;
        $retry = self::process_retries(self::read_retry_list($store), $report, $retried, $late);
        self::write_retry_list($store, $retry);

        $period = ['start' => $start, 'since' => $since, 'full' => $full];
        $queued = 0;
        $summary = self::reconcile([
            'since' => $since,
            'until' => $start,
            'deadline' => $deadline,
            'maxwindows' => $maxwindows,
            'windowsize' => $windowsize,
            'clock' => $clock,
            'resume' => $resume,
            // The failures of the windows a cursor has moved past are stored with it, or a run killed
            // after them would resume beyond learners nothing remembers.
            'checkpoint' => function (array $cursor, array $failed) use ($period, $retry, &$queued, $store) {
                if (count($failed) !== $queued) {
                    self::write_retry_list($store, self::merge_retry_lists($retry, $failed));
                    $queued = count($failed);
                }
                $store->set(reconciler_state::CURSOR, json_encode($period + $cursor));
            },
        ], $report);

        self::write_retry_list($store, self::merge_retry_lists($retry, $summary['retry']));
        if ($summary['stopped']) {
            $store->set(reconciler_state::CURSOR, json_encode($period + $summary['cursor']));
        } else {
            $store->clear(reconciler_state::CURSOR);
            $store->set(reconciler_state::LAST_RUN, (string) $start);
            if ($full) {
                $store->set(reconciler_state::LAST_FULL, (string) $start);
            }
        }
        $summary['full'] = $full;
        $summary['since'] = $since;
        $summary['retried'] = $retried;
        return $summary;
    }

    /**
     * The stored retry list.
     *
     * @param reconciler_state $store The run's state.
     * @return array "cmid:userid" => ['n' => attempts so far, 'post' => only the post-commit work is owed]
     */
    private static function read_retry_list(reconciler_state $store): array {
        return $store->retry_list();
    }

    /**
     * Store the retry list, keeping the RETRY_CAP most recently added learners.
     *
     * @param reconciler_state $store The run's state.
     * @param array $list As read_retry_list() returns it.
     * @return void
     */
    private static function write_retry_list(reconciler_state $store, array $list): void {
        $store->save_retry_list(array_slice($list, -self::RETRY_CAP, null, true));
    }

    /**
     * Add a run's failures to the stored list. A learner already on it keeps its attempt count, and
     * owes the whole merge again unless both say only the post-commit work is left.
     *
     * @param array $list The stored list.
     * @param array $failed "cmid:userid" => ['post' => bool], from a run's summary.
     * @return array The merged list.
     */
    private static function merge_retry_lists(array $list, array $failed): array {
        foreach ($failed as $key => $entry) {
            if (isset($list[$key])) {
                $list[$key]['post'] = $list[$key]['post'] && $entry['post'];
            } else {
                $list[$key] = ['n' => 0, 'post' => $entry['post']];
            }
        }
        return $list;
    }

    /**
     * Retry the learners on the list: the whole merge, or only the post-commit work it still owes.
     *
     * A learner is taken off on success, and dropped, with a [DROP] line, after RETRY_ATTEMPTS
     * failures; the weekly full sweep still reaches them.
     *
     * @param array $list As read_retry_list() returns it.
     * @param callable|null $report Called as $report(string $message).
     * @param int $retried Incremented for each learner taken off the list.
     * @param callable $late Returns true once the run's time is up; the entries not reached stay as they are.
     * @return array What is left on the list.
     */
    private static function process_retries(array $list, ?callable $report, int &$retried, callable $late): array {
        $summary = self::empty_summary();
        foreach ($list as $key => $entry) {
            if ($late()) {
                break;
            }
            [$cmid, $userid] = array_map('intval', explode(':', (string) $key) + [1 => 0]);
            $done = false;
            try {
                if (!empty($entry['post'])) {
                    self::after_commit($cmid, $userid, $summary);
                    $done = true;
                } else {
                    $removed = self::merge_rows($cmid, $userid, false, $report);
                    if ($removed !== null) {
                        // Committed: from here on only the post-commit work can still be owed.
                        $list[$key]['post'] = true;
                        if ($removed > 0) {
                            self::after_commit($cmid, $userid, $summary);
                        }
                        $done = true;
                    }
                }
            } catch (\Throwable $e) {
                self::report_failure($report, $cmid, $userid, $e);
            }
            if ($done) {
                unset($list[$key]);
                $retried++;
                continue;
            }
            $list[$key]['n'] = (int) ($entry['n'] ?? 0) + 1;
            if ($list[$key]['n'] >= self::RETRY_ATTEMPTS) {
                unset($list[$key]);
                if ($report) {
                    $report(sprintf('[DROP] cmid=%d userid=%d  left to the weekly full sweep', $cmid, $userid));
                }
            }
        }
        return $list;
    }

    /**
     * The earliest creation time an incremental run looks at: the last completed run, less the overlap.
     *
     * @return int A unix time, or 0 when no run has completed yet (everything).
     */
    public static function since_watermark(): int {
        return self::watermark((int) reconciler_state::read(reconciler_state::LAST_RUN));
    }

    /**
     * The earliest creation time a period that follows a run completed at $lastrun looks at.
     *
     * @param int $lastrun The start of the last completed period, 0 when none has completed.
     * @return int A unix time, or 0 for everything.
     */
    private static function watermark(int $lastrun): int {
        return $lastrun > 0 ? max(0, $lastrun - self::WATERMARK_OVERLAP) : 0;
    }

    /**
     * The window cap of a scheduled run: the reconcilemaxwindows setting, within its bounds.
     *
     * The setting's page refuses a value outside MIN_WINDOWS_SETTING..MAX_WINDOWS_SETTING, but a value
     * forced in config.php or written by admin/cli/cfg.php never passes through it, so the bounds are
     * applied here too; anything that is not a whole number reads as the default, MAX_WINDOWS_PER_RUN.
     *
     * @return int The number of windows.
     */
    public static function max_windows_setting(): int {
        $value = get_config('mod_flexbook', 'reconcilemaxwindows');
        if (!is_numeric($value) || (string) (int) $value !== trim((string) $value)) {
            return self::MAX_WINDOWS_PER_RUN;
        }
        return min(self::MAX_WINDOWS_SETTING, max(self::MIN_WINDOWS_SETTING, (int) $value));
    }

    /**
     * Read an id option: absent, or a positive whole number.
     *
     * @param array $cli The options.
     * @param string $name The option name.
     * @return int The id, or 0 when the option was not given.
     * @throws \moodle_exception When it was given and is not a positive whole number.
     */
    private static function cli_id(array $cli, string $name): int {
        $value = $cli[$name] ?? 0;
        if ($value === 0 || $value === '' || $value === false || $value === null) {
            return 0;
        }
        // A non-numeric value cast to int is 0, which would mean every activity on the site.
        if (!preg_match('/^[1-9]\d*$/', (string) $value)) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', "--{$name} takes a positive id");
        }
        return (int) $value;
    }

    /**
     * Translate the command line options into reconcile() options.
     *
     * --instanceid takes a flexbook.id and --cmid a course module id; both are resolved to the course
     * module id that flexbook_completion.cmid holds. Without --full or --since a run is incremental
     * from the scheduled run's watermark. --max-windows caps the windows of the run (0 or absent: no
     * cap); the reconcilemaxwindows setting bounds the scheduled run only.
     *
     * @param array $cli Options as cli_get_params() returns them.
     * @return array Options for reconcile().
     * @throws \moodle_exception When an option is invalid or names nothing.
     */
    public static function options_from_cli(array $cli): array {
        global $DB;

        $instanceid = self::cli_id($cli, 'instanceid');
        $cmid = self::cli_id($cli, 'cmid');
        $courseid = self::cli_id($cli, 'courseid');
        if (count(array_filter([$instanceid, $cmid, $courseid])) > 1) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', 'Give one of --courseid, --instanceid or --cmid');
        }

        $cmids = null;
        if ($instanceid) {
            $cm = get_coursemodule_from_instance('flexbook', $instanceid, 0, false, IGNORE_MISSING);
            if (!$cm) {
                throw new \moodle_exception('invalidrecord', 'error', '', 'flexbook');
            }
            $cmids = [(int) $cm->id];
        } else if ($cmid) {
            // Checks the module name too: a course module of another activity is refused, not reconciled.
            if (!get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING)) {
                throw new \moodle_exception('invalidcoursemodule', 'error');
            }
            $cmids = [$cmid];
        } else if ($courseid) {
            if (!$DB->record_exists('course', ['id' => $courseid])) {
                throw new \moodle_exception('invalidcourseid', 'error');
            }
            $cmids = array_map('intval', $DB->get_fieldset_sql(
                "SELECT cm.id
                   FROM {course_modules} cm
                   JOIN {modules} md ON md.id = cm.module
                  WHERE md.name = :modname AND cm.course = :courseid",
                ['modname' => 'flexbook', 'courseid' => $courseid]
            ));
        }

        $full = !empty($cli['full']);
        $sincearg = trim((string) ($cli['since'] ?? ''));
        if ($full && $sincearg !== '') {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', 'Give --full or --since, not both');
        }
        if ($full) {
            $since = 0;
        } else if ($sincearg !== '') {
            $since = self::parse_since($sincearg);
        } else {
            $since = self::since_watermark();
        }

        $timelimit = (string) ($cli['time-limit'] ?? '0');
        if (!preg_match('/^\d+$/', $timelimit)) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', '--time-limit takes a number of seconds');
        }
        // The setting is the scheduled run's: a stopped scheduled run resumes from its cursor, a command line
        // run cannot, so the command line is capped only when it asks to be.
        $maxwindows = (string) ($cli['max-windows'] ?? '0');
        if (!preg_match('/^\d+$/', $maxwindows)) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', '--max-windows takes a number of windows');
        }

        return [
            'cmids' => $cmids,
            'since' => $since,
            'timelimit' => (int) $timelimit,
            'maxwindows' => (int) $maxwindows,
            'dryrun' => !empty($cli['dry-run']),
        ];
    }

    /**
     * Read a --since value: a unix time, or a date as YYYY-MM-DD at midnight in the server's timezone.
     *
     * @param string $value The option value.
     * @return int A unix time.
     * @throws \moodle_exception When the value is neither.
     */
    public static function parse_since(string $value): int {
        if (preg_match('/^\d+$/', $value)) {
            return (int) $value;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, \core_date::get_server_timezone_object());
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', '--since takes a unix time or YYYY-MM-DD');
        }
        return $date->getTimestamp();
    }

    /**
     * A summary with every counter at zero.
     *
     * @return array
     */
    private static function empty_summary(): array {
        return [
            'pairs' => 0,
            'deduped' => 0,
            'stateupdated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'windows' => 0,
            'stopped' => false,
            'cursor' => null,
            'retry' => [],
        ];
    }

    /**
     * Merge the duplicate completion rows of the learners the run reaches.
     *
     * Options, all optional: cmids (array of course module ids, null for every activity), since
     * (only rows created after this unix time, 0 for every row), until (with since, the latest
     * creation looked at; now by default), dryrun, timelimit (seconds, 0 for none), deadline (a unix
     * time, which overrides timelimit), maxwindows (0 for none), clock (callable returning the time, for
     * tests), resume (a cursor a stopped run returned), checkpoint (called after every window with the
     * cursor and the run's retry entries so far) and windowsize.
     *
     * The completion table is walked in windows of WINDOW_SIZE rows: by primary key for a full run,
     * by (timecreated, id) for an incremental one, so a window costs the rows it returns rather than
     * the rows skipped to reach them. One probe per window goes from the window's rows outward to
     * every row of the same learners and keeps those with more than one; a learner with a single row
     * costs no statement of their own. Only a duplicated learner takes the lock and is re-read from
     * the primary, and the grade, outcome and completion work follows after the lock is gone. The time
     * limit is checked before every window and every duplicated learner, the window cap before every
     * window.
     *
     * @param array $options See above.
     * @param callable|null $report Called as $report(string $message).
     * @return array Summary keys: pairs (duplicated learners reached), deduped (rows removed),
     *      stateupdated (activity completion re-derived), skipped (lock busy, left for a later run),
     *      failed (threw; each is reported as [FAIL] and the run carries on), windows (windows read),
     *      stopped (the time limit or the window cap was reached), cursor (when stopped, the resume
     *      value: t, id) and retry ("cmid:userid" => ['post' => bool] for the learners to retry).
     */
    public static function reconcile(array $options, ?callable $report = null): array {
        $options += [
            'cmids' => null,
            'since' => 0,
            'until' => 0,
            'dryrun' => false,
            'timelimit' => 0,
            'deadline' => 0,
            'maxwindows' => 0,
            'clock' => null,
            'resume' => null,
            'checkpoint' => null,
            'windowsize' => self::WINDOW_SIZE,
        ];

        $summary = self::empty_summary();
        // A course without Flexbooks names nothing; without this it would fall through to every row.
        if (is_array($options['cmids']) && empty($options['cmids'])) {
            return $summary;
        }

        $clock = $options['clock'] ?? 'time';
        $deadline = (int) $options['deadline'];
        if (!$deadline && $options['timelimit'] > 0) {
            $deadline = (int) $clock() + (int) $options['timelimit'];
        }
        $since = (int) $options['since'];
        $sweep = (object) [
            'options' => $options,
            'report' => $report,
            'size' => max(1, (int) $options['windowsize']),
            'incremental' => $since > 0,
            'until' => $since > 0 ? ((int) $options['until'] ?: time()) : 0,
            // Called before every learner that needs a write: a window already read is finished
            // unless the time is up.
            'late' => function () use ($clock, $deadline) {
                return $deadline > 0 && (int) $clock() >= $deadline;
            },
        ];
        // Called before every window.
        $sweep->stop = function () use ($sweep, $options, &$summary) {
            if ($options['maxwindows'] > 0 && $summary['windows'] >= $options['maxwindows']) {
                return true;
            }
            return ($sweep->late)();
        };

        $from = is_array($options['resume'])
            ? ['t' => (int) $options['resume']['t'], 'id' => (int) $options['resume']['id']]
            : ['t' => $since, 'id' => 0];
        $stoppedat = self::sweep_duplicates($sweep, $from, $summary);
        if ($stoppedat !== null) {
            $summary['stopped'] = true;
            $summary['cursor'] = $stoppedat;
        }
        return $summary;
    }

    /**
     * The short course module list a run is limited to, as a condition on the completion table.
     *
     * @param array $options The reconcile() options.
     * @return array [SQL fragment starting with AND, or empty, named parameters]
     */
    private static function cm_filter(array $options): array {
        global $DB;
        if (!is_array($options['cmids'])) {
            return ['', []];
        }
        // One activity or one course's activities: a short list.
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $options['cmids']), SQL_PARAMS_NAMED, 'fbcm');
        return [" AND cmid $insql", $params];
    }

    /**
     * Read the next window of the completion table: the rows after the cursor, in walk order.
     *
     * @param stdClass $sweep The run.
     * @param array $after The cursor: ['t' => time, 'id' => id].
     * @return array Rows (id, cmid, userid, t), in walk order.
     */
    private static function read_window(stdClass $sweep, array $after): array {
        global $DB;
        [$filter, $params] = self::cm_filter($sweep->options);
        if (!$sweep->incremental) {
            $rows = $DB->get_records_sql(
                "SELECT id, cmid, userid, 0 AS t
                   FROM {flexbook_completion}
                  WHERE id > :afterid $filter
               ORDER BY id",
                ['afterid' => $after['id']] + $params,
                0,
                $sweep->size
            );
        } else {
            $rows = $DB->get_records_sql(
                "SELECT id, cmid, userid, timecreated AS t
                   FROM {flexbook_completion}
                  WHERE timecreated >= :aftertlow AND timecreated <= :until
                    AND (timecreated > :aftert OR (timecreated = :aftertsame AND id > :afterid)) $filter
               ORDER BY timecreated, id",
                [
                    'aftertlow' => $after['t'],
                    'until' => $sweep->until,
                    'aftert' => $after['t'],
                    'aftertsame' => $after['t'],
                    'afterid' => $after['id'],
                ] + $params,
                0,
                $sweep->size
            );
        }
        return array_values($rows);
    }

    /**
     * The rows of one window, as a condition, so the probe can start from them.
     *
     * @param stdClass $sweep The run.
     * @param array $from The cursor the window started after.
     * @param stdClass $last The window's last row.
     * @return array [SQL condition, named parameters]
     */
    private static function window_rows_sql(stdClass $sweep, array $from, stdClass $last): array {
        [$filter, $params] = self::cm_filter($sweep->options);
        if (!$sweep->incremental) {
            return ["id > :fromid AND id <= :toid $filter", ['fromid' => $from['id'], 'toid' => (int) $last->id] + $params];
        }
        // The plain range conjunct is redundant, but it is what lets PostgreSQL range-scan the
        // (timecreated, id) index: the OR-shaped keyset predicates alone are not index conditions.
        return [
            "timecreated >= :fromtlow AND timecreated <= :tothigh
             AND (timecreated > :fromt OR (timecreated = :fromtsame AND id > :fromid))
             AND (timecreated < :tot OR (timecreated = :totsame AND id <= :toid)) $filter",
            [
                'fromtlow' => $from['t'],
                'tothigh' => (int) $last->t,
                'fromt' => $from['t'],
                'fromtsame' => $from['t'],
                'fromid' => $from['id'],
                'tot' => (int) $last->t,
                'totsame' => (int) $last->t,
                'toid' => (int) $last->id,
            ] + $params,
        ];
    }

    /**
     * Where a row of a window sits in the walk, as a cursor.
     *
     * @param stdClass $row A window row.
     * @return array ['t' => time, 'id' => id]
     */
    private static function position(stdClass $row): array {
        return ['t' => (int) $row->t, 'id' => (int) $row->id];
    }

    /**
     * The cursor to stop at before a learner: just before the learner's first row in the window.
     *
     * Everything before that row belongs to learners already handled, and handling one again is
     * harmless, so resuming there loses nothing.
     *
     * @param array $window The window's rows.
     * @param int $firstrow The index of the learner's first row.
     * @param array $from The cursor the window started after.
     * @return array The cursor.
     */
    private static function cursor_before(array $window, int $firstrow, array $from): array {
        return $firstrow > 0 ? self::position($window[$firstrow - 1]) : $from;
    }

    /**
     * The learners of a window in walk order, each with the index of their first row.
     *
     * @param array $window The window's rows.
     * @return array "cmid:userid" => [cmid, userid, first row index]
     */
    private static function window_learners(array $window): array {
        $learners = [];
        foreach ($window as $index => $row) {
            $key = $row->cmid . ':' . $row->userid;
            if (!isset($learners[$key])) {
                $learners[$key] = [(int) $row->cmid, (int) $row->userid, $index];
            }
        }
        return $learners;
    }

    /**
     * Merge the duplicate completion rows of the learners in each window of the completion table.
     *
     * @param stdClass $sweep The run.
     * @param array $cursor Where to start: ['t' => time, 'id' => id].
     * @param array $summary The run's summary, updated in place.
     * @return array|null The cursor to resume after when the run stopped, null when the walk finished.
     */
    private static function sweep_duplicates(stdClass $sweep, array $cursor, array &$summary): ?array {
        global $DB;
        $dryrun = (bool) $sweep->options['dryrun'];
        // A learner whose rows span windows is merged once per run.
        $handled = [];
        while (true) {
            if (($sweep->stop)()) {
                return $cursor;
            }
            $window = self::read_window($sweep, $cursor);
            if (!$window) {
                return null;
            }
            $summary['windows']++;
            $last = end($window);

            // From the window's learners outward: every completion row each of them has.
            [$rowsql, $params] = self::window_rows_sql($sweep, $cursor, $last);
            $dupes = [];
            $rows = $DB->get_recordset_sql(
                "SELECT c.cmid, c.userid
                   FROM (SELECT DISTINCT cmid, userid
                           FROM {flexbook_completion}
                          WHERE $rowsql) w
                   JOIN {flexbook_completion} c ON c.cmid = w.cmid AND c.userid = w.userid
               GROUP BY c.cmid, c.userid
                 HAVING COUNT(1) > 1",
                $params
            );
            foreach ($rows as $row) {
                $dupes[$row->cmid . ':' . $row->userid] = true;
            }
            $rows->close();

            foreach (self::window_learners($window) as $key => [$cmid, $userid, $firstrow]) {
                if (!isset($dupes[$key]) || isset($handled[$key])) {
                    continue;
                }
                if (($sweep->late)()) {
                    return self::cursor_before($window, $firstrow, $cursor);
                }
                $handled[$key] = true;
                $summary['pairs']++;
                // One learner's bad row must not leave every later pair unmerged until the next run.
                try {
                    $removed = self::merge_rows($cmid, $userid, $dryrun, $sweep->report);
                } catch (\Throwable $e) {
                    self::note_failure($summary, $sweep->report, $cmid, $userid, $e, false);
                    continue;
                }
                if ($removed === null) {
                    $summary['skipped']++;
                    $summary['retry'][$key] = ['post' => false];
                    continue;
                }
                $summary['deduped'] += $removed;
                if ($removed > 0 && !$dryrun) {
                    try {
                        self::after_commit($cmid, $userid, $summary);
                    } catch (\Throwable $e) {
                        // The merge is committed; only the grade, outcome and completion work is owed.
                        self::note_failure($summary, $sweep->report, $cmid, $userid, $e, true);
                    }
                }
            }

            $cursor = self::position($last);
            if ($sweep->options['checkpoint']) {
                ($sweep->options['checkpoint'])($cursor, $summary['retry']);
            }
            if (count($window) < $sweep->size) {
                return null;
            }
        }
    }

    /**
     * Count, report and queue for retry a learner whose merge threw.
     *
     * @param array $summary The run's summary, updated in place.
     * @param callable|null $report Called as $report(string $message).
     * @param int $cmid The course module id.
     * @param int $userid The learner.
     * @param \Throwable $e What was thrown.
     * @param bool $post Whether the rows were already merged and only the post-commit work failed.
     * @return void
     */
    private static function note_failure(array &$summary, ?callable $report, int $cmid, int $userid, \Throwable $e, bool $post) {
        $summary['failed']++;
        $summary['retry'][$cmid . ':' . $userid] = ['post' => $post];
        self::report_failure($report, $cmid, $userid, $e);
    }

    /**
     * Report a pair whose merge threw.
     *
     * @param callable|null $report Called as $report(string $message).
     * @param int $cmid The course module id.
     * @param int $userid The learner.
     * @param \Throwable $e What was thrown.
     * @return void
     */
    private static function report_failure(?callable $report, int $cmid, int $userid, \Throwable $e) {
        if ($report) {
            $report(sprintf('[FAIL] cmid=%d userid=%d  %s: %s', $cmid, $userid, get_class($e), $e->getMessage()));
        }
    }

    /**
     * What follows a committed merge, outside the learner's lock, as save_progress() does it.
     *
     * The grade from the stored XP, the outcomes (the union can earn one neither row had), and core's
     * activity completion. Everything is derived from the committed row, re-read here, so running it
     * again is harmless; that is what lets a learner whose post-commit work failed be retried with
     * this alone.
     *
     * @param int $cmid The course module id.
     * @param int $userid The learner.
     * @param array $summary The run's summary, updated in place.
     * @return void
     */
    private static function after_commit(int $cmid, int $userid, array &$summary) {
        global $CFG;

        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm || !util::read_progress_from_primary($cmid, $userid)) {
            return;
        }
        $totalmax = (float) array_sum(util::get_completion_inputs($cmid)['items']);
        learner_results::derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);
        if ((int) $cm->completion !== COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        $summary['stateupdated']++;
    }

    /**
     * Merge one learner's completion rows in one activity into the oldest, then do the work after it.
     *
     * The merge itself is {@see self::merge_rows()}; after the commit and outside the lock, as
     * save_progress() does it, the grade is written from the merged XP, the outcomes are rated and
     * activity completion is re-derived.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @param bool $dryrun When true, report and write nothing.
     * @param callable|null $report Called as $report(string $message).
     * @return int|null The number of rows removed (0 when there was nothing to merge), or null
     *                  when the learner's lock was busy and the pair was left for the next run.
     */
    public static function merge_pair(int $cmid, int $userid, bool $dryrun = false, ?callable $report = null): ?int {
        $removed = self::merge_rows($cmid, $userid, $dryrun, $report);
        if ($removed && !$dryrun) {
            $summary = self::empty_summary();
            self::after_commit($cmid, $userid, $summary);
        }
        return $removed;
    }

    /**
     * Merge the rows of every learner who has more than one in an activity, for the upgrade that makes the pair unique.
     *
     * Only the rows: what follows a merge ({@see self::settle()}) is queued for cron, and before the first merge. A
     * learner whose lock stays busy, or whose merge fails, stops the upgrade with the pair named, because the index
     * cannot be built over two rows and choosing one of them would lose what the other holds; the next attempt no
     * longer finds the learners merged by then, and their work has to be on the queue already.
     *
     * @param callable|null $report Called as $report(string $message).
     * @return array [course module id, user id] of each learner merged.
     */
    public static function merge_every_duplicate(?callable $report = null): array {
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
                $removed = self::merge_rows($cmid, $userid, false, $report);
            } catch (\Throwable $e) {
                throw new \moodle_exception(
                    'duplicateprogress',
                    'mod_flexbook',
                    '',
                    (object) ['cmid' => $cmid, 'userid' => $userid],
                    $e->getMessage()
                );
            }
            if ($removed === null) {
                throw new \moodle_exception(
                    'duplicateprogress',
                    'mod_flexbook',
                    '',
                    (object) ['cmid' => $cmid, 'userid' => $userid],
                    'lock busy'
                );
            }
        }
        return $pairs;
    }

    /**
     * Do what follows a merge for the learners merge_every_duplicate() queued, one failing learner not stopping the rest.
     *
     * @param array $pairs [course module id, user id] pairs.
     * @param callable|null $report Called as $report(string $message).
     * @return void
     * @throws \Throwable The last failure, once every learner has been tried.
     */
    public static function settle(array $pairs, ?callable $report = null): void {
        $summary = self::empty_summary();
        $failure = null;
        foreach ($pairs as [$cmid, $userid]) {
            if ((int) $userid <= 0) {
                // A row an old restore stored for a user it could not map: nobody's grade.
                continue;
            }
            try {
                self::after_commit((int) $cmid, (int) $userid, $summary);
            } catch (\Throwable $e) {
                self::note_failure($summary, $report, (int) $cmid, (int) $userid, $e, true);
                $failure = $e;
            }
        }
        if ($failure) {
            throw $failure;
        }
    }

    /**
     * The locked half of merge_pair(): the merge itself, committed, with nothing after it.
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
     * @param bool $dryrun When true, report and write nothing.
     * @param callable|null $report Called as $report(string $message).
     * @return int|null The number of rows removed, or null when the learner's lock was busy.
     */
    private static function merge_rows(int $cmid, int $userid, bool $dryrun, ?callable $report): ?int {
        global $DB;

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
               tombstone as its detail, so the next merge decides the same way. */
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
            if ($lock) {
                $lock->release();
            }
        }
        return count($rows);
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

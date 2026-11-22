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
 * Merge duplicate flexbook_completion rows from the command line.
 *
 * The same merge the scheduled task makes, for one activity, one course or the whole site, without
 * moving the task's watermark, cursor or retry list.
 *
 * Usage:
 *   php cli/reconcile_completion.php --dry-run
 *   php cli/reconcile_completion.php --full
 *   php cli/reconcile_completion.php --courseid=45 --full
 *   php cli/reconcile_completion.php --help
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    [
        'help' => false,
        'dry-run' => false,
        'instanceid' => 0,
        'cmid' => 0,
        'courseid' => 0,
        'since' => '',
        'full' => false,
        'time-limit' => 0,
        'max-windows' => 0,
    ],
    [
        'h' => 'help',
        'd' => 'dry-run',
    ]
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if ($options['help']) {
    echo "Merge duplicate Flexbook completion rows (flexbook_completion).

A learner can end up with two completion rows for one activity when the existence check before the
insert was answered by a read replica that had not seen the first row yet. Each learner's rows are
merged into the oldest: completed items and details are unioned, XP and the percentage recomputed,
the earliest completion and reached-the-end instants kept, and the removed rows' logs repointed.
The grade, the outcomes and core activity completion are then re-derived for the learner, as a save
would. Safe to run repeatedly.

Activity completion is always re-derived after a merge, as a learner's save would. There is no
switch for it: mod_interactivevideo's --update-completion-state makes that opt-in for its own
repair pass, which this plugin does not have.

By default a run is incremental: it looks only at learners with a completion row created since the
scheduled task's last completed run, less a day. Before the task has ever completed, and with
--full, it looks at everyone. The command line never moves the task's watermark, cursor or retry list.

Options:
  -h, --help            Print this help.
  -d, --dry-run         Report what would be merged without writing anything.
      --courseid=N      Limit to every Flexbook in one course.
      --instanceid=N    Limit to one Flexbook, by its instance id (flexbook.id).
      --cmid=N          Limit to one Flexbook, by its course module id (course_modules.id), which is
                        what flexbook_completion.cmid holds and what the [DEDUPE], [SKIP] and [FAIL]
                        lines print. Not the instance id, unlike mod_interactivevideo's option of
                        the same name. Give at most one of --courseid, --instanceid and --cmid.
      --since=T         Only learners with a completion row created after T: a unix time, or
                        YYYY-MM-DD (midnight, server timezone). Overrides the watermark.
      --full            Ignore the watermark and look at every learner.
      --time-limit=S    Stop after S seconds and print where it stopped (0 = no limit).
      --max-windows=N   Stop after reading N windows of 1000 rows and print where it stopped (0 = no
                        cap, the default). The site setting reconcilemaxwindows caps the scheduled
                        task only; this flag sets the cap of this run instead.

Exits with status 1 when any learner's merge failed.

Examples:
  php cli/reconcile_completion.php --dry-run
  php cli/reconcile_completion.php --full --time-limit=1800
  php cli/reconcile_completion.php --full --max-windows=200
  php cli/reconcile_completion.php --instanceid=123 --full
  php cli/reconcile_completion.php --cmid=456 --dry-run
  php cli/reconcile_completion.php --courseid=45 --since=2026-10-01
";
    exit(0);
}

try {
    $reconcile = \mod_flexbook\completion_reconciler::options_from_cli($options);
} catch (moodle_exception $e) {
    cli_error($e->getMessage());
}
$dryrun = $reconcile['dryrun'];
if ($reconcile['cmids'] === []) {
    cli_writeln('No Flexbooks in this course; nothing to do.');
    exit(0);
}

if ($dryrun) {
    cli_heading('Merge duplicate Flexbook completion rows (DRY RUN, nothing will be written)');
} else {
    cli_heading('Merge duplicate Flexbook completion rows');
}
cli_writeln($reconcile['since'] > 0 ? '  Rows created since ' . userdate($reconcile['since']) : '  Every learner');

$summary = \mod_flexbook\completion_reconciler::reconcile(
    $reconcile,
    function ($message) {
        cli_writeln('  ' . $message);
    }
);

cli_heading('Summary');
cli_writeln("  Duplicated pairs:     {$summary['pairs']}");
cli_writeln("  Rows merged away:     {$summary['deduped']}");
cli_writeln("  Completion refreshed: {$summary['stateupdated']}");
cli_writeln("  Skipped (rerun):      {$summary['skipped']}");
cli_writeln("  Failed (see [FAIL]):  {$summary['failed']}");
cli_writeln("  Windows read:         {$summary['windows']}");
if ($summary['stopped']) {
    cli_writeln("  Stopped by --time-limit or --max-windows after row id {$summary['cursor']['id']}; "
        . "the rows after it were not examined.");
}
if ($dryrun) {
    cli_writeln('  (dry run, nothing was written)');
}

exit($summary['failed'] > 0 ? 1 : 0);

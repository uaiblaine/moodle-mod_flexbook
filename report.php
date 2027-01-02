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
 * Learner progress report for a Flexbook activity
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT); // Course_module ID.
$cm = get_coursemodule_from_id('flexbook', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);

require_login($course, false, $cm);

$moduleinstance = $DB->get_record('flexbook', ['id' => $cm->instance], '*', MUST_EXIST);
$context = \context_module::instance($cm->id);

// 1. Access and Page Setup.
\mod_interactivevideo\report_helper::validate_access('mod_flexbook', $context, $course, $cm);

/* The group the menu shows, which core decides from the request, the session and the group mode;
   get_report_data decides the same again for the data, since that request can be sent without this page. */
$group = \mod_flexbook\util::resolve_report_group($cm, $context, (int) groups_get_activity_group($cm, true));

/* Hybrid mode, as in mod_interactivevideo (its docs/report-paging.md, P1): up to its reportmaxlearners
   setting the table loads its whole population through mod_flexbook_get_report_data, which refuses above
   it; above it the table pages on the server through mod_flexbook_get_report_page. 0 means no limit, and
   then nothing is counted. */
$servermode = \mod_interactivevideo\local\report_population::too_large((int) $course->id, $group);
$reportmodule = \mod_flexbook\local\report_descriptor::get();

// Get content types for requirements setup.
$contenttypes = \mod_flexbook\util::get_all_activitytypes();
\mod_interactivevideo\report_helper::setup_page_requirements(
    $moduleinstance,
    'mod_flexbook',
    $cm,
    $course,
    $context,
    $contenttypes
);

// 2. Data Preparation.
$reportdata = \mod_interactivevideo\report_helper::get_standard_report_items(
    'mod_flexbook',
    $moduleinstance,
    '\\mod_flexbook\\util',
    $context,
    $cm
);
$items = $reportdata['items'];
$allitems = $reportdata['allitems'];
$data = \mod_interactivevideo\report_helper::prepare_template_data('mod_flexbook', $cm, $moduleinstance, $course, $context, $items);

$data['reporttable']['export'] = \mod_interactivevideo\local\report_export::template_context(
    $cm,
    $group,
    $servermode,
    $reportmodule
);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_flexbook/pagenav', $data['pagenav']);

// Add containers data (module specific).
// The HEX flags of embed.php: the textarea decodes any entity printed into it, which would break the JSON or turn
// text an author wrote as an entity into markup.
$jsonflags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$data['reporttable']['containers'] = [
    ['id' => 'itemsdata', 'content' => json_encode($allitems, $jsonflags)],
    ['id' => 'doptions', 'content' => json_encode($moduleinstance->displayoptions, $jsonflags)],
    ['id' => 'contenttypes', 'content' => json_encode($contenttypes, $jsonflags)],
];
$data['reporttable']['moodleversion'] = $CFG->branch;

echo $OUTPUT->render_from_template('mod_flexbook/reporttable', $data['reporttable']);

$PAGE->requires->js_call_amd('mod_flexbook/report', "init", [[
    'cmid' => $cm->id,
    'flexbook' => $cm->instance,
    'groupid' => $group,
    'grademax' => $moduleinstance->grade,
    'itemids' => array_column($items, 'id'),
    'completionpercentage' => $moduleinstance->completionpercentage,
    'courseid' => $course->id,
    'name' => format_string($moduleinstance->name),
    'access' => [
        'canedit' => \mod_flexbook\local\coursestaff::is_staff($context, 'mod/flexbook:editreport'),
        'canview' => \mod_flexbook\local\coursestaff::is_staff($context, 'mod/flexbook:viewreport'),
    ],
    'iseditor' => \mod_flexbook\local\coursestaff::is_staff($context, 'mod/flexbook:edit'),
    // The table pages on the server: get_report_data would refuse its rows.
    'servermode' => $servermode,
    'pageservice' => $reportmodule->page_service(),
    // The largest population a content type's displayReportView() is handed whole.
    'maxlearners' => \mod_interactivevideo\local\report_population::max_learners(),
    // The column headers' start controls show once any learner has progress, as the rows would show.
    'hascompletion' => $servermode && $reportmodule->has_completion($cm),
    // Interaction columns sort in the browser only, and only up to interaction_sort_max().
    'interactionsort' => !$servermode
        && \mod_interactivevideo\local\report_population::interaction_sort_allowed((int) $course->id, $group),
    // The sorts the server applies; every other column is not sortable in server mode.
    'sortable' => \mod_flexbook\local\report_descriptor::sortable_columns($context),
]]);

echo $OUTPUT->footer();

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
 * View flexbook instance
 *
 * @package    mod_flexbook
 * @copyright  2024 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');

// Course module id.
$id = optional_param('id', 0, PARAM_INT);
$moment = optional_param('t', 0, PARAM_INT);
// Activity instance id.
$i = optional_param('i', 0, PARAM_INT);
$iframe = optional_param('iframe', 0, PARAM_INT);
$embed = optional_param('embed', 0, PARAM_INT);
$preview = optional_param('preview', 0, PARAM_INT);
if ($id) {
    $cm = get_coursemodule_from_id('flexbook', $id, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $moduleinstance = $DB->get_record('flexbook', ['id' => $cm->instance], '*', MUST_EXIST);
} else {
    $moduleinstance = $DB->get_record('flexbook', ['id' => $i], '*', MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $moduleinstance->course], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('flexbook', $moduleinstance->id, $course->id, false, MUST_EXIST);
}

$getcompletion = true;
$modulecontext = context_module::instance($cm->id);

/*
 * Settled before require_login() so that a redirect to the login page stores this page's own URL in
 * $SESSION->wantsurl rather than the whole incoming query string. The page sets its url again below
 * with the display options; this early call exists only to keep the credential out of the session.
 */
$PAGE->set_url('/mod/flexbook/view.php', ['id' => $cm->id]);

if ($iframe) {
    /*
     * optional_param, not required_param: the app serves cached template HTML, so for a while after
     * an upgrade the web view still requests this page with no key at all. Falling through to
     * require_login() below sends those to the login page, which is recoverable; a missingparam
     * exception is not.
     */
    $embedkey = optional_param('key', '', PARAM_ALPHANUMEXT);
    if (!isloggedin() && $embedkey !== '') {
        try {
            \mod_flexbook\output\mobile::login_with_embed_key($embedkey, $cm->id);
        } catch (moodle_exception $e) {
            /*
             * A key that will not redeem is not a reason to answer a learner with an exception
             * page. The app caches the HTML a key was minted into and reloads it, so the second
             * visit presents a key the first visit already spent -- by design, since the key is
             * single use. Falling through to require_login() does the right thing in both places
             * it can land: a web view holding a session renders the page, and one without gets the
             * login page, which a learner can act on.
             *
             * Every other refusal arrives here too -- expired, wrong address, an administrator,
             * plain http, web services switched off -- and for a learner the answer is the same in
             * all of them.
             *
             * Deliberately silent rather than debugging(). That call means "a developer made a
             * mistake", and both PHPUnit and Behat fail a test that triggers one; a spent key on a
             * second visit is ordinary operation and would turn every such visit into a failed
             * test. The refusals worth shouting about are configuration, and an admin sees those
             * on the site itself rather than through a learner's page load.
             */
            unset($e);
        }
    } else {
        // Spend it anyway. An unspent key stays replayable from the access log for its full minute.
        \mod_flexbook\output\mobile::discard_embed_key($embedkey);
    }
}

require_login($course, true, $cm);

// Get cm_info object to access cached customdata.
$modinfo = get_fast_modinfo($course);
$cm = $modinfo->get_cm($cm->id);

// Require capability to view interactive video.
if (!has_capability('mod/flexbook:view', $modulecontext)) {
    // Redirect to course view.
    redirect(
        new moodle_url('/course/view.php', ['id' => $course->id]),
        get_string('nopermissiontoview', 'mod_flexbook'),
        5,
        \core\output\notification::NOTIFY_ERROR
    );
}

if ($moduleinstance->displayoptions) {
    $moduleinstance->displayoptions = json_decode($moduleinstance->displayoptions, true);
} else {
    $moduleinstance->displayoptions = [];
}

if (!isset($moduleinstance->displayoptions['limitedwidth'])) {
    $moduleinstance->displayoptions['limitedwidth'] = 1;
}

// Get display options from url parameters.
// Dark mode.
$dmode = optional_param('dm', null, PARAM_INT);
$dfmode = optional_param('df', null, PARAM_INT);
if ($dmode !== null) {
    $moduleinstance->displayoptions['darkmode'] = $dmode;
}
if ($dmode === 1) {
    $dfmode = 1;
}
// Distraction free mode.
if ($dfmode !== null) {
    $moduleinstance->displayoptions['distractionfreemode'] = $dfmode;
}

if (!isset($moduleinstance->displayoptions['distractionfreemode'])) {
    $moduleinstance->displayoptions['distractionfreemode'] = 1;
}

if ($iframe) {
    $moduleinstance->displayoptions['darkmode'] = 0;
    $moduleinstance->displayoptions['distractionfreemode'] = 1;
    $PAGE->add_body_class('iframe mobiletheme');
    $getcompletion = false;
    /*
     * This is the one request that can carry a credential in its query string, and Moodle sends no
     * Referrer-Policy by default, so every subresource the page loads would put that query string in
     * a Referer header. Set before any output; core reads it in send_headers().
     */
    if (empty($CFG->referrerpolicy) || $CFG->referrerpolicy === 'default') {
        $CFG->referrerpolicy = 'strict-origin';
    }
}

if ($embed) {
    $PAGE->add_body_class('embed-mode bg-dark showcontrols');
    $moduleinstance->displayoptions['distractionfreemode'] = 1;
}

if ($preview && has_capability('mod/flexbook:edit', $modulecontext)) {
    $PAGE->add_body_class('preview-mode');
}

if (optional_param('mobileapp', 0, PARAM_INT)) {
    $PAGE->set_pagelayout('embedded');
    $PAGE->add_body_class('mobiletheme mobileapp');
}

$PAGE->add_body_class('path-mod-interactivevideo');

$contentoptions = \mod_flexbook\util::get_all_activitytypes();
// Keyed by the course module id, which is what flexbook_items.cmid holds and what every other
// reader of this cache uses. Passing the instance id here served, and stored, another activity's
// interactions whenever some course module id happened to equal this instance id.
$interactions = \mod_flexbook\util::get_items($cm->id, $modulecontext->id);

// Enable jQuery UI.
$PAGE->requires->jquery_plugin('ui-css');

if ($cm->completion != COMPLETION_TRACKING_NONE) {
    $cmcompletion = new completion_info($course);
}

// Log view.
if (!$preview) {
    $event = \mod_flexbook\event\course_module_viewed::create([
        'objectid' => $moduleinstance->id,
        'context' => $modulecontext,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('flexbook', $moduleinstance);
    $event->trigger();

    // Set view completion.
    if ($cm->completionview == COMPLETION_VIEW_REQUIRED) {
        $cmcompletion = new completion_info($course);
        $cmcompletion->set_module_viewed($cm);
    }
} else {
    $getcompletion = false;
}

if ($cm->completion == COMPLETION_TRACKING_NONE) {
    $getcompletion = false;
}

// Add body class to display editor view vs student view.
if (has_capability('mod/flexbook:edit', $modulecontext)) {
    $PAGE->add_body_class('editorview');
}

// Toggle dark-mode.
if ($moduleinstance->displayoptions['darkmode'] && $moduleinstance->displayoptions['distractionfreemode'] != 0) {
    $PAGE->add_body_class('darkmode bg-dark');
}

// Force theme.
$ft = optional_param('forcetheme', null, PARAM_TEXT);
if ((isset($moduleinstance->displayoptions['theme']) && $moduleinstance->displayoptions['theme'] != '') || $ft) {
    $PAGE->force_theme($ft ?? $moduleinstance->displayoptions['theme']);
}

// Get completion information.
$completion = null;
if ($getcompletion) {
    $completionstate = $cmcompletion->internal_get_state($cm, $USER->id, true);
    $completiondetails = \core_completion\cm_completion_details::get_instance($PAGE->cm, $USER->id);
    // If moodle version is 4.4 or below, use new completion information.
    if ($CFG->branch < 404) {
        $completion = $OUTPUT->activity_information($PAGE->cm, $completiondetails, []);
    } else {
        $activitycompletion = new \core_course\output\activity_completion($PAGE->cm, $completiondetails);
        $output = $PAGE->get_renderer('core');
        $activitycompletiondata = (array) $activitycompletion->export_for_template($output);
        if ($activitycompletiondata["hascompletion"]) {
            $completion = $OUTPUT->render_from_template('core_course/activity_info', $activitycompletiondata);
        }
    }
    $completed = $completiondetails->get_overall_completion();
}

// Display options based on completion.
if (isset($completed) && $completed) {
    $appearance = $moduleinstance->displayoptions['aftercompletion'] ?? [];
    $behavior = $moduleinstance->displayoptions['aftercompletionbehavior'] ?? [];
} else {
    $appearance = $moduleinstance->displayoptions['beforecompletion'] ?? [];
    $behavior = $moduleinstance->displayoptions['beforecompletionbehavior'] ?? [];
}

foreach ($appearance as $key => $value) {
    $moduleinstance->displayoptions[$key] = $value;
}

foreach ($behavior as $key => $value) {
    $moduleinstance->displayoptions[$key] = $value;
}

unset(
    $moduleinstance->displayoptions['beforecompletion'],
    $moduleinstance->displayoptions['beforecompletionbehavior'],
    $moduleinstance->displayoptions['aftercompletion'],
    $moduleinstance->displayoptions['aftercompletionbehavior']
);

// Check if this activity is associated with other activities' availability.
if ($cm->completion != COMPLETION_TRACKING_NONE && (!isset($completed) || !$completed)) {
    $withavailability = !empty($CFG->enableavailability) && core_availability\info::completion_value_used($course, $cm->id);
    if ($withavailability == 1) {
        $PAGE->add_body_class('withavailability');
    }
}

// Toggle distraction-free mode.
if ($moduleinstance->displayoptions['distractionfreemode'] == 1) {
    $PAGE->activityheader->disable(); // Disable activity header.
    $PAGE->set_pagelayout('embedded');
    $PAGE->add_body_class('distraction-free');
} else {
    $PAGE->add_body_class('default-mode');
    if ($moduleinstance->displayasstartscreen == 1 || $moduleinstance->displayoptions['showdescriptiononheader'] == 0) {
        // Don't repeat the description in the header unless it is specifically requested.
        $PAGE->activityheader->set_attrs(['description' => '']);
    }
    $moduleinstance->displayoptions['darkmode'] = 0;
}

if (!empty($moduleinstance->displayoptions['kidtheme'])) {
    $PAGE->add_body_class('kidtheme');
}

$noratio = empty($moduleinstance->displayoptions['aspectratio']);
if ($noratio && empty($moduleinstance->displayoptions['limitedwidth'])) {
    $PAGE->add_body_class('fb-full-width');
}


$PAGE->set_url('/mod/flexbook/view.php', [
    'id' => $cm->id,
]);

$PAGE->set_title(format_string($moduleinstance->name));
$PAGE->set_heading(format_string($moduleinstance->name));
$PAGE->set_context($modulecontext);

// Get end screen content.
$endcontent = file_rewrite_pluginfile_urls(
    $moduleinstance->endscreentext,
    'pluginfile.php',
    $modulecontext->id,
    'mod_flexbook',
    'endscreentext',
    0
);

$endcontent = format_text($endcontent, FORMAT_HTML, [
    'context' => $modulecontext,
    'noclean' => true,
    'overflowdiv' => true,
    'para' => false,
]);

// Fetch grade item.
$gradeitem = grade_item::fetch([
    'iteminstance' => $moduleinstance->id,
    'itemtype' => 'mod',
    'itemmodule' => 'flexbook',
    'itemnumber' => 0,
]);

$PAGE->add_body_class($CFG->branch >= 500 ? ' bs-5' : '');
$PAGE->add_body_class('flexbooktype-' . $moduleinstance->type);

// Use Bootstrap icons instead of fontawesome icons to avoid issues fontawesome icons support in Moodle 4.1.
$PAGE->requires->css(new moodle_url('/mod/interactivevideo/libraries/bootstrap-icons/bootstrap-icons.min.css'));
$PAGE->requires->js(
    new moodle_url('/mod/interactivevideo/libraries/confetti/confetti.browser.min.js'),
    true
);

echo $OUTPUT->header();

// Display page navigation.
$courseindex = '';
$rendernav = true;
if (!$moduleinstance->displayoptions['distractionfreemode']) {
    $rendernav = false;
}
if ($iframe || $embed) {
    $rendernav = false;
}
if ($rendernav) {
    $courseindex = isset($moduleinstance->displayoptions['courseindex']) && $moduleinstance->displayoptions['courseindex'] ?
        core_course_drawer() : '';
    // Understanding the course format: singlepage or multiplepages.
    $format = course_get_format($course);
    if (
        $format->get_course_display() == COURSE_DISPLAY_MULTIPAGE &&
        !$format->show_editor()
    ) {
        if ($CFG->branch >= 404) { // Section.php started to exist in Moodle 4.4.
            $returnurl = new moodle_url('/course/section.php', [
                'id' => $cm->section,
            ]);
        } else {
            $modinfo = get_fast_modinfo($course);
            $returnurl = new moodle_url('/course/view.php', [
                'id' => $course->id,
                'section' => $modinfo->get_cm($cm->id)->sectionnum,
            ]);
        }
    } else {
        $returnurl = new moodle_url('/course/view.php', ['id' => $course->id]);
    }

    // Render primary navigation.
    $primary = new core\navigation\output\primary($PAGE);
    $primarymenu = $primary->export_for_template();

    $allowdeleteprogress = $moduleinstance->displayoptions['allowdeleteprogress'] ?? 0;

    $datafortemplate = [
        "cmid" => $cm->id,
        "instance" => $cm->instance,
        "contextid" => $modulecontext->id,
        "courseid" => $course->id,
        "darkmode" => $moduleinstance->displayoptions['darkmode'] == '1',
        "returnurl" => $returnurl,
        "completion" => $completion,
        "manualcompletion" => $cm->completion == 1,
        "canedit" => has_capability('mod/flexbook:edit', $modulecontext),
        "settingurl" => has_capability('mod/flexbook:edit', $modulecontext)
            ? new moodle_url('/course/modedit.php', ['update' => $cm->id]) : '',
        "reporturl" => has_capability('mod/flexbook:viewreport', $modulecontext)
            ? new moodle_url('/mod/flexbook/report.php', ['id' => $cm->id]) : '',
        "interactionsurl" => has_capability('mod/flexbook:edit', $modulecontext)
            ? new moodle_url('/mod/flexbook/interactions.php', ['id' => $cm->id]) : '',
        "useravatar" => $primarymenu['user'],
        "completed" => isset($completed) && $completed,
        "completedpass" => isset($completionstate)
            && ($completionstate == COMPLETION_COMPLETE_PASS || $completionstate == COMPLETION_COMPLETE),
        "completedfail" => isset($completionstate) && $completionstate == COMPLETION_COMPLETE_FAIL,
        "viewurl" => '',
        "backupurl" => has_capability('moodle/backup:backupactivity', $modulecontext) ? new moodle_url(
            '/backup/backup.php',
            [
                'cm' => $cm->id,
                'id' => $course->id,
            ]
        ) : '',
        "restoreurl" => has_capability('moodle/restore:restoreactivity', $modulecontext) ? new moodle_url(
            '/backup/restorefile.php',
            ['contextid' => $modulecontext->id]
        ) : '',
        "bs" => $CFG->branch >= 500 ? '-bs' : '',
        "hascourseindex" => !empty($courseindex),
        "allowdeleteprogress" => $allowdeleteprogress && !is_guest($modulecontext),
    ];
    echo $OUTPUT->render_from_template('mod_flexbook/pagenav', $datafortemplate);
}

// Get user progress.
[$progress, $new] = mod_flexbook\util::get_progress(
    $cm->id,
    $USER->id,
    $course->id,
    $preview && has_capability('mod/flexbook:edit', $modulecontext) ? true : false
);

// Display player.
$datafortemplate = [
    "darkmode" => $moduleinstance->displayoptions['darkmode'] == '1',
    "displayasstartscreen" => $moduleinstance->displayasstartscreen,
    "hasintro" => !empty($moduleinstance->intro) && trim(html_to_text($moduleinstance->intro)) !== '',
    "intro" => format_module_intro('flexbook', $moduleinstance, $cm->id),
    "hasendscreentext" => !empty($moduleinstance->endscreentext),
    "endscreentext" => $endcontent,
    "html5" => $moduleinstance->type == 'html5video' ? true : false,
    "title" => format_string($moduleinstance->name),
    "displayoptions" => $moduleinstance->displayoptions,
    "completed" => isset($completed) && $completed,
    "bs" => $CFG->branch >= 500 ? '-bs' : '',
    "courseindex" => $courseindex,
    "hascourseindex" => !empty($courseindex) && $rendernav,
    "new" => $new,
    "firstname" => $USER->firstname,
];

// Get poster image.
if (!empty($cm->customdata['posterimage'])) {
    $datafortemplate['posterimage'] = $cm->customdata['posterimage'];
}

// Items.
$items = mod_flexbook\util::get_items($cm->id, $modulecontext->id);

$datafortemplate['containers'] = [
    ['id' => 'sequence', 'content' => $moduleinstance->sequence],
    ['id' => 'doptions', 'content' => json_encode($moduleinstance->displayoptions)],
    ['id' => 'annotations', 'content' => json_encode($items)],
    ['id' => 'contenttypes', 'content' => json_encode($contentoptions)],
    ['id' => 'progress', 'content' => json_encode($progress)],
];
$datafortemplate['moodleversion'] = $CFG->branch;

echo $OUTPUT->render_from_template('mod_flexbook/canvas/player', $datafortemplate);

$PAGE->requires->js_call_amd('mod_flexbook/view', 'init', [[
    'cmid' => $cm->id, // Course module id from coursemodule table.
    'flexbook' => $cm->instance, // Activity id from flexbook table.
    'courseid' => $course->id,
    'userid' => $preview ? 1 : $USER->id, // User id.
    'completionpercentage' => $moduleinstance->completionpercentage, // Completion condition percentage.
    'gradeiteminstance' => $gradeitem ? $gradeitem->iteminstance : 0, // Grade item instance from grade_items table.
    'grademax' => $gradeitem ? $gradeitem->grademax : 0, // Grade item maximum grade, which is set in mod_form.
    'extendedcompletion' => $moduleinstance->extendedcompletion, // Extended completion settings.
    'isPreviewMode' => $preview && has_capability('mod/flexbook:edit', $modulecontext) ? true : false, // Preview mode.
    'isCompleted' => $datafortemplate['completed'] ?? false, // Completed status.
    'iseditor' => has_capability('mod/flexbook:edit', $modulecontext) ? true : false, // Is editor.
    'isGuest' => isguestuser(),
    'firstname' => $USER->firstname,
    'new' => $new,
]]);

echo $OUTPUT->footer();

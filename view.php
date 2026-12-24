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
require_once(__DIR__ . '/lib.php');

// Course module id.
$id = optional_param('id', 0, PARAM_INT);
$moment = optional_param('t', 0, PARAM_INT);
// Activity instance id.
$i = optional_param('i', 0, PARAM_INT);
$iframe = optional_param('iframe', 0, PARAM_INT);
$embed = optional_param('embed', 0, PARAM_INT);
$previewrequested = (bool) optional_param('preview', 0, PARAM_INT);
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

if ($iframe) {
    /*
     * Settled before require_login() so that, if it redirects to the login page, $SESSION->wantsurl
     * holds this page rather than the whole incoming query string: qualified_me() answers from
     * $PAGE->url once one is set, and this is the one request that can carry a credential. Scoped to
     * the embedded request on purpose -- doing it unconditionally would truncate the return URL of
     * every ordinary visitor, dropping t, dm, df, embed, preview and forcetheme, which the page
     * reads further down, so a link shared to one page of a book came back pointing at its start.
     * The parameters that shape an embedded render are carried across; the key is what gets left
     * behind. The page sets its url again below, after the display options.
     */
    $embedurl = new moodle_url('/mod/flexbook/view.php', ['id' => $cm->id, 'iframe' => 1]);
    if (optional_param('mobileapp', 0, PARAM_INT)) {
        $embedurl->param('mobileapp', 1);
    }
    $PAGE->set_url($embedurl);

    /*
     * optional_param, not required_param: the app serves cached template HTML, so for a while after
     * an upgrade the web view still requests this page with no key at all. Falling through to
     * require_login() below sends those to the login page, which is recoverable; a missingparam
     * exception is not.
     *
     * Everything the key decides lives in the helper so that it can be tested; what happens here is
     * only that it is settled, and settled before require_login(), which is what the helper's
     * refusals fall through to.
     */
    $embedkey = optional_param('key', '', PARAM_ALPHANUMEXT);
    \mod_flexbook\output\mobile::handle_embed_request($embedkey, $cm->id);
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

// Decided once, here, because it skips the view event, the view completion and the progress below.
$preview = \mod_flexbook\util::resolve_preview($previewrequested, $modulecontext);

if ($moduleinstance->displayoptions) {
    $moduleinstance->displayoptions = json_decode($moduleinstance->displayoptions, true);
} else {
    $moduleinstance->displayoptions = [];
}
// Dark mode is a distraction-free option. Activities saved in default mode may still carry it,
// and the start screen popup's embed (distraction-free) would otherwise turn it on.
if (isset($moduleinstance->displayoptions['distractionfreemode']) && !$moduleinstance->displayoptions['distractionfreemode']) {
    $moduleinstance->displayoptions['darkmode'] = 0;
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
     *
     * An allowlist rather than a test for "unset", because most of the values core offers still send
     * the whole URL to a same-origin subresource -- which every asset on this page is. Of the nine
     * in admin/settings/security.php only these three withhold the path; the other six,
     * strict-origin-when-cross-origin among them, would look configured and leak anyway. Raising the
     * policy is per-request and only ever upward, so an admin's choice stands everywhere except on
     * the one page that can carry a credential.
     *
     * Defence in depth: on most paths the key is already spent by the time anything renders. The
     * ones where it is not are a session presenting a key that belongs to somebody else, and a
     * refusal that happens before the key is validated at all -- plain http, or web services off.
     */
    if (!in_array($CFG->referrerpolicy ?? '', ['no-referrer', 'origin', 'strict-origin'], true)) {
        $CFG->referrerpolicy = 'strict-origin';
    }
}

if ($embed) {
    $PAGE->add_body_class('embed-mode bg-dark showcontrols');
    $moduleinstance->displayoptions['distractionfreemode'] = 1;
}

if ($preview) {
    $PAGE->add_body_class('preview-mode');
}

$mobileapp = optional_param('mobileapp', 0, PARAM_INT);
if ($mobileapp) {
    $PAGE->set_pagelayout('embedded');
    $PAGE->add_body_class('mobiletheme mobileapp');
}

$PAGE->add_body_class('path-mod-interactivevideo');

// Start screen only: the page shows just the start screen, and Start opens the book in a popup (an embed iframe).
// Deep links, previews, embeds and the mobile app keep the normal book.
$startscreenonly = !empty($moduleinstance->displayoptions['startscreenonly'])
    && empty($moduleinstance->displayoptions['distractionfreemode'])
    && !$iframe && !$embed && !$preview && !$moment
    && !optional_param('aid', '', PARAM_ALPHANUMEXT)
    && !$mobileapp;
if ($startscreenonly) {
    $PAGE->add_body_class('fb-startscreenonly');
}

// Learner facing: an unactivated content type is dropped outright, so it cannot resolve to a
// renderer here. It is still counted by the completion rule -- see the note in CLAUDE.md.
$contentoptions = \mod_flexbook\util::get_usable_activitytypes();
// Keyed by the course module id, which is what flexbook_items.cmid holds and what every other
// reader of this cache uses. Passing the instance id here served, and stored, another activity's
// interactions whenever some course module id happened to equal this instance id.
$interactions = \mod_flexbook\util::get_items($cm->id, $modulecontext->id);

// Enable jQuery UI.
$PAGE->requires->jquery_plugin('ui-css');

if ($cm->completion != COMPLETION_TRACKING_NONE) {
    $cmcompletion = new completion_info($course);
}

// Log view. The start-screen-only page logs nothing: the popup's iframe logs the view when it opens.
if ($preview) {
    $getcompletion = false;
} else if (!$startscreenonly) {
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
}

if ($cm->completion == COMPLETION_TRACKING_NONE) {
    $getcompletion = false;
}

/* Editor or learner, for every flag of the page below: as staff, since require_login() above admits a teacher whose own
   enrolment lapsed as a temporary guest wherever guest access needs no password, and their role still holds :edit. */
$isstaffeditor = \mod_flexbook\local\coursestaff::is_staff($modulecontext, 'mod/flexbook:edit');
$isstaffreporter = \mod_flexbook\local\coursestaff::is_staff($modulecontext, 'mod/flexbook:viewreport');

// Add body class to display editor view vs student view.
if ($isstaffeditor) {
    $PAGE->add_body_class('editorview');
}

// Toggle dark-mode.
if ($moduleinstance->displayoptions['darkmode'] && $moduleinstance->displayoptions['distractionfreemode'] != 0) {
    $PAGE->add_body_class('darkmode bg-dark');
}

// Force theme: the activity's own, unless the URL names one flexbook_url_theme() allows.
$activitytheme = (string) ($moduleinstance->displayoptions['theme'] ?? '');
$ft = flexbook_url_theme(optional_param('forcetheme', null, PARAM_TEXT), $activitytheme) ?? $activitytheme;
if ($ft !== '') {
    $PAGE->force_theme($ft);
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
    if ($startscreenonly) {
        // The cover has the title, completion and dates.
        $PAGE->activityheader->disable();
    }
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

if ($startscreenonly) {
    // Just the cover. The launch module opens the book in a popup from its button, and redraws it on close.
    echo $OUTPUT->render_from_template(
        'mod_flexbook/cover',
        ['standalone' => true] + \mod_flexbook\local\cover::export($cm, (int) $USER->id)
    );
    $PAGE->requires->js_call_amd('mod_flexbook/launch', 'init');
    echo $OUTPUT->footer();
    die();
}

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
        // Section.php started to exist in Moodle 4.4.
        if ($CFG->branch >= 404) {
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
        "canedit" => $isstaffeditor,
        "settingurl" => $isstaffeditor
            ? new moodle_url('/course/modedit.php', ['update' => $cm->id]) : '',
        "reporturl" => $isstaffreporter
            ? new moodle_url('/mod/flexbook/report.php', ['id' => $cm->id]) : '',
        "interactionsurl" => $isstaffeditor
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
    $preview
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

/* Get poster image. The value is a URL and nothing else — a pluginfile URL this plugin built in
   flexbook_get_coursemodule_info() — but it reaches the chapter panel's background image, a CSS
   context, and Mustache escaping does not close a CSS context: the HTML parser decodes the entity
   before the CSS parser sees the value. Normalised here so anything that is not a URL renders no
   poster rather than reaching an attribute. The start screen is the cover since 1.6.1, and
   \mod_flexbook\local\cover::export() normalises its copy the same way. The same declaration is in
   mod_interactivevideo's view.php, for the same reason. */
if (!empty($cm->customdata['posterimage'])) {
    $datafortemplate['posterimage'] = clean_param($cm->customdata['posterimage'], PARAM_URL);
}

// Items, as the content types let this viewer receive them.
$items = mod_flexbook\util::get_items_for_viewer($cm->id, $modulecontext);

// The HEX flags of embed.php: the textarea decodes any entity printed into it, which would break the JSON or turn
// text an author wrote as an entity into markup.
$jsonflags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$datafortemplate['containers'] = [
    ['id' => 'sequence', 'content' => $moduleinstance->sequence],
    ['id' => 'doptions', 'content' => json_encode($moduleinstance->displayoptions, $jsonflags)],
    ['id' => 'annotations', 'content' => json_encode($items, $jsonflags)],
    ['id' => 'contenttypes', 'content' => json_encode($contentoptions, $jsonflags)],
    ['id' => 'progress', 'content' => json_encode($progress, $jsonflags)],
];
$datafortemplate['moodleversion'] = $CFG->branch;


// The activity's outcomes, and where the learner stands on each. Both screens are rendered
// now and refreshed in place as progress is saved.
$outcomerows = \mod_interactivevideo\local\outcome_mapping::screen_rows(
    'flexbook',
    (int) $cm->instance,
    (int) $USER->id,
    $modulecontext
);
$showoutcomesonendscreen = !empty($outcomerows)
    && !empty($moduleinstance->displayoptions['showoutcomesonendscreen']);
$datafortemplate['outcomes'] = $outcomerows;
$datafortemplate['showoutcomesonendscreen'] = $showoutcomesonendscreen;
$datafortemplate['endscreendocument'] = !empty($moduleinstance->endscreentext) || $showoutcomesonendscreen;
// The start screen is the book's cover, in every mode.
$cover = \mod_flexbook\local\cover::export($cm, (int) $USER->id);
$datafortemplate['cover'] = $cover;
// No description or outcomes to show: a returning learner skips straight past the start screen.
$datafortemplate['startscreenempty'] = !$new && empty($cover['intro']) && !$cover['hasoutcomes'];

echo $OUTPUT->render_from_template('mod_flexbook/canvas/player', $datafortemplate);

// Read synchronously while the chapter list is drawn, or needed when the connection may be what failed.
$PAGE->requires->strings_for_js(['completionnotsaved', 'pagecompleted', 'pagelocked', 'pagesnotloaded'], 'mod_flexbook');
$PAGE->requires->strings_for_js(['completionreseterror', 'contentnotloaded'], 'mod_interactivevideo');
$PAGE->requires->strings_for_js(['retry'], 'core');
$PAGE->requires->js_call_amd('mod_flexbook/view', 'init', [[
    'cmid' => $cm->id, // Course module id from coursemodule table.
    'flexbook' => $cm->instance, // Activity id from flexbook table.
    'courseid' => $course->id,
    'userid' => $preview ? 1 : $USER->id, // User id.
    'completionpercentage' => \mod_flexbook\util::reachable_threshold($moduleinstance->completionpercentage),
    'gradeiteminstance' => $gradeitem ? $gradeitem->iteminstance : 0, // Grade item instance from grade_items table.
    'grademax' => $gradeitem ? $gradeitem->grademax : 0, // Grade item maximum grade, which is set in mod_form.
    'extendedcompletion' => $moduleinstance->extendedcompletion, // Extended completion settings.
    'isPreviewMode' => $preview, // Preview mode.
    'isCompleted' => $datafortemplate['completed'] ?? false, // Completed status.
    'iseditor' => $isstaffeditor, // Is editor.
    'isGuest' => isguestuser(),
    'firstname' => $USER->firstname,
    'new' => $new,
    'scrollintoview' => mod_flexbook\util::scroll_player_into_view(
        $moduleinstance->displayoptions,
        (bool) ($iframe || $embed || $mobileapp),
        $PAGE->user_is_editing()
    ),
]]);

echo $OUTPUT->footer();

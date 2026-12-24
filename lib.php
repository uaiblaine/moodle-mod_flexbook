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
 * Callback implementations for Flexbook
 *
 * Documentation: {@link https://moodledev.io/docs/apis/plugintypes/mod}
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('FLEXBOOK_DISPLAY_INLINE', 1);
define('FLEXBOOK_EVENT_TYPE_DUE', 'due');
define('FLEXBOOK_POSTER_MAX_BYTES', 1024 * 1024);

/**
 * File manager options for the poster image field.
 *
 * @return array
 */
function flexbook_posterimage_file_options(): array {
    return [
        'subdirs' => 0,
        'maxfiles' => 1,
        'maxbytes' => FLEXBOOK_POSTER_MAX_BYTES,
        'accepted_types' => ['web_image'],
    ];
}

/**
 * Return if the plugin supports $feature.
 *
 * @param string $feature Constant representing the feature.
 * @return bool|string|null True if the feature is supported, null otherwise.
 */
function flexbook_supports($feature) {
    global $CFG;
    $features = [
        FEATURE_MOD_INTRO,
        FEATURE_BACKUP_MOODLE2,
        FEATURE_SHOW_DESCRIPTION,
        FEATURE_COMPLETION_TRACKS_VIEWS,
        FEATURE_COMPLETION_HAS_RULES,
        FEATURE_GRADE_HAS_GRADE,
        FEATURE_GROUPS,
        FEATURE_GROUPINGS,
    ];
    if (in_array($feature, $features, true)) {
        return true;
    }
    if ($feature === FEATURE_MODEDIT_DEFAULT_COMPLETION) {
        return false;
    }
    if ($feature === FEATURE_MOD_PURPOSE) {
        return MOD_PURPOSE_CONTENT;
    }
    if ($CFG->branch >= 501 && $feature === FEATURE_MOD_OTHERPURPOSE) {
        return MOD_PURPOSE_ASSESSMENT;
    }
    return null;
}

/**
 * Returns subplugins with class name.
 * @param string $classname The class name.
 * @return array The subplugins.
 */
function flexbook_get_subplugins($classname) {
    $allsubplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
    $subpluginclass = [];
    foreach ($allsubplugins as $subplugin) {
        $class = $subplugin . '\\' . $classname;
        if (class_exists($class)) {
            $subpluginclass[] = $class;
        }
    }
    return $subpluginclass;
}

/**
 * Format display options array.
 *
 * @param \stdClass $moduleinstance Instance of flexbook.
 * @return array Array of display options.
 */
function flexbook_display_options($moduleinstance) {
    $options = [];
    $options['theme'] = $moduleinstance->theme ?? get_config('mod_flexbook', 'defaulttheme') ?? '';

    $defaultappearanceraw = get_config('mod_flexbook', 'defaultappearance');
    $defaultappearance = !empty($defaultappearanceraw) ? explode(',', $defaultappearanceraw) : [
        'distractionfreemode',
        'darkmode',
        'showdescriptiononheader',
        'courseindex',
    ];

    $defaultbehaviorraw = get_config('mod_flexbook', 'defaultbehavior');
    $defaultbehavior = !empty($defaultbehaviorraw) ? explode(',', $defaultbehaviorraw) : [];

    $fields = [
        'distractionfreemode' => in_array('distractionfreemode', $defaultappearance) ? 1 : 0,
        'darkmode' => in_array('darkmode', $defaultappearance) ? 1 : 0,
        'showdescriptiononheader' => in_array('showdescriptiononheader', $defaultappearance) ? 1 : 0,
        'courseindex' => in_array('courseindex', $defaultappearance) ? 1 : 0,
        'aspectratio' => get_config('mod_flexbook', 'defaultaspectratio') ?? '',
        'kidtheme' => in_array('kidtheme', $defaultappearance) ? 1 : 0,
        'openchapterpanel' => in_array('openchapterpanel', $defaultappearance) ? 1 : 0,
        'character' => 'none',
        'limitedwidth' => in_array('limitedwidth', $defaultappearance) ? 1 : 0,
        'startscreenonly' => in_array('startscreenonly', $defaultappearance) ? 1 : 0,
        'showoutcomesonstartscreen' => 0,
        'showoutcomesonendscreen' => 0,
        'showoutcomesonreport' => 0,
    ];

    foreach ($fields as $field => $default) {
        $options[$field] = $moduleinstance->$field ?? $default;
    }
    // Dark mode is a distraction-free option: the form hides it in default mode but still submits it.
    if (empty($options['distractionfreemode'])) {
        $options['darkmode'] = 0;
    }

    $options['beforecompletion'] = $moduleinstance->beforecompletion ?? flexbook_default_appearance();
    $options['aftercompletion'] = $moduleinstance->aftercompletion ?? flexbook_default_appearance();

    $defaultbehaviorgroup = flexbook_default_behavior();
    $options['beforecompletionbehavior'] = $moduleinstance->beforecompletionbehavior ?? $defaultbehaviorgroup;
    $options['aftercompletionbehavior'] = $moduleinstance->aftercompletionbehavior ?? $defaultbehaviorgroup;

    return $options;
}

/**
 * Saves a new instance of the mod_flexbook into the database.
 *
 * Given an object containing all the necessary data, (defined by the form
 * in mod_form.php) this function will create a new instance and return the id
 * number of the instance.
 *
 * @param \stdClass $moduleinstance An object from the form.
 * @param \mod_flexbook_mod_form $mform The form.
 * @return int The id of the newly inserted record.
 */
function flexbook_add_instance($moduleinstance, $mform = null) {
    global $DB;
    $cmid = $moduleinstance->coursemodule;

    $moduleinstance->timecreated = time();
    $moduleinstance->timemodified = time();

    if (empty($moduleinstance->displayasstartscreen)) {
        $moduleinstance->displayasstartscreen = 0;
    }

    $moduleinstance->text = $moduleinstance->endscreentext;
    $moduleinstance->endscreentext = '';

    $moduleinstance->displayoptions = json_encode(flexbook_display_options($moduleinstance));

    // Save to the table first.
    $moduleinstance->id = $DB->insert_record('flexbook', $moduleinstance);

    $context = context_module::instance($cmid);

    // Handle the endscreen text.
    $requiredupdate = false;
    if (!empty($moduleinstance->text['itemid'])) {
        $draftitemid = $moduleinstance->text['itemid'];
        $moduleinstance->endscreentext = file_save_draft_area_files(
            $draftitemid,
            $context->id,
            'mod_flexbook',
            'endscreentext',
            0,
            ['subdirs' => 0],
            $moduleinstance->text['text']
        );
        $requiredupdate = true;
    }

    // Handle poster image.
    if (!empty($moduleinstance->posterimage)) {
        file_save_draft_area_files(
            $moduleinstance->posterimage,
            $context->id,
            'mod_flexbook',
            'posterimage',
            0,
            flexbook_posterimage_file_options()
        );
    }

    if ($requiredupdate) {
        $DB->update_record('flexbook', $moduleinstance);
    }

    // Update the completion expected date.
    if (!empty($moduleinstance->completionexpected)) {
        \core_completion\api::update_completion_date_event(
            $moduleinstance->coursemodule,
            'flexbook',
            $moduleinstance->id,
            $moduleinstance->completionexpected
        );
    }

    flexbook_grade_item_update($moduleinstance);

    // Handle external plugins.
    $subplugins = flexbook_get_subplugins('fbmform');
    foreach ($subplugins as $subplugin) {
        if (method_exists($subplugin, 'add_instance')) {
            $subplugin::add_instance($moduleinstance, $mform, $context);
        }
    }

    return $moduleinstance->id;
}

/**
 * Updates an instance of the mod_flexbook in the database.
 *
 * Given an object containing all the necessary data (defined in mod_form.php),
 * this function will update an existing instance with new data.
 *
 * @param \stdClass $moduleinstance An object from the form in mod_form.php.
 * @param \mod_flexbook_mod_form $mform The form.
 * @return bool True if successful, false otherwise.
 */
function flexbook_update_instance($moduleinstance, $mform = null) {
    global $DB;

    $moduleinstance->id = $moduleinstance->instance;
    $moduleinstance->timemodified = time();
    $cmid = $moduleinstance->coursemodule;
    $draftitemid = $moduleinstance->endscreentext['itemid'];
    $text = $moduleinstance->endscreentext['text'];

    $moduleinstance->timemodified = time();

    // Put the endscreentext stdClass into a single field.
    $moduleinstance->endscreentext = $text;

    $completiontimeexpected = !empty($moduleinstance->completionexpected) ? $moduleinstance->completionexpected : null;
    \core_completion\api::update_completion_date_event(
        $moduleinstance->coursemodule,
        'flexbook',
        $moduleinstance->id,
        $completiontimeexpected
    );

    $context = context_module::instance($cmid);
    if ($draftitemid) {
        $moduleinstance->endscreentext = file_save_draft_area_files(
            $draftitemid,
            $context->id,
            'mod_flexbook',
            'endscreentext',
            0,
            ['subdirs' => 0],
            $text
        );
    }

    // Handle poster image.
    if (!empty($moduleinstance->posterimage)) {
        file_save_draft_area_files(
            $moduleinstance->posterimage,
            $context->id,
            'mod_flexbook',
            'posterimage',
            0,
            flexbook_posterimage_file_options()
        );
    }

    $moduleinstance->displayoptions = json_encode(flexbook_display_options($moduleinstance));

    // Read from the primary, before the update: whether grading is switched on here decides the pass queued below.
    $oldgrademax = (float) \mod_flexbook\util::read_from_primary(
        fn() => $DB->get_field('flexbook', 'grade', ['id' => $moduleinstance->id]),
        'flexbook'
    );

    // Finally update the record.
    $DB->update_record('flexbook', $moduleinstance);

    flexbook_grade_item_update($moduleinstance);
    // Grading switched on: learners may already have progress, and nobody has a grade. Any other save leaves the
    // grades alone, since an interaction added or removed must not move one until its learner's next save.
    if ($oldgrademax <= 0 && $moduleinstance->grade > 0) {
        \mod_flexbook\task\backfill_grades::queue((int) $moduleinstance->id);
    }

    // Attaching an outcome here creates its grade item once this function returns, so a
    // rating pass is queued to catch up learners who already have progress.
    \mod_interactivevideo\local\outcome_mapping::queue_backfill_for_activity(
        $moduleinstance,
        'flexbook',
        (int) $moduleinstance->id
    );
    // Handle external plugins.
    $subplugins = flexbook_get_subplugins('fbmform');
    foreach ($subplugins as $subplugin) {
        if (method_exists($subplugin, 'update_instance')) {
            $subplugin::update_instance($moduleinstance, $mform, $context);
        }
    }

    return true;
}

/**
 * Removes an instance of the mod_flexbook from the database.
 *
 * @param int $id Id of the module instance.
 * @return bool True if successful, false on failure.
 */
function flexbook_delete_instance($id) {
    global $DB;

    $exists = $DB->get_record('flexbook', ['id' => $id]);
    if (!$exists) {
        return false;
    }

    $cm = get_coursemodule_from_instance('flexbook', $id);

    // Handle external plugins.
    $subplugins = flexbook_get_subplugins('fbmform');
    foreach ($subplugins as $subplugin) {
        if (method_exists($subplugin, 'delete_instance')) {
            $subplugin::delete_instance($exists, $cm);
        }
    }

    \core_completion\api::update_completion_date_event($cm->id, 'flexbook', $exists->id, null);

    flexbook_grade_item_delete($exists);

    $DB->delete_records('flexbook', ['id' => $id]);

    /* Only flexbook_items is keyed by the instance id. The cache, the completion rows and the log
       rows are all keyed by the course module id, and were being deleted by the instance id — which
       left this activity's own progress behind and, whenever some other activity's course module id
       happened to equal this instance id, deleted that activity's learners' progress instead. */
    $DB->delete_records('flexbook_items', ['annotationid' => $id]);
    \mod_flexbook\util::invalidate_items_cache($cm->id);
    $DB->delete_records('flexbook_completion', ['cmid' => $cm->id]);
    $DB->delete_records('flexbook_log', ['cmid' => $cm->id]);

    return true;
}

/**
 * Returns the lists of all browsable file areas within the given module context.
 *
 * The file area 'intro' for the activity introduction field is added automatically
 * by {@see file_browser::get_file_info_context_module()}.
 *
 * @param \stdClass $course The course object.
 * @param \stdClass $cm The course module object.
 * @param \stdClass $context The context object.
 * @return array The list of file areas.
 */
function flexbook_get_file_areas($course, $cm, $context) {
    return [
        'public',
        'content',
        'endscreentext',
        'attachments',
        'text1',
        'text2',
        'text3',
        'posterimage',
    ];
}

/**
 * File browsing support for mod_flexbook file areas.
 *
 * @param \file_browser $browser The file browser.
 * @param array $areas The file areas.
 * @param \stdClass $course The course object.
 * @param \stdClass $cm The course module object.
 * @param \stdClass $context The context object.
 * @param string $filearea The name of the file area.
 * @param int $itemid The item ID.
 * @param string $filepath The file path.
 * @param string $filename The file name.
 * @return \file_info|null Instance or null if not found.
 */
function flexbook_get_file_info($browser, $areas, $course, $cm, $context, $filearea, $itemid, $filepath, $filename) {
    return null;
}

/**
 * Whether a file area holds a learner's own submitted files.
 *
 * @param string $filearea
 * @return bool
 */
function flexbook_is_user_owned_filearea($filearea) {
    return (flexbook_servable_fileareas()[$filearea] ?? null) === 'log';
}

/**
 * Whether a file of this area must be sent as an attachment rather than rendered by the browser.
 *
 * A file a learner wrote into, or a copy in the public area, served to the online document viewers through a signed
 * link, would otherwise run as a page of the site for whoever opens it. The content area stays inline because
 * local_ivhtmlviewer frames it on purpose;
 * itext1-3, asset, endscreentext and posterimage are authored content that pages render.
 *
 * @param string $filearea The file area being served.
 * @return bool True when the file is sent as an attachment.
 */
function flexbook_pluginfile_forcedownload(string $filearea): bool {
    return flexbook_is_user_owned_filearea($filearea) || $filearea === 'public';
}

/**
 * Whether the current user may read the files attached to a flexbook log.
 *
 * The course module id confines the log to one activity: without it, a viewreport holder on one
 * activity could serve another activity's log file by putting that log's id into their own
 * activity's pluginfile URL. 0 skips the confinement, for callers that only have the log id.
 *
 * @param int $logid The flexbook_log id used as the file itemid.
 * @param \context $context The module context the file lives in.
 * @param int $cmid The course module the log must belong to (flexbook_log.cmid), or 0 for no check.
 * @return bool
 */
function flexbook_can_access_log_file($logid, $context, $cmid = 0) {
    global $DB, $USER;

    $log = $DB->get_record('flexbook_log', ['id' => $logid], 'id, userid, cmid');
    if (!$log) {
        return false;
    }
    if ($cmid && (int) $log->cmid !== (int) $cmid) {
        return false;
    }
    if ((int) $log->userid === (int) $USER->id) {
        return true;
    }
    if (
        \mod_flexbook\local\coursestaff::is_staff($context, 'mod/flexbook:viewreport')
        && \mod_flexbook\util::learner_in_visible_group($context, (int) $log->userid)
    ) {
        return true;
    }
    // An allocated peer reviewer is not held to groups: the allocation is the grant.
    if (class_exists(\local_ivpeerwork\access::class)) {
        return \local_ivpeerwork\access::reviewer_can_read('flexbook', (int) $log->id, (int) $USER->id);
    }
    return false;
}

/**
 * The file areas flexbook_pluginfile() serves, and nothing else.
 *
 * Grouped by what the item id means, because that decides who may read them: an interaction's own
 * content, one learner's answer (keyed by log id), the activity's end screen and poster, and the
 * public copy the online document viewers fetch without a session, which only a signed link opens
 * that way ({@see \mod_interactivevideo\local\public_link}). unpacked is absent on purpose: it is
 * the transient extract of an uploaded pack, keyed by course module id, and is never linked.
 *
 * @return array Area name => 'item', 'log', 'instance' or 'public'.
 */
function flexbook_servable_fileareas(): array {
    return [
        'content' => 'item',
        'itext1' => 'item',
        'itext2' => 'item',
        'itext3' => 'item',
        'asset' => 'item',
        'attachments' => 'log',
        'text1' => 'log',
        'text2' => 'log',
        'text3' => 'log',
        'endscreentext' => 'instance',
        'public' => 'public',
        'posterimage' => 'instance',
    ];
}

/**
 * The stored file a pluginfile request names, once every check has passed.
 *
 * Everything flexbook_pluginfile() decides, apart from sending: kept separate so the decision can
 * be exercised without the headers and output the sending produces.
 *
 * Core calls the module's file function for any context of the component, with a course module only
 * in a module context (file_pluginfile() in lib/filelib.php). The plugin writes one area at course
 * level, the default end screen classes/form/settings_form.php saves for the course; every other
 * context level, every other area at course level, and a module context without its course module
 * are not found before anything reads the course module.
 *
 * @param \stdClass $course The course object.
 * @param \stdClass|null $cm The course module object, null outside a module context.
 * @param \context $context The context the file was asked for in.
 * @param string $filearea The name of the file area.
 * @param array $args Extra arguments (itemid, path).
 * @return \stored_file
 * @throws \moodle_exception filenotfound (from send_file_not_found()) when it may not be served.
 */
function flexbook_pluginfile_resolve($course, $cm, $context, $filearea, array $args): \stored_file {
    if ($context->contextlevel == CONTEXT_COURSE) {
        /* The course's default end screen, for those who edit the defaults or add a Flexbook from them. No
           learner page reads the course-level copy: view.php and the course module info rewrite the end screen
           and the poster in the module context. The poster has no course-level copy, since the defaults form
           removes its field, so it is not found here. */
        if ($filearea !== 'endscreentext') {
            send_file_not_found();
        }
        $kind = 'instance';
        require_login($course, true);
        // As staff: require_login() admits a teacher whose own enrolment lapsed as a temporary guest wherever guest
        // access needs no password.
        \mod_flexbook\local\coursestaff::require_staff($context, ['mod/flexbook:manage', 'mod/flexbook:addinstance']);
    } else {
        /* Only a module context reaches the log check below, whose group helper is typed
           \context_module and which confines the log by the course module's id. */
        if ($context->contextlevel != CONTEXT_MODULE || empty($cm)) {
            send_file_not_found();
        }
        $kind = flexbook_servable_fileareas()[$filearea] ?? null;
        if ($kind === null) {
            send_file_not_found();
        }

        /* Null without a signature. A signature that does not open this very file now is the not-found answer a
           missing file gets, never a fall back to the login, so a viewer cannot tell a wrong MAC from an expired one.
           The component is this module's own: a link mod_interactivevideo signed never opens a file here. */
        $signed = null;
        if ($kind === 'public') {
            $signed = \mod_interactivevideo\local\public_link::verify_request($context, 'mod_flexbook', $args);
            if ($signed === false) {
                send_file_not_found();
            }
        }

        if ($signed !== true) {
            require_login($course, true, $cm);
            /* A second line, not a change of behaviour: require_login() with the course module already
               refuses a viewer without mod/flexbook:view, because cm_info marks the activity not
               uservisible when is_user_access_restricted_by_capability() finds no :view, and
               require_login() then redirects or throws. Asked again so the check stays if the module
               stops being handed to require_login(). */
            require_capability('mod/flexbook:view', $context);
        }
    }

    /* Item ids are digits. A text that is not is not found rather than read as item 0, which the course's default
       end screen uses, and the log query never receives it. */
    $itemid = array_shift($args);
    if (!is_string($itemid) && !is_int($itemid) || !ctype_digit((string) $itemid)) {
        send_file_not_found();
    }
    $itemid = (int) $itemid;
    $filename = array_pop($args);
    if (!$args) {
        $filepath = '/';
    } else {
        $filepath = '/' . implode('/', $args) . '/';
    }

    // A log's files are one learner's answer; the course module confines the log to this activity.
    if ($kind === 'log' && !flexbook_can_access_log_file($itemid, $context, $cm->id)) {
        send_file_not_found();
    }

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'mod_flexbook', $filearea, $itemid, $filepath, $filename);
    // A directory entry (the name '.') is not a file to send.
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    return $file;
}

/**
 * Serves the files from the mod_flexbook file areas.
 *
 * @param \stdClass $course The course object.
 * @param \stdClass|null $cm The course module object, null outside a module context.
 * @param \context $context The context the file was asked for in.
 * @param string $filearea The name of the file area.
 * @param array $args Extra arguments (itemid, path).
 * @param bool $forcedownload Whether or not force download.
 * @param array $options Additional options affecting the file serving.
 * @return void
 */
function flexbook_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, $options = []) {
    $file = flexbook_pluginfile_resolve($course, $cm, $context, $filearea, $args);
    $forcedownload = $forcedownload || flexbook_pluginfile_forcedownload($filearea);
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Extends the settings navigation with the mod_flexbook settings.
 *
 * This function is called when the context for the page is a mod_flexbook module.
 * This is not called by AJAX so it is safe to rely on the $PAGE.
 *
 * @param \settings_navigation $settingsnav The settings navigation.
 * @param \navigation_node $interactivevideonode The flexbook node.
 */
function flexbook_extend_settings_navigation($settingsnav, $interactivevideonode = null) {
    $page = $settingsnav->get_page();

    // Interaction tab.
    if (\mod_flexbook\local\coursestaff::is_staff($page->context, 'mod/flexbook:edit')) {
        $interactivevideonode->add(
            get_string('interactions', 'mod_flexbook'),
            new \moodle_url('/mod/flexbook/interactions.php', ['id' => $page->cm->id]),
            $interactivevideonode::TYPE_SETTING,
            null,
            null,
            new pix_icon('i/edit', '')
        );
    }

    // Report tab.
    if (\mod_flexbook\local\coursestaff::is_staff($page->context, 'mod/flexbook:viewreport')) {
        $interactivevideonode->add(
            get_string('report', 'mod_flexbook'),
            new \moodle_url('/mod/flexbook/report.php', ['id' => $page->cm->id, 'group' => 0]),
            $interactivevideonode::TYPE_SETTING,
            null,
            null,
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Add a "Manage Flexbook" link to the course navigation for users who can manage Flexbooks.
 *
 * @param \navigation_node $navigation The navigation node to extend.
 * @param \stdClass $course The course object.
 * @param \context $context The context of the course.
 */
function flexbook_extend_navigation_course(\navigation_node $navigation, \stdClass $course, \context $context) {
    if (!\mod_flexbook\local\coursestaff::is_staff($context, 'mod/flexbook:manage')) {
        return;
    }
    $url = new moodle_url('/mod/flexbook/manage.php', ['courseid' => $course->id]);
    $navigation->add(
        get_string('managetitle', 'mod_flexbook'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        null,
        new pix_icon('i/report', '')
    );
}

/**
 * Add a get_coursemodule_info function.
 *
 * Given a course_module object, this function returns any "extra" information that may be needed
 * when printing this activity in a course listing.  See get_array_of_activities() in course/lib.php.
 *
 * @param \stdClass $coursemodule The coursemodule object (record).
 * @return \cached_cm_info|false An object on information that the courses
 *                        will know about (most noticeably, an icon).
 */
function flexbook_get_coursemodule_info($coursemodule) {
    global $DB;
    $dbparams = ['id' => $coursemodule->instance];
    $interactive = $DB->get_record('flexbook', $dbparams, '*');
    if (!$interactive) {
        return false;
    }

    $result = new cached_cm_info();
    $result->name = $interactive->name;
    // Published to everybody who sees the activity on the course page, a learner it is still locked for included:
    // core_course_get_contents returns all of it. The end screen therefore stays in the table, and the description
    // is emptied for that learner in flexbook_cm_info_dynamic().
    $result->customdata['displayoptions'] = $interactive->displayoptions;
    $result->customdata['intro'] = $interactive->intro;
    $result->customdata['displayasstartscreen'] = $interactive->displayasstartscreen;
    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('flexbook', $interactive, $coursemodule->id, false);
    }

    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $result->customdata['customcompletionrules']['completionpercentage']
            = \mod_flexbook\util::reachable_threshold($interactive->completionpercentage);
        // Add extended completion.
        $result->customdata['extendedcompletion'] = $interactive->extendedcompletion ?? '[]';
        foreach ((array) json_decode((string) $result->customdata['extendedcompletion']) as $rule => $value) {
            $result->customdata['customcompletionrules'][$rule] = $value;
        }
    }
    $result->customdata['type'] = $interactive->type;
    $context = context_module::instance($coursemodule->id);

    // Poster image.
    $fs = get_file_storage();
    $files = $fs->get_area_files($context->id, 'mod_flexbook', 'posterimage', 0, 'itemid, filepath, filename', false);
    if (count($files) > 0) {
        $file = reset($files);
        $result->customdata['posterimage'] = moodle_url::make_pluginfile_url(
            $context->id,
            'mod_flexbook',
            'posterimage',
            0,
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);
    }

    return $result;
}

/**
 * Implements the cm_info_dynamic hook: what a locked activity publishes, and a custom activity icon.
 *
 * Called at render time (not cached) so it can use $OUTPUT. Sets the icon URL
 * based on the 'type' field stored in the Flexbook instance, allowing each
 * Flexbook to display the icon of its primary content type.
 *
 * @param \cm_info $cm The course module info object.
 * @return void
 */
function flexbook_cm_info_dynamic(cm_info $cm) {
    // Before the early returns: core_course_get_contents publishes the custom data of an activity whose restriction is
    // only displayed. The key stays, because course formats read it. The method and not the property, which core
    // refuses while dynamic data is being built.
    if (!$cm->get_user_visible()) {
        $cm->override_customdata('intro', '');
    }

    $type = $cm->customdata['type'] ?? null;
    if (empty($type)) {
        return;
    }

    // Find the content type plugin that owns this type name.
    $allplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
    foreach ($allplugins as $pluginname) {
        $class = $pluginname . '\\main';
        if (!class_exists($class)) {
            continue;
        }
        $instance = new $class();
        if (!method_exists($instance, 'get_property')) {
            continue;
        }
        $prop = $instance->get_property();
        if (($prop['name'] ?? '') !== $type) {
            continue;
        }
        // Resolve the icon URL from the plugin's component.
        // Accessing $PAGE or $OUTPUT will cause an error, so avoid them.
        $component = $prop['component'] ?? $pluginname;
        // The revision is what lets the image be cached: without one every request boots Moodle.
        $iconurl = new moodle_url('/theme/image.php', [
            'theme' => get_config('core', 'theme'),
            'component' => $component,
            'rev' => theme_get_revision(),
            'image' => 'cicon',
        ]);
        $cm->set_icon_url($iconurl);
        return;
    }
}

/**
 * Load admin settings AMD on Moodle versions without hook support.
 *
 * Legacy callback for Moodle versions before core hooks (4.4). Not called when hooks are available.
 */
function flexbook_before_http_headers() {
    \mod_flexbook\hook_callbacks::init_plugin_admin_settings();
}

if ($CFG->branch <= 403) {
    /**
     * Adds JavaScript before the footer is rendered.
     *
     * This function is called to add JavaScript before the footer is rendered
     * when the page is a course view.
     */
    function flexbook_before_footer() {
        global $PAGE, $CFG;
        if (strpos($PAGE->bodyclasses, 'path-course-view') === false) {
            return;
        }
        echo \mod_flexbook\util::render_moodle_version();
    }
}

/**
 * Creates or updates grade item for the given mod_flexbook instance.
 *
 * Needed by {@see grade_update_mod_grades()}.
 *
 * @param \stdClass $moduleinstance Instance object with extra cmidnumber and modname property.
 * @param mixed $grades Null to update all grades, false to delete all grades, or array of user grades.
 * @return void
 */
function flexbook_grade_item_update($moduleinstance, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    if (!isset($moduleinstance->courseid)) {
        $moduleinstance->courseid = $moduleinstance->course;
    }

    $item = [];
    $item['iteminfo'] = null;
    $item['itemname'] = clean_param($moduleinstance->name, PARAM_NOTAGS);
    if ($moduleinstance->grade > 0) {
        $item['gradetype'] = GRADE_TYPE_VALUE;
        $item['grademax']  = $moduleinstance->grade;
        $item['grademin']  = 0;
    } else {
        $item['gradetype'] = GRADE_TYPE_NONE;
    }

    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }

    grade_update(
        '/mod/flexbook',
        $moduleinstance->course,
        'mod',
        'flexbook',
        $moduleinstance->id,
        0,
        $grades,
        $item
    );
}

/**
 * Delete grade item for given mod_flexbook instance.
 *
 * @param \stdClass $moduleinstance Instance object.
 * @return int 0 if successful, a error code otherwise.
 */
function flexbook_grade_item_delete($moduleinstance) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    if (!isset($moduleinstance->courseid)) {
        $moduleinstance->courseid = $moduleinstance->course;
    }

    return grade_update(
        '/mod/flexbook',
        $moduleinstance->courseid,
        'mod',
        'flexbook',
        $moduleinstance->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Update mod_flexbook grades in the gradebook.
 *
 * Needed by {@see grade_update_mod_grades()}.
 *
 * @param \stdClass $moduleinstance Instance object with extra cmidnumber and modname property.
 * @param int $userid Update grade of specific user only, 0 means all participants.
 * @return void
 */
function flexbook_update_grades($moduleinstance, $userid = 0) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    if ($moduleinstance->grade == 0) {
        $moduleinstance->{'grade[modgrade_type]'} = GRADE_TYPE_NONE;
        flexbook_grade_item_update($moduleinstance);
    } else if ($grades = flexbook_get_user_grades($moduleinstance, $userid)) {
        flexbook_grade_item_update($moduleinstance, $grades);
        flexbook_settle_grades($moduleinstance, $grades, $userid);
    } else {
        flexbook_grade_item_update($moduleinstance);
    }
}

/**
 * Write again the grades whose progress changed while a set of them was being written.
 *
 * A whole activity's grades are read at once and written one learner at a time, too long to hold every learner's
 * results lock. A save in between writes a newer grade, which the set can then replace. Read again after the write,
 * the progress tells which learners those are; a save that commits later still writes its own grade after this.
 *
 * @param \stdClass $moduleinstance The module instance object.
 * @param array $written The grades just written, keyed by user id, as flexbook_get_user_grades() gave them.
 * @param int $userid The one learner asked for, 0 for all.
 * @return void
 */
function flexbook_settle_grades($moduleinstance, array $written, $userid = 0) {
    $stored = flexbook_get_user_grades($moduleinstance, $userid);
    $changed = array_filter(array_keys($written), function ($id) use ($written, $stored) {
        return !isset($stored[$id]) || $stored[$id]->rawgrade !== $written[$id]->rawgrade;
    });
    if (!$changed) {
        return;
    }
    $cm = get_coursemodule_from_instance('flexbook', $moduleinstance->id, 0, false, IGNORE_MISSING);
    if (!$cm) {
        return;
    }
    $totalmax = (float) array_sum(\mod_flexbook\util::get_completion_inputs((int) $cm->id)['items']);
    foreach ($changed as $id) {
        \mod_flexbook\local\learner_results::derive($cm, (int) $id, $totalmax);
    }
}

/**
 * Get user grades for the mod_flexbook module, computed from the stored progress.
 *
 * Never read back from the gradebook: a grade item created, or unlocked, after the work was done would be told what
 * it already holds. The grade is the one {@see \mod_flexbook\util::push_grade_from_xp()} writes at a save, a null
 * for a learner with no XP included.
 *
 * @param \stdClass $moduleinstance The module instance object.
 * @param int $userid The user ID (optional).
 * @return array The user grades.
 */
function flexbook_get_user_grades($moduleinstance, $userid = 0) {
    if (empty($moduleinstance->grade) || $moduleinstance->grade <= 0) {
        return [];
    }
    $cm = get_coursemodule_from_instance('flexbook', $moduleinstance->id, 0, false, IGNORE_MISSING);
    if (!$cm) {
        return [];
    }
    // The course module id is what flexbook_completion.cmid holds.
    $params = ['cmid' => $cm->id];
    if ($userid) {
        $params['userid'] = $userid;
    }
    // From the primary: a replica behind the learner's last save would push the older grade.
    $records = \mod_flexbook\util::read_from_primary(
        function () use ($params) {
            global $DB;
            return $DB->get_records('flexbook_completion', $params, '', 'id, userid, xp');
        },
        'flexbook_completion'
    );
    $totalmax = (float) array_sum(\mod_flexbook\util::get_completion_inputs((int) $cm->id)['items']);
    if ($totalmax <= 0) {
        // Nothing to measure against: the grades already given stay.
        return [];
    }

    $grades = [];
    foreach ($records as $record) {
        $grade = \mod_interactivevideo\report_helper::calculate_grade(
            (float) $record->xp,
            $totalmax,
            (float) $moduleinstance->grade
        );
        $grades[$record->userid] = (object) [
            'userid' => $record->userid,
            'rawgrade' => ($grade === null || $grade <= 0) ? null : $grade,
        ];
    }
    return $grades;
}

/**
 * Reset all user grades for the mod_flexbook module.
 *
 * @param \stdClass $data The module instance object.
 * @return array The status.
 */
function flexbook_reset_userdata($data) {
    global $DB;
    $status = [];
    $resetcompletion = isset($data->reset_completion) && $data->reset_completion;
    $courseid = $data->courseid;

    // Reset completion and grade since they are related.
    if ($resetcompletion) {
        /* Both tables key on a course_modules.id, so the course's course modules are what selects
           the rows. The previous predicate matched cmid against {flexbook}.id — an instance id —
           which deleted nothing on an ordinary site and, wherever some other activity's course
           module id happened to equal one of these instance ids, deleted that activity's learners
           instead. The file and grade blocks below always ran, so a reset destroyed the attachments
           and the grades while keeping the rows that point at them. */
        $coursemoduleids = $DB->get_fieldset_select(
            'course_modules',
            'id',
            'module = :module AND course = :course',
            ['module' => $DB->get_field('modules', 'id', ['name' => 'flexbook']), 'course' => $courseid]
        );

        if ($coursemoduleids) {
            $DB->delete_records_list('flexbook_completion', 'cmid', $coursemoduleids);
            $DB->delete_records_list('flexbook_log', 'cmid', $coursemoduleids);
        }

        // Delete flexbook associated files in text1, text2, text3 and attachments areas.
        $fs = get_file_storage();

        if ($coursemoduleids) {
            [$insql, $inparams] = $DB->get_in_or_equal($coursemoduleids, SQL_PARAMS_NAMED);
            $inparams['contextlevel'] = CONTEXT_MODULE;
            $contextids = $DB->get_fieldset_select(
                'context',
                'id',
                "instanceid $insql AND contextlevel = :contextlevel",
                $inparams
            );

            foreach ($contextids as $contextid) {
                $fs->delete_area_files($contextid, 'mod_flexbook', 'text1');
                $fs->delete_area_files($contextid, 'mod_flexbook', 'text2');
                $fs->delete_area_files($contextid, 'mod_flexbook', 'text3');
                $fs->delete_area_files($contextid, 'mod_flexbook', 'attachments');
                if (class_exists(\local_ivpeerwork\service::class)) {
                    \local_ivpeerwork\service::delete_public_copies($contextid, 'mod_flexbook');
                }
            }
        }

        // Get all related modules and reset their grades, outcome ratings included.
        $flexbooks = $DB->get_records('flexbook', ['course' => $courseid]);
        foreach ($flexbooks as $flexbook) {
            flexbook_grade_item_update($flexbook, 'reset');
            \mod_interactivevideo\local\outcome_mapping::reset_ratings('flexbook', (int) $flexbook->id);
        }

        $status[] = [
            'component' => get_string('modulenameplural', 'flexbook'),
            'item' => get_string('resetcompletion', 'interactivevideo'),
            'error' => false,
        ];
    }

    // An empty box is not submitted at all.
    if (!empty($data->reset_gradebook_grades)) {
        $flexbooks = $DB->get_records('flexbook', ['course' => $courseid]);
        foreach ($flexbooks as $flexbook) {
            flexbook_grade_item_update($flexbook, 'reset');
        }

        $status[] = [
            'component' => get_string('modulenameplural', 'flexbook'),
            'item' => get_string('resetgrades', 'interactivevideo'),
            'error' => false,
        ];
    }

    return $status;
}

/**
 * Get content of the interaction.
 *
 * Only the interaction id is taken from the request. Everything else — the activity, the context,
 * the handler class and the arguments the handler reads — is rebuilt from the stored row, because
 * the posted payload decides none of them honestly: prop is a decoration the editor's JavaScript
 * attaches from the content type registry, so a crafted one could name any autoloadable class, and
 * contentid taken from the request let any learner render any content bank item on the site by
 * naming its id alongside an interaction they could legitimately see.
 *
 * For a viewer without mod/flexbook:edit the row goes through its content type's learner_item() first,
 * and such a viewer gets an empty string for a row whose type no enabled content type declares.
 *
 * @param array $arg The arguments.
 * @return string The content.
 */
function flexbook_output_fragment_getcontent($arg) {
    global $DB;

    $id = isset($arg['id']) ? (int) $arg['id'] : 0;
    if ($id <= 0) {
        throw new moodle_exception('invalidaccess', 'error');
    }

    $item = $DB->get_record('flexbook_items', ['id' => $id], '*', MUST_EXIST);
    [$cm, $modulecontext] = \mod_flexbook\util::resolve_instance_context($item->annotationid);
    // Preventredirect is on because this runs inside a web service, the way form validate_context does.
    require_login($cm->course, false, $cm, false, true);
    require_capability('mod/flexbook:view', $modulecontext);

    $wantseditmode = !empty($arg['editmode']);
    $type = (string) $item->type;
    // A content type's get_content() sees what the payloads would send this viewer, never more.
    $item = \mod_flexbook\util::project_item_for_viewer($item, $modulecontext);
    if ($item === null) {
        return '';
    }
    $arg = (array) $item;
    $arg['plugin'] = 'flexbook';
    if (empty($arg['contextid'])) {
        $arg['contextid'] = $modulecontext->id;
    }

    /* editmode is the one argument that is legitimately not a column: several content types set it
       in their own JS to ask for the draft file area instead of the permanent one while their edit
       form is open. It survives the rebuild, but only for someone who may actually edit here — a
       learner asserting it would otherwise decide a server-side file path for themselves. */
    $arg['editmode'] = $wantseditmode && \mod_flexbook\local\coursestaff::is_staff($modulecontext, 'mod/flexbook:edit');

    // The handler comes from the row's own type, through the registry of enabled content types.
    $classmap = [];
    foreach (\mod_flexbook\util::get_all_activitytypes(true) as $activitytype) {
        if (!empty($activitytype['name']) && !empty($activitytype['class'])) {
            $classmap[(string) $activitytype['name']] = (string) $activitytype['class'];
        }
    }
    $class = $classmap[$type] ?? '';
    if ($class === '' || !class_exists($class)) {
        return json_encode($arg);
    }

    $contenttype = new $class($arg);
    return $contenttype->get_content($arg);
}

/**
 * This function receives a calendar event and returns the action associated with it, or null if there is none.
 *
 * This is used by block_myoverview in order to display the event appropriately. If null is returned then the event
 * is not displayed on the block.
 *
 * @param calendar_event $event
 * @param \core_calendar\action_factory $factory
 * @param int $userid User id to use for all capability checks, etc. Set to 0 for current user (default).
 * @return \core_calendar\local\event\entities\action_interface|null
 */
function flexbook_core_calendar_provide_event_action(
    calendar_event $event,
    \core_calendar\action_factory $factory,
    int $userid = 0
) {
    global $USER;

    if (!$userid) {
        $userid = $USER->id;
    }

    $cm = get_fast_modinfo($event->courseid, $userid)->instances['flexbook'][$event->instance];

    if (!$cm->uservisible) {
        // The module is not visible to the user for any reason.
        return null;
    }

    $completion = new \completion_info($cm->get_course());

    $completiondata = $completion->get_data($cm, false, $userid);

    if ($completiondata->completionstate != COMPLETION_INCOMPLETE) {
        return null;
    }

    return $factory->create_instance(
        get_string('view', 'flexbook'),
        new \moodle_url('/mod/flexbook/view.php', ['id' => $cm->id]),
        1,
        true
    );
}

/**
 * Render complete report row for a Flexbook user.
 *
 * @param \stdClass $course The course object.
 * @param \stdClass $user The user object.
 * @param cm_info|\stdClass $mod The course module object.
 * @param \stdClass $flexbook The Flexbook instance object.
 * @return void
 */
function flexbook_user_complete($course, $user, $mod, $flexbook) {
    global $DB;

    $completion = $DB->get_record_sql(
        'SELECT fc.*, fi.title AS lastviewedtitle
           FROM {flexbook_completion} fc
      LEFT JOIN {flexbook_items} fi
             ON fi.id = fc.lastviewed
            AND fi.cmid = fc.cmid
          WHERE fc.cmid = :cmid
            AND fc.userid = :userid',
        ['cmid' => $mod->id, 'userid' => $user->id]
    );
    if (!$completion) {
        echo '<p>' . get_string('notstarted', 'mod_flexbook') . '</p>';
        return;
    }

    $details = json_decode($completion->details ?? '{}', true);
    $totaltimespent = 0;
    $totalviews = 0;
    if (is_array($details)) {
        foreach ($details as $itemdetails) {
            if (!is_array($itemdetails)) {
                continue;
            }
            $totaltimespent += !empty($itemdetails['t']) ? (int) $itemdetails['t'] : 0;
            $totalviews += !empty($itemdetails['v']) ? (int) $itemdetails['v'] : 0;
        }
    }

    $lastviewed = '-';
    if (!empty($completion->lastviewedtitle)) {
        // Escaped here once: the other values are language strings.
        $lastviewed = format_string($completion->lastviewedtitle);
    } else if (!empty($completion->timeended)) {
        $lastviewed = get_string('endscreen', 'mod_flexbook');
    }

    $formattedduration = function (int $milliseconds): string {
        if ($milliseconds <= 0) {
            return '-';
        }
        $seconds = (int) floor($milliseconds / 1000);
        $hours = intdiv($seconds, HOURSECS);
        $minutes = intdiv($seconds % HOURSECS, MINSECS);
        $seconds = $seconds % MINSECS;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }
        return sprintf('%d:%02d', $minutes, $seconds);
    };

    $formatdate = function ($timestamp): string {
        return !empty($timestamp) ? userdate($timestamp, get_string('strftimedatetime', 'langconfig')) : '-';
    };

    echo '<table class="table table-sm table-striped small w-100">';
    echo '<thead>';
    echo '<tr>';
    echo '<th>' . get_string('timestarted', 'mod_flexbook') . '</th>';
    echo '<th>' . get_string('completionpercentage', 'mod_flexbook')
        . ($flexbook->completionpercentage
            ? ' (' . \mod_flexbook\util::reachable_threshold($flexbook->completionpercentage) . '%)' : '') . '</th>';
    echo '<th>' . get_string('xp', 'mod_flexbook') . '</th>';
    echo '<th>' . get_string('timecompleted', 'mod_flexbook') . '</th>';
    echo '<th>' . get_string('reachedend', 'mod_flexbook') . '</th>';
    echo '<th>' . get_string('lastviewed', 'mod_flexbook') . '</th>';
    echo '<th>' . get_string('totaltimespent', 'mod_flexbook') . '</th>';
    echo '<th>' . get_string('views', 'mod_flexbook') . '</th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';
    echo '<tr>';
    echo '<td>' . $formatdate($completion->timecreated) . '</td>';
    echo '<td>' . (int) $completion->completionpercentage . '%</td>';
    echo '<td>' . format_float((float) $completion->xp, 2, true, true) . '</td>';
    echo '<td>' . $formatdate($completion->timecompleted) . '</td>';
    echo '<td>' . (!empty($completion->timeended) ? get_string('yes') : get_string('no')) . '</td>';
    echo '<td>' . $lastviewed . '</td>';
    echo '<td>' . $formattedduration($totaltimespent) . '</td>';
    echo '<td>' . (int) $totalviews . '</td>';
    echo '</tr>';
    echo '</tbody>';
    echo '</table>';
}

/**
 * This function is called when a module instance is updated.
 *
 * @param \stdClass $moduleinstance The module instance object.
 * @return bool
 */
function flexbook_update_event($moduleinstance) {
    global $DB, $CFG;
    require_once($CFG->libdir . '/calendar/lib.php');

    // Start with creating the event.
    $event = new stdClass();
    $event->modulename  = 'flexbook';
    $event->courseid = $moduleinstance->course;
    $event->groupid = 0;
    $event->userid  = 0;
    $event->instance  = $moduleinstance->id;
    $event->type = CALENDAR_EVENT_TYPE_ACTION;

    // Convert the links to pluginfile. It is a bit hacky but at this stage the files
    // might not have been saved in the module area yet.
    $intro = $moduleinstance->intro;
    if ($draftid = file_get_submitted_draft_itemid('introeditor')) {
        $intro = file_rewrite_urls_to_pluginfile($intro, $draftid);
    }

    // We need to remove the links to files as the calendar is not ready
    // to support module events with file areas.
    $intro = strip_pluginfile_content($intro);
    if ($moduleinstance->showdescription == 1) {
        $event->description = [
            'text' => $intro,
            'format' => $moduleinstance->introformat,
        ];
    } else {
        $event->description = [
            'text' => '',
            'format' => $moduleinstance->introformat,
        ];
    }

    $eventtype = FLEXBOOK_EVENT_TYPE_DUE;
    if ($moduleinstance->completionexpected) {
        $event->name = get_string('calendardue', 'assign', $moduleinstance->name);
        $event->eventtype = $eventtype;
        $event->timestart = $moduleinstance->completionexpected;
        $event->timesort = $moduleinstance->completionexpected;
        $select = "modulename = :modulename
                       AND instance = :instance
                       AND eventtype = :eventtype
                       AND groupid = 0
                       AND courseid <> 0";
        $params = ['modulename' => 'flexbook', 'instance' => $moduleinstance->id, 'eventtype' => $eventtype];
        $event->id = $DB->get_field_select('event', 'id', $select, $params);

        // Now process the event.
        if ($event->id) {
            $calendarevent = calendar_event::load($event->id);
            $calendarevent->update($event, false);
        } else {
            calendar_event::create($event, false);
        }
    } else {
        $DB->delete_records('event', [
            'modulename' => 'flexbook',
            'instance' => $moduleinstance->id,
            'eventtype' => $eventtype,
        ]);
    }

    return true;
}

/**
 * Remove Scale from the modgrade group; these modules only support None and Point.
 *
 * @param MoodleQuickForm $mform
 * @return void
 */
function flexbook_remove_scale_grade_option(MoodleQuickForm $mform): void {
    global $CFG;
    require_once($CFG->dirroot . '/lib/form/modgrade.php');

    $gradefieldname = \core_grades\component_gradeitems::get_field_name_for_itemnumber('mod_flexbook', 0, 'grade');
    if (!$mform->elementExists($gradefieldname)) {
        return;
    }
    $group = $mform->getElement($gradefieldname);
    if (!$group instanceof MoodleQuickForm_modgrade) {
        return;
    }

    $elements = $group->getElements();
    $scaleindex = null;
    foreach ($elements as $i => $element) {
        $name = $element->getName();
        if ($name === 'modgrade_scale') {
            $scaleindex = $i;
        } else if ($name === 'modgrade_type' && method_exists($element, 'removeOption')) {
            $element->removeOption('scale');
        }
    }
    if ($scaleindex !== null) {
        $drop = [$scaleindex];
        if (isset($elements[$scaleindex - 1]) && $elements[$scaleindex - 1]->getName() === 'scalelabel') {
            $drop[] = $scaleindex - 1;
        }
        if (isset($elements[$scaleindex + 1]) && $elements[$scaleindex + 1]->getName() === 'scalespacer') {
            $drop[] = $scaleindex + 1;
        }
        foreach ($drop as $i) {
            unset($elements[$i]);
        }
        $group->setElements(array_values($elements));
    }
}

/**
 * Form elements for appearance and behavior settings.
 *
 * @param \MoodleQuickForm $mform The form.
 * @param \stdClass $current The current data.
 * @param array $sections The sections to include.
 * @return void
 */
function flexbook_appearanceandbehavior_form($mform, $current, $sections = ['appearance', 'behavior']) {
    global $CFG;
    if (in_array('appearance', $sections)) {
        $mform->addElement(
            'html',
            '<div class="iv-form-group row fitem"><div class="col-md-12 col-form-label d-flex pb-0  iv-pr-md-0">
        <h5 class="w-100 border-bottom">' . get_string('appearancesettings', 'mod_flexbook')
                . '</h5></div></div>',
        );

        // Set theme.
        if (get_config('mod_flexbook', 'allowcustomtheme')) {
            $themeobjects = get_list_of_themes();
            $themes = [];
            $themes[''] = get_string('forceno');
            foreach ($themeobjects as $key => $theme) {
                if (empty($theme->hidefromselector)) {
                    $themes[$key] = get_string('pluginname', 'theme_' . $theme->name);
                }
            }
            $mform->addElement('select', 'theme', get_string('forcetheme'), $themes);
        } else {
            $mform->addElement('hidden', 'theme', '');
        }
        $mform->setType('theme', PARAM_TEXT);

        $mform->addElement(
            'filemanager',
            'posterimage',
            get_string('posterimage', 'mod_flexbook'),
            null,
            flexbook_posterimage_file_options()
        );

        $aspectratios = [
            '' => get_string('unset', 'mod_flexbook'),
            '16:9' => '16:9',
            '21:9' => '21:9',
            '9:16' => '9:16',
            '3:4' => '3:4',
            '4:3' => '4:3',
            '1:1' => '1:1',
        ];
        $mform->addElement('select', 'aspectratio', get_string('aspectratio', 'mod_flexbook'), $aspectratios);

        // Use distraction-free mode.
        $group = [];
        $group[] = $mform->createElement(
            'advcheckbox',
            'distractionfreemode',
            '',
            get_string('distractionfreemode', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );

        // Start screen only: the book opens in a full viewport popup (default mode only).
        $group[] = $mform->createElement(
            'advcheckbox',
            'startscreenonly',
            '',
            get_string('startscreenonly', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );
        $mform->hideIf('startscreenonly', 'distractionfreemode', 'eq', 1);

        // Dark mode.
        $group[] = $mform->createElement(
            'advcheckbox',
            'darkmode',
            '',
            get_string('darkmode', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );
        $mform->hideIf('darkmode', 'distractionfreemode', 'eq', 0);

        // Kid theme.
        $group[] = $mform->createElement(
            'advcheckbox',
            'kidtheme',
            '',
            get_string('kidtheme', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );

        $group[] = $mform->createElement(
            'advcheckbox',
            'courseindex',
            '',
            get_string('courseindex', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );
        $mform->hideIf('courseindex', 'distractionfreemode', 'eq', 0);

        $group[] = $mform->createElement(
            'advcheckbox',
            'openchapterpanel',
            '',
            get_string('openchapterpanel', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );

        $group[] = $mform->createElement(
            'advcheckbox',
            'limitedwidth',
            '',
            get_string('limitedwidth', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );

        $mform->addGroup($group, 'appearancegroup', '', '', false);
        $mform->setDefault('limitedwidth', 0);
        $mform->hideIf('limitedwidth', 'aspectratio', 'neq', '');

        $characters = [
            'none' => get_string('none'),
            'duo' => get_string('duo', 'mod_flexbook'),
            'walle' => get_string('walle', 'mod_flexbook'),
            'panda' => get_string('panda', 'mod_flexbook'),
            'parrot' => get_string('parrot', 'mod_flexbook'),
            'monkey' => get_string('monkey', 'mod_flexbook'),
            'random' => get_string('random', 'mod_flexbook'),
        ];
        $mform->addElement('select', 'character', get_string('character', 'mod_flexbook'), $characters);
        $mform->setType('character', PARAM_ALPHA);
        $mform->setDefault('character', 'none');
        $mform->hideIf('character', 'kidtheme', 'notchecked');

        // 1.4.5 options.
        // Controls before completion.
        $controls = [
            ['controlbar', 'mod_flexbook'],
            ['chaptertoggle', 'mod_flexbook'],
            ['share', 'mod_flexbook'],
            ['fullscreen', 'mod_flexbook'],
            ['xpcounter', 'mod_flexbook'],
            ['interactioncounter', 'mod_flexbook'],
            ['interactionnavigation', 'mod_flexbook'],
        ];

        $mform->addElement(
            'static',
            'beforecompletionheader',
            '',
            '<b class="w-100 d-block">' . get_string('controlsbeforecompletion', 'mod_flexbook') . '</b>'
        );
        $group = [];
        foreach ($controls as $control) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $control[0],
                '',
                get_string($control[0], $control[1]),
                ['group' => 1],
                [0, 1]
            );
        }

        $mform->addGroup(
            $group,
            'beforecompletion',
            '',
            '',
            true
        );

        // Controls after completion.
        $mform->addElement(
            'static',
            'aftercompletionheader',
            '',
            '<b class="w-100 d-block">' . get_string('controlsaftercompletion', 'mod_flexbook') . '</b>'
        );
        $group = [];
        foreach ($controls as $control) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $control[0],
                '',
                get_string($control[0], $control[1]),
                ['group' => 1],
                [0, 1]
            );
        }

        $mform->addGroup(
            $group,
            'aftercompletion',
            '',
            '',
            true
        );

        $defaultappearance = flexbook_default_appearance();
        $mform->setDefaults([
            'beforecompletion' => $defaultappearance,
            'aftercompletion' => $defaultappearance,
        ]);
    }

    if (in_array('behavior', $sections)) {
        $mform->addElement(
            'html',
            '<div class="iv-form-group row fitem"><div class="col-md-12 col-form-label d-flex pb-0  iv-pr-md-0">
        <h5 class="w-100 border-bottom">' . get_string('behaviorsettings', 'mod_flexbook')
                . '</h5></div></div>',
        );

        $behaviors = [
            'preventskipping',
            'allowdeleteprogress',
        ];

        // Behavior before completion.
        $mform->addElement(
            'static',
            'beforecompletionbehaviorheader',
            '',
            '<b class="w-100 d-block">' . get_string('behaviorbeforecompletion', 'mod_interactivevideo') . '</b>'
        );
        $group = [];
        foreach ($behaviors as $behavior) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $behavior,
                '',
                get_string($behavior == 'preventskipping' ? 'preventskip' : $behavior, $behavior == 'preventskipping'
                    ? 'mod_flexbook' : 'mod_interactivevideo'),
                ['group' => 1],
                [0, 1]
            );
        }
        $mform->addGroup(
            $group,
            'beforecompletionbehavior',
            '',
            '',
            true
        );

        // Behavior after completion.
        $mform->addElement(
            'static',
            'aftercompletionbehaviorheader',
            '',
            '<b class="w-100 d-block">' . get_string('behavioraftercompletion', 'mod_interactivevideo') . '</b>'
        );
        $group = [];
        foreach ($behaviors as $behavior) {
            $group[] = $mform->createElement(
                'advcheckbox',
                $behavior,
                '',
                get_string($behavior == 'preventskipping' ? 'preventskip' : $behavior, $behavior == 'preventskipping'
                    ? 'mod_flexbook' : 'mod_interactivevideo'),
                ['group' => 1],
                [0, 1]
            );
        }
        $mform->addGroup(
            $group,
            'aftercompletionbehavior',
            '',
            '',
            true
        );

        // The reset also erases results that server-graded interactions recorded, so the teacher is told.
        $mform->addElement(
            'static',
            'allowdeleteprogresswarning',
            '',
            '<div class="alert alert-warning small mb-0">' . get_string('allowdeleteprogresswarning', 'mod_flexbook') . '</div>'
        );

        $defaultbehavior = flexbook_default_behavior();
        $mform->setDefaults([
            'beforecompletionbehavior' => $defaultbehavior,
            'aftercompletionbehavior' => $defaultbehavior,
        ]);
    }
}

/**
 * Default appearance settings
 *
 * @return array
 */
function flexbook_default_appearance() {
    $defaultappearance = get_config('mod_flexbook', 'defaultappearance');
    $defaultappearance = !empty($defaultappearance) ? explode(',', $defaultappearance) : [
        'controlbar',
        'chaptertoggle',
        'share',
        'fullscreen',
        'xpcounter',
        'interactioncounter',
        'interactionnavigation',
        'kidtheme',
    ];

    return [
        'controlbar' => in_array('controlbar', $defaultappearance) ? 1 : 0,
        'chaptertoggle' => in_array('chaptertoggle', $defaultappearance) ? 1 : 0,
        'share' => in_array('share', $defaultappearance) ? 1 : 0,
        'fullscreen' => in_array('fullscreen', $defaultappearance) ? 1 : 0,
        'aspectratio' => get_config('mod_flexbook', 'defaultaspectratio') ?? '',
        'kidtheme' => in_array('kidtheme', $defaultappearance) ? 1 : 0,
        'xpcounter' => in_array('xpcounter', $defaultappearance) ? 1 : 0,
        'interactioncounter' => in_array('interactioncounter', $defaultappearance) ? 1 : 0,
        'interactionnavigation' => in_array('interactionnavigation', $defaultappearance) ? 1 : 0,
    ];
}

/**
 * Default behavior settings
 *
 * @return array
 */
function flexbook_default_behavior() {
    $defaultbehavior = get_config('mod_flexbook', 'defaultbehavior');
    $defaultbehavior = !empty($defaultbehavior) ? explode(',', $defaultbehavior) : [];

    return [
        'preventskipping' => in_array('preventskipping', $defaultbehavior) ? 1 : 0,
        'allowdeleteprogress' => in_array('allowdeleteprogress', $defaultbehavior) ? 1 : 0,
    ];
}

/**
 * Options for the primary content type selector (activity icon).
 *
 * @return array Option value => label.
 */
function flexbook_get_primary_content_type_options() {
    $allplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
    $typeoptions = [];
    foreach ($allplugins as $pluginname) {
        $class = $pluginname . '\\main';
        if (!class_exists($class)) {
            continue;
        }
        $instance = new $class();
        if (!method_exists($instance, 'get_property')) {
            continue;
        }
        $prop = $instance->get_property();
        if (empty($prop['flexbook'])) {
            continue;
        }
        $typeoptions[$prop['name']] = $prop['title'];
    }

    if (count($typeoptions) >= 1) {
        return ['' => get_string('defaultflexbookicon', 'mod_flexbook')] + $typeoptions;
    }

    return ['' => get_string('defaultflexbookicon', 'mod_flexbook')];
}

/**
 * Build form default values from site-level Flexbook admin settings.
 *
 * Used by the course settings form and activity mod_form when no course overrides exist.
 *
 * @param int $courseid The course ID (optional).
 * @param int $contextid The course context ID (optional).
 * @return array Form field values keyed by element name.
 */
function flexbook_get_site_default_form_values($courseid = 0, $contextid = 0) {
    global $CFG;
    $values = flexbook_display_options(new \stdClass());
    $values['courseid'] = $courseid;
    $values['contextid'] = $contextid;
    $values['id'] = 0;
    $values['displayasstartscreen'] = 0;
    $values['completionpercentage'] = 0;
    $values['reachend'] = 0;
    $values['type'] = '';
    $values['grade'] = $CFG->gradepointdefault ?? 100;
    $values['gradepass'] = '';
    $values['gradecat'] = 0;
    $values['completionview'] = 0;
    $values['completionusegrade'] = 0;
    $values['endscreentext'] = [
        'text' => '',
        'format' => FORMAT_HTML,
        'itemid' => file_get_submitted_draft_itemid('endscreentext'),
    ];
    return $values;
}

/**
 * Apply grade and completion defaults to a Flexbook activity mod_form data array.
 *
 * @param array $defaultvalues Form default values (modified in place).
 * @param array $options Grade/completion options (typically from displayoptions JSON).
 * @return void
 */
function flexbook_apply_grade_completion_form_defaults(array &$defaultvalues, array $options) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $gradefieldname = \core_grades\component_gradeitems::get_field_name_for_itemnumber('mod_flexbook', 0, 'grade');
    $gradecatfieldname = \core_grades\component_gradeitems::get_field_name_for_itemnumber('mod_flexbook', 0, 'gradecat');
    $gradepassfieldname = \core_grades\component_gradeitems::get_field_name_for_itemnumber('mod_flexbook', 0, 'gradepass');

    if (array_key_exists('grade', $options) && $options['grade'] !== '' && $options['grade'] !== null) {
        $grade = $options['grade'];
        if (is_array($grade)) {
            // Modgrade expects a scalar default on the group element, not a subelement array.
            if (isset($grade['modgrade_point']) && $grade['modgrade_point'] !== '') {
                $defaultvalues[$gradefieldname] = $grade['modgrade_point'];
            }
        } else {
            $defaultvalues[$gradefieldname] = $grade;
        }
    }
    /* Scale is no longer offered, and a scale was stored as a NEGATIVE grade. A course-level
       default carrying one would otherwise reach a modgrade group that has no scale option left,
       which selects nothing. Clamped here as well as in data_preprocessing(), because this helper
       writes the field AFTER that clamp has run. */
    if (isset($defaultvalues[$gradefieldname]) && (int) $defaultvalues[$gradefieldname] < 0) {
        $defaultvalues[$gradefieldname] = 0;
    }

    if (array_key_exists('gradepass', $options) && $options['gradepass'] !== '' && $options['gradepass'] !== null) {
        $defaultvalues[$gradepassfieldname] = $options['gradepass'];
    }
    if (array_key_exists('gradecat', $options)) {
        $defaultvalues[$gradecatfieldname] = $options['gradecat'];
    }
    if (!empty($options['completionview'])) {
        $defaultvalues['completionview'] = 1;
        $defaultvalues['completion'] = COMPLETION_TRACKING_AUTOMATIC;
    }
    if (!empty($options['completionusegrade'])) {
        $defaultvalues['completionusegrade'] = 1;
        $defaultvalues['completion'] = COMPLETION_TRACKING_AUTOMATIC;
    }
}

/**
 * Format text fragment.
 *
 * Formats under the context core's fragment service validated ($args['context']), never under a
 * contextid argument, which the caller chooses freely and nothing checks. That context must be a
 * Flexbook the caller can open, or a course whose Flexbooks they manage: anywhere else this would
 * run the site's filters for anyone, in a context they have no business in.
 *
 * @param array $args The fragment arguments: text, format, and the context core resolved.
 * @return string
 * @throws \moodle_exception When the context is not one of those.
 */
function flexbook_output_fragment_format_text($args) {
    $text = $args['text'] ?? '';
    $format = $args['format'] ?? FORMAT_HTML;

    $context = $args['context'] ?? null;
    if (!$context instanceof context) {
        throw new moodle_exception('invalidcontext', 'error');
    }
    if ($context->contextlevel == CONTEXT_MODULE) {
        if (!get_coursemodule_from_id('flexbook', $context->instanceid, 0, false, IGNORE_MISSING)) {
            throw new moodle_exception('invalidcontext', 'error');
        }
        require_capability('mod/flexbook:view', $context);
    } else if ($context->contextlevel == CONTEXT_COURSE) {
        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:manage');
    } else {
        throw new moodle_exception('invalidcontext', 'error');
    }

    $text = format_text($text, $format, ['context' => $context]);

    return str_replace('brokenfile.php#', 'draftfile.php', $text);
}

/**
 * Build embed-only display options from URL parameters (not parent activity settings).
 *
 * @param int|null $dmode Dark mode URL param (dm). 1 enables, otherwise off.
 * @param int|null $kid Kid theme URL param (kid). 1 enables, otherwise off.
 * @return array Embed display options for AMD (#doptions).
 */
function flexbook_build_embed_options(?int $dmode, ?int $kid): array {
    return [
        'darkmode' => ($dmode === 1) ? 1 : 0,
        'kidtheme' => ($kid === 1) ? 1 : 0,
        'distractionfreemode' => 1,
    ];
}

/**
 * The theme a page may force from its forcetheme URL parameter, or null to ignore the parameter.
 *
 * Core offers a theme in the URL only when the site allows it ($CFG->allowthemechangeonurl, read in
 * lib/setup.php); this parameter is held to the same rule, with two more cases. The theme this activity
 * is configured to force changes nothing a viewer could not already see. And boost, core's base theme,
 * is what format_mtube's "Force Boost theme" course option sends for every activity it frames, so that
 * option keeps working on a site that does not allow a theme in the URL. Either way it has to be an
 * installed theme. A refused value is ignored silently, as core ignores a theme it cannot load.
 *
 * @param string|null $requested The forcetheme parameter as posted, or null when absent.
 * @param string $activitytheme The theme the activity forces (its displayoptions theme), or '' for none.
 * @return string|null The theme name to force, or null.
 */
function flexbook_url_theme(?string $requested, string $activitytheme): ?string {
    global $CFG;

    if ($requested === null || $requested === '') {
        return null;
    }
    if (!array_key_exists($requested, core_component::get_plugin_list('theme'))) {
        return null;
    }
    if (empty($CFG->allowthemechangeonurl) && $requested !== $activitytheme && $requested !== 'boost') {
        return null;
    }
    return $requested;
}

/**
 * Apply embed display options to the page (body classes and forced theme).
 *
 * @param array $embedoptions From flexbook_build_embed_options().
 * @param string|null $forcetheme Theme to force, already allowed by flexbook_url_theme(), or null.
 * @return void
 */
function flexbook_apply_embed_page_display(array $embedoptions, ?string $forcetheme = null): void {
    global $PAGE;

    if (!empty($embedoptions['kidtheme'])) {
        $PAGE->add_body_class('kidtheme');
    }
    if ($forcetheme) {
        $PAGE->force_theme($forcetheme);
    }
}

/**
 * Validate access to a standalone embedded interaction.
 *
 * Requires login and mod/flexbook:view on the parent activity. There is deliberately no way to
 * reach this while logged out: a credential accepted here would have to travel in a URL, and
 * docs/embed.md sets out what such a credential would have to look like before one is added.
 *
 * @param int $itemid flexbook_items.id (interaction id, not cmid).
 * @return array{item: stdClass, cm: cm_info, course: stdClass, moduleinstance: stdClass, context: context_module}
 * @throws moodle_exception
 */
function flexbook_validate_embed_access(int $itemid): array {
    global $DB;

    $item = $DB->get_record('flexbook_items', ['id' => $itemid]);
    if (!$item) {
        throw new moodle_exception('invalidinteraction', 'mod_flexbook');
    }

    // From the row's annotationid: its stored cmid is data a pack or an import wrote, not an authorisation source.
    [$cm] = \mod_flexbook\util::resolve_instance_context($item->annotationid);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $moduleinstance = $DB->get_record('flexbook', ['id' => $cm->instance], '*', MUST_EXIST);
    $context = context_module::instance($cm->id);

    require_login($course, true, $cm);

    $modinfo = get_fast_modinfo($course);
    $cm = $modinfo->get_cm($cm->id);

    if (!has_capability('mod/flexbook:view', $context)) {
        throw new moodle_exception('nopermissiontoview', 'mod_flexbook');
    }

    return [
        'item' => $item,
        'cm' => $cm,
        'course' => $course,
        'moduleinstance' => $moduleinstance,
        'context' => $context,
    ];
}

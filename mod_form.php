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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Form for adding and editing Flexbook instances
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_flexbook_mod_form extends moodleform_mod {
    /**
     * Plugins with mform.
     *
     * @var array
     */
    public $subplugins = [];

    /**
     * Constructor for the mod_flexbook_mod_form class.
     *
     * @param \stdClass $current
     * @param \stdClass $section
     * @param \stdClass $cm
     * @param \stdClass $course
     */
    public function __construct($current, $section, $cm, $course) {
        $allsubplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
        $subpluginclass = [];
        foreach ($allsubplugins as $subplugin) {
            $class = $subplugin . '\\fbmform';
            if (class_exists($class)) {
                $subpluginclass[] = $class;
            }
        }
        $this->subplugins = $subpluginclass;
        parent::__construct($current, $section, $cm, $course);
    }

    /**
     * Defines forms elements
     *
     * @return void
     */
    public function definition() {
        global $CFG, $PAGE;
        $PAGE->add_body_class('path-mod-interactivevideo');
        $bsaffix = $CFG->branch >= 500 ? '-bs' : '';
        $current = $this->current;

        $mform = $this->_form;

        // General fieldset.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', empty($CFG->formatstringstriptags) ? PARAM_CLEANHTML : PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        if (!empty($this->_features->introeditor)) {
            // Description element that is usually added to the General fieldset.
            $this->standard_intro_elements();
        }

        $mform->addElement(
            'advcheckbox',
            'showdescriptiononheader',
            '',
            get_string('displaydescriptiononactivityheader', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );

        $mform->addElement(
            'advcheckbox',
            'displayasstartscreen',
            '',
            get_string('displayasstartscreen', 'mod_flexbook'),
            ['group' => 1],
            [0, 1]
        );

        // End screen text.
        $mform->addElement(
            'editor',
            'endscreentext',
            get_string('endscreentext', 'mod_flexbook'),
            null,
            ['maxfiles' => EDITOR_UNLIMITED_FILES, 'noclean' => true]
        );
        $mform->setType('endscreentext', PARAM_RAW);

        // Primary content type – used to determine the activity icon.
        $typeoptions = flexbook_get_primary_content_type_options();
        if (count($typeoptions) > 1) {
            $mform->addElement('select', 'type', get_string('primarycontenttype', 'mod_flexbook'), $typeoptions);
            $mform->setType('type', PARAM_TEXT);
            $mform->setDefault('type', '');
            $mform->addHelpButton('type', 'primarycontenttype', 'mod_flexbook');
        } else {
            $mform->addElement('hidden', 'type', '');
            $mform->setType('type', PARAM_TEXT);
        }

        // APPEARANCE AND BEHAVIOR SETTINGS.
        $mform->addElement('header', 'videodisplayoptions', get_string('appearanceandbehaviorsettings', 'mod_flexbook'));

        flexbook_appearanceandbehavior_form($mform, $current);

        // Additional settings from external plugins.
        if (!empty($this->subplugins)) {
            $mform->addElement('header', 'additionalsettings', get_string('additionalsettings', 'mod_flexbook'));
            $count = 0;
            foreach ($this->subplugins as $plugin) {
                if (method_exists($plugin, 'definition')) {
                    $additionalfields = $plugin::definition($mform, $current); // Should return true if it has added fields.
                    $count += $additionalfields ? 1 : 0;
                }
            }
            if ($count == 0) {
                $mform->removeElement('additionalsettings');
            }
        }

        // Other standard elements that are displayed in their own fieldsets.
        $this->standard_grading_coursemodule_elements();
        flexbook_remove_scale_grade_option($this->_form);
        $this->standard_coursemodule_elements();
        $this->add_outcome_screen_elements();

        $this->add_action_buttons();
        $mform->addElement('html', \mod_flexbook\util::render_moodle_version());
    }

    /**
     * Custom completion rules should be added here
     *
     * @return array Contains the names of the added form elements
     */
    public function add_completion_rules() {
        global $CFG;
        $bsaffix = $CFG->branch >= 500 ? '-bs' : '';
        $mform = $this->_form;
        $suffix = '';
        if (method_exists($this, 'get_suffix')) {
            $suffix = $this->get_suffix();
        }
        $group = [];
        $completionpercentageenabledel = 'completionpercentageenabled' . $suffix;
        $group[] = &$mform->createElement(
            'checkbox',
            $completionpercentageenabledel,
            '',
            get_string('minimumcompletionpercentage', 'mod_flexbook')
        );
        $completionpercentageel = 'completionpercentage' . $suffix;
        $group[] = &$mform->createElement('text', $completionpercentageel, '', ['size' => 3]);
        $mform->setType($completionpercentageel, PARAM_INT);
        $group[] = &$mform->createElement(
            'html',
            "<span class=\"btn\" data$bsaffix-html=\"true\" data$bsaffix-toggle=\"tooltip\" "
                . "data$bsaffix-placement=\"right\" data$bsaffix-title=\""
                . get_string('completionpercentagehelp', 'mod_flexbook')
                . "\"><i class=\"fa fa-circle-question\"></i></span>"
        );
        $completionpercentagegroupel = 'completionpercentagegroup' . $suffix;
        $mform->addGroup($group, $completionpercentagegroupel, '', ' ', false);
        $mform->disabledIf($completionpercentageel, $completionpercentageenabledel, 'notchecked');

        $group = [];
        $group[] = &$mform->createElement(
            'checkbox',
            'reachend' . $suffix,
            '',
            get_string('completionreachend', 'mod_flexbook')
        );
        $mform->setType('reachend' . $suffix, PARAM_INT);
        $mform->addGroup($group, 'completionreachendgroup' . $suffix, '', ' ', false);

        $return = [$completionpercentagegroupel, 'completionreachendgroup' . $suffix];
        // Get other elements from plugins.
        foreach ($this->subplugins as $class) {
            if (!method_exists($class, 'customcompletion_definition')) {
                continue;
            }
            try {
                $els = $class::customcompletion_definition($mform, $suffix);
                $return = array_merge($return, $els);
            } catch (Exception $e) {
                continue;
            }
        }
        return $return;
    }

    /**
     * Determines if completion is enabled for this module.
     *
     * @param array $data The data from the form.
     * @return bool True if completion is enabled.
     */
    public function completion_rule_enabled($data) {
        $hascompletion = false;
        $suffix = '';
        if (method_exists($this, 'get_suffix')) {
            $suffix = $this->get_suffix();
        }
        // Default completion.
        if (isset($data['completionpercentageenabled' . $suffix]) && $data['completionpercentage' . $suffix] > 0) {
            $hascompletion = true;
        }

        // Reach end completion.
        if (isset($data['reachend' . $suffix]) && $data['reachend' . $suffix] == 1) {
            $hascompletion = true;
        }

        // Get other elements from plugins that extends ivhascompletion.
        foreach ($this->subplugins as $class) {
            if (!method_exists($class, 'completion_rule_enabled')) {
                continue;
            }
            try {
                $hascompletion = $class::completion_rule_enabled($data, $suffix) ? true : $hascompletion;
            } catch (Exception $e) {
                continue;
            }
        }
        return $hascompletion;
    }

    /**
     * Adds the outcome screen settings to the standard Outcomes section.
     *
     * Core builds that section, so the elements are moved into it rather than appended
     * after it. With outcomes off site-wide, or none available in the course, there is no
     * section and nothing to add.
     *
     * @return void
     */
    protected function add_outcome_screen_elements() {
        $mform = $this->_form;
        if (!$mform->elementExists('modoutcomes') || !$mform->elementExists('modstandardelshdr')) {
            return;
        }

        // Grouped under one label so the pair reads as settings about the outcomes above,
        // rather than as two more outcomes to tick.
        $checkboxes = [];
        $checkboxes[] = $mform->createElement(
            'advcheckbox',
            'showoutcomesonstartscreen',
            '',
            get_string('showoutcomesonstartscreen', 'mod_flexbook'),
            null,
            [0, 1]
        );
        $checkboxes[] = $mform->createElement(
            'advcheckbox',
            'showoutcomesonendscreen',
            '',
            get_string('showoutcomesonendscreen', 'mod_flexbook'),
            null,
            [0, 1]
        );

        $checkboxes[] = $mform->createElement(
            'advcheckbox',
            'showoutcomesonreport',
            '',
            get_string('showoutcomesonreport', 'mod_flexbook'),
            null,
            [0, 1]
        );

        $group = $mform->createElement(
            'group',
            'showoutcomesgroup',
            get_string('showoutcomes', 'mod_flexbook'),
            $checkboxes,
            ' ',
            false
        );
        $mform->insertElementBefore($group, 'modstandardelshdr');
        $mform->addHelpButton('showoutcomesgroup', 'showoutcomes', 'mod_flexbook');

        foreach (['showoutcomesonstartscreen', 'showoutcomesonendscreen', 'showoutcomesonreport'] as $name) {
            $mform->setType($name, PARAM_INT);
            $mform->setDefault($name, 0);
        }
    }

    /**
     * Prepare data before applying to populating form.
     *
     * @param array $defaultvalues The default values.
     * @return void
     */
    public function data_preprocessing(&$defaultvalues) {
        $gradefieldname = \core_grades\component_gradeitems::get_field_name_for_itemnumber('mod_flexbook', 0, 'grade');
        if (isset($defaultvalues[$gradefieldname]) && (int) $defaultvalues[$gradefieldname] < 0) {
            $defaultvalues[$gradefieldname] = 0;
        }

        if ($this->current->instance) {
            $suffix = '';
            if (method_exists($this, 'get_suffix')) {
                $suffix = $this->get_suffix();
            }
            // Handle end screen.
            $text = $defaultvalues['endscreentext'] ?? '';
            $defaultvalues['endscreentext'] = [];
            $draftitemid = file_get_submitted_draft_itemid('endscreentext');
            $defaultvalues['endscreentext']['format'] = FORMAT_HTML;
            $defaultvalues['endscreentext']['itemid'] = $draftitemid;
            $defaultvalues['endscreentext']['text'] = file_prepare_draft_area(
                $draftitemid,
                $this->context->id,
                'mod_flexbook',
                'endscreentext',
                0,
                ['subdirs' => 0],
                $text
            );

            // Handle poster image.
            $draftitemid = file_get_submitted_draft_itemid('posterimage');
            file_prepare_draft_area(
                $draftitemid,
                $this->context->id,
                'mod_flexbook',
                'posterimage',
                0,
                flexbook_posterimage_file_options()
            );
            $defaultvalues['posterimage'] = $draftitemid;

            // Handle display options.
            $displayoptions = [
                'showoutcomesonstartscreen',
                'showoutcomesonendscreen',
                'showoutcomesonreport',
                'showdescriptiononheader',
                'darkmode',
                'theme',
                'distractionfreemode',
                'startscreenonly',
                'courseindex',
                'beforecompletion',
                'aftercompletion',
                'beforecompletionbehavior',
                'aftercompletionbehavior',
                'aspectratio',
                'limitedwidth',
                'kidtheme',
                'openchapterpanel',
                'character',
            ];
            if (empty($defaultvalues['displayoptions'])) {
                $defaultvalues['displayoptions'] = json_encode(array_fill_keys($displayoptions, 0));
            }
            $defaultdisplayoptions = json_decode($defaultvalues['displayoptions'], true);
            foreach ($displayoptions as $option) {
                if ($option === 'limitedwidth' && !array_key_exists('limitedwidth', $defaultdisplayoptions)) {
                    $defaultvalues['limitedwidth'] = 1;
                    continue;
                }
                $defaultvalues[$option] = !empty($defaultdisplayoptions[$option]) ? $defaultdisplayoptions[$option] : 0;
                if ($option == 'theme' && empty($defaultvalues[$option])) {
                    $defaultvalues[$option] = '';
                }
                if (
                    in_array($option, [
                        'beforecompletion',
                        'aftercompletion',
                        'beforecompletionbehavior',
                        'aftercompletionbehavior',
                    ]) && $defaultvalues[$option] == 0
                ) {
                    $defaultvalues[$option] = [];
                }
            }

            // Handle completion requirements.
            $defaultvalues['completionpercentageenabled' . $suffix] =
                !empty($defaultvalues['completionpercentage' . $suffix]) ? 1 : 0;
            if (empty($defaultvalues['completionpercentage' . $suffix])) {
                $defaultvalues['completionpercentage' . $suffix] = 0;
            }

            // Reach end completion.
            if (isset($defaultvalues['extendedcompletion'])) {
                $customcompletion = json_decode($defaultvalues['extendedcompletion'], true);
                if (isset($customcompletion['reachend']) && $customcompletion['reachend'] == 1) {
                    $defaultvalues['reachend' . $suffix] = 1;
                } else {
                    $defaultvalues['reachend' . $suffix] = 0;
                }
            } else {
                $defaultvalues['reachend' . $suffix] = 0;
            }

            // Handle subplugin.
            foreach ($this->subplugins as $plugin) {
                if (!method_exists($plugin, 'data_preprocessing')) {
                    continue;
                }
                try {
                    $plugin::data_preprocessing($defaultvalues, $suffix);
                } catch (Exception $e) {
                    continue;
                }
            }
        } else {
            $this->apply_course_settings($defaultvalues);
        }
    }

    /**
     * Apply site defaults, optionally overlaid with course-level Flexbook settings.
     *
     * @param array $defaultvalues The form default values (modified in place).
     * @return void
     */
    protected function apply_course_settings(&$defaultvalues) {
        $sitedefaults = flexbook_get_site_default_form_values();
        $skipkeys = [
            'courseid', 'contextid', 'id', 'grade', 'gradepass', 'gradecat',
            'completionview', 'completionusegrade',
        ];
        foreach ($sitedefaults as $key => $value) {
            if (in_array($key, $skipkeys, true)) {
                continue;
            }
            $defaultvalues[$key] = $value;
        }
        flexbook_apply_grade_completion_form_defaults($defaultvalues, $sitedefaults);

        if (get_config('mod_flexbook', 'enablecoursesettings')) {
            $courseid = $this->get_course()->id;
            $settings = \mod_flexbook\util::get_course_settings($courseid);
            if ($settings) {
                $displayoptions = json_decode($settings->displayoptions ?? '', true) ?: [];
                $scalars = [
                    'theme', 'aspectratio', 'distractionfreemode', 'startscreenonly', 'darkmode', 'kidtheme',
                    'courseindex', 'openchapterpanel', 'limitedwidth', 'character', 'showdescriptiononheader', 'type',
                ];
                foreach ($scalars as $option) {
                    if (array_key_exists($option, $displayoptions)) {
                        $defaultvalues[$option] = $displayoptions[$option];
                    }
                }
                foreach (['beforecompletion', 'aftercompletion', 'beforecompletionbehavior', 'aftercompletionbehavior'] as $group) {
                    if (isset($displayoptions[$group]) && is_array($displayoptions[$group])) {
                        $defaultvalues[$group] = $displayoptions[$group];
                    }
                }

                $defaultvalues['displayasstartscreen'] = $settings->displayasstartscreen;
                if (!empty($settings->completionpercentage)) {
                    $defaultvalues['completionpercentage'] = $settings->completionpercentage;
                    $defaultvalues['completionpercentageenabled'] = 1;
                }
                $extendedcompletion = json_decode($settings->extendedcompletion ?? '', true);
                if (!empty($extendedcompletion['reachend'])) {
                    $defaultvalues['reachend'] = 1;
                }
                if (!empty($settings->endscreentext)) {
                    // The course's text with its files, copied into the draft the activity will be saved from.
                    $draftitemid = file_get_submitted_draft_itemid('endscreentext');
                    $endscreentext = file_prepare_draft_area(
                        $draftitemid,
                        context_course::instance($courseid)->id,
                        'mod_flexbook',
                        'endscreentext',
                        0,
                        ['subdirs' => 0],
                        $settings->endscreentext
                    );
                    $defaultvalues['endscreentext'] = [
                        'text' => $endscreentext,
                        'format' => FORMAT_HTML,
                        'itemid' => $draftitemid,
                    ];
                }
                if (array_key_exists('type', $displayoptions)) {
                    $defaultvalues['type'] = $displayoptions['type'];
                }
                flexbook_apply_grade_completion_form_defaults($defaultvalues, $displayoptions);
            }
        }

        if (
            !empty($defaultvalues['completionview'])
            || !empty($defaultvalues['completionusegrade'])
            || !empty($defaultvalues['reachend'])
            || !empty($defaultvalues['completionpercentageenabled'])
        ) {
            $defaultvalues['completion'] = COMPLETION_TRACKING_AUTOMATIC;
        }
    }

    /**
     * Validates the form data.
     *
     * @param array $data The form data.
     * @param array $files Uploaded files.
     * @return array Validation errors.
     */
    public function validation($data, $files) {
        global $USER;

        $errors = parent::validation($data, $files);

        // Completion percentage must be between 1 and 100.
        $suffix = method_exists($this, 'get_suffix') ? $this->get_suffix() : '';
        if (!empty($data['completionpercentageenabled' . $suffix])) {
            $percentage = (int) ($data['completionpercentage' . $suffix] ?? 0);
            if ($percentage < 1 || $percentage > 100) {
                $errors['completionpercentagegroup' . $suffix] = get_string('completionpercentageerror', 'mod_interactivevideo');
            }
        }

        if (!empty($data['posterimage'])) {
            $usercontext = \context_user::instance($USER->id);
            $fs = get_file_storage();
            $draftfiles = $fs->get_area_files(
                $usercontext->id,
                'user',
                'draft',
                $data['posterimage'],
                'id',
                false
            );
            foreach ($draftfiles as $file) {
                if ($file->get_filesize() > FLEXBOOK_POSTER_MAX_BYTES) {
                    $errors['posterimage'] = get_string(
                        'uploadfiletoolarge',
                        'mod_flexbook',
                        display_size(FLEXBOOK_POSTER_MAX_BYTES)
                    );
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Custom data should be added here
     *
     * @param \stdClass $data The data from the form.
     * @return void
     */
    public function data_postprocessing($data) {
        $suffix = '';
        if (method_exists($this, 'get_suffix')) {
            $suffix = $this->get_suffix();
        }
        if (!empty($data->completionunlocked)) {
            $completion = isset($data->{'completion'}) ? $data->{'completion'} : 0;
            $autocompletion = !empty($completion) && $completion == COMPLETION_TRACKING_AUTOMATIC;
            if ($autocompletion) {
                if (empty($data->{'completionpercentageenabled' . $suffix}) && $autocompletion) {
                    $data->{'completionpercentage'} = 0;
                }

                $customcompletion = [];
                // Reach end completion.
                if (isset($data->{'reachend' . $suffix}) && $data->{'reachend' . $suffix} == 1) {
                    $customcompletion['reachend'] = 1;
                }
                foreach ($this->subplugins as $class) {
                    if (!method_exists($class, 'data_postprocessing')) {
                        continue;
                    }
                    try {
                        $customcompletion = $class::data_postprocessing($data, $customcompletion, $suffix);
                    } catch (Exception $e) {
                        continue;
                    }
                }

                $data->{'extendedcompletion'} = json_encode($customcompletion);
            } else {
                $data->{'extendedcompletion'} = '';
            }
        }
    }
}

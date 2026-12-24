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

namespace mod_flexbook\form;

/**
 * Class base_form
 *
 * @package    mod_flexbook
 * @copyright  2024 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class base_form extends \core_form\dynamic_form {
    /** @var bool Whether the outcomes section has been added to this form. */
    protected $outcomesectionadded = false;

    /** @var string[] Keys of the completion tracking options this form offers. */
    protected $completiontrackingoptions = [];

    /** @var \stdClass|null The course module this submission writes to, resolved once. */
    private $targetcm = null;

    /** @var \stdClass|null The stored interaction (id, annotationid, cmid, type) when editing one. */
    private $targetitem = null;

    /** @var string|null The interaction type, resolved once; see authoritative_type(). */
    private $targettype = null;

    /** @var string[] Keys of the posted advanced JSON that are never merged into the form data. */
    private const RESERVED_ADVANCED_KEYS = ['id', 'annotationid', 'cmid', 'courseid', 'contextid', 'type'];

    /**
     * The course module this form writes to, resolved from the record rather than from the request.
     *
     * id, contextid, annotationid, cmid and courseid are all hidden fields the client submits. The
     * capability used to be checked against the submitted contextid while the update wrote the
     * submitted id, and nothing tied the two together — so holding the capability in one course was
     * enough to rewrite any interaction on the site: its title, content, XP, type, everything.
     *
     * An existing interaction is therefore located by its own id, and its activity comes from
     * annotationid on that row. A new one is located by the destination instance it is being added
     * to. Either way the context that gets authorised is the context that gets written.
     *
     * @return \stdClass The course module record.
     * @throws \moodle_exception When the submission names neither an interaction nor an instance.
     */
    private function get_target_cm(): \stdClass {
        if ($this->targetcm !== null) {
            return $this->targetcm;
        }

        $itemid = (int) $this->optional_param('id', 0, PARAM_INT);
        if ($itemid > 0) {
            [$this->targetitem, $cm] = \mod_flexbook\util::resolve_item_context($itemid);
            $this->targetcm = $cm;
            return $cm;
        }

        $instanceid = (int) $this->optional_param('annotationid', 0, PARAM_INT);
        if ($instanceid > 0) {
            [$cm] = \mod_flexbook\util::resolve_instance_context($instanceid);
            $this->targetcm = $cm;
            return $cm;
        }

        throw new \moodle_exception('invalidcontext', 'error');
    }

    /**
     * The values every write here must use, whatever the request asked for.
     *
     * contextid is a stored column, not decoration: the content types prepare and save their file
     * areas against it and the fragment renders pluginfile URLs from it, so a row written with a
     * foreign context serves its files out of that context. The type picks the content type that
     * renders and grades the row, see authoritative_type().
     *
     * @return array Field name => value, keyed as the flexbook_items columns.
     */
    protected function authoritative_fields(): array {
        $cm = $this->get_target_cm();
        return [
            'annotationid' => (int) $cm->instance,
            'cmid' => (int) $cm->id,
            'courseid' => (int) $cm->course,
            // From the course module, not get_context_for_dynamic_submission(), which content types override.
            'contextid' => (int) \context_module::instance($cm->id)->id,
            'type' => $this->authoritative_type(),
        ];
    }

    /**
     * The interaction type this form writes, never the one the browser posted.
     *
     * Editing, the stored row's type: only the form registered for that type may open the row
     * ({@see self::require_registered_form()}), and process_dynamic_submission() writes this type again
     * after a content type's own get_data() has run, so a form cannot turn an interaction into another
     * type. Creating, the type whose content type declares this form class as its flexbook form. A form
     * no enabled content type declares gets the empty type, which require_usable_type() refuses on save.
     *
     * @return string The interaction type name.
     */
    private function authoritative_type(): string {
        if ($this->targettype === null) {
            $this->get_target_cm();
            $this->targettype = '';
            if ($this->targetitem !== null) {
                $this->targettype = (string) $this->targetitem->type;
            } else {
                foreach (\mod_flexbook\util::get_all_activitytypes_unfiltered() as $properties) {
                    if (ltrim((string) ($properties['fbform'] ?? ''), '\\') === static::class) {
                        $this->targettype = (string) $properties['name'];
                        break;
                    }
                }
            }
        }
        return $this->targettype;
    }

    /**
     * Returns form context
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_module::instance($this->get_target_cm()->id);
    }

    /**
     * Checks access for dynamic submission
     *
     * mod/flexbook:edit, the capability interactions.php gates the whole editor on and every
     * authoring web service requires. :addinstance is a course-level capability about creating
     * activities, and asked at a module context it reached roles the activity's editor does not.
     */
    protected function check_access_for_dynamic_submission(): void {
        \mod_flexbook\local\coursestaff::require_staff($this->get_context_for_dynamic_submission(), 'mod/flexbook:edit');
        $this->require_registered_form();
    }

    /**
     * Refuse this class unless it is a content type's form, and on edit the one registered for the row's type.
     *
     * The browser names the form class, and every save writes what that class collected: a form of
     * another type would rewrite the row in its own shape, and this class, which declares no field,
     * would blank it. Creating, a subclass no content type declares is left to require_usable_type(),
     * which refuses its empty type on save. Editing a row whose type no enabled content type declares
     * is left to it as well: get_data() keeps the stored type, which it refuses, so no form can write
     * that row, and the editor still opens it for a teacher as it did.
     *
     * @return void
     * @throws \moodle_exception nopermissionform, core's refusal of a form class.
     */
    protected function require_registered_form(): void {
        $this->get_target_cm();
        $refused = static::class === self::class;
        if (!$refused && $this->targetitem !== null) {
            $registered = $this->registered_form_class((string) $this->targetitem->type);
            $refused = $registered !== null && $registered !== static::class;
        }
        if ($refused) {
            throw new \moodle_exception('nopermissionform', 'core_form');
        }
    }

    /**
     * The flexbook form class the content type of an interaction type declares.
     *
     * @param string $type The interaction type name.
     * @return string|null The class name without a leading backslash; null when no enabled content type has that name.
     */
    protected function registered_form_class(string $type): ?string {
        foreach (\mod_flexbook\util::get_all_activitytypes_unfiltered() as $properties) {
            if ((string) ($properties['name'] ?? '') === $type) {
                return ltrim((string) ($properties['fbform'] ?? ''), '\\');
            }
        }
        return null;
    }

    /**
     * Whether a submitted content bank id is a new choice this course may not use.
     *
     * Only a changed id is checked: one already stored was checked when it was chosen, and a second
     * editor who cannot see an unlisted item another author picked must still be able to edit the
     * rest of the interaction. The stored value comes from the primary, since it decides the check.
     *
     * @param mixed $contentid The submitted contentbank_content id.
     * @return bool True when the id is new and the course or the user may not use it.
     */
    protected function is_unusable_new_content($contentid): bool {
        global $DB;
        $contentid = (int) $contentid;
        if ($contentid <= 0) {
            return false;
        }
        $itemid = (int) $this->optional_param('id', 0, PARAM_INT);
        if ($itemid > 0) {
            $stored = \mod_flexbook\util::read_from_primary(
                function () use ($DB, $itemid) {
                    return $DB->get_field('flexbook_items', 'contentid', ['id' => $itemid]);
                },
                'flexbook_items'
            );
            if ((int) $stored === $contentid) {
                return false;
            }
        }
        return !\ivplugin_contentbank\main::can_use_content($contentid, $this->authoritative_fields()['courseid']);
    }

    /**
     * Return the submitted data with the fields that decide where the row lands forced.
     *
     * Forced here rather than in process_dynamic_submission() because the local_iv* content types
     * reimplement that method without calling parent and write what get_data() returns: this is
     * the one join point every form shares. The content bank check repeats validation() as a
     * backstop for a content type whose validation() does not call parent. The id is the resolved
     * interaction's (0 when creating), never the posted text. The type is the derived
     * one, so the usable-type check here refuses a disabled or unactivated type on every save path.
     *
     * @return \stdClass|null The submitted data, or null when the form did not validate.
     * @throws \moodle_exception When the type is not one the site may use, or the data newly names a
     *     content bank item this course may not use.
     */
    public function get_data() {
        $data = parent::get_data();
        if ($data === null) {
            return null;
        }
        foreach ($this->authoritative_fields() as $field => $value) {
            $data->{$field} = $value;
        }
        /* The id is the stored row's, or 0 when creating: the hidden field is PARAM_RAW and the content types
           that write get_data()->id directly would otherwise take what the browser posted. */
        $data->id = $this->targetitem !== null ? (int) $this->targetitem->id : 0;
        \mod_flexbook\util::require_usable_type($data->type);
        if ($this->is_unusable_new_content($data->contentid ?? 0)) {
            throw new \moodle_exception('invalidcontentid', 'ivplugin_contentbank');
        }
        return $data;
    }

    /**
     * Sets data for dynamic submission
     */
    public function set_data_for_dynamic_submission(): void {
        $data = new \stdClass();
        $this->set_data($data);
    }

    /**
     * Sets default data for the form
     * Other forms can use this method to set default data
     *
     * @return \stdClass
     */
    public function set_data_default() {
        $data = new \stdClass();
        $data->id = $this->optional_param('id', 0, PARAM_RAW);
        /* Derived on the display leg too: the content types prepare their draft areas from
           $data->contextid and the course defaults below are read by $data->courseid, and what is
           rendered back as hidden inputs here is what the browser posts on the save leg. */
        foreach ($this->authoritative_fields() as $field => $value) {
            $data->{$field} = $value;
        }
        $data->contentform = $this->optional_param('content', '', PARAM_RAW);
        $data->iframeurl = $this->optional_param('iframeurl', '', PARAM_TEXT);
        $data->contentid = $this->optional_param('contentid', null, PARAM_INT);
        $data->completiontracking = $this->optional_param('completiontracking', null, PARAM_TEXT);
        $data->xp = $this->optional_param('xp', null, PARAM_INT);
        $data->hascompletion = $this->optional_param('hascompletion', 0, PARAM_INT);
        $data->intg1 = $this->optional_param('intg1', null, PARAM_RAW);
        $data->intg2 = $this->optional_param('intg2', null, PARAM_RAW);
        $data->intg3 = $this->optional_param('intg3', null, PARAM_RAW);
        $data->char1 = $this->optional_param('char1', null, PARAM_RAW);
        $data->char2 = $this->optional_param('char2', null, PARAM_RAW);
        $data->char3 = $this->optional_param('char3', null, PARAM_RAW);
        $data->text1 = $this->optional_param('text1', '', PARAM_RAW);
        $data->text2 = $this->optional_param('text2', '', PARAM_RAW);
        $data->text3 = $this->optional_param('text3', '', PARAM_RAW);
        $data->requiremintime = $this->optional_param('requiremintime', 0, PARAM_INT);
        if ($data->completiontracking == 'view') {
            $data->requiremintimeview = $this->optional_param('requiremintime', 0, PARAM_INT);
            $data->requiremintime = 0;
        }
        $advancedsettings = json_decode($this->optional_param('advanced', '', PARAM_RAW) ?: '{}');

        // Load course-level defaults for this interaction type when adding a new item.
        if ($data->id == 0) {
            global $DB;
            $defaults = $DB->get_record('flexbook_defaults', [
                'courseid' => $data->courseid,
                'type' => $data->type,
            ], '*', IGNORE_MISSING);
            if ($defaults) {
                foreach ($defaults as $key => $value) {
                    $data->{$key} = $value;
                }
                $data->id = 0; // Keep the new item id at 0.
                $advancedsettings = json_decode($defaults->advanced ?? '{}');
                if ($defaults->completiontracking == 'view') {
                    $data->requiremintimeview = $defaults->requiremintime;
                    $data->requiremintime = 0;
                }
                unset($data->advanced);
            }
        }

        $data->timestamp = $this->optional_param('timestamp', 0, PARAM_FLOAT);
        $data->title = $this->optional_param('title', get_string('defaulttitle', 'mod_interactivevideo'), PARAM_TEXT);

        // Advanced settings: is a single field that contains all the advanced settings.
        if (is_object($advancedsettings)) {
            foreach ($advancedsettings as $key => $value) {
                if (!in_array((string) $key, self::RESERVED_ADVANCED_KEYS, true)) {
                    $data->{$key} = $value;
                }
            }
        }
        /* The posted JSON is the browser's, and the content types prepare their draft areas from
           $data->contextid and $data->id right after this: only the derived values may reach them. */
        foreach ($this->authoritative_fields() as $field => $value) {
            $data->{$field} = $value;
        }
        $data->id = $this->targetitem !== null ? (int) $this->targetitem->id : 0;
        // Prefilled against the activity the form was authorised for, not the posted annotationid.
        $data = \mod_interactivevideo\local\outcome_mapping::flatten_for_form(
            $data,
            'flexbook',
            (int) $this->get_target_cm()->instance
        );

        $instructions = $data->instructions ?? '';
        $format = $data->instructionsformat ?? FORMAT_HTML;
        if (
            !isset($data->instructionsformat) && $instructions !== ''
            && strip_tags($instructions) === $instructions
        ) {
            $format = FORMAT_MOODLE;
        }
        $data->instructionseditor = [
            'text' => $instructions,
            'format' => $format,
            'itemid' => 0,
        ];

        return $data;
    }

    /**
     * Get available annotation
     *
     * @param array $fitlers
     * @return array
     */
    public function get_annotations($fitlers = null) {
        $annotations = $this->optional_param('annotations', null, PARAM_RAW);
        if (!$annotations) {
            $jumpto = $this->optional_param('jumpto', null, PARAM_RAW);
            $jumptopass = $this->optional_param('jumptopass', null, PARAM_RAW);
            $jumptofail = $this->optional_param('jumptofail', null, PARAM_RAW);
            $backto = $this->optional_param('backto', null, PARAM_RAW);

            $jumpto = str_replace('@@ANNOID#', '', (string)$jumpto);
            $jumptopass = str_replace('@@ANNOID#', '', (string)$jumptopass);
            $jumptofail = str_replace('@@ANNOID#', '', (string)$jumptofail);
            $backto = str_replace('@@ANNOID#', '', (string)$backto);
            $return = [];
            if ($jumpto) {
                $return[$jumpto] = get_string('jumpto', 'mod_flexbook');
            }
            if ($jumptopass) {
                $return[$jumptopass] = get_string('jumptopass', 'mod_flexbook');
            }
            if ($jumptofail) {
                $return[$jumptofail] = get_string('jumptofail', 'mod_flexbook');
            }
            if ($backto) {
                $return[$backto] = get_string('backto', 'mod_flexbook');
            }
            return $return;
        }
        $annotations = json_decode($annotations, true);
        // Remove the current annotation.
        $annotations = array_filter($annotations, function ($annotation) {
            return (string)$annotation['id'] !== (string)$this->optional_param('id', null, PARAM_RAW);
        });
        if ($fitlers) {
            foreach ($fitlers as $key => $value) {
                $annotations = array_filter($annotations, function ($annotation) use ($key, $value) {
                    return $annotation[$key] == $value;
                });
            }
        }
        $return = [];
        $return['previousinteraction'] = get_string('previousinteraction', 'mod_flexbook');
        $return['nextinteraction'] = get_string('nextinteraction', 'mod_flexbook');
        $return['endscreen'] = get_string('endscreen', 'mod_flexbook');
        $return['firstpage'] = get_string('firstpage', 'mod_flexbook');

        foreach ($annotations as $annotation) {
            $return[(string)$annotation['id']] = $annotation['formattedtitle'];
        }
        return $return;
    }

    /**
     * Jump section fields
     * @param bool $hascompletion
     * @param bool $jumptopassfail
     * @return void
     */
    public function jump_section_fields($hascompletion = false, $jumptopassfail = false) {
        $mform = &$this->_form;
        $allannotations = $this->get_annotations() ?? [];
        $annotations = $allannotations;
        // These are handled by default '' values for jumpto and backto.
        unset($annotations['previousinteraction']);
        unset($annotations['nextinteraction']);

        $mform->addElement('hidden', 'annotations');
        $mform->setType('annotations', PARAM_RAW);
        $nextannotations = ['' => get_string('next', 'mod_flexbook')] + $annotations;
        $prevannotations = [
            '' => get_string('previous', 'mod_flexbook'),
            'previouslyviewed' => get_string('previouslyviewed', 'mod_flexbook'),
        ] + $annotations;
        $mform->addElement('header', 'jumpsection', get_string('navigation', 'mod_flexbook'));
        $mform->setExpanded('jumpsection', false);
        $mform->addElement('select', 'backto', get_string('backto', 'mod_flexbook'), $prevannotations);
        $mform->setType('backto', PARAM_RAW);
        $mform->addElement('select', 'jumpto', get_string('jumpto', 'mod_flexbook'), $nextannotations);
        $mform->setType('jumpto', PARAM_RAW);

        if ($hascompletion) {
            // Prevent skip: requires completion before jumping to the next annotation.
            $elements = [];
            $elements[] = $mform->createElement(
                'advcheckbox',
                'preventskip',
                '',
                get_string('preventskip', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elements[] = $mform->createElement(
                'advcheckbox',
                'locked',
                '',
                get_string('lockedtillcomplete', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elements[] = $mform->createElement(
                'static',
                'lockeddesc',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('locked_desc', 'mod_flexbook') . '</span>'
            );
            $mform->addGroup($elements, 'lockedgroup', '', '', false);
            $mform->hideIf('lockedgroup', 'completiontracking', 'eq', 'none');

            if ($jumptopassfail) {
                // Jump to option on pass grade.
                $mform->addElement('select', 'jumptopass', get_string('jumptopass', 'mod_flexbook'), ['' => get_string('default')]
                    + $allannotations);
                $mform->setType('jumptopass', PARAM_RAW);

                // Jump to option on fail grade.
                $mform->addElement('select', 'jumptofail', get_string('jumptofail', 'mod_flexbook'), ['' => get_string('default')]
                    + $allannotations);
                $mform->setType('jumptofail', PARAM_RAW);

                // Hide if completion tracking is null or view or manual.
                $mform->hideIf('jumptofail', 'completiontracking', 'in', ['none', 'view', 'manual']);
                $mform->hideIf('jumptopass', 'completiontracking', 'in', ['none', 'view', 'manual']);
            }
        }
    }

    /**
     * Form definition
     */
    public function definition() {
        $mform = $this->_form;
    }

    /**
     * Pre processing data before saving to database
     *
     * @param \stdClass $data
     * @return \stdClass
     */
    public function pre_processing_data($data) {
        if (!isset($data->completiontracking) || $data->completiontracking == 'none') {
            $data->xp = 0;
            $data->hascompletion = 0;
        } else {
            $data->hascompletion = 1;
        }
        if (($data->completiontracking ?? '') == 'view') {
            $data->requiremintime = $data->requiremintimeview;
        }
        return $data;
    }

    /**
     * Process data before returning to front end.
     *
     * A new interaction gets its place in the book here.
     *
     * @param \stdClass $fromform
     * @return \stdClass
     * @throws \moodle_exception When the order cannot be written; the new interaction is deleted then.
     */
    public function data_post_processing($fromform) {
        global $DB;
        // We don't want to use $fromform because they are a bunch of other fields.
        $fromform = $DB->get_record('flexbook_items', ['id' => $fromform->id]);

        if ($this->targetitem === null) {
            // Here and not beside the insert: most content types insert for themselves, and every one ends here.
            \mod_flexbook\util::place_new_item($fromform);
        }
        // Delete the cache, so it will be updated.
        \mod_flexbook\util::invalidate_items_cache($fromform->cmid);

        $fromform->formattedtitle = format_string($fromform->title);
        return $fromform;
    }

    /**
     * Process dynamic submission
     *
     * @return \stdClass
     */
    public function process_dynamic_submission() {
        global $DB;
        // We're going to submit the data to database. If id is not 0, we're updating an existing record.
        $fromform = $this->get_data();
        /* Pinned again here because a content type's get_data() runs after the parent's and may set them:
           the row written is the one authorised, and keeps its type. */
        $fromform->id = $this->targetitem !== null ? (int) $this->targetitem->id : 0;
        $fromform->type = $this->authoritative_type();
        $fromform = $this->pre_processing_data($fromform);
        $fromform->advanced = $this->process_advanced_settings($fromform);

        if ($fromform->id > 0) {
            $fromform->timemodified = time();
            $DB->update_record('flexbook_items', $fromform);
        } else {
            $fromform->timecreated = time();
            $fromform->timemodified = $fromform->timecreated;
            $fromform->id = $DB->insert_record('flexbook_items', $fromform);
        }

        $fromform = $this->data_post_processing($fromform);

        return $fromform;
    }

    /**
     * Process advanced settings
     *
     * @param \stdClass $data
     * @return string
     */
    public function process_advanced_settings($data) {
        global $DB;
        if (isset($data->instructionseditor) && is_array($data->instructionseditor)) {
            $data->instructions = $data->instructionseditor['text'] ?? '';
            $data->instructionsformat = $data->instructionseditor['format'] ?? FORMAT_HTML;
        }

        $adv = new \stdClass();
        $properties = [
            'hideheader' => 0,
            'deletebeforecomplete' => 0,
            'deleteaftercomplete' => 0,
            'visiblebeforecompleted' => 1,
            'visibleaftercompleted' => 1,
            'clickablebeforecompleted' => 1,
            'clickableaftercompleted' => 1,
            'rerunbeforecompleted' => 0,
            'rerunaftercompleted' => 0,
            'removeaftercompletion' => 0,
            'removeafteractivitycompletion' => 0,
            'preventskip' => 0,
            'locked' => 0,
            'jumpto' => '',
            'jumptopass' => '',
            'jumptofail' => '',
            'backto' => '',
            'bottomheader' => 0,
            'instructions' => '',
            'instructionsformat' => FORMAT_HTML,
            'hideinstructionsoncomplete' => 0,
        ];
        foreach ($properties as $key => $default) {
            $value = isset($data->{$key}) ? $data->{$key} : $default;
            // Add prefix for navigation fields.
            if (in_array($key, ['jumpto', 'jumptopass', 'jumptofail', 'backto']) && is_numeric($value) && $value > 0) {
                $value = '@@ANNOID#' . $value;
            }
            $adv->{$key} = $value;
        }

        /* Outcome links. The stored row is read back so a changed mapping can queue a rating
           pass over everyone's existing progress. The activity is the one get_target_cm()
           authorised: this runs before process_dynamic_submission() overwrites the posted
           annotationid, which would otherwise choose whose outcomes are collected and whose
           ratings are recomputed. */
        $instanceid = (int) $this->get_target_cm()->instance;
        $old = !empty($data->id)
            ? $DB->get_record('flexbook_items', ['id' => $data->id], 'id, advanced, xp', IGNORE_MISSING)
            : null;
        $mapping = \mod_interactivevideo\local\outcome_mapping::collect_from_form(
            $data,
            'flexbook',
            $instanceid,
            $old ? $old->advanced : null
        );
        \mod_interactivevideo\local\outcome_mapping::encode($adv, $mapping);
        \mod_interactivevideo\local\outcome_mapping::queue_backfill_if_changed(
            'flexbook',
            $instanceid,
            $old ? $old->advanced : null,
            $mapping,
            $old ? $old->xp : null,
            $data->xp ?? null
        );

        return json_encode($adv);
    }

    /**
     * Used to set the form elements for the standard fields
     * @param bool $section Whether to add the General section header
     * that are common to all interactions
     */
    public function standard_elements($section = true) {
        $mform = &$this->_form;
        $attributes = $mform->getAttributes();
        $attributes['data-name'] = 'interaction-form';
        $mform->setAttributes($attributes);
        $mform->addElement('hidden', 'contextid', null);
        $mform->setType('contextid', PARAM_INT);

        $mform->addElement('hidden', 'type', null);
        $mform->setType('type', PARAM_TEXT);

        $mform->addElement('hidden', 'id', null);
        $mform->setType('id', PARAM_RAW);

        $mform->addElement('hidden', 'courseid', null);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('hidden', 'cmid', null);
        $mform->setType('cmid', PARAM_INT);

        $mform->addElement('hidden', 'annotationid', null);
        $mform->setType('annotationid', PARAM_RAW);

        $mform->addElement('hidden', 'hascompletion', null);
        $mform->setType('hascompletion', PARAM_INT);

        // Carries the global-interaction sentinel (-1) so it survives form save.
        $mform->addElement('hidden', 'timestamp', 0);
        $mform->setType('timestamp', PARAM_FLOAT);

        if ($section) {
            $mform->addElement('header', 'general', get_string('general', 'form'));
        }
    }

    /**
     * Standard ompletion tracking field
     *
     * @param string $default
     * @param array $options
     * @return void
     */
    public function completion_tracking_field($default, $options = []) {
        $mform = &$this->_form;
        if (empty($options)) {
            $options = [
                'none' => get_string('completionnone', 'mod_interactivevideo'),
                'manual' => get_string('completionmanual', 'mod_interactivevideo'),
                'view' => get_string('completiononview', 'mod_interactivevideo'),
            ];
        }
        $this->completiontrackingoptions = array_keys($options);
        $this->render_dropdown(
            'completiontracking',
            '<i class="bi bi-check2-square iv-mr-2"></i>' . get_string('completiontracking', 'mod_interactivevideo'),
            $options
        );
        $mform->setType('completiontracking', PARAM_TEXT);
        $mform->setDefault('completiontracking', $default);
        $mform->addElement(
            'text',
            'requiremintime',
            '<i class="bi bi-clock iv-mr-2"></i>' . get_string('requiremintime', 'mod_interactivevideo')
        );
        $mform->setType('requiremintime', PARAM_INT);
        $mform->setDefault('requiremintime', 0);
        $mform->addRule('requiremintime', null, 'numeric', null, 'client');
        $mform->hideIf('requiremintime', 'completiontracking', 'neq', 'manual');
        $mform->addHelpButton('requiremintime', 'requiremintime', 'mod_interactivevideo');

        $mform->addElement(
            'text',
            'requiremintimeview',
            '<i class="bi bi-clock iv-mr-2"></i>' . get_string('requiremintime', 'mod_interactivevideo')
        );
        $mform->setType('requiremintimeview', PARAM_INT);
        $mform->setDefault('requiremintimeview', 0);
        $mform->addRule('requiremintimeview', null, 'numeric', null, 'client');
        $mform->hideIf('requiremintimeview', 'completiontracking', 'neq', 'view');
        $mform->addHelpButton('requiremintimeview', 'requiremintime', 'mod_interactivevideo');
    }

    /**
     * XP field
     *
     * @param int $xp default value
     * @return void
     */
    public function xp_form_field($xp = 0) {
        $mform = &$this->_form;
        $mform->addElement('text', 'xp', '<i class="bi bi-star iv-mr-2"></i>' . get_string('xp', 'mod_interactivevideo'));
        $mform->setType('xp', PARAM_INT);
        $mform->addRule('xp', null, 'numeric', null, 'client');
        $mform->setDefault('xp', $xp);
    }

    /**
     * Advanced form fields
     *
     * @param array $options
     * @return void
     */
    public function advanced_form_fields($options = []) {
        // Normalize options.
        $options += [
            'title' => true, // Whether to show title field.
            'hascompletion' => false, // Whether the interaction has completion tracking.
            'visibility' => true, // Whether to show visibility options.
            'click' => true, // Whether to show clickability options.
            'rerun' => true, // Whether the interaction starts fresh when re-launch.
            'remove' => true, // Whether to remove the interaction from the list after completion.
        ];

        $mform = &$this->_form;

        if ($options['hascompletion']) {
            $this->outcome_form_fields();
        }

        $mform->addElement('header', 'advanced', get_string('advanced', 'mod_interactivevideo'));
        // Collapse the advanced fields by default.
        $mform->setExpanded('advanced', false);

        $mform->addElement(
            'editor',
            'instructionseditor',
            get_string('instructions', 'mod_flexbook'),
            ['rows' => 5, 'class' => 'w-100'],
            $this->instructions_editor_options()
        );
        $mform->addHelpButton('instructionseditor', 'instructions', 'mod_flexbook');
        $mform->setType('instructionseditor', PARAM_RAW);

        $mform->addElement(
            'advcheckbox',
            'hideinstructionsoncomplete',
            get_string('hideinstructionsoncomplete', 'mod_flexbook'),
            get_string('hideinstructionsoncomplete_desc', 'mod_flexbook')
        );
        $mform->setType('hideinstructionsoncomplete', PARAM_INT);

        if ($options['title']) {
            // Hide interaction title.
            $elementarray = [];
            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'hideheader',
                '',
                get_string('hidetitle', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'bottomheader',
                '',
                get_string('headerbottom', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elementarray[] = $mform->createElement(
                'static',
                'hideheaderdesc',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('hidetitle_desc', 'mod_flexbook') . ' '
                    . get_string('headerbottom_desc', 'mod_flexbook') . '</span>'
            );

            $mform->addGroup($elementarray, '', get_string('interactiontitle', 'mod_flexbook'));
        }

        // Delete completion data.
        if ($options['hascompletion']) {
            $elementarray = [];
            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'deletebeforecomplete',
                '',
                get_string('beforeactivitycompletion', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'deleteaftercomplete',
                '',
                get_string('afteractivitycompletion', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elementarray[] = $mform->createElement(
                'static',
                'deletecompletion',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('deletecompletiondesc', 'mod_interactivevideo') . '</span>'
            );
            $mform->addGroup($elementarray, '', get_string('deletecompletion', 'mod_interactivevideo'));
        }

        if ($options['visibility']) {
            $elementarray = [];

            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'visiblebeforecompleted',
                '',
                $options['hascompletion'] ?
                    get_string('beforecompletion', 'mod_interactivevideo') : get_string('yes'),
                ["group" => 1],
                [0, 1]
            );

            if ($options['hascompletion']) {
                $elementarray[] = $mform->createElement(
                    'advcheckbox',
                    'visibleaftercompleted',
                    '',
                    get_string('aftercompletion', 'mod_interactivevideo'),
                    ["group" => 1],
                    [0, 1]
                );
            }
            $elementarray[] = $mform->createElement(
                'static',
                'visibilityonnav',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('visibilityonnav_desc', 'mod_flexbook') . '</span>'
            );

            $mform->addGroup($elementarray, '', get_string('visibilityonnav', 'mod_flexbook'));

            $mform->setDefault('visiblebeforecompleted', 1);
            $mform->setDefault('visibleaftercompleted', 1);
        }

        if ($options['click']) {
            $elementarray = [];

            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'clickablebeforecompleted',
                '',
                $options['hascompletion'] ?
                    get_string('beforecompletion', 'mod_interactivevideo') : get_string('yes'),
                ["group" => 1],
                [0, 1]
            );

            if ($options['hascompletion']) {
                $elementarray[] = $mform->createElement(
                    'advcheckbox',
                    'clickableaftercompleted',
                    '',
                    get_string('aftercompletion', 'mod_interactivevideo'),
                    ["group" => 1],
                    [0, 1]
                );
            }
            $elementarray[] = $mform->createElement(
                'static',
                'clickability',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('clickability_desc', 'mod_flexbook') . '</span>'
            );
            $mform->addGroup($elementarray, '', get_string('clickability', 'mod_interactivevideo'));
            $mform->setDefault('clickablebeforecompleted', 1);
            $mform->setDefault('clickableaftercompleted', 1);
        }

        if ($options['rerun']) {
            $elementarray = [];

            $elementarray = [];

            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'rerunbeforecompleted',
                '',
                $options['hascompletion'] ?
                    get_string('beforecompletion', 'mod_interactivevideo') : get_string('yes'),
                ["group" => 1],
                [0, 1]
            );

            if ($options['hascompletion']) {
                $elementarray[] = $mform->createElement(
                    'advcheckbox',
                    'rerunaftercompleted',
                    '',
                    get_string('aftercompletion', 'mod_interactivevideo'),
                    ["group" => 1],
                    [0, 1]
                );
            }
            $elementarray[] = $mform->createElement(
                'static',
                'rerun',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('rerun_desc', 'mod_flexbook') . '</span>'
            );
            $mform->addGroup($elementarray, '', get_string('rerun', 'mod_flexbook'));
            $mform->setDefault('rerunbeforecompleted', 0);
            $mform->setDefault('rerunaftercompleted', 0);
        }

        if ($options['remove']) {
            $elementarray = [];
            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'removeaftercompletion',
                '',
                get_string('aftercompletion', 'mod_interactivevideo'),
                ["group" => 1],
                [0, 1]
            );
            $elementarray[] = $mform->createElement(
                'advcheckbox',
                'removeafteractivitycompletion',
                '',
                get_string('afteractivitycompletion', 'mod_flexbook'),
                ["group" => 1],
                [0, 1]
            );
            $elementarray[] = $mform->createElement(
                'static',
                'removeafteractivitycompletiondesc',
                '',
                '<span class="text-muted small w-100 d-block">'
                    . get_string('removal_desc', 'mod_flexbook') . '</span>'
            );
            $mform->addGroup($elementarray, '', get_string('removal', 'mod_flexbook'));
        }
    }

    /**
     * Adds the "Outcomes" section, once, when the site has outcomes enabled.
     *
     * Called from advanced_form_fields() so the section sits before "Advanced", and from
     * close_form() for the few scored types that never add an advanced section.
     *
     * @return void
     */
    public function outcome_form_fields() {
        if ($this->outcomesectionadded || !\mod_interactivevideo\local\outcome_mapping::is_enabled()) {
            return;
        }
        $this->outcomesectionadded = true;

        // The activity the form was authorised for, so a posted annotationid cannot list another's outcomes.
        $cm = $this->get_target_cm();
        \mod_interactivevideo\local\outcome_mapping::add_form_fields(
            $this->_form,
            'flexbook',
            (int) $cm->instance,
            (int) $cm->id,
            \mod_interactivevideo\local\outcome_mapping::default_mode_for_tracking($this->completiontrackingoptions),
            \mod_interactivevideo\local\outcome_mapping::has_mapping($this->optional_param('advanced', null, PARAM_RAW))
        );
    }

    /**
     * Standard close form element
     *
     * @return void
     */
    public function close_form() {
        $mform = &$this->_form;
        if ($mform->elementExists('xp') || $mform->elementExists('completiontracking')) {
            $this->outcome_form_fields();
        }
        $mform->addElement('static', 'buttonar', '');
        $mform->closeHeaderBefore('buttonar');
        $this->set_display_vertical();
    }

    /**
     * Validation
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $errors += \mod_interactivevideo\local\outcome_mapping::validate_form(
            (array) $data,
            'flexbook',
            (int) $this->get_target_cm()->instance
        );

        // A content bank id is a hidden field: the picker offering only usable items proves nothing.
        if ($this->is_unusable_new_content($data['contentid'] ?? 0)) {
            $element = $this->_form->elementExists('contentvalidation') ? 'contentvalidation' : 'contentid';
            $errors[$element] = get_string('invalidcontentid', 'ivplugin_contentbank');
        }

        if (isset($data['interactiontype'])) {
            $type = $data['interactiontype'];
            if ($type === 'gotourl') {
                if (empty($data['gotourl'])) {
                    $errors['gotourl'] = get_string('required');
                }
            } else if ($type === 'playaudio') {
                if (empty($data['audio'])) {
                    $errors['audio'] = get_string('required');
                } else {
                    $usercontext = \context_user::instance($GLOBALS['USER']->id);
                    $fs = get_file_storage();
                    $draftfiles = $fs->get_area_files($usercontext->id, 'user', 'draft', $data['audio'], 'id', false);
                    if (count($draftfiles) == 0) {
                        $errors['audio'] = get_string('required');
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Editor options
     *
     * @return array
     */
    public function editor_options() {
        global $COURSE;
        return [
            'maxbytes' => $COURSE->maxbytes,
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'changeformat' => 1,
            'noclean' => 1,
            'context' => $this->get_context_for_dynamic_submission(),
        ];
    }

    /**
     * Editor options for the instructions field (no file uploads).
     *
     * @return array
     */
    public function instructions_editor_options() {
        return [
            'maxbytes' => 0,
            'maxfiles' => 0,
            'subdirs' => 0,
            'changeformat' => 1,
            'context' => $this->get_context_for_dynamic_submission(),
        ];
    }

    /**
     * Render select dropdown based on Moodle version.
     *
     * @param string $name
     * @param string $label
     * @param mixed $opts
     * @param array $attributes
     * @return void
     */
    public function render_dropdown($name, $label, $opts, $attributes = []) {
        $mform = &$this->_form;
        // Originally, we wanted to use the new dropdown in 4.4, but it looks ugly, so we'll stick with the old one.
        // Keeping it here now in case we want to switch back.
        $mform->addElement('select', $name, $label, $opts, $attributes);
    }

    /**
     * Returns page URL for dynamic submission
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/mod/flexbook/view.php', [
            'id' => $this->optional_param('id', null, PARAM_RAW),
        ]);
    }
}

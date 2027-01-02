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

namespace mod_flexbook\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_flexbook\local\coursestaff;
use mod_flexbook\util;

/**
 * Class actions
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class actions extends external_api {
    /**
     * Default parameters
     *
     * @return external_function_parameters
     */
    public static function default_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'id' => new external_value(PARAM_INT, 'The ID of the item to be duplicated', VALUE_REQUIRED),
        ]);
    }

    /**
     * Duplicate parameters
     *
     * @return external_function_parameters
     */
    public static function default_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status of the duplication'),
            'data' => new external_value(PARAM_RAW, 'The data of the duplicated item in JSON format'),
        ]);
    }

    /**
     * Enter and authorise a module context that was resolved from the object being acted on.
     *
     * The contextid every one of these functions accepts is chosen by the caller and says nothing
     * about the record named alongside it, so checking a capability against it authorises the wrong
     * activity: anyone holding the capability in one course could act on any course. Each function
     * therefore resolves the course module from the id it is about — the item, the completion row,
     * the instance — and comes here with that context.
     *
     * A learner's capability (mod/flexbook:view) is asked as such; any other is a staff capability and is asked
     * through the staff rule ({@see coursestaff::require_staff()}), because validate_context() admits a teacher whose
     * own enrolment lapsed as a temporary guest wherever guest access needs no password, and their role still holds
     * it. Who lacks the capability gets "no permission", as before the rule.
     *
     * @param \context $context The module context of the activity being acted on.
     * @param string $capability The capability the caller must hold there.
     * @return void
     * @throws \moodle_exception nopermission without the capability.
     * @throws \require_login_exception When a staff capability is held by a reader who does not enter the course as
     *         staff.
     */
    protected static function require_in_context(\context $context, $capability) {
        self::validate_context($context);
        if ($capability === 'mod/flexbook:view') {
            if (!has_capability('mod/flexbook:view', $context)) {
                throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
            }
            return;
        }
        try {
            coursestaff::require_staff($context, $capability);
        } catch (\required_capability_exception $e) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
    }

    /**
     * Authorise a course-scoped action and answer with the course it applies to.
     *
     * For the endpoints whose records are keyed by course rather than by activity. The course comes
     * from the context the caller names, so they cannot hold the capability in one course and write
     * the rows of another; and the capability is checked in that course's own context, because the
     * rows apply course-wide -- an override granting it in one activity, or in a block, must not
     * reach every activity of the course.
     *
     * @param int $contextid The context ID the caller claims.
     * @param string $capability The capability the caller must hold in its course.
     * @return int The course id the action applies to.
     */
    protected static function require_course_capability($contextid, $capability) {
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        self::require_in_context($coursecontext, $capability);
        return (int) $coursecontext->instanceid;
    }

    /**
     * Validate edit permission
     *
     * Only for endpoints whose effect is confined to the caller's own draft file area, where the
     * context is no more than an assertion of "somewhere I may edit". Anything that writes a stored
     * record must resolve its context from that record and use require_in_context() instead.
     *
     * @param int $contextid The context ID.
     * @return void
     */
    public static function validate_edit_context($contextid) {
        if (empty($contextid)) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        self::require_in_context($context, 'mod/flexbook:edit');
    }

    /**
     * Validate manage permission
     *
     * @param int $contextid The context ID.
     * @return void
     */
    public static function validate_manage_context($contextid) {
        if (empty($contextid)) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        self::require_in_context($context, 'mod/flexbook:manage');
    }

    /**
     * Validate view permission
     *
     * @param int $contextid The context ID.
     * @return void
     */
    public static function validate_view_context($contextid) {
        $context = \context::instance_by_id($contextid);
        self::validate_context($context);

        // Check if the user has permission to manage this item.
        if (!has_capability('mod/flexbook:view', $context)) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
    }

    /**
     * Duplicate parameters
     *
     * @return external_function_parameters
     */
    public static function duplicate_parameters() {
        return self::default_parameters();
    }

    /**
     * The shape of one interaction, as util::get_item() builds it.
     *
     * Every column of {flexbook_items} plus formattedtitle, which is not a column: get_item() adds
     * it with format_string() and the editor renders titles from it. Leaving it out of this list
     * would not have failed anywhere -- clean_returnvalue() drops undeclared keys in silence -- it
     * would simply have blanked every title in the interaction list. That is the whole reason the
     * fleet standard treats execute_returns() as an allowlist rather than documentation.
     *
     * Nullability follows db/install.xml. Anything that can hold markup or a JSON blob is PARAM_RAW
     * by necessity; iframeurl is PARAM_URL because it is a URL and returning one as PARAM_RAW is
     * how a redirect ends up somewhere it should not.
     *
     * @return external_single_structure
     */
    private static function item_structure() {
        $int = function ($desc, $null = false) {
            return new external_value(PARAM_INT, $desc, VALUE_REQUIRED, null, $null ? NULL_ALLOWED : NULL_NOT_ALLOWED);
        };
        $raw = function ($desc, $null = false) {
            return new external_value(PARAM_RAW, $desc, VALUE_REQUIRED, null, $null ? NULL_ALLOWED : NULL_NOT_ALLOWED);
        };

        return new external_single_structure([
            'id' => $int('Interaction id'),
            'timecreated' => $int('Created time'),
            'timemodified' => $int('Modified time'),
            'courseid' => $int('Course id'),
            'cmid' => $int('Course module id, not the instance id'),
            'annotationid' => $int('The {flexbook} instance id this interaction belongs to'),
            'timestamp' => new external_value(PARAM_FLOAT, 'Position in the sequence'),
            'title' => $raw('Title as stored'),
            'formattedtitle' => $raw('Title through format_string(), which the editor renders'),
            'iframeurl' => new external_value(PARAM_URL, 'Embedded URL', VALUE_REQUIRED, null, NULL_ALLOWED),
            'content' => $raw('Interaction content', true),
            'xp' => new external_value(PARAM_FLOAT, 'Experience points this interaction is worth'),
            'displayoptions' => new external_value(PARAM_TEXT, 'How the interaction is presented'),
            'type' => new external_value(PARAM_TEXT, 'Content type name'),
            'contentid' => $int('Content id owned by the content type', true),
            'hascompletion' => $int('Whether the interaction counts towards completion'),
            'completiontracking' => new external_value(PARAM_TEXT, 'Completion tracking mode'),
            'advanced' => $raw('Content-type specific settings, JSON', true),
            'intg1' => $int('Content-type specific integer', true),
            'intg2' => $int('Content-type specific integer', true),
            'intg3' => $int('Content-type specific integer', true),
            'char1' => $raw('Content-type specific string', true),
            'char2' => $raw('Content-type specific string', true),
            'char3' => $raw('Content-type specific string', true),
            'text1' => $raw('Content-type specific text', true),
            'text2' => $raw('Content-type specific text', true),
            'text3' => $raw('Content-type specific text', true),
            'contextid' => $int('Context the interaction belongs to', true),
            'requiremintime' => $int('Minimum seconds before completion is allowed', true),
        ]);
    }

    /**
     * Duplicate returns
     *
     * @return external_single_structure
     */
    public static function duplicate_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status of the duplication'),
            'data' => self::item_structure(),
        ]);
    }

    /**
     * Duplicate a flexbook item
     *
     * @param int $contextid The context ID where the item will be duplicated.
     * @param int $id The ID of the item to be duplicated.
     * @return array The result of the duplication.
     * @throws \moodle_exception If the user is not logged in or does not have permission.
     */
    public static function duplicate($contextid, $id) {
        self::validate_parameters(self::duplicate_parameters(), ['contextid' => $contextid, 'id' => $id]);

        [, , $context] = util::resolve_item_context($id);
        self::require_in_context($context, 'mod/flexbook:edit');

        $item = util::copy_item($id, $context->id);

        \mod_flexbook\event\interaction_created::create([
            'objectid' => $item->id,
            'context' => $context,
            'other' => ['sourceitemid' => (int) $id, 'type' => $item->type],
        ])->trigger();

        return ['status' => 'success', 'data' => (array) $item];
    }

    /**
     * Delete parameters
     *
     * @return external_function_parameters
     */
    public static function delete_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'id' => new external_value(PARAM_INT, 'The ID of the item to be duplicated', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
        ]);
    }

    /**
     * Delete a flexbook item
     *
     * @param int $contextid The context ID where the item will be deleted.
     * @param int $id The ID of the item to be deleted.
     * @param int $cmid The course module ID.
     * @return array The result of the deletion.
     */
    public static function delete($contextid, $id, $cmid) {
        global $DB;
        self::validate_parameters(self::delete_parameters(), ['contextid' => $contextid, 'id' => $id, 'cmid' => $cmid]);

        [, $cm, $context] = util::resolve_item_context($id);
        self::require_in_context($context, 'mod/flexbook:edit');

        // Read before the delete: afterwards there is nothing left to say what it was.
        $type = (string) $DB->get_field('flexbook_items', 'type', ['id' => $id]);

        // The course module and context come from the item, not from the request that named it.
        util::delete_item($id, $cm->id, $context->id);

        \mod_flexbook\event\interaction_deleted::create([
            'objectid' => $id,
            'context' => $context,
            'other' => ['type' => $type],
        ])->trigger();

        return ['status' => 'success', 'data' => $id];
    }

    /**
     * Delete parameters
     *
     * @return external_function_parameters
     */
    public static function delete_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status of the deletion'),
            'data' => new external_value(PARAM_INT, 'The ID of the deleted item'),
        ]);
    }

    /**
     * Update sequence parameters
     *
     * @return external_function_parameters
     */
    public static function update_sequence_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'instanceid' => new external_value(PARAM_INT, 'The flexbook instance ID', VALUE_REQUIRED),
            'sequence' => new external_value(PARAM_TEXT, 'The sequence of the item', VALUE_REQUIRED),
        ]);
    }

    /**
     * Update sequence of a flexbook item
     *
     * @param int $contextid The context ID where the item will be updated.
     * @param int $instanceid The flexbook instance ID.
     * @param string $sequence The sequence of the item.
     * @return array The result of the update.
     */
    public static function update_sequence($contextid, $instanceid, $sequence) {
        global $DB;
        self::validate_parameters(self::update_sequence_parameters(), [
            'contextid' => $contextid,
            'instanceid' => $instanceid,
            'sequence' => $sequence,
        ]);

        $instanceid = (int) $instanceid;
        [$cm, $context] = util::resolve_instance_context($instanceid);
        self::require_in_context($context, 'mod/flexbook:edit');

        // Sanitise: keep only non-empty integer-like tokens so we never
        // write arbitrary data to the sequence field.
        $ids = array_filter(
            array_map('intval', explode(',', $sequence)),
            fn($id) => $id > 0
        );

        /* The posted order is merged with what the activity holds, not stored whole: an interaction added
           after the editor loaded (by an import or a second editor) is absent from the post and would
           otherwise leave the book. What the lock does is keep this write out of another writer's
           read-modify-write. A posted id that exists nowhere is an interaction deleted since the editor
           loaded, and is dropped; one that exists in another activity is a forgery and is refused. */
        $sequence = util::modify_sequence($instanceid, function () use ($DB, $ids, $cm) {
            // From the primary, or an interaction added a moment ago is dropped from the book.
            [$records, $foreignids] = util::read_from_primary(
                function () use ($DB, $ids, $cm) {
                    $own = $DB->get_records('flexbook_items', ['cmid' => $cm->id], 'id ASC', 'id, timestamp');
                    $unknown = array_diff($ids, array_map('intval', array_keys($own)));
                    $foreign = [];
                    if ($unknown) {
                        [$insql, $inparams] = $DB->get_in_or_equal($unknown, SQL_PARAMS_NAMED);
                        $foreign = $DB->get_fieldset_select('flexbook_items', 'id', "id $insql", $inparams);
                    }
                    return [$own, $foreign];
                },
                'flexbook_items'
            );
            if ($foreignids) {
                throw new \moodle_exception('invalidsequence', 'mod_flexbook');
            }

            $ordered = [];
            foreach ($ids as $id) {
                if (isset($records[$id])) {
                    $ordered[$id] = $id;
                }
            }
            // Interactions the editor did not know about follow, in creation order.
            foreach (array_keys($records) as $id) {
                $ordered[(int) $id] = (int) $id;
            }

            // Global interactions (timestamp < 0) are always pinned to the top,
            // preserving their relative order; sequential items follow.
            $globalids = [];
            $sequentialids = [];
            foreach ($ordered as $id) {
                if (util::is_global_item($records[$id])) {
                    $globalids[] = $id;
                } else {
                    $sequentialids[] = $id;
                }
            }
            return array_merge($globalids, $sequentialids);
        }) ?? '';

        return ['status' => 'success', 'data' => $sequence];
    }

    /**
     * Update sequence return fields
     *
     * @return \external_description
     */
    public static function update_sequence_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status of the update'),
            'data' => new external_value(PARAM_TEXT, 'The sequence of the item'),
        ]);
    }

    /**
     * Quick edit parameters
     *
     * @return external_function_parameters
     */
    public static function quick_edit_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'id' => new external_value(PARAM_INT, 'The ID of the item to be edited'),
            'field' => new external_value(PARAM_ALPHANUMEXT, 'The field to be edited'),
            'value' => new external_value(PARAM_RAW, 'The value of the field'),
            'draftitemid' => new external_value(PARAM_INT, 'The draft item ID', VALUE_DEFAULT, 0),
            'olddraftitemid' => new external_value(PARAM_INT, 'The old draft item ID', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Quick edit parameters
     *
     * @return external_function_parameters
     */
    public static function quick_edit_returns() {
        /*
         * Still a JSON string, unlike duplicate() next door, and not for want of trying:
         * local_ivform's fbmain.js does JSON.parse(response.data) on this one, so declaring the
         * structure here throws a SyntaxError in that plugin rather than degrading. It converts in
         * the same release as that repo, using self::item_structure().
         */
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status of the update'),
            'data' => new external_value(PARAM_RAW, 'The data of the edited item in JSON format'),
        ]);
    }

    /**
     * Quick edit a flexbook item
     *
     * @param int $contextid The context ID where the item will be updated.
     * @param int $id The ID of the item to be updated.
     * @param string $field The field to be updated.
     * @param string $value The value of the field.
     * @param int $draftitemid The draft item ID.
     * @param int $olddraftitemid The old draft item ID.
     * @return array The result of the quick edit.
     * @throws \moodle_exception If the user is not logged in or does not have permission.
     */
    public static function quick_edit($contextid, $id, $field, $value, $draftitemid = 0, $olddraftitemid = 0) {
        self::validate_parameters(self::quick_edit_parameters(), [
            'contextid' => $contextid,
            'id' => $id,
            'field' => $field,
            'value' => $value,
            'draftitemid' => $draftitemid,
            'olddraftitemid' => $olddraftitemid,
        ]);

        [, , $context] = util::resolve_item_context($id);
        self::require_in_context($context, 'mod/flexbook:edit');

        $item = util::quick_edit($id, $field, $value, $context->id, $draftitemid, $olddraftitemid);

        \mod_flexbook\event\interaction_updated::create([
            'objectid' => (int) $id,
            'context' => $context,
            'other' => ['field' => $field],
        ])->trigger();

        return ['status' => 'success', 'data' => json_encode($item)];
    }

    /**
     * Save progress parameters
     *
     * @return external_function_parameters
     */
    public static function save_progress_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'id' => new external_value(PARAM_INT, 'The ID of the item to be edited'),
            'markdone' => new external_value(PARAM_BOOL, 'Whether to mark the item as done'),
            'uid' => new external_value(PARAM_INT, 'The user ID'),
            'percentage' => new external_value(PARAM_FLOAT, 'The completion percentage'),
            'g' => new external_value(PARAM_FLOAT, 'The grade'),
            'gradeiteminstance' => new external_value(PARAM_INT, 'The grade item instance ID'),
            'c' => new external_value(PARAM_INT, 'The completion status'),
            'xp' => new external_value(PARAM_FLOAT, 'The experience'),
            'completeditems' => new external_value(PARAM_RAW, 'The completed items'),
            'completiondetails' => new external_value(PARAM_RAW, 'The completion details'),
            'details' => new external_value(PARAM_RAW, 'The details'),
            'annotationtype' => new external_value(PARAM_TEXT, 'The annotation type'),
            'cmid' => new external_value(PARAM_INT, 'The course module ID'),
            'completionid' => new external_value(PARAM_INT, 'The completion ID'),
            'updatestate' => new external_value(PARAM_INT, 'The updatestate'),
            'courseid' => new external_value(PARAM_INT, 'The course ID'),
        ]);
    }

    /**
     * Save progress of a flexbook item
     *
     * @param int $contextid The context ID where the item will be updated.
     * @param int $id The ID of the item to be updated.
     * @param bool $markdone Whether to mark the item as done.
     * @param int $uid The user ID.
     * @param float $percentage The completion percentage.
     * @param float $g The grade.
     * @param int $gradeiteminstance The grade item instance ID.
     * @param int $c The completion status.
     * @param int $xp The experience.
     * @param string $completeditems The completed items.
     * @param string $completiondetails The completion details.
     * @param string $details The details.
     * @param string $annotationtype The annotation type.
     * @param int $cmid The course module ID.
     * @param int $completionid The completion ID.
     * @param int $updatestate The updatestate.
     * @param int $courseid The course ID.
     * @return array The result of the save progress.
     * @throws \moodle_exception If the user is not logged in or does not have permission.
     */
    public static function save_progress(
        $contextid,
        $id,
        $markdone,
        $uid,
        $percentage,
        $g,
        $gradeiteminstance,
        $c,
        $xp,
        $completeditems,
        $completiondetails,
        $details,
        $annotationtype,
        $cmid,
        $completionid,
        $updatestate,
        $courseid
    ) {
        self::validate_parameters(self::save_progress_parameters(), [
            'contextid' => $contextid,
            'id' => $id,
            'markdone' => $markdone,
            'uid' => $uid,
            'percentage' => $percentage,
            'g' => $g,
            'gradeiteminstance' => $gradeiteminstance,
            'c' => $c,
            'xp' => $xp,
            'completeditems' => $completeditems,
            'completiondetails' => $completiondetails,
            'details' => $details,
            'annotationtype' => $annotationtype,
            'cmid' => $cmid,
            'completionid' => $completionid,
            'updatestate' => $updatestate,
            'courseid' => $courseid,
        ]);

        /* The write lands on the (cmid, uid) row, so that is what has to be authorised. The context
           the request carried decided nothing about either, and uid was never compared with anyone:
           a learner could post another learner's id and have their progress overwritten. */
        [$cm, $context] = util::resolve_cm_context($cmid);
        self::require_in_context($context, 'mod/flexbook:view');
        // Writing somebody else's progress edits the report: reading it is not enough.
        util::require_user_access($uid, $context, 'mod/flexbook:editreport');
        $courseid = $cm->course;

        $progress = util::save_progress(
            $cmid,
            $uid,
            $completeditems,
            $completiondetails,
            $markdone,
            $annotationtype,
            $details,
            $c,
            $percentage,
            $g,
            $gradeiteminstance,
            $xp,
            $updatestate,
            $courseid
        );

        return ['status' => 'success', 'data' => json_encode($progress)];
    }

    /**
     * Return the description of the return value of save_progress function
     *
     * @return \external_description
     */
    public static function save_progress_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status of the save progress'),
            'data' => new external_value(PARAM_RAW, 'The data of the saved progress in JSON format'),
        ]);
    }

    /**
     * Save interaction data parameters
     *
     * @return external_function_parameters
     */
    public static function save_interaction_data_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'completionid' => new external_value(PARAM_INT, 'The completion record ID', VALUE_REQUIRED),
            'details' => new external_value(PARAM_RAW, 'JSON encoded interaction data (timespent + views)', VALUE_REQUIRED),
            'lastviewed' => new external_value(PARAM_RAW, 'Last viewed annotation ID', VALUE_DEFAULT, 0),
            'reachend' => new external_value(PARAM_BOOL, 'Whether the user reached the end', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Save lightweight interaction data (timespent, views, lastviewed) without touching completion state.
     *
     * @param int $contextid The context ID.
     * @param int $completionid The flexbook_completion record ID.
     * @param string $details JSON encoded object with timespent and views maps.
     * @param string|int $lastviewed Last annotation ID the user viewed.
     * @param bool $reachend Whether the user reached the end.
     * @return array
     */
    public static function save_interaction_data($contextid, $completionid, $details, $lastviewed = 0, $reachend = false) {
        global $DB, $CFG;
        self::validate_parameters(self::save_interaction_data_parameters(), [
            'contextid' => $contextid,
            'completionid' => $completionid,
            'details' => $details,
            'lastviewed' => $lastviewed,
            'reachend' => $reachend,
        ]);

        /* The map the player keeps, re-sent whole: an object keyed by interaction id, or the empty
           list PHP encodes an empty map as. Anything else, or an oversized one, is not stored. */
        if (
            strlen($details) > util::INTERACTION_DETAILS_MAX_BYTES
            || !is_array(json_decode($details, true))
        ) {
            throw new \invalid_parameter_exception('details');
        }

        $overallcomplete = null;
        if ($completionid <= 0) {
            // Nothing to write: the page loaded before the learner had a completion row. The
            // caller's own context is all there is to check, and nothing is decided by it.
            self::validate_view_context($contextid);
        } else {
            /* Authorise against the row being written, not against the context the request chose.
               Anyone holding view anywhere could otherwise name any completion id on the site and
               overwrite the reading position, the timespent map and the reached-the-end marker that
               grants activity completion. */
            [$record, $cm, $context] = util::resolve_completion_context($completionid);
            self::require_in_context($context, 'mod/flexbook:view');
            util::require_user_access($record->userid, $context, 'mod/flexbook:editreport');

            /* These three columns are written one at a time and deliberately without the completion
               lock: the browser sends this through sendBeacon on every tab switch and unload, so a
               ten second wait here would pin a worker for a request nobody reads the answer to.
               util::COMPLETION_UNLOCKED_COLUMNS records that, and the locked writers stay out of
               these columns so a stale whole-record write cannot put an old value back. */
            $DB->set_field('flexbook_completion', 'details', $details, ['id' => $completionid]);
            if ($lastviewed === 'endscreen') {
                $lastviewed = 0;
            }
            $lastviewed = (int) $lastviewed;
            $DB->set_field('flexbook_completion', 'lastviewed', $lastviewed, ['id' => $completionid]);
            if ($reachend) {
                $timeended = $DB->get_field('flexbook_completion', 'timeended', ['id' => $completionid]);
                if (!$timeended) {
                    /* Conditional on the column still being unset, so two beacons arriving together
                       cannot both claim the first-reached-the-end instant. */
                    $DB->execute(
                        "UPDATE {flexbook_completion}
                            SET timeended = :now
                          WHERE id = :id AND (timeended IS NULL OR timeended = 0)",
                        ['now' => time(), 'id' => $completionid]
                    );

                    // Trigger completion state update.
                    $courseid = (int) $cm->course;
                    $modinfo = get_fast_modinfo($courseid);
                    $cminfo = $modinfo->get_cm($cm->id);
                    if ($cminfo->completion > 1) {
                        require_once($CFG->dirroot . '/lib/completionlib.php');
                        $completion = new \completion_info(get_course($courseid));
                        // For core's read of the stored state it compares against; the rules route their own.
                        if (util::uses_read_replica()) {
                            util::pin_tables_to_primary('flexbook_completion', 'course_modules_completion');
                        }
                        $completion->update_state($cminfo, COMPLETION_UNKNOWN, $record->userid);
                        $overallcomplete = $completion->internal_get_state($cminfo, $record->userid, null);
                    }
                }
            }
        }

        return ['status' => 'success', 'data' => json_encode([
            'details' => $details,
            'lastviewed' => $lastviewed,
            'reachend' => $reachend,
            'overallcomplete' => ($overallcomplete == COMPLETION_COMPLETE || $overallcomplete == COMPLETION_COMPLETE_PASS),
        ])];
    }

    /**
     * Return the description of the return value of save_interaction_data function.
     *
     * @return \external_description
     */
    public static function save_interaction_data_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_RAW, 'The saved data as JSON'),
        ]);
    }

    /**
     * Get report data parameters
     *
     * @return external_function_parameters
     */
    public static function get_report_data_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
            'groupid' => new external_value(PARAM_INT, 'The group ID', VALUE_DEFAULT, 0),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get report data
     *
     * @param int $contextid The context ID.
     * @param int $cmid The flexbook instance ID.
     * @param int $groupid The group ID.
     * @param int $courseid The course ID.
     * @return array
     */
    public static function get_report_data($contextid, $cmid, $groupid = 0, $courseid = 0) {
        self::validate_parameters(self::get_report_data_parameters(), [
            'contextid' => $contextid,
            'cmid' => $cmid,
            'groupid' => $groupid,
            'courseid' => $courseid,
        ]);

        [$cm, $context] = util::resolve_cm_context($cmid);
        self::require_in_context($context, 'mod/flexbook:viewreport');
        // The group is checked against the activity's group mode: 0 is everyone, not a default.
        $groupid = util::resolve_report_group($cm, $context, (int) $groupid);
        // Counted before any row is built: a population above the limit would exhaust the worker's memory.
        // The population is the one util::get_report_data_by_group() selects, so the parent's count applies.
        \mod_interactivevideo\local\report_population::require_within_limit((int) $cm->course, $groupid);
        /* The readonlysession declaration only takes effect with $CFG->enable_read_only_sessions, so the
           session is closed here too: the teacher's other tabs never queue behind a long build. This call
           must therefore never be batched with a writer in one core/ajax request. */
        \core\session\manager::write_close();

        $records = util::get_report_data_by_group($cmid, $groupid, $context->id, $cm->course);

        return ['status' => 'success', 'data' => json_encode(array_values($records))];
    }

    /**
     * Get report data returns
     *
     * @return \external_description
     */
    public static function get_report_data_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_RAW, 'The report data as JSON'),
        ]);
    }

    /**
     * Delete progress parameters
     *
     * @return external_function_parameters
     */
    public static function delete_progress_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
            'recordids' => new external_value(PARAM_TEXT, 'Comma separated completion record IDs', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_REQUIRED),
        ]);
    }

    /**
     * Delete progress
     *
     * @param int $contextid The context ID.
     * @param int $cmid The course module ID.
     * @param string $recordids Comma separated completion record IDs.
     * @param int $courseid The course ID.
     * @return array
     */
    public static function delete_progress($contextid, $cmid, $recordids, $courseid) {
        global $USER, $DB;
        self::validate_parameters(self::delete_progress_parameters(), [
            'contextid' => $contextid,
            'cmid' => $cmid,
            'recordids' => $recordids,
            'courseid' => $courseid,
        ]);

        [$cm, $context] = util::resolve_cm_context($cmid);
        self::require_in_context($context, 'mod/flexbook:view');
        // As staff: a report editor whose own enrolment lapsed deletes only as a learner may.
        $caneditreport = coursestaff::is_staff($context, 'mod/flexbook:editreport');

        $allowdeleteprogress = !$caneditreport && util::own_progress_deletion_allowed($cm, (int) $USER->id);

        $ids = array_values(array_filter(array_map('intval', explode(',', $recordids)), fn($id) => $id > 0));
        if (empty($ids)) {
            throw new \moodle_exception('invalidrecord', 'error');
        }
        /* The rows deleted, and whose events are raised, are decided by these reads, so they come
           from the primary: a row the replica has not seen yet must not be refused as missing. */
        $completions = util::read_from_primary(
            function () use ($DB, $ids) {
                return $DB->get_records_list('flexbook_completion', 'id', $ids);
            },
            'flexbook_completion'
        );
        foreach ($ids as $id) {
            if (!isset($completions[$id])) {
                throw new \dml_missing_record_exception('flexbook_completion');
            }
            $completion = $completions[$id];
            /* Each record must belong to the activity that was authorised. Without this the
               capability held here would reach every completion row on the site, since the ids are
               named by the caller and nothing tied them to this course module. */
            if ((int) $completion->cmid !== (int) $cm->id) {
                throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
            }
            // Before any row goes, so a batch naming one learner out of reach deletes nothing.
            util::require_learner_in_visible_group($context, (int) $completion->userid);
            if (!$caneditreport) {
                if (!$allowdeleteprogress || $completion->userid != $USER->id) {
                    throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
                }
            }
        }

        // The owners, kept before the rows go: afterwards there is nothing left to attribute to.
        $owners = $completions;

        // With each row, not after the last: a batch that stops half way has deleted what it had deleted.
        $ondeleted = function (int $id) use ($owners, $context): void {
            \mod_flexbook\event\progress_deleted::create([
                'objectid' => $id,
                'context' => $context,
                'relateduserid' => (int) $owners[$id]->userid,
            ])->trigger();
        };
        if (count($ids) == 1) {
            util::delete_progress_by_id($context->id, $ids[0], $cm->course, $cm->id, $ondeleted);
        } else {
            util::delete_progress_by_ids($context->id, $ids, $cm->course, $cm->id, $ondeleted);
        }

        return ['status' => 'success', 'data' => 'deleted'];
    }

    /**
     * Delete progress returns
     *
     * @return \external_description
     */
    public static function delete_progress_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_TEXT, 'The data'),
        ]);
    }

    /**
     * Delete completion data parameters
     *
     * @return external_function_parameters
     */
    public static function delete_completion_data_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'id' => new external_value(PARAM_INT, 'The ID of the completion record', VALUE_REQUIRED),
            'itemid' => new external_value(PARAM_INT, 'The ID of the interaction', VALUE_REQUIRED),
            'userid' => new external_value(PARAM_INT, 'The ID of the user', VALUE_REQUIRED),
        ]);
    }

    /**
     * Delete own completion data parameters
     *
     * @return external_function_parameters
     */
    public static function delete_own_completion_data_parameters() {
        return self::delete_completion_data_parameters();
    }

    /**
     * Delete own completion data
     *
     * @param int $contextid The context ID.
     * @param int $id The ID of the completion record.
     * @param int $itemid The ID of the interaction.
     * @param int $userid The ID of the user.
     * @return array The result of the deletion.
     */
    public static function delete_own_completion_data($contextid, $id, $itemid, $userid) {
        global $USER;
        self::validate_parameters(self::delete_own_completion_data_parameters(), [
            'contextid' => $contextid,
            'id' => $id,
            'itemid' => $itemid,
            'userid' => $userid,
        ]);

        if ($userid != $USER->id) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo');
        }

        // The completion row decides the activity; the record must also be this user's own, which
        // the id alone does not establish.
        [$record, $cm, $context] = util::resolve_completion_context($id);
        self::require_in_context($context, 'mod/flexbook:view');
        if ((int) $record->userid !== (int) $USER->id) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
        $item = util::require_own_clearable_item((int) $itemid, (int) $cm->instance);
        /* A type that keeps its own records in the log (a poll's vote, a form's submission) writes and withdraws them
           through its own services, under rules (one vote, a closed form) this generic clear knows nothing of. The
           stored type decides, with the refusal require_client_writable_log_type() gives save_log; a grader's clear
           goes through delete_completion_data. */
        if (util::is_log_owned_type((string) $item->type)) {
            throw new \moodle_exception('ownedlogitem', 'mod_flexbook');
        }
        // The control is the activity's to offer, as delete_progress() asks of allowdeleteprogress; an un-mark
        // through save_progress() withdraws a completion under the same rule.
        util::require_own_withdrawal_allowed($cm, (int) $itemid, (int) $record->userid);

        $result = util::delete_completion_data($id, $itemid, $userid, $context->id);
        $resdecode = json_decode($result);
        if (isset($resdecode->error)) {
            return ['status' => 'error', 'data' => $result];
        }

        \mod_flexbook\event\progress_deleted::create([
            'objectid' => (int) $id,
            'context' => $context,
            'relateduserid' => (int) $record->userid,
            'other' => ['itemid' => (int) $itemid],
        ])->trigger();

        return ['status' => 'success', 'data' => $result];
    }

    /**
     * Delete own completion data returns
     *
     * @return external_single_structure
     */
    public static function delete_own_completion_data_returns() {
        return self::delete_completion_data_returns();
    }

    /**
     * Delete completion data
     *
     * @param int $contextid The context ID.
     * @param int $id The completion ID.
     * @param int $itemid The item ID.
     * @param int $userid The user ID.
     * @return array
     */
    public static function delete_completion_data($contextid, $id, $itemid, $userid) {
        self::validate_parameters(self::delete_completion_data_parameters(), [
            'contextid' => $contextid,
            'id' => $id,
            'itemid' => $itemid,
            'userid' => $userid,
        ]);

        [$record, , $context] = util::resolve_completion_context($id);
        self::require_in_context($context, 'mod/flexbook:editreport');
        util::require_learner_in_visible_group($context, (int) $record->userid);
        /* An interaction deleted since keeps its progress, but only when the record itself names it; one that exists
           must be this activity's. Both refusals are the same, so the clear is no oracle for ids elsewhere. */
        util::require_clearable_item_for_record((int) $itemid, $record, $context);

        $result = util::delete_completion_data($id, $itemid, $userid, $context->id);
        $resdecode = json_decode($result);
        if (isset($resdecode->error)) {
            return ['status' => 'error', 'data' => $result];
        }

        \mod_flexbook\event\progress_deleted::create([
            'objectid' => (int) $id,
            'context' => $context,
            'relateduserid' => (int) $record->userid,
            'other' => ['itemid' => (int) $itemid],
        ])->trigger();

        return ['status' => 'success', 'data' => $result];
    }

    /**
     * Delete completion data returns
     *
     * @return \external_description
     */
    public static function delete_completion_data_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_RAW, 'The data as JSON string'),
        ]);
    }

    /**
     * Override completion XP parameters
     *
     * @return external_function_parameters
     */
    public static function override_completion_xp_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'id' => new external_value(PARAM_INT, 'The ID of the completion record', VALUE_REQUIRED),
            'itemid' => new external_value(PARAM_INT, 'The ID of the interaction', VALUE_REQUIRED),
            'userid' => new external_value(PARAM_INT, 'The ID of the user', VALUE_REQUIRED),
            'xp' => new external_value(PARAM_FLOAT, 'The overridden earned XP', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_DEFAULT, 0),
            'reportview' => new external_value(PARAM_RAW, 'Client-built reportView string', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Override the earned XP of a completed interaction.
     *
     * @param int $contextid The context ID.
     * @param int $id The completion ID.
     * @param int $itemid The item ID.
     * @param int $userid The user ID.
     * @param float $xp The overridden earned XP.
     * @param int $courseid The course ID.
     * @param string $reportview Client-built reportView string.
     * @return array
     */
    public static function override_completion_xp($contextid, $id, $itemid, $userid, $xp, $courseid = 0, $reportview = '') {
        self::validate_parameters(self::override_completion_xp_parameters(), [
            'contextid' => $contextid,
            'id' => $id,
            'itemid' => $itemid,
            'userid' => $userid,
            'xp' => $xp,
            'courseid' => $courseid,
            'reportview' => $reportview,
        ]);

        [$record, , $context] = util::resolve_completion_context($id);
        self::require_in_context($context, 'mod/flexbook:editreport');
        util::require_learner_in_visible_group($context, (int) $record->userid);

        $result = util::override_completion_xp($id, $itemid, $userid, $context->id, $xp, $courseid, $reportview);
        $resdecode = json_decode($result);
        if (isset($resdecode->error)) {
            return ['status' => 'error', 'data' => $result];
        }

        return ['status' => 'success', 'data' => $result];
    }

    /**
     * Override completion XP returns
     *
     * @return \external_description
     */
    public static function override_completion_xp_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_RAW, 'The data as JSON string'),
        ]);
    }

    /**
     * Get logs parameters
     *
     * @return external_function_parameters
     */
    public static function get_logs_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'userids' => new external_value(PARAM_TEXT, 'Comma separated user IDs', VALUE_REQUIRED),
            'annotationid' => new external_value(PARAM_INT, 'The annotation ID', VALUE_REQUIRED),
            'type' => new external_value(PARAM_TEXT, 'The type of the log', VALUE_DEFAULT, ''),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get logs
     *
     * @param int $contextid The context ID.
     * @param string $userids Comma separated user IDs.
     * @param int $annotationid The annotation ID.
     * @param string $type The type of the log.
     * @param int $cmid The course module ID.
     * @return array
     */
    public static function get_logs($contextid, $userids, $annotationid, $type = '', $cmid = 0) {
        global $USER;
        self::validate_parameters(self::get_logs_parameters(), [
            'contextid' => $contextid,
            'userids' => $userids,
            'annotationid' => $annotationid,
            'type' => $type,
            'cmid' => $cmid,
        ]);

        /* The activity comes from the interaction being read, or from the course module when no
           interaction was named. Reading somebody else's answers is a report action, so it is gated
           on the report capability of that activity rather than on the caller's own context. */
        if ($annotationid) {
            [, $cm, $context] = util::resolve_item_context($annotationid);
        } else {
            [$cm, $context] = util::resolve_cm_context($cmid);
        }
        self::require_in_context($context, 'mod/flexbook:view');
        $cmid = $cm->id;

        $userids = array_values(array_filter(array_map('intval', explode(',', $userids)), fn($id) => $id > 0));
        foreach ($userids as $userid) {
            util::require_user_access($userid, $context);
        }
        if (empty($userids)) {
            $userids = [(int) $USER->id];
        }

        $logs = util::get_logs_by_userids($userids, $annotationid, $context->id, $type, $cmid);

        return ['status' => 'success', 'data' => json_encode($logs)];
    }

    /**
     * Get logs returns
     *
     * @return \external_description
     */
    public static function get_logs_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_RAW, 'The logs as JSON string'),
        ]);
    }

    /**
     * Save log parameters
     *
     * @return external_function_parameters
     */
    public static function save_log_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'userid' => new external_value(PARAM_INT, 'The user ID', VALUE_REQUIRED),
            'annotationid' => new external_value(PARAM_INT, 'The annotation ID', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
            'data' => new external_value(PARAM_RAW, 'The data of the log in JSON format', VALUE_REQUIRED),
            'replaceexisting' => new external_value(PARAM_INT, 'Whether to replace existing log', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Save log
     *
     * @param int $contextid The context ID.
     * @param int $userid The user ID.
     * @param int $annotationid The annotation ID.
     * @param int $cmid The course module ID.
     * @param string $data The data of the log in JSON format.
     * @param int $replaceexisting Whether to replace existing log.
     * @return array
     */
    public static function save_log($contextid, $userid, $annotationid, $cmid, $data, $replaceexisting = 0) {
        self::validate_parameters(self::save_log_parameters(), [
            'contextid' => $contextid,
            'userid' => $userid,
            'annotationid' => $annotationid,
            'cmid' => $cmid,
            'data' => $data,
            'replaceexisting' => $replaceexisting,
        ]);

        /* The interaction decides the activity, and the row is written for $userid, so both have to
           be authorised: the request's own context established neither, and userid was accepted
           unchecked — a learner could write a log row against another learner's name. */
        [$item, $cm, $context] = util::resolve_item_context($annotationid);
        self::require_in_context($context, 'mod/flexbook:view');
        util::require_user_access($userid, $context, 'mod/flexbook:editreport');
        /* A server-graded type's report reads this row, so only its grader may write it; a type that keeps its own
           records in the log validates them in its own service, so this generic write may not stand in for it. */
        util::require_client_writable_log_type((string) $item->type);

        $log = util::save_log($userid, $annotationid, $cm->id, $data, $context->id, $replaceexisting);

        return ['status' => 'success', 'data' => json_encode($log)];
    }

    /**
     * Save log returns
     *
     * @return \external_description
     */
    public static function save_log_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'The status'),
            'data' => new external_value(PARAM_RAW, 'The saved log as JSON string'),
        ]);
    }
    /**
     * Upload recording parameters
     *
     * @return external_function_parameters
     */
    public static function upload_recording_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
            'annotationid' => new external_value(PARAM_INT, 'The interaction ID', VALUE_REQUIRED),
            'extension' => new external_value(PARAM_ALPHANUM, 'File extension, such as webm or m4a', VALUE_REQUIRED),
            'data' => new external_value(PARAM_RAW, 'The recording, base64 encoded', VALUE_REQUIRED),
        ]);
    }

    /**
     * Store a recording from H5P content, such as a spoken answer a teacher grades, as a
     * file of the current user's log for the interaction.
     *
     * @param int $contextid The context ID.
     * @param int $cmid The course module ID.
     * @param int $annotationid The interaction ID.
     * @param string $extension File extension.
     * @param string $data The recording, base64 encoded.
     * @return array
     */
    public static function upload_recording($contextid, $cmid, $annotationid, $extension, $data) {
        global $USER;
        $params = self::validate_parameters(self::upload_recording_parameters(), [
            'contextid' => $contextid,
            'cmid' => $cmid,
            'annotationid' => $annotationid,
            'extension' => $extension,
            'data' => $data,
        ]);

        /* The interaction decides the activity and the context the file lands in, as everywhere in
           this class; the posted contextid and cmid are not consulted. */
        [$item, $cm, $context] = util::resolve_item_context($params['annotationid']);
        self::require_in_context($context, 'mod/flexbook:view');
        // Every guest is one account, so a log row of theirs would be shared by all of them.
        if (isguestuser()) {
            throw new \moodle_exception('guestsarenotallowed', 'error');
        }
        // The recording is a file of the same log row save_log writes, so the same refusal applies.
        util::require_client_writable_log_type((string) $item->type);

        /* Scanned as core scans every upload it receives, and before the log row exists, so a refused recording leaves
           nothing. A recording that does not decode or is too large is refused by the store. */
        $recording = base64_decode($params['data'], true);
        if (is_string($recording) && strlen($recording) <= \mod_interactivevideo\local\recording_store::MAX_BYTES) {
            \core\antivirus\manager::scan_data($recording);
        }

        // Created under the completion lock, so a save of the same pair cannot add a second row.
        $logid = util::get_or_create_recording_log($cm->id, $USER->id, $item->id, $cm->course);
        // Written after the lock is released: a file of up to 10 MB has no business holding it.
        $url = \mod_interactivevideo\local\recording_store::save(
            $context,
            'mod_flexbook',
            $logid,
            $params['extension'],
            $params['data']
        );
        return ['url' => $url];
    }

    /**
     * Upload recording returns
     *
     * @return \external_description
     */
    public static function upload_recording_returns() {
        return new external_single_structure([
            'url' => new external_value(PARAM_URL, 'The address of the stored recording'),
        ]);
    }

    /**
     * Create interaction parameters
     *
     * @return external_function_parameters
     */
    public static function create_interaction_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
            'annotationid' => new external_value(PARAM_INT, 'The Flexbook instance ID', VALUE_REQUIRED),
            'type' => new external_value(PARAM_TEXT, 'The interaction type', VALUE_REQUIRED),
            'title' => new external_value(PARAM_TEXT, 'The interaction title', VALUE_REQUIRED),
            'content' => new external_value(PARAM_RAW, 'The interaction content', VALUE_DEFAULT, ''),
            'draftitemid' => new external_value(PARAM_INT, 'The draft item ID', VALUE_DEFAULT, 0),
            'anchorid' => new external_value(PARAM_INT, 'The anchor interaction ID', VALUE_DEFAULT, 0),
            'url' => new external_value(PARAM_URL, 'The URL of the file', VALUE_DEFAULT, ''),
            'char1' => new external_value(PARAM_TEXT, 'Extra property 1', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Create interaction
     *
     * @param int $contextid The context ID.
     * @param int $courseid The course ID.
     * @param int $cmid The course module ID.
     * @param int $annotationid The Flexbook instance ID.
     * @param string $type The interaction type.
     * @param string $title The interaction title.
     * @param string $content The interaction content.
     * @param int $draftitemid The draft item ID.
     * @param int $anchorid The anchor interaction ID.
     * @param string $url The URL of the file.
     * @param string $char1 Extra property 1.
     * @return array The result of the creation.
     */
    public static function create_interaction(
        $contextid,
        $courseid,
        $cmid,
        $annotationid,
        $type,
        $title,
        $content = '',
        $draftitemid = 0,
        $anchorid = 0,
        $url = '',
        $char1 = ''
    ) {
        self::validate_parameters(self::create_interaction_parameters(), [
            'contextid' => $contextid,
            'courseid' => $courseid,
            'cmid' => $cmid,
            'annotationid' => $annotationid,
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'draftitemid' => $draftitemid,
            'anchorid' => $anchorid,
            'url' => $url,
            'char1' => $char1,
        ]);

        /* The instance the interaction is being added to decides the activity; the course, course
           module and context the request also carried are ignored below in favour of the resolved
           ones, so a caller cannot file an interaction into an activity they may not edit. */
        [$cm, $context] = util::resolve_instance_context($annotationid);
        self::require_in_context($context, 'mod/flexbook:edit');
        $contextid = $context->id;
        $cmid = $cm->id;
        $courseid = $cm->course;

        // Global (singleton) types use -1 so they pin to the top and stay out of
        // the learner navigation sequence; regular pages use 0.
        $allowmultiple = true;
        $types = util::get_all_activitytypes();
        foreach ($types as $typeinfo) {
            if (($typeinfo['name'] ?? '') === $type) {
                $allowmultiple = !empty($typeinfo['allowmultiple']);
                break;
            }
        }

        $data = [
            'contextid' => $contextid,
            'courseid' => $courseid,
            'cmid' => $cmid,
            'annotationid' => $annotationid,
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'draftitemid' => $draftitemid,
            'anchorid' => $anchorid,
            'timestamp' => $allowmultiple ? 0 : -1,
            'hascompletion' => 0,
            'xp' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
            'url' => $url,
            'char1' => $char1,
        ];

        $item = util::create_instance($type, $data);

        \mod_flexbook\event\interaction_created::create([
            'objectid' => $item->id,
            'context' => $context,
            'other' => ['type' => $type],
        ])->trigger();

        return [
            'status' => 'success',
            'data' => json_encode($item),
        ];
    }

    /**
     * Create interaction return fields
     *
     * @return \external_description
     */
    public static function create_interaction_returns() {
        return self::default_returns();
    }

    /**
     * Import items parameters
     *
     * @return external_function_parameters
     */
    public static function import_items_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The destination context ID', VALUE_REQUIRED),
            'fromcourse' => new external_value(PARAM_INT, 'The source course ID', VALUE_REQUIRED),
            'tocourse' => new external_value(PARAM_INT, 'The destination course ID', VALUE_REQUIRED),
            'fromcm' => new external_value(PARAM_INT, 'The source course module ID', VALUE_DEFAULT, 0),
            'tocm' => new external_value(PARAM_INT, 'The destination flexbook instance ID', VALUE_REQUIRED),
            'module' => new external_value(PARAM_INT, 'The destination course module ID', VALUE_REQUIRED),
            'items' => new external_value(PARAM_RAW, 'JSON encoded array of item records', VALUE_REQUIRED),
            'afterid' => new external_value(PARAM_INT, 'Insert after this item ID, or 0 to append', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Import items into a flexbook instance (clipboard paste / cross-activity).
     *
     * @param int $contextid The destination context ID.
     * @param int $fromcourse The source course ID.
     * @param int $tocourse The destination course ID.
     * @param int $fromcm The source course module ID.
     * @param int $tocm The destination flexbook instance ID.
     * @param int $module The destination course module ID.
     * @param string $items JSON encoded array of item records.
     * @param int $afterid Insert after this item ID, or 0 to append.
     * @return array The result of the import.
     */
    public static function import_items($contextid, $fromcourse, $tocourse, $fromcm, $tocm, $module, $items, $afterid = 0) {
        global $DB;
        self::validate_parameters(self::import_items_parameters(), [
            'contextid' => $contextid,
            'fromcourse' => $fromcourse,
            'tocourse' => $tocourse,
            'fromcm' => $fromcm,
            'tocm' => $tocm,
            'module' => $module,
            'items' => $items,
            'afterid' => $afterid,
        ]);

        // The destination instance decides where this lands, so it decides what is authorised.
        [$cm, $context] = util::resolve_instance_context($tocm);
        self::require_in_context($context, 'mod/flexbook:edit');

        /* Only the ids are taken from the payload. The importer copies each source interaction's
           file areas out of the context the record names, so a payload naming another activity's
           context pulled that activity's files into this one — and every other column was inserted
           as the caller wrote it. The rows are re-read here, the source context is resolved from
           each row's own annotationid rather than from the request, and the caller has to pass
           util::require_import_source_access() for that source: copying between activities is the
           feature, copying out of one you cannot open is not. */
        $decoded = json_decode($items, true);
        $ids = [];
        foreach (is_array($decoded) ? $decoded : [] as $item) {
            $item = (array) $item;
            if (!empty($item['id'])) {
                $ids[] = (int) $item['id'];
            }
        }
        if (empty($ids)) {
            throw new \moodle_exception('selectinteraction', 'mod_interactivevideo');
        }
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        // Sorted, so that which source is refused first does not depend on the database.
        $records = $DB->get_records_select('flexbook_items', "id $insql", $inparams, 'id');

        $sourcecontexts = [];
        foreach ($records as $record) {
            $instanceid = (int) $record->annotationid;
            // Every distinct source is asked here, before the copy below writes anything.
            if (!isset($sourcecontexts[$instanceid])) {
                /* Not require_in_context(): the destination is the context this request belongs to,
                   and entering the source's course mid-request would move $PAGE and $COURSE for
                   everything after it. The rule asks the same questions without the page. */
                [, $sourcecontext] = util::require_import_source_access($instanceid);
                $sourcecontexts[$instanceid] = $sourcecontext->id;
            }
            $record->contextid = $sourcecontexts[$instanceid];
        }

        // Keep the order the caller pasted in; ids that name nothing are dropped.
        $ordered = [];
        foreach ($ids as $id) {
            if (isset($records[$id])) {
                $ordered[] = $records[$id];
            }
        }

        $copied = util::import_items($fromcourse, $cm->course, $cm->id, $fromcm, $tocm, $ordered, $context->id, $afterid);

        return ['status' => 'success', 'data' => json_encode($copied)];
    }

    /**
     * Import items return fields
     *
     * @return \external_description
     */
    public static function import_items_returns() {
        return self::default_returns();
    }

    /**
     * Import pack parameters
     *
     * @return external_function_parameters
     */
    public static function import_pack_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The destination context ID', VALUE_REQUIRED),
            'instanceid' => new external_value(PARAM_INT, 'The destination flexbook instance ID', VALUE_REQUIRED),
            'module' => new external_value(PARAM_INT, 'The destination course module ID', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The destination course ID', VALUE_REQUIRED),
            'draftitemid' => new external_value(PARAM_INT, 'The user draft item ID holding the .fbz file', VALUE_REQUIRED),
            'afterid' => new external_value(PARAM_INT, 'Insert after this item ID, or 0 to append', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Import items from an uploaded .fbz pack.
     *
     * @param int $contextid The destination context ID.
     * @param int $instanceid The destination flexbook instance ID.
     * @param int $module The destination course module ID.
     * @param int $courseid The destination course ID.
     * @param int $draftitemid The user draft item ID holding the .fbz file.
     * @param int $afterid Insert after this item ID, or 0 to append.
     * @return array The result of the import.
     */
    public static function import_pack($contextid, $instanceid, $module, $courseid, $draftitemid, $afterid = 0) {
        self::validate_parameters(self::import_pack_parameters(), [
            'contextid' => $contextid,
            'instanceid' => $instanceid,
            'module' => $module,
            'courseid' => $courseid,
            'draftitemid' => $draftitemid,
            'afterid' => $afterid,
        ]);

        // The destination instance decides where this lands, so it decides what is authorised.
        [$cm, $context] = util::resolve_instance_context($instanceid);
        self::require_in_context($context, 'mod/flexbook:edit');

        $result = util::import_pack_from_draft(
            $context->id,
            $instanceid,
            $cm->id,
            $cm->course,
            $draftitemid,
            $afterid
        );

        return ['status' => 'success', 'data' => json_encode($result)];
    }

    /**
     * Import pack return fields
     *
     * @return \external_description
     */
    public static function import_pack_returns() {
        return self::default_returns();
    }

    /**
     * Download items parameters
     *
     * @return external_function_parameters
     */
    public static function download_items_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'cmid' => new external_value(PARAM_INT, 'The course module ID', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_REQUIRED),
            'items' => new external_value(PARAM_RAW, 'JSON encoded array of item records', VALUE_REQUIRED),
        ]);
    }

    /**
     * Package selected items into a downloadable .fbz file.
     *
     * @param int $contextid The context ID.
     * @param int $cmid The course module ID.
     * @param int $courseid The course ID.
     * @param string $items JSON encoded array of item records.
     * @return array The result containing the download URL.
     */
    public static function download_items($contextid, $cmid, $courseid, $items) {
        global $DB;
        self::validate_parameters(self::download_items_parameters(), [
            'contextid' => $contextid,
            'cmid' => $cmid,
            'courseid' => $courseid,
            'items' => $items,
        ]);

        [$cm, $context] = util::resolve_cm_context($cmid);
        self::require_in_context($context, 'mod/flexbook:edit');

        /* Only the ids are taken from the request, and only those belonging to this activity. The
           records themselves are re-read here: the packer reads contentid off each one to pull the
           matching content bank file out of the course context, so accepting the caller's version of
           a record would let them attach a content bank item they never named an interaction for. */
        $decoded = json_decode($items, true);
        $ids = [];
        foreach (is_array($decoded) ? $decoded : [] as $item) {
            $item = (array) $item;
            if (!empty($item['id'])) {
                $ids[] = (int) $item['id'];
            }
        }
        if (empty($ids)) {
            throw new \moodle_exception('selectinteraction', 'mod_interactivevideo');
        }
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $inparams['cmid'] = $cm->id;
        $records = $DB->get_records_select('flexbook_items', "id $insql AND cmid = :cmid", $inparams);

        $url = util::download_items(json_encode(array_values($records)), $cm->id, $cm->course, $context->id);

        return ['status' => 'success', 'data' => $url];
    }

    /**
     * Download items return fields
     *
     * @return \external_description
     */
    public static function download_items_returns() {
        return self::default_returns();
    }
    /**
     * Upload file parameters
     *
     * @return external_function_parameters
     */
    public static function upload_file_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'filename' => new external_value(PARAM_FILE, 'The file name', VALUE_REQUIRED),
            'filecontent' => new external_value(PARAM_RAW, 'The file content (base64)', VALUE_REQUIRED),
            'itemid' => new external_value(PARAM_INT, 'The draft item ID', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Upload file to draft area
     *
     * @param int $contextid The context ID.
     * @param string $filename The file name.
     * @param string $filecontent The file content.
     * @param int $itemid The draft item ID.
     * @return array The result of the upload.
     */
    public static function upload_file($contextid, $filename, $filecontent, $itemid = 0) {
        self::validate_parameters(self::upload_file_parameters(), [
            'contextid' => $contextid,
            'filename' => $filename,
            'filecontent' => $filecontent,
            'itemid' => $itemid,
        ]);

        self::validate_edit_context($contextid);
        global $CFG, $DB, $USER;

        $context = \context::instance_by_id($contextid);
        if ($context->contextlevel !== CONTEXT_MODULE) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        $cm = get_coursemodule_from_id('flexbook', $context->instanceid, 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $usercontext = \context_user::instance($USER->id);

        require_once($CFG->libdir . '/filelib.php');
        $fs = \get_file_storage();

        $decodedcontent = base64_decode($filecontent, true);
        if ($decodedcontent === false || $decodedcontent === '') {
            throw new \moodle_exception('invaliduploadcontent', 'mod_flexbook');
        }

        $filesize = strlen($decodedcontent);
        $maxbytes = get_max_upload_file_size($CFG->maxbytes, $course->maxbytes);
        if ($maxbytes > 0 && $filesize > $maxbytes) {
            throw new \moodle_exception('uploadfiletoolarge', 'mod_flexbook', '', display_size($maxbytes));
        }

        // As core scans every upload it receives; the file storage does not.
        \core\antivirus\manager::scan_data($decodedcontent);

        $itemid = $itemid > 0 ? $itemid : \file_get_unused_draft_itemid();

        // Handle duplicate filenames in the same draft area.
        $originalfilename = $filename;
        $counter = 1;
        while ($fs->file_exists($usercontext->id, 'user', 'draft', $itemid, '/', $filename)) {
            $pathinfo = pathinfo($originalfilename);
            $ext = isset($pathinfo['extension']) ? '.' . $pathinfo['extension'] : '';
            $filename = $pathinfo['filename'] . '_' . $counter . $ext;
            $counter++;
        }

        $filerecord = [
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $filename,
        ];

        $fs->create_file_from_string($filerecord, $decodedcontent);
        $url = \moodle_url::make_draftfile_url($filerecord['itemid'], $filerecord['filepath'], $filerecord['filename']);

        return [
            'status' => 'success',
            'data' => json_encode([
                'itemid' => $filerecord['itemid'],
                'url' => $url->out(false),
            ]),
        ];
    }

    /**
     * Upload file return fields
     *
     * @return \external_description
     */
    public static function upload_file_returns() {
        return self::default_returns();
    }

    /**
     * Save defaults parameters
     *
     * @return external_function_parameters
     */
    public static function save_defaults_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_REQUIRED),
            'defaults' => new external_value(PARAM_RAW, 'JSON encoded array of default records', VALUE_REQUIRED),
        ]);
    }

    /**
     * Save interaction-type course defaults.
     *
     * @param int $contextid The context ID.
     * @param int $courseid The course ID.
     * @param string $defaults JSON encoded array of default records.
     * @return array The result of the save.
     */
    public static function save_defaults($contextid, $courseid, $defaults) {
        self::validate_parameters(self::save_defaults_parameters(), [
            'contextid' => $contextid,
            'courseid' => $courseid,
            'defaults' => $defaults,
        ]);

        // These rows are per course, so the course the caller manages is the one they may write
        // defaults for — not whichever course id they put in the request beside it.
        $courseid = self::require_course_capability($contextid, 'mod/flexbook:manage');

        $records = json_decode($defaults, true);
        if (!is_array($records)) {
            throw new \moodle_exception('invaliddefaults', 'mod_flexbook');
        }
        foreach ($records as &$record) {
            $record = (array) $record;
            $record['courseid'] = $courseid;
        }
        unset($record);

        $saved = util::save_defaults($records);

        return ['status' => 'success', 'data' => json_encode($saved)];
    }

    /**
     * Save defaults return fields
     *
     * @return \external_description
     */
    public static function save_defaults_returns() {
        return self::default_returns();
    }

    /**
     * Delete default parameters
     *
     * @return external_function_parameters
     */
    public static function delete_default_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context ID', VALUE_REQUIRED),
            'courseid' => new external_value(PARAM_INT, 'The course ID', VALUE_REQUIRED),
            'type' => new external_value(PARAM_TEXT, 'The interaction type', VALUE_REQUIRED),
        ]);
    }

    /**
     * Delete an interaction-type course default.
     *
     * @param int $contextid The context ID.
     * @param int $courseid The course ID.
     * @param string $type The interaction type.
     * @return array The result of the deletion.
     */
    public static function delete_default($contextid, $courseid, $type) {
        self::validate_parameters(self::delete_default_parameters(), [
            'contextid' => $contextid,
            'courseid' => $courseid,
            'type' => $type,
        ]);

        $courseid = self::require_course_capability($contextid, 'mod/flexbook:manage');

        util::delete_default($courseid, $type);

        return ['status' => 'success', 'data' => $type];
    }

    /**
     * Delete default return fields
     *
     * @return \external_description
     */
    public static function delete_default_returns() {
        return self::default_returns();
    }
}

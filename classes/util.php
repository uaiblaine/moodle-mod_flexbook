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

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/mod/interactivevideo/locallib.php');

/**
 * Class util
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class util extends \interactivevideo_util {
    /**
     * Seconds to wait for the per-(course module, user) completion lock before giving up.
     *
     * The constants and helpers this class adds are named so they cannot collide with
     * \interactivevideo_util's own. That parent declares constants of nearly these names, and
     * helpers whose positional parameters mean different things here — its completion rows are keyed
     * by instance id where these are keyed by course module id. A shadowing name would compile and
     * then quietly mean the other thing.
     */
    public const COMPLETION_LOCK_WAIT = 10;

    /**
     * Seconds to wait for the completion lock before giving up on a draft log write.
     *
     * Shorter than the completion timeout on purpose. save_log() carries per-user draft state on the
     * learner's hot path, where a long wait pins a worker for something that can be given up. Its
     * degraded path writes nothing rather than risk a duplicate row, and the next save picks it up.
     */
    public const LOG_LOCK_WAIT = 2;

    /**
     * Seconds to wait for the sequence lock or the course defaults lock before giving up.
     *
     * Their holders read one row and write it back, so contention is sub-second; the editor's
     * request fails with savelocktimeout rather than pinning a worker behind a stuck holder.
     */
    public const EDIT_LOCK_WAIT = 5;

    /**
     * The largest details map save_interaction_data() stores, in bytes.
     *
     * The map holds a few dozen bytes per interaction (time spent and views), so this leaves room
     * for books of a couple of thousand pages while keeping a learner from parking megabytes of
     * arbitrary text in a column the report and the restore decode for every row.
     *
     * @var int
     */
    public const INTERACTION_DETAILS_MAX_BYTES = 65536;

    /**
     * The completion columns that are written without the completion lock.
     *
     * save_interaction_data() sets these three, one column each, and deliberately does not take the
     * lock: the browser sends it through navigator.sendBeacon on every tab switch, page hide and
     * unload, so locking it would put a serialisation point — and a ten second wait — on a
     * fire-and-forget request nobody reads the answer to.
     *
     * That is only sound while every locked writer confines itself to the columns it computed. A
     * writer that puts a whole record back also puts back the values these columns held when it read
     * the row, which undoes whatever landed in between: the learner's last read page regresses, and
     * a timeended that has already satisfied the reachend rule returns to zero, which revokes the
     * activity completion it granted. Pass the columns you own to write_owned_completion_fields()
     * rather than the record.
     */
    public const COMPLETION_UNLOCKED_COLUMNS = [
        'details',
        'lastviewed',
        'timeended',
    ];

    /**
     * The only columns of flexbook_items that quick_edit() may write.
     *
     * An allowlist rather than a list of forbidden columns, so that a column added by a later
     * upgrade is unwritable until someone decides otherwise. The reverse shape would make every new
     * column editable from this endpoint the day it is created, and nothing about adding a column
     * would prompt anyone to revisit this.
     *
     * title and xp are what the editor edits inline (templates/editor/annotationlistitem.mustache).
     * content is what local_ivform's editor saves (its fbmain.js, with no draft); a call that names a
     * draft moves it into the item's content area through mod_interactivevideo's save guard.
     * timestamp is deliberately absent: in this plugin it is not a position but the flag that pins an
     * interaction outside the navigation sequence, and nothing edits it inline.
     *
     * Adding an inline-editable field means adding it here too. That is deliberate: the failure is
     * an exception naming the field, not a silently ignored edit.
     */
    public const ITEM_QUICK_EDIT_COLUMNS = [
        'title',
        'xp',
        'content',
    ];

    /** @var string[] The keys of an interaction's advanced settings that name the page to go to. */
    protected const NAVIGATION_TARGETS = ['jumpto', 'backto', 'jumptopass', 'jumptofail'];

    /** @var int The version of the packs download_items() writes; {@see self::decode_pack()} says what it changes. */
    protected const PACK_VERSION = 2;

    /**
     * Acquire the per-(course module, user) completion lock.
     *
     * Every writer of a flexbook_completion row must hold this lock, otherwise the read-modify-write
     * blocks serialised here can still interleave and lose data.
     *
     * Note the id: flexbook_completion.cmid is a course_modules.id, not an instance id, so that is
     * what identifies the row and therefore what keys the lock.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @param int $timeout Seconds to wait for the lock.
     * @return \core\lock\lock|false The lock, or false when it could not be acquired.
     */
    public static function get_completion_lock($cmid, $userid, $timeout = self::COMPLETION_LOCK_WAIT) {
        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_flexbook_completion');
        return $lockfactory->get_lock("completion_{$cmid}_{$userid}", $timeout);
    }

    /**
     * Write back only the completion columns the caller is responsible for.
     *
     * update_record() writes every property the object carries, so handing it a record that was read
     * before another write reinstates every column as it stood at the read — including the columns
     * whose writers never take this lock. Naming the columns keeps a writer inside what it computed.
     *
     * @param \stdClass $record The completion record, carrying at least id and the named columns.
     * @param array $fields The columns this writer computed.
     * @return void
     * @throws \coding_exception When asked to write a column belonging to an unlocked writer.
     */
    public static function write_owned_completion_fields($record, array $fields) {
        global $DB;
        $update = new \stdClass();
        $update->id = $record->id;
        foreach ($fields as $field) {
            if (in_array($field, self::COMPLETION_UNLOCKED_COLUMNS, true)) {
                /* Reaching here means a writer holding the lock believes it owns a column whose
                   writers do not take the lock at all. One of the two has to change; silently
                   writing the value would be the version of that decision nobody notices. */
                throw new \coding_exception(
                    'flexbook_completion.' . $field . ' is written without the completion lock; '
                        . 'write it directly, or move its writers under the lock first'
                );
            }
            $update->$field = $record->$field;
        }
        $DB->update_record('flexbook_completion', $update);
    }

    /**
     * Resolve the course module and module context that own a flexbook instance.
     *
     * Authorisation must always be evaluated against the activity actually being touched. A context
     * id taken from the request is chosen by the caller and says nothing about the object, so
     * checking a capability against it lets anyone holding that capability anywhere act on any
     * activity.
     *
     * @param int $instanceid The flexbook instance id (flexbook.id, items.annotationid).
     * @return array The course module record and its module context.
     */
    public static function resolve_instance_context($instanceid) {
        $cm = get_coursemodule_from_instance('flexbook', $instanceid, 0, false, MUST_EXIST);
        return [$cm, \context_module::instance($cm->id)];
    }

    /**
     * Resolve the course module and module context for a course module id.
     *
     * The sibling of resolve_instance_context() for the many sites where the request carries a
     * course_modules.id — which in this plugin is what items.cmid, completion.cmid and log.cmid all
     * hold. Naming the module type is half the guard: without it any course module is accepted.
     *
     * @param int $cmid The course_modules.id of a flexbook activity.
     * @return array The course module record and its module context.
     */
    public static function resolve_cm_context($cmid) {
        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, MUST_EXIST);
        return [$cm, \context_module::instance($cm->id)];
    }

    /**
     * Resolve the interaction, course module and module context for an interaction item id.
     *
     * The item's annotationid is the only trustworthy link back to an activity: cmid and contextid
     * on that table are written from import payloads, so they are data, not an authorisation source.
     *
     * @param int $itemid The flexbook_items record id.
     * @return array The item record, the course module record and its module context.
     */
    public static function resolve_item_context($itemid) {
        global $DB;
        $item = $DB->get_record('flexbook_items', ['id' => $itemid], 'id, annotationid, cmid, type', MUST_EXIST);
        [$cm, $context] = self::resolve_instance_context($item->annotationid);
        return [$item, $cm, $context];
    }

    /**
     * Resolve the completion record, course module and module context for a completion record id.
     *
     * @param int $recordid The flexbook_completion record id.
     * @return array The completion record, the course module record and its module context.
     */
    public static function resolve_completion_context($recordid) {
        global $DB;
        $record = $DB->get_record('flexbook_completion', ['id' => $recordid], 'id, cmid, userid', MUST_EXIST);
        [$cm, $context] = self::resolve_cm_context($record->cmid);
        return [$record, $cm, $context];
    }

    /**
     * Resolve the source activity of a paste and require that the caller may copy out of it.
     *
     * A paste copies whole rows and their files, answer keys included, so three things are asked of the
     * source, in this order: the caller may edit it as staff, entering its course
     * ({@see \mod_flexbook\local\coursestaff::require_staff()}), and sees the activity. The capability
     * alone is not the rule. Core keeps a role assignment when the enrolment that gave it is suspended or ends,
     * so it still answers yes for an editor who can no longer open the course, and it never looks at whether
     * the activity is hidden from the caller or behind a restriction. Nor is can_access_course(): in a course
     * with a password-less guest method it lets that editor back in as a temporary guest.
     *
     * require_login() on the source would ask the first two, but it sets the page's course and course
     * module, which the request has already done for the destination; these calls leave $PAGE alone.
     *
     * Overrides the host's method of the same name, which resolves an Interactive Video instance and asks
     * that module's capability. The rule is otherwise the same and has to stay so:
     * tests/import_source_rule_test.php asks both about the same callers.
     *
     * @param int $sourceinstance The source flexbook instance id.
     * @return array The source's course module record and its module context.
     * @throws \require_login_exception When the caller has no active way into the source course as staff.
     * @throws \moodle_exception activityiscurrentlyhidden when the caller cannot see the source activity.
     * @throws \required_capability_exception When the caller may not edit the source activity.
     */
    public static function require_import_source_access($sourceinstance): array {
        global $USER;
        [$sourcecm, $sourcecontext] = self::resolve_instance_context($sourceinstance);
        // The capability, then the course as staff, then the activity: the order of Interactive Video's twin, so both
        // answer every caller alike. The course half is the staff one, not can_access_course(): a password-less guest
        // method would let back in an editor whose own enrolment in the source has lapsed.
        \mod_flexbook\local\coursestaff::require_staff($sourcecontext, 'mod/flexbook:edit');
        $cminfo = get_fast_modinfo($sourcecm->course, (int) $USER->id)->get_cm($sourcecm->id);
        if (!$cminfo->uservisible) {
            throw new \moodle_exception('activityiscurrentlyhidden');
        }
        return [$sourcecm, $sourcecontext];
    }

    /**
     * Require that the caller may act on another user's data in this activity.
     *
     * Acting on your own data is always allowed. Anything else needs the plugin's own report
     * capability, and fails loudly: silently substituting the caller's own id would send a write
     * meant for one learner to another learner's record.
     *
     * Under separate groups the other user must also be one the caller may see
     * ({@see self::require_learner_in_visible_group()}).
     *
     * @param int $userid The user whose data is being touched.
     * @param \context $context The module context of the activity.
     * @param string $capability The capability required to act on somebody else's data.
     * @return void
     * @throws \required_capability_exception When the caller lacks the capability.
     * @throws \require_login_exception When the caller holds it but does not enter the course as staff
     *         ({@see \mod_flexbook\local\coursestaff::require_staff()}).
     * @throws \moodle_exception groupnotamember when separate groups hide the user from the caller.
     */
    public static function require_user_access($userid, $context, $capability = 'mod/flexbook:viewreport') {
        global $USER;
        if ((int) $userid === (int) $USER->id) {
            return;
        }
        \mod_flexbook\local\coursestaff::require_staff($context, $capability);
        if ($context instanceof \context_module) {
            self::require_learner_in_visible_group($context, (int) $userid);
        }
    }

    /**
     * Whether the current user may reach a user's data in an activity, as far as groups decide.
     *
     * Decides nothing itself: the separate-groups rule has one definition, the host's
     * {@see \mod_interactivevideo\local\group_visibility::user_visible()}, so the two activities cannot
     * drift apart. Whether the caller may act on another user at all is a capability, which this does not check.
     *
     * @param \context_module $context The activity's module context.
     * @param int $userid The user whose data is being reached.
     * @return bool
     */
    public static function learner_in_visible_group(\context_module $context, int $userid): bool {
        return \mod_interactivevideo\local\group_visibility::user_visible($context, $userid);
    }

    /**
     * Require that the caller may see a user under the activity's separate groups.
     *
     * The user is the owner of the data acted on, so a caller acting on a stored record passes the
     * record's owner, never a user id the request carried. See {@see self::learner_in_visible_group()}.
     *
     * @param \context_module $context The activity's module context.
     * @param int $targetuserid The user whose data is being reached.
     * @return void
     * @throws \moodle_exception groupnotamember when separate groups hide the user from the caller.
     */
    public static function require_learner_in_visible_group(\context_module $context, int $targetuserid): void {
        if (!self::learner_in_visible_group($context, $targetuserid)) {
            throw new \moodle_exception('groupnotamember', 'group');
        }
    }

    /**
     * Whether the activity counts as completed for a learner, as the player decides it.
     *
     * Any recorded state other than incomplete, failed included; never where completion is not tracked.
     *
     * @param \stdClass|\cm_info $cm The course module.
     * @param int $userid The learner.
     * @return bool
     */
    private static function is_activity_completed($cm, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info(get_course($cm->course));
        if (!$completion->is_enabled($cm)) {
            return false;
        }
        if (self::uses_read_replica()) {
            self::pin_tables_to_primary('course_modules_completion', 'course_modules_viewed');
        }
        return (int) $completion->get_data($cm, false, $userid)->completionstate !== COMPLETION_INCOMPLETE;
    }

    /**
     * Whether an activity's stored options let learners delete their progress in one completion state.
     *
     * The settings form keeps the option twice, in the behaviour group for before completion and in the one for after
     * it, and view.php draws the control from the group of the learner's state. No writer stores it outside them.
     *
     * @param array $displayoptions The stored display options.
     * @param bool $completed Whether the activity counts as completed for the learner.
     * @return bool
     */
    private static function state_allows_progress_deletion(array $displayoptions, bool $completed): bool {
        $group = $displayoptions[$completed ? 'aftercompletionbehavior' : 'beforecompletionbehavior'] ?? null;
        return is_array($group) && !empty($group['allowdeleteprogress']);
    }

    /**
     * Whether a learner may delete all their progress in an activity now, as view.php offers it.
     *
     * @param \stdClass|\cm_info $cm The course module.
     * @param int $userid The learner.
     * @return bool
     */
    public static function own_progress_deletion_allowed($cm, int $userid): bool {
        global $DB;
        // From the primary: it decides a deletion.
        $stored = self::read_from_primary(
            fn() => $DB->get_field('flexbook', 'displayoptions', ['id' => $cm->instance]),
            'flexbook'
        );
        return self::state_allows_progress_deletion(
            json_decode((string) $stored, true) ?: [],
            self::is_activity_completed($cm, $userid)
        );
    }

    /**
     * Refuse a learner clearing one interaction's completion unless the activity offers it.
     *
     * The player offers the control from the interaction's own settings, on an interaction with
     * automatic completion: deletebeforecomplete while the activity is not yet complete for the
     * learner, deleteaftercomplete once it is (buildHeaderChrome() in amd/src/type/base.js). Hiding the
     * button is a client decision, so the same rule is applied here. An activity that lets learners
     * delete all their progress in the state it is in for them (allowdeleteprogress, see
     * {@see self::state_allows_progress_deletion()}) permits this subset of it too.
     *
     * deleteaftercomplete also offers the clear of an interaction the learner's row no longer lists as completed.
     * The player un-marks the interaction before it asks for the clear (deleteProgress() in amd/src/type/base.js),
     * and that un-mark can take the activity back to incomplete, where the rule above would read
     * deletebeforecomplete and refuse the clear the player offered. What is left to clear then is the detail and
     * the log rows of a completion already withdrawn. An allowdeleteprogress offered only after completion is read
     * the same way. The same reading accepts the clear of an interaction never
     * completed, which is harmless: it has no completion, XP or grade to take away. The un-mark through the save
     * follows this rule too ({@see require_unmark_allowed()}), so the un-mark the player sends before its clear
     * is accepted wherever the clear is.
     *
     * @param \stdClass|\cm_info $cm The course module the completion row belongs to.
     * @param int $itemid The interaction whose completion is cleared.
     * @param int $userid The learner, the owner of the completion row.
     * @return void
     * @throws \moodle_exception nopermission when the activity does not offer it.
     */
    public static function require_own_item_deletion_allowed($cm, int $itemid, int $userid): void {
        global $DB;

        $context = \context_module::instance($cm->id);
        // From the primary: these rows decide a deletion, and a lagging replica could still offer it.
        [$item, $displayoptions, $completedlists] = self::read_from_primary(
            function () use ($DB, $cm, $itemid, $userid) {
                return [
                    $DB->get_record(
                        'flexbook_items',
                        ['id' => $itemid, 'annotationid' => $cm->instance],
                        'id, advanced, hascompletion, completiontracking',
                        IGNORE_MISSING
                    ),
                    $DB->get_field('flexbook', 'displayoptions', ['id' => $cm->instance]),
                    // Every row of the learner: a duplicate that still lists the interaction keeps it completed.
                    $DB->get_fieldset_select(
                        'flexbook_completion',
                        'completeditems',
                        'cmid = :cmid AND userid = :userid',
                        ['cmid' => $cm->id, 'userid' => $userid]
                    ),
                ];
            },
            'flexbook_items',
            'flexbook',
            'flexbook_completion'
        );
        if (!$item) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }

        $displayoptions = json_decode((string) $displayoptions, true) ?: [];
        $completed = self::is_activity_completed($cm, $userid);
        $stillcompleted = self::lists_completed_item($completedlists, $itemid);
        if (
            self::state_allows_progress_deletion($displayoptions, $completed)
            || (!$stillcompleted && self::state_allows_progress_deletion($displayoptions, true))
        ) {
            return;
        }

        // The player shows no delete control on an interaction without automatic completion.
        if (empty($item->hascompletion) || in_array($item->completiontracking, ['manual', 'none'], true)) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }

        $advanced = json_decode((string) $item->advanced, true);
        if (!is_array($advanced)) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
        $setting = $completed ? 'deleteaftercomplete' : 'deletebeforecomplete';
        if (!empty($advanced[$setting])) {
            return;
        }
        // After the player's own un-mark: see the docblock.
        if (empty($advanced['deleteaftercomplete']) || $stillcompleted) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
    }

    /**
     * Refuse a learner withdrawing their own completion of one interaction unless they may.
     *
     * The one rule of the learner's own clear (delete_own_completion_data()) and of their un-mark through the save
     * (save_progress()), so the two cannot disagree: whoever may edit the report's completions
     * (mod/flexbook:editreport) withdraws any, as a teacher's clear does; anyone else as
     * require_own_item_deletion_allowed() decides from the interaction's settings and the activity's.
     *
     * @param \stdClass|\cm_info $cm The course module the completion row belongs to.
     * @param int $itemid The interaction whose completion is withdrawn.
     * @param int $userid The learner, the owner of the completion row.
     * @return void
     * @throws \moodle_exception nopermission when the activity does not offer it.
     */
    public static function require_own_withdrawal_allowed($cm, int $itemid, int $userid): void {
        if (\mod_flexbook\local\coursestaff::is_staff(\context_module::instance($cm->id), 'mod/flexbook:editreport')) {
            return;
        }
        self::require_own_item_deletion_allowed($cm, $itemid, $userid);
    }

    /**
     * Refuse a browser un-mark that withdraws a completion the learner may not withdraw.
     *
     * Only an interaction one of the learner's rows lists as completed has a completion to withdraw; an un-mark of
     * any other changes no completion and is accepted, as the player sends one before every own clear. A manual
     * interaction's un-mark is the learner's hand toggle, the feature itself. Any other is the withdrawal of a
     * completion, and follows the learner's own clear ({@see require_own_withdrawal_allowed()}): the player
     * un-marks an automatic completion only in deleteProgress() (amd/src/type/base.js), under the deletion
     * setting that drew its clear control, so that un-mark is accepted by the setting that offered it.
     *
     * Decided before the completion lock is taken, as the clear decides: a mark-done racing the un-mark can only be
     * the learner's own, and the un-mark then cancels a completion the learner was making, as not sending it would.
     *
     * @param \stdClass $cm The activity's course module.
     * @param int $itemid The interaction un-marked.
     * @param int $userid The learner, the owner of the completion row.
     * @return void
     * @throws \moodle_exception nopermission when the learner may not withdraw the completion.
     */
    private static function require_unmark_allowed(\stdClass $cm, int $itemid, int $userid): void {
        global $DB;
        // From the primary, as the clear's rule reads them: a lagging replica could miss the completion.
        [$tracking, $completedlists] = self::read_from_primary(
            function () use ($DB, $cm, $itemid, $userid) {
                return [
                    $DB->get_field('flexbook_items', 'completiontracking', ['id' => $itemid, 'annotationid' => $cm->instance]),
                    // Every row of the learner, as the clear reads them: a duplicate that lists it keeps it completed.
                    $DB->get_fieldset_select(
                        'flexbook_completion',
                        'completeditems',
                        'cmid = :cmid AND userid = :userid',
                        ['cmid' => $cm->id, 'userid' => $userid]
                    ),
                ];
            },
            'flexbook_items',
            'flexbook_completion'
        );
        if (!self::lists_completed_item($completedlists, $itemid)) {
            return;
        }
        if ($tracking === 'manual') {
            return;
        }
        self::require_own_withdrawal_allowed($cm, $itemid, $userid);
    }

    /**
     * Whether any of a learner's completeditems lists names an interaction.
     *
     * @param array $completedlists The completeditems column of each of the learner's rows, as stored.
     * @param int $itemid The interaction.
     * @return bool
     */
    private static function lists_completed_item(array $completedlists, int $itemid): bool {
        foreach ($completedlists as $list) {
            $list = json_decode((string) $list, true);
            if (is_array($list) && in_array((string) $itemid, array_map('strval', $list), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a request asking for preview mode gets it.
     *
     * Preview is the editor's rehearsal of the book: no view event, no view completion and no
     * progress saved. A learner adding preview=1 to the address would opt out of all three, so the
     * request counts only from someone who may edit the activity, read its reports, or manage the
     * course's books -- staff capabilities no learner role holds, each counted only for who enters the course
     * as staff ({@see \mod_flexbook\local\coursestaff::is_staff()}). The same rule as
     * {@see \interactivevideo_util::resolve_preview()}, with this plugin's capabilities.
     *
     * @param bool $requested Whether the request asked for preview mode.
     * @param \context_module $context The activity's module context.
     * @return bool
     */
    public static function resolve_preview(bool $requested, \context_module $context): bool {
        if (!$requested) {
            return false;
        }
        $editororreporter = ['mod/flexbook:edit', 'mod/flexbook:viewreport'];
        return \mod_flexbook\local\coursestaff::is_staff($context, $editororreporter)
            || \mod_flexbook\local\coursestaff::is_staff($context->get_course_context(), 'mod/flexbook:manage');
    }

    /**
     * Whether the player scrolls itself into view when the activity page opens.
     *
     * Only in the normal layout, where the theme's navbar, the activity header and the secondary
     * navigation sit above the player; distraction-free mode, the iframe, the embed and the app give
     * the player the whole viewport already. A user with editing on stays at the top of the page, next
     * to the secondary navigation that leads to the settings, the interactions and the report. view.js
     * leaves the page alone when the address has a fragment or the browser already restored a scroll
     * position, so this decides only that the page may move, never that it must.
     *
     * @param array $displayoptions The activity's display options, after the address overrides them.
     * @param bool $framed Whether the page renders in an iframe, an embed or the mobile app.
     * @param bool $editing Whether the user has editing on.
     * @return bool
     */
    public static function scroll_player_into_view(array $displayoptions, bool $framed, bool $editing): bool {
        // Unset means distraction-free, as view.php defaults it.
        return empty($displayoptions['distractionfreemode'] ?? 1) && !$framed && !$editing;
    }

    /**
     * Drop the cached interaction list of one activity.
     *
     * Every server-side write to flexbook_items has to call this. The key is the course module id,
     * because that is what flexbook_items.cmid holds and what every reader looks the list up by.
     *
     * The content types are the reason this is public: several of them write the items table from
     * their own forms without passing through base_form, so they cannot be covered from inside this
     * plugin and have to be able to call it.
     *
     * @param int $cmid The course module id (items.cmid).
     * @return void
     */
    public static function invalidate_items_cache($cmid) {
        $cache = \cache::make('mod_flexbook', 'fb_items');
        // First the mark: a list being read right now carries the old one, and {@see self::get_cached_items()} refuses it.
        $cache->set("mark_{$cmid}", random_string(20));
        $cache->delete($cmid);
    }

    /**
     * The interactions of one activity, from cache when it is warm.
     *
     * The miss is tested with an identity check rather than for emptiness. An activity whose
     * interactions have all been deleted caches an empty array, and treating that as a miss meant
     * querying and re-writing the cache on every request for it — on the player, on the editor, and
     * on every report.
     *
     * The entry holds the list with the mark {@see self::invalidate_items_cache()} last left, read before the rows: a
     * reader that took the rows just before a write, and stores them just after it, stores them under a mark that is
     * no longer the current one.
     *
     * @param int $cmid The course module id (items.cmid).
     * @return array The interaction rows, in insertion order.
     */
    public static function get_cached_items($cmid) {
        global $DB;
        $cache = \cache::make('mod_flexbook', 'fb_items');
        $mark = $cache->get("mark_{$cmid}");
        $entry = $cache->get($cmid);
        $items = is_array($entry) && array_key_exists('mark', $entry) && $entry['mark'] === $mark ? $entry['items'] : false;
        if ($items === false) {
            /* From the primary, because the entry has no TTL: a replica that has not yet seen an
               interaction just added would publish the shorter list until the next edit. */
            $items = self::read_from_primary(
                function () use ($DB, $cmid) {
                    return array_values($DB->get_records('flexbook_items', ['cmid' => $cmid]));
                },
                'flexbook_items'
            );
            $cache->set($cmid, ['mark' => $mark, 'items' => $items]);
        }
        return (array) $items;
    }

    /**
     * The course-level default settings of this activity, cache-first.
     *
     * Overrides the parent's method of the same name, whose argument means the same thing but which
     * reads interactivevideo_settings. The read goes to the primary because what it returns is
     * published into fb_settings, which has no TTL. A course without a row is not cached: the restore
     * step inserts one without touching the cache, and a cached absence would hide it.
     *
     * @param int $courseid The course id.
     * @return \stdClass|false The settings row, or false when the course has none.
     */
    public static function get_course_settings($courseid) {
        global $DB;
        $cache = \cache::make('mod_flexbook', 'fb_settings');
        $settings = $cache->get($courseid);
        if (!$settings) {
            $settings = self::read_from_primary(
                function () use ($DB, $courseid) {
                    return $DB->get_record('flexbook_settings', ['courseid' => $courseid]);
                },
                'flexbook_settings'
            );
            if ($settings) {
                $cache->set($courseid, $settings);
            }
        }
        // A copy, so a caller editing the result cannot corrupt the statically accelerated entry.
        return $settings ? (object) (array) $settings : false;
    }

    /**
     * The interactions that count towards completion, and the percentage the activity requires.
     *
     * Mirrors \mod_flexbook\completion\custom_completion::get_state(): only interactions flagged
     * hascompletion count. Keeping one implementation means the stored completionpercentage cannot
     * contradict the activity completion state core awards.
     *
     * `items` is every trackable interaction and is what the XP total and the save-path validation
     * are measured against, so a deactivated content type must NOT be dropped from it: the learner
     * keeps the XP it earned, and a save naming one of its interactions is still recognised as
     * addressing this activity. `reachable` is the subset the learner can actually open, and exists
     * only to be the denominator of the percentage. Narrowing `items` instead would silently shrink
     * a learner's stored XP the moment a licence lapsed.
     *
     * @param int $cmid The course module id.
     * @return array Keys: items (map of item id => configured xp), reachable (ids of those whose
     *               content type this site may use), threshold (required percent), types (map of
     *               item id => the interaction's type) and tracking (map of item id => what completes it).
     */
    public static function get_completion_inputs($cmid) {
        global $DB;
        $map = [];
        $reachable = [];
        $types = [];
        $tracking = [];
        $usablebytype = [];
        foreach (self::get_cached_items($cmid) as $item) {
            $item = (array) $item;
            if ((int) ($item['hascompletion'] ?? 0) !== 1) {
                continue;
            }
            $id = (string) $item['id'];
            $map[$id] = (float) $item['xp'];

            // Memoised per type: this runs on the save path, once per trackable interaction.
            $type = (string) ($item['type'] ?? '');
            $types[$id] = $type;
            $tracking[$id] = (string) ($item['completiontracking'] ?? '');
            if (!array_key_exists($type, $usablebytype)) {
                $usablebytype[$type] = self::type_is_usable($type);
            }
            if ($usablebytype[$type]) {
                $reachable[] = $id;
            }
        }
        $threshold = 0;
        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING);
        if ($cm) {
            $threshold = self::reachable_threshold(
                $DB->get_field('flexbook', 'completionpercentage', ['id' => $cm->instance])
            );
        }
        return [
            'items' => $map,
            'reachable' => $reachable,
            'threshold' => $threshold,
            'types' => $types,
            'tracking' => $tracking,
        ];
    }

    /**
     * The completion percentage an activity asks for, never more than a learner can reach.
     *
     * The settings form refuses a number above 100, but older versions stored one, and a restore or core's bulk
     * completion forms, which skip that check, still can.
     *
     * @param int|string|null $stored The stored completionpercentage.
     * @return int
     */
    public static function reachable_threshold($stored): int {
        return min(100, (int) $stored);
    }

    /**
     * Calculate the completion percentage from the server-authoritative completed items.
     *
     * The denominator is `reachable`, not `completionitems`, and the difference is the whole point:
     * an interaction whose content type has been deactivated never renders for the learner, so
     * counting it would cap the achievable percentage below the threshold. The numerator stays the
     * full set, so work already done still counts. Must agree with
     * \mod_flexbook\completion\custom_completion::derive_state(), which computes the same two sets
     * from its own query -- if these drift, the stored percentage contradicts the completion state
     * core awards.
     *
     * @param array $completeditems The completed item ids.
     * @param array $completionitems Map of item id => xp, as returned by get_completion_inputs().
     * @param int $current The currently stored percentage, preserved when nothing can be computed.
     * @param array|null $reachable Ids of the interactions the learner can open, from the same
     *                              helper. Null keeps the whole set as the denominator.
     * @return int The completion percentage, 0-100.
     */
    public static function calculate_completion_percentage(
        $completeditems,
        $completionitems,
        $current = 0,
        $reachable = null
    ) {
        $total = count($completionitems);
        if ($total === 0) {
            // No gradable interactions to measure against: keep whatever was stored rather than
            // inventing a value from client input.
            return (int) $current;
        }
        /* Every type deactivated at once falls back to the full set rather than dividing by zero,
           which leaves the activity behaving exactly as it does today. */
        $denominator = !empty($reachable) ? count($reachable) : $total;
        $counted = array_intersect(array_map('strval', $completeditems), array_keys($completionitems));
        if (empty($counted)) {
            return 0;
        }
        return min(100, (int) round(count($counted) / $denominator * 100));
    }

    /**
     * Total the XP of the completed interactions, from the per-interaction details.
     *
     * report_helper::sum_earned_xp() credits a detail only when it carries an xp key, and details
     * written before per-interaction XP existed do not. Summing them alone therefore under-counts,
     * and the obvious guard against that — refusing a recomputed total lower than the stored one —
     * is worse than the problem: on a mark-done it silently swallows the XP just earned whenever a
     * legacy detail is present (stored 10 plus a fresh 10 recomputes to 10, and 10 is not less than
     * 10, so 10 is kept), and it does not apply at all on an un-mark, where the same under-count
     * writes zero and takes the learner's whole total with it.
     *
     * A detail with no xp is credited the interaction's configured worth instead. That is the best
     * available answer for a completion recorded before the value was stored per interaction, and
     * unlike a ratchet it is a number that can be explained from the activity's own configuration.
     * A detail carrying xp = 0 is a real zero and is left alone.
     *
     * What is measured against today's interactions counts today's worth: a completed interaction that was since
     * deleted, or no longer tracks completion, adds nothing, and one whose XP was lowered adds the learner's share of its
     * new worth, half the answers staying half. The share is the detail's percent, as in the player; its rules are
     * {@see \mod_interactivevideo\report_helper::gradable_xp()}'s, the rounding of old quiz details included. XP a teacher
     * set was never rounded beside its percent, so it follows {@see self::teachers_xp_today()}. The total they are divided
     * by leaves the same XP out.
     *
     * @param array $details The decoded per-interaction completion details.
     * @param array $completeditems The ids the learner has completed.
     * @param array $completionitems Map of item id => configured xp, from get_completion_inputs().
     * @return float The total earned XP.
     */
    public static function sum_completed_xp(array $details, array $completeditems, array $completionitems) {
        $completeditems = array_map('strval', $completeditems);
        $earned = 0;
        foreach ($details as $detail) {
            if (empty($detail) || !empty($detail->deleted) || !isset($detail->id)) {
                continue;
            }
            $id = (string) (int) $detail->id;
            if (!in_array($id, $completeditems, true) || !isset($completionitems[$id])) {
                continue;
            }
            $worth = (float) $completionitems[$id];
            if (!isset($detail->xp)) {
                $earned += $worth;
                continue;
            }
            $xp = (float) $detail->xp;
            if (!empty($detail->xpOverridden)) {
                $counted = self::teachers_xp_today($xp, self::share_of_worth($detail), $worth);
            } else {
                $counted = \mod_interactivevideo\report_helper::gradable_xp($xp, [$detail], [$id], [$id => $worth]);
            }
            // XP rounded up may exceed a worth that is no whole number.
            $earned += min($counted, $worth);
        }
        return $earned;
    }

    /**
     * An empty completion record that has not been stored.
     *
     * What a reader hands back when it found no row and may not create one — the contended branch of
     * get_progress(). It carries no id, which is how the player is told there is nothing to attach
     * to yet: the first save_progress() creates the row under the lock.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @param int $courseid The course id.
     * @return \stdClass The unsaved completion record.
     */
    protected static function transient_progress($cmid, $userid, $courseid = 0) {
        $record = new \stdClass();
        $record->cmid = $cmid;
        $record->userid = $userid;
        $record->timecreated = time();
        $record->timecompleted = 0;
        $record->completeditems = '[]';
        $record->completionpercentage = 0;
        $record->completiondetails = '[]';
        $record->courseid = $courseid;
        return $record;
    }

    /**
     * Get the completion record for a user, creating it if it does not exist yet.
     *
     * The create path is serialised per (cmid, userid), and the unique index on the pair holds when the
     * lock does not: see create_progress(). The common path (the record already exists) takes no lock
     * and adds no cost.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @param int $courseid The course id, stored on a newly created row.
     * @param bool $lockheld True when the caller already holds the completion lock for this pair.
     *                       The configured lock factory may not be reentrant, so re-acquiring the
     *                       same key from a nested call would stall for the full timeout and then
     *                       degrade to an unlocked create.
     * @return \stdClass The completion record.
     */
    public static function get_or_create_progress($cmid, $userid, $courseid = 0, $lockheld = false) {
        /* Both reads from the primary, because the answer decides whether to insert. The lock
           serialises the writers, but a replica that is behind reports no row for a learner who
           already has one, and the create path then mints the duplicate the lock exists to prevent. */
        $record = self::read_progress_from_primary($cmid, $userid);
        if ($record) {
            return $record;
        }
        if ($lockheld) {
            return self::create_progress($cmid, $userid, $courseid);
        }
        $lock = self::get_completion_lock($cmid, $userid);
        try {
            // Re-check inside the lock: another request may have created it meanwhile.
            $record = self::read_progress_from_primary($cmid, $userid);
            if (!$record) {
                $record = self::create_progress($cmid, $userid, $courseid);
            }
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
        return $record;
    }

    /**
     * The completion row of one learner in one activity, read from the primary database.
     *
     * For every caller whose answer decides a write. The unique index allows one row; the order and the
     * limit cost nothing and answer the row a merge keeps on a site whose upgrade has not run yet.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @return \stdClass|false The completion record, or false when there is none.
     */
    public static function read_progress_from_primary($cmid, $userid) {
        global $DB;
        return self::read_from_primary(
            function () use ($DB, $cmid, $userid) {
                $records = $DB->get_records(
                    'flexbook_completion',
                    ['cmid' => $cmid, 'userid' => $userid],
                    'id ASC',
                    '*',
                    0,
                    1
                );
                return $records ? reset($records) : false;
            },
            'flexbook_completion'
        );
    }

    /**
     * Insert an empty completion record, or read the one another request inserted first.
     *
     * Callers hold the completion lock, except one that waited for it in vain. The unique index on
     * (cmid, userid) refuses the second row of a pair, whoever holds the lock, and the loser goes on
     * with the winner's row. Both drivers leave an open transaction usable after a refused insert.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user id.
     * @param int $courseid The course id.
     * @return \stdClass The completion record.
     * @throws \dml_write_exception When the insert failed for another reason.
     */
    protected static function create_progress($cmid, $userid, $courseid = 0) {
        global $DB;
        $record = self::transient_progress($cmid, $userid, $courseid);
        try {
            $record->id = $DB->insert_record('flexbook_completion', $record);
        } catch (\dml_write_exception $e) {
            $record = self::read_progress_from_primary($cmid, $userid);
            if (!$record) {
                throw $e;
            }
        }
        return $record;
    }

    /**
     * Get all activity types.
     *
     * @param bool $fromview Whether called from view.php.
     * @return array[] The list of activity types.
     */
    public static function get_all_activitytypes($fromview = false) {
        return self::build_activitytypes($fromview, true);
    }

    /**
     * The capability whose holders receive interaction rows as stored rather than projected.
     *
     * The parent's projection helpers (project_items_for_viewer() and its siblings) read it through
     * static::, so they decide by this module's capability.
     *
     * @return string The capability name.
     */
    protected static function item_edit_capability(): string {
        return 'mod/flexbook:edit';
    }

    /**
     * The component whose strings the parent's inherited refusals are worded in.
     *
     * @return string
     */
    protected static function lang_component(): string {
        return 'mod_flexbook';
    }

    /**
     * Which configuration names the enabled content types for this module.
     *
     * Routed through installed_contenttypes::get_enabled() rather than reading the setting
     * directly. That helper is the one reader of `mod_flexbook/enablecontenttypes` and it carries
     * the fallback: an unset or empty setting means every installed type, not none. The parent
     * calls this method by name to key its own memos, so it has to keep returning a string.
     *
     * @return string
     */
    protected static function enabled_types_config() {
        return implode(',', \mod_flexbook\local\installed_contenttypes::get_enabled());
    }

    /**
     * The same list with activation NOT enforced.
     *
     * Overridden as well as get_all_activitytypes(), because the parent's version calls a private
     * builder that resolves in the parent's scope and would therefore return interactive video's
     * content types rather than this module's.
     *
     * @param bool $fromview Whether called from view.php.
     * @return array[] The list of activity types.
     */
    public static function get_all_activitytypes_unfiltered($fromview = false) {
        return self::build_activitytypes($fromview, false);
    }

    /**
     * Build the activity type list.
     *
     * @param bool $fromview Whether called from view.php.
     * @param bool $enforceactivation Whether unactivated paid content types are enforced.
     * @return array[] The list of activity types.
     */
    private static function build_activitytypes($fromview, $enforceactivation) {
        $subplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
        // If fromview, make sure to include ivplugin_chapter.
        if ($fromview && !in_array('ivplugin_chapter', $subplugins)) {
            $subplugins[] = 'ivplugin_chapter';
        }
        $subplugins = array_map(function ($subplugin) {
            return [
                'name' => $subplugin,
                'custom' => true,
                'class' => $subplugin . '\\main',
            ];
        }, $subplugins);

        $contentoptions = [];

        foreach ($subplugins as $subplugin) {
            $class = $subplugin['class'];

            if (!class_exists($class)) {
                continue;
            }

            $contenttype = new $class();
            if ($contenttype && $contenttype->can_used() && $contenttype->get_property()) {
                $properties = $contenttype->get_property();
                if (!isset($properties['flexbook']) || $properties['flexbook'] !== true) {
                    continue;
                }
                if (
                    !isset($properties['name']) || !isset($properties['class'])
                    || !isset($properties['amdmodule']) || !isset($properties['form'])
                ) {
                    continue;
                }
                if (!isset($properties['hascompletion'])) {
                    $properties['hascompletion'] = false;
                }
                if (!isset($properties['hastimestamp'])) {
                    $properties['hastimestamp'] = true;
                }
                if (!isset($properties['allowmultiple'])) {
                    $properties['allowmultiple'] = true;
                }
                if (!isset($properties['icon'])) {
                    $properties['icon'] = 'bi bi-cursor';
                }
                if (!isset($properties['title'])) {
                    $properties['title'] = get_string('unknowncontenttype', 'mod_interactivevideo');
                }
                if (!isset($properties['description'])) {
                    $properties['description'] = '';
                }
                if (!isset($properties['stringcomponent'])) {
                    $properties['stringcomponent'] = $subplugin['name'];
                }
                if (!isset($properties['initonreport'])) {
                    $properties['initonreport'] = false;
                }
                if (!isset($properties['preloadstrings'])) {
                    $properties['preloadstrings'] = true;
                }

                if (
                    $enforceactivation
                    && !\mod_interactivevideo\local\contenttype_activation::is_usable($subplugin['name'])
                ) {
                    if ($fromview) {
                        // Learners must not be served pages of a type the site may not use.
                        continue;
                    }
                    // Authoring side: kept so a teacher can still see the page exists, but locked.
                    $properties['inactive'] = true;
                    $properties['hideonchooser'] = true;
                }

                // Remove unneeded properties.
                if ($fromview) {
                    unset($properties['form']);
                    unset($properties['description']);
                    unset($properties['stringcomponent']);
                    unset($properties['initonreport']);
                    unset($properties['author']);
                    unset($properties['tutorial']);
                    unset($properties['pro']);
                }
                $contentoptions[] = $properties;
            }
        }

        // Make sure contentTypes do not have the same name key.
        $contentoptions = array_values(array_column($contentoptions, null, 'name'));
        return $contentoptions;
    }

    /**
     * Item file areas that travel with an interaction when it is duplicated, imported or packed.
     *
     * `public` is left out on purpose: it is served without a login, and a content type decides for
     * itself when an item has a public copy (and recreates it from `content` at view time). A copied
     * or ingested file would expose what the item's own flag says is off. Deleting an item still
     * removes that area.
     *
     * @var string[]
     */
    const ITEM_FILEAREAS = ['content', 'itext1', 'itext2', 'itext3', 'asset'];

    /**
     * The interaction type whose content area holds a video: mod_interactivevideo's video page.
     *
     * mod_interactivevideo admits a file into that area only through its save guard
     * (\mod_interactivevideo\local\video\save_guard), so a door that writes the area from bytes the
     * caller brings has to go through it too ({@see self::import_pack_from_draft()}).
     *
     * @var string
     */
    const VIDEO_PAGE_TYPE = 'interactivevideo';

    /**
     * All log file areas, each stored under the id of the flexbook_log row that owns it.
     *
     * Named once because the set is duplicated across every path that removes a learner's data, and
     * a path that forgets one leaves files on disk with nothing left to find them by.
     *
     * @var string[]
     */
    const LOG_FILEAREAS = ['attachments', 'text1', 'text2', 'text3'];

    /**
     * Copy an interaction.
     *
     * The `: mixed` return type is deliberate and must not be "modernised" away. Upstream dropped
     * it from both this override and the parent in 2026090202, but PHP only permits a child to ADD
     * a return type where the parent declares none -- never to omit one where the parent declares
     * `mixed`, which is a fatal at class load. Both spellings of the parent ship under the same
     * dependency version 2026090302, so the pin cannot select between them and `: mixed` is the
     * only spelling valid against both. Measured on PHP 8.3 (m405) and 8.4 (m502).
     *
     * @param int $id
     * @param int $contextid
     * @param float $timestamp
     * @return mixed|null
     */
    public static function copy_item($id, $contextid, $timestamp = 0): mixed {
        global $DB;
        $record = self::require_item_in_context($id, \context::instance_by_id($contextid, MUST_EXIST));
        // Copying creates a new interaction, so the same activation rule applies.
        self::require_usable_type($record->type);
        $record->title = $record->title . ' (' . get_string('copynoun', 'mod_interactivevideo') . ')';
        $oldid = (int) $record->id;
        $record->id = $DB->insert_record('flexbook_items', $record);

        // Copy every item file area into the new item (same context).
        self::copy_item_files($contextid, $contextid, $oldid, $record->id);

        self::place_new_item($record, $oldid);

        return self::get_item($record->id, $contextid);
    }

    /**
     * Copy all item file areas from one interaction to another.
     *
     * @param int $oldcontextid Source context id.
     * @param int $newcontextid Destination context id.
     * @param int $olditemid Source item id.
     * @param int $newitemid Destination item id.
     * @return void
     */
    public static function copy_item_files($oldcontextid, $newcontextid, $olditemid, $newitemid) {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $fs = get_file_storage();
        foreach (self::ITEM_FILEAREAS as $area) {
            $files = $fs->get_area_files($oldcontextid, 'mod_flexbook', $area, $olditemid, 'id ASC', false);
            foreach ($files as $file) {
                $fs->create_file_from_storedfile([
                    'contextid' => $newcontextid,
                    'itemid' => $newitemid,
                ], $file);
            }
        }
    }

    /**
     * Rewrite an activity's interaction sequence under its own lock.
     *
     * Every writer of flexbook.sequence goes through here. Two editors adding interactions at once
     * each read the sequence, add their id and write it back, and without the lock the second write
     * drops the first id: the interaction exists but is missing from the book. The read comes from
     * the primary for the same reason — a lagging replica is just another way to read a sequence
     * that predates the previous holder's write. Only the one column is written, so nothing else
     * on the row read here can be put back.
     *
     * @param int $instanceid The flexbook instance id.
     * @param callable $modify Receives the current ids as a list of strings and returns the new list.
     * @return string|null The sequence written, or null when the instance does not exist.
     * @throws \moodle_exception When the sequence lock cannot be acquired.
     */
    public static function modify_sequence($instanceid, callable $modify) {
        global $DB;
        $instanceid = (int) $instanceid;
        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_flexbook_sequence');
        $lock = $lockfactory->get_lock("sequence_{$instanceid}", self::EDIT_LOCK_WAIT);
        if (!$lock) {
            throw new \moodle_exception('savelocktimeout', 'mod_flexbook');
        }
        try {
            $current = self::read_from_primary(
                function () use ($DB, $instanceid) {
                    return $DB->get_field('flexbook', 'sequence', ['id' => $instanceid]);
                },
                'flexbook'
            );
            if ($current === false) {
                return null;
            }
            $sequence = array_values(array_filter(explode(',', (string) $current)));
            $sequence = implode(',', $modify($sequence));
            $DB->set_field('flexbook', 'sequence', $sequence, ['id' => $instanceid]);
            return $sequence;
        } finally {
            $lock->release();
        }
    }

    /**
     * Give an interaction just stored its place in the book, in the request that stored it.
     *
     * The browser sends the order the editor shows right after, but a request that never comes must not leave the
     * interaction out of the order. Without the lock the interaction is deleted again: the caller reports a failure,
     * and its retry would store a second one.
     *
     * @param \stdClass $item The stored interaction: id, cmid, annotationid and timestamp.
     * @param int $anchorid Insert after this interaction, or 0 to append at the end.
     * @return void
     * @throws \moodle_exception When the sequence lock cannot be acquired; nothing is left of the interaction then.
     */
    public static function place_new_item(\stdClass $item, int $anchorid = 0): void {
        try {
            self::modify_sequence($item->annotationid, function (array $sequence) use ($item, $anchorid) {
                if (in_array((string) $item->id, $sequence, true)) {
                    return $sequence;
                }
                if (self::is_global_item($item)) {
                    // Global interactions are always pinned at the top of the sequence.
                    array_unshift($sequence, $item->id);
                } else if ($anchorid && ($index = array_search($anchorid, $sequence)) !== false) {
                    // Insert after anchor.
                    array_splice($sequence, $index + 1, 0, $item->id);
                } else {
                    // Append to end.
                    $sequence[] = $item->id;
                }
                return $sequence;
            });
        } catch (\Throwable $e) {
            self::delete_item($item->id, $item->cmid, \context_module::instance($item->cmid)->id);
            throw $e;
        }
        self::invalidate_items_cache($item->cmid);
    }

    /**
     * Append imported item ids to a flexbook instance sequence.
     *
     * @param int $instanceid The flexbook instance id (annotationid).
     * @param int[] $newids The newly created item ids, in display order.
     * @param int $afterid Insert after this existing item id, or 0 to append at the end.
     * @return string The updated sequence string.
     */
    public static function append_to_sequence($instanceid, array $newids, $afterid = 0) {
        if (empty($newids)) {
            return '';
        }
        $sequence = self::modify_sequence($instanceid, function (array $sequence) use ($newids, $afterid) {
            if ($afterid && ($index = array_search((string) $afterid, $sequence)) !== false) {
                array_splice($sequence, $index + 1, 0, $newids);
            } else {
                foreach ($newids as $newid) {
                    $sequence[] = $newid;
                }
            }
            return $sequence;
        });
        return $sequence ?? '';
    }

    /**
     * Import items into a flexbook instance from item records (clipboard paste / cross-activity).
     *
     * @param int $fromcourse Source course id, as the request named it; decides nothing.
     * @param int $tocourse Destination course id.
     * @param int $module Destination course module id.
     * @param int $fromcm Source course module id.
     * @param int $tocm Destination flexbook instance id (annotationid).
     * @param array $items The item records to import.
     * @param int $contextid Destination module context id.
     * @param int $afterid Insert after this existing item id, or 0 to append at the end.
     * @return array The created item records.
     */
    public static function import_items($fromcourse, $tocourse, $module, $fromcm, $tocm, $items, $contextid, $afterid = 0) {
        global $DB, $PAGE;
        if (empty($items)) {
            return [];
        }
        $PAGE->set_context(\context::instance_by_id($contextid));

        /* The fallback source context is read before the filter below on purpose. Taking it from
           the first SURVIVING item instead would let the set of content types this site happens to
           have activated decide which context the remaining interactions copy their files from. */
        $first = (object) $items[0];
        $defaultoldcontext = !empty($first->contextid) ? (int) $first->contextid : $contextid;

        // A pack can carry interactions of a content type this site may not use. Skip those
        // rather than failing the whole import.
        $skipped = [];
        $items = array_values(array_filter($items, function ($item) use (&$skipped) {
            $item = (object) $item;
            if (self::type_is_usable($item->type ?? '')) {
                return true;
            }
            $skipped[] = (int) ($item->id ?? 0);
            return false;
        }));
        if (empty($items)) {
            return [];
        }

        $copied = [];
        $idmap = [];
        $newids = [];
        $contentids = [];
        // As in import_pack_from_draft(): all the interactions, in the book's order, or none.
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($items as $item) {
                $item = (object) $item;
                $olditemcontext = !empty($item->contextid) ? (int) $item->contextid : $defaultoldcontext;
                $oldid = (int) $item->id;
                $item->courseid = $tocourse;
                $item->annotationid = $tocm;
                $item->cmid = $module;
                $item->id = null;
                $item->timecreated = time();
                $item->timemodified = time();
                $item->contextid = $contextid;
                $item->advanced = \mod_interactivevideo\local\outcome_mapping::restrict_to_course(
                    $item->advanced ?? null,
                    (int) $tocourse
                );
                $item->id = $DB->insert_record('flexbook_items', $item);
                $idmap[$oldid] = (int) $item->id;
                $newids[] = (int) $item->id;

                // Copy the item file areas across contexts.
                self::copy_item_files($olditemcontext, $contextid, $oldid, $item->id);

                /* Whether the content bank item has to be copied is decided by where it lives, not by
                   the source course the request named: an item the destination course cannot reach
                   (another course's bank) is copied into it, one it can (its own, or a category or the
                   site above it) is shared. A copy that fails leaves no link to the foreign item. */
                if (
                    $item->type === 'contentbank' && !empty($item->contentid)
                    && !\ivplugin_contentbank\main::content_in_course_scope((int) $item->contentid, (int) $tocourse)
                ) {
                    $foreignid = (int) $item->contentid;
                    self::copy_contentbank_content($item, $tocourse);
                    if ((int) $item->contentid === $foreignid) {
                        $item->contentid = null;
                        $DB->set_field('flexbook_items', 'contentid', null, ['id' => $item->id]);
                    } else if (!empty($item->contentid)) {
                        $contentids[] = (int) $item->contentid;
                    }
                }

                $item->formattedtitle = format_string($item->title);
                $copied[$item->id] = $item;
            }

            self::relink_imported_items($idmap, $skipped, (int) $module, $copied);
            $transaction->allow_commit();
            self::append_to_sequence($tocm, $newids, $afterid);
        } catch (\Throwable $e) {
            self::undo_import($e, $transaction, $newids, $contentids, (int) $contextid, (int) $tocourse);
            throw $e;
        }

        self::invalidate_items_cache($module);

        return array_values($copied);
    }

    /**
     * Point the references between imported interactions at the copies.
     *
     * A reference to an interaction the import dropped has no new id to point at, and remap_annotation_placeholders()
     * leaves an unmapped placeholder verbatim -- which would keep a SOURCE activity's row id, and in this activity that
     * number addresses an unrelated interaction. Mapping the skipped ids to 0 makes those references resolve to
     * nothing instead. A navigation target that is still no page of this activity (an interaction that was not
     * among the imported ones) is emptied, which is the ordinary next or previous page; one that is, because the
     * import goes back into the same book, is kept.
     *
     * The editor goes on with the rows the import answers with, and hands them back to the page's form: they are given
     * the same references, or its next save would put the old ones back.
     *
     * @param array $idmap The id each interaction had => the id of its copy.
     * @param array $skipped The ids of the interactions the import dropped.
     * @param int $module The destination course module id.
     * @param \stdClass[] $copied The copies the import answers with, by id.
     * @return void
     */
    protected static function relink_imported_items(array $idmap, array $skipped, int $module, array $copied): void {
        global $DB;
        $remap = $idmap + array_fill_keys(array_filter($skipped), 0);
        $ownids = array_flip($DB->get_fieldset_select('flexbook_items', 'id', 'cmid = ?', [$module]));
        // Only $idmap is iterated: the zeroes are targets, not rows.
        foreach ($idmap as $newid) {
            $record = $DB->get_record('flexbook_items', ['id' => $newid], '*', MUST_EXIST);
            $record = self::remap_item_placeholders($record, $remap);
            $advanced = json_decode((string) $record->advanced);
            $lost = array_filter(self::NAVIGATION_TARGETS, function ($key) use ($advanced, $ownids) {
                $target = is_object($advanced) ? ($advanced->$key ?? '') : '';
                return is_scalar($target) && preg_match('/^(?:@@ANNOID#)?([0-9]+)$/', (string) $target, $matches)
                    && !isset($ownids[(int) $matches[1]]);
            });
            foreach ($lost as $key) {
                $advanced->$key = '';
            }
            if ($lost) {
                $record->advanced = json_encode($advanced);
            }
            $DB->update_record('flexbook_items', $record);
            foreach (['content', 'advanced', 'text1', 'text2', 'text3', 'char1', 'char2', 'char3'] as $field) {
                $copied[$newid]->$field = $record->$field;
            }
        }
    }

    /**
     * Leave nothing of an import that failed: its rows, their files and the content bank entries it created.
     *
     * @param \Throwable $e What failed; the caller throws it again.
     * @param \moodle_transaction $transaction The transaction of the rows, committed or not.
     * @param int[] $newids The interactions the import stored.
     * @param int[] $contentids The content bank entries it created.
     * @param int $contextid The destination module context id.
     * @param int $courseid The destination course id.
     * @return void
     */
    protected static function undo_import(
        \Throwable $e,
        \moodle_transaction $transaction,
        array $newids,
        array $contentids,
        int $contextid,
        int $courseid
    ): void {
        global $DB;
        // Files are not part of a rollback.
        foreach ($newids as $newid) {
            foreach (self::ITEM_FILEAREAS as $filearea) {
                get_file_storage()->delete_area_files($contextid, 'mod_flexbook', $filearea, $newid);
            }
        }
        if ($transaction->is_disposed()) {
            // Committed: what failed is the order, which takes a lock core forbids inside a transaction.
            $DB->delete_records_list('flexbook_items', 'id', $newids);
        } else {
            try {
                $transaction->rollback($e);
            } catch (\Throwable $rolledback) {
                // The caller throws it, after the content bank is cleaned: the rows must be gone first.
                unset($rolledback);
            }
        }
        self::discard_pack_content($contentids, \context_course::instance($courseid));
        self::invalidate_items_cache(\context::instance_by_id($contextid)->instanceid);
    }

    /**
     * Import items from an uploaded .fbz pack stored in the user draft area.
     *
     * A video page's video comes only through mod_interactivevideo's save guard, decided for every video
     * page of the pack before anything is written ({@see self::stage_pack_videos()}); one refusal refuses
     * the whole pack.
     *
     * @param int $contextid Destination module context id.
     * @param int $instanceid Destination flexbook instance id (annotationid).
     * @param int $module Destination course module id.
     * @param int $courseid Destination course id.
     * @param int $draftitemid User draft item id holding the uploaded .fbz file.
     * @param int $afterid Insert after this existing item id, or 0 to append at the end.
     * @return array{items: array, sequence: string, rejected: int} The rejected count is the number of
     *         pack rows dropped because a value could not be stored (see pack_item_record()).
     * @throws \moodle_exception invalidpack for a file that is not a pack, packtoolarge for one over
     *     {@see self::pack_limits()}, and the save guard's refusal of a video page's video (videonotuploaded,
     *     videonotacknowledged, videoblocked); nothing of the pack is written then.
     */
    public static function import_pack_from_draft($contextid, $instanceid, $module, $courseid, $draftitemid, $afterid = 0) {
        global $DB, $USER, $CFG, $PAGE;
        require_once($CFG->libdir . '/filelib.php');
        $PAGE->set_context(\context::instance_by_id($contextid));
        $usercontextid = \context_user::instance($USER->id)->id;
        $coursecontext = \context_course::instance($courseid);
        $fs = get_file_storage();

        // Locate the uploaded .fbz file in the user draft area.
        $files = $fs->get_area_files($usercontextid, 'user', 'draft', $draftitemid, 'id', false);
        $file = reset($files);
        if (!$file) {
            throw new \moodle_exception('invaliduploadcontent', 'mod_flexbook');
        }

        /* Unpack the archive, once its own directory says it is a size worth unpacking, into a draft area of this
           import's own: two imports into one activity at the same time must not read or delete each other's files. */
        $packer = get_file_packer('application/zip');
        self::require_pack_within_limits($file, $packer);
        $unpackedid = file_get_unused_draft_itemid();
        $file->extract_to_storage($packer, $usercontextid, 'user', 'draft', $unpackedid, '/', $USER->id);

        $jsonfile = $fs->get_file($usercontextid, 'user', 'draft', $unpackedid, '/', 'items.json');
        if (!$jsonfile) {
            self::discard_drafts([$unpackedid]);
            throw new \moodle_exception('invalidpack', 'mod_flexbook');
        }

        $pack = self::decode_pack($jsonfile->get_content());
        if (!is_object($pack) || ($pack->format ?? '') !== 'flexbook' || !isset($pack->items) || !is_array($pack->items)) {
            self::discard_drafts([$unpackedid]);
            throw new \moodle_exception('invalidpack', 'mod_flexbook');
        }

        // Read at run time: a column a later version adds is accepted from a pack without a code change.
        $columns = $DB->get_columns('flexbook_items');
        try {
            [$videodrafts, $heldvideos] = static::stage_pack_videos($pack->items, $columns, (int) $contextid, $unpackedid);
        } catch (\Throwable $e) {
            self::discard_drafts([$unpackedid]);
            throw $e;
        }

        /* One transaction for the rows: an insert the database refuses must not leave earlier rows behind
           that no sequence lists. The sequence write takes a lock, which core forbids inside a
           transaction, so it follows the commit, and undo_import() deletes the rows when it fails. The unpacked
           files are removed whatever happens. */
        $copied = [];
        $newids = [];
        $contentids = [];
        $rejected = 0;
        $sequence = '';
        $transaction = $DB->start_delegated_transaction();
        try {
            $idmap = [];
            $skipped = [];
            foreach ($pack->items as $index => $item) {
                $item = (object) $item;
                // A pack can carry interactions of a content type this site may not use.
                if (!self::type_is_usable($item->type ?? '')) {
                    $skipped[] = (int) ($item->id ?? 0);
                    continue;
                }
                $packfiles = isset($item->files) && is_array($item->files) ? $item->files : [];
                $oldid = (int) ($item->id ?? 0);
                $isvideopage = self::is_pack_video_page($item, $columns);
                $record = self::pack_item_record($item, $columns);
                if ($record === null) {
                    $skipped[] = $oldid;
                    $rejected++;
                    continue;
                }
                $item = $record;
                $item->contextid = $contextid;
                $item->courseid = $courseid;
                $item->cmid = $module;
                $item->annotationid = $instanceid;
                $item->timecreated = time();
                $item->timemodified = time();
                $item->advanced = \mod_interactivevideo\local\outcome_mapping::restrict_to_course(
                    $item->advanced ?? null,
                    (int) $courseid
                );
                // A pack's contentid names an item on the site it came from; the link is rebuilt below
                // from the file the pack carries, or not at all.
                $item->contentid = null;
                $item->id = $DB->insert_record('flexbook_items', $item);
                $idmap[$oldid] = (int) $item->id;
                $newids[] = (int) $item->id;

                foreach ($packfiles as $packfile) {
                    $packfile = (object) $packfile;
                    /* The pack is an uploaded file, so its area names are the uploader's choice. Only the
                       interaction's own areas are written: a log area here would attach the file to
                       whichever learner's answer has this item's id, and the open areas are served
                       without a session. */
                    $source = self::pack_file($packfile, $unpackedid);
                    if ($source === null) {
                        continue;
                    }
                    [$area, $filename, $uploaded] = $source;
                    if ($item->type !== 'contentbank' && !in_array($area, self::ITEM_FILEAREAS, true)) {
                        continue;
                    }
                    if ($isvideopage && $area === 'content') {
                        // The video arrives through the save guard below, never copied from the archive.
                        continue;
                    }
                    if ($item->type === 'contentbank') {
                        /* Into a folder of this interaction's own: two items of one pack may share a file name, and
                           a second rename to the same path in the unpacked files would fail the import. */
                        $uploaded->rename('/' . $item->id . '/', $filename);
                        $contentbank = new \core_contentbank\contentbank();
                        if (!self::may_create_content_from_file($contentbank, $coursecontext, $uploaded)) {
                            continue;
                        }
                        $newcontent = $contentbank->create_content_from_file($coursecontext, $USER->id, $uploaded);
                        if ($newcontent) {
                            $contentids[] = (int) $newcontent->get_id();
                            $item->contentid = $newcontent->get_id();
                            $DB->update_record('flexbook_items', $item);
                        }
                    } else {
                        $fs->create_file_from_storedfile([
                            'contextid' => $contextid,
                            'component' => 'mod_flexbook',
                            'filearea' => $area,
                            'itemid' => $item->id,
                            'filepath' => '/',
                            'filename' => $filename,
                        ], $uploaded);
                    }
                }

                if (isset($videodrafts[$index])) {
                    // Decided before the transaction; decided again here, moved, and what landed verified.
                    \mod_interactivevideo\local\video\save_guard::save_draft(
                        (int) $USER->id,
                        \mod_interactivevideo\local\video\save_guard::course_of_context((int) $contextid),
                        $videodrafts[$index],
                        $heldvideos,
                        \context::instance_by_id($contextid, MUST_EXIST),
                        'mod_flexbook',
                        'content',
                        (int) $item->id,
                        ['maxfiles' => -1, 'maxbytes' => 0],
                        null,
                        0,
                        true
                    );
                }

                $item->formattedtitle = format_string($item->title ?? '');
                $copied[$item->id] = $item;
            }

            self::relink_imported_items($idmap, $skipped, (int) $module, $copied);
            $transaction->allow_commit();
            $sequence = self::append_to_sequence($instanceid, $newids, $afterid);
        } catch (\Throwable $e) {
            self::undo_import($e, $transaction, $newids, $contentids, (int) $contextid, (int) $courseid);
            throw $e;
        } finally {
            self::discard_drafts([$unpackedid]);
            self::discard_drafts($videodrafts);
        }

        self::invalidate_items_cache($module);

        return ['items' => array_values($copied), 'sequence' => $sequence, 'rejected' => $rejected];
    }

    /**
     * Decode a pack's items.json, undoing the escaping only the first version's exports had.
     *
     * Version 1.1 packed what the browser posted, whose every < and > the editor had escaped; later versions store the
     * interactions as they are, where &lt; is the author's own text. Both wrote `version` 1, so an old export is told
     * by what it cannot hold: a < or > that is not escaped. A pack from version 2 on is always read as written.
     *
     * @param string $json The file's content.
     * @return mixed The decoded pack, null when it is not JSON.
     */
    protected static function decode_pack(string $json) {
        $pack = json_decode($json);
        if (is_object($pack) && (int) ($pack->version ?? 1) < self::PACK_VERSION && strpbrk($json, '<>') === false) {
            $pack = json_decode(str_replace(['&lt;', '&gt;'], ['<', '>'], $json));
        }
        return $pack;
    }

    /**
     * Decide the videos a pack's video pages bring, before anything of the pack is written.
     *
     * A video page's video is the file in its content area, and mod_interactivevideo admits one there only
     * through its save guard, as its own forms and util::quick_edit() do. Each video page the import will
     * create ({@see self::is_pack_video_page()}, which the import's loop asks too) has its content files
     * copied from the unpacked archive into a draft area of the importer's, and the guard decides that draft
     * as it decides any other: a file passes when the importer's ready upload in
     * the destination's course vouches for its bytes, or when it is held. Held here is the paste exemption
     * ({@see self::pasteable_video_hashes()}): bytes the importer could already bring by pasting the page they
     * belong to. A draft is made only for a page that carries a file, so the guard always has one to decide.
     *
     * @param array $rows The pack's rows, as decoded.
     * @param array $columns The column objects of flexbook_items, keyed by name.
     * @param int $contextid The destination module context id.
     * @param int $unpackedid The importer's draft area the archive was unpacked into.
     * @return array The draft item id holding each video page's content files, by the page's index in the
     *     pack, and the content hashes the paste exemption accepts (hash => true).
     * @throws \moodle_exception The save guard's refusal of one of them; no draft is left behind then.
     */
    protected static function stage_pack_videos(array $rows, array $columns, int $contextid, int $unpackedid): array {
        global $USER;
        $fs = get_file_storage();
        $usercontextid = \context_user::instance($USER->id)->id;
        $drafts = [];
        try {
            $hashes = [];
            foreach ($rows as $index => $row) {
                $row = (object) $row;
                if (!self::is_pack_video_page($row, $columns)) {
                    continue;
                }
                $packfiles = isset($row->files) && is_array($row->files) ? $row->files : [];
                foreach ($packfiles as $packfile) {
                    $source = self::pack_file($packfile, $unpackedid);
                    if ($source === null || $source[0] !== 'content') {
                        continue;
                    }
                    [, $filename, $uploaded] = $source;
                    if (!isset($drafts[$index])) {
                        $drafts[$index] = file_get_unused_draft_itemid();
                    }
                    $fs->create_file_from_storedfile([
                        'contextid' => $usercontextid,
                        'component' => 'user',
                        'filearea' => 'draft',
                        'itemid' => $drafts[$index],
                        'filepath' => '/',
                        'filename' => $filename,
                    ], $uploaded);
                    $hashes[$uploaded->get_contenthash()] = true;
                }
            }
            $held = self::pasteable_video_hashes(array_keys($hashes));
            $guard = \mod_interactivevideo\local\video\save_guard::class;
            $courseid = $guard::course_of_context($contextid);
            foreach ($drafts as $draftitemid) {
                $guard::require_accepted((int) $USER->id, $courseid, $draftitemid, $held, 0, true);
            }
        } catch (\Throwable $e) {
            self::discard_drafts($drafts);
            throw $e;
        }
        return [$drafts, $held];
    }

    /**
     * Whether a pack row becomes a video page: a usable type, a storable row, and the video page type.
     *
     * The one predicate {@see self::stage_pack_videos()} and the import's loop both ask, so a row whose video is
     * kept out of the archive copy is a row whose video was decided.
     *
     * @param \stdClass $row The pack row, as decoded.
     * @param array $columns The column objects of flexbook_items, keyed by name.
     * @return bool
     */
    protected static function is_pack_video_page(\stdClass $row, array $columns): bool {
        return ($row->type ?? null) === self::VIDEO_PAGE_TYPE
            && self::type_is_usable(self::VIDEO_PAGE_TYPE)
            && self::pack_item_record($row, $columns) !== null;
    }

    /**
     * The most a pack may hold: entries, and bytes once unpacked.
     *
     * An export has no limit of its own and carries one entry per file of every page, long videos included, so the
     * bounds are far above a real book. Media hardly compresses, so a pack that needs more than the fixed floor is
     * itself large: the bytes follow its size, and only a small file that declares a huge content is refused.
     *
     * @param int $packsize The size of the uploaded file.
     * @return int[] The entry limit, then the byte limit.
     */
    protected static function pack_limits(int $packsize): array {
        return [5000, max(500 * 1024 * 1024, 10 * $packsize)];
    }

    /**
     * Refuse a pack whose directory lists more entries, or more uncompressed bytes, than an import may write.
     *
     * The directory is read without unpacking anything, and core's packer refuses an entry longer than the size
     * declared there, so nothing above the limit reaches the file storage.
     *
     * @param \stored_file $file The uploaded pack.
     * @param \file_packer $packer The packer that would unpack it.
     * @return void
     * @throws \moodle_exception invalidpack when the directory cannot be read, packtoolarge over either limit.
     */
    protected static function require_pack_within_limits(\stored_file $file, \file_packer $packer): void {
        [$maxentries, $maxbytes] = static::pack_limits((int) $file->get_filesize());
        $entries = $file->list_files($packer);
        if (!is_array($entries)) {
            // Nothing is known about what unpacking would write, so nothing is unpacked.
            throw new \moodle_exception('invalidpack', 'mod_flexbook');
        }
        $bytes = array_sum(array_map(fn($entry) => (int) ($entry->size ?? 0), $entries));
        if (count($entries) > $maxentries || $bytes > $maxbytes) {
            throw new \moodle_exception('packtoolarge', 'mod_flexbook', '', (object) [
                'files' => $maxentries,
                'size' => display_size($maxbytes),
            ]);
        }
    }

    /**
     * Where one file a pack row lists comes from, and where it goes.
     *
     * The pack is an uploaded file, so every name in it is the uploader's: the area is returned for the caller
     * to check against what it writes, and the filename is cleaned.
     *
     * @param mixed $packfile One entry of a pack row's files.
     * @param int $unpackedid The importer's draft area the archive was unpacked into.
     * @return array|null The area it names, its cleaned filename and the unpacked file; null when the entry
     *     names no file or the archive does not carry it.
     */
    protected static function pack_file($packfile, int $unpackedid): ?array {
        global $USER;
        $packfile = (object) $packfile;
        $area = $packfile->area ?? 'content';
        $filename = clean_param((string) ($packfile->filename ?? ''), PARAM_FILE);
        if ($filename === '') {
            return null;
        }
        $uploaded = get_file_storage()->get_file(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $unpackedid,
            '/',
            (string) ($packfile->formattedfilename ?? '')
        );
        return $uploaded ? [$area, $filename, $uploaded] : null;
    }

    /**
     * Which of these content hashes the importer could already bring by pasting a video page.
     *
     * A hash is accepted when a video page's content area holds it, in the page's own activity (the file's
     * context is the page's course module, and that course module is the flexbook instance the page names), and
     * the importer passes {@see self::require_import_source_access()} for that activity: paste's own rule, so a
     * pack brings no video a paste could not. The instance authorised and the context the file sits in are the
     * same activity: a row whose cmid and annotationid disagree matches nothing. A file stored under a
     * page's item id in another context, the same bytes in a page of another type, and an activity the importer
     * may no longer enter or edit are not the exemption.
     *
     * @param array $hashes Content hashes.
     * @return array The accepted ones, hash => true.
     */
    protected static function pasteable_video_hashes(array $hashes): array {
        global $DB;
        if (!$hashes) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($hashes, SQL_PARAMS_NAMED, 'hash');
        $params += [
            'contextlevel' => CONTEXT_MODULE,
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'dot' => '.',
            'type' => self::VIDEO_PAGE_TYPE,
            'modname' => 'flexbook',
        ];
        $sql = "SELECT f.id, f.contenthash, i.annotationid
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid AND ctx.contextlevel = :contextlevel
                  JOIN {flexbook_items} i ON i.id = f.itemid AND i.cmid = ctx.instanceid
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND cm.instance = i.annotationid
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 WHERE f.component = :component
                   AND f.filearea = :filearea
                   AND f.filename <> :dot
                   AND i.type = :type
                   AND f.contenthash $insql";
        $accepted = [];
        $sources = [];
        $rows = $DB->get_recordset_sql($sql, $params);
        foreach ($rows as $row) {
            if (isset($accepted[$row->contenthash])) {
                continue;
            }
            $instance = (int) $row->annotationid;
            if (!array_key_exists($instance, $sources)) {
                try {
                    self::require_import_source_access($instance);
                    $sources[$instance] = true;
                } catch (\moodle_exception $e) {
                    $sources[$instance] = false;
                }
            }
            if ($sources[$instance]) {
                $accepted[$row->contenthash] = true;
            }
        }
        $rows->close();
        return $accepted;
    }

    /**
     * Delete draft areas of the current user's.
     *
     * @param array $draftitemids The draft item ids.
     * @return void
     */
    protected static function discard_drafts(array $draftitemids): void {
        global $USER;
        $usercontextid = \context_user::instance($USER->id)->id;
        foreach ($draftitemids as $draftitemid) {
            get_file_storage()->delete_area_files($usercontextid, 'user', 'draft', (int) $draftitemid);
        }
    }

    /**
     * Remove the content bank entries a failed pack import created.
     *
     * Called after the import's transaction has ended. An entry whose row survived (the import failed
     * after the commit) goes through its content type; one whose row was rolled back left only its
     * stored file, which is deleted from the content bank file area directly.
     *
     * @param array $contentids Ids of the content bank entries the import created.
     * @param \context $context The course context they were created in.
     * @return void
     */
    protected static function discard_pack_content(array $contentids, \context $context): void {
        global $DB;
        $contentbank = new \core_contentbank\contentbank();
        foreach ($contentids as $contentid) {
            if ($DB->record_exists('contentbank_content', ['id' => $contentid])) {
                $content = $contentbank->get_content_from_id($contentid);
                $content->get_content_type_instance()->delete_content($content);
            } else {
                get_file_storage()->delete_area_files($context->id, 'contentbank', 'public', $contentid);
            }
        }
    }

    /**
     * Whether an integer value fits an int column: within the digits the driver reports for it and a PHP integer.
     *
     * @param int|float|string $value The numeric value.
     * @param int $length The column's max_length (digits) as the driver reports it.
     * @return bool
     */
    protected static function integer_fits($value, int $length): bool {
        return abs(round((float) $value)) < 9.2e18 && self::number_fits($value, $length, 0);
    }

    /**
     * Whether a numeric value fits a column of the given precision once rounded to its scale.
     *
     * @param int|float|string $value The numeric value.
     * @param int $length The column's total digits; 0 or less means the column does not say.
     * @param int $scale The column's digits after the point.
     * @return bool
     */
    protected static function number_fits($value, int $length, int $scale): bool {
        if ($length <= 0) {
            return true;
        }
        return abs(round((float) $value, $scale)) < 10 ** ($length - $scale);
    }

    /**
     * Build the insertable record of one pack row from the columns the installed table has.
     *
     * The pack is an uploaded file, so its keys are the uploader's. A key that is not a column of
     * flexbook_items is dropped (a pack written for a newer version stays importable), and so is
     * `id`; the caller then overwrites every column the server owns. A value the column cannot hold
     * (an array or object for a scalar column, a non-numeric string for a numeric one, a string longer
     * than a char column or a number out of range for its precision) rejects the
     * whole row rather than guessing; null and absent values fall back to the column default.
     *
     * @param \stdClass $item The pack row.
     * @param array $columns The column objects of flexbook_items, keyed by name.
     * @return \stdClass|null The record, or null when a value cannot be stored.
     */
    protected static function pack_item_record(\stdClass $item, array $columns): ?\stdClass {
        $record = new \stdClass();
        foreach ($columns as $name => $column) {
            if ($name === 'id' || !property_exists($item, $name)) {
                continue;
            }
            $value = $item->$name;
            if ($value === null) {
                // Left unset, the default of a NOT NULL column applies; a nullable one stays NULL.
                if (!$column->not_null) {
                    $record->$name = null;
                }
                continue;
            }
            if (!is_scalar($value)) {
                return null;
            }
            switch ($column->meta_type) {
                case 'I':
                    if (is_bool($value) || !is_numeric($value)) {
                        return null;
                    }
                    if (!self::integer_fits($value, (int) $column->max_length)) {
                        return null;
                    }
                    $record->$name = (int) $value;
                    break;
                case 'N':
                case 'F':
                    if (is_bool($value) || !is_numeric($value)) {
                        return null;
                    }
                    $scale = max(0, (int) $column->scale);
                    if (!self::number_fits($value, (int) $column->max_length, $scale)) {
                        return null;
                    }
                    $record->$name = round((float) $value, $scale);
                    break;
                default:
                    if ($column->max_length > 0 && \core_text::strlen((string) $value) > (int) $column->max_length) {
                        return null;
                    }
                    $record->$name = (string) $value;
            }
        }
        return $record;
    }

    /**
     * Whether the current user may add this file to a course's content bank.
     *
     * What create_content_from_file() leaves to its caller: moodle/contentbank:access in the course
     * and the upload capability of the content type that handles the file, the first asked as staff
     * ({@see \mod_flexbook\local\coursestaff::is_staff()}): a pack import is an authoring act. The same check as
     * ivplugin_contentbank's own upload path.
     *
     * @param \core_contentbank\contentbank $cb The content bank.
     * @param \context $context The course context the item would be created in.
     * @param \stored_file $file The file.
     * @return bool
     */
    protected static function may_create_content_from_file(
        \core_contentbank\contentbank $cb,
        \context $context,
        \stored_file $file
    ): bool {
        if (!\mod_flexbook\local\coursestaff::is_staff($context, 'moodle/contentbank:access')) {
            return false;
        }
        $plugin = $cb->get_extension_supporter($cb->get_extension($file->get_filename()), $context);
        if ($plugin === null) {
            return false;
        }
        $classname = '\\contenttype_' . $plugin . '\\contenttype';
        return (new $classname($context))->can_upload();
    }

    /**
     * Package selected items (with their files) into a downloadable .fbz archive.
     *
     * @param string $items JSON encoded array of item records.
     * @param int $cmid Unused; taken from the context.
     * @param int $courseid Unused; taken from the context.
     * @param int $contextid The module context id.
     * @return string The draft file download URL.
     */
    public static function download_items($items, $cmid, $courseid, $contextid) {
        global $USER, $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $fs = get_file_storage();
        $usercontext = \context_user::instance($USER->id);
        $context = \context::instance_by_id($contextid, MUST_EXIST);
        $cm = self::get_context_cm($context);
        $cmid = $cm->id;
        $courseid = (int) $cm->course;
        $coursecontextid = \context_course::instance($courseid)->id;
        $items = json_decode($items);
        if (!is_array($items) || empty($items)) {
            throw new \moodle_exception('selectinteraction', 'mod_interactivevideo');
        }
        // Export the stored interactions of this activity, not what the request describes.
        $items = array_map(function ($item) use ($context) {
            return self::require_item_in_context((int) (((object) $item)->id ?? 0), $context);
        }, $items);

        $items = array_map(function ($item) use ($contextid, $fs, $coursecontextid, $courseid) {
            $item = (object) $item;
            $item->id = (int) ($item->id ?? 0);
            $item->files = [];
            foreach (self::ITEM_FILEAREAS as $area) {
                $areafiles = $fs->get_area_files($contextid, 'mod_flexbook', $area, $item->id, 'id ASC', false);
                foreach ($areafiles as $file) {
                    if ($file->get_filename() === '.') {
                        continue;
                    }
                    $item->files[] = [
                        'filename' => $file->get_filename(),
                        'formattedfilename' => '$$' . $file->get_itemid() . '$$' . $file->get_filename(),
                        'itemid' => $file->get_itemid(),
                        'file' => $file,
                        'area' => $area,
                    ];
                }
            }
            // Content bank files live in the course context. An unlisted item stays out of the package
            // for anyone the content bank would not show it to.
            $contentid = (int) ($item->contentid ?? 0);
            if (
                ($item->type ?? '') === 'contentbank' && $contentid > 0
                && \ivplugin_contentbank\main::can_use_content($contentid, (int) $courseid)
            ) {
                $cbfiles = $fs->get_area_files($coursecontextid, 'contentbank', 'public', $contentid);
                foreach ($cbfiles as $file) {
                    if ($file->get_filename() === '.') {
                        continue;
                    }
                    $item->files[] = [
                        'filename' => $file->get_filename(),
                        'formattedfilename' => '$$' . $file->get_itemid() . '$$' . $file->get_filename(),
                        'itemid' => $file->get_itemid(),
                        'file' => $file,
                        'area' => 'contentbank',
                    ];
                }
            }
            return $item;
        }, $items);

        // Collect the stored_file objects to archive.
        $archivefiles = [];
        foreach ($items as $item) {
            foreach ($item->files as $meta) {
                $archivefiles[] = $meta['file'];
            }
            // Strip the stored_file object out of the JSON metadata.
            $item->files = array_map(function ($meta) {
                unset($meta['file']);
                return $meta;
            }, $item->files);
        }

        $pack = ['format' => 'flexbook', 'version' => self::PACK_VERSION, 'items' => array_values($items)];

        // Write items.json to a draft area.
        $jsondraftid = file_get_unused_draft_itemid();
        $jsoninfo = [
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $jsondraftid,
            'filepath' => '/',
            'filename' => 'items.json',
        ];
        $fs->delete_area_files($usercontext->id, 'user', 'draft', $jsondraftid);
        $fs->create_file_from_string($jsoninfo, json_encode($pack));
        $jsonfile = $fs->get_file($usercontext->id, 'user', 'draft', $jsondraftid, '/', 'items.json');

        // Build the .fbz archive.
        $zipper = new \zip_packer();
        // The name tempnam() reserves is a file of its own, so both it and the archive need removing.
        $tempbase = tempnam($CFG->tempdir, (string) $cmid);
        $tempzip = $tempbase . '.fbz';
        try {
            $archived = [];
            foreach ($archivefiles as $file) {
                $name = clean_param('$$' . $file->get_itemid() . '$$' . $file->get_filename(), PARAM_FILE);
                $archived[$name] = $file;
            }
            $archived['items.json'] = $jsonfile;
            $zipper->archive_to_pathname($archived, $tempzip);

            $zipdraftid = file_get_unused_draft_itemid();
            $zipinfo = [
                'contextid' => $usercontext->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $zipdraftid,
                'filepath' => '/',
                'filename' => $cmid . '.fbz',
            ];
            $fs->delete_area_files($usercontext->id, 'user', 'draft', $zipdraftid);
            $fs->create_file_from_pathname($zipinfo, $tempzip);
        } finally {
            foreach ([$tempzip, $tempbase] as $temppath) {
                if (is_string($temppath) && file_exists($temppath)) {
                    unlink($temppath);
                }
            }
        }

        return \moodle_url::make_draftfile_url($zipdraftid, '/', $cmid . '.fbz')->out(false);
    }

    /**
     * Duplicate a content bank entry into the destination course and update the item's contentid.
     *
     * @param \stdClass $item The newly inserted flexbook item (modified in place).
     * @param int $tocourse The destination course id.
     * @return \stdClass The item with the remapped contentid.
     */
    protected static function copy_contentbank_content($item, $tocourse) {
        global $DB;
        if (empty($item->contentid)) {
            return $item;
        }
        try {
            $record = $DB->get_record('contentbank_content', ['id' => $item->contentid], '*', MUST_EXIST);
            $newcoursecontext = \context_course::instance($tocourse);
            $contentbank = new \core_contentbank\contentbank();
            $content = $contentbank->get_content_from_id($record->id);
            $contenttype = $content->get_content_type_instance();
            $context = \context::instance_by_id($record->contextid, MUST_EXIST);
            // The copy is created in the destination course's bank, which can_copy() never looks at.
            $destinationclass = get_class($contenttype);
            $destination = new $destinationclass($newcoursecontext);
            if (!$contenttype->can_copy($content) || !$destination->can_upload()) {
                return $item;
            }
            $crecord = $content->get_content();
            unset($crecord->id);
            $crecord->contextid = $newcoursecontext->id;
            if ($newcontent = $contenttype->create_content($crecord)) {
                $handler = \core_contentbank\customfield\content_handler::create();
                $handler->instance_form_before_set_data($record);
                $record->id = $newcontent->get_id();
                $handler->instance_form_save($record);

                $fs = get_file_storage();
                $files = $fs->get_area_files(
                    $context->id,
                    'contentbank',
                    'public',
                    $item->contentid,
                    'itemid, filepath, filename',
                    false
                );
                if (!empty($files)) {
                    $newcontent->import_file(reset($files));
                }
                $item->contentid = $newcontent->get_id();
                $DB->update_record('flexbook_items', $item);
                $newcontent->set_contextid($newcoursecontext->id);
            }
        } catch (\moodle_exception $e) {
            // The source content or context no longer exists; keep the original contentid.
            debugging('Flexbook content bank copy failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $item;
    }

    /**
     * Get all interactions in one interactive video module.
     *
     * @param int $cmid The course module ID.
     * @param int $contextid The context ID.
     * @param bool $hascompletion Whether to filter by completion.
     * @return array[] The list of items.
     */
    public static function get_items($cmid, $contextid, $hascompletion = false) {
        global $PAGE;
        // Once the page is printing its context is set and can't change (this runs from other pages too, such as
        // the completion state a course page asks for).
        if ($contextid && $PAGE->state == \moodle_page::STATE_BEFORE_HEADER) {
            $PAGE->set_context(\context::instance_by_id($contextid));
        }
        $items = self::get_cached_items($cmid);
        if ($hascompletion) {
            $items = array_filter($items, function ($item) {
                $item = (array) $item;
                return (int) ($item['hascompletion'] ?? 0) === 1;
            });
        }
        $items = array_map(function ($item) use ($contextid) {
            $item = (array) $item;
            $item['formattedtitle'] = format_string($item['title']);
            if (empty($item['contextid'])) {
                $item['contextid'] = $contextid;
            }
            return $item;
        }, $items);
        return $items;
    }

    /**
     * Whether an interaction is global (not part of the navigation sequence).
     *
     * Global interactions are flagged by a negative stored timestamp (-1),
     * assigned on create for content types declaring allowmultiple: false.
     *
     * @param \stdClass|array $item The interaction record.
     * @return bool
     */
    public static function is_global_item($item): bool {
        $item = (array) $item;
        return isset($item['timestamp']) && (float) $item['timestamp'] < 0;
    }

    /**
     * The flexbook course module of a module context.
     *
     * @param \context $context The context a capability was checked against.
     * @return \stdClass The course module.
     * @throws \moodle_exception If the context is not a flexbook activity.
     */
    public static function get_context_cm($context) {
        if ($context->contextlevel != CONTEXT_MODULE) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        return get_coursemodule_from_id('flexbook', $context->instanceid, 0, false, MUST_EXIST);
    }

    /**
     * Load an interaction, requiring it to belong to the activity of $context.
     *
     * Callers check their capability against a context, so every id they act on has to be tied to
     * that context, or a right in one activity reaches all of them. The tie is the row's annotationid,
     * as in {@see self::resolve_item_context()}: its contextid and cmid columns were written from
     * import payloads before the importers forced them, so they are data, not an authorisation source.
     *
     * @param int $itemid The item ID.
     * @param \context $context The context the capability was checked against.
     * @return \stdClass The item record.
     * @throws \moodle_exception If the item is in another activity.
     */
    public static function require_item_in_context($itemid, $context) {
        global $DB;
        $cm = self::get_context_cm($context);
        $item = $DB->get_record('flexbook_items', ['id' => $itemid]);
        if (!$item || (int) $item->annotationid !== (int) $cm->instance) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'flexbook_items');
        }
        return $item;
    }

    /**
     * Require that a staff clear of one interaction names something of the completion record's activity.
     *
     * Accepted: the interaction exists and belongs to the record's activity; or no such row exists and the
     * record itself names the id in its completed items or its details, the "interaction deleted since keeps
     * its progress" case (ids are unique, so such an id can only have been this activity's). Anything else is
     * refused with the same exception whether the id belongs to another activity or never existed, so the
     * caller learns nothing about interactions elsewhere.
     *
     * @param int $itemid The interaction id the request names.
     * @param \stdClass $record The completion record, with id and cmid.
     * @param \context $context The activity context the capability was checked against.
     * @return void
     * @throws \moodle_exception invalidrecord when the id is neither this activity's interaction nor named by the record.
     */
    public static function require_clearable_item_for_record(int $itemid, \stdClass $record, \context $context): void {
        global $DB;
        $item = $DB->get_record('flexbook_items', ['id' => $itemid]);
        if ($item) {
            self::require_item_in_context($itemid, $context);
            return;
        }
        $row = self::read_from_primary(
            function () use ($DB, $record) {
                return $DB->get_record('flexbook_completion', ['id' => $record->id], 'id, completeditems, completiondetails');
            },
            'flexbook_completion'
        );
        if ($row) {
            $completed = json_decode((string) $row->completeditems);
            if (is_array($completed)) {
                foreach ($completed as $named) {
                    if ((is_int($named) || is_string($named)) && (string) $named === (string) $itemid) {
                        return;
                    }
                }
            }
            $details = json_decode((string) $row->completiondetails);
            if (is_array($details)) {
                foreach ($details as $detail) {
                    $decoded = is_string($detail) ? json_decode($detail) : $detail;
                    if (
                        is_object($decoded) && isset($decoded->id) && (is_int($decoded->id) || is_string($decoded->id))
                            && (string) $decoded->id === (string) $itemid
                    ) {
                        return;
                    }
                }
            }
        }
        throw new \moodle_exception('invalidrecord', 'error', '', 'flexbook_items');
    }

    /**
     * The context of an interaction, from its own record's activity.
     *
     * @param \stdClass $item The item record, with its annotationid.
     * @return \context
     */
    public static function get_item_context($item) {
        return self::resolve_instance_context((int) $item->annotationid)[1];
    }

    /**
     * Load a completion record of the activity of $context.
     *
     * @param int $recordid The completion record ID.
     * @param \context $context The context the capability was checked against.
     * @param int|null $requireuserid When set, the record must belong to this user.
     * @return \stdClass The completion record.
     * @throws \moodle_exception If the record is in another activity or of another user.
     */
    public static function require_completion_in_context($recordid, $context, $requireuserid = null) {
        global $DB;
        $cm = self::get_context_cm($context);
        $record = $DB->get_record('flexbook_completion', ['id' => $recordid], '*', MUST_EXIST);
        // The completion table stores the course module id in its cmid column.
        if ((int) $record->cmid !== (int) $cm->id) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'flexbook_completion');
        }
        if ($requireuserid !== null && (int) $record->userid !== (int) $requireuserid) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo');
        }
        return $record;
    }

    /**
     * Resolve the user a self-service request may act on.
     *
     * Acting for anybody but the current user is a report-level operation, decided by
     * {@see self::require_user_access()}: the capability counted only for who enters the course as
     * staff, and the other user within the caller's groups. Writes pass the default, editreport.
     *
     * @param \context $context The context the request was authorised against.
     * @param int $requesteduserid The user id the client sent.
     * @param string $capability The capability that permits acting on another user.
     * @return int The user id to act on.
     * @throws \moodle_exception If the caller may not act on that user.
     */
    public static function resolve_target_userid($context, $requesteduserid, $capability = 'mod/flexbook:editreport') {
        self::require_user_access((int) $requesteduserid, $context, $capability);
        return (int) $requesteduserid;
    }

    /**
     * Get one interaction by id.
     *
     * @param int $id The item ID.
     * @param int $contextid The context of the activity the item must belong to.
     * @return \stdClass The item record.
     * @throws \moodle_exception invalidrecord when the item is missing or belongs to another activity.
     */
    public static function get_item($id, $contextid) {
        global $PAGE;
        $context = \context::instance_by_id($contextid);
        $PAGE->set_context($context);
        $record = self::require_item_in_context($id, $context);
        $record->formattedtitle = format_string($record->title);
        if (empty($record->contextid)) {
            $record->contextid = $contextid;
        }
        return $record;
    }

    /**
     * Delete an item.
     *
     * @param int $id The item ID.
     * @param int $cmid The course module ID.
     * @param int $contextid The context ID.
     * @return int The deleted item ID.
     */
    public static function delete_item($id, $cmid, $contextid) {
        global $DB;
        $context = \context::instance_by_id($contextid, MUST_EXIST);
        $deleteditem = self::require_item_in_context($id, $context);
        $cmid = self::get_context_cm($context)->id;
        $DB->delete_records('flexbook_items', ['id' => $id]);
        /* From the primary: the rows all go below whatever this says, but the files of a log the
           replica has not seen would stay behind with nothing pointing at them. */
        $logs = self::read_from_primary(
            function () use ($DB, $id) {
                return $DB->get_records('flexbook_log', ['annotationid' => $id]);
            },
            'flexbook_log'
        );
        $fs = get_file_storage();
        // Delete files.
        $fs->delete_area_files($contextid, 'mod_flexbook', 'content', $id);
        $fs->delete_area_files($contextid, 'mod_flexbook', 'public', $id);
        $fs->delete_area_files($contextid, 'mod_flexbook', 'itext1', $id);
        $fs->delete_area_files($contextid, 'mod_flexbook', 'itext2', $id);
        $fs->delete_area_files($contextid, 'mod_flexbook', 'itext3', $id);
        $fs->delete_area_files($contextid, 'mod_flexbook', 'asset', $id);
        // Delete logs files & logs.
        if ($logs) {
            foreach ($logs as $log) {
                foreach (self::LOG_FILEAREAS as $area) {
                    $fs->delete_area_files($contextid, 'mod_flexbook', $area, $log->id);
                }
                // Optional: local_ivpeerwork keeps reviewers' copies of a log's files outside these areas.
                if (class_exists(\local_ivpeerwork\service::class)) {
                    \local_ivpeerwork\service::delete_public_copies($contextid, 'mod_flexbook', (int) $log->id);
                }
            }
            $DB->delete_records('flexbook_log', ['annotationid' => $id]);
        }
        self::invalidate_items_cache($cmid);

        // An interaction that fed outcomes leaves ratings behind that no longer add up.
        $unlinked = array_keys(\mod_interactivevideo\local\outcome_mapping::parse_mapping($deleteditem));
        if ($unlinked) {
            \mod_interactivevideo\local\outcome_mapping::queue_backfill(
                'flexbook',
                (int) $deleteditem->annotationid,
                $unlinked
            );
        }

        return $id;
    }

    /**
     * Create a new interaction instance by routing to the plugin's own creation method.
     *
     * @param string $type The interaction type (plugin name).
     * @param array $data The data for the new instance.
     * @return \stdClass The newly created interaction record.
     */
    public static function create_instance($type, $data) {
        global $DB;
        // The chooser hides unactivated content types, but the type arrives from the browser.
        self::require_usable_type($type);
        $subplugins = self::get_all_activitytypes();
        $plugininfo = array_filter($subplugins, fn($p) => $p['name'] === $type);
        $plugininfo = reset($plugininfo);

        if (!$plugininfo || !class_exists($plugininfo['class'])) {
            throw new \moodle_exception('invalidinteractiontype', 'mod_flexbook', '', $type);
        }

        $class = $plugininfo['class'];
        $plugin = new $class();

        $anchorid = isset($data['anchorid']) ? (int) $data['anchorid'] : 0;
        unset($data['anchorid']);

        // Apply course-level interaction defaults for drag-and-drop / programmatic creation.
        $data = self::merge_dnd_defaults($plugin, $type, $data);

        if (method_exists($plugin, 'create_instance')) {
            $item = $plugin->create_instance($data);
        } else {
            // Fallback for simple plugins: just insert into flexbook_items.
            $data = (object) $data;
            $data->id = $DB->insert_record('flexbook_items', $data);
            $item = self::get_item($data->id, $data->contextid);
        }

        // Handle sequence insertion.
        self::place_new_item((object) (array) $item, $anchorid);

        return $item;
    }

    /**
     * Quick edit a flexbook item
     *
     * @param int $id The item ID.
     * @param string $field The field name.
     * @param string $value The field value.
     * @param int $contextid The context ID.
     * @param int $draftitemid The draft item ID.
     * @param int $olddraftitemid The old draft item ID.
     * @return \stdClass The updated item record.
     * @throws \invalid_parameter_exception When $field is not a column this endpoint may write.
     * @throws \moodle_exception A save guard refusal of the draft (videonotuploaded, videonotacknowledged,
     *     videoblocked, videodraftempty); nothing is written then.
     */
    public static function quick_edit($id, $field, $value, $contextid, $draftitemid = 0, $olddraftitemid = 0) {
        global $DB, $CFG, $USER;

        /* $field names a column, and set_field() interpolates a column name into the statement
           rather than binding it, so it has to be checked before it gets there. The check is here
           rather than in the caller because this is the only chokepoint every caller passes through.

           The allowlist is what stops the injection. The schema lookup beside it guards the other
           direction: if a rename ever leaves a stale entry in the constant, this reports it as a bad
           field rather than letting set_field fail with a driver error nobody can read. */
        $columns = $DB->get_columns('flexbook_items');
        if (!in_array($field, self::ITEM_QUICK_EDIT_COLUMNS, true) || !isset($columns[$field])) {
            throw new \invalid_parameter_exception(
                'Not a writable interaction field: ' . clean_param($field, PARAM_ALPHANUMEXT)
            );
        }

        /* The item is tied to the context here, not only by the caller: a reusable API that wrote what its caller
           had authorised against a different activity would let a right in one activity reach all of them. */
        $item = self::require_item_in_context($id, \context::instance_by_id($contextid, MUST_EXIST));

        // Locked in the editor UI as well; this is what actually refuses the write.
        self::require_usable_type($item->type);
        $draftitemid = (int) $draftitemid;
        if ($field == 'content' && $draftitemid > 0) {
            require_once($CFG->libdir . '/filelib.php');
            $context = \context::instance_by_id($contextid, MUST_EXIST);

            /* The interactivevideo type keeps its video in this area, so the draft replaces it only through the
               save guard mod_interactivevideo applies to every other door of that area (its fbform, its create):
               every file must be the area's own or a file its upload vouched for. An empty draft is always
               refused: the item form names one on every open, so mod_interactivevideo's fbform refuses it only
               when the content points at it, but a quick edit names a draft only to bring files, and moving an
               empty one would only empty the area. The guard decides before it moves, and nothing is deleted
               first, so a refusal leaves the files and the row as they were. The draft is the posted id only:
               no request parameter outside the declared ones decides it. */
            $courseid = \mod_interactivevideo\local\video\save_guard::course_of_context($context->id);
            $held = \mod_interactivevideo\local\video\save_guard::held_hashes($context, 'mod_flexbook', 'content', (int) $id);
            $postvalue = \mod_interactivevideo\local\video\save_guard::save_draft(
                (int) $USER->id,
                $courseid,
                $draftitemid,
                $held,
                $context,
                'mod_flexbook',
                'content',
                (int) $id,
                [
                    'maxfiles' => -1,
                    'maxbytes' => 0,
                    'trusttext' => true,
                    'noclean' => true,
                    'context' => $context,
                ],
                $value,
                0,
                true
            );

            // Remove orphaned files.
            self::file_remove_editor_orphaned_files($draftitemid, $value);
            if ($olddraftitemid) {
                self::file_remove_editor_orphaned_files($olddraftitemid, $value);
            }
            $value = $postvalue;
        }
        $DB->set_field('flexbook_items', $field, $value, ['id' => $id]);
        $item = self::get_item($id, $contextid);
        self::invalidate_items_cache($item->cmid);
        return $item;
    }

    /**
     * Remove orphaned files.
     *
     * @param int $draftid
     * @param string $text
     * @return void
     */
    public static function file_remove_editor_orphaned_files($draftid, $text) {
        global $CFG, $USER;
        if (!$draftid) {
            return;
        }
        // Find those draft files included in the text, and generate their hashes.
        $context = \context_user::instance($USER->id);
        $baseurl = $CFG->wwwroot . '/draftfile.php/' . $context->id . '/user/draft/' . $draftid . '/';
        $pattern = "/" . preg_quote($baseurl, '/') . "(.+?)[\?\"'<>\s:\\\\]/";
        preg_match_all($pattern, $text, $matches);
        $usedfilehashes = [];
        foreach ($matches[1] as $matchedfilename) {
            $matchedfilename = urldecode($matchedfilename);
            $usedfilehashes[] = \file_storage::get_pathname_hash(
                $context->id,
                'user',
                'draft',
                $draftid,
                '/',
                $matchedfilename
            );
        }

        // Now, compare the hashes of all draft files, and remove those which don't match used files.
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'user', 'draft', $draftid, 'id', false);
        foreach ($files as $file) {
            $tmphash = $file->get_pathnamehash();
            if (!in_array($tmphash, $usedfilehashes)) {
                $file->delete();
            }
        }
    }

    /**
     * Get progress data per user.
     *
     * Both branches return the same two-element shape, which the session branch did not: view.php
     * destructures the result, so a guest or an editor in preview mode was destructuring an
     * associative array and getting nulls plus two debugging warnings.
     *
     * @param int $cmid The course module ID.
     * @param int $userid The user ID.
     * @param int $courseid The course ID.
     * @param bool $preview Whether it's a preview mode.
     * @return array The progress record (or session array) and whether it was created just now.
     */
    public static function get_progress($cmid, $userid, $courseid = null, $preview = false) {
        global $DB;
        if ($userid == 1 || $preview || isguestuser()) {
            $cache = \cache::make('mod_flexbook', 'fb_progress');
            $progress = $cache->get($cmid);
            $new = false;
            if (!$progress) {
                $progress = [
                    'cmid' => $cmid,
                    'completeditems' => '',
                    'xp' => 0,
                    'completionid' => 0,
                    'completionpercentage' => 0,
                    'userid' => $userid,
                    'completiondetails' => '',
                ];
                $cache->set($cmid, $progress);
                $new = true;
            }
            return [$progress, $new];
        }

        /* From the primary: the player resumes from this row and the next save merges into what it
           shows, so a copy from before the learner's last save would hand back work already done as
           undone. */
        $record = self::read_progress_from_primary($cmid, $userid);
        if ($record) {
            return [$record, false];
        }

        /* Nothing stored yet, so this read may have to create the row — and two first-time requests
           for the same learner arriving together would otherwise insert two, which every later read
           resolves arbitrarily. The create goes under the lock; lockheld is passed because we hold
           it and the configured lock factory may not be reentrant. */
        $lock = self::get_completion_lock($cmid, $userid);
        try {
            if ($lock) {
                $record = self::get_or_create_progress($cmid, $userid, (int) $courseid, true);
                return [$record, true];
            }
            /* Contended, which means a writer is mid-flight. Serve what is stored and create
               nothing: this is a read, and the two ways it could insist on a row are both worse than
               not having one. Inserting without the lock mints exactly the duplicate the lock exists
               to prevent, precisely when a second request is likely to be inserting too; asking for
               the lock again queues for the key that just refused us, so a contended first read
               blocks for twice the timeout with a worker pinned throughout.

               The learner gets a record with no id, which says there is nothing to attach to yet —
               the first save_progress() creates the row under the lock, properly. */
            $record = self::read_progress_from_primary($cmid, $userid);
            if (!$record) {
                $record = self::transient_progress($cmid, $userid, (int) $courseid);
            }
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
        return [$record, true];
    }

    /**
     * Save the progress of an flexbook for a user.
     *
     * @param int $cmid The ID of the course module.
     * @param int $userid The ID of the user.
     * @param string $completeditems JSON encoded snapshot of completed items. Used only by the
     *                               guest/preview session path; the stored list is merged per item.
     * @param string $completiondetails JSON encoded string of completion details.
     * @param bool $markdone Whether to mark the item as done.
     * @param string $type The type of the interaction.
     * @param string $details Additional details (optional).
     * @param int $completed Whether the activity is completed. Only a fallback: completeness is
     *                       derived from the recomputed percentage when the activity sets a threshold.
     * @param float $percentage The client's completion percentage. Ignored for storage; the
     *                          percentage is recomputed server-side. Kept for the session path.
     * @param float $grade Ignored. The grade is derived server-side from the stored XP and the
     *                     activity's own grade item; the parameter remains so callers keep working.
     * @param int $gradeiteminstance Ignored. The grade item is resolved from the activity instance.
     * @param int $xp The experience points earned. Used only by the session path; the stored XP is
     *                recomputed from the per-interaction details.
     * @param bool $updatestate Whether to update the completion state (optional, default is true).
     * @param int $courseid Ignored for storage. The course is resolved from the course module.
     * @return \stdClass The updated progress record.
     * @throws \invalid_parameter_exception When the completion details name no gradable interaction.
     * @throws \moodle_exception When the interaction's content type is server-graded, when an un-mark withdraws
     *      a completion the learner may not withdraw (nopermission), or when the learner's completion lock
     *      cannot be acquired.
     */
    public static function save_progress(
        $cmid,
        $userid,
        $completeditems,
        $completiondetails,
        $markdone,
        $type,
        $details = '',
        $completed = 0,
        $percentage = 0,
        $grade = 0,
        $gradeiteminstance = 0,
        $xp = 0,
        $updatestate = true,
        $courseid = 0
    ) {
        $completion = self::clean_posted_completion_detail(json_decode((string) $completiondetails), time() * 1000);
        $completionid = $completion !== null ? $completion->id : null;
        $completeditems = json_encode(array_values(self::decode_json_list($completeditems)));

        /* If guess user, save progress in the session; otherwise in the database. The un-mark rule below does not
           reach this branch: a guest's progress is a copy in their own session cache, which records no completion,
           grade or log row a withdrawal could take away, and which the session drops when it ends. */
        if ($userid == 1 || isguestuser()) {
            $cache = \cache::make('mod_flexbook', 'fb_progress');
            // First get the progress from the cache.
            $progress = [
                'cmid' => $cmid,
                'completeditems' => $completeditems,
                'completed' => $completed,
                'completionpercentage' => $percentage,
                'xp' => $xp,
                'userid' => $userid,
                'completionid' => 0,
                'completiondetails' => '[]',
            ];
            $currentprogress = $cache->get($cmid);
            if ($currentprogress && $completionid !== null) {
                $cdetails = self::decode_json_list($currentprogress['completiondetails'] ?? '[]');
                // Remove the detail item with the same id.
                $cdetails = array_filter($cdetails, function ($item) use ($completionid) {
                    $item = json_decode($item);
                    return !is_object($item) || !isset($item->id) || $item->id != $completionid;
                });
                if ($markdone) {
                    $cdetails[] = json_encode($completion);
                }
                $progress['completiondetails'] = json_encode(array_values($cdetails));
            }
            $cache->set($cmid, $progress);
            return $progress;
        }

        if ($completion === null) {
            throw new \invalid_parameter_exception('completiondetails must be an object with a positive integer id');
        }
        $completion->hasDetails = !empty($completion->hasDetails);

        // Everything the write depends on comes from the course module, not from the request.
        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, MUST_EXIST);

        $toggledid = (string) (int) $completion->id;
        $completioninputs = self::require_gradable_item($cmid, $toggledid);

        /* A server-graded type's grader records its completions through record_graded_completion().
           From the browser, a mark-done would award XP the server never judged and an un-mark would
           discard a grade it did, so neither is accepted; nor is a save for a type with no handler,
           which nothing can vouch is not a grading one switched off. Unlike mod_interactivevideo's,
           the completion items here keep disabled types, so this is the only guard. The type comes
           from the stored row; the posted annotationtype only labels the log row. */
        $storedtype = (string) $completioninputs['types'][$toggledid];
        self::require_client_writable_type($storedtype);

        /* An un-mark of a completed interaction withdraws the completion, so it follows the learner's own clear.
           A grader's withdrawal goes through record_graded_completion(), which does not come here. Refused, the
           save writes nothing; accepted, it leaves the dated tombstone commit_item_completion() writes. */
        if (!$markdone) {
            self::require_unmark_allowed($cm, (int) $toggledid, (int) $userid);
        }

        /* Never trust the XP the client attached to the interaction: clamp it to what the interaction
           is configured to be worth. A detail without one is left alone, because sum_completed_xp()
           credits such a detail the configured worth, as it does a legacy one. */
        if (isset($completion->xp)) {
            $completion = self::clamp_completion_detail($completion, $completioninputs['items'][$toggledid]);
        }

        return self::commit_item_completion(
            $cmid,
            $userid,
            $completion,
            (bool) $markdone,
            (string) $type,
            (string) $details,
            (bool) $completed,
            (bool) $updatestate,
            $completioninputs,
            $cm,
            // A type that owns its log rows writes them through its own services; the browser's save of
            // its completion neither creates, overwrites nor deletes them. The stored type decides.
            !self::is_log_owned_type($storedtype),
            // An un-mark posted with details withdraws the completion only; the posted flag never deletes log rows.
            false
        );
    }

    /**
     * A JSON list column decoded, or an empty list when it does not hold one.
     *
     * @param mixed $value The stored or posted JSON.
     * @return array
     */
    private static function decode_json_list($value): array {
        $decoded = json_decode((string) $value);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The completion detail a browser posted, reduced to what a save may store.
     *
     * The id names the interaction and must be a positive integer, an integer or a string of digits as the player
     * sends it; it is stored as an integer, the form a clear's tombstone and a grader's detail carry. A numeric
     * timecompleted (milliseconds) is kept but never later than now, and any other one is dropped, never replaced:
     * the merge of a learner's duplicate rows lets a live detail beat a clear only on a timecompleted later than
     * the clear's ({@see completion_reconciler::merge_rows()}), so a time in the future would outlive every clear.
     * deleted and timedeleted go: the tombstone of an un-mark is the server's to write. So do the marks of a teacher's
     * XP, which only override_completion_xp() gives. A reportView that is not text goes too: every reader of the
     * report treats it as a string.
     *
     * @param mixed $detail The decoded posted detail.
     * @param int $nowms The current time in milliseconds.
     * @return \stdClass|null The detail to store, or null when it is not an object with a positive integer id.
     */
    private static function clean_posted_completion_detail($detail, int $nowms): ?\stdClass {
        if (!is_object($detail) || !isset($detail->id)) {
            return null;
        }
        $id = $detail->id;
        if (is_string($id) && preg_match('/^[1-9][0-9]*$/', $id)) {
            $id = (int) $id;
        }
        if (!is_int($id) || $id <= 0) {
            return null;
        }
        $detail->id = $id;

        if (property_exists($detail, 'timecompleted')) {
            if (!is_numeric($detail->timecompleted)) {
                unset($detail->timecompleted);
            } else if ((float) $detail->timecompleted > $nowms) {
                $detail->timecompleted = $nowms;
            }
        }
        unset($detail->deleted, $detail->timedeleted);
        unset($detail->xpOverridden, $detail->overriddenXp, $detail->overriddenPercent);
        if (isset($detail->reportView) && !is_string($detail->reportView)) {
            unset($detail->reportView);
        }
        return $detail;
    }

    /**
     * The completion inputs of an activity, once an interaction is known to be one of its gradable ones.
     *
     * Without this check the client can invent ids, inflating completeditems, the percentage and the XP;
     * record_graded_completion() relies on it to refuse an interaction of another activity.
     *
     * @param int $cmid The course module id.
     * @param string $itemid The interaction id, as a string of its integer value.
     * @return array What get_completion_inputs() returns, with the interaction among its items.
     * @throws \invalid_parameter_exception When the interaction is not a gradable one of this activity.
     */
    private static function require_gradable_item($cmid, string $itemid): array {
        $completioninputs = self::get_completion_inputs($cmid);
        if (!isset($completioninputs['items'][$itemid])) {
            /* Before refusing, ask the database. This list is served from a cache that content types
               in other plugins can leave behind — several create interactions from their own forms
               without invalidating — and refusing on a stale copy would tell a learner their answer
               to a newly added interaction is not a real one. The cost falls on the rejection, which
               is the rare case, not on the save. */
            self::invalidate_items_cache($cmid);
            $completioninputs = self::get_completion_inputs($cmid);
            if (!isset($completioninputs['items'][$itemid])) {
                throw new \invalid_parameter_exception('unknown or non-gradable interaction id');
            }
        }
        return $completioninputs;
    }

    /**
     * Whether a learner's stored progress meets the activity's completion rule, as the stored percentage counts it.
     *
     * With a threshold the stored percentage decides. Without one, the caller's answer decides when it has one,
     * and otherwise every reachable interaction must be completed, which an activity with none never is.
     * Public so the reconciler's merge of duplicate rows judges a merged row by the same rule.
     *
     * @param array $completioninputs What get_completion_inputs() returned.
     * @param int $percentage The stored percentage, from calculate_completion_percentage().
     * @param array $completeditems The completed interaction ids.
     * @param bool|null $completed Without a threshold, the caller's answer, or null to derive it.
     * @return bool
     */
    public static function meets_completion_rule(
        array $completioninputs,
        int $percentage,
        array $completeditems,
        ?bool $completed = null
    ): bool {
        if ($completioninputs['threshold'] > 0) {
            return $percentage >= $completioninputs['threshold'];
        }
        if ($completed !== null) {
            return $completed;
        }
        return !empty($completioninputs['reachable'])
            && !array_diff($completioninputs['reachable'], array_map('strval', $completeditems));
    }

    /**
     * Bound a completion detail's XP to the interaction's maximum, and keep its percent and report view in step.
     *
     * The same rule as mod_interactivevideo's for a scored interaction: the report view embeds the XP as
     * display text, so a clamped value is patched into it.
     *
     * @param \stdClass $detail The completion detail.
     * @param float $max The XP the interaction is configured to be worth.
     * @param float|null $xp The XP the detail gets, bounded as well; null keeps the one it carries.
     * @return \stdClass The constrained detail.
     */
    private static function clamp_completion_detail(\stdClass $detail, float $max, ?float $xp = null): \stdClass {
        $originalxp = isset($detail->xp) ? (float) $detail->xp : 0.0;
        $detail->xp = min(max($xp ?? $originalxp, 0.0), $max);
        $detail->percent = $max > 0 ? ($detail->xp / $max) : 0;
        if ($detail->xp !== $originalxp && isset($detail->reportView)) {
            $detail->reportView = \mod_interactivevideo\report_helper::patch_report_view_xp($detail->reportView, $detail->xp);
        }
        return $detail;
    }

    /**
     * Write one interaction's completion for a user: the part save_progress() and record_graded_completion() share.
     *
     * Everything from the completion lock on: the merge into the learner's row, the log row, then the
     * grade, the outcomes and the activity completion state. The detail has already been constrained by
     * the caller; nothing here reads the request.
     *
     * @param int $cmid The course module id.
     * @param int $userid The user whose completion is written.
     * @param \stdClass $completion The constrained completion detail; its id names the interaction.
     * @param bool $markdone True to mark the interaction done, false to un-mark it, which leaves the dated
     *      tombstone delete_completion_data() writes as the interaction's detail.
     * @param string $type What the log row's char1 records.
     * @param string $details What the log row's text1 holds.
     * @param bool|null $completed Whether the activity counts as complete when it sets no threshold, or
     *      null to derive it from every reachable interaction being completed.
     * @param bool $updatestate Whether to update core's activity completion state.
     * @param array $completioninputs What require_gradable_item() returned for the interaction.
     * @param \stdClass $cm The activity's course module.
     * @param bool $writelog Whether the learner's log row for the interaction is written or deleted; false for
     *      a browser save of a type that owns its log rows (see is_log_owned_type()).
     * @param bool $deletelog Whether an un-mark that carries details deletes the learner's log rows for the
     *      interaction; false for the learner's own un-mark from the browser, which only withdraws the
     *      completion. Log rows leave through the own clear, a teacher's clear or a grader's withdrawal.
     * @param bool $replace Whether the new detail also replaces the XP a teacher gave the interaction; true for a
     *      grader's "last attempt counts" only.
     * @return \stdClass The updated progress record.
     * @throws \moodle_exception When the completion lock cannot be acquired.
     */
    private static function commit_item_completion(
        $cmid,
        $userid,
        \stdClass $completion,
        bool $markdone,
        string $type,
        string $details,
        ?bool $completed,
        bool $updatestate,
        array $completioninputs,
        \stdClass $cm,
        bool $writelog = true,
        bool $deletelog = true,
        bool $replace = false
    ): \stdClass {
        global $DB, $CFG;

        $courseid = (int) $cm->course;
        $completionitems = $completioninputs['items'];
        $toggledid = (string) (int) $completion->id;
        $completionid = $completion->id;

        $lock = self::get_completion_lock($cmid, $userid);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'mod_flexbook');
        }

        try {
            // We already hold the lock, so the create path must not try to take it again — the
            // configured lock factory may not be reentrant. The row merged and written back below is
            // read from the primary there, before the transaction opens.
            $record = self::get_or_create_progress($cmid, $userid, $courseid, true);

            // Keep the completion update and the log writes atomic so the two tables can never
            // diverge because of a partial failure.
            $transaction = $DB->start_delegated_transaction();

            /* Merge completeditems server-side instead of overwriting with the client's full
               snapshot. Overlapping or stale requests would otherwise drop previously-completed
               items from the completion while their flexbook_log rows survive, leaving log entries
               with no matching completion. */
            $storeditems = self::decode_json_list($record->completeditems);
            $storeditems = array_values(array_filter($storeditems, function ($itemid) use ($toggledid) {
                return (string) $itemid !== $toggledid;
            }));
            if ($markdone) {
                $storeditems[] = $toggledid;
            }
            $record->completeditems = json_encode($storeditems);

            // Remove the detail item with the same id. A stored entry that no longer decodes is
            // dropped rather than allowed to abort the save.
            $itemmax = (float) $completionitems[$toggledid];
            $overriddenxp = null;
            $keptshare = null;
            $cdetails = array_filter(
                self::decode_json_list($record->completiondetails),
                function ($item) use ($toggledid, $itemmax, &$overriddenxp, &$keptshare) {
                    $item = json_decode($item);
                    if (!is_object($item) || !isset($item->id)) {
                        return false;
                    }
                    if ((string) (int) $item->id === $toggledid) {
                        $overriddenxp = self::xp_set_by_teacher($item, $itemmax) ?? $overriddenxp;
                        $keptshare = self::share_of_worth($item) ?? $keptshare;
                        return false;
                    }
                    return true;
                }
            );
            if ($markdone) {
                /* The teacher's XP stands whatever the save carries, higher or lower, and after the learner withdrew
                   the interaction and did it again. Only a grader's replacing write or the teacher changes it. The
                   detail gets the XP that counts, so the report's cell and the total say the same. */
                if (!$replace && $overriddenxp !== null) {
                    $keptxp = self::teachers_xp_today($overriddenxp, $keptshare, $itemmax);
                    $completion = self::clamp_completion_detail($completion, $itemmax, $keptxp);
                    $completion->xpOverridden = true;
                }
                $cdetails[] = json_encode($completion);
            } else {
                /* The shape delete_completion_data() writes, so a merge of duplicate rows keeps the un-mark unless
                   another row completed the interaction after it ({@see completion_reconciler::merge_rows()}). */
                $tombstone = [
                    'id' => (int) $completion->id,
                    'deleted' => true,
                    'timedeleted' => time() * 1000,
                ];
                /* It keeps the teacher's XP for the next completion. Not when a grader withdraws a scored interaction:
                   a failed retake ends that XP as a passing one that replaces the result does. */
                $ownunmark = !$deletelog;
                if (
                    $overriddenxp !== null
                    && ($ownunmark || in_array($completioninputs['tracking'][$toggledid], ['manual', 'view'], true))
                ) {
                    $tombstone['overriddenXp'] = $overriddenxp;
                    $tombstone['overriddenPercent'] = $keptshare;
                }
                $cdetails[] = json_encode($tombstone);
            }
            $cdetails = array_values($cdetails);
            $record->completiondetails = json_encode($cdetails);

            /* Recompute xp and completionpercentage from the server-authoritative state so they stay
               consistent with completeditems even when a stale or concurrent request sent mismatched
               values. */
            $decodeddetails = array_map(function ($entry) {
                return json_decode($entry);
            }, $cdetails);
            $record->xp = self::sum_completed_xp($decodeddetails, $storeditems, $completionitems);

            $record->completionpercentage = self::calculate_completion_percentage(
                $storeditems,
                $completionitems,
                $record->completionpercentage,
                $completioninputs['reachable']
            );

            /* Derive completeness from the server state rather than the client's snapshot flag, and
               preserve the original completion instant once it has been reached: reports depend
               on it. */
            $iscomplete = self::meets_completion_rule(
                $completioninputs,
                (int) $record->completionpercentage,
                $storeditems,
                $completed
            );
            if ($iscomplete) {
                if (empty($record->timecompleted)) {
                    $record->timecompleted = time();
                }
            } else {
                $record->timecompleted = 0;
            }
            $record->courseid = $courseid;

            self::write_owned_completion_fields($record, [
                'completeditems',
                'completiondetails',
                'xp',
                'completionpercentage',
                'timecompleted',
                'courseid',
            ]);

            // Add/delete details to flexbook_log table. No query without details.
            if ($writelog && $completion->hasDetails && ($markdone || $deletelog)) {
                if (!$markdone) {
                    $DB->delete_records_select('flexbook_log', "annotationid = :annotationid AND userid = :userid", [
                        'annotationid' => $completion->id,
                        'userid' => $userid,
                    ]);
                } else {
                    $logcontextid = \context_module::instance($cm->id)->id;
                    // Check if the log already exists. Inside the transaction, so on the primary.
                    $existing = self::newest_log(
                        'annotationid = :annotationid AND userid = :userid AND completionid = :completionid',
                        ['annotationid' => $completion->id, 'userid' => $userid, 'completionid' => $record->id]
                    );
                    if (!$existing) {
                        /* A log made before the completion, such as one holding a recording from H5P
                           content: use it, so there is one log for the interaction. Scoped to this
                           activity and learner like every other log read here. */
                        $existing = self::newest_log(
                            'annotationid = :annotationid AND userid = :userid AND cmid = :cmid AND completionid IS NULL',
                            ['annotationid' => $completion->id, 'userid' => $userid, 'cmid' => $cm->id]
                        );
                    }
                    if (!$existing) {
                        $log = new \stdClass();
                        $log->userid = $userid;
                        $log->cmid = $cmid;
                        $log->char1 = $type;
                        $log->annotationid = $completion->id;
                        $log->timecreated = time();
                        $log->text1 = $details;
                        $log->timemodified = time();
                        $log->completionid = $record->id;  // Store the completion id.
                        $log->id = $DB->insert_record('flexbook_log', $log);
                        // Files of the log, such as a recording, are kept as @@PLUGINFILE@@.
                        $encoded = \mod_interactivevideo\local\recording_store::encode_urls(
                            $details,
                            $logcontextid,
                            'mod_flexbook',
                            $log->id
                        );
                        if ($encoded !== $details) {
                            $DB->set_field('flexbook_log', 'text1', $encoded, ['id' => $log->id]);
                        }
                    } else {
                        // Files of the log, such as a recording, are kept as @@PLUGINFILE@@.
                        $existing->text1 = \mod_interactivevideo\local\recording_store::encode_urls(
                            $details,
                            $logcontextid,
                            'mod_flexbook',
                            $existing->id
                        );
                        $existing->timemodified = time();
                        $existing->completionid = $record->id;  // Store the completion id.
                        $DB->update_record('flexbook_log', $existing);
                    }
                }
            }

            $transaction->allow_commit();
        } catch (\Throwable $e) {
            /* Roll back before the lock is released, otherwise a lock whose release is itself a
               database write has that release undone by the rollback while the factory already
               forgot about it, leaking the lock until it expires. */
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }

        /* The grade, the outcomes and activity completion are deliberately outside the completion lock: they can take
           seconds on a large course, and holding it across them would push concurrent savers into a lock timeout.
           They follow from the row as it is stored by then, read again under the learner's results lock, never from
           $record: a save, a teacher's override or a deletion can have committed since the release above.

           A markdone can only move a rule towards complete, so update_state may take its early exit. The percentage
           counts stored items against a denominator the save does not touch, reachend reads a column this path never
           clears, and the content types' presence rules (local_ivquiz's completeexitquiz among them) look for a
           detail entry that the save replaces rather than removes. Un-marking can regress and says so. A grade drop
           is re-derived by core from grade_update() itself. */
        require_once($CFG->libdir . '/completionlib.php');
        $cminfo = get_fast_modinfo($courseid)->get_cm($cmid);
        $updatestate = $updatestate && (int) $cminfo->completion === COMPLETION_TRACKING_AUTOMATIC;
        $graded = learner_results::derive(
            $cminfo,
            (int) $userid,
            (float) array_sum($completionitems),
            $updatestate ? ($markdone ? COMPLETION_COMPLETE : COMPLETION_UNKNOWN) : null
        )->graded;
        if ($graded) {
            $record->grade = $graded['grade'];
            $record->gradeiteminstance = $cm->instance;
            $record->gradeitem = $graded['gradeitem'];
        }

        // The screens showing these outcomes were rendered before this attempt, so hand
        // back the fresh standing for them to redraw with.
        $record->outcomes = \mod_interactivevideo\local\outcome_mapping::screen_rows(
            'flexbook',
            (int) $cm->instance,
            (int) $userid,
            \context_module::instance((int) $cm->id)
        );

        if ($updatestate) {
            // For the learner named, who is not whoever is logged in when a teacher saves on their behalf.
            $completioninfo = new \completion_info(get_course($courseid));
            $record->overallcomplete = $completioninfo->internal_get_state($cminfo, $userid, null);
        }

        // The stored row's type, not the posted one: a forged label must not resync another item's score.
        $storedtype = (string) ($completioninputs['types'][$toggledid] ?? '');
        if ($storedtype === 'peerwork' && $completionid && class_exists(\local_ivpeerwork\score::class)) {
            \local_ivpeerwork\score::sync('flexbook', (int) $userid, (int) $completionid);
        }

        return $record;
    }

    /**
     * Record a completion a server-graded content type has judged: the trusted twin of save_progress().
     *
     * Overrides the parent's, whose body writes mod_interactivevideo's tables; keyed, as save_progress()
     * here is, by course module id. PHP only, never a web service: the caller is the content type's own
     * grader, which has checked the learner may answer and has scored the answer itself, so the detail is
     * taken as given apart from its id and its XP. What is still checked here is what the caller cannot
     * be trusted to have got right: the interaction must be a gradable one of this activity and of a
     * server-graded type, and its XP is clamped to what the interaction is worth, the percent recomputed
     * from it and the report view patched to match. From there it is save_progress()'s own write, through
     * the same function. See docs/server-graded-items.md.
     *
     * @param int $cmid The flexbook course module id.
     * @param int $userid The learner whose completion this is; never a guest.
     * @param int $itemid The interaction id.
     * @param array $detail The completion detail: xp, and any of reportView, duration, timecompleted
     *      and the type's own keys. id and hasDetails are set here; a missing xp counts as 0.
     * @param string $logdetails What the learner's log row for the interaction holds (its text1).
     * @param bool $markdone True to record the completion, false to withdraw it with its log row; a withdrawal leaves
     *      the dated tombstone delete_completion_data() writes as the interaction's detail.
     * @param bool $replace Whether the result also replaces the XP a teacher gave the interaction in the report,
     *      which stands otherwise. A type whose last attempt counts passes true always. The learner's own earlier
     *      score needs no flag: every write here replaces it, with no floor, so a lower retake lowers it.
     * @return \stdClass The updated progress record, as save_progress() returns it.
     * @throws \coding_exception For a guest, or for an interaction whose content type is not server-graded.
     * @throws \invalid_parameter_exception When the interaction is not a gradable one of this activity.
     * @throws \moodle_exception When the completion lock cannot be acquired.
     */
    public static function record_graded_completion(
        int $cmid,
        int $userid,
        int $itemid,
        array $detail,
        string $logdetails,
        bool $markdone = true,
        bool $replace = false
    ): \stdClass {
        if ($userid <= 1 || isguestuser($userid)) {
            throw new \coding_exception('record_graded_completion() records a real user\'s completion');
        }

        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, MUST_EXIST);
        $toggledid = (string) $itemid;
        $completioninputs = self::require_gradable_item($cmid, $toggledid);
        $type = $completioninputs['types'][$toggledid];
        if (!self::is_server_graded_type($type)) {
            throw new \coding_exception("Interaction {$itemid} is not of a server-graded content type");
        }

        $completion = (object) $detail;
        $completion->id = $itemid;
        // Always true, so that withdrawing a completion removes the log row recording it.
        $completion->hasDetails = true;
        // The clamp reads a missing XP as 0, so sum_completed_xp() never credits the worth to a grader that sent none.
        $completion = self::clamp_completion_detail($completion, $completioninputs['items'][$toggledid]);

        return self::commit_item_completion(
            $cmid,
            $userid,
            $completion,
            $markdone,
            $type,
            $logdetails,
            null,
            true,
            $completioninputs,
            $cm,
            true,
            true,
            $replace
        );
    }

    /**
     * Get report data by group.
     *
     * The report fields setting is a cap, never a grant: a row carries only the fields the viewer may see
     * as core decides them ({@see \mod_interactivevideo\local\report_field_visibility}), the same set the
     * header and the server-side table use. A row keeps the learner's email address only when it is an
     * identity field core shows this viewer, as
     * {@see \mod_interactivevideo\local\report_rows::email_shown()} decides it; listing email in the
     * setting grants nothing. The address is still selected, because the picture rendered here reads it
     * (a deleted user's test, the Gravatar hash), and dropped once the picture is drawn.
     *
     * @param int $cmid
     * @param int $group
     * @param int $contextid
     * @param int $courseid
     * @return array
     */
    public static function get_report_data_by_group($cmid, $group, $contextid, $courseid = 0) {
        global $DB, $OUTPUT, $PAGE, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        require_once($CFG->dirroot . '/user/lib.php');
        $context = \context::instance_by_id($contextid);
        $PAGE->set_context($context);

        if (!$courseid) {
            $cm = get_coursemodule_from_id('flexbook', $cmid);
            $courseid = $cm->course;
        }
        $coursecontext = \context_course::instance($courseid);

        // The setting caps the columns; the viewer's rights decide which of them each row carries.
        $extrafields = \mod_interactivevideo\local\report_field_visibility::filter(
            \mod_interactivevideo\local\report_rows::report_fields(\mod_flexbook\local\report_descriptor::get()),
            $context
        );

        // Pre-instantiate field objects and prepare mapping to avoid overhead inside the student loop.
        $fieldobjects = [];
        $customfieldmap = [];
        foreach ($extrafields as $field) {
            if (strpos($field, 'profile_field_') === 0) {
                $shortname = str_replace('profile_field_', '', $field);
                // The setting is lower-cased; the field is found as core finds it, ignoring case.
                $metadata = profile_get_custom_field_data_by_shortname($shortname, false);
                if ($metadata) {
                    if (!isset($fieldobjects[$metadata->id])) {
                        require_once($CFG->dirroot . '/user/profile/field/' . $metadata->datatype . '/field.class.php');
                        $classname = 'profile_field_' . $metadata->datatype;
                        $fieldobjects[$metadata->id] = new $classname($metadata->id);
                    }
                    $customfieldmap[$field] = [
                        'shortname' => $shortname,
                        'type' => $metadata->datatype,
                        'id' => $metadata->id,
                        'lowercased' => strtolower($field),
                    ];
                }
            }
        }

        // We use for_userpic() as a base and add identity fields.
        $userfields = \core_user\fields::for_userpic()->with_identity($context)->including(...$extrafields);
        $showemail = \mod_interactivevideo\local\report_rows::email_shown($context);
        $fieldsql = $userfields->get_sql('u', true, '', '', false);

        // Graded roles.
        $roles = get_config('core', 'gradebookroles');
        if (empty($roles)) {
            return [];
        }
        [$inparams, $inparamsvalues] = $DB->get_in_or_equal(explode(',', $roles), SQL_PARAMS_NAMED);

        if ($group == 0) {
            // Get all enrolled users (student only).
            $sql = "SELECT {$fieldsql->selects}, ac.timecompleted, ac.timecreated,
                           ac.completionpercentage, ac.completeditems, ac.xp, ac.completiondetails, ac.id as completionid
                    FROM {user} u
                    {$fieldsql->joins}
                    LEFT JOIN {flexbook_completion} ac ON ac.userid = u.id AND ac.cmid = :cmid
                    WHERE u.id IN (SELECT userid FROM {role_assignments} WHERE contextid = :coursecontextid AND roleid $inparams)
                    ORDER BY u.lastname, u.firstname";
            $params = array_merge($fieldsql->params, ['cmid' => $cmid, 'coursecontextid' => $coursecontext->id], $inparamsvalues);
        } else {
            // Get users in group (student only).
            $sql = "SELECT {$fieldsql->selects}, ac.timecompleted, ac.timecreated,
                           ac.completionpercentage, ac.completeditems, ac.xp, ac.completiondetails, ac.id as completionid
                    FROM {user} u
                    {$fieldsql->joins}
                    LEFT JOIN {flexbook_completion} ac ON ac.userid = u.id AND ac.cmid = :cmid
                    WHERE u.id IN (SELECT userid FROM {groups_members} WHERE groupid = :groupid)
                    AND u.id IN (SELECT userid FROM {role_assignments} WHERE contextid = :coursecontextid AND roleid $inparams)
                    ORDER BY u.lastname, u.firstname";
            $params = array_merge(
                $fieldsql->params,
                ['cmid' => $cmid, 'groupid' => $group, 'coursecontextid' => $coursecontext->id],
                $inparamsvalues
            );
        }

        // The outcome column's data, read once for the whole report rather than per row.
        // The completion table is keyed by course module id, the grade items by instance id.
        $outcomecm = get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING);
        $outcomeinstance = $outcomecm ? (int) $outcomecm->instance : 0;
        $outcometotal = $outcomeinstance > 0
            ? count(\mod_interactivevideo\local\outcome_mapping::get_outcome_grade_items('flexbook', $outcomeinstance))
            : 0;
        $outcomeratings = $outcometotal > 0
            ? \mod_interactivevideo\local\outcome_mapping::report_ratings('flexbook', $outcomeinstance)
            : [];

        $records = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $record) {
            // Render the photo of the user.
            $userpic = new \user_picture($record);
            $userpic->link = false;
            $userpic->includefullname = true;
            $record->pictureonly = $OUTPUT->render($userpic);
            $userpic->courseid = $courseid;
            $userpic->link = true;
            $userpic->popup = true;
            $record->picture = $OUTPUT->render($userpic);
            $record->fullname = fullname($record);
            if (!$showemail) {
                unset($record->email);
            }

            // Handle custom fields efficiently using the pre-calculated map.
            $record->customfields = [];
            foreach ($customfieldmap as $info) {
                $field = $info['lowercased'];
                if (isset($record->{$field})) {
                    $fieldobj = $fieldobjects[$info['id']];
                    $fieldobj->data = $record->{$field};
                    $formatted = $fieldobj->display_data();

                    $record->customfields[] = [
                        'shortname' => $info['shortname'],
                        'type' => $info['type'],
                        'value' => $record->{$field}, // Raw value.
                        'formatted' => $formatted,
                    ];
                } else {
                    $record->{$field} = '';
                }
            }

            if ($outcometotal > 0) {
                $record->outcomes = \mod_interactivevideo\local\outcome_mapping::report_row(
                    $outcomeratings[$record->id] ?? [],
                    $outcometotal
                );
            }

            $records[$record->id] = $record;
        }
        $rs->close();

        return $records;
    }

    /**
     * Delete one completion row, its logs and their files, holding that learner's completion lock.
     *
     * The delete and a save for the same learner have to exclude each other. A save that commits
     * after the row is gone leaves a flexbook_log row referring to a completion that no longer
     * exists, and on the privacy path it writes personal data back after the erasure that was
     * supposed to remove it.
     *
     * The activity completion state is deliberately not touched here: it derives from committed
     * state, is idempotent, and can take seconds on a large course, so it belongs outside the lock.
     *
     * @param int $contextid The module context id, for the log file areas.
     * @param int $recordid The flexbook_completion id to delete.
     * @return array The user ids whose logs were removed.
     * @throws \moodle_exception When the learner's completion lock cannot be acquired.
     */
    protected static function delete_completion_row($contextid, $recordid) {
        global $DB;
        /* Every read here decides what is deleted, so all come from the primary: a row the replica
           has not seen yet would be deleted without its owner's lock, and logs it has not seen would
           keep their files and their personal data past an approved erasure. */
        $owner = self::read_from_primary(
            function () use ($DB, $recordid) {
                return $DB->get_record('flexbook_completion', ['id' => $recordid], 'cmid, userid');
            },
            'flexbook_completion'
        );
        $lock = null;
        if ($owner) {
            $lock = self::get_completion_lock($owner->cmid, $owner->userid);
            if (!$lock) {
                throw new \moodle_exception('locktimeout', 'mod_flexbook');
            }
        }
        try {
            $DB->delete_records('flexbook_completion', ['id' => $recordid]);
            $logs = self::read_from_primary(
                function () use ($DB, $recordid) {
                    return $DB->get_records('flexbook_log', ['completionid' => $recordid], 'id', 'id, userid');
                },
                'flexbook_log'
            );
            if ($logs) {
                $fs = get_file_storage();
                foreach ($logs as $log) {
                    foreach (self::LOG_FILEAREAS as $area) {
                        $fs->delete_area_files($contextid, 'mod_flexbook', $area, $log->id);
                    }
                    // Optional: local_ivpeerwork keeps reviewers' copies of a log's files outside these areas.
                    if (class_exists(\local_ivpeerwork\service::class)) {
                        \local_ivpeerwork\service::delete_public_copies($contextid, 'mod_flexbook', (int) $log->id);
                    }
                }
                $DB->delete_records('flexbook_log', ['completionid' => $recordid]);
            }
            return array_values(array_unique(array_column($logs, 'userid')));
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Erase one learner's progress and logs in one activity, holding their completion lock.
     *
     * For the privacy paths, which erase a named user rather than a whole activity. Everything is
     * matched on (course module, user) rather than on the completion id, so a learner who has log
     * rows but no completion record — a draft saved before their first answer — is erased as well.
     *
     * The lock closes the interleaving where a save is already in flight: without it that save
     * commits its log row after the erasure and leaves personal data behind. It cannot stop a save
     * that starts afterwards from writing the learner's data again — nothing here can, short of
     * making the activity unreachable — so the guarantee is "nothing in flight survives the
     * erasure", not "no data can appear after it".
     *
     * @param int $cmid The course module id (completion.cmid).
     * @param int $userid The user whose data is being erased.
     * @return void
     * @throws \moodle_exception When the learner's completion lock cannot be acquired.
     */
    public static function delete_user_data_for_cm($cmid, $userid) {
        global $DB;
        $lock = self::get_completion_lock($cmid, $userid);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'mod_flexbook');
        }
        try {
            /* The files first, and by the ids of the rows about to go: every one of them is stored
               under its log row's id, so once the row is deleted nothing can find the file again.
               Erasing the rows alone left the learner's uploads and editor content on disk with no
               record pointing at them — the opposite of what the request asked for. From the primary,
               or a log the replica has not seen keeps its files once its row is gone. */
            $logids = self::read_from_primary(
                function () use ($DB, $cmid, $userid) {
                    return $DB->get_fieldset_select(
                        'flexbook_log',
                        'id',
                        'cmid = :cmid AND userid = :userid',
                        ['cmid' => $cmid, 'userid' => $userid]
                    );
                },
                'flexbook_log'
            );
            if ($logids) {
                $contextid = \context_module::instance($cmid)->id;
                $fs = get_file_storage();
                foreach ($logids as $logid) {
                    foreach (self::LOG_FILEAREAS as $area) {
                        $fs->delete_area_files($contextid, 'mod_flexbook', $area, $logid);
                    }
                    // Reviewers' copies are the learner's files too, so an erasure takes them with it.
                    if (class_exists(\local_ivpeerwork\service::class)) {
                        \local_ivpeerwork\service::delete_public_copies($contextid, 'mod_flexbook', (int) $logid);
                    }
                }
            }

            $DB->delete_records('flexbook_completion', ['cmid' => $cmid, 'userid' => $userid]);
            $DB->delete_records('flexbook_log', ['cmid' => $cmid, 'userid' => $userid]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Derive the grade, the outcomes and activity completion of learners whose progress was deleted.
     *
     * With no progress left there is no grade and no evidence for an outcome. From the row as stored, so a save that
     * started it again since keeps what it earned.
     *
     * @param int $cmid The course module id.
     * @param array $userids The learners.
     * @return void
     */
    private static function derive_after_deletion(int $cmid, array $userids): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_coursemodule_from_id('flexbook', $cmid);
        if (!$cm) {
            return;
        }
        $totalmax = (float) array_sum(self::get_completion_inputs($cmid)['items']);
        foreach ($userids as $userid) {
            learner_results::derive($cm, (int) $userid, $totalmax, COMPLETION_UNKNOWN);
        }
    }

    /**
     * Delete progress by ID.
     *
     * @param int $contextid
     * @param int $recordid
     * @param int $courseid
     * @param int $cmid
     * @param callable|null $ondeleted As in {@see self::delete_progress_by_ids()}.
     * @return string
     */
    public static function delete_progress_by_id($contextid, $recordid, $courseid, $cmid, ?callable $ondeleted = null) {
        return self::delete_progress_by_ids($contextid, [$recordid], $courseid, $cmid, $ondeleted);
    }

    /**
     * Delete progress by IDs.
     *
     * What follows each learner's progress (the grade, the outcomes, core's completion and the caller's event) is
     * settled before the next row goes: a run stopped at a learner whose lock is busy leaves the earlier ones done,
     * and nothing could settle them later, because their rows are gone.
     *
     * @param int $contextid
     * @param array $recordids
     * @param int $courseid
     * @param int $cmid
     * @param callable|null $ondeleted Called with each record id once its row is gone.
     * @return string
     * @throws \moodle_exception When a learner's completion lock cannot be acquired.
     */
    public static function delete_progress_by_ids($contextid, $recordids, $courseid, $cmid, ?callable $ondeleted = null) {
        global $DB;
        // Read before the rows go, and from the primary: afterwards nothing says whose grade and outcome ratings to clear.
        $recordids = array_unique(array_map('intval', $recordids));
        $owners = self::read_from_primary(
            function () use ($DB, $recordids) {
                return $DB->get_records_list('flexbook_completion', 'id', $recordids, '', 'id, userid');
            },
            'flexbook_completion'
        );
        /* One lock per learner rather than one for the batch: the lock is per (course module, user),
           and holding a whole class's worth at once is neither possible nor desirable. A row whose
           learner is mid-save stops the run with locktimeout rather than being deleted
           unserialised, so the teacher retries; the rows already removed stay removed, which is
           what a batch without a transaction does either way. */
        foreach ($recordids as $recordid) {
            $userids = self::delete_completion_row($contextid, $recordid);
            if ($ondeleted) {
                $ondeleted($recordid);
            }
            // The row's own learner too, whether or not they had logs: their grade and activity completion read this row.
            if (isset($owners[$recordid])) {
                $userids[] = $owners[$recordid]->userid;
            }
            self::derive_after_deletion((int) $cmid, array_unique(array_map('intval', $userids)));
        }
        return 'deleted';
    }

    /**
     * Delete flexbook_log rows (and file areas) for one user/interaction pair.
     *
     * The activity is part of the key. (userid, annotationid) alone spans the whole site, so a
     * caller who was authorised against one activity and then named an interaction belonging to
     * another would delete that learner's rows and files there — which is what happened before the
     * cmid was threaded through.
     *
     * @param int $userid
     * @param int $itemid Interaction id
     * @param int $contextid
     * @param int $cmid The course module the rows must belong to; resolved from the item when 0.
     * @return void
     * @throws \coding_exception When the activity cannot be established.
     */
    public static function delete_interaction_logs($userid, $itemid, $contextid, $cmid = 0) {
        global $DB;
        if (!$cmid) {
            [, $cm] = self::resolve_item_context($itemid);
            $cmid = $cm->id;
        }
        $criteria = ['userid' => $userid, 'annotationid' => $itemid, 'cmid' => $cmid];
        // From the primary: a log the replica has not seen would lose its row and keep its files.
        $logs = self::read_from_primary(
            function () use ($DB, $criteria) {
                return $DB->get_records('flexbook_log', $criteria);
            },
            'flexbook_log'
        );
        if (!$logs) {
            return;
        }
        $reviewedauthors = [];
        if (class_exists(\local_ivpeerwork\score::class)) {
            $reviewedauthors = \local_ivpeerwork\score::authors_in_logs($logs);
        }
        $fs = get_file_storage();
        foreach ($logs as $log) {
            foreach (self::LOG_FILEAREAS as $area) {
                $fs->delete_area_files($contextid, 'mod_flexbook', $area, $log->id);
            }
            // Optional: local_ivpeerwork keeps reviewers' copies of a log's files outside these areas.
            if (class_exists(\local_ivpeerwork\service::class)) {
                \local_ivpeerwork\service::delete_public_copies($contextid, 'mod_flexbook', (int) $log->id);
            }
        }
        $DB->delete_records('flexbook_log', $criteria);
        // Authors reviewed in the removed logs are re-scored without those reviews.
        foreach ($reviewedauthors as $authorid) {
            \local_ivpeerwork\score::sync('flexbook', (int) $authorid, (int) $itemid);
        }
    }

    /**
     * Delete completion data.
     *
     * Clears one interaction from a learner's completion row: the teacher's clear from the report and the
     * learner's own both come here. The interaction's detail becomes a tombstone,
     * {id, deleted: true, timedeleted: milliseconds}, which every reader skips as progress and which the
     * reconciler's merge of duplicate rows weighs against the other rows' details. When the learner clears an
     * interaction whose XP a teacher set, the tombstone also carries that XP as overriddenXp. The XP, the percentage and the
     * completion instant follow what is left, the instant only ever taken away, and core's activity completion is
     * re-derived from the row.
     *
     * @param int $id
     * @param int $itemid
     * @param int $userid
     * @param int $contextid
     * @return string
     * @throws \moodle_exception When the learner's completion lock cannot be acquired.
     */
    public static function delete_completion_data($id, $itemid, $userid, $contextid) {
        global $CFG, $DB, $USER;
        $owner = $DB->get_record('flexbook_completion', ['id' => $id], 'id, cmid, userid');
        if (!$owner) {
            return json_encode(['error' => 'Completion record not found']);
        }
        /* Whose data this is, and which activity it belongs to, are read off the record rather than
           accepted from the caller. The caller was authorised against this record; the userid and
           itemid beside it in the request were never checked against anything, so passing them
           through reached other learners in other courses. */
        $userid = (int) $owner->userid;

        /* This is a read-modify-write of a whole completion row, so it has to serialise against
           save_progress; otherwise the write-back silently erases whatever the learner completed
           between our read and our update. */
        $lock = self::get_completion_lock($owner->cmid, $owner->userid);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'mod_flexbook');
        }
        try {
            // From the primary: the lock orders the writers, only the primary has the last one's commit.
            $completion = self::read_from_primary(
                function () use ($DB, $id) {
                    return $DB->get_record('flexbook_completion', ['id' => $id], '*', MUST_EXIST);
                },
                'flexbook_completion'
            );
            $completeditems = json_decode($completion->completeditems);
            if (!is_array($completeditems)) {
                $completeditems = [];
            }
            $key = array_search($itemid, $completeditems);
            if ($key !== false) {
                unset($completeditems[$key]);
            }
            $completion->completeditems = json_encode(array_values($completeditems));
            $completiondetails = json_decode($completion->completiondetails);
            if (!is_array($completiondetails)) {
                $completiondetails = [];
            }
            /* The tombstone carries the time of the clear, in milliseconds as a detail's timecompleted is, so the
               reconciler's merge of a learner's duplicate rows can tell a completion made after the clear from one
               the clear undid ({@see completion_reconciler::merge_rows()}). */
            $timedeleted = time() * 1000;
            /* The learner's own clear does not take the teacher's XP away: the next completion gets it back
               (commit_item_completion()). A clear by the staff who may set it does. */
            $keepoverride = (int) $USER->id === $userid && !\mod_flexbook\local\coursestaff::is_staff(
                \context_module::instance($owner->cmid),
                'mod/flexbook:editreport'
            );
            $inputs = self::get_completion_inputs((int) $owner->cmid);
            $itemmax = (float) ($inputs['items'][(string) $itemid] ?? INF);
            $completiondetails = array_map(function ($item) use ($itemid, $timedeleted, $keepoverride, $itemmax) {
                $decoded = json_decode($item);
                if (is_object($decoded) && isset($decoded->id) && $decoded->id == $itemid) {
                    $new = [
                        'id' => $decoded->id,
                        'deleted' => true,
                        'timedeleted' => $timedeleted,
                    ];
                    $overriddenxp = $keepoverride ? self::xp_set_by_teacher($decoded, $itemmax) : null;
                    if ($overriddenxp !== null) {
                        $new['overriddenXp'] = $overriddenxp;
                        $new['overriddenPercent'] = self::share_of_worth($decoded);
                    }
                    return json_encode($new);
                }
                return json_encode($decoded);
            }, $completiondetails);
            $completion->completiondetails = json_encode(array_values($completiondetails));

            /* The XP follows what is left. Without this the row keeps the cleared interaction's
               value and the gradebook keeps the grade derived from it, until the learner happens to
               save again. */
            $decodeddetails = array_map(
                function ($entry) {
                    return json_decode($entry);
                },
                array_values($completiondetails)
            );
            $remaining = json_decode($completion->completeditems) ?: [];
            $completion->xp = self::sum_completed_xp($decodeddetails, $remaining, $inputs['items']);

            /* The percentage and the completion instant follow what is left, as an un-mark's save derives them; left
               as they were, the report and core's completion would show a completion the learner no longer has. */
            $completion->completionpercentage = self::calculate_completion_percentage(
                $remaining,
                $inputs['items'],
                $completion->completionpercentage,
                $inputs['reachable']
            );
            /* Only ever taken away: the rule is read under today's threshold, so a row saved under a higher one can
               meet it here without an instant, and stamping one would award a completion the clear did not earn. */
            if (!self::meets_completion_rule($inputs, (int) $completion->completionpercentage, $remaining)) {
                $completion->timecompleted = 0;
            }

            self::write_owned_completion_fields($completion, [
                'completeditems',
                'completiondetails',
                'xp',
                'completionpercentage',
                'timecompleted',
            ]);

            /* Remove the per-item timespent and views. details is one of the columns
               save_interaction_data writes without the lock, so it is written on its own rather than
               through the owned-fields helper — which refuses it, and rightly: reinstating the whole
               column from a read taken before a beacon landed would undo that beacon. Last writer
               wins here, as it does for every writer of this column: the browser holds the
               authoritative map and re-sends it whole. An object, or the player reads an emptied map as a list. */
            $details = json_decode((string) $completion->details, true);
            if (is_array($details) && isset($details[$itemid])) {
                unset($details[$itemid]);
                $DB->set_field('flexbook_completion', 'details', json_encode((object) $details), ['id' => $id]);
            }

            self::delete_interaction_logs($userid, $itemid, $contextid, (int) $owner->cmid);
            $totalmax = (float) array_sum($inputs['items']);
        } finally {
            $lock->release();
        }

        /* Outside the lock, for the reason save_progress keeps it there. UNKNOWN, because a clear only moves a rule away
           from complete, and a COMPLETE hint lets update_state() exit early on a completion the learner no longer has. */
        $cm = get_coursemodule_from_id('flexbook', (int) $owner->cmid, 0, false, IGNORE_MISSING);
        if ($cm) {
            require_once($CFG->libdir . '/completionlib.php');
            learner_results::derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);
        }

        return json_encode(['id' => $id, 'itemid' => $itemid]);
    }

    /**
     * The XP a teacher's override gave an interaction, as its stored detail records it.
     *
     * A live detail carries it as its own xp beside the xpOverridden mark. The tombstone of an interaction the
     * learner withdrew carries it as overriddenXp, bounded here by what the interaction is worth now.
     *
     * @param \stdClass $detail The stored detail.
     * @param float $max The XP the interaction is configured to be worth.
     * @return float|null Null when no teacher set it.
     */
    private static function xp_set_by_teacher(\stdClass $detail, float $max): ?float {
        if (!empty($detail->deleted)) {
            return isset($detail->overriddenXp) && is_numeric($detail->overriddenXp)
                ? min(max((float) $detail->overriddenXp, 0.0), $max)
                : null;
        }
        return !empty($detail->xpOverridden) && isset($detail->xp) && is_numeric($detail->xp) ? (float) $detail->xp : null;
    }

    /**
     * The share of an interaction's worth that a stored detail's XP was when it was given.
     *
     * The tombstone of an interaction whose XP a teacher set carries it as overriddenPercent, beside that XP.
     *
     * @param \stdClass $detail The detail.
     * @return float|null Null when the detail does not say.
     */
    private static function share_of_worth(\stdClass $detail): ?float {
        $share = empty($detail->deleted) ? ($detail->percent ?? null) : ($detail->overriddenPercent ?? null);
        return is_numeric($share) ? (float) $share : null;
    }

    /**
     * What the XP a teacher gave an interaction counts for now.
     *
     * It stays the share it was of the interaction's worth, so 9 of 10 never reads as all of a lowered 5, and a raised
     * worth does not raise it. In hundredths, as the XP columns hold it and the player shows it.
     *
     * @param float $xp The XP the teacher gave.
     * @param float|null $share The share it was of the worth then, or null when the detail does not say.
     * @param float $worth The XP the interaction is worth now.
     * @return float
     */
    private static function teachers_xp_today(float $xp, ?float $share, float $worth): float {
        return min($xp, round(($share ?? 1.0) * $worth, 2));
    }

    /**
     * Push a learner's earned XP to the gradebook as a grade.
     *
     * The grade item is resolved from the activity rather than accepted from a caller, and nothing
     * happens when the activity is not graded.
     *
     * Only {@see learner_results::derive()} calls it, with the XP it read under the learner's results lock: a grade
     * written from an XP read earlier can replace a newer one.
     *
     * @param int $cmid The course module id.
     * @param int $userid The learner.
     * @param float $earned The earned XP.
     * @param float $totalmax The XP the activity's gradable interactions are worth in total.
     * @return array|null ['grade' => the scaled grade or null, 'gradeitem' => the grade object written], or null
     *      when the activity is gone or has no grade item.
     */
    public static function push_grade_from_xp($cmid, $userid, $earned, $totalmax) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $cm = get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        // Item number 0 is the activity's own grade item. Without it an activity
        // with outcomes attached matches their grade items too, and fetch()
        // throws on more than one match.
        $gradeitem = \grade_item::fetch([
            'iteminstance' => $cm->instance,
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'itemnumber' => 0,
            'courseid' => $cm->course,
        ]);
        if (!$gradeitem) {
            return null;
        }
        $grade = \mod_interactivevideo\report_helper::calculate_grade($earned, $totalmax, (float) $gradeitem->grademax);
        $gradeobj = new \stdClass();
        $gradeobj->userid = $userid;
        $gradeobj->rawgrade = ($grade === null || $grade <= 0) ? null : $grade;
        grade_update('mod/flexbook', $cm->course, 'mod', 'flexbook', $cm->instance, 0, $gradeobj);
        return ['grade' => $grade, 'gradeitem' => $gradeobj];
    }

    /**
     * Override the earned XP of a single completed interaction for a user.
     *
     * Recalculates the row total XP and the gradebook grade, and keeps the
     * per-item percent and reportView in sync so the learner view reflects the
     * overridden value on revisit.
     *
     * @param int $id The completion record id.
     * @param int $itemid The interaction item id.
     * @param int $userid The user id.
     * @param int $contextid The module context id.
     * @param float $newxp The overridden earned XP (0..item max).
     * @param int $courseid The course id.
     * @param string|null $reportview Client-built reportView (optional).
     * @return string JSON-encoded result.
     */
    public static function override_completion_xp($id, $itemid, $userid, $contextid, $newxp, $courseid = 0, $reportview = null) {
        global $DB;

        $record = $DB->get_record('flexbook_completion', ['id' => $id]);
        if (!$record) {
            return json_encode(['error' => 'Completion record not found']);
        }
        $userid = $record->userid;
        $cmid = $record->cmid;

        /* Authorise against the activity that actually owns this record. Checking a context supplied
           by the caller would let anyone holding editreport in any single course override XP for
           every record on the site. */
        [$ownercm, $context] = self::resolve_cm_context($cmid);
        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:editreport');
        $contextid = $context->id;

        // Gradable items for this activity (cmid here is the course module id).
        $items = (array) self::get_items($cmid, $contextid, true);
        $itemmaxmap = [];
        $totalmax = 0;
        foreach ($items as $item) {
            $item = (array) $item;
            $itemmaxmap[(string)$item['id']] = (float)$item['xp'];
            $totalmax += (float)$item['xp'];
        }

        if (!isset($itemmaxmap[(string)$itemid])) {
            return json_encode(['error' => 'Interaction not found or not gradable']);
        }
        $itemmax = $itemmaxmap[(string)$itemid];

        // Validate bounds: 0..item max.
        $newxp = (float)$newxp;
        if ($newxp < 0 || ($itemmax > 0 && $newxp > $itemmax) || ($itemmax <= 0 && $newxp != 0)) {
            return json_encode(['error' => 'invalidxpvalue']);
        }

        /* A read-modify-write of the same two columns save_progress owns, so it takes the same lock.
           Without it a learner completing another interaction while the teacher overrides this one
           has their new completion erased by whichever write lands second. The record is re-read
           inside the lock: the copy fetched above was only used to find the owner. */
        $lock = self::get_completion_lock($cmid, $userid);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'mod_flexbook');
        }
        try {
            // From the primary: the lock orders the writers, only the primary has the last one's commit.
            $record = self::read_from_primary(
                function () use ($DB, $id) {
                    return $DB->get_record('flexbook_completion', ['id' => $id]);
                },
                'flexbook_completion'
            );
            if (!$record) {
                return json_encode(['error' => 'Completion record not found']);
            }

            $completeditems = json_decode($record->completeditems);
            if (!is_array($completeditems)) {
                $completeditems = [];
            }
            if (!in_array((string)$itemid, array_map('strval', $completeditems), true)) {
                return json_encode(['error' => 'Interaction not completed']);
            }

            $rawdetails = json_decode($record->completiondetails);
            if (!is_array($rawdetails)) {
                $rawdetails = [];
            }

            $found = false;
            $updateditemdetail = null;
            $olditemxp = 0;
            $rawdetails = array_map(
                function ($entry) use ($itemid, $itemmax, $newxp, $reportview, &$found, &$updateditemdetail, &$olditemxp) {
                    $decoded = json_decode($entry);
                    if ($decoded && isset($decoded->id) && $decoded->id == $itemid && empty($decoded->deleted)) {
                        // A detail that carries none was credited the interaction's worth.
                        $olditemxp = isset($decoded->xp) ? (float) $decoded->xp : $itemmax;
                        $decoded->xp = $newxp;
                        $decoded->percent = $itemmax > 0 ? ($newxp / $itemmax) : 0;
                        $decoded->xpOverridden = true;
                        if (isset($decoded->reportView)) {
                            if ($reportview !== null && $reportview !== '') {
                                $clean = clean_param($reportview, PARAM_RAW);
                                if ($clean !== '' && strlen($clean) <= 4096) {
                                    $decoded->reportView = $clean;
                                } else {
                                    $decoded->reportView = \mod_interactivevideo\report_helper::patch_report_view_xp(
                                        $decoded->reportView,
                                        $newxp
                                    );
                                }
                            } else {
                                $decoded->reportView = \mod_interactivevideo\report_helper::patch_report_view_xp(
                                    $decoded->reportView,
                                    $newxp
                                );
                            }
                        }
                        $found = true;
                        // The teacher's XP grades work that was waiting for it.
                        $decoded = \mod_interactivevideo\report_helper::mark_graded($decoded);
                        $updateditemdetail = $decoded;
                    }
                    return json_encode($decoded);
                },
                $rawdetails
            );

            if (!$found) {
                return json_encode(['error' => 'Interaction completion not found']);
            }

            $record->completiondetails = json_encode(array_values($rawdetails));

            // Re-sum earned XP from the updated, non-deleted, completed details, by the rule of the save.
            $decodeddetails = array_map(fn($entry) => json_decode($entry), $rawdetails);
            $earned = self::sum_completed_xp($decodeddetails, $completeditems, $itemmaxmap);
            $record->xp = $earned;

            self::write_owned_completion_fields($record, ['completiondetails', 'xp']);

            /* Triggered here rather than from the web service because the value being replaced only
               exists inside this function, and "what was it before" is the first question anyone
               asks about a changed mark. */
            \mod_flexbook\event\xp_overridden::create([
                'objectid' => (int) $record->id,
                'context' => $context,
                'relateduserid' => (int) $userid,
                'other' => [
                    'itemid' => (int) $itemid,
                    'oldxp' => $olditemxp,
                    'newxp' => $newxp,
                ],
            ])->trigger();
        } finally {
            $lock->release();
        }

        /* Outside the lock, for the reason save_progress keeps it there. The override is the teacher's word on the
           score, so the grade and the outcomes follow it. */
        $graded = learner_results::derive($ownercm, (int) $userid, (float) $totalmax)->graded;
        $grade = $graded ? $graded['grade'] : null;

        return json_encode([
            'id' => $id,
            'itemid' => $itemid,
            'xp' => $earned,
            'itemxp' => $newxp,
            'completiondetails' => $record->completiondetails,
            'itemdetail' => $updateditemdetail,
            'grade' => $grade,
        ]);
    }

    /**
     * Save log.
     *
     * @param int $userid The user ID.
     * @param int $annotationid The annotation ID.
     * @param int $cmid The course module ID.
     * @param string $data The log data.
     * @param int $contextid The context ID.
     * @param int $replace Whether to replace existing log.
     * @return \stdClass The saved log record.
     * @throws \invalid_parameter_exception When the log payload is not an object.
     */
    public static function save_log($userid, $annotationid, $cmid, $data, $contextid, $replace) {
        global $DB;
        $record = json_decode($data);
        if (!is_object($record)) {
            throw new \invalid_parameter_exception('log data must be an object');
        }
        $record->userid = $userid;
        $record->annotationid = $annotationid;
        $record->cmid = $cmid;
        $record->timecreated = time();
        $record->timemodified = time();

        /* Formatted before the write rather than after it, so the guest path below can return the
           same shape without repeating them. The DML layer ignores properties that are not columns,
           so carrying them into insert_record()/update_record() changes nothing. */
        $record->formattedtimecreated = userdate($record->timecreated, get_string('strftimedatetime', 'langconfig'));
        $record->formattedtimemodified = userdate($record->timemodified, get_string('strftimedatetime', 'langconfig'));

        /* Nothing is persisted for a guest. The account is shared by every visitor, so a row written
           under it is attributable to nobody and, with $replace set, is overwritten by whoever comes
           next — on a guest-access course that made this an unauthenticated write into the unbounded
           text columns, and the one writer here that had no guest branch at all. save_progress and
           get_progress already keep guests in the session cache. The record comes back without an
           id, which is exactly what the lock-contended path below returns and what every caller
           already copes with. */
        if (isguestuser($userid)) {
            $record->completionid = 0;
            return $record;
        }

        /* Serialise against save_progress, which writes a row for this same (user, interaction)
           under this lock, and against a second save_log from another tab. The read and the write
           below are not atomic and there is no unique index to fall back on — flexbook_log holds
           many rows per (user, interaction) by design, one per submission or viewing session
           depending on the content type, so uniqueness cannot be asserted in the schema.

           The wait is short and failing to get the lock is not an error. This is the learner's hot
           path — the resume snapshot goes through it on every interaction close — and the only
           caller resolves whatever comes back without inspecting it, so throwing here would be a
           draft silently lost after pinning a worker for the full timeout. */
        $lock = self::get_completion_lock($cmid, $userid, self::LOG_LOCK_WAIT);
        try {
            /* Which attempt the row belongs to is decided here rather than accepted from the client,
               which sends the completion id it was handed when the page loaded: zero when the page
               loaded before the row existed, and stale once a teacher has deleted that progress.
               It is also what save_progress looks the row up by, so a wrong value there makes it
               insert a second row beside this one. Resolved inside the lock, with lockheld set,
               because the lock factory may not be reentrant. A guest has no completion record and
               must not be given one. */
            $record->completionid = 0;
            if (!isguestuser($userid)) {
                if ($lock) {
                    $record->completionid = (int) self::get_or_create_progress($cmid, $userid, 0, true)->id;
                } else {
                    // Without the lock, read what is there rather than create a competing row.
                    $existingcompletion = self::read_progress_from_primary($cmid, $userid);
                    $record->completionid = $existingcompletion ? (int) $existingcompletion->id : 0;
                }
            }

            $existingrecord = false;
            if ($replace) {
                /* The key stays (userid, annotationid). Adding completionid to it would separate a
                   draft written before the completion row existed from the save that follows it,
                   and the content types' resume paths read back the one row this replace exists to
                   keep overwriting. From the primary, because a replica that has not seen the row
                   makes this insert a second one. */
                $existingrecord = self::read_from_primary(
                    function () use ($DB, $userid, $annotationid) {
                        return self::newest_log(
                            'userid = :userid AND annotationid = :annotationid',
                            ['userid' => $userid, 'annotationid' => $annotationid]
                        );
                    },
                    'flexbook_log'
                );
            }
            $writtenid = 0;
            if ($existingrecord) {
                $record->id = $existingrecord->id;
                // The row keeps its own creation time: only the modification is new.
                $record->timecreated = $existingrecord->timecreated;
                $record->formattedtimecreated = userdate(
                    $record->timecreated,
                    get_string('strftimedatetime', 'langconfig')
                );
                $DB->update_record('flexbook_log', $record);
                $writtenid = (int) $record->id;
            } else if ($lock) {
                $record->id = $DB->insert_record('flexbook_log', $record);
                $writtenid = (int) $record->id;
            }
            /* Falling through means there is no row to update and no lock to insert under. Inserting
               is the only operation here that can mint a duplicate, so it is the only one worth
               giving up: whoever holds the lock is writing this same pair, and the next save picks
               the row up. The record comes back without an id, which is what says so. */
            if ($writtenid && isset($record->text1)) {
                /* Files of the log, such as a recording, are kept as @@PLUGINFILE@@. Only for a row
                   this call wrote (an id in the payload is the client's and names nothing), and
                   before the lock is released, so a later save of this pair cannot land between the
                   two writes and be overwritten by this older text. */
                $encoded = \mod_interactivevideo\local\recording_store::encode_urls(
                    $record->text1,
                    (int) $contextid,
                    'mod_flexbook',
                    $writtenid
                );
                if ($encoded !== $record->text1) {
                    $DB->set_field('flexbook_log', 'text1', $encoded, ['id' => $writtenid]);
                    // The caller still gets the addresses, to show the files now.
                }
            }
        } finally {
            if ($lock) {
                $lock->release();
            }
        }

        return $record;
    }

    /**
     * The newest log row matching a condition, or false.
     *
     * Merged completion rows can leave several logs for one (learner, interaction), and a get_record()
     * on them warns and returns whichever the database likes. The most recently modified row (highest
     * id on a tie) is the one a replace should update, so later saves converge on it and nothing is deleted.
     *
     * @param string $select SQL condition on flexbook_log.
     * @param array $params Named parameters of the condition.
     * @return \stdClass|false The row, or false when none matches.
     */
    public static function newest_log(string $select, array $params) {
        global $DB;
        $rows = $DB->get_records_select('flexbook_log', $select, $params, 'timemodified DESC, id DESC', '*', 0, 1);
        return $rows ? reset($rows) : false;
    }

    /**
     * The learner's log row for an interaction, created under the completion lock when there is none.
     *
     * The counterpart of {@see \mod_interactivevideo\local\recording_store::get_log_id()}, which reads
     * and inserts without the lock: a recording uploaded while save_progress() or save_log() writes the
     * same (user, interaction) pair would otherwise mint a second log row. The row is tied to the
     * learner's completion record at creation, so the save_progress() that follows finds it by
     * completionid and updates it instead of adding another. It also carries the interaction's type in
     * char1, which save_progress() never sets on a row it updates and get_logs_by_userids() filters on,
     * so the report can find it.
     *
     * Deliberately not named get_recording_log_id(): \interactivevideo_util declares that method, its
     * first parameter is an instance id and it writes interactivevideo_log.
     *
     * @param int $cmid The course module id (log.cmid).
     * @param int $userid The learner.
     * @param int $itemid The interaction id (log.annotationid).
     * @param int $courseid The course id, stored on a completion record created here.
     * @return int The log id.
     * @throws \moodle_exception When the completion lock cannot be acquired.
     */
    public static function get_or_create_recording_log($cmid, $userid, $itemid, $courseid = 0) {
        global $DB;
        $lock = self::get_completion_lock($cmid, $userid);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'mod_flexbook');
        }
        try {
            // From the primary: this decides between reusing the row and inserting another.
            $existing = self::read_from_primary(
                function () use ($DB, $userid, $itemid, $cmid) {
                    return $DB->get_records(
                        'flexbook_log',
                        ['userid' => $userid, 'annotationid' => $itemid, 'cmid' => $cmid],
                        'timemodified DESC, id DESC',
                        'id',
                        0,
                        1
                    );
                },
                'flexbook_log'
            );
            if ($existing) {
                return (int) reset($existing)->id;
            }
            $completion = self::get_or_create_progress($cmid, $userid, $courseid, true);
            $now = time();
            return (int) $DB->insert_record('flexbook_log', (object) [
                'userid' => $userid,
                'annotationid' => $itemid,
                'cmid' => $cmid,
                'char1' => (string) $DB->get_field('flexbook_items', 'type', ['id' => $itemid]),
                'completionid' => (int) $completion->id,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Get logs by userids.
     *
     * @param array $userids
     * @param int $annotationid
     * @param int $contextid
     * @param string $type
     * @param int $cmid
     * @return array
     */
    public static function get_logs_by_userids($userids, $annotationid, $contextid, $type, $cmid) {
        global $DB, $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $userids = array_values(array_filter(array_map('intval', $userids), fn($userid) => $userid > 0));
        if (empty($userids)) {
            return [];
        }

        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'userid');
        /* Always scoped to one activity. The activity used to enter the predicate only alongside a
           type filter, so a caller naming neither an interaction nor a type read the named users'
           rows across every Flexbook on the site — from a capability held in one course. */
        $where = "userid $insql AND cmid = :cmid";
        $params = $inparams;
        $params['cmid'] = $cmid;
        if ($annotationid != 0) {
            $where .= " AND annotationid = :annotationid";
            $params['annotationid'] = $annotationid;
        }
        if ($type) {
            $where .= " AND char1 = :type";
            $params['type'] = $type;
        }
        // The newest save first, as newest_log() picks it: a content type resumes from the first row, and a replace
        // moves timemodified alone.
        $sql = "SELECT * FROM {flexbook_log} WHERE {$where} ORDER BY
        timemodified DESC, id DESC";
        /* A read of one user's logs is a resume, and what they submitted a moment ago has to be there or
           the content type redraws it unanswered — and the next save starts from that. That holds for a
           teacher saving on the learner's behalf as much as for the learner. Only a read across several
           users is a report, a view of the past that can take the replica's copy. */
        if (count($userids) === 1) {
            $records = self::read_from_primary(
                function () use ($DB, $sql, $params) {
                    return $DB->get_records_sql($sql, $params);
                },
                'flexbook_log'
            );
        } else {
            $records = $DB->get_records_sql($sql, $params);
        }
        foreach ($records as $record) {
            $record->formattedtimecreated = userdate($record->timecreated, get_string('strftimedatetime', 'langconfig'));
            $record->formattedtimemodified = userdate($record->timemodified, get_string('strftimedatetime', 'langconfig'));
            $record->text1 = self::process_text($record->text1, $contextid, 'text1', $record->id);
            $record->text2 = self::process_text($record->text2, $contextid, 'text2', $record->id);
            $record->text3 = self::process_text($record->text3, $contextid, 'text3', $record->id);
        }
        return array_values($records);
    }

    /**
     * Processes the given text within a specific context.
     *
     * @param string $text The text to be processed.
     * @param int $contextid The ID of the context in which the text is being processed.
     * @param string $field The field associated with the text.
     * @param int $id The ID related to the text processing.
     *
     * @return string The processed text.
     */
    public static function process_text($text, $contextid, $field, $id) {
        if (!$text) {
            return $text;
        }
        $text = file_rewrite_pluginfile_urls(
            str_replace('\\/', '/', $text),
            'pluginfile.php',
            $contextid,
            'mod_flexbook',
            $field,
            $id
        );
        $text = self::encode_text($text);
        return $text;
    }

    /**
     * Render a hidden div with the Moodle version branch.
     *
     * @return string The HTML for the hidden div.
     */
    public static function render_moodle_version() {
        global $CFG;
        return '<div id="mod_flexbook_moodle_version" class="d-none" data-version="' . $CFG->branch . '"></div>';
    }

    /**
     * Save interaction-type course defaults to the flexbook_defaults table.
     *
     * Each entry is upserted by (courseid, type). Only columns that exist in
     * the flexbook_defaults table are persisted; item-specific fields are dropped.
     *
     * @param array $defaults The list of default records to save.
     * @return array The saved default records.
     */
    public static function save_defaults($defaults) {
        global $DB;
        if (!is_array($defaults) || empty($defaults)) {
            throw new \moodle_exception('invaliddefaults', 'mod_flexbook');
        }
        $columns = $DB->get_columns('flexbook_defaults');
        $saved = [];
        foreach ($defaults as $default) {
            $default = (array) $default;
            $record = [];
            foreach ($columns as $name => $column) {
                if ($name === 'id') {
                    continue;
                }
                if (array_key_exists($name, $default)) {
                    $record[$name] = $default[$name];
                }
            }
            $record = (object) $record;
            if (empty($record->type) || empty($record->courseid)) {
                continue;
            }
            $record->timecreated = time();
            $record->timemodified = time();

            /* Check-then-insert with no unique index behind it, so two saves of the same type would
               both insert: serialised per (course, type), with the check read from the primary. */
            $lock = \core\lock\lock_config::get_lock_factory('mod_flexbook_defaults')
                ->get_lock("defaults_{$record->courseid}_" . sha1((string) $record->type), self::EDIT_LOCK_WAIT);
            if (!$lock) {
                throw new \moodle_exception('savelocktimeout', 'mod_flexbook');
            }
            try {
                $existingrecord = self::read_from_primary(
                    function () use ($DB, $record) {
                        $rows = $DB->get_records(
                            'flexbook_defaults',
                            ['type' => $record->type, 'courseid' => $record->courseid],
                            'id ASC',
                            'id',
                            0,
                            1
                        );
                        return $rows ? reset($rows) : false;
                    },
                    'flexbook_defaults'
                );
                if ($existingrecord) {
                    $record->id = $existingrecord->id;
                    $DB->update_record('flexbook_defaults', $record);
                } else {
                    $record->id = $DB->insert_record('flexbook_defaults', $record);
                }
            } finally {
                $lock->release();
            }
            $saved[] = $record;
        }
        return $saved;
    }

    /**
     * Get all saved interaction-type defaults for a course.
     *
     * @param int $courseid The course ID.
     * @return array The default records ordered by type.
     */
    public static function get_course_defaults($courseid) {
        global $DB;
        return array_values($DB->get_records('flexbook_defaults', ['courseid' => $courseid], 'type ASC'));
    }

    /**
     * Delete a saved interaction-type default for a course.
     *
     * @param int $courseid The course ID.
     * @param string $type The interaction type.
     * @return void
     */
    public static function delete_default($courseid, $type) {
        global $DB;
        $DB->delete_records('flexbook_defaults', ['courseid' => $courseid, 'type' => $type]);
    }

    /**
     * Merge course-level defaults into the data used to create an interaction via
     * drag-and-drop or programmatic creation.
     *
     * Only the fields the content type opts into (via get_dnd_default_fields()) are
     * applied, so the dropped-file payload (content, url, etc.) is preserved.
     *
     * @param object $plugin The content-type plugin instance.
     * @param string $type The interaction type.
     * @param array $data The data passed to create_instance().
     * @return array The data with defaults merged in.
     */
    protected static function merge_dnd_defaults($plugin, $type, array $data) {
        global $DB;
        if (empty($data['courseid']) || !method_exists($plugin, 'get_dnd_default_fields')) {
            return $data;
        }
        $fields = $plugin->get_dnd_default_fields();
        if (empty($fields)) {
            return $data;
        }
        $defaults = $DB->get_record('flexbook_defaults', [
            'courseid' => $data['courseid'],
            'type' => $type,
        ], '*', IGNORE_MISSING);
        if (!$defaults) {
            return $data;
        }
        $skip = ['id', 'courseid', 'type', 'timecreated', 'timemodified'];
        foreach ($fields as $field) {
            if (in_array($field, $skip, true) || !property_exists($defaults, $field)) {
                continue;
            }
            if ($field === 'advanced') {
                $keys = method_exists($plugin, 'get_dnd_advanced_default_keys')
                    ? $plugin->get_dnd_advanced_default_keys() : null;
                $data['advanced'] = self::merge_advanced_default($defaults->advanced, $data['advanced'] ?? null, $keys);
                continue;
            }
            $data[$field] = $defaults->{$field};
        }
        return $data;
    }

    /**
     * Merge a default advanced settings JSON blob with any DND-provided advanced settings.
     *
     * Default values fill in missing keys; values already present in the DND payload win.
     *
     * @param string|null $defaultadvanced The default advanced settings as JSON.
     * @param string|null $dataadvanced The DND-provided advanced settings as JSON.
     * @param array|null $keys Optional subset of default keys to apply (null = all).
     * @return string|null The merged advanced settings as JSON.
     */
    protected static function merge_advanced_default($defaultadvanced, $dataadvanced, $keys = null) {
        $default = json_decode((string) $defaultadvanced, true);
        if (!is_array($default)) {
            return $dataadvanced;
        }
        if ($keys !== null) {
            $default = array_intersect_key($default, array_flip($keys));
        }
        $existing = [];
        if (!empty($dataadvanced)) {
            $decoded = json_decode($dataadvanced, true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }
        return json_encode(array_merge($default, $existing));
    }
}

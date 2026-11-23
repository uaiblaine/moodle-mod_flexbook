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

namespace mod_flexbook\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_flexbook\local\reconciler_state;
use stdClass;

/**
 * Privacy API implementation for the Flexbook activity.
 *
 * The personal data here is the learner's: their completion rows and their log rows, with the files
 * each log row owns ({@see \mod_flexbook\util::LOG_FILEAREAS}), and their entries on the reconciler's
 * retry list ({@see reconciler_state}), which are erased with the rest and not exported.
 *
 * The files authors put into the activity are not declared, on purpose: an interaction's `content`,
 * `itext1`-`itext3`, `asset` and `public` areas, and the activity's `intro`, `endscreentext` and
 * `posterimage`. They are course content, as core treats a teacher's files: mod_page, mod_book,
 * mod_resource and mod_folder are null providers although every file they keep carries its
 * uploader's userid, and mod_lesson exports its `page_contents` only beside a learner's attempt,
 * never as the author's data, and never deletes them for a user. Treating the uploader as the data
 * subject would make an author's erasure take the page away from every learner who reads it. So an
 * author holds no context here, no core_files link is declared, and neither erasure path touches
 * those areas. tests/privacy_test.php pins all three.
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Returns metadata about this plugin's privacy data.
     *
     * @param \core_privacy\local\metadata\collection $collection The collection to add metadata to.
     * @return \core_privacy\local\metadata\collection The updated collection of metadata.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table("flexbook_completion", [
            "userid" => "privacy:metadata:userid",
            "timecreated" => "privacy:metadata:timecreated",
            "timecompleted" => "privacy:metadata:timecompleted",
            "timeended" => "privacy:metadata:timeended",
            "xp" => "privacy:metadata:xp",
            "completeditems" => "privacy:metadata:completeditems",
            "completionpercentage" => "privacy:metadata:completionpercentage",
            "completiondetails" => "privacy:metadata:completiondetails",
            "lastviewed" => "privacy:metadata:lastviewed",
            "details" => "privacy:metadata:details",
        ], "privacy:metadata:flexbook_completion");

        $collection->add_database_table("flexbook_log", [
            "userid" => "privacy:metadata:userid",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
            "completionid" => "privacy:metadata:completionid",
            "annotationid" => "privacy:metadata:annotationid",
            "attachments" => "privacy:metadata:attachments",
            "intg1" => "privacy:metadata:intg1",
            "intg2" => "privacy:metadata:intg2",
            "intg3" => "privacy:metadata:intg3",
            "intg4" => "privacy:metadata:intg4",
            "intg5" => "privacy:metadata:intg5",
            "intg6" => "privacy:metadata:intg6",
            "char1" => "privacy:metadata:char1",
            "char2" => "privacy:metadata:char2",
            "char3" => "privacy:metadata:char3",
            "char4" => "privacy:metadata:char4",
            "char5" => "privacy:metadata:char5",
            "char6" => "privacy:metadata:char6",
            "text1" => "privacy:metadata:text1",
            "text2" => "privacy:metadata:text2",
            "text3" => "privacy:metadata:text3",
        ], "privacy:metadata:flexbook_log");

        /* The scheduled reconciler's retry list: a learner whose merge failed, in an activity, to be tried again.
           The table's other rows (the reconciler's cursor and watermarks) hold no user. Nothing is exported for
           it: an entry says only that the learner's completion rows, which are exported, await a merge, and it
           lives for a few nightly runs at most. */
        $collection->add_database_table(reconciler_state::TABLE, [
            'userid' => 'privacy:metadata:userid',
            'cmid' => 'privacy:metadata:reconcile:cmid',
            'name' => 'privacy:metadata:reconcile:name',
            'value' => 'privacy:metadata:reconcile:value',
            'timemodified' => 'privacy:metadata:reconcile:timemodified',
        ], 'privacy:metadata:flexbook_reconcile');

        // Outcome ratings computed from interaction scores live in the gradebook.
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user ID.
     * @return \core_privacy\local\request\contextlist The list of contexts containing user information.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $params = [
            'userid' => $userid,
            'modname' => 'flexbook',
            'contextlevel' => CONTEXT_MODULE,
        ];

        // Completion data.
        $sql = "SELECT ctx.id
                FROM {context} ctx
                JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                JOIN {flexbook} iv ON iv.id = cm.instance
                JOIN {flexbook_completion} ivc ON ivc.cmid = cm.id
                WHERE ivc.userid = :userid";

        $contextlist->add_from_sql($sql, $params);

        // Log data.
        $sql = "SELECT ctx.id
                FROM {context} ctx
                JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                JOIN {flexbook} iv ON iv.id = cm.instance
                JOIN {flexbook_log} ivc ON ivc.cmid = cm.id
                WHERE ivc.userid = :userid";
        $contextlist->add_from_sql($sql, $params);

        // Retry entries of the scheduled reconciler, keyed by course module id like the completion rows.
        $sql = "SELECT ctx.id
                FROM {context} ctx
                JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                JOIN {flexbook_reconcile} r ON r.cmid = cm.id
                WHERE r.userid = :userid";
        $contextlist->add_from_sql($sql, $params);

        return $contextlist;
    }

    /**
     * Get the list of users in the specified context.
     *
     * @param \core_privacy\local\request\userlist $userlist The user list to add users to.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!is_a($context, \context_module::class)) {
            return;
        }

        $params = [
            'instanceid'    => $context->instanceid,
            'modulename'    => 'flexbook',
        ];

        $sql = "SELECT d.userid
                FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                JOIN {flexbook} iv ON iv.id = cm.instance
                JOIN {flexbook_completion} d ON d.cmid = cm.id
                WHERE cm.id = :instanceid";
        $userlist->add_from_sql("userid", $sql, $params);

        $sql = "SELECT d.userid
                FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                JOIN {flexbook} iv ON iv.id = cm.instance
                JOIN {flexbook_log} d ON d.cmid = cm.id
                WHERE cm.id = :instanceid";
        $userlist->add_from_sql("userid", $sql, $params);

        $sql = "SELECT d.userid
                FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                JOIN {flexbook_reconcile} d ON d.cmid = cm.id
                WHERE cm.id = :instanceid AND d.userid > 0";
        $userlist->add_from_sql("userid", $sql, $params);
    }

    /**
     * Export all user data for the specified contextlist.
     *
     * @param \core_privacy\local\request\approved_contextlist $contextlist The approved contextlist.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        // Remove contexts different from CONTEXT_MODULE.
        $contexts = array_reduce($contextlist->get_contexts(), function ($carry, $context) {
            if ($context->contextlevel == CONTEXT_MODULE) {
                $carry[] = $context->id;
            }
            return $carry;
        }, []);

        if (empty($contexts)) {
            return;
        }

        $user = $contextlist->get_user();
        $userid = $user->id;

        // Get Flexbook data.
        foreach ($contexts as $contextid) {
            $context = \context::instance_by_id($contextid);
            $data = helper::get_context_data($context, $user);
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);
        }

        [$insql, $inparams] = $DB->get_in_or_equal($contexts, SQL_PARAMS_NAMED);

        // Export completion data.
        $sql = "SELECT c.id AS contextid, ivc.*
                FROM {context} c
                JOIN {course_modules} cm ON cm.id = c.instanceid
                JOIN {flexbook} iv ON iv.id = cm.instance
                JOIN {flexbook_completion} ivc ON ivc.cmid = cm.id
                WHERE ivc.userid = :userid AND
                    c.id $insql";
        $params = array_merge($inparams, ['userid' => $userid]);

        $alldata = [];
        $completiondata = $DB->get_recordset_sql($sql, $params);
        foreach ($completiondata as $data) {
            $alldata[$data->contextid][] = (object)[
                'contextid' => $data->contextid,
                'component' => 'mod_flexbook',
                'itemid' => $data->id,
                'data' => [
                    'userid' => $data->userid,
                    'timecreated' => transform::datetime($data->timecreated),
                    'timecompleted' => transform::datetime($data->timecompleted),
                    'timeended' => transform::datetime($data->timeended),
                    'xp' => $data->xp,
                    'completeditems' => $data->completeditems,
                    'completionpercentage' => $data->completionpercentage,
                    'completiondetails' => $data->completiondetails,
                    'lastviewed' => $data->lastviewed,
                    'details' => $data->details,
                ],
            ];
        }
        $completiondata->close();

        array_walk($alldata, function ($comdata, $contextid) {
            $context = \context::instance_by_id($contextid);
            writer::with_context($context)->export_data(['completion'], (object)[
                'completion' => $comdata,
            ]);
        });

        // Export log data.
        $sql = "SELECT c.id AS contextid, ivl.*
                FROM {context} c
                JOIN {course_modules} cm ON cm.id = c.instanceid
                JOIN {flexbook} iv ON iv.id = cm.instance
                JOIN {flexbook_log} ivl ON ivl.cmid = cm.id
                WHERE ivl.userid = :userid AND
                    c.id $insql";
        $params = array_merge($inparams, ['userid' => $userid]);

        $alldata = [];
        $logdata = $DB->get_recordset_sql($sql, $params);
        foreach ($logdata as $data) {
            $writer = writer::with_context(\context::instance_by_id($data->contextid));
            /* The learner's files are keyed by the log row: an upload, the images of an answer typed in
               an editor, a recording. Each area goes under its own folder, since two areas can hold the
               same file name, and the text that addresses them is rewritten to point there. The folder
               name is not a bare number: core's writer prefixes a numeric subcontext with "_" where it
               writes files but not where it rewrites links, so the two would name different folders. */
            $folder = ['log', 'answer_' . $data->id];
            foreach (\mod_flexbook\util::LOG_FILEAREAS as $area) {
                $writer->export_area_files(array_merge($folder, [$area]), 'mod_flexbook', $area, $data->id);
            }
            $texts = [];
            foreach (['text1', 'text2', 'text3'] as $area) {
                $texts[$area] = $data->{$area} === null ? null : $writer->rewrite_pluginfile_urls(
                    array_merge($folder, [$area]),
                    'mod_flexbook',
                    $area,
                    $data->id,
                    $data->{$area}
                );
            }
            $alldata[$data->contextid][] = (object)[
                'contextid' => $data->contextid,
                'component' => 'mod_flexbook',
                'itemid' => $data->id,
                'data' => [
                    'userid' => $data->userid,
                    'timecreated' => transform::datetime($data->timecreated),
                    'timemodified' => transform::datetime($data->timemodified),
                    'completionid' => $data->completionid,
                    'annotationid' => $data->annotationid,
                    'attachments' => $data->attachments,
                    'intg1' => $data->intg1,
                    'intg2' => $data->intg2,
                    'intg3' => $data->intg3,
                    'intg4' => $data->intg4,
                    'intg5' => $data->intg5,
                    'intg6' => $data->intg6,
                    'char1' => $data->char1,
                    'char2' => $data->char2,
                    'char3' => $data->char3,
                    'char4' => $data->char4,
                    'char5' => $data->char5,
                    'char6' => $data->char6,
                    'text1' => $texts['text1'],
                    'text2' => $texts['text2'],
                    'text3' => $texts['text3'],
                ],
            ];
        }
        $logdata->close();

        array_walk($alldata, function ($logdata, $contextid) {
            $context = \context::instance_by_id($contextid);
            writer::with_context($context)->export_data([
                'log',
            ], (object)[
                'log' => $logdata,
            ]);
        });
    }

    /**
     * Delete all user data for the specified context.
     *
     * @param \context $context The context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if (!is_a($context, \context_module::class)) {
            return;
        }

        /* One lock per learner, taken by the shared helper. The lock is per (course module, user),
           so a whole activity's worth cannot be held at once; what it buys is that a learner whose
           save is in flight cannot commit their log row after the erasure and leave personal data
           behind for the next reader to find. */
        $sql = "SELECT DISTINCT userid
                  FROM {flexbook_completion}
                 WHERE cmid = :cmid
                 UNION
                SELECT DISTINCT userid
                  FROM {flexbook_log}
                 WHERE cmid = :logcmid";
        // From the primary: a learner the replica has not seen yet would keep their data past the erasure.
        $userids = \mod_flexbook\util::read_from_primary(
            function () use ($DB, $sql, $context) {
                return $DB->get_fieldset_sql($sql, ['cmid' => $context->instanceid, 'logcmid' => $context->instanceid]);
            },
            'flexbook_completion',
            'flexbook_log'
        );
        foreach ($userids as $userid) {
            \mod_flexbook\util::delete_user_data_for_cm($context->instanceid, $userid);
        }
        // The retry list keys by course module id too, so a module context of another plugin matches no entry.
        reconciler_state::forget_learners([(int) $context->instanceid]);
    }

    /**
     * Delete data for users in the approved user list.
     *
     * @param \core_privacy\local\request\approved_userlist $userlist The approved user list.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if (!is_a($context, \context_module::class)) {
            return;
        }

        // Under each learner's own completion lock, so a save already in flight cannot write their
        // data back after the erasure meant to remove it.
        foreach ($userlist->get_userids() as $userid) {
            \mod_flexbook\util::delete_user_data_for_cm($context->instanceid, $userid);
        }
        reconciler_state::forget_learners([(int) $context->instanceid], $userlist->get_userids());
    }

    /**
     * Delete all user data for the specified contextlist.
     *
     * @param \core_privacy\local\request\approved_contextlist $contextlist The approved contextlist.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;

        // Under the learner's own completion lock in each activity, for the reason given on
        // \mod_flexbook\util::delete_user_data_for_cm().
        $cmids = [];
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_MODULE) {
                continue;
            }
            \mod_flexbook\util::delete_user_data_for_cm($context->instanceid, $userid);
            $cmids[] = (int) $context->instanceid;
        }
        reconciler_state::forget_learners($cmids, [(int) $userid]);
    }
}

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
 * Structure step to restore one Flexbook activity
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_flexbook_activity_structure_step extends restore_activity_structure_step {
    /** @var array The progress row restored for each learner: user id => [row id, [completion percentage, XP]]. */
    private $restoredprogress = [];

    /**
     * Structure step to restore one flexbook activity
     *
     * @return array
     */
    protected function define_structure() {

        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('flexbook', '/activity/flexbook');
        $paths[] = new restore_path_element('annotationitems', '/activity/flexbook/items/item');
        if ($userinfo) {
            $paths[] = new restore_path_element('completiondata', '/activity/flexbook/completiondata/completion');
            $paths[] = new restore_path_element('logdata', '/activity/flexbook/logdata/log');
        }

        // Return the paths wrapped into standard activity structure.
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process a flexbook restore
     *
     * @param array $data
     * @return void
     */
    protected function process_flexbook($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->course = $this->get_courseid();

        // Insert the flexbook record.
        $newitemid = $DB->insert_record('flexbook', $data);
        // Immediately after inserting "activity" record, call this.
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process a annotationitem restore
     *
     * @param array $data
     * @return void
     */
    protected function process_annotationitems($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $oldcourseid = $data->courseid;
        $data->timecreated = time();
        $data->timemodified = time();
        $data->courseid = $this->get_courseid();
        $data->cmid = $this->task->get_moduleid();
        $data->annotationid = $this->get_new_parentid('flexbook');
        $data->contextid = $this->task->get_contextid();
        if ($data->contentid) {
            $data->contentid = $this->restore_content_bank_item($data, (int) $oldcourseid);
        }
        foreach (['char1', 'char2', 'char3'] as $charfield) {
            if (property_exists($data, $charfield) && $data->$charfield === 'null') {
                $data->$charfield = null;
            }
        }
        $this->normalize_numeric_fields($data, 'flexbook_items');
        $newitemid = $DB->insert_record('flexbook_items', $data);
        $this->set_mapping('annotationitems', $oldid, $newitemid, true);
    }

    /**
     * The content bank item an interaction points at once restored, or null when there is none.
     *
     * In order: the same file already in the target course's bank (a course restore, whose own
     * content bank step ran first) when the restoring user may use that item, an item an earlier
     * interaction of this restore already created, a new item built from the backup, and the
     * original item where this site still has it and the restoring user may use it from the target
     * course. Anything else is cleared rather than kept: an id taken from the backup names whatever
     * item carries that number here, which on another site is somebody else's.
     *
     * Only an item that lived in the source course's context is rebuilt, because the backup carries
     * the files of that context alone; asking for another context's files throws
     * unknown_context_mapping and abandons the whole restore.
     *
     * @param stdClass $data The interaction row as read from the backup.
     * @param int $oldcourseid The course the backup was taken from.
     * @return int|null The content bank item id to store.
     */
    protected function restore_content_bank_item(stdClass $data, int $oldcourseid): ?int {
        global $DB;

        $coursecontextid = context_course::instance($this->get_courseid())->id;
        // The hash comes from the backup, and the empty string's hash is every directory entry's and every empty
        // file's, so it names no item; a match is also bound only to an item the restoring user may use. A
        // refused match falls through to the cases below.
        $hash = (string) ($data->cbfilecontenthash ?? '');
        $file = false;
        if ($hash !== '' && $hash !== sha1('')) {
            $file = $DB->get_record_select(
                'files',
                'contenthash = :contenthash AND contextid = :contextid AND component = :component
                    AND filearea = :filearea AND filename <> :dir',
                [
                    'contenthash' => $hash,
                    'contextid' => $coursecontextid,
                    'component' => 'contentbank',
                    'filearea' => 'public',
                    'dir' => '.',
                ],
                'itemid',
                IGNORE_MULTIPLE
            );
        }
        if (
            $file
            && \ivplugin_contentbank\main::can_use_content(
                (int) $file->itemid,
                (int) $this->get_courseid(),
                (int) $this->task->get_userid()
            )
        ) {
            return (int) $file->itemid;
        }

        // Interactions might use the same content bank item; it is restored once.
        $exist = $this->get_mappingid('cbcontent', $data->contentid);
        if ($exist) {
            return (int) $exist;
        }

        $samecourse = $oldcourseid == $this->get_courseid() && $this->task->is_samesite();
        $incoursecontext = (int) ($data->cbcontextid ?? 0) === (int) $this->task->get_info()->original_course_contextid;
        if (!$samecourse && isset($data->cbname) && $incoursecontext) {
            $cbdata = new stdClass();
            $cbdata->usercreated = $this->restore_content_author($data->cbusercreated ?? 0);
            $cbdata->usermodified = $this->restore_content_author($data->cbusermodified ?? 0);
            $cbdata->contextid = $coursecontextid;
            $cbdata->instanceid = $data->cbinstanceid;
            $cbdata->configdata = $data->cbconfigdata;
            $cbdata->contenttype = $data->cbcontenttype ?? 'contenttype_h5p';
            $cbdata->timecreated = time();
            $cbdata->timemodified = time();
            $cbdata->name = $data->cbname;
            $newcontentid = $DB->insert_record('contentbank_content', $cbdata);
            $this->set_mapping('cbcontent', $data->contentid, $newcontentid, true, $data->cbcontextid);

            // Restores the files of files.xml that match these parameters.
            $this->add_related_files('contentbank', 'public', 'cbcontent', $data->cbcontextid);
            return (int) $newcontentid;
        }

        // Scope alone is not enough: the restoring user must be allowed to pick the item in the editor.
        if (
            $this->task->is_samesite()
            && \ivplugin_contentbank\main::can_use_content(
                (int) $data->contentid,
                (int) $this->get_courseid(),
                (int) $this->task->get_userid()
            )
        ) {
            return (int) $data->contentid;
        }
        return null;
    }

    /**
     * The user to record as the author of a content bank item this restore creates.
     *
     * The rule of core's own content bank restore: a backup without user data maps no users, so on
     * this site the original id stands and on another the restoring user takes it, rather than an
     * id of 0 that matches nobody.
     *
     * @param int|string|null $olduserid The author id recorded in the backup.
     * @return int
     */
    protected function restore_content_author($olduserid): int {
        $olduserid = (int) $olduserid;
        $userid = $olduserid ? $this->get_mappingid('user', $olduserid) : false;
        if ($userid) {
            return (int) $userid;
        }
        return $this->task->is_samesite() && $olduserid ? $olduserid : (int) $this->task->get_userid();
    }

    /**
     * The completed item ids of one completion row, mapped to the restored interactions.
     *
     * A column that is NULL or not a JSON list restores as an empty list rather than failing.
     *
     * @param string|null $json The completeditems column from the backup.
     * @return array The new item ids, as strings, as save_progress() stores them.
     */
    protected function restore_completed_items(?string $json): array {
        $olditems = json_decode((string) $json, true);
        $newitems = [];
        foreach (is_array($olditems) ? $olditems : [] as $olditemid) {
            $newitemid = is_scalar($olditemid) ? $this->get_mappingid('annotationitems', $olditemid) : false;
            if ($newitemid) {
                $newitems[] = strval($newitemid);
            }
        }
        return $newitems;
    }

    /**
     * The completion details of one completion row, each re-keyed to its restored interaction.
     *
     * A detail that does not decode, has no id, or names an interaction this restore did not bring is
     * left out. Rows written before the completion lock can list an item as completed with no detail
     * for it, so that is ordinary, and it must not abort the restore.
     *
     * @param string|null $json The completiondetails column from the backup.
     * @return array The details as JSON strings, the shape save_progress() stores.
     */
    protected function restore_completion_details(?string $json): array {
        $olddetails = json_decode((string) $json, true);
        $newdetails = [];
        foreach (is_array($olddetails) ? $olddetails : [] as $encoded) {
            // Stored as JSON strings; an older shape kept the details as objects.
            $detail = is_array($encoded) ? (object) $encoded : json_decode((string) (is_scalar($encoded) ? $encoded : ''));
            if (!is_object($detail) || !isset($detail->id) || !is_scalar($detail->id)) {
                continue;
            }
            $newitemid = $this->get_mappingid('annotationitems', $detail->id);
            if (!$newitemid) {
                continue;
            }
            $detail->id = $newitemid;
            $newdetails[] = json_encode($detail);
        }
        return $newdetails;
    }

    /**
     * Store one learner's progress row, one per learner.
     *
     * A backup taken before (cmid, userid) was unique can hold two rows for a learner, and two users of a backup can be
     * the same user here. The row that shows more progress is the one kept, and the logs of both follow it.
     *
     * @param \stdClass $data The row, with this site's ids.
     * @return int The id of the learner's row.
     */
    private function store_progress(\stdClass $data): int {
        global $DB;
        $userid = (int) $data->userid;
        $progress = [(int) ($data->completionpercentage ?? 0), (float) ($data->xp ?? 0)];
        if (!isset($this->restoredprogress[$userid])) {
            $id = (int) $DB->insert_record('flexbook_completion', $data);
        } else {
            [$id, $stored] = $this->restoredprogress[$userid];
            if ($progress <= $stored) {
                return $id;
            }
            $data->id = $id;
            $DB->update_record('flexbook_completion', $data);
        }
        $this->restoredprogress[$userid] = [$id, $progress];
        return $id;
    }

    /**
     * Process a completion data restore
     *
     * @param array $data
     * @return void
     */
    protected function process_completiondata($data) {
        $data = (object)$data;
        $oldid = $data->id;
        // The cmid column holds a course_modules.id, not the new instance id, and courseid is a
        // declared foreign key that was carrying the source site's course id into the destination.
        $data->cmid = $this->task->get_moduleid();
        $data->courseid = $this->get_courseid();
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            // A user this restore could not map: nobody's progress, and a second one would be refused as a duplicate.
            return;
        }

        $data->completeditems = json_encode($this->restore_completed_items($data->completeditems ?? null));
        $data->completiondetails = json_encode($this->restore_completion_details($data->completiondetails ?? null));

        if (!empty($data->lastviewed) && $data->lastviewed != 'endscreen' && $data->lastviewed != '0') {
            $mappedlastviewed = $this->get_mappingid('annotationitems', $data->lastviewed);
            if ($mappedlastviewed) {
                $data->lastviewed = $mappedlastviewed;
            }
        }

        $olddetails = json_decode((string) $data->details, true);
        if (is_array($olddetails)) {
            if (isset($olddetails['timespent']) && is_array($olddetails['timespent'])) {
                $newtimespent = [];
                foreach ($olddetails['timespent'] as $olditemid => $time) {
                    if ($olditemid == 'endscreen' || $olditemid == '0') {
                        $newtimespent[$olditemid] = $time;
                        continue;
                    }
                    $newitemid = $this->get_mappingid('annotationitems', $olditemid);
                    if ($newitemid) {
                        $newtimespent[$newitemid] = $time;
                    }
                }
                $olddetails['timespent'] = $newtimespent;
            }
            if (isset($olddetails['views']) && is_array($olddetails['views'])) {
                $newviews = [];
                foreach ($olddetails['views'] as $olditemid => $view) {
                    if ($olditemid == 'endscreen' || $olditemid == '0') {
                        $newviews[$olditemid] = $view;
                        continue;
                    }
                    $newitemid = $this->get_mappingid('annotationitems', $olditemid);
                    if ($newitemid) {
                        $newviews[$newitemid] = $view;
                    }
                }
                $olddetails['views'] = $newviews;
            }

            // Handle new format (ID => {t, v}).
            $newdetails = [];
            foreach ($olddetails as $key => $value) {
                if ($key === 'timespent' || $key === 'views') {
                    $newdetails[$key] = $value;
                    continue;
                }
                if ($key == 'endscreen' || $key == '0') {
                    $newdetails[$key] = $value;
                    continue;
                }
                $newitemid = $this->get_mappingid('annotationitems', $key);
                if ($newitemid) {
                    $newdetails[$newitemid] = $value;
                }
            }
            // An object, or the player reads an empty map as a list.
            $data->details = json_encode((object) $newdetails);
        }

        $this->normalize_numeric_fields($data, 'flexbook_completion');
        $newitemid = $this->store_progress($data);
        $this->set_mapping('completiondata', $oldid, $newitemid);
    }

    /**
     * Process a log data restore
     *
     * @param mixed $data
     * @return void
     */
    protected function process_logdata($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        // As above: a course_modules.id, which is what every reader of this column looks up by.
        $data->cmid = $this->task->get_moduleid();
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            // As above: nobody's answers, whose files would follow the mapping set below.
            return;
        }
        $data->annotationid = $this->get_mappingid('annotationitems', $data->annotationid);
        $oldcompletionid = $data->completionid;
        $data->completionid = $this->get_mappingid('completiondata', $oldcompletionid);

        // Decode @@ANNOID=xxx@@ in text fields.
        $data->text1 = $data->text1 ? $this->decode_text($data->text1) : $data->text1;
        $data->text2 = $data->text2 ? $this->decode_text($data->text2) : $data->text2;
        $data->text3 = $data->text3 ? $this->decode_text($data->text3) : $data->text3;
        $newitemid = $DB->insert_record('flexbook_log', $data);
        $this->set_mapping('logdata', $oldid, $newitemid, true);
    }

    /**
     * Decodes the given text.
     *
     * @param string $text The text to be decoded.
     * @return string The decoded text.
     */
    protected function decode_text($text) {
        /* Every column this is called on is nullable, and eight of the call sites pass one straight
           through. Returning the value untouched keeps a NULL a NULL rather than storing an empty
           string, which casting would have done. */
        if ($text === null || $text === '') {
            return $text;
        }
        // Annotation id.
        $search = '/@@ANNOID#([0-9]+)/';
        $text = preg_replace_callback($search, function ($matches) {
            return '@@ANNOID#' . $this->get_mappingid('annotationitems', $matches[1]);
        }, $text);
        // Interactive video instance id.
        $search = '/@@INSTANCEID#([0-9]+)/';
        $text = preg_replace_callback($search, function ($matches) {
            return '@@INSTANCEID#' . $this->get_mappingid('flexbook', $matches[1]);
        }, $text);
        // Course module id.
        $search = '/@@CMID#([0-9]+)/';
        $text = preg_replace_callback($search, function ($matches) {
            return '@@CMID#' . $this->get_mappingid('course_module', $matches[1]);
        }, $text);
        // Course id.
        $search = '/@@COURSEID#([0-9]+)/';
        $text = preg_replace_callback($search, function ($matches) {
            return '@@COURSEID#' . $this->get_mappingid('course', $matches[1]);
        }, $text);
        // User id.
        $search = '/@@UID#([0-9]+)/';
        $text = preg_replace_callback($search, function ($matches) {
            return '@@UID#' . $this->get_mappingid('user', $matches[1]);
        }, $text);
        // Log id.
        $search = '/@@LOGID#([0-9]+)/';
        $text = preg_replace_callback($search, function ($matches) {
            return '@@LOGID#' . $this->get_mappingid('logdata', $matches[1]);
        }, $text);

        return $text;
    }

    /**
     * Normalize numeric fields from backup XML before insert.
     *
     * Backup exports may contain decimal strings (e.g. "0.00"). PostgreSQL integer/bigint
     * columns reject those literals, while numeric columns expect real numbers not strings.
     *
     * @param stdClass $data Row about to be inserted.
     * @param string $table Table name without prefix.
     */
    protected function normalize_numeric_fields(\stdClass $data, string $table): void {
        global $DB;

        static $columncache = [];
        if (!isset($columncache[$table])) {
            $columncache[$table] = $DB->get_columns($table);
        }
        $columns = $columncache[$table];

        foreach (['timestamp', 'xp'] as $field) {
            if (!property_exists($data, $field) || $data->$field === null || $data->$field === '') {
                continue;
            }
            if (!isset($columns[$field])) {
                continue;
            }
            $value = (float) $data->$field;
            if ($columns[$field]->meta_type === 'I') {
                $data->$field = (int) round($value);
            } else {
                $data->$field = $value;
            }
        }
    }

    /**
     * Actions to be executed after the restore is completed
     */
    protected function after_execute() {
        global $DB;

        // Re-map the sequence field.
        $flexbookid = $this->get_new_parentid('flexbook');
        if ($flexbook = $DB->get_record('flexbook', ['id' => $flexbookid])) {
            $sequence = $flexbook->sequence;
            if (!empty($sequence)) {
                $oldids = explode(',', $sequence);
                $newids = [];
                foreach ($oldids as $oldid) {
                    $newid = $this->get_mappingid('annotationitems', $oldid);
                    if ($newid) {
                        $newids[] = $newid;
                    }
                }
                $flexbook->sequence = implode(',', $newids);
                $DB->update_record('flexbook', $flexbook);
            }
        }

        // Decode placeholders in annotation items.
        $items = $DB->get_records('flexbook_items', ['annotationid' => $flexbookid]);
        foreach ($items as $item) {
            $item->content = $this->decode_text($item->content);
            $item->advanced = $this->decode_text($item->advanced);
            // Outcome links point at the outcomes of the source course; follow them to the
            // restored ones, dropping any that did not come across.
            $item->advanced = \mod_interactivevideo\local\outcome_mapping::remap_for_restore($item->advanced, function ($oldid) {
                return (int) $this->get_mappingid('outcome', $oldid);
            });
            $item->text1 = $this->decode_text($item->text1);
            $item->text2 = $this->decode_text($item->text2);
            $item->text3 = $this->decode_text($item->text3);
            $item->char1 = $this->decode_text($item->char1);
            $item->char2 = $this->decode_text($item->char2);
            $item->char3 = $this->decode_text($item->char3);

            $DB->update_record('flexbook_items', $item);
        }

        // Add flexbook related files, no need to match by itemname (just internally handled context).
        $this->add_related_files('mod_flexbook', 'intro', null);
        $this->add_related_files('mod_flexbook', 'endscreentext', null);
        $this->add_related_files('mod_flexbook', 'posterimage', null);
        $this->add_related_files('mod_flexbook', 'content', 'annotationitems');
        $this->add_related_files('mod_flexbook', 'itext1', 'annotationitems');
        $this->add_related_files('mod_flexbook', 'itext2', 'annotationitems');
        $this->add_related_files('mod_flexbook', 'itext3', 'annotationitems');
        $this->add_related_files('mod_flexbook', 'asset', 'annotationitems');
        $this->add_related_files('mod_flexbook', 'text1', 'logdata');
        $this->add_related_files('mod_flexbook', 'text2', 'logdata');
        $this->add_related_files('mod_flexbook', 'text3', 'logdata');
        $this->add_related_files('mod_flexbook', 'attachments', 'logdata');
    }

    /**
     * Forget a list of interactions read before the links in them were decoded.
     *
     * @return void
     */
    protected function after_restore() {
        \mod_flexbook\util::invalidate_items_cache($this->task->get_moduleid());
    }
}

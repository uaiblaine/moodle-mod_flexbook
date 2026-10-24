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
 * Data generator for mod_flexbook
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Data generator for mod_flexbook.
 *
 * The tests already had tests/fixtures/flexbook_fixture.php, which inserts the course module and
 * the instance by hand. That was written because this file did not exist, and it deliberately
 * bypasses flexbook_add_instance() — so the grade item, the calendar event and the file areas that
 * function creates were exercised by nothing at all. This generator goes the whole way through
 * add_moduleinfo(), which is what a real activity creation does; the fixture stays for the tests
 * that want a cheap row without that machinery.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_flexbook_generator extends testing_module_generator {
    /** @var int How many interactions this generator has created, for default titles. */
    protected $interactioncount = 0;

    /**
     * Reset the counters. Called by the data-reset code only; do not call from a test.
     *
     * @return void
     */
    public function reset() {
        $this->interactioncount = 0;
        parent::reset();
    }

    /**
     * Create a Flexbook activity.
     *
     * @param array|stdClass|null $record Values for the {flexbook} record, plus anything mod_form accepts.
     * @param array|null $options General course-module options.
     * @return stdClass The instance record with its cmid attached.
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;

        /*
         * flexbook_add_instance() reads ->endscreentext without checking it is set and treats it as
         * the editor element mod_form declares, so it has to arrive in that shape. Passing a bare
         * string instead reaches an offset read on a string, which empty() happens to swallow --
         * the instance is created but the endscreen text is silently discarded.
         *
         * The itemid has to be a real draft area, not 0. add_instance only persists the text inside
         * an `if (!empty($moduleinstance->text['itemid']))` branch, so a zero itemid stores an empty
         * endscreen and reports success. The browser always posts one; a generator has to allocate it.
         */
        if (!isset($record->endscreentext)) {
            $record->endscreentext = '';
        }

        $defaults = [
            'type' => 'flexbook',
            'displayasstartscreen' => 0,
            'completionpercentage' => 0,
            'grade' => 0,
            'extendedcompletion' => '{}',
            'sequence' => '',
        ];
        foreach ($defaults as $field => $value) {
            if (!isset($record->$field)) {
                $record->$field = $value;
            }
        }

        $restore = null;
        if (is_string($record->endscreentext)) {
            $text = $record->endscreentext;
            $itemid = 0;
            if ($text !== '') {
                // The draft area is allocated to a user and read back as that same user inside
                // add_instance, so the borrowed account has to stay for the whole call.
                $restore = $this->borrow_admin_if_nobody_is_logged_in();
                $itemid = file_get_unused_draft_itemid();
            }
            $record->endscreentext = ['text' => $text, 'format' => FORMAT_HTML, 'itemid' => $itemid];
        }

        try {
            return parent::create_instance($record, (array) $options);
        } finally {
            if ($restore !== null) {
                \core\session\manager::set_user($restore);
            }
        }
    }

    /**
     * Log in as the admin when nothing is logged in, so a draft file area can be used.
     *
     * Draft areas belong to a user, so file_get_unused_draft_itemid() throws "No guests here!" and
     * file_save_draft_area_files() throws "Invalid user" when nothing is logged in -- which is the
     * normal state before a test's first setUser(). The caller restores what this returns.
     *
     * @return \stdClass|null The user to put back afterwards, or null when nothing was changed.
     */
    protected function borrow_admin_if_nobody_is_logged_in(): ?\stdClass {
        global $USER;

        if (isloggedin() && !isguestuser()) {
            return null;
        }

        $original = $USER;
        \core\session\manager::set_user(get_admin());

        return $original;
    }

    /**
     * Create one interaction inside a Flexbook activity.
     *
     * The two id columns are the trap this plugin is built around, so this method takes one id and
     * derives both rather than letting a caller supply them separately. `cmid` on {flexbook_items}
     * is a course_modules id and `annotationid` is the {flexbook} instance id, which is the
     * opposite of what the same column names mean in mod_interactivevideo.
     *
     * @param array|stdClass|null $record Values for the {flexbook_items} record. Requires flexbookid.
     * @param array|null $options Unused; present to match the generator convention.
     * @return stdClass The interaction record.
     * @throws coding_exception When no flexbookid is given.
     */
    public function create_interaction($record = null, ?array $options = null) {
        global $DB;

        $record = (object) (array) $record;
        $this->interactioncount++;

        if (empty($record->flexbookid)) {
            throw new coding_exception('Interaction generator requires $record->flexbookid');
        }

        $flexbookid = (int) $record->flexbookid;
        unset($record->flexbookid);

        $cm = get_coursemodule_from_instance('flexbook', $flexbookid, 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);

        // Forced from the course module, never accepted, so a generated row cannot contradict itself.
        $record->cmid = (int) $cm->id;
        $record->annotationid = $flexbookid;
        $record->courseid = (int) $cm->course;
        $record->contextid = (int) $context->id;

        $defaults = [
            'timecreated' => time(),
            'timemodified' => time(),
            'timestamp' => 0,
            'title' => 'Interaction ' . $this->interactioncount,
            'content' => '',
            'xp' => 10,
            'displayoptions' => 'popup',
            'type' => 'richtext',
            'hascompletion' => 1,
            'completiontracking' => 'manual',
        ];
        foreach ($defaults as $field => $value) {
            if (!isset($record->$field)) {
                $record->$field = $value;
            }
        }

        $record->id = (int) $DB->insert_record('flexbook_items', $record);

        /*
         * Both the editor and the player order the interactions by {flexbook}.sequence and drop any
         * row it does not list, so an interaction left out of it exists in the database and is shown
         * nowhere. Placed as {@see \mod_flexbook\util::create_instance()} places a new one: a global
         * interaction at the top, any other at the end.
         */
        \mod_flexbook\util::modify_sequence($flexbookid, function (array $sequence) use ($record) {
            if (\mod_flexbook\util::is_global_item($record)) {
                array_unshift($sequence, $record->id);
            } else {
                $sequence[] = $record->id;
            }
            return $sequence;
        });

        // The player reads its interactions through this cache, keyed by course module id.
        \mod_flexbook\util::invalidate_items_cache($record->cmid);

        return $record;
    }

    /**
     * Create an interaction as the activity's content, for the generic content generator.
     *
     * @param stdClass $instance The Flexbook instance.
     * @param array|stdClass $record Values for the interaction.
     * @return stdClass The interaction record.
     */
    public function create_content($instance, $record = []) {
        $record = (array) $record + ['flexbookid' => $instance->id];
        return $this->create_interaction($record);
    }

    /**
     * Create an interaction on an instance, with the signature the outcome tests call.
     *
     * The same row as create_interaction(), which owns the id derivation; this only adapts the
     * signature, so both id columns are still taken from the course module and never from $record.
     *
     * @param stdClass $instance The instance returned by create_instance().
     * @param array $record Field overrides, most usefully xp, completiontracking and advanced.
     * @return stdClass The created interaction record.
     */
    public function create_item(stdClass $instance, array $record = []): stdClass {
        return $this->create_interaction(['flexbookid' => $instance->id] + $record);
    }
}

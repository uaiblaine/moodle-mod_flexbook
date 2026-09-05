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

namespace mod_flexbook\tests\fixtures;

/**
 * Build real Flexbook activities and interactions for the tests.
 *
 * This mirrors what testing_module_generator does — precreate the course module, insert the
 * instance, point the course module at it — without the mod_form/add_instance path.
 * tests/generator/lib.php exists now and goes the whole way through add_moduleinfo(); this trait
 * stays for the tests that only need a cheap row to point at (see the generator's own docblock).
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait flexbook_fixture {
    /**
     * Make every installed content type usable for the duration of the test.
     *
     * The fixtures write interactions of type 'richtext', and since the activation enforcement
     * landed, util::require_usable_type() refuses any type the site's stored enablecontenttypes
     * does not list. That is a real state and not a hypothetical one: the m502 stack stores a list
     * without ivplugin_richtext, so without this the suite passes or fails according to whichever
     * site it happens to run on -- green under `mdl ci`, where the computed default lists every
     * installed type, and red on the stack. resetAfterTest() restores the stored value.
     *
     * A test that wants a type NOT to be usable sets the config itself afterwards; this only
     * removes the ambient dependency.
     *
     * @return void
     */
    protected function enable_all_contenttypes(): void {
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled(),
            'mod_flexbook'
        );
    }

    /**
     * Create a Flexbook activity with its course module.
     *
     * @param array $overrides Field values to override on the {flexbook} record.
     * @param \stdClass|null $course Course to add the activity to. A new one is created when null.
     * @param array $cmoverrides Field values to override on the {course_modules} record, e.g. completion tracking.
     * @return \stdClass The instance record, plus cmid, courseid and contextid.
     */
    protected function create_flexbook(array $overrides = [], ?\stdClass $course = null, array $cmoverrides = []): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $this->enable_all_contenttypes();

        $course = $course ?? $this->getDataGenerator()->create_course();
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'flexbook'], MUST_EXIST);

        $cmid = $DB->insert_record('course_modules', (object) array_merge([
            'course' => $course->id,
            'module' => $moduleid,
            'instance' => 0,
            'section' => 0,
            'idnumber' => '',
            'added' => time(),
            'visible' => 1,
            'completion' => 0,
        ], $cmoverrides));
        course_add_cm_to_section($course->id, $cmid, 0, null, 'flexbook');

        $instance = (object) array_merge([
            'course' => $course->id,
            'name' => 'Flexbook',
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'timecreated' => time(),
            'timemodified' => time(),
            'type' => 'flexbook',
            'endscreentext' => '',
            'displayasstartscreen' => 0,
            'completionpercentage' => 0,
            'grade' => 0,
            'displayoptions' => json_encode([]),
            'extendedcompletion' => '{}',
            'sequence' => '',
        ], $overrides);
        $instance->id = $DB->insert_record('flexbook', $instance);
        $DB->set_field('course_modules', 'instance', $instance->id, ['id' => $cmid]);
        rebuild_course_cache($course->id, true);

        $instance->cmid = (int) $cmid;
        $instance->courseid = (int) $course->id;
        $instance->contextid = (int) \context_module::instance($cmid)->id;
        return $instance;
    }

    /**
     * Create one interaction in a Flexbook activity.
     *
     * @param \stdClass $flexbook An instance as returned by create_flexbook().
     * @param array $overrides Field values to override on the {flexbook_items} record.
     * @return \stdClass The item record.
     */
    protected function create_item(\stdClass $flexbook, array $overrides = []): \stdClass {
        global $DB;

        $item = (object) array_merge([
            'timecreated' => time(),
            'timemodified' => time(),
            'courseid' => $flexbook->courseid,
            'cmid' => $flexbook->cmid,
            'annotationid' => $flexbook->id,
            'timestamp' => 0,
            'title' => 'Page',
            'content' => '',
            'xp' => 10,
            'displayoptions' => 'popup',
            'type' => 'richtext',
            'hascompletion' => 1,
            'completiontracking' => 'manual',
            'contextid' => $flexbook->contextid,
        ], $overrides);
        $item->id = (int) $DB->insert_record('flexbook_items', $item);
        \mod_flexbook\util::invalidate_items_cache($flexbook->cmid);
        return $item;
    }

    /**
     * The completion details payload the player sends when an interaction is marked done.
     *
     * @param int $itemid The interaction id.
     * @param float $xp The XP the client claims for it.
     * @param bool $hasdetails Whether a log row should be written alongside.
     * @return string The JSON payload.
     */
    protected function completion_details($itemid, $xp = 10, $hasdetails = false): string {
        return json_encode([
            'id' => $itemid,
            'xp' => $xp,
            'percent' => 1,
            'hasDetails' => $hasdetails,
            'timecompleted' => time() * 1000,
        ]);
    }
}

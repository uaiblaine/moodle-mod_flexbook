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

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;

/**
 * A course's own configuration of the activity does not outlive the course.
 *
 * The course settings row, its cached copy, the interaction defaults and the course-context end screen files are
 * keyed by the course alone, with no course module, so deleting the activities does not reach them.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(local\course_configuration::class, 'delete')]
#[CoversMethod(local\course_configuration::class, 'delete_orphaned')]
#[CoversMethod(hook_callbacks::class, 'delete_course_configuration')]
#[CoversFunction('xmldb_flexbook_upgrade')]
final class course_deletion_cleanup_test extends \advanced_testcase {
    /**
     * A course with one activity, a settings row read into the cache, two interaction defaults and a file in the
     * course-context area the settings form writes.
     *
     * @return \stdClass The course.
     */
    private function seed_course(): \stdClass {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->get_plugin_generator('mod_flexbook')->create_instance(['course' => $course->id]);

        $DB->insert_record('flexbook_settings', (object) [
            'courseid' => $course->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'completionpercentage' => 80,
        ]);
        // Read once, so the settings cache holds the row.
        $this->assertEquals(80, util::get_course_settings((int) $course->id)->completionpercentage);

        util::save_defaults([
            ['courseid' => $course->id, 'type' => 'richtext', 'xp' => 5],
            ['courseid' => $course->id, 'type' => 'skipsegment', 'xp' => 0],
        ]);

        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'mod_flexbook',
            'filearea' => 'endscreentext',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'endscreen.png',
        ], 'bytes of the end screen');
        return $course;
    }

    /**
     * What the plugin keeps for a course, counted by the course id and its context id.
     *
     * @param int $courseid The course.
     * @param int $contextid The course context, read before the course was deleted.
     * @return array Counts by store, with the cache entry as a bool.
     */
    private function kept(int $courseid, int $contextid): array {
        global $DB;
        return [
            'settings' => $DB->count_records('flexbook_settings', ['courseid' => $courseid]),
            'defaults' => $DB->count_records('flexbook_defaults', ['courseid' => $courseid]),
            'cached' => \cache::make('mod_flexbook', 'fb_settings')->get($courseid) !== false,
            'files' => $DB->count_records_select(
                'files',
                "contextid = :contextid AND component = :component AND filename <> '.'",
                ['contextid' => $contextid, 'component' => 'mod_flexbook']
            ),
        ];
    }

    /**
     * Deleting a course through core removes its settings, their cached copy, its defaults and its files; another
     * course keeps all four.
     *
     * The other course is the control: a delete that ignored the course id would empty it too.
     *
     * @return void
     */
    public function test_deleting_the_course_removes_its_configuration(): void {
        $this->resetAfterTest();
        $course = $this->seed_course();
        $other = $this->seed_course();
        $contextid = (int) \context_course::instance($course->id)->id;
        $othercontextid = (int) \context_course::instance($other->id)->id;

        $full = ['settings' => 1, 'defaults' => 2, 'cached' => true, 'files' => 1];
        $this->assertSame($full, $this->kept((int) $course->id, $contextid), 'the fixture');

        delete_course($course, false);

        $this->assertSame(
            ['settings' => 0, 'defaults' => 0, 'cached' => false, 'files' => 0],
            $this->kept((int) $course->id, $contextid)
        );
        $this->assertSame($full, $this->kept((int) $other->id, $othercontextid));
    }

    /**
     * The callback removes the configuration of the course it is handed, before core deletes anything.
     *
     * Entered through the hook object, so the course comes from the hook, the one fact the callback has.
     *
     * @return void
     */
    public function test_the_hook_callback_removes_the_configuration_of_its_course(): void {
        $this->resetAfterTest();
        $course = $this->seed_course();
        $other = $this->seed_course();
        $contextid = (int) \context_course::instance($course->id)->id;

        hook_callbacks::delete_course_configuration(new \core_course\hook\before_course_deleted($course));

        $kept = $this->kept((int) $course->id, $contextid);
        $this->assertSame(['settings' => 0, 'defaults' => 0, 'cached' => false], array_slice($kept, 0, 3));
        $this->assertSame(1, $kept['files'], 'the files go with the context, which core deletes later');
        $this->assertSame(1, $this->kept((int) $other->id, 0)['settings']);
        $this->assertSame(2, $this->kept((int) $other->id, 0)['defaults']);
        $this->assertTrue($this->kept((int) $other->id, 0)['cached']);
    }

    /**
     * The upgrade step removes the rows a course deleted before this version left, and nothing of a live course.
     *
     * Entered through xmldb_flexbook_upgrade() from the version before the step, so the step's call is held too.
     *
     * @return void
     */
    public function test_the_upgrade_removes_rows_whose_course_is_gone(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/flexbook/db/upgrade.php');
        $this->resetAfterTest();
        $live = $this->seed_course();
        $gone = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course}') + 1000;
        $DB->insert_record('flexbook_settings', (object) ['courseid' => $gone, 'completionpercentage' => 10]);
        $DB->insert_record('flexbook_defaults', (object) ['courseid' => $gone, 'type' => 'richtext']);
        $DB->insert_record('flexbook_defaults', (object) ['courseid' => $gone, 'type' => 'skipsegment']);

        set_config('version', 2026112401, 'mod_flexbook');
        ob_start();
        try {
            xmldb_flexbook_upgrade(2026112401);
        } finally {
            ob_end_clean();
        }
        $this->assertEquals(2026112700, get_config('mod_flexbook', 'version'));

        $this->assertSame(0, $DB->count_records('flexbook_settings', ['courseid' => $gone]));
        $this->assertSame(0, $DB->count_records('flexbook_defaults', ['courseid' => $gone]));
        $this->assertSame(1, $DB->count_records('flexbook_settings', ['courseid' => $live->id]));
        $this->assertSame(2, $DB->count_records('flexbook_defaults', ['courseid' => $live->id]));

        // Run again, it finds nothing: the step is safe to repeat.
        $this->assertSame(0, local\course_configuration::delete_orphaned());
    }
}

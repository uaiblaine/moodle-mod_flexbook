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

use PHPUnit\Framework\Attributes\CoversNothing;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/modlib.php');

/**
 * A new activity takes the course's default end screen with its files, not its text alone.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class course_end_screen_default_test extends \advanced_testcase {
    /**
     * The add form offers the text over a draft that holds its image, and the activity saved from it holds the image.
     *
     * @return void
     */
    public function test_the_image_of_the_default_reaches_the_activity(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/mod/flexbook/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablecoursesettings', 1, 'mod_flexbook');
        $course = $this->getDataGenerator()->create_course();
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'mod_flexbook',
            'filearea' => 'endscreentext',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'cup.png',
        ], 'an image');
        $DB->insert_record('flexbook_settings', (object) [
            'courseid' => $course->id,
            'displayoptions' => '{}',
            'displayasstartscreen' => 0,
            'completionpercentage' => 0,
            'extendedcompletion' => '{}',
            'endscreentext' => '<img src="@@PLUGINFILE@@/cup.png">',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $PAGE->set_course($course);

        [, , , $cm, $data] = prepare_new_moduleinfo_data($course, 'flexbook', 0);
        $form = new \mod_flexbook_mod_form($data, 0, $cm, $course);
        $defaults = (array) $data;
        $form->data_preprocessing($defaults);

        $offered = $defaults['endscreentext'];
        $this->assertStringContainsString("/user/draft/{$offered['itemid']}/cup.png", $offered['text']);
        $usercontextid = \context_user::instance($teacher->id)->id;
        $this->assertTrue($fs->file_exists($usercontextid, 'user', 'draft', $offered['itemid'], '/', 'cup.png'));

        // What the form posts back.
        $flexbook = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'endscreentext' => $offered,
        ]);
        $contextid = \context_module::instance($flexbook->cmid)->id;
        $this->assertTrue($fs->file_exists($contextid, 'mod_flexbook', 'endscreentext', 0, '/', 'cup.png'));
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/cup.png">',
            $DB->get_field('flexbook', 'endscreentext', ['id' => $flexbook->id])
        );
    }
}

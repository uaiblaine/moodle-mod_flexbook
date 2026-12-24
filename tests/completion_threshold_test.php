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

use mod_flexbook\completion\custom_completion;
use mod_flexbook\form\settings_form;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * An activity never asks for more than every page: neither from its forms nor from a value stored without them.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'reachable_threshold')]
#[CoversMethod(\mod_flexbook\util::class, 'get_completion_inputs')]
#[CoversMethod(settings_form::class, 'validation')]
final class completion_threshold_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * The settings form of an activity takes 1 to 100 while the condition is on.
     *
     * @return void
     */
    public function test_the_activity_form_takes_1_to_100(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/flexbook/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $PAGE->set_course($course);
        [, , , $cm, $data] = prepare_new_moduleinfo_data($course, 'flexbook', 0);
        $form = new \mod_flexbook_mod_form($data, 0, $cm, $course);
        $refused = function (array $posted) use ($form, $data): bool {
            // What core's part of the validation reads and the form's defaults do not say.
            $rest = [
                'name' => 'Book',
                'instance' => 0,
                'coursemodule' => 0,
                'cmidnumber' => '',
                'availabilityconditionsjson' => '{"op":"&","c":[],"showc":[]}',
            ] + (array) $data;
            return isset($form->validation($posted + $rest, [])['completionpercentagegroup']);
        };

        foreach ([-1 => true, 0 => true, 1 => false, 100 => false, 101 => true] as $percentage => $expected) {
            $posted = ['completionpercentageenabled' => 1, 'completionpercentage' => $percentage];
            $this->assertSame($expected, $refused($posted), $percentage);
        }
        $this->assertFalse($refused(['completionpercentage' => 0]), 'off, the number says nothing');
    }

    /**
     * The course defaults take no more than 100, and empty or 0 for no condition.
     *
     * @return void
     */
    public function test_the_course_defaults_take_up_to_100(): void {
        $form = (new \ReflectionClass(settings_form::class))->newInstanceWithoutConstructor();
        foreach (['' => false, '0' => false, '100' => false, '101' => true, '999' => true] as $percentage => $expected) {
            $errors = $form->validation(['completionpercentage' => (string) $percentage], []);
            $this->assertSame($expected, isset($errors['completionpercentage']), $percentage);
        }
    }

    /**
     * A number above 100 that is already stored is met by finishing every page, and by nothing less.
     *
     * @return void
     */
    public function test_a_stored_number_above_100_can_be_met(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $flexbook = $this->create_flexbook(
            ['completionpercentage' => 150],
            $course,
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $items = [$this->create_item($flexbook), $this->create_item($flexbook)];
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
        $this->assertSame(100, util::get_completion_inputs($flexbook->cmid)['threshold']);

        $state = function (array $done) use ($DB, $flexbook, $learner, $progress): int {
            $DB->set_field('flexbook_completion', 'completeditems', json_encode($done), ['id' => $progress->id]);
            $cm = get_fast_modinfo($flexbook->courseid)->get_cm($flexbook->cmid);
            return (new custom_completion($cm, (int) $learner->id))->get_state('completionpercentage');
        };
        $this->assertSame(COMPLETION_INCOMPLETE, $state([(string) $items[0]->id]));
        $this->assertSame(COMPLETION_COMPLETE, $state([(string) $items[0]->id, (string) $items[1]->id]));
    }
}

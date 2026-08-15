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

use mod_flexbook\form\base_form;
use mod_flexbook\tests\fixtures\flexbook_fixture;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests that the interaction form authorises the record it writes to.
 *
 * id, contextid and annotationid all arrive as hidden fields the client submits. The capability was
 * checked against the submitted contextid while the update wrote the submitted id, with nothing
 * tying them together — so the capability held in one course reached every interaction on the site.
 *
 * The form is exercised through its own hooks rather than through a full submission: what is under
 * test is which context the authorisation resolves, and that is what those hooks answer.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\form\base_form
 */
final class dynamic_form_context_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Build the form with the hidden fields a client would submit.
     *
     * @param array $ajaxdata The submitted hidden fields.
     * @return base_form The form, ready to be asked for its context.
     */
    private function form_with(array $ajaxdata): base_form {
        return new base_form(null, null, 'post', '', [], true, $ajaxdata);
    }

    /**
     * Ask the form which context it would authorise against.
     *
     * @param base_form $form The form.
     * @return \context The resolved context.
     */
    private function resolved_context(base_form $form): \context {
        $method = new \ReflectionMethod($form, 'get_context_for_dynamic_submission');
        $method->setAccessible(true);
        return $method->invoke($form);
    }

    /**
     * Editing an interaction authorises the activity that owns it, not the one in the request.
     *
     * @return void
     */
    public function test_editing_resolves_the_owning_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $mine = $this->create_flexbook();
        $victim = $this->create_flexbook();
        $victimitem = $this->create_item($victim);

        // What an attacker submits: their own context, somebody else's interaction.
        $form = $this->form_with([
            'id' => (string) $victimitem->id,
            'contextid' => (string) $mine->contextid,
            'annotationid' => (string) $mine->id,
        ]);

        $context = $this->resolved_context($form);

        $this->assertEquals($victim->contextid, $context->id, 'The submitted context decided the authorisation.');
        $this->assertNotEquals($mine->contextid, $context->id);
    }

    /**
     * Creating one authorises the instance it is being added to.
     *
     * @return void
     */
    public function test_creating_resolves_the_destination_instance(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $mine = $this->create_flexbook();
        $elsewhere = $this->create_flexbook();

        $form = $this->form_with([
            'id' => '0',
            'contextid' => (string) $elsewhere->contextid,
            'annotationid' => (string) $mine->id,
        ]);

        // The control: with no interaction to locate, the destination instance is what decides —
        // and it is still not the context the request named.
        $this->assertEquals($mine->contextid, $this->resolved_context($form)->id);
    }

    /**
     * A teacher of one course is refused on another course's interaction.
     *
     * @return void
     */
    public function test_a_teacher_cannot_edit_another_courses_interaction(): void {
        $this->resetAfterTest();

        $mine = $this->create_flexbook();
        $victim = $this->create_flexbook();
        $victimitem = $this->create_item($victim);

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $mine->courseid, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $victim->courseid, 'student');
        $this->setUser($teacher);

        // The control: their own activity is allowed, so the refusal below is the resolution.
        $ownitem = $this->create_item($mine);
        $own = $this->form_with([
            'id' => (string) $ownitem->id,
            'contextid' => (string) $mine->contextid,
            'annotationid' => (string) $mine->id,
        ]);
        $check = new \ReflectionMethod($own, 'check_access_for_dynamic_submission');
        $check->setAccessible(true);
        $check->invoke($own);

        $foreign = $this->form_with([
            'id' => (string) $victimitem->id,
            'contextid' => (string) $mine->contextid,
            'annotationid' => (string) $mine->id,
        ]);
        $check = new \ReflectionMethod($foreign, 'check_access_for_dynamic_submission');
        $check->setAccessible(true);

        $this->expectException(\required_capability_exception::class);
        $check->invoke($foreign);
    }

    /**
     * A submission naming neither an interaction nor an instance is refused.
     *
     * @return void
     */
    public function test_a_submission_naming_nothing_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $flexbook = $this->create_flexbook();
        $form = $this->form_with(['id' => '0', 'contextid' => (string) $flexbook->contextid]);

        $this->expectException(\moodle_exception::class);
        $this->resolved_context($form);
    }
}

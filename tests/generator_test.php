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

/**
 * Tests for the mod_flexbook data generator.
 *
 * The generator matters beyond its own correctness: it is the only thing in the test suite that
 * reaches flexbook_add_instance(), because tests/fixtures/flexbook_fixture.php deliberately inserts
 * rows by hand. Everything that function does on the way past -- the grade item, the display
 * options blob, the endscreen text -- was previously covered by nothing.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_add_instance')]
#[CoversFunction('flexbook_grade_item_update')]
#[CoversFunction('flexbook_display_options')]
final class generator_test extends \advanced_testcase {
    /**
     * Create activities in a course until a Flexbook's cmid and instance id differ.
     *
     * Every assertion about which id lands in which column is vacuous while the two numbers happen
     * to be equal, and in a freshly reset test database they usually are. Burning a few course
     * modules that are not Flexbooks forces the sequences apart, so a generator that wrote the
     * wrong id would actually be caught.
     *
     * @param \stdClass $course The course to create in.
     * @return \stdClass The Flexbook instance, whose cmid is guaranteed different from its id.
     */
    private function flexbook_with_distinct_ids(\stdClass $course): \stdClass {
        $generator = $this->getDataGenerator();

        do {
            $generator->create_module('page', ['course' => $course->id]);
            $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        } while ((int) $flexbook->cmid === (int) $flexbook->id);

        return $flexbook;
    }

    /**
     * The generator creates an activity through the real add_instance path.
     *
     * @return void
     */
    public function test_create_instance_goes_through_add_instance(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'name' => 'Generated flexbook',
        ]);

        $this->assertTrue($DB->record_exists('flexbook', ['id' => $flexbook->id]));

        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        $this->assertSame((int) $flexbook->id, (int) $cm->instance);
        $this->assertSame((int) $course->id, (int) $cm->course);

        /*
         * displayoptions is written by flexbook_display_options() inside add_instance and by nothing
         * else. A hand-inserted row carries whatever the fixture put there, so decoding it to a
         * populated array is the evidence that the real function ran.
         */
        $options = json_decode($flexbook->displayoptions, true);
        $this->assertIsArray($options);
        $this->assertArrayHasKey('limitedwidth', $options);
        $this->assertArrayHasKey('beforecompletion', $options);
    }

    /**
     * A graded activity gets its grade item; an ungraded one does not.
     *
     * @return void
     */
    public function test_create_instance_creates_the_grade_item(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $graded = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'grade' => 70,
        ]);
        $ungraded = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'grade' => 0,
        ]);

        $gradeditem = $DB->get_record('grade_items', [
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'iteminstance' => $graded->id,
        ], '*', MUST_EXIST);
        $this->assertSame((float) 70, (float) $gradeditem->grademax);
        $this->assertSame((int) GRADE_TYPE_VALUE, (int) $gradeditem->gradetype);

        /*
         * An ungraded activity gets no grade item at all -- flexbook_grade_item_update() asks for
         * GRADE_TYPE_NONE and grade_update() declines to create a row for it. The graded assertion
         * above is what proves the mechanism ran, so this absence is not a vacuous pass.
         */
        $this->assertFalse($DB->record_exists('grade_items', [
            'itemtype' => 'mod',
            'itemmodule' => 'flexbook',
            'iteminstance' => $ungraded->id,
        ]));
    }

    /**
     * The endscreen text survives add_instance, which moves it between two fields on the way.
     *
     * @return void
     */
    public function test_create_instance_keeps_the_endscreen_text(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->getDataGenerator()->create_module('flexbook', [
            'course' => $course->id,
            'endscreentext' => '<p>Well done.</p>',
        ]);

        $stored = $DB->get_field('flexbook', 'endscreentext', ['id' => $flexbook->id]);
        $this->assertStringContainsString('Well done.', $stored);
    }

    /**
     * An interaction is keyed by the course module, and its instance id goes in annotationid.
     *
     * @return void
     */
    public function test_create_interaction_uses_the_plugins_id_convention(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->flexbook_with_distinct_ids($course);

        // The precondition the whole test rests on: if these were equal, both columns could hold
        // either number and every assertion below would still pass.
        $this->assertNotSame((int) $flexbook->cmid, (int) $flexbook->id);

        $item = $this->getDataGenerator()
            ->get_plugin_generator('mod_flexbook')
            ->create_interaction(['flexbookid' => $flexbook->id, 'title' => 'First page']);

        $stored = $DB->get_record('flexbook_items', ['id' => $item->id], '*', MUST_EXIST);
        $this->assertSame((int) $flexbook->cmid, (int) $stored->cmid);
        $this->assertSame((int) $flexbook->id, (int) $stored->annotationid);
        $this->assertSame((int) $course->id, (int) $stored->courseid);
        $this->assertSame(
            (int) \context_module::instance($flexbook->cmid)->id,
            (int) $stored->contextid
        );
        $this->assertSame('First page', $stored->title);
    }

    /**
     * A caller cannot make an interaction contradict the activity it is being created in.
     *
     * @return void
     */
    public function test_create_interaction_forces_the_ownership_columns(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->flexbook_with_distinct_ids($course);
        $other = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);

        $item = $this->getDataGenerator()
            ->get_plugin_generator('mod_flexbook')
            ->create_interaction([
                'flexbookid' => $flexbook->id,
                'title' => 'Page',
                // All four are supplied wrongly on purpose and must be ignored.
                'cmid' => $other->cmid,
                'annotationid' => $other->id,
                'courseid' => $course->id + 12345,
                'contextid' => \context_module::instance($other->cmid)->id,
            ]);

        $stored = $DB->get_record('flexbook_items', ['id' => $item->id], '*', MUST_EXIST);
        $this->assertSame((int) $flexbook->cmid, (int) $stored->cmid);
        $this->assertSame((int) $flexbook->id, (int) $stored->annotationid);
        $this->assertSame((int) $course->id, (int) $stored->courseid);
    }

    /**
     * A generated interaction is placed in the activity's sequence, as one created in the editor is.
     *
     * The editor and the player both drop every interaction {flexbook}.sequence does not name, so a
     * row left out of it is in the database and on no page. The global one goes to the top whatever
     * its creation order, which is where create_instance() puts it and where the editor pins it.
     *
     * @return void
     */
    public function test_create_interaction_places_it_in_the_sequence(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        // Distinct ids, so a sequence written to the course module id lands on no row of this activity.
        $flexbook = $this->flexbook_with_distinct_ids($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');

        // The precondition: an activity starts with nothing in its sequence.
        $this->assertSame('', (string) $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id]));

        $first = $generator->create_interaction(['flexbookid' => $flexbook->id, 'title' => 'First']);
        $second = $generator->create_interaction(['flexbookid' => $flexbook->id, 'title' => 'Second']);
        $global = $generator->create_interaction([
            'flexbookid' => $flexbook->id,
            'title' => 'Global',
            'timestamp' => -1,
        ]);

        $this->assertSame(
            "{$global->id},{$first->id},{$second->id}",
            (string) $DB->get_field('flexbook', 'sequence', ['id' => $flexbook->id])
        );
    }

    /**
     * The interaction generator refuses to guess which activity it is creating in.
     *
     * @return void
     */
    public function test_create_interaction_requires_an_activity(): void {
        $this->resetAfterTest();

        $this->expectException(\coding_exception::class);
        $this->getDataGenerator()
            ->get_plugin_generator('mod_flexbook')
            ->create_interaction(['title' => 'Orphan']);
    }
}

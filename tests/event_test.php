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

use mod_flexbook\external\actions;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests that the destructive and mark-affecting actions leave a record.
 *
 * Every assertion checks the payload as well as the class, because an event nobody can read is the
 * same as no event: the whole point of logging a deletion is being able to say afterwards what was
 * removed and whose it was, and by then the row is gone.
 *
 * Isolated as a precaution, like external_authorisation_test, whose docblock says why it is no
 * longer required.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\event\interaction_created::class)]
#[CoversClass(\mod_flexbook\event\interaction_deleted::class)]
#[CoversClass(\mod_flexbook\event\interaction_updated::class)]
#[CoversClass(\mod_flexbook\event\progress_deleted::class)]
#[CoversClass(\mod_flexbook\event\xp_overridden::class)]
final class event_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity under test. */
    private $flexbook;

    /** @var \stdClass A teacher who may edit and manage reports. */
    private $teacher;

    /** @var \stdClass The learner whose progress is acted on. */
    private $learner;

    /**
     * One activity, a teacher and a learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->flexbook = $this->create_flexbook();
        $this->teacher = $this->getDataGenerator()->create_user();
        $this->learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->flexbook->courseid, 'editingteacher');
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->flexbook->courseid, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * Run a callable with the event sink open and return the events it captured.
     *
     * @param callable $action The code under test.
     * @return \core\event\base[] The captured events.
     */
    private function capture(callable $action): array {
        $sink = $this->redirectEvents();
        $action();
        $events = $sink->get_events();
        $sink->close();
        return $events;
    }

    /**
     * Pick the one captured event of a class, failing if it is not there exactly once.
     *
     * @param array $events The captured events.
     * @param string $class The event class to look for.
     * @return \core\event\base The matching event.
     */
    private function only(array $events, string $class): \core\event\base {
        $matching = array_values(array_filter($events, function ($event) use ($class) {
            return $event instanceof $class;
        }));
        $this->assertCount(1, $matching, "Expected exactly one {$class}.");
        return $matching[0];
    }

    /**
     * Editing an interaction inline says which field changed.
     *
     * @return void
     */
    public function test_quick_edit_logs_the_field(): void {
        $item = $this->create_item($this->flexbook, ['title' => 'Before']);

        $events = $this->capture(function () use ($item) {
            actions::quick_edit($this->flexbook->contextid, $item->id, 'title', 'After');
        });

        $event = $this->only($events, \mod_flexbook\event\interaction_updated::class);
        $this->assertEquals($item->id, $event->objectid);
        $this->assertSame('title', $event->other['field']);
        $this->assertEquals($this->flexbook->contextid, $event->contextid);
        $this->assertEquals($this->teacher->id, $event->userid);
        $this->assertNotEmpty($event->get_description());
    }

    /**
     * Deleting an interaction records what type it was, which the row no longer can.
     *
     * @return void
     */
    public function test_delete_logs_the_type_it_removed(): void {
        $item = $this->create_item($this->flexbook, ['type' => 'richtext']);

        $events = $this->capture(function () use ($item) {
            actions::delete($this->flexbook->contextid, $item->id, $this->flexbook->cmid);
        });

        $event = $this->only($events, \mod_flexbook\event\interaction_deleted::class);
        $this->assertEquals($item->id, $event->objectid);
        $this->assertSame('richtext', $event->other['type']);
        $this->assertNotEmpty($event->get_description());
    }

    /**
     * Duplicating one records both the copy and where it came from.
     *
     * @return void
     */
    public function test_duplicate_logs_the_source(): void {
        $item = $this->create_item($this->flexbook);

        $events = $this->capture(function () use ($item) {
            actions::duplicate($this->flexbook->contextid, $item->id);
        });

        $event = $this->only($events, \mod_flexbook\event\interaction_created::class);
        $this->assertEquals($item->id, $event->other['sourceitemid']);
        $this->assertNotEquals($item->id, $event->objectid);
        $this->assertNotEmpty($event->get_description());
    }

    /**
     * Clearing a whole progress record names the learner it belonged to.
     *
     * @return void
     */
    public function test_delete_progress_names_the_learner(): void {
        $progress = util::get_or_create_progress(
            $this->flexbook->cmid,
            $this->learner->id,
            $this->flexbook->courseid
        );

        $events = $this->capture(function () use ($progress) {
            actions::delete_progress(
                $this->flexbook->contextid,
                $this->flexbook->cmid,
                (string) $progress->id,
                $this->flexbook->courseid
            );
        });

        $event = $this->only($events, \mod_flexbook\event\progress_deleted::class);
        $this->assertEquals($progress->id, $event->objectid);
        $this->assertEquals($this->learner->id, $event->relateduserid);
        // No itemid means the whole record went, which is what the description has to distinguish.
        $this->assertArrayNotHasKey('itemid', (array) $event->other);
        $this->assertNotEmpty($event->get_description());
    }

    /**
     * Clearing one interaction for a learner says which interaction.
     *
     * @return void
     */
    public function test_delete_completion_data_names_the_interaction(): void {
        $item = $this->create_item($this->flexbook);
        $progress = util::get_or_create_progress(
            $this->flexbook->cmid,
            $this->learner->id,
            $this->flexbook->courseid
        );

        $events = $this->capture(function () use ($progress, $item) {
            actions::delete_completion_data(
                $this->flexbook->contextid,
                $progress->id,
                $item->id,
                $this->learner->id
            );
        });

        $event = $this->only($events, \mod_flexbook\event\progress_deleted::class);
        $this->assertEquals($progress->id, $event->objectid);
        $this->assertEquals($this->learner->id, $event->relateduserid);
        $this->assertEquals($item->id, $event->other['itemid']);
    }

    /**
     * Overriding a mark records the value it replaced.
     *
     * @return void
     */
    public function test_xp_override_records_the_previous_value(): void {
        global $DB;

        $item = $this->create_item($this->flexbook, ['xp' => 10]);
        $progress = util::get_or_create_progress(
            $this->flexbook->cmid,
            $this->learner->id,
            $this->flexbook->courseid
        );
        $DB->update_record('flexbook_completion', (object) [
            'id' => $progress->id,
            'completeditems' => json_encode([(string) $item->id]),
            'completiondetails' => json_encode([json_encode(['id' => $item->id, 'xp' => 10, 'percent' => 1])]),
            'xp' => 10,
        ]);

        $events = $this->capture(function () use ($progress, $item) {
            actions::override_completion_xp(
                $this->flexbook->contextid,
                $progress->id,
                $item->id,
                $this->learner->id,
                3
            );
        });

        $event = $this->only($events, \mod_flexbook\event\xp_overridden::class);
        $this->assertEquals($this->learner->id, $event->relateduserid);
        $this->assertEquals($item->id, $event->other['itemid']);
        // The value it replaced is the first question anyone asks about a changed mark.
        $this->assertEquals(10, $event->other['oldxp']);
        $this->assertEquals(3, $event->other['newxp']);
        $this->assertNotEmpty($event->get_description());
    }
}

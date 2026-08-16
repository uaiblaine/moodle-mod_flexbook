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

namespace mod_flexbook\completion;

use mod_flexbook\tests\fixtures\flexbook_fixture;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Tests for the custom completion rules, and for how their reads are routed.
 *
 * The derivation runs whenever core re-derives activity completion — on save, on view, on grade
 * change, on a bulk recalculation — and its answer decides what core stores in
 * course_modules_completion. That is why get_state() routes the whole derivation through
 * read_from_primary(): on a site with a read replica, a stale copy of the completion row would
 * revoke a completion the learner earned. The routing itself needs a replica to be observable, so
 * it is asserted structurally here, the same way the sibling plugin guards its own routed reads.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\completion\custom_completion
 */
final class custom_completion_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * An activity tracking completion automatically, in a course that enables it.
     *
     * The course module id and the instance id are forced apart first, because in this plugin
     * every completion table is keyed by course module id — inverted relative to the sibling
     * mod_interactivevideo — and on a fresh test site the two sequences would otherwise hand out
     * the same number, letting a read keyed by the wrong id pass every assertion below.
     *
     * @param array $overrides Field values to override on the {flexbook} record.
     * @return \stdClass The instance record, plus cmid, courseid and contextid.
     */
    private function create_tracked_flexbook(array $overrides = []): \stdClass {
        global $DB;

        $DB->insert_record('flexbook', (object) [
            'course' => SITEID,
            'name' => 'Sequence offset',
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'timecreated' => time(),
            'timemodified' => time(),
            'type' => 'flexbook',
            'endscreentext' => '',
            'displayoptions' => json_encode([]),
            'extendedcompletion' => '{}',
            'sequence' => '',
        ]);

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        return $this->create_flexbook($overrides, $course, ['completion' => COMPLETION_TRACKING_AUTOMATIC]);
    }

    /**
     * The cm_info the completion machinery hands to the class.
     *
     * @param \stdClass $flexbook The activity as returned by create_tracked_flexbook().
     * @return \cm_info
     */
    private function cm_info(\stdClass $flexbook): \cm_info {
        return get_fast_modinfo($flexbook->courseid)->get_cm($flexbook->cmid);
    }

    /**
     * completionpercentage compares the learner's completed trackable pages against the threshold.
     *
     * @return void
     */
    public function test_completionpercentage_state(): void {
        global $DB;
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 50]);
        $itemone = $this->create_item($flexbook);
        $this->create_item($flexbook);
        $user = $this->getDataGenerator()->create_user();
        $cm = $this->cm_info($flexbook);

        // No completion row at all: incomplete.
        $completion = new custom_completion($cm, (int) $user->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionpercentage'));

        // One of two trackable pages done is exactly the 50% threshold: complete.
        // Note cmid is the course module id here, not the instance id.
        $DB->insert_record('flexbook_completion', (object) [
            'timecreated' => time(),
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
            'completeditems' => json_encode([(int) $itemone->id]),
        ]);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('completionpercentage'));
    }

    /**
     * reachend reports complete only once a positive timeended is stored.
     *
     * @return void
     */
    public function test_reachend_state(): void {
        global $DB;
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['extendedcompletion' => json_encode(['reachend' => 1])]);
        $user = $this->getDataGenerator()->create_user();
        $cm = $this->cm_info($flexbook);
        $completion = new custom_completion($cm, (int) $user->id);

        // No row: incomplete.
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('reachend'));

        // A row without timeended: still incomplete.
        $recordid = $DB->insert_record('flexbook_completion', (object) [
            'timecreated' => time(),
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
        ]);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('reachend'));

        // Reached the end: complete.
        $DB->set_field('flexbook_completion', 'timeended', time(), ['id' => $recordid]);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('reachend'));
    }

    /**
     * A rule the activity does not use is refused with a moodle_exception, not a PHP Error.
     *
     * Named exception on purpose: the unqualified throw this file used to carry resolved to
     * mod_flexbook\completion\moodle_exception, so reaching it was a class-not-found Error.
     *
     * @return void
     */
    public function test_unavailable_rule_throws_moodle_exception(): void {
        $this->resetAfterTest();

        // A completionpercentage of zero means the rule is not enabled on this activity.
        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 0]);
        $user = $this->getDataGenerator()->create_user();
        $completion = new custom_completion($this->cm_info($flexbook), (int) $user->id);

        $this->expectException(\moodle_exception::class);
        $completion->get_state('completionpercentage');
    }

    /**
     * The whole derivation is routed to the primary, and cannot be reached around the routing.
     *
     * The behaviour needs a replica to be visible and this suite has one connection, so the wiring
     * is asserted structurally: get_state() must hand its body to read_from_primary() naming all
     * three tables — the content type classes it dispatches to read flexbook_items and
     * flexbook_completion directly, and flexbook_log is the third table a per-interaction rule
     * would reach for — and the body must stay private so no caller can take the unrouted path.
     *
     * @return void
     */
    public function test_get_state_routes_through_read_from_primary(): void {
        $source = file_get_contents(__DIR__ . '/../../classes/completion/custom_completion.php');
        $this->assertNotEmpty($source);

        $start = strpos($source, 'function get_state(');
        $this->assertNotFalse($start, 'get_state() has been renamed; this test needs updating');
        $body = substr($source, $start, 1200);

        $this->assertStringContainsString(
            'util::read_from_primary(',
            $body,
            'the completion derivation is no longer routed to the primary'
        );
        foreach (['flexbook_completion', 'flexbook_items', 'flexbook_log'] as $table) {
            $this->assertStringContainsString(
                "'{$table}'",
                $body,
                "get_state() no longer names {$table} when routing to the primary"
            );
        }

        $derive = new \ReflectionMethod(custom_completion::class, 'derive_state');
        $this->assertTrue(
            $derive->isPrivate(),
            'derive_state() must stay private: a public derivation is an unrouted path around get_state()'
        );

        /* A 5.2 pin lasts only the configured replica latency, so the entry mark alone is not
           enough — each decisive read re-arms it: one per rule branch, one before the content
           type dispatch. The pre-5.2 transaction wrap needs none of this, it covers the whole
           body. */
        $derivestart = strpos($source, 'function derive_state(');
        $this->assertNotFalse($derivestart, 'derive_state() has been renamed; this test needs updating');
        $this->assertSame(
            3,
            substr_count(substr($source, $derivestart), 'util::pin_tables_to_primary('),
            'a decisive read in derive_state() lost its pin re-arm, or one was added without updating this count'
        );
    }
}

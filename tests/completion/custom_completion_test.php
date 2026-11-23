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
use PHPUnit\Framework\Attributes\CoversClass;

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
 */
#[CoversClass(\mod_flexbook\completion\custom_completion::class)]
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
     * An activity whose extended completion is the empty string describes and sorts its rules without an exception.
     *
     * The settings form stores an empty string, not "{}", when no extended condition is set.
     *
     * @return void
     */
    public function test_empty_extendedcompletion_means_no_extended_rules(): void {
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 50, 'extendedcompletion' => '']);
        $user = $this->getDataGenerator()->create_user();
        $completion = new custom_completion($this->cm_info($flexbook), (int) $user->id);

        $descriptions = $completion->get_custom_rule_descriptions();
        $this->assertArrayHasKey('completionpercentage', $descriptions);
        $this->assertArrayNotHasKey('nonexistent', $descriptions);
        $order = $completion->get_sort_order();
        $this->assertSame('completionview', $order[0]);
        $this->assertContains('completionusegrade', $order);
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

    /**
     * Take a content type out of use the way a lapsed licence does.
     *
     * Marking the component paid without activating it is what registering a purchase and never
     * confirming it leaves behind. Note this only bites off a development site: is_usable() returns
     * true unconditionally on one, and PHPUnit is the only environment here that is not one,
     * because lib/phpunit/bootstrap.php sets wwwroot to www.example.com.
     *
     * @param string $component The content type component, e.g. ivplugin_richtext.
     * @return void
     */
    private function deactivate_contenttype(string $component): void {
        $known = \mod_interactivevideo\local\contenttype_activation::get_paid_components();
        $known[] = $component;
        set_config(
            \mod_interactivevideo\local\contenttype_activation::CONFIG_PAIDCOMPONENTS,
            implode(',', array_unique($known)),
            'mod_interactivevideo'
        );
        $this->assertFalse(
            \mod_interactivevideo\local\contenttype_activation::is_usable($component),
            'Precondition: the content type must actually be unusable'
        );
    }

    /**
     * A deactivated content type leaves the denominator, so the activity stays completable.
     *
     * The defect this closes: view.php serves get_usable_activitytypes(), so the learner cannot
     * open an interaction of a deactivated type at all, while the rule counted it. At a threshold
     * of 100% a single deactivated page therefore capped the activity below its own bar for ever.
     *
     * @return void
     */
    public function test_a_deactivated_type_leaves_the_denominator(): void {
        global $DB;
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 100]);
        $reachable = $this->create_item($flexbook, ['type' => 'richtext']);
        $this->create_item($flexbook, ['type' => 'iframe']);
        $user = $this->getDataGenerator()->create_user();
        $cm = $this->cm_info($flexbook);
        $completion = new custom_completion($cm, (int) $user->id);

        $DB->insert_record('flexbook_completion', (object) [
            'timecreated' => time(),
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
            'completeditems' => json_encode([(int) $reachable->id]),
        ]);

        /* Control: with both types usable this is 1 of 2, which is short of 100%. Without it the
           assertion below would also pass on a rule that simply always reports complete. */
        $this->assertSame(
            COMPLETION_INCOMPLETE,
            $completion->get_state('completionpercentage'),
            'Precondition: one of two reachable pages is not yet the whole activity'
        );

        $this->deactivate_contenttype('ivplugin_iframe');
        \mod_flexbook\util::invalidate_items_cache($flexbook->cmid);

        $this->assertSame(
            COMPLETION_COMPLETE,
            $completion->get_state('completionpercentage'),
            'the only page the learner can still open is done, so the activity is complete'
        );
    }

    /**
     * Deactivating a type never revokes a completion already earned on it.
     *
     * This is the case that decides the shape of the fix rather than merely exercising it.
     * Filtering the numerator as well as the denominator -- the obvious reading of "count only what
     * the learner can reach" -- withdraws the learner's own completed work, and this learner, whose
     * completions are entirely in the deactivated type, drops from 50% to 0% and loses a completion
     * core had already awarded. Only the numerator staying whole keeps them complete.
     *
     * @return void
     */
    public function test_deactivating_a_type_never_revokes_a_completion(): void {
        global $DB;
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 50]);
        $paid = $this->create_item($flexbook, ['type' => 'iframe']);
        $this->create_item($flexbook, ['type' => 'richtext']);
        $user = $this->getDataGenerator()->create_user();
        $cm = $this->cm_info($flexbook);
        $completion = new custom_completion($cm, (int) $user->id);

        // One of two done is exactly the 50% threshold, and the one done is the paid type.
        $DB->insert_record('flexbook_completion', (object) [
            'timecreated' => time(),
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
            'completeditems' => json_encode([(int) $paid->id]),
        ]);
        $this->assertSame(
            COMPLETION_COMPLETE,
            $completion->get_state('completionpercentage'),
            'Precondition: this learner is complete before anything is deactivated'
        );

        $this->deactivate_contenttype('ivplugin_iframe');
        \mod_flexbook\util::invalidate_items_cache($flexbook->cmid);

        $this->assertSame(
            COMPLETION_COMPLETE,
            $completion->get_state('completionpercentage'),
            'a completion already awarded must survive the deactivation of the content it was earned on'
        );
    }

    /**
     * With every type deactivated the rule falls back rather than dividing by zero.
     *
     * The fallback is deliberately today's behaviour: nothing is granted that was not already
     * earned, and nothing is taken away.
     *
     * @return void
     */
    public function test_every_type_deactivated_falls_back_to_the_full_set(): void {
        global $DB;
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 50]);
        $one = $this->create_item($flexbook, ['type' => 'iframe']);
        $this->create_item($flexbook, ['type' => 'iframe']);
        $user = $this->getDataGenerator()->create_user();
        $cm = $this->cm_info($flexbook);
        $completion = new custom_completion($cm, (int) $user->id);

        $DB->insert_record('flexbook_completion', (object) [
            'timecreated' => time(),
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
            'completeditems' => json_encode([(int) $one->id]),
        ]);

        $this->deactivate_contenttype('ivplugin_iframe');
        \mod_flexbook\util::invalidate_items_cache($flexbook->cmid);

        // 1 of 2, as before: the fallback denominator is the full set, not zero and not one.
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('completionpercentage'));

        $flexbook->completionpercentage = 100;
        $DB->set_field('flexbook', 'completionpercentage', 100, ['id' => $flexbook->id]);
        rebuild_course_cache($flexbook->courseid, true);
        $completion = new custom_completion($this->cm_info($flexbook), (int) $user->id);
        $this->assertSame(
            COMPLETION_INCOMPLETE,
            $completion->get_state('completionpercentage'),
            'the fallback must not invent a completion: 1 of 2 is still not 100%'
        );
    }

    /**
     * The stored percentage uses the same denominator as the rule.
     *
     * They are separate implementations reading separate sources -- the rule queries the table so
     * its reads stay inside the primary-database pin, while the save path reads the items cache --
     * so nothing but a test keeps them in step. A stored percentage that contradicts the state core
     * awarded is what this guards.
     *
     * @return void
     */
    public function test_the_stored_percentage_uses_the_same_denominator(): void {
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 100]);
        $reachable = $this->create_item($flexbook, ['type' => 'richtext']);
        $this->create_item($flexbook, ['type' => 'iframe']);

        $inputs = \mod_flexbook\util::get_completion_inputs((int) $flexbook->cmid);
        $this->assertCount(2, $inputs['items'], 'both pages are trackable');
        $this->assertCount(2, $inputs['reachable'], 'Precondition: both are reachable to begin with');
        $this->assertSame(
            50,
            \mod_flexbook\util::calculate_completion_percentage(
                [(int) $reachable->id],
                $inputs['items'],
                0,
                $inputs['reachable']
            )
        );

        $this->deactivate_contenttype('ivplugin_iframe');
        \mod_flexbook\util::invalidate_items_cache($flexbook->cmid);

        $inputs = \mod_flexbook\util::get_completion_inputs((int) $flexbook->cmid);
        $this->assertCount(2, $inputs['items'], 'the XP set must keep the deactivated page');
        $this->assertCount(1, $inputs['reachable'], 'only the usable page is reachable');
        $this->assertSame(
            100,
            \mod_flexbook\util::calculate_completion_percentage(
                [(int) $reachable->id],
                $inputs['items'],
                0,
                $inputs['reachable']
            ),
            'the stored percentage must agree with the rule, which reports complete here'
        );
    }

    /**
     * The rule compares the percentage as it is stored, rounded: at 2 of 3 the stored 67 and the rule agree at
     * thresholds of 66, 67 and 68, so the report and the course never disagree on a completion.
     *
     * @return void
     */
    public function test_the_rule_and_the_stored_percentage_agree_when_rounded(): void {
        global $DB;
        $this->resetAfterTest();

        $flexbook = $this->create_tracked_flexbook(['completionpercentage' => 66]);
        $one = $this->create_item($flexbook);
        $two = $this->create_item($flexbook);
        $this->create_item($flexbook);
        $user = $this->getDataGenerator()->create_user();
        $completed = [(int) $one->id, (int) $two->id];
        $DB->insert_record('flexbook_completion', (object) [
            'timecreated' => time(),
            'userid' => $user->id,
            'cmid' => $flexbook->cmid,
            'completeditems' => json_encode($completed),
        ]);

        foreach ([66 => COMPLETION_COMPLETE, 67 => COMPLETION_COMPLETE, 68 => COMPLETION_INCOMPLETE] as $threshold => $state) {
            $DB->set_field('flexbook', 'completionpercentage', $threshold, ['id' => $flexbook->id]);
            rebuild_course_cache($flexbook->courseid, true);
            $inputs = \mod_flexbook\util::get_completion_inputs((int) $flexbook->cmid);
            $stored = \mod_flexbook\util::calculate_completion_percentage($completed, $inputs['items'], 0, $inputs['reachable']);
            $this->assertSame(67, $stored, 'Precondition: 2 of 3 is stored as 67');

            $completion = new custom_completion($this->cm_info($flexbook), (int) $user->id);
            $this->assertSame($state, $completion->get_state('completionpercentage'), "the rule at a threshold of {$threshold}");
            $this->assertSame(
                \mod_flexbook\util::meets_completion_rule($inputs, $stored, $completed),
                $state === COMPLETION_COMPLETE,
                "the stored percentage and the rule disagree at a threshold of {$threshold}"
            );
        }
        $this->assertDebuggingNotCalled();
    }
}

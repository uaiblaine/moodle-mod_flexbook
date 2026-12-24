<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_flexbook;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once(__DIR__ . '/fixtures/servergraded_contenttype.php');

/**
 * The XP a teacher gives an interaction stands until a grader's replacing write or the teacher changes it.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'record_graded_completion')]
#[CoversMethod(\mod_flexbook\util::class, 'delete_completion_data')]
#[CoversMethod(\mod_flexbook\util::class, 'override_completion_xp')]
final class teacher_xp_test extends \advanced_testcase {
    /** @var \stdClass The activity, graded out of 100. */
    private $instance;

    /** @var \context_module Its context. */
    private $context;

    /** @var \stdClass The learner. */
    private $student;

    /** @var \stdClass The teacher. */
    private $teacher;

    /**
     * An activity, a teacher and a learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->instance = $generator->get_plugin_generator('mod_flexbook')
            ->create_instance(['course' => $course->id, 'grade' => 100]);
        $this->context = \context_module::instance($this->instance->cmid);
        $this->student = $generator->create_and_enrol($course, 'student');
        $this->teacher = $generator->create_and_enrol($course, 'editingteacher');
    }

    /**
     * An interaction worth 10 XP.
     *
     * @param array $record Other columns.
     * @return \stdClass
     */
    private function item(array $record = []): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('mod_flexbook')
            ->create_item($this->instance, $record + ['xp' => 10, 'completiontracking' => 'completepass']);
    }

    /**
     * Save one interaction as the learner's browser posts it.
     *
     * @param \stdClass $item The interaction.
     * @param float $xp The posted XP.
     * @param bool $markdone False to take the completion back.
     * @param array $extra Further keys of the posted detail.
     * @return void
     */
    private function save(\stdClass $item, float $xp, bool $markdone = true, array $extra = []): void {
        $this->setUser($this->student);
        util::save_progress(
            $this->instance->cmid,
            $this->student->id,
            '[]',
            json_encode(['id' => (string) $item->id, 'xp' => $xp] + $extra),
            $markdone,
            'richtext'
        );
    }

    /**
     * Set an interaction's XP as the teacher does in the report.
     *
     * @param \stdClass $item The interaction.
     * @param float $xp The XP.
     * @return void
     */
    private function override(\stdClass $item, float $xp): void {
        $this->setUser($this->teacher);
        $result = json_decode(util::override_completion_xp(
            $this->row()->id,
            $item->id,
            $this->student->id,
            $this->context->id,
            $xp
        ));
        $this->assertObjectNotHasProperty('error', $result, 'precondition: the override was accepted');
    }

    /**
     * The learner's row.
     *
     * @return \stdClass
     */
    private function row(): \stdClass {
        global $DB;
        return $DB->get_record(
            'flexbook_completion',
            ['cmid' => $this->instance->cmid, 'userid' => $this->student->id],
            '*',
            MUST_EXIST
        );
    }

    /**
     * The stored detail of an interaction.
     *
     * @param \stdClass $item The interaction.
     * @return \stdClass|null
     */
    private function detail(\stdClass $item): ?\stdClass {
        foreach (json_decode($this->row()->completiondetails) as $entry) {
            $detail = json_decode($entry);
            if ((int) $detail->id === (int) $item->id) {
                return $detail;
            }
        }
        return null;
    }

    /**
     * The learner's grade in the gradebook.
     *
     * @return float|null
     */
    private function grade(): ?float {
        $grades = grade_get_grades($this->instance->course, 'mod', 'flexbook', $this->instance->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * A later save of the interaction keeps the teacher's XP, whether it carries more or less.
     */
    public function test_a_later_save_keeps_the_teachers_xp(): void {
        $item = $this->item();
        $other = $this->item();
        $this->save($item, 10);
        $this->override($item, 2);
        $this->assertEqualsWithDelta(10.0, $this->grade(), 0.01, 'precondition');

        foreach ([10, 0] as $posted) {
            $this->save($item, $posted);
            $this->assertEquals(2, $this->detail($item)->xp);
            $this->assertEqualsWithDelta(0.2, $this->detail($item)->percent, 0.001);
            $this->assertTrue($this->detail($item)->xpOverridden);
            $this->assertEquals(2, (float) $this->row()->xp);
            $this->assertEqualsWithDelta(10.0, $this->grade(), 0.01);
        }

        // Control: an interaction no teacher graded still takes the learner's better score.
        $this->save($other, 3);
        $this->save($other, 10);
        $this->assertEquals(10, $this->detail($other)->xp);
        $this->assertEquals(12, (float) $this->row()->xp);
    }

    /**
     * Taking the completion back and doing the interaction again does not restore the full score.
     */
    public function test_an_unmark_does_not_undo_the_teachers_xp(): void {
        $item = $this->item(['completiontracking' => 'manual']);
        $other = $this->item(['completiontracking' => 'manual']);
        $this->save($item, 10);
        $this->save($other, 10);
        $this->override($item, 2);

        $this->save($item, 0, false);
        $this->save($other, 0, false);
        $this->assertEquals(0, (float) $this->row()->xp, 'the withdrawn interactions earn nothing');
        $this->assertSame([], json_decode($this->row()->completeditems));
        $this->assertObjectNotHasProperty('overriddenXp', $this->detail($other), 'control: no teacher\'s XP to keep');

        $this->save($item, 10);
        $this->assertEquals(2, $this->detail($item)->xp);
        $this->assertTrue($this->detail($item)->xpOverridden);
        $this->save($other, 10);
        $this->assertEquals(12, (float) $this->row()->xp, 'control: the other interaction is worth its XP again');
    }

    /**
     * The learner's own clear keeps the teacher's XP for the next attempt; the teacher's clear removes it.
     */
    public function test_an_own_clear_does_not_undo_the_teachers_xp_and_a_teachers_does(): void {
        $item = $this->item();
        $this->save($item, 10);
        $this->override($item, 2);

        $this->setUser($this->student);
        util::delete_completion_data($this->row()->id, $item->id, $this->student->id, $this->context->id);
        $this->assertEquals(0, (float) $this->row()->xp);
        $this->assertNull($this->grade());
        $this->save($item, 10);
        $this->assertEquals(2, (float) $this->row()->xp);

        $this->setUser($this->teacher);
        util::delete_completion_data($this->row()->id, $item->id, $this->student->id, $this->context->id);
        $this->save($item, 10);
        $this->assertEquals(10, (float) $this->row()->xp, 'control: the teacher started the interaction over');
    }

    /**
     * An interaction worth 10 XP whose content type is graded on the server.
     *
     * @param string $tracking What completes it.
     * @return \stdClass
     */
    private function graded_item(string $tracking): \stdClass {
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled() . ',ivplugin_richtext,fbtestfixture_graded',
            'mod_flexbook'
        );
        return $this->item(['type' => 'testgraded', 'completiontracking' => $tracking]);
    }

    /**
     * Record what a server-graded type's grader judged.
     *
     * @param \stdClass $item The interaction.
     * @param float|null $xp The XP earned, or null to withdraw the completion.
     * @param bool $replace Whether it replaces the result on record.
     * @return void
     */
    private function judge(\stdClass $item, ?float $xp, bool $replace = false): void {
        util::record_graded_completion(
            (int) $this->instance->cmid,
            (int) $this->student->id,
            (int) $item->id,
            $xp === null ? [] : ['xp' => $xp],
            '{}',
            $xp !== null,
            $replace
        );
    }

    /**
     * A failed retake ends the teacher's XP as a passing one does: the pass after it counts for what it scored.
     */
    public function test_a_failed_graded_retake_ends_the_teachers_xp(): void {
        $scored = $this->graded_item('completepass');
        $direct = $this->graded_item('completepass');
        $byhand = $this->graded_item('manual');
        foreach ([$scored, $direct, $byhand] as $item) {
            $this->judge($item, 10);
            $this->override($item, 2);
        }
        $this->judge($direct, 9, true);
        $this->assertEquals(9, $this->detail($direct)->xp, 'control: a passing retake replaces the teacher\'s XP');

        // The grader withdraws the completion for the failed attempt, then records the next one as a first result.
        $this->judge($scored, null);
        $this->assertTrue($this->detail($scored)->deleted, 'precondition: withdrawn');
        $this->assertObjectNotHasProperty('overriddenXp', $this->detail($scored));
        $this->judge($scored, 10);
        $this->assertEquals(10, $this->detail($scored)->xp);
        $this->assertObjectNotHasProperty('xpOverridden', $this->detail($scored));

        // Control: marked done by hand, the learner took it back themselves, and the teacher's XP stands.
        $this->judge($byhand, null);
        $this->judge($byhand, 10);
        $this->assertEquals(2, $this->detail($byhand)->xp);
        $this->assertEquals(21, (float) $this->row()->xp);
    }

    /**
     * What a withdrawn interaction keeps of the teacher's XP never exceeds its share of what it is worth by then.
     */
    public function test_the_kept_xp_is_bounded_by_the_interactions_worth(): void {
        global $DB;
        $item = $this->item();
        $this->save($item, 10);
        $this->override($item, 8);
        $this->setUser($this->student);
        util::delete_completion_data($this->row()->id, $item->id, $this->student->id, $this->context->id);
        $DB->set_field('flexbook_items', 'xp', 5, ['id' => $item->id]);
        util::invalidate_items_cache($this->instance->cmid);

        $this->save($item, 5);
        $this->assertEquals(4, $this->detail($item)->xp);
        $this->assertTrue($this->detail($item)->xpOverridden, 'control: the kept XP was applied');
    }

    /**
     * A teacher's XP counts for its share of the worth by then, and the detail says the XP that counts.
     *
     * @param float $worth What the page is worth when the teacher grades it.
     * @param float $given The XP the teacher gives.
     * @param float $later What the page is worth afterwards.
     * @param float $counted The XP that counts then.
     */
    #[DataProvider('changed_worth_provider')]
    public function test_the_teachers_xp_never_rounds_up_to_the_worth(
        float $worth,
        float $given,
        float $later,
        float $counted
    ): void {
        global $DB;
        $item = $this->item(['xp' => $worth, 'completiontracking' => 'manual']);
        $other = $this->item();
        $posted = ['reportView' => '##now|1:00|' . $worth];
        $this->save($item, $worth, true, $posted);
        $this->override($item, $given);
        $this->assertSame($given, (float) $this->row()->xp, 'control: what the teacher gave');
        $DB->set_field('flexbook_items', 'xp', $later, ['id' => $item->id]);
        util::invalidate_items_cache($this->instance->cmid);

        $this->save($other, 0);
        $this->assertSame($counted, (float) $this->row()->xp, 'another page saved');

        $expect = function (string $when) use ($item, $counted): void {
            $detail = $this->detail($item);
            $this->assertSame($counted, (float) $this->row()->xp, $when);
            $this->assertSame($counted, (float) $detail->xp, $when . ': the detail');
            $this->assertSame('##now|1:00|' . $counted, $detail->reportView, $when . ': the report');
            $this->assertTrue($detail->xpOverridden, $when);
        };
        $this->save($item, $later, true, $posted);
        $expect('saved again');
        $this->save($item, $later, true, $posted);
        $expect('and once more');

        $this->save($item, 0, false);
        $this->assertSame(0.0, (float) $this->row()->xp, 'control: taken back');
        $this->save($item, $later, true, $posted);
        $expect('taken back and done again');

        util::delete_completion_data($this->row()->id, $item->id, $this->student->id, $this->context->id);
        $this->assertSame(0.0, (float) $this->row()->xp, 'control: cleared');
        $this->save($item, $later, true, $posted);
        $expect('cleared and done again');

        $this->override($item, $later);
        $this->assertSame($later, (float) $this->row()->xp, 'control: the teacher gives all of it');
    }

    /**
     * Worths and XP a teacher gave, and what they count for once the worth changed.
     *
     * @return array
     */
    public static function changed_worth_provider(): array {
        return [
            '9 of 10, lowered to 5' => [10, 9, 5, 4.5],
            '5 of 10, lowered to 1' => [10, 5, 1, 0.5],
            '3 of 4, lowered to 2' => [4, 3, 2, 1.5],
            '1 of 2, lowered to 1' => [2, 1, 1, 0.5],
            'a share with no end' => [3, 2, 1, 0.67],
            'a share no float holds' => [22, 15, 22, 15],
            'raised' => [10, 8, 20, 8],
        ];
    }

    /**
     * The XP kept by a clear of the version that did not keep the share is bounded by the worth alone.
     */
    public function test_kept_xp_without_a_share_is_bounded_by_the_worth(): void {
        global $DB;
        $item = $this->item();
        $this->save($item, 10);
        $keep = fn(int $xp) => $DB->set_field('flexbook_completion', 'completiondetails', json_encode([
            json_encode(['id' => (int) $item->id, 'deleted' => true, 'overriddenXp' => $xp]),
        ]), ['id' => $this->row()->id]);
        $keep(4);
        $this->save($item, 10);
        $this->assertEquals(4, $this->detail($item)->xp);
        $keep(12);
        $this->save($item, 1);
        $this->assertEquals(10, $this->detail($item)->xp);
    }

    /**
     * The teacher's XP keeps its share when the page's worth is lowered while the learner has it undone.
     *
     * The row then holds only what the un-mark or the clear left, whose share was of the worth before.
     *
     * @param bool $clear Whether the learner clears the page instead of taking the mark back.
     * @return void
     */
    #[DataProvider('undone_provider')]
    public function test_the_share_outlives_an_undone_page(bool $clear): void {
        global $DB;
        $item = $this->item(['completiontracking' => 'manual']);
        $this->save($item, 10);
        $this->override($item, 8);
        $this->assertEqualsWithDelta(80.0, $this->grade(), 0.01, 'control: 8 of 10');

        if ($clear) {
            $this->setUser($this->student);
            util::delete_completion_data($this->row()->id, $item->id, $this->student->id, $this->context->id);
        } else {
            $this->save($item, 10, false);
        }
        $this->assertEquals(0, (float) $this->row()->xp, 'control: undone');
        $DB->set_field('flexbook_items', 'xp', 5, ['id' => $item->id]);
        util::invalidate_items_cache($this->instance->cmid);

        $this->save($item, 5);
        $this->assertEquals(4, (float) $this->row()->xp);
        $this->assertEqualsWithDelta(80.0, $this->grade(), 0.01);
    }

    /**
     * How a learner undoes a page.
     *
     * @return array
     */
    public static function undone_provider(): array {
        return ['The mark taken back' => [false], 'Cleared' => [true]];
    }

    /**
     * A teacher's partial XP stays the same share of a page worth less by then, whatever the learner does.
     */
    public function test_the_kept_xp_keeps_its_share_of_a_lowered_worth(): void {
        global $DB;
        $item = $this->item();
        $this->save($item, 10);
        $this->override($item, 8);
        $this->assertEqualsWithDelta(80.0, $this->grade(), 0.01, 'control: 8 of 10');
        $DB->set_field('flexbook_items', 'xp', 5, ['id' => $item->id]);
        util::invalidate_items_cache($this->instance->cmid);

        $this->save($item, 5);
        $this->assertEquals(4, (float) $this->row()->xp);
        $this->assertEqualsWithDelta(80.0, $this->grade(), 0.01, 'saved again');

        util::delete_completion_data($this->row()->id, $item->id, $this->student->id, $this->context->id);
        $this->assertEquals(0, (float) $this->row()->xp, 'control: cleared');
        $this->save($item, 5);
        $this->assertEqualsWithDelta(80.0, $this->grade(), 0.01, 'cleared by the learner and done again');

        $DB->set_field('flexbook_items', 'completiontracking', 'manual', ['id' => $item->id]);
        util::invalidate_items_cache($this->instance->cmid);
        $this->save($item, 5, false);
        $this->assertEquals(0, (float) $this->row()->xp, 'control: taken back');
        $this->save($item, 5);
        $this->assertEqualsWithDelta(80.0, $this->grade(), 0.01, 'taken back and done again');
        $this->assertTrue($this->detail($item)->xpOverridden, 'control: the kept XP was applied');
    }

    /**
     * The browser cannot send the marks of an override.
     */
    public function test_a_posted_override_mark_is_dropped(): void {
        $item = $this->item();
        $this->setUser($this->student);
        $detail = ['id' => (string) $item->id, 'xp' => 4, 'duration' => 7];
        $detail += ['xpOverridden' => true, 'overriddenXp' => 10, 'overriddenPercent' => 1];
        \mod_flexbook\external\actions::save_progress(
            $this->context->id,
            $this->instance->id,
            true,
            $this->student->id,
            100,
            40,
            0,
            1,
            4,
            '[]',
            json_encode($detail),
            '{}',
            'richtext',
            $this->instance->cmid,
            0,
            0,
            $this->instance->course
        );
        $this->assertObjectNotHasProperty('xpOverridden', $this->detail($item));
        $this->assertObjectNotHasProperty('overriddenXp', $this->detail($item));
        $this->assertObjectNotHasProperty('overriddenPercent', $this->detail($item));
        $this->assertEquals(7, $this->detail($item)->duration, 'control: the rest of the detail is stored');
        $this->save($item, 9);
        $this->assertEquals(9, $this->detail($item)->xp, 'control: nothing holds the learner\'s own score');
    }
}

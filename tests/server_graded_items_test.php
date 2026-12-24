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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once(__DIR__ . '/fixtures/servergraded_contenttype.php');
require_once(__DIR__ . '/fixtures/servergraded_bare_contenttype.php');

/**
 * The server-graded item contract in Flexbook: the learner projection and the trusted completion entry point.
 *
 * The fixture type fbtestfixture_graded keeps its answer key in text2 and strips it in learner_item();
 * richtext, which strips nothing and is not server-graded, is the control throughout.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'item_edit_capability')]
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'record_graded_completion')]
#[CoversMethod(\mod_flexbook\util::class, 'get_completion_inputs')]
#[CoversClass(\flexbook_output_fragment_getcontent::class)]
#[CoversMethod(\mod_flexbook\external\actions::class, 'save_log')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'upload_recording')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'delete_own_completion_data')]
final class server_graded_items_test extends \advanced_testcase {
    /** @var string The answer key the fixture type keeps in text2. */
    private const KEY = 'the correct answer is B';

    /**
     * An activity with one fixture item and one richtext item, plus a learner and an editor.
     *
     * @param array $instanceoverrides Field overrides for the instance.
     * @return array [instance, context, graded item, richtext item, student, editor]
     */
    private function setup_activity(array $instanceoverrides = []): array {
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled() . ',ivplugin_richtext,fbtestfixture_graded',
            'mod_flexbook'
        );

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $generator->create_instance(['course' => $course->id, 'grade' => 100] + $instanceoverrides);
        $context = \context_module::instance($instance->cmid);

        $graded = $generator->create_item($instance, [
            'type' => 'testgraded',
            'xp' => 10,
            'text2' => self::KEY,
            'completiontracking' => 'complete',
        ]);
        $plain = $generator->create_item($instance, ['type' => 'richtext', 'xp' => 10, 'text2' => 'kept']);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $editor = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        return [$instance, $context, $graded, $plain, $student, $editor];
    }

    /**
     * The row of the given id from a list of rows.
     *
     * @param array $rows Rows as objects or arrays.
     * @param int $id The id to find.
     * @return array|null
     */
    private function row(array $rows, int $id): ?array {
        foreach ($rows as $row) {
            $row = (array) $row;
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Save a completion the way the save_progress web service does.
     *
     * @param \stdClass $instance The instance.
     * @param int $userid The learner.
     * @param \stdClass $item The interaction.
     * @param bool $markdone Mark done or un-mark.
     * @param array $detail Overrides of the client's completion detail.
     * @param string|null $postedtype The annotationtype the client posts, the item's own when null.
     * @return \stdClass
     */
    private function client_save(
        \stdClass $instance,
        int $userid,
        \stdClass $item,
        bool $markdone,
        array $detail = [],
        ?string $postedtype = null
    ): \stdClass {
        return util::save_progress(
            $instance->cmid,
            $userid,
            json_encode([(string) $item->id]),
            json_encode($detail + ['id' => (int) $item->id, 'xp' => 10, 'hasDetails' => true]),
            $markdone,
            $postedtype ?? $item->type,
            'details',
            1,
            100,
            100,
            $instance->id,
            10,
            false,
            $instance->course
        );
    }

    /**
     * The learner's payload carries the projection; the editor's carries the row as stored.
     */
    public function test_the_learner_payload_is_projected_and_the_editors_is_not(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $context, $graded, $plain, $student, $editor] = $this->setup_activity();

        $this->setUser($student);
        $items = util::get_items_for_viewer($instance->cmid, $context);
        $this->assertArrayNotHasKey('text2', $this->row($items, (int) $graded->id), 'the key reached the learner');
        // The fixture's learner_item() also rewrites the routing fields; the module puts them back.
        $projected = $this->row($items, (int) $graded->id);
        $this->assertSame('testgraded', $projected['type'], 'the projection rerouted the type');
        $this->assertEquals($instance->id, $projected['annotationid'], 'the projection rerouted the activity');
        $this->assertEquals($instance->cmid, $projected['cmid'], 'the projection rerouted the course module');
        $this->assertSame('kept', $this->row($items, (int) $plain->id)['text2'], 'a type that strips nothing lost a field');
        $this->assertTrue(is_array($items[0]), 'the rows changed shape');

        $cached = util::get_cached_items($instance->cmid);
        $this->assertSame(
            self::KEY,
            $this->row($cached, (int) $graded->id)['text2'],
            'the projection was written through the cache'
        );

        // A row whose type no enabled content type declares is withheld from the learner only.
        $orphan = $this->getDataGenerator()->get_plugin_generator('mod_flexbook')
            ->create_item($instance, ['type' => 'nosuchtype', 'text2' => self::KEY]);
        $this->assertNull($this->row(util::get_items_for_viewer($instance->cmid, $context), (int) $orphan->id));

        // What decides is this module's edit capability, so the parent's is taken away from the editor here.
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/interactivevideo:edit', CAP_PROHIBIT, $roleid, $context->id);
        $this->setUser($editor);
        $items = util::get_items_for_viewer($instance->cmid, $context);
        $this->assertSame(self::KEY, $this->row($items, (int) $graded->id)['text2'], 'the editor lost the key');
        $this->assertNotNull($this->row($items, (int) $orphan->id), 'the editor lost a row');
    }

    /**
     * The content type's get_content() receives the projection when a learner renders, the row for an editor.
     */
    public function test_the_render_arguments_are_projected_for_the_learner(): void {
        $this->resetAfterTest();
        [, , $graded, , $student, $editor] = $this->setup_activity();

        $this->setUser($student);
        $arg = json_decode(flexbook_output_fragment_getcontent(['id' => $graded->id]), true);
        $this->assertSame((int) $graded->id, (int) $arg['id'], 'the fixture did not render');
        $this->assertSame('testgraded', $arg['type'], 'get_content() was handed a rerouted type');
        $this->assertEquals($graded->cmid, $arg['cmid'], 'get_content() was handed a rerouted course module');
        $this->assertArrayNotHasKey('text2', $arg, 'get_content() was handed the key for a learner');

        $this->setUser($editor);
        $arg = json_decode(flexbook_output_fragment_getcontent(['id' => $graded->id]), true);
        $this->assertSame(self::KEY, $arg['text2'], 'get_content() lost the key for an editor');
    }

    /**
     * The player page and the embed page send the projection, not the raw rows.
     */
    public function test_the_payload_pages_send_the_projection(): void {
        global $CFG;
        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $this->assertStringContainsString(
            '$items = mod_flexbook\util::get_items_for_viewer($cm->id, $modulecontext);',
            $view,
            'view.php embeds the raw rows'
        );
        $this->assertStringContainsString("['id' => 'annotations', 'content' => json_encode(\$items, \$jsonflags)]", $view);

        $embed = file_get_contents($CFG->dirroot . '/mod/flexbook/embed.php');
        $this->assertMatchesRegularExpression(
            '/\$annotation = \(array\) mod_flexbook\\\\util::project_item_for_viewer\(\s*mod_flexbook\\\\util::get_item\(/',
            $embed,
            'embed.php sends the raw row'
        );
    }

    /**
     * The client may neither mark a server-graded interaction done nor un-mark it; a normal one it may.
     */
    public function test_save_progress_refuses_the_client_for_a_server_graded_item(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, , $graded, $plain, $student] = $this->setup_activity();
        $this->setUser($student);

        // Un-marking is refused as well, and posting another type's name changes nothing.
        foreach ([[true, null], [false, null], [true, 'richtext']] as [$markdone, $postedtype]) {
            try {
                $this->client_save($instance, (int) $student->id, $graded, $markdone, [], $postedtype);
                $this->fail('the client saved a server-graded interaction, markdone ' . (int) $markdone);
            } catch (\moodle_exception $e) {
                $this->assertSame('servergradeditem', $e->errorcode);
            }
        }
        $this->assertFalse($DB->record_exists('flexbook_log', ['annotationid' => $graded->id, 'userid' => $student->id]));

        // Control: the same request for a type that is not server-graded is accepted.
        $record = $this->client_save($instance, (int) $student->id, $plain, true);
        $this->assertSame([(string) $plain->id], json_decode($record->completeditems));
    }

    /**
     * A client's XP is clamped with its percent and its report view kept in step.
     */
    public function test_save_progress_keeps_percent_and_report_view_in_step_with_the_clamp(): void {
        $this->resetAfterTest();
        [$instance, , , $plain, $student] = $this->setup_activity();
        $this->setUser($student);

        $record = $this->client_save($instance, (int) $student->id, $plain, true, [
            'xp' => 999,
            'percent' => 99.9,
            'reportView' => '##now|1s|999',
        ]);
        $detail = json_decode(json_decode($record->completiondetails)[0]);
        $this->assertEquals(10, $detail->xp);
        $this->assertEquals(1, $detail->percent, 'the percent still says what the client claimed');
        $this->assertSame('##now|1s|10', $detail->reportView, 'the report view still shows the claimed XP');
    }

    /**
     * The trusted entry point writes the completion, the clamped XP, the log row, the grade and the state.
     */
    public function test_record_graded_completion_writes_the_completion_through_the_lock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        [$instance, , $graded, , $student] = $this->setup_activity([
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercentage' => 50,
        ]);

        require_once(__DIR__ . '/fixtures/recording_lock_factory.php');
        $factory = '\\mod_flexbook\\tests\\fixtures\\recording_lock_factory';
        $CFG->lock_factory = $factory;
        $factory::reset();

        $record = util::record_graded_completion(
            (int) $instance->cmid,
            (int) $student->id,
            (int) $graded->id,
            ['xp' => 25, 'reportView' => '##now|1s|25', 'details' => ['answer' => 'B']],
            '{"answer":"B"}'
        );

        $this->assertSame(
            [util::COMPLETION_LOCK_WAIT],
            $factory::timeouts_for("completion_{$instance->cmid}_{$student->id}"),
            'the write did not take the learner\'s completion lock'
        );

        $stored = $DB->get_record('flexbook_completion', ['cmid' => $instance->cmid, 'userid' => $student->id]);
        $this->assertSame([(string) $graded->id], json_decode($stored->completeditems));
        $this->assertEquals(10, (float) $stored->xp, 'the XP was not clamped to the interaction');
        $detail = json_decode(json_decode($stored->completiondetails)[0]);
        $this->assertEquals(1, $detail->percent);
        $this->assertSame('##now|1s|10', $detail->reportView);
        $this->assertSame('B', $detail->details->answer, 'the trusted detail was not kept');

        $log = $DB->get_record('flexbook_log', ['annotationid' => $graded->id, 'userid' => $student->id]);
        $this->assertSame('{"answer":"B"}', $log->text1);
        $this->assertSame('testgraded', $log->char1);
        $this->assertEquals($stored->id, $log->completionid);

        // One of two interactions worth 10 each: half the grade.
        $grades = grade_get_grades($instance->course, 'mod', 'flexbook', $instance->id, $student->id);
        $this->assertEquals(50, (float) $grades->items[0]->grades[$student->id]->grade);

        $completion = new \completion_info(get_course($instance->course));
        $cminfo = get_fast_modinfo($instance->course)->get_cm($instance->cmid);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cminfo, false, $student->id)->completionstate);
        $this->assertEquals(COMPLETION_COMPLETE, $record->overallcomplete);

        // A grader that sends no XP awards none, rather than the configured worth a legacy detail is credited.
        util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $graded->id, [], '');
        $stored = $DB->get_record('flexbook_completion', ['id' => $stored->id]);
        $this->assertEquals(0, (float) $stored->xp);

        // Withdrawing it removes the log row with the completion.
        util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $graded->id, [], '', false);
        $stored = $DB->get_record('flexbook_completion', ['id' => $stored->id]);
        $this->assertSame([], json_decode($stored->completeditems));
        $this->assertFalse($DB->record_exists('flexbook_log', ['annotationid' => $graded->id, 'userid' => $student->id]));
    }

    /**
     * A grader that sends no XP records none for a fresh learner, though the interaction is worth XP; one that sends it is kept.
     */
    public function test_record_graded_completion_without_xp_credits_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, , $graded, , $student] = $this->setup_activity();
        $other = $this->getDataGenerator()->create_and_enrol(get_course($instance->course), 'student');

        $this->assertGreaterThan(0, (float) $DB->get_field('flexbook_items', 'xp', ['id' => $graded->id]));

        util::record_graded_completion((int) $instance->cmid, (int) $other->id, (int) $graded->id, ['percent' => 1], '');
        $stored = $DB->get_record('flexbook_completion', ['cmid' => $instance->cmid, 'userid' => $other->id]);
        $this->assertSame([(string) $graded->id], json_decode($stored->completeditems));
        $this->assertEquals(0, (float) $stored->xp, 'the configured worth was credited to a grader that sent none');
        $this->assertEquals(0, json_decode(json_decode($stored->completiondetails)[0])->xp);
        $this->assertEquals(0, util::sum_completed_xp(
            array_map('json_decode', json_decode($stored->completiondetails)),
            json_decode($stored->completeditems),
            [(string) $graded->id => 10]
        ));

        // Control: the same call with XP set records it.
        util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $graded->id, ['xp' => 7], '');
        $stored = $DB->get_record('flexbook_completion', ['cmid' => $instance->cmid, 'userid' => $student->id]);
        $this->assertEquals(7, (float) $stored->xp);
    }

    /**
     * The trusted entry point refuses an interaction of another activity and one of a type that is not server-graded.
     */
    public function test_record_graded_completion_refuses_what_it_may_not_write(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, , , $plain, $student] = $this->setup_activity();
        [$other, , $othergraded] = $this->setup_activity();

        try {
            util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $othergraded->id, [], '');
            $this->fail('an interaction of another activity was recorded');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('unknown or non-gradable', $e->getMessage());
        }

        try {
            util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $plain->id, [], '');
            $this->fail('an interaction of a client-graded type was recorded');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('not of a server-graded content type', $e->getMessage());
        }
        $this->assertFalse($DB->record_exists('flexbook_log', ['userid' => $student->id]));

        try {
            $guestid = (int) guest_user()->id;
            util::record_graded_completion((int) $other->cmid, $guestid, (int) $othergraded->id, [], '');
            $this->fail('a guest\'s completion was recorded');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('real user', $e->getMessage());
        }

        // Control: the interaction of the activity, of the server-graded type, is recorded.
        $record = util::record_graded_completion((int) $other->cmid, (int) $student->id, (int) $othergraded->id, ['xp' => 4], '');
        $this->assertSame([(string) $othergraded->id], json_decode($record->completeditems));
    }

    /**
     * Without a threshold the graded path completes the activity only once every reachable interaction is done.
     */
    public function test_record_graded_completion_without_a_threshold_completes_on_every_interaction(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, , $graded, $plain, $student] = $this->setup_activity();

        util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $graded->id, ['xp' => 10], '');
        $stored = $DB->get_record('flexbook_completion', ['cmid' => $instance->cmid, 'userid' => $student->id]);
        $this->assertEquals(0, $stored->timecompleted, 'one interaction of two completed the activity');

        $this->setUser($student);
        $this->client_save($instance, (int) $student->id, $plain, true);
        util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $graded->id, ['xp' => 10], '');
        $stored = $DB->get_record('flexbook_completion', ['id' => $stored->id]);
        $this->assertGreaterThan(0, (int) $stored->timecompleted, 'every interaction done did not complete the activity');
    }

    /**
     * A server-graded type that declares no learner_item() stops the payload rather than sending its rows whole.
     */
    public function test_a_server_graded_type_without_a_projection_fails_closed(): void {
        $this->resetAfterTest();
        [$instance, $context, , , $student, $editor] = $this->setup_activity();
        set_config('enablecontenttypes', get_config('mod_flexbook', 'enablecontenttypes') . ',fbtestfixture_bare', 'mod_flexbook');
        $bare = $this->getDataGenerator()->get_plugin_generator('mod_flexbook')
            ->create_item($instance, ['type' => 'testbare', 'text2' => self::KEY]);

        $this->setUser($editor);
        $items = util::get_items_for_viewer($instance->cmid, $context);
        $this->assertNotNull($this->row($items, (int) $bare->id), 'control: the editor');

        $this->setUser($student);
        $this->expectException(\coding_exception::class);
        util::get_items_for_viewer($instance->cmid, $context);
    }

    /**
     * Switching a server-graded type off does not make its interactions writable from the browser.
     */
    public function test_save_progress_refuses_a_type_with_no_handler(): void {
        $this->resetAfterTest();
        [$instance, , $graded, , $student] = $this->setup_activity();
        $this->setUser($student);
        set_config('enablecontenttypes', 'ivplugin_richtext', 'mod_flexbook');

        $this->expectExceptionObject(new \moodle_exception('contenttypeunknown', 'mod_interactivevideo'));
        $this->client_save($instance, (int) $student->id, $graded, true);
    }

    /**
     * The browser may not write the log row of a server-graded type, through save_log or a recording.
     */
    public function test_log_writes_from_the_browser_are_refused_for_server_graded_types(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, , $graded, $plain, $student] = $this->setup_activity();
        $this->setUser($student);

        try {
            external\actions::save_log(0, (int) $student->id, (int) $graded->id, (int) $instance->cmid, '{"text1":"forged"}');
            $this->fail('save_log wrote the log row of a server-graded interaction');
        } catch (\moodle_exception $e) {
            $this->assertSame('servergradeditem', $e->errorcode);
        }
        try {
            external\actions::upload_recording(0, (int) $instance->cmid, (int) $graded->id, 'webm', 'AAAA');
            $this->fail('upload_recording wrote the log row of a server-graded interaction');
        } catch (\moodle_exception $e) {
            $this->assertSame('servergradeditem', $e->errorcode);
        }
        $this->assertFalse($DB->record_exists('flexbook_log', ['annotationid' => $graded->id]));

        // Control: the same save_log for a type that is not server-graded writes the row.
        external\actions::save_log(0, (int) $student->id, (int) $plain->id, (int) $instance->cmid, '{"text1":"mine"}');
        $this->assertTrue($DB->record_exists('flexbook_log', ['annotationid' => $plain->id, 'userid' => $student->id]));
    }

    /**
     * A learner cannot withdraw a server-graded result through delete_own_completion_data; a plain item still clears.
     */
    public function test_own_completion_data_of_a_server_graded_item_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $context, $graded, $plain, $student] = $this->setup_activity();
        $record = util::get_or_create_progress($instance->cmid, $student->id, $instance->course);
        $DB->update_record('flexbook_completion', (object) [
            'id' => $record->id,
            'completeditems' => json_encode([(string) $graded->id, (string) $plain->id]),
            'completiondetails' => json_encode([
                json_encode(['id' => $graded->id, 'xp' => 10]),
                json_encode(['id' => $plain->id, 'xp' => 10]),
            ]),
        ]);
        $logid = $DB->insert_record('flexbook_log', (object) [
            'userid' => $student->id,
            'cmid' => $instance->id,
            'annotationid' => $graded->id,
            'completionid' => $record->id,
            'char1' => 'testgraded',
            'text1' => 'answer',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $before = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->setUser($student);

        try {
            external\actions::delete_own_completion_data($context->id, $record->id, $graded->id, $student->id);
            $this->fail('A learner withdrew a server-graded result');
        } catch (\moodle_exception $e) {
            $this->assertSame('servergradeditem', $e->errorcode);
        }
        $after = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertSame($before->completeditems, $after->completeditems);
        $this->assertSame($before->completiondetails, $after->completiondetails);
        $this->assertTrue($DB->record_exists('flexbook_log', ['id' => $logid]), 'the log row was removed');

        // Control: the same learner clears the plain item of the same activity.
        $options = json_decode($DB->get_field('flexbook', 'displayoptions', ['id' => $instance->id]), true);
        $options['beforecompletionbehavior'] = ['allowdeleteprogress' => 1];
        $DB->set_field('flexbook', 'displayoptions', json_encode($options), ['id' => $instance->id]);
        $result = external\actions::delete_own_completion_data($context->id, $record->id, $plain->id, $student->id);
        $this->assertSame('success', $result['status']);
        $items = json_decode($DB->get_field('flexbook_completion', 'completeditems', ['id' => $record->id]));
        $this->assertNotContains((string) $plain->id, $items);
        $this->assertContains((string) $graded->id, $items);
    }

    /**
     * An interaction of another activity cannot be named through this activity's completion row.
     */
    public function test_own_completion_data_refuses_an_item_of_another_activity(): void {
        global $DB;
        $this->resetAfterTest();
        [$instance, $context, , , $student] = $this->setup_activity();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $other = $generator->create_instance(['course' => $instance->course]);
        $foreign = $generator->create_item($other, ['type' => 'richtext', 'xp' => 10]);
        $record = util::get_or_create_progress($instance->cmid, $student->id, $instance->course);
        $before = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->setUser($student);

        try {
            external\actions::delete_own_completion_data($context->id, $record->id, $foreign->id, $student->id);
            $this->fail('An item of another activity was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
        }
        $after = $DB->get_record('flexbook_completion', ['id' => $record->id]);
        $this->assertSame($before->completiondetails, $after->completiondetails);
    }

    /**
     * A replacing record of a lower retake lowers the XP in one write, as every Flexbook write does.
     */
    public function test_record_graded_completion_replaces_a_lower_retake_in_one_write(): void {
        global $CFG;
        $this->resetAfterTest();
        [$instance, , $graded, $plain, $student] = $this->setup_activity();
        $this->setUser($student);
        $this->client_save($instance, (int) $student->id, $plain, true);
        util::record_graded_completion((int) $instance->cmid, (int) $student->id, (int) $graded->id, ['xp' => 10], '');

        require_once(__DIR__ . '/fixtures/recording_lock_factory.php');
        $factory = '\\mod_flexbook\\tests\\fixtures\\recording_lock_factory';
        $CFG->lock_factory = $factory;
        $factory::reset();
        $studentid = (int) $student->id;
        $record = util::record_graded_completion((int) $instance->cmid, $studentid, (int) $graded->id, ['xp' => 4], '', true, true);
        $this->assertSame([util::COMPLETION_LOCK_WAIT], $factory::timeouts_for("completion_{$instance->cmid}_{$student->id}"));
        $this->assertEquals(14, (float) $record->xp);
        $details = array_map('json_decode', json_decode($record->completiondetails));
        $mine = array_values(array_filter($details, fn($d) => (int) $d->id === (int) $graded->id));
        $this->assertEquals(4, $mine[0]->xp);
        $grades = grade_get_grades($instance->course, 'mod', 'flexbook', $instance->id, $student->id);
        $this->assertEquals(70, (float) $grades->items[0]->grades[$student->id]->grade);
    }
}

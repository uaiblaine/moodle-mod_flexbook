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
use mod_flexbook\form\settings_form;
use mod_flexbook\tests\fixtures\base_form_probe;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/base_form_probe.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_contenttype.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_content.php');

/**
 * The findings of the security review that do not go through a web service.
 *
 * Each test names the request field or the page argument that used to decide something, and shows
 * that it no longer does, with a control proving the path under test was reached.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\form\base_form::class)]
#[CoversClass(\mod_flexbook\form\settings_form::class)]
#[CoversFunction('flexbook_pluginfile_resolve')]
#[CoversFunction('flexbook_can_access_log_file')]
#[CoversFunction('flexbook_output_fragment_format_text')]
#[CoversFunction('flexbook_validate_embed_access')]
#[CoversMethod(\mod_flexbook\util::class, 'resolve_preview')]
#[CoversMethod(\mod_flexbook\util::class, 'import_items')]
#[CoversMethod(\mod_flexbook\util::class, 'import_pack_from_draft')]
final class security_audit_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Reset after every test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Enrol a user with a role and act as them, resetting the page between logins.
     *
     * @param \stdClass $user The user.
     * @return void
     */
    private function act_as(\stdClass $user): void {
        global $PAGE;
        $PAGE = new \moodle_page();
        $this->setUser($user);
    }

    /**
     * Create a content bank item with a file of its own.
     *
     * @param \context $context Where the item lives.
     * @param int $userid Its author.
     * @param int $visibility Public or unlisted.
     * @return int The item id.
     */
    private function create_content(\context $context, int $userid, int $visibility = 1): int {
        $records = $this->getDataGenerator()->get_plugin_generator('core_contentbank')->generate_contentbank_data(
            'contenttype_testable',
            1,
            $userid,
            $context,
            false,
            'contentfile.h5p',
            'Item in ' . $context->get_context_name(false),
            $visibility
        );
        return (int) reset($records)->id;
    }

    /**
     * Build and submit the probe form with the given hidden fields.
     *
     * @param array $submitted The posted fields.
     * @return base_form_probe The submitted form.
     */
    private function submit_probe(array $submitted): base_form_probe {
        $class = base_form_probe::class;
        $submitted['_qf__' . str_replace('\\', '_', $class)] = 1;
        $class::mock_submit($submitted);
        return new $class(null, null, 'post', '', [], true, $submitted);
    }

    /**
     * Invoke a protected method of a form.
     *
     * @param object $form The form.
     * @param string $method The method name.
     * @return mixed What it returns.
     */
    private function call(object $form, string $method) {
        $reflection = new \ReflectionMethod($form, $method);
        $reflection->setAccessible(true);
        return $reflection->invoke($form);
    }

    /**
     * The interaction form asks for the editor's capability, not the course-level :addinstance.
     *
     * The teacher keeps :addinstance and loses :edit in this one activity; the control is the same
     * teacher on a sibling activity, where both are held.
     *
     * @return void
     */
    public function test_the_interaction_form_requires_edit(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $mine = $this->create_flexbook([], $course);
        $locked = $this->create_flexbook([], $course);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('mod/flexbook:edit', CAP_PROHIBIT, $roleid, $locked->contextid, true);
        $this->act_as($teacher);

        // A content type's form, which inherits the check: base_form itself is refused (base_form_registered_form_test).
        $own = new \ivplugin_richtext\fbform(null, null, 'post', '', [], true, ['id' => 0, 'annotationid' => $mine->id]);
        $this->call($own, 'check_access_for_dynamic_submission');
        $this->assertTrue(has_capability('mod/flexbook:addinstance', \context_course::instance($course->id)));

        $form = new base_form(null, null, 'post', '', [], true, ['id' => 0, 'annotationid' => $locked->id]);
        $this->expectException(\required_capability_exception::class);
        $this->call($form, 'check_access_for_dynamic_submission');
    }

    /**
     * Whatever a content type does with get_data(), the ids in it are the authorised activity's.
     *
     * @return void
     */
    public function test_submitted_data_carries_the_authorised_ids(): void {
        $this->setAdminUser();
        $mine = $this->create_flexbook();
        $other = $this->create_flexbook();
        $item = $this->create_item($mine);

        $data = $this->submit_probe([
            'id' => $item->id,
            'type' => 'richtext',
            'contextid' => $other->contextid,
            'annotationid' => $other->id,
            'cmid' => $other->cmid,
            'courseid' => $other->courseid,
        ])->get_data();

        $this->assertNotNull($data, 'control: the probe submitted');
        $this->assertSame((int) $mine->id, (int) $data->annotationid);
        $this->assertSame((int) $mine->cmid, (int) $data->cmid);
        $this->assertSame((int) $mine->courseid, (int) $data->courseid);
        $this->assertSame((int) $mine->contextid, (int) $data->contextid);
    }

    /**
     * The id in get_data() is the resolved interaction's, not the text the browser posted.
     *
     * The probe's id element is PARAM_RAW, as the real forms', so a content type that writes get_data()->id
     * without calling the parent would otherwise take "<id>abc".
     *
     * @return void
     */
    public function test_submitted_id_is_pinned_to_the_resolved_interaction(): void {
        $this->setAdminUser();
        $mine = $this->create_flexbook();
        $item = $this->create_item($mine);

        $data = $this->submit_probe([
            'id' => $item->id . 'abc',
            'type' => 'richtext',
            'annotationid' => $mine->id,
        ])->get_data();
        $this->assertNotNull($data, 'control: the probe submitted');
        $this->assertSame((int) $item->id, $data->id);

        // Creating: no interaction is resolved, so the id is 0 whatever was posted. The probe is no content type's
        // form, so the type its registry would derive is set the way that derivation leaves it.
        $submitted = [
            'id' => '0abc',
            'type' => 'richtext',
            'annotationid' => $mine->id,
            '_qf__' . str_replace('\\', '_', base_form_probe::class) => 1,
        ];
        base_form_probe::mock_submit($submitted);
        $form = new base_form_probe(null, null, 'post', '', [], true, $submitted);
        (new \ReflectionProperty(\mod_flexbook\form\base_form::class, 'targettype'))->setValue($form, 'richtext');
        $data = $form->get_data();
        $this->assertNotNull($data, 'control: the new-item submission went through');
        $this->assertSame(0, $data->id);
    }

    /**
     * A newly chosen content bank item must be usable; one already stored is not re-checked.
     *
     * A second editor cannot see the unlisted item another teacher picked, and must still be able to
     * save the interaction. Choosing an unlisted item of somebody else, or another course's item, is
     * a form error. The public item of the course is the control that a new choice can be saved.
     *
     * @return void
     */
    public function test_only_a_newly_chosen_content_item_is_checked(): void {
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $mine = $this->create_flexbook([], $course);
        $author = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $editor = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $coursecontext = \context_course::instance($course->id);
        $unlisted = \core_contentbank\content::VISIBILITY_UNLISTED;
        $stored = $this->create_content($coursecontext, (int) $author->id, $unlisted);
        $hidden = $this->create_content($coursecontext, (int) $author->id, $unlisted);
        $public = $this->create_content($coursecontext, (int) $author->id);
        $foreign = $this->create_content(\context_course::instance($other->id), (int) $author->id);
        $item = $this->create_item($mine, ['type' => 'contentbank', 'contentid' => $stored]);
        $this->act_as($editor);
        $this->assertFalse(\ivplugin_contentbank\main::can_use_content($stored, (int) $course->id), 'precondition');

        $fields = ['id' => $item->id, 'type' => 'contentbank', 'annotationid' => $mine->id];
        $data = $this->submit_probe($fields + ['contentid' => $stored])->get_data();
        $this->assertNotNull($data, 'the stored item does not stop an edit');
        $this->assertSame($stored, (int) $data->contentid);

        $data = $this->submit_probe($fields + ['contentid' => $public])->get_data();
        $this->assertSame($public, (int) $data->contentid, 'control: a usable new choice is saved');

        foreach (['somebody else\'s unlisted item' => $hidden, 'another course\'s item' => $foreign] as $name => $id) {
            $form = $this->submit_probe($fields + ['contentid' => $id]);
            $this->assertNull($form->get_data(), "{$name} was accepted");
            $property = new \ReflectionProperty($form, '_form');
            $property->setAccessible(true);
            $this->assertSame(
                get_string('invalidcontentid', 'ivplugin_contentbank'),
                $property->getValue($form)->getElementError('contentid'),
                $name
            );
        }
    }

    /**
     * The course settings land on the course of the context authorised, not the posted courseid.
     *
     * @return void
     */
    public function test_course_settings_are_written_for_the_authorised_course(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $victim = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->act_as($teacher);

        $submitted = [
            'contextid' => \context_course::instance($course->id)->id,
            'courseid' => $victim->id,
            'endscreentext' => ['text' => 'Mine', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
        ];
        $submitted['_qf__' . str_replace('\\', '_', settings_form::class)] = 1;
        settings_form::mock_submit($submitted);
        $form = new settings_form(null, null, 'post', '', [], true, $submitted);
        $this->call($form, 'check_access_for_dynamic_submission');
        $form->process_dynamic_submission();

        $this->assertTrue($DB->record_exists('flexbook_settings', ['courseid' => $course->id]), 'control: saved');
        $this->assertFalse($DB->record_exists('flexbook_settings', ['courseid' => $victim->id]));
    }

    /**
     * The course settings capability is checked in the course, not in a context inside it.
     *
     * A student granted mod/flexbook:manage in one activity of the course must not reach the
     * course-wide row by naming that activity's context.
     *
     * @return void
     */
    public function test_course_settings_require_manage_in_the_course(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/flexbook:manage', CAP_ALLOW, $roleid, $flexbook->contextid, true);
        $this->act_as($student);
        $this->assertTrue(has_capability('mod/flexbook:manage', \context::instance_by_id($flexbook->contextid)));

        $form = new settings_form(null, null, 'post', '', [], true, ['contextid' => $flexbook->contextid]);
        $resolved = $this->call($form, 'get_context_for_dynamic_submission');
        $this->assertEquals(\context_course::instance($course->id)->id, $resolved->id);
        $this->expectException(\required_capability_exception::class);
        $this->call($form, 'check_access_for_dynamic_submission');
    }

    /**
     * A log file is readable through one activity only when the log belongs to that activity.
     *
     * @return void
     */
    public function test_log_file_access_is_confined_to_the_activity(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $mine = $this->create_flexbook([], $course);
        $other = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $log = function (\stdClass $flexbook) use ($DB, $learner) {
            return (int) $DB->insert_record('flexbook_log', (object) [
                'userid' => $learner->id,
                'cmid' => $flexbook->cmid,
                'annotationid' => 0,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        };
        $ownlog = $log($mine);
        $foreignlog = $log($other);
        $this->act_as($teacher);
        $context = \context_module::instance($mine->cmid);

        $this->assertTrue(flexbook_can_access_log_file($ownlog, $context, $mine->cmid), 'control: own activity log');
        $this->assertFalse(flexbook_can_access_log_file($foreignlog, $context, $mine->cmid));
    }

    /**
     * Ask flexbook_pluginfile_resolve() for a file, answering with its content or the refusal.
     *
     * The refusal sends a 404 header, which PHPUnit's own output has already made impossible; only
     * that warning is silenced.
     *
     * @param \stdClass $flexbook The activity whose URL is used.
     * @param string $area The file area.
     * @param int $itemid The item id in the URL.
     * @return string The file content, or 'refused'.
     */
    private function serve(\stdClass $flexbook, string $area, int $itemid): string {
        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        set_error_handler(fn($errno, $message) => str_starts_with($message, 'Cannot modify header information'), E_WARNING);
        try {
            $file = flexbook_pluginfile_resolve($course, $cm, \context_module::instance($cm->id), $area, [$itemid, 'a.txt']);
            return $file->get_content();
        } catch (\moodle_exception $e) {
            $this->assertSame('filenotfound', $e->errorcode);
            return 'refused';
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Each kind of area is served, a log of another activity and an unlisted area are not.
     *
     * The foreign log's file sits in this activity's context under the other activity's log id, so
     * only the log's own course module tells them apart; the teacher reads reports in both.
     *
     * @return void
     */
    public function test_pluginfile_serves_only_its_own_areas(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $mine = $this->create_flexbook([], $course);
        $other = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $log = function (\stdClass $flexbook) use ($DB, $learner) {
            return (int) $DB->insert_record('flexbook_log', (object) [
                'userid' => $learner->id,
                'cmid' => $flexbook->cmid,
                'annotationid' => 0,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        };
        $ownlog = $log($mine);
        $foreignlog = $log($other);
        $files = [
            ['content', 7],
            ['endscreentext', 0],
            ['attachments', $ownlog],
            ['attachments', $foreignlog],
            ['public', 7],
            ['unpacked', 7],
        ];
        $fs = get_file_storage();
        foreach ($files as [$area, $itemid]) {
            $fs->create_file_from_string([
                'contextid' => $mine->contextid,
                'component' => 'mod_flexbook',
                'filearea' => $area,
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => 'a.txt',
            ], "{$area} {$itemid}");
        }
        $this->act_as($teacher);

        $this->assertSame('content 7', $this->serve($mine, 'content', 7), 'control: an item area');
        $this->assertSame('endscreentext 0', $this->serve($mine, 'endscreentext', 0), 'control: the instance area');
        $this->assertSame("attachments {$ownlog}", $this->serve($mine, 'attachments', $ownlog), 'control: own log');
        $this->assertSame('public 7', $this->serve($mine, 'public', 7), 'control: an open area');
        $this->assertSame('refused', $this->serve($mine, 'attachments', $foreignlog), 'another activity\'s log');
        $this->assertSame('refused', $this->serve($mine, 'unpacked', 7), 'an area the plugin does not serve');

        // And the callback serves what the resolver decided, nothing else.
        global $CFG;
        $lib = file_get_contents($CFG->dirroot . '/mod/flexbook/lib.php');
        $start = strpos($lib, 'function flexbook_pluginfile($course');
        $body = substr($lib, $start, strpos($lib, "\n}\n", $start) - $start);
        $this->assertStringContainsString('$file = flexbook_pluginfile_resolve($course, $cm, $context, $filearea, $args);', $body);
        $this->assertSame(1, substr_count($body, 'send_stored_file('));
    }

    /**
     * An embedded interaction is authorised by its own activity, not by the cmid stored on its row.
     *
     * @return void
     */
    public function test_embed_access_resolves_the_items_own_activity(): void {
        $course = $this->getDataGenerator()->create_course();
        $mine = $this->create_flexbook([], $course);
        $elsewhere = $this->create_flexbook();
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $own = $this->create_item($mine);
        // A row of the other course's activity whose stored cmid names the learner's own one.
        $planted = $this->create_item($elsewhere, ['cmid' => $mine->cmid]);
        $this->act_as($learner);

        $resolved = flexbook_validate_embed_access((int) $own->id);
        $this->assertEquals($mine->cmid, $resolved['cm']->id, 'control: the learner\'s own interaction');

        $this->act_as($learner);
        try {
            flexbook_validate_embed_access((int) $planted->id);
            $this->fail('An interaction of another course was embedded on the strength of its stored cmid.');
        } catch (\moodle_exception $e) {
            // Refused by require_login(): not enrolled there, sent to the enrolment page.
            $this->assertContains($e->errorcode, ['requireloginerror', 'redirecterrordetected']);
        }
    }

    /**
     * preview=1 counts only for staff; a learner asking for it is not previewing.
     *
     * @return void
     */
    public function test_preview_is_honoured_only_for_staff(): void {
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $context = \context_module::instance($flexbook->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->act_as($teacher);
        $this->assertTrue(util::resolve_preview(true, $context), 'control: an editor previews');
        $this->assertFalse(util::resolve_preview(false, $context), 'not asking is not previewing');

        $this->act_as($learner);
        $this->assertFalse(util::resolve_preview(true, $context));
    }

    /**
     * view.php decides preview through resolve_preview(), before the view event it skips.
     *
     * @return void
     */
    public function test_view_takes_preview_from_the_resolver(): void {
        global $CFG;
        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $decided = strpos($view, '$preview = \mod_flexbook\util::resolve_preview($previewrequested, $modulecontext);');
        $this->assertNotFalse($decided, 'view.php must take preview from resolve_preview()');
        $this->assertGreaterThan($decided, strpos($view, '\\mod_flexbook\\event\\course_module_viewed::create('));
        $this->assertSame(1, preg_match_all('/optional_param\(\'preview\'/', $view));
        $this->assertStringContainsString('$previewrequested = (bool) optional_param(\'preview\'', $view);
    }

    /**
     * report.php shows the group the group mode allows, not the one in the address.
     *
     * @return void
     */
    public function test_report_page_resolves_its_group(): void {
        global $CFG;
        $report = file_get_contents($CFG->dirroot . '/mod/flexbook/report.php');
        $this->assertMatchesRegularExpression(
            '/\$group = \\\\mod_flexbook\\\\util::resolve_report_group\(\$cm, \$context, \(int\) groups_get_activity_group\(/',
            $report
        );
        $this->assertStringNotContainsString("optional_param('group'", $report);
    }

    /**
     * The set-as-default button is offered only to those who may save course defaults.
     *
     * @return void
     */
    public function test_set_as_default_is_offered_only_with_course_manage(): void {
        global $CFG, $PAGE;
        $this->setAdminUser();
        $PAGE->set_context(\context_system::instance());
        $output = $PAGE->get_renderer('core');
        $this->assertStringContainsString(
            'bulk-setdefault-btn',
            $output->render_from_template('mod_flexbook/editor/bulktoolbar', ['cansetdefaults' => true]),
            'control: offered with the flag'
        );
        $this->assertStringNotContainsString(
            'bulk-setdefault-btn',
            $output->render_from_template('mod_flexbook/editor/bulktoolbar', ['cansetdefaults' => false])
        );
        $page = file_get_contents($CFG->dirroot . '/mod/flexbook/interactions.php');
        $this->assertStringContainsString(
            '"cansetdefaults" => coursestaff::is_staff($coursecontext, \'mod/flexbook:manage\'),',
            $page
        );
    }

    /**
     * Pasting a content bank interaction copies the item when the destination cannot reach it.
     *
     * The request names the source course; it used to decide the copy, so naming the destination
     * as the source kept a link to the other course's item. The category item is the control: the
     * destination reaches it, so it is shared rather than copied.
     *
     * @return void
     */
    public function test_import_copies_content_the_destination_cannot_reach(): void {
        global $DB, $USER;
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $source = $this->create_flexbook([], $this->getDataGenerator()->create_course(['category' => $category->id]));
        $target = $this->create_flexbook([], $this->getDataGenerator()->create_course(['category' => $category->id]));
        $coursecontent = $this->create_content(\context_course::instance($source->courseid), (int) $USER->id);
        $categorycontent = $this->create_content(\context_coursecat::instance($category->id), (int) $USER->id);
        $items = [
            $this->create_item($source, ['type' => 'contentbank', 'title' => 'course', 'contentid' => $coursecontent]),
            $this->create_item($source, ['type' => 'contentbank', 'title' => 'category', 'contentid' => $categorycontent]),
        ];

        // The source course as the request names it: the destination's own id.
        util::import_items(
            $target->courseid,
            $target->courseid,
            $target->cmid,
            $source->cmid,
            $target->id,
            $items,
            $target->contextid
        );

        $links = $DB->get_records_menu('flexbook_items', ['annotationid' => $target->id], '', 'title, contentid');
        $this->assertEquals($categorycontent, $links['category'], 'control: a reachable item is shared');
        $this->assertNotEquals($coursecontent, $links['course'], 'the other course\'s item is not linked');
        if ($links['course'] !== null) {
            $copy = $DB->get_record('contentbank_content', ['id' => $links['course']], '*', MUST_EXIST);
            $this->assertEquals(\context_course::instance($target->courseid)->id, $copy->contextid);
        }
    }

    /**
     * A pack names its own file areas; only the interaction's areas are written.
     *
     * @return void
     */
    public function test_a_pack_cannot_write_outside_the_item_areas(): void {
        global $USER;
        $this->setAdminUser();
        $this->enable_all_contenttypes();
        $flexbook = $this->create_flexbook();
        $fs = get_file_storage();
        $usercontext = \context_user::instance($USER->id);

        $files = [
            '$$5$$page.txt' => ['area' => 'content', 'filename' => 'page.txt'],
            '$$5$$answer.txt' => ['area' => 'attachments', 'filename' => 'answer.txt'],
            '$$5$$open.txt' => ['area' => 'posterimage', 'filename' => 'open.txt'],
        ];
        $pack = ['format' => 'flexbook', 'version' => 1, 'items' => [[
            'id' => 5,
            'type' => 'richtext',
            'title' => 'Packed',
            'timestamp' => 0,
            'xp' => 0,
            'hascompletion' => 0,
            'files' => [],
        ]]];
        $archive = ['items.json' => [json_encode($pack)]];
        foreach ($files as $name => $meta) {
            $pack['items'][0]['files'][] = $meta + ['formattedfilename' => $name, 'itemid' => 5];
            $archive[$name] = ['packed ' . $meta['area']];
        }
        $archive['items.json'] = [json_encode($pack)];

        $draftitemid = file_get_unused_draft_itemid();
        (new \zip_packer())->archive_to_storage(
            $archive,
            $usercontext->id,
            'user',
            'draft',
            $draftitemid,
            '/',
            'pack.fbz'
        );

        $result = util::import_pack_from_draft(
            $flexbook->contextid,
            $flexbook->id,
            $flexbook->cmid,
            $flexbook->courseid,
            $draftitemid
        );
        $newid = (int) $result['items'][0]->id;

        $this->assertNotFalse(
            $fs->get_file($flexbook->contextid, 'mod_flexbook', 'content', $newid, '/', 'page.txt'),
            'control: the item area is written'
        );
        $this->assertFalse($fs->get_file($flexbook->contextid, 'mod_flexbook', 'attachments', $newid, '/', 'answer.txt'));
        $this->assertFalse($fs->get_file($flexbook->contextid, 'mod_flexbook', 'posterimage', $newid, '/', 'open.txt'));
    }

    /**
     * The format_text fragment formats only under a Flexbook the caller can open.
     *
     * The context comes from core's fragment service, which validated it; a contextid argument
     * decides nothing.
     *
     * @return void
     */
    public function test_format_text_requires_a_flexbook_the_caller_can_open(): void {
        $course = $this->getDataGenerator()->create_course();
        $mine = $this->create_flexbook([], $course);
        $other = $this->create_flexbook();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->act_as($learner);
        $own = \context_module::instance($mine->cmid);

        $html = flexbook_output_fragment_format_text(['context' => $own, 'text' => '<b>x</b>', 'format' => FORMAT_HTML]);
        $this->assertStringContainsString('<b>x</b>', $html, 'control: the learner\'s own Flexbook');

        $refused = [
            'another course\'s Flexbook' => \context_module::instance($other->cmid),
            'a module that is not a Flexbook' => \context_module::instance($page->cmid),
            'the course' => \context_course::instance($course->id),
            'no context at all' => null,
        ];
        foreach ($refused as $name => $context) {
            try {
                flexbook_output_fragment_format_text([
                    'context' => $context,
                    'contextid' => $own->id,
                    'text' => 'x',
                    'format' => FORMAT_HTML,
                ]);
                $this->fail("Formatted under {$name}.");
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['nopermissions', 'invalidcontext'], $name);
            }
        }
    }
}

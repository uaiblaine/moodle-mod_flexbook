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

use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Which context levels and areas the file function serves.
 *
 * Core calls a module's file function for any context of its component, with a course module only in a
 * module context. A refusal that says nothing is filenotfound; one by require_login() or the capability
 * check is another error code, raised before the file is looked up.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_pluginfile_resolve')]
final class pluginfile_test extends \advanced_testcase {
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
     * Store a.txt in any context, area and item.
     *
     * @param \context $context The context.
     * @param string $filearea The area.
     * @param int $itemid The item id.
     * @return void
     */
    private function store_in(\context $context, string $filearea, int $itemid): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_flexbook',
            'filearea' => $filearea,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => 'a.txt',
        ], "{$filearea} {$itemid}");
    }

    /**
     * Ask for a.txt the way core calls the plugin: with no course module outside a module context.
     *
     * The not-found refusal sends a 404 header, which PHPUnit's own output has already made impossible;
     * only that warning is silenced.
     *
     * @param \context $context The context the URL names.
     * @param \stdClass $course The course core resolved, the site's outside a course.
     * @param \stdClass|null $cm The course module, null outside a module context.
     * @param string $filearea The area.
     * @param int $itemid The item id.
     * @return string The file content, or 'not found'; any other refusal throws.
     */
    private function serve(\context $context, \stdClass $course, ?\stdClass $cm, string $filearea, int $itemid): string {
        return $this->serve_args($context, $course, $cm, $filearea, [$itemid, 'a.txt']);
    }

    /**
     * Ask for a file with the raw URL arguments core hands over (item id, path, name), as strings.
     *
     * @param \context $context The context the URL names.
     * @param \stdClass $course The course core resolved.
     * @param \stdClass|null $cm The course module, null outside a module context.
     * @param string $filearea The area.
     * @param array $args The arguments after the area, the item id first and the file name last.
     * @return string The file content, or 'not found'; any other refusal throws.
     */
    private function serve_args(\context $context, \stdClass $course, ?\stdClass $cm, string $filearea, array $args): string {
        global $PAGE;
        // Each request has its own page: a page whose theme an earlier call set up refuses the next require_login().
        $PAGE = new \moodle_page();
        set_error_handler(fn($errno, $message) => str_starts_with($message, 'Cannot modify header information'), E_WARNING);
        try {
            return flexbook_pluginfile_resolve($course, $cm, $context, $filearea, $args)->get_content();
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'filenotfound') {
                throw $e;
            }
            return 'not found';
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Ask for a file in the activity's own module context.
     *
     * @param \stdClass $flexbook The activity, as create_flexbook() returns it.
     * @param string $filearea The area.
     * @param int $itemid The item id.
     * @return string The file content, or 'not found'; any other refusal throws.
     */
    private function serve_in_module(\stdClass $flexbook, string $filearea, int $itemid): string {
        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        return $this->serve(\context_module::instance($cm->id), get_course($cm->course), $cm, $filearea, $itemid);
    }

    /**
     * A log area asked for at course level is not found for a report reader, and nothing reads the missing module.
     *
     * Without the level check the log branch read the id of a course module that is null there, and handed the
     * course context to a group helper typed \context_module. The control is the same teacher reading the same
     * learner's file at module level.
     *
     * @return void
     */
    public function test_a_log_area_at_course_level_is_not_found(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $logid = (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $learner->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $coursecontext = \context_course::instance($course->id);
        $this->store_in(\context_module::instance($flexbook->cmid), 'attachments', $logid);
        $this->store_in($coursecontext, 'attachments', $logid);

        $this->setUser($teacher);
        $this->assertTrue(has_capability('mod/flexbook:viewreport', $coursecontext), 'control: the teacher reads reports');
        $this->assertSame("attachments {$logid}", $this->serve_in_module($flexbook, 'attachments', $logid), 'control');

        $this->assertSame('not found', $this->serve($coursecontext, get_course($course->id), null, 'attachments', $logid));
    }

    /**
     * A directory entry of a served area is not found, as in Interactive Video; the file beside it is served.
     *
     * The file storage answers the name '.' with the directory's own record, which the sender would answer with an
     * empty page.
     *
     * @return void
     */
    public function test_a_directory_entry_of_a_served_area_is_not_found(): void {
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $this->store_in($context, 'content', 7);
        $entry = get_file_storage()->get_file($context->id, 'mod_flexbook', 'content', 7, '/', '.');
        $this->assertTrue($entry->is_directory(), 'precondition');

        $this->setUser($teacher);
        $course = get_course($cm->course);
        $this->assertSame('content 7', $this->serve_args($context, $course, $cm, 'content', ['7', 'a.txt']), 'control');
        $this->assertSame('not found', $this->serve_args($context, $course, $cm, 'content', ['7', '.']));
    }

    /**
     * A directory entry of the course-level end screen is not found either; its file is served.
     *
     * @return void
     */
    public function test_a_directory_entry_at_course_level_is_not_found(): void {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $coursecontext = \context_course::instance($course->id);
        $this->store_in($coursecontext, 'endscreentext', 0);

        $this->setUser($teacher);
        $course = get_course($course->id);
        $served = $this->serve_args($coursecontext, $course, null, 'endscreentext', ['0', 'a.txt']);
        $this->assertSame('endscreentext 0', $served, 'control');
        $this->assertSame('not found', $this->serve_args($coursecontext, $course, null, 'endscreentext', ['0', '.']));
    }

    /**
     * A non-numeric item id in a learner-owned area is not found, with no database error; a real id is served.
     *
     * The id reaches a query on the log table, which PostgreSQL refuses for a string it cannot read as a number.
     *
     * @return void
     */
    public function test_a_non_numeric_item_id_in_a_log_area_is_not_found(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $logid = (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $learner->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $this->store_in($context, 'attachments', $logid);

        $this->setUser($learner);
        $course = get_course($cm->course);
        $served = $this->serve_args($context, $course, $cm, 'attachments', [(string) $logid, 'a.txt']);
        $this->assertSame("attachments {$logid}", $served, 'control');
        foreach (['abc', "{$logid}abc", '', '-1', '1.5'] as $bad) {
            $this->assertSame('not found', $this->serve_args($context, $course, $cm, 'attachments', [$bad, 'a.txt']), "'{$bad}'");
        }
    }

    /**
     * A non-numeric item id is not read as item 0, which the course's default end screen uses.
     *
     * @return void
     */
    public function test_a_non_numeric_item_id_is_not_item_zero(): void {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $coursecontext = \context_course::instance($course->id);
        $this->store_in($coursecontext, 'endscreentext', 0);

        $this->setUser($teacher);
        $course = get_course($course->id);
        $served = $this->serve_args($coursecontext, $course, null, 'endscreentext', ['0', 'a.txt']);
        $this->assertSame('endscreentext 0', $served, 'control');
        $this->assertSame('not found', $this->serve_args($coursecontext, $course, null, 'endscreentext', ['abc', 'a.txt']));
    }

    /**
     * At course level only the default end screen is served; the activity's own areas are not found there.
     *
     * @return void
     */
    public function test_only_the_course_default_end_screen_is_served_at_course_level(): void {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $coursecontext = \context_course::instance($course->id);
        $this->store_in($coursecontext, 'endscreentext', 0);
        $this->store_in($coursecontext, 'content', 7);
        $this->store_in($coursecontext, 'public', 7);

        $this->setUser($teacher);
        $course = get_course($course->id);
        $this->assertSame('endscreentext 0', $this->serve($coursecontext, $course, null, 'endscreentext', 0), 'control');
        $this->assertSame('not found', $this->serve($coursecontext, $course, null, 'content', 7), 'an item area');
        $this->assertSame('not found', $this->serve($coursecontext, $course, null, 'public', 7), 'an open area');
    }

    /**
     * The course's default end screen is served to those who may set the defaults or add a Flexbook in the course,
     * each capability alone being enough; a learner of the course, a user outside it, and a user holding the
     * capability through a category role who cannot enter the course are refused before the file is looked up.
     *
     * @return void
     */
    public function test_the_course_default_end_screen_is_served_to_its_editors(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $learner = $generator->create_and_enrol($course, 'student');
        $outsider = $generator->create_user();
        $coursecontext = \context_course::instance($course->id);
        $this->store_in($coursecontext, 'endscreentext', 0);
        $course = get_course($course->id);

        // A learner holding one of the two capabilities and nothing else of an editor.
        $single = [];
        foreach (['mod/flexbook:manage', 'mod/flexbook:addinstance'] as $capability) {
            $roleid = $generator->create_role(['shortname' => str_replace(['mod/flexbook:', ':'], '', $capability) . 'only']);
            assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance()->id);
            $user = $generator->create_and_enrol($course, 'student');
            role_assign($roleid, $user->id, $coursecontext->id);
            $single[$capability] = $user;
        }
        // An editor of the category's courses who is not enrolled in this one.
        $categoryeditor = $generator->create_user();
        $editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        role_assign($editingteacher, $categoryeditor->id, \context_coursecat::instance($category->id)->id);

        $this->setUser($teacher);
        $this->assertSame('endscreentext 0', $this->serve($coursecontext, $course, null, 'endscreentext', 0), 'control');
        foreach ($single as $capability => $user) {
            $this->setUser($user);
            $this->assertSame(
                'endscreentext 0',
                $this->serve($coursecontext, $course, null, 'endscreentext', 0),
                "{$capability} alone is not enough"
            );
        }

        $this->setUser($learner);
        try {
            $this->serve($coursecontext, $course, null, 'endscreentext', 0);
            $this->fail('The course end screen was served to a learner.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($categoryeditor);
        $this->assertTrue(
            has_capability('mod/flexbook:manage', $coursecontext),
            'Precondition: the category role grants the capability in the course'
        );
        foreach (['an editor who cannot enter the course' => $categoryeditor, 'a user outside it' => $outsider] as $who => $user) {
            $this->setUser($user);
            try {
                $this->serve($coursecontext, $course, null, 'endscreentext', 0);
                $this->fail("The course end screen was served to {$who}.");
            } catch (\moodle_exception $e) {
                // Refused by require_login(), before the capability and the file are looked at.
                $this->assertNotSame('filenotfound', $e->errorcode, $who);
                $this->assertNotSame('nopermissions', $e->errorcode, $who);
            }
        }
    }

    /**
     * Outside a course or a module nothing is served, an area open at module level included.
     *
     * @return void
     */
    public function test_nothing_is_served_in_the_system_context(): void {
        $this->setAdminUser();
        $systemcontext = \context_system::instance();
        $this->store_in($systemcontext, 'public', 0);
        $this->store_in($systemcontext, 'endscreentext', 0);

        $this->assertSame('not found', $this->serve($systemcontext, get_site(), null, 'public', 0));
        $this->assertSame('not found', $this->serve($systemcontext, get_site(), null, 'endscreentext', 0));
    }

    /**
     * A module context reached without its course module is not found; the control passes the module.
     *
     * @return void
     */
    public function test_a_module_context_without_its_course_module_is_not_found(): void {
        $flexbook = $this->create_flexbook();
        $context = \context_module::instance($flexbook->cmid);
        $this->store_in($context, 'public', 7);
        $this->setAdminUser();

        $this->assertSame('public 7', $this->serve_in_module($flexbook, 'public', 7), 'control');
        $this->assertSame('not found', $this->serve($context, get_course($flexbook->courseid), null, 'public', 7));
    }

    /**
     * A learner whose role prohibits viewing the activity reads none of its content.
     *
     * Refused by require_login() first (the activity is not uservisible without mod/flexbook:view); the
     * capability check after it is a second line. The control is the same learner before the prohibition.
     *
     * @return void
     */
    public function test_a_learner_without_the_view_capability_reads_no_content(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context = \context_module::instance($flexbook->cmid);
        $this->store_in($context, 'content', 7);

        $this->setUser($learner);
        $this->assertSame('content 7', $this->serve_in_module($flexbook, 'content', 7), 'control');

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/flexbook:view', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        rebuild_course_cache($course->id, true);

        try {
            $this->serve_in_module($flexbook, 'content', 7);
            $this->fail('Content was served to a learner whose role prohibits viewing the activity.');
        } catch (\moodle_exception $e) {
            $this->assertNotSame('filenotfound', $e->errorcode);
        }
    }
}

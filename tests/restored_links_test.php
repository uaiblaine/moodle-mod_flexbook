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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/backup/moodle2/restore_flexbook_activity_task.class.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');

/**
 * A copy of a book keeps working: its links lead to the copied course, and an empty map stays a map.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\backup_flexbook_json_element::class)]
#[CoversClass(\backup_flexbook_course_settings::class)]
#[CoversClass(\restore_flexbook_activity_task::class)]
#[CoversClass(\restore_flexbook_decode_content::class)]
#[CoversClass(\restore_flexbook_course_settings::class)]
#[CoversClass(\restore_flexbook_activity_structure_step::class)]
final class restored_links_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Copy a course with its users into a new one, or into one that is there.
     *
     * @param int $courseid The course.
     * @param int $newcourseid The course to copy into, 0 for a new one.
     * @return int The id of the course copied into.
     */
    private function copy_course(int $courseid, int $newcourseid = 0): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        $bc->execute_plan();
        $results = $bc->get_results();
        $bc->destroy();
        if (!file_exists($basepath . '/moodle_backup.xml')) {
            $results['backup_destination']->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $basepath);
        }

        $target = $newcourseid ? \backup::TARGET_EXISTING_ADDING : \backup::TARGET_NEW_COURSE;
        $newcourseid = $newcourseid ?: \restore_dbops::create_new_course('Copy', 'copy_' . $backupid, 1);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            $USER->id,
            $target
        );
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    /**
     * Every text of the book that links to a page of the course links to the copy's page.
     *
     * @return void
     */
    public function test_links_lead_to_the_copied_course(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $link = "{$CFG->wwwroot}/mod/page/view.php?id=";
        $html = '<p><a href="' . $link . $page->cmid . '">The other page</a></p>';
        $flexbook = $this->create_flexbook(['endscreentext' => $html], $course);
        $itemtexts = [
            'content' => $html,
            'text1' => $html,
            'text2' => $html,
            'text3' => $html,
            'iframeurl' => $link . $page->cmid,
            'char1' => $link . $page->cmid,
            'char2' => $link . $page->cmid,
            'char3' => $link . $page->cmid,
        ];
        // As the form writes it: json_encode() escapes the slashes of the address.
        $instructions = json_encode(['instructions' => $html, 'note' => 'a \\/ b']);
        $this->assertStringNotContainsString($link, $instructions, 'the precondition: no encoder finds it as it is');
        $item = $this->create_item($flexbook, $itemtexts + ['advanced' => $instructions]);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
        $DB->insert_record('flexbook_log', (object) [
            'userid' => $learner->id,
            'cmid' => $flexbook->cmid,
            'annotationid' => $item->id,
            'completionid' => $progress->id,
            'text1' => $html,
            'text2' => $html,
            'text3' => $html,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('flexbook_settings', (object) [
            'courseid' => $course->id,
            'displayoptions' => '{}',
            'displayasstartscreen' => 0,
            'completionpercentage' => 0,
            'extendedcompletion' => '{}',
            'endscreentext' => $html,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('flexbook_defaults', (object) [
            'courseid' => $course->id,
            'type' => 'richtext',
            'content' => $html,
            'advanced' => $instructions,
            'char1' => $link . $page->cmid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $newcourseid = $this->copy_course((int) $course->id);

        $newpages = get_fast_modinfo($newcourseid)->get_instances_of('page');
        $newcmid = reset($newpages)->id;
        $this->assertNotEquals($page->cmid, $newcmid);
        $expected = str_replace($link . $page->cmid, $link . $newcmid, $html);

        $copy = $DB->get_record('flexbook', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame($expected, $copy->endscreentext);
        $row = $DB->get_record('flexbook_items', ['annotationid' => $copy->id], '*', MUST_EXIST);
        foreach ($itemtexts as $field => $text) {
            $this->assertSame(str_replace($link . $page->cmid, $link . $newcmid, $text), $row->$field, $field);
        }
        $log = $DB->get_record('flexbook_log', ['annotationid' => $row->id], '*', MUST_EXIST);
        $this->assertSame([$expected, $expected, $expected], [$log->text1, $log->text2, $log->text3]);
        $this->assertSame($expected, util::get_course_settings($newcourseid)->endscreentext);
        $default = $DB->get_record('flexbook_defaults', ['courseid' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame($expected, $default->content);
        foreach ([$row, $default] as $copied) {
            $advanced = json_decode($copied->advanced);
            $this->assertSame($expected, $advanced->instructions);
            $this->assertSame('a \\/ b', $advanced->note, 'a backslash of the author is not an escaped slash');
        }
        $this->assertSame($link . $newcmid, $default->char1);
    }

    /**
     * What a JSON column goes into the backup as: the same value, with every slash as it reads.
     *
     * @return array
     */
    public static function json_values(): array {
        return [
            'an escaped address' => ['{"a":"https:\/\/example.com\/x"}', '{"a":"https://example.com/x"}'],
            'one that is not escaped' => ['{"a":"https://example.com/x"}', '{"a":"https://example.com/x"}'],
            'a backslash before a slash' => ['{"a":"\\\\/"}', '{"a":"\\\\/"}'],
            'a backslash before an escaped slash' => ['{"a":"\\\\\\/"}', '{"a":"\\\\/"}'],
            'nothing' => [null, null],
        ];
    }

    /**
     * The slashes of a JSON column are unescaped, and only they.
     *
     * @param string|null $stored What the column holds.
     * @param string|null $expected What the backup holds.
     * @return void
     */
    #[DataProvider('json_values')]
    public function test_a_json_column_is_backed_up_with_readable_addresses(?string $stored, ?string $expected): void {
        $element = new \backup_flexbook_json_element('advanced');
        $element->set_value($stored);
        $this->assertSame($expected, $element->get_value());
        $this->assertEquals(json_decode((string) $stored), json_decode((string) $expected), 'the data says the same');
    }

    /**
     * The files of the course's default end screen travel with it, and not into a course that keeps its own.
     *
     * @return void
     */
    public function test_the_files_of_the_course_defaults_travel_with_them(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $settings = fn(int $courseid, string $text) => $DB->insert_record('flexbook_settings', (object) [
            'courseid' => $courseid,
            'displayoptions' => '{}',
            'displayasstartscreen' => 0,
            'completionpercentage' => 0,
            'extendedcompletion' => '{}',
            'endscreentext' => $text,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $course = $this->getDataGenerator()->create_course();
        $this->create_flexbook([], $course);
        $settings((int) $course->id, '<img src="@@PLUGINFILE@@/cup.png">');
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'mod_flexbook',
            'filearea' => 'endscreentext',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'cup.png',
        ], 'an image');
        $settled = $this->getDataGenerator()->create_course();
        $settings((int) $settled->id, 'its own');

        $copy = \context_course::instance($this->copy_course((int) $course->id))->id;
        $this->copy_course((int) $course->id, (int) $settled->id);

        $file = $fs->get_file($copy, 'mod_flexbook', 'endscreentext', 0, '/', 'cup.png');
        $this->assertNotFalse($file);
        $this->assertSame('an image', $file->get_content());
        $this->assertTrue($fs->is_area_empty(\context_course::instance($settled->id)->id, 'mod_flexbook', 'endscreentext'));
        $this->assertTrue($DB->record_exists('flexbook', ['course' => $settled->id]), 'control: the book was copied there');
        $this->assertSame('its own', $DB->get_field('flexbook_settings', 'endscreentext', ['courseid' => $settled->id]));
    }

    /**
     * An address that grows past its column when decoded is left as the backup had it, and the restore goes on.
     *
     * @return void
     */
    public function test_an_address_too_long_for_its_column_does_not_stop_the_restore(): void {
        global $DB;
        $this->resetAfterTest();
        $item = $this->create_item($this->create_flexbook(), ['char1' => 'before', 'char2' => 'before']);
        $decoder = new \restore_flexbook_decode_content('flexbook_items', ['content', 'char1', 'char2'], 'annotationitems');

        $update = new \ReflectionMethod($decoder, 'update_iterator_row');
        $update->invoke($decoder, [
            'id' => $item->id,
            'content' => 'after',
            'char1' => str_repeat('x', 256),
            'char2' => str_repeat('x', 255),
        ]);

        $row = $DB->get_record('flexbook_items', ['id' => $item->id], '*', MUST_EXIST);
        $this->assertSame('before', $row->char1);
        $this->assertSame(str_repeat('x', 255), $row->char2, 'the control: what fits is stored');
        $this->assertSame('after', $row->content);
    }

    /**
     * The map of the pages a learner opened is restored as a map when it is empty.
     *
     * @return void
     */
    public function test_an_empty_map_of_views_is_restored_as_a_map(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $item = $this->create_item($flexbook);
        $stored = [];
        foreach (['{}', '{"' . $item->id . '":{"t":5,"v":1}}'] as $details) {
            $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $course->id);
            $DB->set_field('flexbook_completion', 'details', $details, ['id' => $progress->id]);
            $stored[$learner->id] = $details;
        }

        $newcourseid = $this->copy_course((int) $course->id);

        $copy = $DB->get_record('flexbook', ['course' => $newcourseid], '*', MUST_EXIST);
        $newitemid = $DB->get_field('flexbook_items', 'id', ['annotationid' => $copy->id], MUST_EXIST);
        $restored = $DB->get_records_menu('flexbook_completion', ['courseid' => $newcourseid], '', 'userid, details');
        $this->assertCount(2, $restored);
        foreach ($stored as $userid => $details) {
            $this->assertSame(str_replace("\"{$item->id}\"", "\"{$newitemid}\"", $details), $restored[$userid]);
        }
    }
}

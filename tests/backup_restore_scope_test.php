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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_contenttype.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_content.php');

/**
 * What a package carries stays inside what the course may reach.
 *
 * The backup names a content bank item only when it lives in the activity's own course.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_flexbook_activity_structure_step
 * @covers     \restore_flexbook_activity_structure_step
 */
final class backup_restore_scope_test extends \advanced_testcase {
    /**
     * Reset, act as admin, keep the extracted directories, and silence the backup logger.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $CFG->keeptempdirectoriesonbackup = true;
    }

    /**
     * Back a course or an activity up and leave the package as a directory.
     *
     * @param string $type One of backup::TYPE_1COURSE or backup::TYPE_1ACTIVITY.
     * @param int $id The course id or the course module id, matching $type.
     * @return array [string $backupid, string $basepath]
     */
    private function run_backup(string $type, int $id): array {
        global $USER;

        $bc = new \backup_controller(
            $type,
            $id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        $bc->execute_plan();
        $bc->destroy();
        return [$backupid, $basepath];
    }

    /**
     * Create a content bank item of the given context, with markers in its name, configdata and file.
     *
     * @param \context $context Where the item lives.
     * @param string $marker The text written to its name, its configdata and its file.
     * @return int The item id.
     */
    private function create_content(\context $context, string $marker): int {
        global $DB, $USER;

        $records = $this->getDataGenerator()->get_plugin_generator('core_contentbank')->generate_contentbank_data(
            'contenttype_testable',
            1,
            (int) $USER->id,
            $context,
            false,
            'contentfile.h5p',
            $marker . ' name'
        );
        $id = (int) reset($records)->id;
        $DB->set_field('contentbank_content', 'configdata', $marker . ' configdata', ['id' => $id]);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'contentbank', 'public', $id);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'contentbank',
            'filearea' => 'public',
            'itemid' => $id,
            'filepath' => '/',
            'filename' => 'content.h5p',
        ], $marker . ' file');
        return $id;
    }

    /**
     * An item of another course travels without its name, configdata and file hash; one of the same course keeps them.
     *
     * Changes that must make it fail: drop the context condition from the content bank join, or the
     * context tie from the files join.
     *
     * @return void
     */
    public function test_a_content_bank_item_of_another_course_travels_without_its_metadata(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $plugingenerator = $generator->get_plugin_generator('mod_flexbook');

        $own = $this->create_content(\context_course::instance($course->id), 'OWNITEM');
        $foreign = $this->create_content(\context_course::instance($othercourse->id), 'FOREIGNITEM');
        $plugingenerator->create_item($flexbook, ['type' => 'contentbank', 'title' => 'own', 'contentid' => $own]);
        $plugingenerator->create_item($flexbook, ['type' => 'contentbank', 'title' => 'foreign', 'contentid' => $foreign]);

        [, $basepath] = $this->run_backup(\backup::TYPE_1ACTIVITY, (int) $flexbook->cmid);
        $xml = file_get_contents($basepath . '/activities/flexbook_' . $flexbook->cmid . '/flexbook.xml');

        $this->assertStringContainsString('OWNITEM name', $xml, 'control: the same course item carries its name');
        $this->assertStringContainsString('OWNITEM configdata', $xml, 'control: the same course item carries its configdata');
        $this->assertStringContainsString(sha1('OWNITEM file'), $xml, 'control: the same course item carries its file hash');
        $this->assertStringNotContainsString('FOREIGNITEM name', $xml, 'the name of another course item travelled');
        $this->assertStringNotContainsString('FOREIGNITEM configdata', $xml, 'the configdata of another course item travelled');
        $this->assertStringNotContainsString(sha1('FOREIGNITEM file'), $xml, 'the file hash of another course item travelled');
        $this->assertStringContainsString('<title>foreign</title>', $xml, 'the interaction itself is still backed up');
    }

    /**
     * A row that arrives without its item's metadata restores as one whose source item is gone: no fatal.
     *
     * Restored into a third course, where the foreign course's item is out of reach, so the link is
     * cleared as a deleted item's is; the own item is rebuilt as the control.
     *
     * @return void
     */
    public function test_an_item_without_its_metadata_restores_like_a_missing_source_item(): void {
        global $DB, $USER;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $target = $generator->create_course();
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $plugingenerator = $generator->get_plugin_generator('mod_flexbook');
        $own = $this->create_content(\context_course::instance($course->id), 'OWNITEM');
        $foreign = $this->create_content(\context_course::instance($othercourse->id), 'FOREIGNITEM');
        $plugingenerator->create_item($flexbook, ['type' => 'contentbank', 'title' => 'own', 'contentid' => $own]);
        $plugingenerator->create_item($flexbook, ['type' => 'contentbank', 'title' => 'foreign', 'contentid' => $foreign]);
        $before = $DB->count_records('contentbank_content');

        [$backupid] = $this->run_backup(\backup::TYPE_1ACTIVITY, (int) $flexbook->cmid);
        $this->restore_as($backupid, (int) $target->id, (int) $USER->id);

        $restored = $DB->get_record('flexbook', ['course' => $target->id], '*', MUST_EXIST);
        $links = $DB->get_records_menu(
            'flexbook_items',
            ['annotationid' => $restored->id, 'type' => 'contentbank'],
            '',
            'title, contentid'
        );
        $this->assertCount(2, $links, 'both interactions are restored');
        $this->assertNotEquals($own, (int) $links['own'], 'control: the same course item is rebuilt');
        $this->assertNull($links['foreign'], 'the foreign item is cleared, as a missing source item is');
        $this->assertEquals($before + 1, $DB->count_records('contentbank_content'), 'only the own item is rebuilt');
    }

    /**
     * Restore a package into a target course as a given user.
     *
     * @param string $backupid The backup.
     * @param int $courseid The target course.
     * @param int $userid The restore's user.
     * @return void
     */
    private function restore_as(string $backupid, int $courseid, int $userid): void {
        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $userid,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }
}

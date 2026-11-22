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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_contenttype.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_content.php');

/**
 * What a package carries and what a restore writes stays inside what the course and the user may reach.
 *
 * The backup names a content bank item only when it lives in the activity's own course, and a restore
 * writes the course's settings and per-type defaults only for a user who may manage them there. The
 * same cases as mod_interactivevideo's test of the same name.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\backup_flexbook_activity_structure_step::class)]
#[CoversClass(\restore_flexbook_course_settings::class)]
#[CoversClass(\restore_flexbook_activity_structure_step::class)]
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

    /**
     * Restore settings and defaults only for a user who holds the manage capability in the target course.
     *
     * The two targets restore the same package; the activity arrives in both, the teacher's gets the
     * settings and the two defaults, the student's neither. Change that must make it fail: drop the
     * capability check from either restore method.
     *
     * @return void
     */
    public function test_settings_are_restored_only_for_a_user_who_may_manage_them(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $source = $generator->create_course();
        $generator->create_module('flexbook', ['course' => $source->id]);
        $DB->insert_record('flexbook_settings', (object) [
            'courseid' => $source->id,
            'completionpercentage' => 58,
            'displayoptions' => '{}',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        foreach (['richtext', 'iframe'] as $type) {
            $DB->insert_record('flexbook_defaults', (object) [
                'courseid' => $source->id,
                'type' => $type,
                'xp' => 9,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }
        [$backupid] = $this->run_backup(\backup::TYPE_1COURSE, (int) $source->id);

        $managed = $generator->create_course();
        $unmanaged = $generator->create_course();
        $teacher = $generator->create_and_enrol($managed, 'editingteacher');
        $student = $generator->create_and_enrol($unmanaged, 'student');
        // The controller refuses a user who may not restore, so both get a role that only allows that.
        $roleid = $generator->create_role();
        assign_capability('moodle/restore:restorecourse', CAP_ALLOW, $roleid, \context_system::instance()->id);
        // By default core hands a restorer who cannot update the course the editing teacher role, which holds the
        // capability; the site setting is off here so the restoring user keeps only what the course gave.
        set_config('restorernewroleid', 0);
        role_assign($roleid, $teacher->id, \context_course::instance($managed->id)->id);
        role_assign($roleid, $student->id, \context_course::instance($unmanaged->id)->id);
        $this->assertTrue(has_capability('mod/flexbook:manage', \context_course::instance($managed->id), $teacher));
        $this->assertFalse(has_capability('mod/flexbook:manage', \context_course::instance($unmanaged->id), $student));

        $this->restore_as($backupid, (int) $managed->id, (int) $teacher->id);
        $this->restore_as($backupid, (int) $unmanaged->id, (int) $student->id);

        $this->assertEquals(
            58,
            $DB->get_field('flexbook_settings', 'completionpercentage', ['courseid' => $managed->id]),
            'control: a user who manages the course gets its settings'
        );
        $this->assertCount(
            2,
            $DB->get_records('flexbook_defaults', ['courseid' => $managed->id]),
            'control: and the defaults'
        );
        $this->assertTrue($DB->record_exists('flexbook', ['course' => $managed->id]), 'control: and the activity');

        $this->assertTrue($DB->record_exists('flexbook', ['course' => $unmanaged->id]), 'the activity still arrives');
        $this->assertFalse(
            $DB->record_exists('flexbook_settings', ['courseid' => $unmanaged->id]),
            'a user without the manage capability wrote the course settings'
        );
        $this->assertFalse(
            $DB->record_exists('flexbook_defaults', ['courseid' => $unmanaged->id]),
            'a user without the manage capability wrote the per-type defaults'
        );
    }
}

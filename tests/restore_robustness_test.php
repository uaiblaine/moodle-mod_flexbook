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
 * A restore places what it can of a Flexbook and never stops on what it cannot.
 *
 * The same cases as mod_interactivevideo's test of the same name, against this plugin's id
 * convention (completion and log rows keyed by course module id): completion rows without a
 * matching detail, content bank links rebuilt, kept or cleared, authors without users in the
 * backup, and two courses backed up and restored in one process, which is what cron does.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\restore_flexbook_activity_structure_step::class)]
#[CoversClass(\restore_flexbook_activity_task::class)]
#[CoversClass(\restore_flexbook_course_settings::class)]
#[CoversClass(\backup_flexbook_activity_task::class)]
final class restore_robustness_test extends \advanced_testcase {
    /**
     * Reset, act as admin, and silence the backup logger.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
    }

    /**
     * Back a course up with its users and unpack it where a restore controller looks for it.
     *
     * @param int $courseid The course.
     * @return string The backup id to restore from.
     */
    private function backup_course_with_users(int $courseid): string {
        global $USER;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();

        $backupid = 'fb_restore_' . random_string(8);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        return $backupid;
    }

    /**
     * Back one activity up without users, left as a directory.
     *
     * @param int $cmid The activity.
     * @return string The backup id to restore from.
     */
    private function backup_activity_without_users(int $cmid): string {
        global $USER;

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restore a backup into an existing course.
     *
     * @param string $backupid The backup.
     * @param int $courseid The target course.
     * @return \stdClass The restored Flexbook instance.
     */
    private function restore_into(string $backupid, int $courseid): \stdClass {
        global $DB, $USER;

        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $DB->get_record('flexbook', ['course' => $courseid], '*', MUST_EXIST);
    }

    /**
     * Create a content bank item with a file of its own.
     *
     * The restore matches files by content hash, so each item gets distinct bytes.
     *
     * @param \context $context Where the item lives.
     * @param int $userid Its author.
     * @return int The item id.
     */
    private function create_content(\context $context, int $userid): int {
        $records = $this->getDataGenerator()->get_plugin_generator('core_contentbank')->generate_contentbank_data(
            'contenttype_testable',
            1,
            $userid,
            $context,
            false,
            'contentfile.h5p',
            'Item in ' . $context->get_context_name(false)
        );
        $id = (int) reset($records)->id;
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'contentbank', 'public', $id);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'contentbank',
            'filearea' => 'public',
            'itemid' => $id,
            'filepath' => '/',
            'filename' => 'content.h5p',
        ], 'content of item ' . $id);
        return $id;
    }

    /**
     * Rewrite the content bank file hash every interaction of an unpacked backup carries.
     *
     * @param string $backupid The unpacked backup.
     * @param string $hash The hash to write.
     * @return void
     */
    private function rewrite_content_hash(string $backupid, string $hash): void {
        global $CFG;
        $paths = glob($CFG->backuptempdir . '/' . $backupid . '/activities/flexbook_*/flexbook.xml');
        $this->assertCount(1, $paths);
        $xml = file_get_contents($paths[0]);
        $xml = preg_replace(
            '~<cbfilecontenthash>[^<]*</cbfilecontenthash>~',
            '<cbfilecontenthash>' . $hash . '</cbfilecontenthash>',
            $xml,
            -1,
            $count
        );
        $this->assertGreaterThan(0, $count, 'the backup carries the hash');
        file_put_contents($paths[0], $xml);
    }

    /**
     * The content bank item a restored interaction titled $title points at.
     *
     * @param \stdClass $restored The restored instance.
     * @param string $title The interaction's title.
     * @return string|null
     */
    private function restored_link(\stdClass $restored, string $title): ?string {
        global $DB;
        $link = $DB->get_field(
            'flexbook_items',
            'contentid',
            ['annotationid' => $restored->id, 'title' => $title],
            MUST_EXIST
        );
        return $link === null ? null : (string) $link;
    }

    /**
     * The empty string's hash, which every directory entry carries, binds no item of the target course.
     *
     * The interaction points at another course's item, which the restore must clear. The target course
     * has an item of its own, so its bank holds a directory entry under that hash, and an item whose
     * file is empty. The control rewrites the hash to the first item's real file, which binds it.
     *
     * @return void
     */
    public function test_the_empty_string_hash_binds_nothing(): void {
        global $USER;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $target = $generator->create_course();
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $foreign = $this->create_content(\context_course::instance($othercourse->id), (int) $USER->id);
        $generator->get_plugin_generator('mod_flexbook')->create_item(
            $flexbook,
            ['type' => 'contentbank', 'title' => 'linked', 'contentid' => $foreign]
        );
        $resident = $this->create_content(\context_course::instance($target->id), (int) $USER->id);
        $realhash = get_file_storage()->get_file(
            \context_course::instance($target->id)->id,
            'contentbank',
            'public',
            $resident,
            '/',
            'content.h5p'
        )->get_contenthash();
        $this->assertTrue(
            get_file_storage()->file_exists_by_hash(\file_storage::get_pathname_hash(
                \context_course::instance($target->id)->id,
                'contentbank',
                'public',
                $resident,
                '/',
                '.'
            )),
            'precondition: the target bank holds a directory entry under the empty string\'s hash'
        );

        $backupid = $this->backup_course_with_users((int) $course->id);
        $this->rewrite_content_hash($backupid, $realhash);
        $restored = $this->restore_into($backupid, (int) $target->id);
        $this->assertSame((string) $resident, $this->restored_link($restored, 'linked'), 'control: a real hash binds');

        foreach (['' => 'the empty string', sha1('') => 'the empty string\'s hash'] as $hash => $name) {
            $second = $generator->create_course();
            $secondcontext = \context_course::instance($second->id);
            $this->create_content($secondcontext, (int) $USER->id);
            // An item whose file is empty carries the same hash in a file record rather than a directory.
            $emptyitem = $this->create_content($secondcontext, (int) $USER->id);
            $fs = get_file_storage();
            $fs->delete_area_files($secondcontext->id, 'contentbank', 'public', $emptyitem);
            $fs->create_file_from_string([
                'contextid' => $secondcontext->id,
                'component' => 'contentbank',
                'filearea' => 'public',
                'itemid' => $emptyitem,
                'filepath' => '/',
                'filename' => 'empty.h5p',
            ], '');
            $backupid = $this->backup_course_with_users((int) $course->id);
            $this->rewrite_content_hash($backupid, (string) $hash);
            $restored = $this->restore_into($backupid, (int) $second->id);
            $this->assertNull($this->restored_link($restored, 'linked'), $name);
        }
    }

    /**
     * An item found by its file's hash is bound only for a restoring user who may use it.
     *
     * The interaction points at another course's item, so a refused match has nothing to fall back on
     * and the link is cleared. The control is the admin restoring the same backup into a course of the
     * same shape.
     *
     * @return void
     */
    public function test_an_item_found_by_hash_is_bound_only_for_a_restorer_who_may_use_it(): void {
        global $DB, $USER;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $foreign = $this->create_content(\context_course::instance($othercourse->id), (int) $USER->id);
        $generator->get_plugin_generator('mod_flexbook')->create_item(
            $flexbook,
            ['type' => 'contentbank', 'title' => 'linked', 'contentid' => $foreign]
        );
        $managerrole = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        $manager = $generator->create_user();
        $generator->role_assign($managerrole, $manager->id, \context_system::instance()->id);

        $restore = function (\stdClass $user) use ($course, $generator, $managerrole): array {
            $this->setAdminUser();
            $target = $generator->create_course();
            $targetcontext = \context_course::instance($target->id);
            $resident = $this->create_content($targetcontext, (int) get_admin()->id);
            assign_capability('moodle/contentbank:access', CAP_PROHIBIT, $managerrole, $targetcontext->id, true);
            $hash = get_file_storage()->get_file($targetcontext->id, 'contentbank', 'public', $resident, '/', 'content.h5p')
                ->get_contenthash();
            $backupid = $this->backup_course_with_users((int) $course->id);
            $this->rewrite_content_hash($backupid, $hash);
            $this->setUser($user);
            return [$resident, $this->restored_link($this->restore_into($backupid, (int) $target->id), 'linked')];
        };

        [$resident, $link] = $restore(get_admin());
        $this->assertSame((string) $resident, $link, 'control: the admin binds the item the hash finds');

        [, $link] = $restore($manager);
        $this->assertNull($link, 'a restorer without content bank access in the target course binds nothing');
    }

    /**
     * A learner's two progress rows in a backup become one, the one that shows more progress, whichever comes first,
     * and the logs of both belong to it; the row, the logs and the files of a user the restore cannot map are left out.
     *
     * The backup is one a site took before (cmid, userid) was unique: its second row is given to the first's user.
     *
     * @return void
     */
    public function test_two_progress_rows_of_one_learner_restore_as_one(): void {
        global $CFG, $DB;
        $generator = $this->getDataGenerator();
        foreach (['the further row second' => [40, 80], 'the further row first' => [80, 40]] as $order => $percentages) {
            $course = $generator->create_course();
            $module = $generator->create_module('flexbook', ['course' => $course->id]);
            $item = $generator->get_plugin_generator('mod_flexbook')->create_item($module, ['title' => 'One']);
            $users = [];
            foreach ([...$percentages, 100] as $percentage) {
                $user = $generator->create_and_enrol($course, 'student');
                $users[] = (int) $user->id;
                $row = $DB->insert_record('flexbook_completion', (object) [
                    'userid' => $user->id,
                    'cmid' => $module->cmid,
                    'courseid' => $course->id,
                    'completeditems' => json_encode([(string) $item->id]),
                    'completiondetails' => '[]',
                    'completionpercentage' => $percentage,
                    'xp' => $percentage,
                    'timecreated' => time(),
                ]);
                $logid = $DB->insert_record('flexbook_log', (object) [
                    'userid' => $user->id,
                    'cmid' => $module->cmid,
                    'annotationid' => $item->id,
                    'completionid' => $row,
                    'text1' => "log of {$percentage}",
                    'timecreated' => time(),
                    'timemodified' => time(),
                ]);
                get_file_storage()->create_file_from_string([
                    'contextid' => \context_module::instance($module->cmid)->id,
                    'component' => 'mod_flexbook',
                    'filearea' => 'attachments',
                    'itemid' => $logid,
                    'filepath' => '/',
                    'filename' => "answer of {$percentage}.txt",
                ], "answer of {$percentage}");
            }
            $backupid = $this->backup_course_with_users((int) $course->id);
            $paths = glob($CFG->backuptempdir . '/' . $backupid . '/activities/flexbook_*/flexbook.xml');
            $this->assertCount(1, $paths);
            $xml = str_replace(
                ["<userid>{$users[1]}</userid>", "<userid>{$users[2]}</userid>"],
                ["<userid>{$users[0]}</userid>", '<userid>999999999</userid>'],
                file_get_contents($paths[0]),
                $count
            );
            $this->assertGreaterThanOrEqual(4, $count, 'the backup carries both rows and both logs');
            file_put_contents($paths[0], $xml);

            $target = $generator->create_course();
            $restored = $this->restore_into($backupid, (int) $target->id);
            $cm = get_coursemodule_from_instance('flexbook', $restored->id, $target->id, false, MUST_EXIST);
            $rows = $DB->get_records('flexbook_completion', ['cmid' => $cm->id]);

            $this->assertCount(1, $rows, $order);
            $row = reset($rows);
            $this->assertEquals($users[0], $row->userid, $order);
            $this->assertEquals(80, $row->completionpercentage, $order);
            $this->assertEquals(80, $row->xp, $order);
            $logs = $DB->get_records_menu(
                'flexbook_log',
                ['cmid' => $cm->id, 'userid' => $users[0]],
                '',
                'text1, completionid'
            );
            $this->assertEquals(['log of 40' => $row->id, 'log of 80' => $row->id], $logs, $order);
            // The unmapped user's answers stay out with their progress, files included.
            $this->assertSame(2, $DB->count_records('flexbook_log', ['cmid' => $cm->id]), $order);
            $files = get_file_storage()->get_area_files(
                \context_module::instance($cm->id)->id,
                'mod_flexbook',
                'attachments',
                false,
                'filename',
                false
            );
            $names = array_values(array_map(fn($file) => $file->get_filename(), $files));
            $this->assertSame(['answer of 40.txt', 'answer of 80.txt'], $names, $order);
        }
    }

    /**
     * A completed item with no detail, an undecodable detail and a NULL column restore cleanly.
     *
     * @return void
     */
    public function test_completion_rows_without_matching_details_restore(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $item = $generator->get_plugin_generator('mod_flexbook')->create_item($flexbook, ['title' => 'Completed one']);

        $rows = [
            'intact' => [
                json_encode([(string) $item->id]),
                json_encode([json_encode(['id' => $item->id, 'xp' => 7]), json_encode(['id' => -5, 'xp' => 1])]),
            ],
            'nodetail' => [
                json_encode([(string) $item->id]),
                json_encode(['not json', json_encode(['xp' => 3]), json_encode(['id' => [$item->id], 'xp' => 2])]),
            ],
            'nulldetails' => [json_encode([(string) $item->id]), null],
        ];
        $users = [];
        foreach ($rows as $name => [$completeditems, $completiondetails]) {
            $users[$name] = $generator->create_and_enrol($course, 'student');
            $DB->insert_record('flexbook_completion', (object) [
                'userid' => $users[$name]->id,
                'cmid' => $flexbook->cmid,
                'courseid' => $course->id,
                'completeditems' => $completeditems,
                'completiondetails' => $completiondetails,
                'completionpercentage' => 100,
                'xp' => 7,
                'timecreated' => time(),
                'timecompleted' => time(),
            ]);
        }

        $target = $generator->create_course();
        $restored = $this->restore_into($this->backup_course_with_users((int) $course->id), (int) $target->id);
        $cm = get_coursemodule_from_instance('flexbook', $restored->id, $target->id, false, MUST_EXIST);
        $newitemid = (int) $DB->get_field(
            'flexbook_items',
            'id',
            ['annotationid' => $restored->id, 'title' => 'Completed one'],
            MUST_EXIST
        );

        $intact = $DB->get_record('flexbook_completion', ['cmid' => $cm->id, 'userid' => $users['intact']->id]);
        $this->assertSame([(string) $newitemid], json_decode($intact->completeditems, true));
        $details = array_map('json_decode', json_decode($intact->completiondetails, true));
        $this->assertCount(1, $details, 'control: an intact detail is restored');
        $this->assertEquals($newitemid, $details[0]->id);
        $this->assertEquals(7, $details[0]->xp);

        foreach (['nodetail', 'nulldetails'] as $name) {
            $row = $DB->get_record('flexbook_completion', ['cmid' => $cm->id, 'userid' => $users[$name]->id]);
            $this->assertNotFalse($row, "{$name}: the row was restored");
            $this->assertSame([(string) $newitemid], json_decode($row->completeditems, true), "{$name}: completion kept");
            $this->assertSame([], json_decode($row->completiondetails, true), "{$name}: no detail invented");
        }
    }

    /**
     * Each content bank link is rebuilt, kept or cleared, and none of them stops the restore.
     *
     * The course's own item is the control for the rebuild; the category's is kept because the
     * target sits in that category; another course's, another category's and a deleted one are
     * cleared, since the id names nothing the target course can reach.
     *
     * @return void
     */
    public function test_content_bank_links_are_rebuilt_kept_or_cleared(): void {
        global $DB, $USER;
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $othercategory = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id]);
        $othercourse = $generator->create_course(['category' => $category->id]);
        $target = $generator->create_course(['category' => $category->id]);
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $plugingenerator = $generator->get_plugin_generator('mod_flexbook');

        $contents = [
            'course' => $this->create_content(\context_course::instance($course->id), (int) $USER->id),
            'category' => $this->create_content(\context_coursecat::instance($category->id), (int) $USER->id),
            'othercategory' => $this->create_content(\context_coursecat::instance($othercategory->id), (int) $USER->id),
            'othercourse' => $this->create_content(\context_course::instance($othercourse->id), (int) $USER->id),
            'deleted' => $this->create_content(\context_course::instance($course->id), (int) $USER->id),
        ];
        foreach ($contents as $name => $contentid) {
            $plugingenerator->create_item($flexbook, ['type' => 'contentbank', 'title' => $name, 'contentid' => $contentid]);
        }
        $DB->delete_records('contentbank_content', ['id' => $contents['deleted']]);

        $restored = $this->restore_into($this->backup_course_with_users((int) $course->id), (int) $target->id);
        $links = $DB->get_records_menu(
            'flexbook_items',
            ['annotationid' => $restored->id, 'type' => 'contentbank'],
            '',
            'title, contentid'
        );

        $rebuilt = $DB->get_record('contentbank_content', ['id' => $links['course']]);
        $this->assertNotFalse($rebuilt, 'control: the course item is rebuilt');
        $this->assertEquals(\context_course::instance($target->id)->id, $rebuilt->contextid);

        $this->assertEquals($contents['category'], $links['category'], 'the category item is still reachable');
        $this->assertNull($links['othercategory']);
        $this->assertNull($links['othercourse']);
        $this->assertNull($links['deleted']);
    }

    /**
     * Without users in the backup, a rebuilt item keeps its author on the same site.
     *
     * @return void
     */
    public function test_a_rebuilt_item_keeps_its_author_without_users_in_the_backup(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $target = $generator->create_course();
        $author = $generator->create_and_enrol($course, 'editingteacher');
        $flexbook = $generator->create_module('flexbook', ['course' => $course->id]);
        $contentid = $this->create_content(\context_course::instance($course->id), (int) $author->id);
        $generator->get_plugin_generator('mod_flexbook')->create_item(
            $flexbook,
            ['type' => 'contentbank', 'contentid' => $contentid]
        );

        $restored = $this->restore_into($this->backup_activity_without_users((int) $flexbook->cmid), (int) $target->id);
        $newcontentid = $DB->get_field(
            'flexbook_items',
            'contentid',
            ['annotationid' => $restored->id, 'type' => 'contentbank'],
            MUST_EXIST
        );
        $rebuilt = $DB->get_record('contentbank_content', ['id' => $newcontentid], '*', MUST_EXIST);

        $this->assertNotEquals($contentid, (int) $rebuilt->id, 'control: the item was rebuilt, not linked');
        $this->assertEquals($author->id, $rebuilt->usercreated);
        $this->assertEquals($author->id, $rebuilt->usermodified);
    }

    /**
     * Two courses backed up and restored in one process both carry their course settings.
     *
     * Cron runs course copies and scheduled backups one after another in a single PHP process, so a
     * once-per-process flag gave the settings and the interaction defaults to the first course only.
     *
     * @return void
     */
    public function test_every_course_of_one_process_carries_its_settings(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $sources = [];
        foreach ([40, 60] as $percentage) {
            $course = $generator->create_course();
            $generator->create_module('flexbook', ['course' => $course->id]);
            $DB->insert_record('flexbook_settings', (object) [
                'courseid' => $course->id,
                'completionpercentage' => $percentage,
                'displayoptions' => '{}',
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
            $DB->insert_record('flexbook_defaults', (object) [
                'courseid' => $course->id,
                'type' => 'iframe',
                'xp' => $percentage,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
            $sources[$percentage] = $course;
        }

        foreach ($sources as $percentage => $course) {
            $target = $generator->create_course();
            $this->restore_into($this->backup_course_with_users((int) $course->id), (int) $target->id);
            $this->assertEquals(
                $percentage,
                $DB->get_field('flexbook_settings', 'completionpercentage', ['courseid' => $target->id]),
                "the course settings of the course restored with {$percentage}"
            );
            $this->assertEquals(
                $percentage,
                $DB->get_field('flexbook_defaults', 'xp', ['courseid' => $target->id, 'type' => 'iframe']),
                "the interaction defaults of the course restored with {$percentage}"
            );
        }
    }
}

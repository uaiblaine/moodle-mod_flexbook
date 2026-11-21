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

use core_contentbank\content;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_contenttype.php');
require_once($CFG->dirroot . '/contentbank/tests/fixtures/testable_content.php');

/**
 * Export and copy carry a content bank item only where its user may have it.
 *
 * The same cases as mod_interactivevideo's download_annotations_test and import_annotations_test, against
 * this plugin's packer (.fbz) and importer: an exported package holds an item's file only for a user the
 * content bank would show the item to, the export leaves nothing in tempdir, and an interaction copied into
 * another course gets a copy of its item only where the user may add to that course's bank.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'download_items')]
#[CoversMethod(\mod_flexbook\util::class, 'import_items')]
final class contentbank_scope_test extends \advanced_testcase {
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
     * Create a content bank item in a course's bank, with a file of its own.
     *
     * @param \stdClass $course The course.
     * @param string $filename The name of its file.
     * @param int $visibility One of content's VISIBILITY_* constants.
     * @param int $userid Its author.
     * @return int The item id.
     */
    private function create_content(\stdClass $course, string $filename, int $visibility, int $userid): int {
        $context = \context_course::instance($course->id);
        $records = $this->getDataGenerator()->get_plugin_generator('core_contentbank')->generate_contentbank_data(
            'contenttype_testable',
            1,
            $userid,
            $context,
            false,
            'contentfile.h5p',
            'Item ' . $filename,
            $visibility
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
            'filename' => $filename,
        ], 'content of ' . $filename);
        return $id;
    }

    /**
     * Export interactions, as the web service hands them over after re-reading them, and list the package.
     *
     * @param \stdClass $flexbook The activity.
     * @param int[] $itemids The interactions to export.
     * @return string[] The archive's entry names, sorted.
     */
    private function export(\stdClass $flexbook, array $itemids): array {
        global $DB, $USER;
        [$insql, $params] = $DB->get_in_or_equal($itemids);
        $rows = $DB->get_records_select('flexbook_items', "id $insql", $params);
        $url = util::download_items(
            json_encode(array_values($rows)),
            $flexbook->cmid,
            $flexbook->courseid,
            $flexbook->contextid
        );
        $this->assertSame(1, preg_match('~/user/draft/(\d+)/~', $url, $matches), $url);
        $package = get_file_storage()->get_file(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            (int) $matches[1],
            '/',
            $flexbook->cmid . '.fbz'
        );
        $this->assertNotFalse($package, 'the package is in the draft area');
        $names = array_map(fn($entry) => $entry->pathname, $package->list_files(get_file_packer('application/zip')));
        sort($names);
        return $names;
    }

    /**
     * The archive name of a content bank item's file.
     *
     * @param int $contentid The item.
     * @param string $filename Its file's name.
     * @return string
     */
    private function entry(int $contentid, string $filename): string {
        return '$$' . $contentid . '$$' . $filename;
    }

    /**
     * An unlisted item the exporting teacher may not see stays out of the package; its author exports it.
     *
     * @return void
     */
    public function test_an_item_the_exporter_may_not_see_stays_out(): void {
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $author = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $unlisted = $this->create_content($course, 'unlisted.h5p', content::VISIBILITY_UNLISTED, (int) $author->id);
        $item = $this->create_item($flexbook, ['type' => 'contentbank', 'contentid' => $unlisted]);

        $this->setUser($author);
        $this->assertContains(
            $this->entry($unlisted, 'unlisted.h5p'),
            $this->export($flexbook, [(int) $item->id]),
            'control: the author exports it'
        );

        $this->setUser($teacher);
        $this->assertFalse(\ivplugin_contentbank\main::can_use_content($unlisted, (int) $course->id), 'precondition');
        $this->assertSame(['items.json'], $this->export($flexbook, [(int) $item->id]));
    }

    /**
     * An export leaves nothing behind in the temp directory.
     *
     * @return void
     */
    public function test_an_export_leaves_no_file_in_tempdir(): void {
        global $CFG;
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $used = $this->create_content($course, 'used.h5p', content::VISIBILITY_PUBLIC, (int) $teacher->id);
        $item = $this->create_item($flexbook, ['type' => 'contentbank', 'contentid' => $used]);
        $pattern = $CFG->tempdir . '/' . $flexbook->cmid . '*';
        $before = glob($pattern);

        $names = $this->export($flexbook, [(int) $item->id]);

        $this->assertContains($this->entry($used, 'used.h5p'), $names, 'control: the package was built from a temp file');
        $this->assertSame($before, glob($pattern));
    }

    /**
     * An H5P item in a course's content bank, created from core's fixture.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $author Its author, who must be the current user.
     * @return int The item id.
     */
    private function create_h5p(\stdClass $course, \stdClass $author): int {
        global $CFG;
        $file = get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($author->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => 'greeting-card.h5p',
        ], $CFG->dirroot . '/h5p/tests/fixtures/greeting-card.h5p');
        $content = (new \core_contentbank\contentbank())->create_content_from_file(
            \context_course::instance($course->id),
            (int) $author->id,
            $file
        );
        return (int) $content->get_id();
    }

    /**
     * A copy into a course whose bank the user may not add to copies nothing and leaves no contentid.
     *
     * The control copies the same interaction into a course where the teacher may upload, and the item
     * arrives there as a new item. The refused course prohibits the upload capability in its own context
     * only, so the source course's item stays copyable.
     *
     * @return void
     */
    public function test_a_copy_needs_upload_in_the_destination_bank(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $source = $this->create_flexbook([], $course);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $contentid = $this->create_h5p($course, $teacher);
        $item = $this->create_item($source, ['type' => 'contentbank', 'title' => 'linked', 'contentid' => $contentid]);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);

        $copy = function (bool $refuse) use ($generator, $teacher, $source, $item, $roleid): array {
            global $PAGE;
            $destination = $generator->create_course();
            $generator->enrol_user($teacher->id, $destination->id, 'editingteacher');
            $destinationcontext = \context_course::instance($destination->id);
            if ($refuse) {
                assign_capability('moodle/contentbank:upload', CAP_PROHIBIT, $roleid, $destinationcontext->id, true);
            }
            $target = $this->create_flexbook([], $destination);
            \cache::make('core', 'contentbank_context_extensions')->purge();
            // The import sets the page context, which a second import in one test may not change.
            $PAGE = new \moodle_page();
            util::import_items(
                $source->courseid,
                $target->courseid,
                $target->cmid,
                $source->cmid,
                $target->id,
                [$item],
                $target->contextid
            );
            return [$destinationcontext, $target];
        };
        $link = function (\stdClass $target) use ($DB) {
            return $DB->get_field(
                'flexbook_items',
                'contentid',
                ['annotationid' => $target->id, 'title' => 'linked'],
                MUST_EXIST
            );
        };

        [$destinationcontext, $target] = $copy(false);
        $copied = $link($target);
        $this->assertNotNull($copied, 'control: the item is copied');
        $this->assertNotEquals($contentid, $copied, 'control: the item is copied, not linked');
        $this->assertEquals(
            $destinationcontext->id,
            $DB->get_field('contentbank_content', 'contextid', ['id' => $copied], MUST_EXIST),
            'control: the copy lives in the destination course'
        );

        $before = $DB->count_records('contentbank_content');
        [$destinationcontext, $target] = $copy(true);
        $this->assertFalse(has_capability('moodle/contentbank:upload', $destinationcontext), 'precondition');
        $this->assertNull($link($target), 'an item the teacher may not add to the destination leaves no contentid');
        $this->assertSame($before, $DB->count_records('contentbank_content'), 'and nothing is created there');
    }
}

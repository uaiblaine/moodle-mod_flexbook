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

use mod_interactivevideo\local\video\save_guard;
use mod_interactivevideo\local\video\upload_finaliser;
use mod_interactivevideo\local\video\upload_session;
use mod_interactivevideo\tests\fixtures\fake_ffprobe;
use mod_interactivevideo\tests\fixtures\video_upload_fixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/interactivevideo/tests/fixtures/video_upload_fixtures.php');
require_once($CFG->dirroot . '/mod/interactivevideo/tests/fixtures/fake_ffprobe.php');

/**
 * A pack's video page brings its video only through mod_interactivevideo's save guard.
 *
 * The interactivevideo type keeps its video in the item's mod_flexbook/content area, which a pack
 * import fills from the uploaded archive. Every test enters through the mod_flexbook_import_pack web
 * service as an editing teacher of the destination course. A video passes when the teacher's own
 * upload in that course vouches for its bytes, or when they are the bytes of a video page the teacher
 * could paste from (util::require_import_source_access()); anything else refuses the whole import, and
 * every refusal asserts that no row and no file of the pack stayed, beside a control that imports.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\external\actions::class)]
#[CoversMethod(\mod_flexbook\util::class, 'import_pack_from_draft')]
#[CoversMethod(\mod_flexbook\util::class, 'pasteable_video_hashes')]
#[CoversMethod(\mod_flexbook\util::class, 'is_pack_video_page')]
final class pack_import_video_guard_test extends \advanced_testcase {
    use video_upload_fixtures;

    /** @var string The bytes of the packed video. */
    const VIDEO = 'packed video bytes';

    /** @var \stdClass The destination course. */
    private $course;

    /** @var \stdClass An editing teacher of the destination course. */
    private $teacher;

    /** @var \stdClass The destination flexbook. */
    private $book;

    /** @var \context_module The destination flexbook's context. */
    private $bookcontext;

    /**
     * A flexbook and an editing teacher of its course.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled(),
            'mod_flexbook'
        );
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
        $this->book = $generator->create_module('flexbook', ['course' => $this->course->id]);
        $this->bookcontext = \context_module::instance((int) $this->book->cmid);
    }

    /**
     * One pack row carrying one content file.
     *
     * @param int $id The row's id in the pack.
     * @param string $type The row's type.
     * @return array
     */
    private function row(int $id, string $type): array {
        return [
            'id' => $id,
            'type' => $type,
            'title' => 'Packed page ' . $id,
            'content' => '@@PLUGINFILE@@/page.mp4',
            'timestamp' => 0,
            'xp' => 0,
            'hascompletion' => 1,
            'files' => [
                ['area' => 'content', 'filename' => 'page.mp4', 'formattedfilename' => '$$' . $id . '$$page.mp4', 'itemid' => $id],
            ],
        ];
    }

    /**
     * Upload a pack as the editor's drop does, and import it into the destination flexbook.
     *
     * @param array $rows The rows of items.json, each from {@see self::row()}.
     * @param array $bytes The bytes of each row's file, by row id.
     * @return array call_external_function()'s answer.
     */
    private function import(array $rows, array $bytes): array {
        $entries = ['items.json' => [json_encode(['format' => 'flexbook', 'version' => 1, 'items' => $rows])]];
        foreach ($bytes as $id => $content) {
            $entries['$$' . $id . '$$page.mp4'] = [$content];
        }
        $draftitemid = file_get_unused_draft_itemid();
        (new \zip_packer())->archive_to_storage(
            $entries,
            \context_user::instance((int) $this->teacher->id)->id,
            'user',
            'draft',
            $draftitemid,
            '/',
            'pack.fbz'
        );
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('mod_flexbook_import_pack', [
            'contextid' => $this->bookcontext->id,
            'instanceid' => (int) $this->book->id,
            'module' => (int) $this->book->cmid,
            'courseid' => (int) $this->course->id,
            'draftitemid' => $draftitemid,
            'afterid' => 0,
        ]);
    }

    /**
     * Import one video page carrying {@see self::VIDEO}.
     *
     * @return array call_external_function()'s answer.
     */
    private function import_video(): array {
        return $this->import([$this->row(5, 'interactivevideo')], [5 => self::VIDEO]);
    }

    /**
     * The content hashes the destination flexbook's item content areas hold.
     *
     * @return array
     */
    private function content_hashes(): array {
        $hashes = [];
        $files = get_file_storage()->get_area_files($this->bookcontext->id, 'mod_flexbook', 'content', false, 'id', false);
        foreach ($files as $file) {
            $hashes[] = $file->get_contenthash();
        }
        sort($hashes);
        return $hashes;
    }

    /**
     * The number of interactions of the destination flexbook.
     *
     * @return int
     */
    private function item_count(): int {
        global $DB;
        return $DB->count_records('flexbook_items', ['annotationid' => $this->book->id]);
    }

    /**
     * Assert that an import was refused by the save guard and left nothing of the pack behind.
     *
     * @param array $answer call_external_function()'s answer.
     * @param string $refusal The expected refusal.
     * @return void
     */
    private function assert_refused(array $answer, string $refusal = save_guard::NOT_UPLOADED): void {
        $this->assertTrue($answer['error'], 'a packed video became a video page without the save guard');
        $this->assertSame($refusal, $answer['exception']->errorcode);
        $this->assertSame([], $this->content_hashes(), 'a file of the refused pack stayed');
        $this->assertSame(0, $this->item_count(), 'a row of the refused pack stayed');
    }

    /**
     * Assert that an import of {@see self::VIDEO} was accepted and the video landed in its page.
     *
     * @param array $answer call_external_function()'s answer.
     * @return void
     */
    private function assert_imported(array $answer): void {
        global $DB;
        $this->assertFalse($answer['error'], $answer['exception']->message ?? '');
        $this->assertSame([sha1(self::VIDEO)], $this->content_hashes());
        $item = $DB->get_record('flexbook_items', ['annotationid' => $this->book->id], '*', MUST_EXIST);
        $this->assertSame('interactivevideo', $item->type);
        $this->assertTrue((bool) get_file_storage()->get_file(
            $this->bookcontext->id,
            'mod_flexbook',
            'content',
            (int) $item->id,
            '/',
            'page.mp4'
        ));
    }

    /**
     * A ready, passing upload of the teacher's in a course.
     *
     * @param \stdClass $course The course.
     * @param string $bytes The content.
     * @return \stdClass The session.
     */
    private function ready_upload(\stdClass $course, string $bytes): \stdClass {
        $row = $this->received_session($this->teacher, $course, $bytes);
        (new upload_finaliser(new fake_ffprobe(fake_ffprobe::measurement())))->finalise((int) $row->id);
        $this->setUser($this->teacher);
        return upload_session::get((int) $row->id);
    }

    /**
     * A flexbook in another course with a page whose content area holds the given bytes.
     *
     * @param \stdClass $course The course.
     * @param string $type The page's type.
     * @return \stdClass The page's row.
     */
    private function page_holding(\stdClass $course, string $type = 'interactivevideo'): \stdClass {
        global $DB;
        $book = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);
        $context = \context_module::instance((int) $book->cmid);
        $item = (object) [
            'courseid' => $course->id,
            'cmid' => $book->cmid,
            'annotationid' => $book->id,
            'contextid' => $context->id,
            'type' => $type,
            'title' => 'Source page',
            'content' => '@@PLUGINFILE@@/source.mp4',
            'timestamp' => 0,
            'xp' => 0,
            'hascompletion' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $item->id = (int) $DB->insert_record('flexbook_items', $item);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $item->id,
            'filepath' => '/',
            'filename' => 'source.mp4',
        ], self::VIDEO);
        return $item;
    }

    /**
     * A packed video no upload vouched for is refused; the same file on a rich text page imports.
     *
     * @return void
     */
    public function test_unvetted_video_is_refused(): void {
        $this->assert_refused($this->import_video());

        // The control: the type decides, not the bytes. A rich text page keeps its file as before.
        $answer = $this->import([$this->row(5, 'richtext')], [5 => self::VIDEO]);
        $this->assertFalse($answer['error']);
        $this->assertSame([sha1(self::VIDEO)], $this->content_hashes());
    }

    /**
     * One refused video refuses the whole pack: the pages beside it are not imported without it.
     *
     * @return void
     */
    public function test_refusal_leaves_no_row_of_the_pack(): void {
        $rows = [$this->row(4, 'richtext'), $this->row(5, 'interactivevideo'), $this->row(6, 'richtext')];
        $this->assert_refused($this->import($rows, [4 => 'first page', 5 => self::VIDEO, 6 => 'last page']));

        // The control: once the teacher's upload vouches for the video, the same pack imports whole.
        $this->ready_upload($this->course, self::VIDEO);
        $answer = $this->import($rows, [4 => 'first page', 5 => self::VIDEO, 6 => 'last page']);
        $this->assertFalse($answer['error'], $answer['exception']->message ?? '');
        $this->assertSame(3, $this->item_count());
        $expected = [sha1('first page'), sha1(self::VIDEO), sha1('last page')];
        sort($expected);
        $this->assertSame($expected, $this->content_hashes());
    }

    /**
     * The teacher's own upload of those bytes in the destination course vouches for them, and is then used.
     *
     * @return void
     */
    public function test_video_the_upload_vouched_for_is_imported(): void {
        global $DB;
        $session = $this->ready_upload($this->course, self::VIDEO);
        $this->assertSame(0, (int) $DB->get_field(upload_session::TABLE, 'usedtime', ['id' => $session->id]));

        $this->assert_imported($this->import_video());
        $this->assertGreaterThan(
            0,
            (int) $DB->get_field(upload_session::TABLE, 'usedtime', ['id' => $session->id]),
            'the import did not go through save_draft(), which records the upload as used'
        );
    }

    /**
     * An upload in another course does not vouch here: the course is the destination's, not the upload's.
     *
     * @return void
     */
    public function test_upload_in_another_course_does_not_vouch(): void {
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $other->id, 'editingteacher');
        $this->ready_upload($other, self::VIDEO);

        $this->assert_refused($this->import_video());
    }

    /**
     * The bytes of a video page the teacher could paste from are the paste exemption; elsewhere they are not.
     *
     * @return void
     */
    public function test_video_page_the_teacher_may_paste_from_is_the_exemption(): void {
        $other = $this->getDataGenerator()->create_course();
        $this->page_holding($other);
        // The convenient fact and the right one differ: the bytes are on the site, in a course the teacher is not in.
        $this->assert_refused($this->import_video());

        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $other->id, 'student');
        $this->assert_refused($this->import_video());

        // The control: as an editing teacher of that course, the teacher could paste the page, so its video imports.
        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $other->id, 'editingteacher');
        $this->assert_imported($this->import_video());
    }

    /**
     * A suspended enrolment keeps the role, and with it the capability, but not the exemption.
     *
     * @return void
     */
    public function test_suspended_enrolment_in_the_source_course_is_not_the_exemption(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_course();
        $this->page_holding($other);
        $this->getDataGenerator()->enrol_user(
            (int) $this->teacher->id,
            (int) $other->id,
            'editingteacher',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $this->assertTrue(has_capability('mod/flexbook:edit', \context_course::instance($other->id), $this->teacher));

        $this->assert_refused($this->import_video());

        // The control: the same enrolment, active, is the exemption.
        $enrolid = (int) $DB->get_field('enrol', 'id', ['courseid' => $other->id, 'enrol' => 'manual'], MUST_EXIST);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['enrolid' => $enrolid, 'userid' => $this->teacher->id]);
        $this->assert_imported($this->import_video());
    }

    /**
     * Only a video page's video is the exemption: the same bytes in a rich text page's area are not.
     *
     * @return void
     */
    public function test_bytes_held_by_a_page_that_is_not_a_video_are_not_the_exemption(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $other->id, 'editingteacher');
        $page = $this->page_holding($other, 'richtext');

        $this->assert_refused($this->import_video());

        // The control: the same page as a video page is the exemption.
        $DB->set_field('flexbook_items', 'type', 'interactivevideo', ['id' => $page->id]);
        $this->assert_imported($this->import_video());
    }

    /**
     * The activity authorised is the one the file sits in: a page row whose instance names a flexbook the teacher
     * may paste from, while its course module and its file are another one's, is not the exemption.
     *
     * @return void
     */
    public function test_page_naming_another_instance_than_its_course_module_is_not_the_exemption(): void {
        global $DB;
        $mine = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $mine->id, 'editingteacher');
        $pasteable = $this->getDataGenerator()->create_module('flexbook', ['course' => $mine->id]);
        $stranger = $this->getDataGenerator()->create_course();
        $page = $this->page_holding($stranger);
        $DB->set_field('flexbook_items', 'annotationid', $pasteable->id, ['id' => $page->id]);

        $this->assert_refused($this->import_video());

        // The control: the same row naming its own instance, in a course the teacher edits, is the exemption.
        $DB->set_field('flexbook_items', 'annotationid', $DB->get_field('course_modules', 'instance', ['id' => $page->cmid]), [
            'id' => $page->id,
        ]);
        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $stranger->id, 'editingteacher');
        $this->assert_imported($this->import_video());
    }

    /**
     * The exemption reads the file's own activity: a file stored under a video page's item id in another
     * activity's context is not that page's video.
     *
     * @return void
     */
    public function test_file_in_another_context_under_a_video_page_id_is_not_the_exemption(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user((int) $this->teacher->id, (int) $other->id, 'editingteacher');
        $page = $this->page_holding($other);
        // Move the file to a context the teacher has no part in, keeping the video page's item id.
        $stranger = $this->getDataGenerator()->create_course();
        $strangerbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $stranger->id]);
        $strangercontext = \context_module::instance((int) $strangerbook->cmid);
        $DB->set_field('files', 'contextid', $strangercontext->id, [
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $page->id,
        ]);
        $this->assert_refused($this->import_video());

        // The control: back in the page's own context, it is the exemption.
        $DB->set_field('files', 'contextid', $page->contextid, [
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $page->id,
        ]);
        $this->assert_imported($this->import_video());
    }
}

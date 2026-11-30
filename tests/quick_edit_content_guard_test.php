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
 * A quick edit of an interaction's content moves its draft through mod_interactivevideo's save guard.
 *
 * The interactivevideo type keeps its video in the item's mod_flexbook/content area, the area a quick
 * edit of content replaces. Every test enters through the mod_flexbook_quickedit web service as an
 * editing teacher, and every refusal asserts that the area and the row are what they were, beside a
 * control that changes them.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\external\actions::class)]
#[CoversMethod(\mod_flexbook\util::class, 'quick_edit')]
final class quick_edit_content_guard_test extends \advanced_testcase {
    use video_upload_fixtures;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass An editing teacher of the course. */
    private $teacher;

    /** @var \context_module The flexbook's context. */
    private $bookcontext;

    /** @var \stdClass A video page holding an uploaded video. */
    private $item;

    /** @var string The video page's content as created, which a refusal must leave in place. */
    private $originalcontent;

    /**
     * A flexbook with a video page whose video came through the upload.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The stored list decides whether the interactivevideo type is usable, and a site where the
        // local_iv* types installed before this setting had a value stores only those types. Every
        // assertion below would then be met by contenttypeunknown instead of the guard.
        set_config(
            'enablecontenttypes',
            \mod_flexbook\local\installed_contenttypes::get_default_enabled(),
            'mod_flexbook'
        );
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
        $book = $generator->create_module('flexbook', ['course' => $this->course->id]);
        $this->bookcontext = \context_module::instance((int) $book->cmid);

        $session = $this->ready_upload('page video bytes');
        $this->item = (new \mod_interactivevideo\main())->create_instance([
            'contextid' => $this->bookcontext->id,
            'courseid' => $this->course->id,
            'cmid' => $book->cmid,
            'annotationid' => $book->id,
            'type' => 'interactivevideo',
            'title' => 'Video page',
            'draftitemid' => (int) $session->draftitemid,
            'timestamp' => 0,
            'xp' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->assertSame([sha1('page video bytes')], $this->content_hashes(), 'the fixture holds the video');
        $this->originalcontent = $this->stored_content();
        $this->assertStringStartsWith('@@PLUGINFILE@@/', $this->originalcontent);
    }

    /**
     * A ready, passing upload of the teacher's in the course.
     *
     * @param string $bytes The content.
     * @return \stdClass The session.
     */
    private function ready_upload(string $bytes): \stdClass {
        $row = $this->received_session($this->teacher, $this->course, $bytes);
        (new upload_finaliser(new fake_ffprobe(fake_ffprobe::measurement())))->finalise((int) $row->id);
        $this->setUser($this->teacher);
        return upload_session::get((int) $row->id);
    }

    /**
     * A draft of the teacher's holding a file the upload never saw, as the core file picker leaves one.
     *
     * @param string $bytes The content.
     * @return int The draft item id.
     */
    private function picker_draft(string $bytes): int {
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance((int) $this->teacher->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'page.mp4',
        ], $bytes);
        return $draftitemid;
    }

    /**
     * Quick edit the video page's content through the web service.
     *
     * @param string $value The content.
     * @param int $draftitemid The draft item id.
     * @return array call_external_function()'s answer.
     */
    private function quick_edit_content(string $value, int $draftitemid): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('mod_flexbook_quickedit', [
            'contextid' => $this->bookcontext->id,
            'id' => (int) $this->item->id,
            'field' => 'content',
            'value' => $value,
            'draftitemid' => $draftitemid,
            'olddraftitemid' => 0,
        ]);
    }

    /**
     * A draft URL of the teacher's, as the editor writes it into the content.
     *
     * @param int $draftitemid The draft item id.
     * @return string
     */
    private function draft_url(int $draftitemid): string {
        return \moodle_url::make_draftfile_url($draftitemid, '/', 'page.mp4')->out(false);
    }

    /**
     * The content hashes of the video page's content area.
     *
     * @return array
     */
    private function content_hashes(): array {
        $files = get_file_storage()->get_area_files(
            $this->bookcontext->id,
            'mod_flexbook',
            'content',
            (int) $this->item->id,
            'id',
            false
        );
        return array_values(array_map(fn(\stored_file $file): string => $file->get_contenthash(), $files));
    }

    /**
     * The video page's stored content.
     *
     * @return string
     */
    private function stored_content(): string {
        global $DB;
        return (string) $DB->get_field('flexbook_items', 'content', ['id' => $this->item->id]);
    }

    /**
     * Content naming an empty draft is refused and the video stays; content without a draft keeps it too.
     *
     * @return void
     */
    public function test_empty_draft_named_by_the_content_is_refused(): void {
        $empty = file_get_unused_draft_itemid();
        $answer = $this->quick_edit_content($this->draft_url($empty), $empty);

        $this->assertTrue($answer['error'], 'an empty draft replaced the video');
        $this->assertSame(save_guard::EMPTY_DRAFT, $answer['exception']->errorcode);
        $this->assertSame([sha1('page video bytes')], $this->content_hashes(), 'the refusal deleted the video');
        $this->assertSame($this->originalcontent, $this->stored_content());

        // The control: local_ivform's call, a new value and no draft, writes the row and leaves the files alone.
        $answer = $this->quick_edit_content('new content', 0);
        $this->assertFalse($answer['error']);
        $this->assertSame('new content', $this->stored_content());
        $this->assertSame([sha1('page video bytes')], $this->content_hashes(), 'a save without a draft deleted the files');
    }

    /**
     * An empty draft is refused even when the content does not point at it: a quick edit has no draft to carry empty.
     *
     * @return void
     */
    public function test_empty_draft_the_content_does_not_name_is_refused(): void {
        $empty = file_get_unused_draft_itemid();
        $answer = $this->quick_edit_content('content without a link', $empty);

        $this->assertTrue($answer['error'], 'an empty draft replaced the video');
        $this->assertSame(save_guard::EMPTY_DRAFT, $answer['exception']->errorcode);
        $this->assertSame([sha1('page video bytes')], $this->content_hashes(), 'the refusal deleted the video');
        $this->assertSame($this->originalcontent, $this->stored_content());

        // The control: the same text with no draft is written.
        $this->assertFalse($this->quick_edit_content('content without a link', 0)['error']);
        $this->assertSame('content without a link', $this->stored_content());
    }

    /**
     * A draft holding a file the upload never vouched for is refused; an uploaded one replaces the video.
     *
     * @return void
     */
    public function test_draft_the_upload_did_not_vouch_for_is_refused(): void {
        $picked = $this->picker_draft('picked page bytes');
        $answer = $this->quick_edit_content($this->draft_url($picked), $picked);

        $this->assertTrue($answer['error'], 'a picked file became the video');
        $this->assertSame(save_guard::NOT_UPLOADED, $answer['exception']->errorcode);
        $this->assertSame([sha1('page video bytes')], $this->content_hashes(), 'the refusal changed the files');
        $this->assertSame($this->originalcontent, $this->stored_content());

        // The control: a draft the upload produced replaces the video and rewrites the content.
        $session = $this->ready_upload('uploaded replacement bytes');
        $answer = $this->quick_edit_content($this->draft_url((int) $session->draftitemid), (int) $session->draftitemid);
        $this->assertFalse($answer['error']);
        $this->assertSame([sha1('uploaded replacement bytes')], $this->content_hashes());
        $this->assertStringStartsWith('@@PLUGINFILE@@/', $this->stored_content());
    }

    /**
     * A draft prepared from the page's own video is the exemption: it saves and keeps that video.
     *
     * @return void
     */
    public function test_draft_of_the_held_video_saves(): void {
        $draftitemid = 0;
        file_prepare_draft_area($draftitemid, $this->bookcontext->id, 'mod_flexbook', 'content', (int) $this->item->id);

        $answer = $this->quick_edit_content('kept content', $draftitemid);

        $this->assertFalse($answer['error']);
        $this->assertSame([sha1('page video bytes')], $this->content_hashes());
        $this->assertSame('kept content', $this->stored_content());
    }
}

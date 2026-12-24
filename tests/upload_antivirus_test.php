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

use antivirus_fbmarker\scanner;
use mod_flexbook\external\actions;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/marker_antivirus.php');

/**
 * Each of the plugin's own upload doors asks the site's antivirus before anything is stored.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\draft_upload::class, 'store_file')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'upload_file')]
#[CoversMethod(\mod_flexbook\external\actions::class, 'upload_recording')]
final class upload_antivirus_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity. */
    private $flexbook;

    /**
     * An activity on a site whose antivirus is the marker one.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->flexbook = $this->create_flexbook();
        set_config('antiviruses', 'fbmarker');
    }

    /**
     * An infected upload is refused by the antivirus and stores nothing; the clean one, sent the same way, is stored.
     *
     * @param callable $send Given the content, sends it through one door.
     * @param callable $count How many things the door has stored.
     * @return void
     */
    private function assert_scanned(callable $send, callable $count): void {
        // Core mails the administrators about a virus found.
        $messages = $this->redirectMessages();
        $before = $count();
        try {
            $send(scanner::MARKER);
            $this->fail('An infected file was stored');
        } catch (\core\antivirus\scanner_exception $e) {
            $this->assertSame('virusfound', $e->errorcode);
        }
        $this->assertSame($before, $count());

        $send('clean');
        $this->assertGreaterThan($before, $count(), 'the control: the same call with a clean file');
        $messages->close();
    }

    /**
     * How many files are stored in a context.
     *
     * @param int $contextid The context.
     * @return int
     */
    private function files_in(int $contextid): int {
        global $DB;
        return $DB->count_records_select('files', "contextid = ? AND filename <> '.'", [$contextid]);
    }

    /**
     * The multipart upload of draftupload.php.
     *
     * @return void
     */
    public function test_a_dropped_file_is_scanned(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol(get_course($this->flexbook->courseid), 'editingteacher');
        $this->setUser($teacher);
        $usercontextid = \context_user::instance($teacher->id)->id;
        $store = new \ReflectionMethod(draft_upload::class, 'store_file');
        $this->assert_scanned(function (string $content) use ($store) {
            $path = make_request_directory() . '/upload';
            file_put_contents($path, $content);
            $store->invoke(null, $this->flexbook->contextid, 0, '/', $path, 'notes.txt');
        }, fn() => $this->files_in($usercontextid));
    }

    /**
     * The upload service.
     *
     * @return void
     */
    public function test_a_file_sent_to_the_service_is_scanned(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol(get_course($this->flexbook->courseid), 'editingteacher');
        $this->setUser($teacher);
        $usercontextid = \context_user::instance($teacher->id)->id;
        $this->assert_scanned(
            fn(string $content) => actions::upload_file($this->flexbook->contextid, 'notes.txt', base64_encode($content)),
            fn() => $this->files_in($usercontextid)
        );
    }

    /**
     * A learner's recording: refused, it leaves neither a file nor an empty log row.
     *
     * @return void
     */
    public function test_a_recording_is_scanned_before_its_log_row(): void {
        global $DB;
        $item = $this->create_item($this->flexbook);
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->flexbook->courseid), 'student'));
        $send = fn(string $content) => actions::upload_recording(
            $this->flexbook->contextid,
            $this->flexbook->cmid,
            $item->id,
            'webm',
            base64_encode("\x1A\x45\xDF\xA3" . $content)
        );
        $this->assert_scanned($send, fn() => $DB->count_records('flexbook_log'));
        // An infected retake leaves the recording the learner already has.
        $this->assertSame(1, $this->files_in($this->flexbook->contextid));
        $this->redirectMessages();
        try {
            $send(scanner::MARKER);
            $this->fail('An infected retake was stored');
        } catch (\core\antivirus\scanner_exception $e) {
            $this->assertSame(1, $this->files_in($this->flexbook->contextid));
        }
    }
}

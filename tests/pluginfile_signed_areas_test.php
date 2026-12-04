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
use mod_interactivevideo\local\public_link;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The two areas that used to be served without a session: the poster image and the public copy of a document.
 *
 * Every request goes through flexbook_pluginfile_resolve(), everything flexbook_pluginfile() decides before sending.
 * A login refusal surfaces under PHPUnit as require_login()'s redirect (redirecterrordetected) or a capability
 * exception, a signature refusal as filenotfound, the answer a missing file gets.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_pluginfile_resolve')]
final class pluginfile_signed_areas_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var string The name every stored file carries. */
    private const FILENAME = 'report.docx';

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
     * Forget the query a request carried.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset($_GET[public_link::PARAM_EXPIRES], $_GET[public_link::PARAM_SIGNATURE]);
        parent::tearDown();
    }

    /**
     * Store a file in one of the activity's areas, under a component.
     *
     * @param \stdClass $flexbook The activity, as create_flexbook() returns it.
     * @param string $filearea The area.
     * @param int $itemid The item id.
     * @param string $component The component, mod_flexbook unless a test plants another host's file.
     * @return \stored_file
     */
    private function store(\stdClass $flexbook, string $filearea, int $itemid, string $component = 'mod_flexbook'): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $flexbook->contextid,
            'component' => $component,
            'filearea' => $filearea,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => self::FILENAME,
        ], "{$component} {$filearea} {$itemid}");
    }

    /**
     * Ask for a file in the activity's module context, with a query string.
     *
     * @param \stdClass $flexbook The activity.
     * @param string $filearea The area.
     * @param int $itemid The item id.
     * @param array $query The query parameters the URL carries.
     * @return string The served file's content, or the error code of the refusal.
     */
    private function serve(\stdClass $flexbook, string $filearea, int $itemid, array $query = []): string {
        global $PAGE;
        // Each request has its own page: a page whose theme an earlier call set up refuses the next require_login().
        $PAGE = new \moodle_page();
        $cm = get_coursemodule_from_id('flexbook', $flexbook->cmid, 0, false, MUST_EXIST);
        foreach ($query as $name => $value) {
            $_GET[$name] = $value;
        }
        set_error_handler(fn($errno, $message) => str_starts_with($message, 'Cannot modify header information'), E_WARNING);
        try {
            $args = [(string) $itemid, self::FILENAME];
            return flexbook_pluginfile_resolve(get_course($cm->course), $cm, \context_module::instance($cm->id), $filearea, $args)
                ->get_content();
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        } finally {
            restore_error_handler();
            unset($_GET[public_link::PARAM_EXPIRES], $_GET[public_link::PARAM_SIGNATURE]);
        }
    }

    /**
     * The query a signed link to a stored file carries.
     *
     * @param \stored_file $file The file.
     * @return array
     */
    private function signature_of(\stored_file $file): array {
        $url = public_link::url($file);
        return [
            public_link::PARAM_EXPIRES => (string) $url->get_param(public_link::PARAM_EXPIRES),
            public_link::PARAM_SIGNATURE => (string) $url->get_param(public_link::PARAM_SIGNATURE),
        ];
    }

    /**
     * Assert that a request was refused by the login or the capability, not served and not answered as missing.
     *
     * @param string $answer What serve() returned.
     * @param string $message What was wrongly served.
     * @return void
     */
    private function assert_login_refused(string $answer, string $message): void {
        $this->assertStringNotContainsString('mod_flexbook', $answer, $message);
        $this->assertNotSame('filenotfound', $answer, $message . ' (refused as missing, not by the login)');
    }

    /**
     * A visitor without a session gets no poster; an enrolled learner does.
     *
     * @return void
     */
    public function test_the_poster_needs_a_session(): void {
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $this->store($flexbook, 'posterimage', 0);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($learner);
        $this->assertSame('mod_flexbook posterimage 0', $this->serve($flexbook, 'posterimage', 0), 'control: the learner');

        $this->setUser(null);
        $this->assert_login_refused($this->serve($flexbook, 'posterimage', 0), 'The poster was served without a session.');
    }

    /**
     * Without a signature the public copy needs a session and the view capability like any area.
     *
     * @return void
     */
    public function test_an_unsigned_public_file_needs_a_session(): void {
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $this->store($flexbook, 'public', 7);
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($learner);
        $this->assertSame('mod_flexbook public 7', $this->serve($flexbook, 'public', 7), 'control: a viewer of the activity');

        $this->setUser(null);
        $this->assert_login_refused($this->serve($flexbook, 'public', 7), 'The public copy was served without a session.');
    }

    /**
     * A link signed for this module opens its public copy without a session; one signed for mod_interactivevideo, for
     * the same context, item and name, is answered as a missing file.
     *
     * @return void
     */
    public function test_only_a_flexbook_signature_opens_a_flexbook_file(): void {
        $flexbook = $this->create_flexbook();
        $own = $this->store($flexbook, 'public', 7);
        $planted = $this->store($flexbook, 'public', 7, 'mod_interactivevideo');

        $this->setUser(null);
        $this->assertSame('mod_flexbook public 7', $this->serve($flexbook, 'public', 7, $this->signature_of($own)), 'control');
        $this->assertSame('filenotfound', $this->serve($flexbook, 'public', 7, $this->signature_of($planted)));
    }

    /**
     * A signature for another item, an expired one and a garbled one are answered as a missing file.
     *
     * @return void
     */
    public function test_a_wrong_expired_or_garbled_signature_is_not_found(): void {
        $clock = $this->mock_clock_with_frozen();
        $flexbook = $this->create_flexbook();
        $file = $this->store($flexbook, 'public', 7);
        $this->store($flexbook, 'public', 8);
        $query = $this->signature_of($file);
        $expires = (int) $query[public_link::PARAM_EXPIRES];

        $this->setUser(null);
        $this->assertSame('filenotfound', $this->serve($flexbook, 'public', 8, $query), 'another item');
        $this->assertSame('filenotfound', $this->serve($flexbook, 'public', 7, [public_link::PARAM_EXPIRES => (string) $expires]));
        $this->assertSame('filenotfound', $this->serve($flexbook, 'public', 7, [
            public_link::PARAM_EXPIRES => (string) $expires,
            public_link::PARAM_SIGNATURE => str_repeat('0', 64),
        ]), 'a wrong MAC');

        $clock->set_to($expires - 1);
        $this->assertSame('mod_flexbook public 7', $this->serve($flexbook, 'public', 7, $query), 'control: the last second');
        $clock->set_to($expires);
        $this->assertSame('filenotfound', $this->serve($flexbook, 'public', 7, $query), 'expired');
    }

    /**
     * A signature does not open any other area of the activity.
     *
     * @return void
     */
    public function test_a_signature_does_not_open_another_area(): void {
        $flexbook = $this->create_flexbook();
        $public = $this->store($flexbook, 'public', 7);
        $this->store($flexbook, 'content', 7);
        $query = $this->signature_of($public);

        $this->setUser(null);
        $this->assertSame('mod_flexbook public 7', $this->serve($flexbook, 'public', 7, $query), 'control');
        $this->assert_login_refused($this->serve($flexbook, 'content', 7, $query), 'The content area opened.');
    }
}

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

namespace mod_flexbook\local;

use mod_interactivevideo\local\metadata_lookup;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A learner gets the provider's data of the videos a flexbook plays, and of no other.
 *
 * Asked through the function Interactive Video's ajax.php answers with, so what is held is that the two plugins agree.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(video_sources::class)]
final class video_sources_test extends \advanced_testcase {
    /** @var string The address of a video page. */
    const VIDEO = 'https://soundcloud.com/forss/flickermood';

    /** @var string What the SoundCloud player asks for it. */
    const LOOKUP = 'https://soundcloud.com/oembed?format=json&url=https%3A%2F%2Fsoundcloud.com%2Fforss%2Fflickermood';

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        // A request no scripted answer waits for stops here instead of reaching the provider.
        set_config('curlsecurityblockedhosts', 'soundcloud.com');
        $this->clear_mocks();
    }

    protected function tearDown(): void {
        $this->clear_mocks();
        parent::tearDown();
    }

    /**
     * Empty core's stack of scripted answers, which outlives a test.
     *
     * @return void
     */
    private function clear_mocks(): void {
        (new \ReflectionProperty(\curl::class, 'mockresponses'))->setValue(null, []);
    }

    /**
     * The learner's answer holds for the video page's own address; the same address elsewhere is refused.
     *
     * Changes that must make it fail: list no videos, or list the address of a page that is no video.
     *
     * @return void
     */
    public function test_a_learner_gets_the_lookup_of_the_books_own_video(): void {
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $book = $generator->create_instance(['course' => $course->id]);
        $generator->create_interaction([
            'flexbookid' => $book->id,
            'type' => 'interactivevideo',
            'char1' => 'soundcloud',
            'content' => self::VIDEO,
        ]);
        // A page of another type with the same two columns filled: no player is loaded from it.
        $other = $generator->create_instance(['course' => $course->id]);
        $generator->create_interaction([
            'flexbookid' => $other->id,
            'type' => 'richtext',
            'char1' => 'soundcloud',
            'content' => self::VIDEO,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $context = \context_module::instance($book->cmid);
        $this->assertFalse(metadata_lookup::is_author($context), 'the precondition: not answered as an author');

        \curl::mock_response('{"title":"Flickermood"}');
        $this->assertSame('', metadata_lookup::answer(\context_module::instance($other->cmid), self::LOOKUP));
        $this->assertSame('', metadata_lookup::answer($context, self::LOOKUP . '-other'));
        $this->assertSame('{"title":"Flickermood"}', metadata_lookup::answer($context, self::LOOKUP));
    }
}

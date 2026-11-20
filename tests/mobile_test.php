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

use mod_flexbook\output\mobile;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests that the mobile app callback authorises the activity it is asked for.
 *
 * tool_mobile passes this callback a cmid straight out of the request and validates nothing itself,
 * leaving the callback responsible. It did none of it, so any holder of a mobile web service token
 * could ask for any Flexbook on the site and be handed a session credential for it.
 *
 * This file needs no process isolation, unlike the web-service tests: classes/output/mobile.php now
 * calls core_external\util rather than pulling in lib/externallib.php for the deprecated global.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\output\mobile::class)]
final class mobile_test extends \advanced_testcase {
    /** @var \stdClass The course holding the activity. */
    private $course;

    /** @var \stdClass The Flexbook activity. */
    private $flexbook;

    /**
     * Build a course with one Flexbook in it.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->course = $this->getDataGenerator()->create_course();
        $this->flexbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $this->course->id]);
    }

    /**
     * Someone with no access to the course cannot ask for its app view.
     *
     * @return void
     */
    public function test_module_view_refuses_a_user_who_is_not_enrolled(): void {
        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);

        $this->expectException(\require_login_exception::class);
        mobile::mobile_module_view(['cmid' => $this->flexbook->cmid, 'applang' => 'en']);
    }

    /**
     * An enrolled user still needs the capability the activity is gated on.
     *
     * @return void
     */
    public function test_module_view_refuses_a_user_without_the_view_capability(): void {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability(
            'mod/flexbook:view',
            CAP_PREVENT,
            $studentrole,
            \context_module::instance($this->flexbook->cmid)->id,
            true
        );

        $this->setUser($student);

        /*
         * require_login_exception, not required_capability_exception, and that is not a slip.
         * cm_info::$uservisible consults mod/flexbook:view, so require_login() refuses first and the
         * explicit require_capability() in the callback is never reached for this capability --
         * measured: with the capability prevented the course module reports visible=1, available=1,
         * uservisible=0. The capability call stays because it is what the rest of the plugin does and
         * because it becomes load-bearing the moment the course module stops being passed to
         * require_login(); what this test pins down is that the callback refuses, not which line does it.
         */
        $this->expectException(\require_login_exception::class);
        mobile::mobile_module_view(['cmid' => $this->flexbook->cmid, 'applang' => 'en']);
    }

    /**
     * A user who may see the activity is not refused, and gets the template back.
     *
     * This is the control for the two refusals above. Without it they would both keep passing if the
     * callback started throwing for some unrelated reason -- or if it were changed to refuse
     * everyone -- and a test suite that only proves a door is shut has not shown it is a door.
     *
     * @return void
     */
    public function test_module_view_serves_a_user_who_may_see_the_activity(): void {
        global $CFG;

        $CFG->enablewebservices = 1;
        $CFG->enablemobilewebservice = 1;

        /*
         * Any user the activity is visible to reaches the template; create_embed_key() calls
         * create_user_key() and requires no capability of its own. An administrator is the shortest
         * way to hold mod/flexbook:view without enrolling anyone -- and the key minted for one is a
         * key login_with_embed_key() will refuse, which is deliberate and covered in embed_key_test.
         */
        $this->setAdminUser();

        $result = mobile::mobile_module_view(['cmid' => $this->flexbook->cmid, 'applang' => 'en']);

        $this->assertArrayHasKey('templates', $result);
        $this->assertSame('main', $result['templates'][0]['id']);
        $this->assertStringContainsString(
            'id=' . $this->flexbook->cmid,
            $result['templates'][0]['html']
        );
    }

    /**
     * The callback does not accept a course module that is not a Flexbook.
     *
     * @return void
     */
    public function test_module_view_refuses_another_modules_course_module(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->setAdminUser();

        $this->expectException(\dml_missing_record_exception::class);
        mobile::mobile_module_view(['cmid' => $page->cmid, 'applang' => 'en']);
    }
}

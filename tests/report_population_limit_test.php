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

use mod_flexbook\external\actions;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The report data service holds to mod_interactivevideo's learner limit and holds no session lock.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversMethod(\mod_flexbook\external\actions::class, 'get_report_data')]
final class report_population_limit_test extends \advanced_testcase {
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
     * A course with a flexbook, two learners and a teacher acting.
     *
     * @return \stdClass The flexbook, as the fixture returns it, with its course id.
     */
    private function two_learner_report(): \stdClass {
        global $PAGE;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $flexbook = $this->create_flexbook([], $course);
        $generator->create_and_enrol($course, 'student');
        $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $PAGE = new \moodle_page();
        $this->setUser($teacher);
        $flexbook->courseid = (int) $course->id;
        return $flexbook;
    }

    /**
     * Call the service for everyone in the course.
     *
     * @param \stdClass $flexbook The flexbook from two_learner_report().
     * @return array The service's result.
     */
    private function report(\stdClass $flexbook): array {
        return actions::get_report_data($flexbook->contextid, $flexbook->cmid, 0, $flexbook->courseid);
    }

    /**
     * A population above the limit is refused before any row is built; at the limit it is served.
     *
     * @return void
     */
    public function test_population_above_the_limit_is_refused(): void {
        $flexbook = $this->two_learner_report();

        set_config('reportmaxlearners', 2, 'mod_interactivevideo');
        $result = $this->report($flexbook);
        $this->assertSame('success', $result['status'], 'control: a population at the limit');
        $this->assertCount(2, json_decode($result['data']), 'control: both learners reported');

        set_config('reportmaxlearners', 1, 'mod_interactivevideo');
        try {
            $this->report($flexbook);
            $this->fail('Two learners were reported above a limit of one');
        } catch (\moodle_exception $e) {
            $this->assertSame('reporttoolarge', $e->errorcode);
        }
    }

    /**
     * A limit of 0 means no limit.
     *
     * @return void
     */
    public function test_zero_is_no_limit(): void {
        $flexbook = $this->two_learner_report();
        set_config('reportmaxlearners', 0, 'mod_interactivevideo');
        $this->assertCount(2, json_decode($this->report($flexbook)['data']));
    }

    /**
     * The service is declared to run on a read-only session.
     *
     * @return void
     */
    public function test_service_is_declared_readonly_session(): void {
        global $CFG;
        $functions = [];
        require($CFG->dirroot . '/mod/flexbook/db/services.php');
        $this->assertTrue($functions['mod_flexbook_get_report_data']['readonlysession'] ?? false);
    }
}

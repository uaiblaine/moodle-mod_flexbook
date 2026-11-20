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

use core_external\external_api;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The report's server-side page and export chunk services.
 *
 * The activity is created after three other course modules, so its course module id and its instance id
 * differ: this module keys its completion rows by the course module id, and a decoy row keyed by the
 * instance id (mod_interactivevideo's convention) is there to be read if any query takes the wrong one.
 * The services are called through call_external_function(), which applies the parameter and return
 * cleaning the browser's request gets.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(\mod_flexbook\external\get_report_page::class)]
#[CoversClass(\mod_flexbook\external\get_report_export_chunk::class)]
#[CoversClass(\mod_flexbook\local\report_descriptor::class)]
final class report_server_paging_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The course, in forced separate groups. */
    private $course;

    /** @var \stdClass The flexbook, as the fixture returns it. */
    private $flexbook;

    /** @var \stdClass A learner with progress in this flexbook, keyed by its course module id. */
    private $ana;

    /** @var \stdClass A learner whose only row is keyed by the instance id, which this module never reads. */
    private $bia;

    /** @var int The id of Ana's completion row. */
    private $anarowid;

    /** @var \stdClass A group holding Ana only. */
    private $groupa;

    /** @var \stdClass A group holding Bia only. */
    private $groupb;

    /** @var \stdClass An editing teacher, who may read the report and every group. */
    private $teacher;

    /**
     * The course, the flexbook, two learners, two groups and one completion row under each id.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        for ($i = 0; $i < 3; $i++) {
            $generator->create_module('label', ['course' => $this->course->id]);
        }
        $this->flexbook = $this->create_flexbook([], $this->course);
        $this->assertNotEquals($this->flexbook->cmid, (int) $this->flexbook->id, 'the two ids must differ');

        $this->ana = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Ana', 'lastname' => 'Alves']);
        $this->bia = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Bia', 'lastname' => 'Brito']);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');

        $row = [
            'courseid' => $this->course->id,
            'timecreated' => 1000,
            'timecompleted' => 0,
            'xp' => 10,
            'completiondetails' => '[]',
            'lastviewed' => 0,
        ];
        $this->anarowid = (int) $DB->insert_record('flexbook_completion', (object) ($row + [
            'cmid' => $this->flexbook->cmid,
            'userid' => $this->ana->id,
            'completionpercentage' => 60,
            // This module stores the completed interactions as plain ids, which the rows keep as stored.
            'completeditems' => '["5"]',
        ]));
        $DB->insert_record('flexbook_completion', (object) ($row + [
            'cmid' => $this->flexbook->id,
            'userid' => $this->bia->id,
            'completionpercentage' => 99,
            'completeditems' => '["7"]',
        ]));

        $this->groupa = $generator->create_group(['courseid' => $this->course->id]);
        $this->groupb = $generator->create_group(['courseid' => $this->course->id]);
        $generator->create_group_member(['groupid' => $this->groupa->id, 'userid' => $this->ana->id]);
        $generator->create_group_member(['groupid' => $this->groupb->id, 'userid' => $this->bia->id]);
    }

    /**
     * Call a service as a user, the way the browser's request does.
     *
     * @param \stdClass $user The caller.
     * @param string $function The service.
     * @param array $args Its arguments.
     * @return array The response: error, exception, data.
     */
    private function call(\stdClass $user, string $function, array $args): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($function, $args);
    }

    /**
     * One page of the report, as the table's first draw asks for it.
     *
     * @param \stdClass $user The caller.
     * @param array $args Arguments over the defaults: the flexbook's course module id, every group.
     * @return array The response.
     */
    private function page(\stdClass $user, array $args = []): array {
        return $this->call($user, 'mod_flexbook_get_report_page', $args + [
            'cmid' => $this->flexbook->cmid,
            'groupid' => 0,
            'draw' => 3,
            'start' => 0,
            'length' => 25,
        ]);
    }

    /**
     * One chunk of the export.
     *
     * @param \stdClass $user The caller.
     * @param array $args Arguments over the defaults.
     * @return array The response.
     */
    private function chunk(\stdClass $user, array $args = []): array {
        return $this->call($user, 'mod_flexbook_get_report_export_chunk', $args + [
            'cmid' => $this->flexbook->cmid,
            'groupid' => 0,
            'cursor' => 0,
        ]);
    }

    /**
     * The page's rows keyed by user id.
     *
     * @param array $response A successful page response.
     * @return array
     */
    private function rows_by_user(array $response): array {
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return array_column($response['data']['data'], null, 'id');
    }

    /**
     * Both services are declared to run on a read-only session, and require the report capability.
     *
     * @return void
     */
    public function test_services_are_declared_readonly(): void {
        global $CFG;
        $functions = [];
        require($CFG->dirroot . '/mod/flexbook/db/services.php');
        foreach (['mod_flexbook_get_report_page', 'mod_flexbook_get_report_export_chunk'] as $name) {
            $this->assertTrue($functions[$name]['readonlysession'] ?? false, $name);
            $this->assertTrue($functions[$name]['ajax'] ?? false, $name);
            $this->assertSame('read', $functions[$name]['type'], $name);
            $this->assertSame('mod/flexbook:viewreport', $functions[$name]['capabilities'], $name);
        }
    }

    /**
     * A page carries every learner with the values of the row keyed by the course module id.
     *
     * @return void
     */
    public function test_page_reads_the_rows_keyed_by_course_module(): void {
        $response = $this->page($this->teacher);
        $rows = $this->rows_by_user($response);

        $this->assertSame(3, $response['data']['draw']);
        $this->assertSame(2, $response['data']['recordsTotal'], 'the teacher holds no gradebook role');
        $this->assertSame(2, $response['data']['recordsFiltered']);
        $this->assertSame([(int) $this->ana->id, (int) $this->bia->id], array_keys($rows), 'by name');

        $ana = $rows[(int) $this->ana->id];
        $this->assertSame(60, $ana['completionpercentage']);
        $this->assertSame($this->anarowid, $ana['completionid']);
        $this->assertSame('["5"]', $ana['completeditems']);
        $this->assertSame('Ana Alves', $ana['fullname']);

        // Bia's only row is keyed by the instance id, so to this module she has not started.
        $bia = $rows[(int) $this->bia->id];
        $this->assertNull($bia['completionpercentage']);
        $this->assertNull($bia['completionid']);
        $this->assertNull($bia['timecreated']);
    }

    /**
     * The footer counts what the course-module-keyed rows hold, and the search narrows on the server.
     *
     * @return void
     */
    public function test_aggregates_and_search(): void {
        $response = $this->page($this->teacher, ['withaggregates' => true, 'search' => 'bri']);
        $this->assertSame(1, $response['data']['recordsFiltered']);
        $this->assertSame([(int) $this->bia->id], array_keys($this->rows_by_user($response)));
        $this->assertSame(0, $response['data']['aggregates']['started'], 'Bia has no row under the course module');

        $control = $this->page($this->teacher, ['withaggregates' => true]);
        $this->assertSame(1, $control['data']['aggregates']['started'], 'control: Ana has started');
        $this->assertEquals(60, $control['data']['aggregates']['maxpercentage']);
    }

    /**
     * Without mod/flexbook:viewreport the page and the chunk are refused; the teacher is the control.
     *
     * @return void
     */
    public function test_a_learner_is_refused(): void {
        $this->assertFalse($this->page($this->teacher)['error'], 'control');
        $this->assertFalse($this->chunk($this->teacher)['error'], 'control');

        foreach ([$this->page($this->ana), $this->chunk($this->ana)] as $response) {
            $this->assertTrue($response['error']);
            $this->assertSame('nopermissions', $response['exception']->errorcode);
        }
    }

    /**
     * The id is a course module id: the flexbook's instance id names no flexbook course module here.
     *
     * @return void
     */
    public function test_an_instance_id_is_not_accepted_as_the_activity(): void {
        global $DB;
        // Unless another flexbook's course module happens to carry that number, which would be a different activity.
        $this->assertFalse($DB->record_exists('course_modules', [
            'id' => $this->flexbook->id,
            'module' => $DB->get_field('modules', 'id', ['name' => 'flexbook']),
        ]));
        $response = $this->page($this->teacher, ['cmid' => (int) $this->flexbook->id]);
        $this->assertTrue($response['error']);
        // Refused as a missing flexbook course module, not for some unrelated reason such as a parameter.
        $this->assertContains($response['exception']->errorcode, ['invalidrecord', 'invalidrecordunknown']);
        $this->assertFalse($this->page($this->teacher)['error'], 'control: the course module id');
    }

    /**
     * Under separate groups a teacher without accessallgroups reads only their own group.
     *
     * @return void
     */
    public function test_group_resolution(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $tutor = $generator->create_and_enrol($this->course, 'teacher');
        $generator->create_group_member(['groupid' => $this->groupa->id, 'userid' => $tutor->id]);
        $context = \context_module::instance($this->flexbook->cmid);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/flexbook:viewreport', CAP_ALLOW, $roleid, $context->id, true);

        $own = $this->page($tutor, ['groupid' => (int) $this->groupa->id]);
        $this->assertSame([(int) $this->ana->id], array_keys($this->rows_by_user($own)), 'control: their own group');
        $this->assertSame(1, $own['data']['recordsTotal']);

        $other = $this->page($tutor, ['groupid' => (int) $this->groupb->id]);
        $this->assertTrue($other['error']);
        $this->assertSame('invalidgroupid', $other['exception']->errorcode);

        $everyone = $this->page($tutor, ['groupid' => 0]);
        $this->assertTrue($everyone['error']);
        $this->assertSame('notingroup', $everyone['exception']->errorcode);

        $chunk = $this->chunk($tutor, ['groupid' => (int) $this->groupb->id]);
        $this->assertTrue($chunk['error']);
        $this->assertSame('invalidgroupid', $chunk['exception']->errorcode);
        $this->assertFalse($this->chunk($tutor, ['groupid' => (int) $this->groupa->id])['error'], 'control');
    }

    /**
     * A page window the service never serves is refused; a valid one is the control.
     *
     * @return void
     */
    public function test_window_is_checked(): void {
        $this->assertTrue($this->page($this->teacher, ['length' => -1])['error']);
        $this->assertTrue($this->chunk($this->teacher, ['chunksize' => 0])['error']);
        $this->assertFalse($this->page($this->teacher, ['length' => 1])['error'], 'control');
        $this->assertCount(1, $this->page($this->teacher, ['length' => 1])['data']['data']);
    }

    /**
     * The export chunk carries every learner with the course-module-keyed values and says it is the last.
     *
     * @return void
     */
    public function test_export_chunk(): void {
        $response = $this->chunk($this->teacher);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $chunk = $response['data'];

        $this->assertSame(2, $chunk['total']);
        $this->assertTrue($chunk['done']);
        $this->assertNotSame('', $chunk['filename']);
        $index = array_search(get_string('completionpercentage', 'mod_flexbook'), $chunk['columns'], true);
        $this->assertNotFalse($index, 'the header is this module\'s own string');

        $cells = [];
        foreach ($chunk['rows'] as $row) {
            $cells[(int) $row[0]] = $row[$index];
        }
        $this->assertSame([(int) $this->ana->id => '60%', (int) $this->bia->id => ''], $cells);
        $this->assertSame(max(array_keys($cells)), $chunk['nextcursor']);

        $next = $this->chunk($this->teacher, ['cursor' => $chunk['nextcursor']])['data'];
        $this->assertSame([], $next['rows'], 'nothing after the last learner');
        $this->assertTrue($next['done']);
    }
}

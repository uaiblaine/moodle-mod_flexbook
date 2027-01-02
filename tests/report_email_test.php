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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The report sends a learner's email address only to a viewer who may read it, and searches it only then.
 *
 * The viewer is an editing teacher. The address is shown only as an identity field (showuseridentity) the
 * teacher may see (moodle/site:viewuseridentity); choosing it as a report field grants nothing. Each case that
 * hides it has a control differing from it by one of those and showing it. Both ways the report loads its rows are read:
 * the whole population through mod_flexbook_get_report_data, and one page, with its search, through
 * mod_flexbook_get_report_page. Metadata stays in docblocks: the plugin still supports 4.5, whose
 * moodle-cs cannot read attributes.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @runTestsInSeparateProcesses
 * @covers     \mod_flexbook\util::get_report_data_by_group
 * @covers     \mod_flexbook\external\get_report_page
 */
final class report_email_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass The flexbook, as the fixture returns it. */
    private $flexbook;

    /** @var \stdClass The editing teacher who reads the report. */
    private $teacher;

    /** @var \stdClass A learner whose address is dora.dias@example.com. */
    private $learner;

    /**
     * A course with one learner and a teacher, and an identity setting that names email.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        set_config('showuseridentity', 'email');
        $this->course = $generator->create_course();
        $this->flexbook = $this->create_flexbook([], $this->course);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->learner = $generator->create_and_enrol($this->course, 'student', [
            'firstname' => 'Dora',
            'lastname' => 'Dias',
            'email' => 'dora.dias@example.com',
        ]);
    }

    /**
     * Set the report fields and whether the teacher may see identity fields.
     *
     * @param string $reportfields The report fields setting.
     * @param bool $identity Whether the teacher holds moodle/site:viewuseridentity in the course.
     * @return void
     */
    private function viewer(string $reportfields, bool $identity): void {
        global $DB;
        set_config('reportfields', $reportfields, 'mod_flexbook');
        if (!$identity) {
            $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
            assign_capability(
                'moodle/site:viewuseridentity',
                CAP_PROHIBIT,
                $roleid,
                \context_course::instance($this->course->id)->id,
                true
            );
        }
    }

    /**
     * Call a service as the teacher, the way the browser's request does.
     *
     * @param string $function The service.
     * @param array $args Its arguments.
     * @return array The service's answer.
     */
    private function call(string $function, array $args): array {
        $this->setUser($this->teacher);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function($function, $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return $response['data'];
    }

    /**
     * The learner's row as the client-side table loads it.
     *
     * @return array
     */
    private function client_row(): array {
        $data = $this->call('mod_flexbook_get_report_data', [
            'contextid' => \context_module::instance($this->flexbook->cmid)->id,
            'cmid' => $this->flexbook->cmid,
        ]);
        $rows = array_column(json_decode($data['data'], true), null, 'id');
        $this->assertArrayHasKey($this->learner->id, $rows);
        return $rows[$this->learner->id];
    }

    /**
     * One page of the server-side table.
     *
     * @param string $search The global search.
     * @return array
     */
    private function page(string $search = ''): array {
        return $this->call('mod_flexbook_get_report_page', [
            'cmid' => $this->flexbook->cmid,
            'search' => $search,
        ]);
    }

    /**
     * A report field grants nothing: a teacher who may not see identity fields gets no address and no search on it.
     *
     * The control is the same teacher with the capability.
     *
     * @return void
     */
    public function test_email_as_a_report_field_grants_nothing(): void {
        $this->viewer('email', true);
        $this->assertSame('dora.dias@example.com', $this->client_row()['email']);
        $this->assertSame('dora.dias@example.com', $this->page()['data'][0]['email']);
        $this->assertSame(1, $this->page('dora.dias@')['recordsFiltered']);

        $this->viewer('email', false);
        $this->assertArrayNotHasKey('email', $this->client_row());
        $this->assertNull($this->page()['data'][0]['email']);
        $this->assertSame(0, $this->page('dora.dias@')['recordsFiltered']);
    }

    /**
     * Neither a report field nor an identity field the teacher may see: absent and unsearchable.
     *
     * @return void
     */
    public function test_email_is_hidden_and_unsearchable_otherwise(): void {
        $this->viewer('idnumber', false);
        $row = $this->client_row();
        $this->assertArrayNotHasKey('email', $row);
        $this->assertStringNotContainsString('dora.dias', json_encode($row));
        $this->assertSame('DD', $row['initials'], 'the picture is still drawn');
        $page = $this->page();
        $this->assertNull($page['data'][0]['email']);
        $this->assertStringNotContainsString('dora.dias', json_encode($page));
        $this->assertSame(0, $this->page('dora.dias@')['recordsFiltered']);
        // Control: the search itself still runs, on the name.
        $this->assertSame(1, $this->page('Dora')['recordsFiltered']);
    }

    /**
     * An identity field is shown and searched for a teacher holding moodle/site:viewuseridentity.
     *
     * The control of the case above: only the capability differs.
     *
     * @return void
     */
    public function test_email_as_an_identity_field_follows_the_capability(): void {
        $this->viewer('idnumber', true);
        $this->assertSame('dora.dias@example.com', $this->client_row()['email']);
        $this->assertSame('dora.dias@example.com', $this->page()['data'][0]['email']);
        $this->assertSame(1, $this->page('dora.dias@')['recordsFiltered']);
    }
}

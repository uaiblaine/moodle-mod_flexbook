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
use mod_flexbook\local\report_descriptor;
use mod_flexbook\tests\fixtures\flexbook_fixture;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

/**
 * The report fields setting caps the report's user columns; core's rules decide which a viewer sees.
 *
 * The viewer is an editing teacher. One case per kind of field, each read on every path this module's
 * report has: the columns report.php offers to sort by, the table's column header, the client-side rows
 * (mod_flexbook_get_report_data) and one page of the server-side table (mod_flexbook_get_report_page).
 * The sortable list and the client-side rows are this module's own; the header and the page come from
 * mod_interactivevideo's shared classes and are read so the four are seen to agree. A hidden case and its
 * control differ by the one capability or setting the rule reads, so each proves the rule is what removed
 * the column. The rule itself, and its other arms, are mod_interactivevideo's report_field_visibility_test.
 *
 * - An identity field (phone1): moodle/site:viewuseridentity, with phone1 in showuseridentity.
 * - A field in hiddenuserfields (city): moodle/course:viewhiddenuserfields.
 * - A custom profile field visible to the user only: moodle/user:viewalldetails.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\util::get_report_data_by_group
 * @covers     \mod_flexbook\local\report_descriptor::sortable_columns
 */
final class report_field_visibility_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var string The learner's phone, an identity field. */
    const PHONE = '555-0101-7';

    /** @var string The learner's city, a field hiddenuserfields can hide. */
    const CITY = 'Quixeramobim';

    /** @var string The learner's private custom profile field. */
    const NICK = 'Nickname-Zeta';

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass The flexbook, as the fixture returns it. */
    private $flexbook;

    /** @var \context_course The course context. */
    private $coursecontext;

    /** @var \stdClass The editing teacher who reads the report. */
    private $teacher;

    /** @var int The editing teacher role. */
    private $roleid;

    /**
     * A course with one learner whose phone, city and private profile field are filled in.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $field = $generator->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'nick',
            'name' => 'Nick',
            'visible' => PROFILE_VISIBLE_PRIVATE,
        ]);
        set_config('reportfields', 'phone1,city,profile_field_nick', 'mod_flexbook');
        set_config('showuseridentity', 'email,phone1');
        set_config('hiddenuserfields', '');

        $this->course = $generator->create_course();
        $this->coursecontext = \context_course::instance($this->course->id);
        $this->flexbook = $this->create_flexbook([], $this->course);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $learner = $generator->create_and_enrol($this->course, 'student', [
            'firstname' => 'Dora',
            'lastname' => 'Dias',
            'phone1' => self::PHONE,
            'city' => self::CITY,
        ]);
        $DB->insert_record('user_info_data', (object) [
            'userid' => $learner->id,
            'fieldid' => $field->id,
            'data' => self::NICK,
            'dataformat' => 0,
        ]);
    }

    /**
     * Set a capability for the editing teacher in the course, then act as the teacher.
     *
     * @param string $capability The capability.
     * @param int $permission CAP_ALLOW or CAP_PROHIBIT.
     * @return void
     */
    private function teacher_with(string $capability, int $permission): void {
        assign_capability($capability, $permission, $this->roleid, $this->coursecontext->id, true);
        $this->act_as_teacher();
    }

    /**
     * Act as the teacher, with a fresh session key for the web services.
     *
     * @return void
     */
    private function act_as_teacher(): void {
        $this->setUser($this->teacher);
        $_POST['sesskey'] = sesskey();
    }

    /**
     * Call a service as the current user, the way the browser's request does.
     *
     * @param string $function The service.
     * @param array $args Its arguments.
     * @return array The service's answer.
     */
    private function call(string $function, array $args): array {
        $response = external_api::call_external_function($function, $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return $response['data'];
    }

    /**
     * What every path of the report gives the current viewer, one JSON string per path.
     *
     * @return array Path name => what it carries, encoded.
     */
    private function paths(): array {
        global $DB, $PAGE;

        $cm = get_coursemodule_from_id('flexbook', $this->flexbook->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        $PAGE = new \moodle_page();
        $PAGE->set_url(new \moodle_url('/mod/flexbook/report.php', ['id' => $cm->id]));
        $PAGE->set_cm($cm, $this->course);
        $PAGE->set_context($context);
        $template = \mod_interactivevideo\report_helper::prepare_template_data(
            'mod_flexbook',
            $cm,
            $DB->get_record('flexbook', ['id' => $cm->instance], '*', MUST_EXIST),
            $this->course,
            $context,
            []
        );

        $client = $this->call('mod_flexbook_get_report_data', [
            'contextid' => $context->id,
            'cmid' => (int) $cm->id,
        ]);
        $page = $this->call('mod_flexbook_get_report_page', ['cmid' => (int) $cm->id]);

        return [
            'sortable' => json_encode(report_descriptor::sortable_columns($context)),
            'header' => json_encode(array_column($template['reporttable']['identity'], 'name')),
            'client rows' => $client['data'],
            'web service' => json_encode($page),
        ];
    }

    /**
     * Assert that a field reaches the viewer on every path: its name in the header, its value in every
     * set of rows, and, for a native column, its name among the sortable columns.
     *
     * @param string $field The field name.
     * @param string $value The learner's value.
     * @param string $case What the case is, for the messages.
     * @return void
     */
    private function assert_shown(string $field, string $value, string $case): void {
        $paths = $this->paths();
        if (strpos($field, 'profile_field_') !== 0) {
            $this->assertStringContainsString('"' . $field . '"', $paths['sortable'], "$case: sortable");
        }
        $this->assertStringContainsString('"' . $field . '"', $paths['header'], "$case: header");
        foreach (['client rows', 'web service'] as $path) {
            $this->assertStringContainsString($value, $paths[$path], "$case: $path");
        }
    }

    /**
     * Assert that a field reaches the viewer on no path, neither its name as a column nor its value.
     *
     * @param string $field The field name.
     * @param string $value The learner's value.
     * @param string $case What the case is, for the messages.
     * @return void
     */
    private function assert_hidden(string $field, string $value, string $case): void {
        $paths = $this->paths();
        foreach (['sortable', 'header'] as $path) {
            $this->assertStringNotContainsString('"' . $field . '"', $paths[$path], "$case: $path");
        }
        foreach (['client rows', 'web service'] as $path) {
            $this->assertStringNotContainsString($value, $paths[$path], "$case: $path");
            // Control: the learner is still in the rows.
            $this->assertStringContainsString('Dora', $paths[$path], "$case: the learner, $path");
        }
    }

    /**
     * An identity field needs moodle/site:viewuseridentity, whatever the report fields setting says.
     *
     * The control is the same teacher holding the capability.
     *
     * @return void
     */
    public function test_an_identity_field_needs_viewuseridentity(): void {
        $this->teacher_with('moodle/site:viewuseridentity', CAP_ALLOW);
        $this->assert_shown('phone1', self::PHONE, 'control: with viewuseridentity');
        $this->teacher_with('moodle/site:viewuseridentity', CAP_PROHIBIT);
        $this->assert_hidden('phone1', self::PHONE, 'without viewuseridentity');
    }

    /**
     * A prohibition on the activity alone hides the identity field, though the course allows it.
     *
     * @return void
     */
    public function test_an_identity_field_follows_an_override_on_the_activity(): void {
        $this->teacher_with('moodle/site:viewuseridentity', CAP_ALLOW);
        $this->assert_shown('phone1', self::PHONE, 'control: allowed in the course');
        $contextid = \context_module::instance($this->flexbook->cmid)->id;
        assign_capability('moodle/site:viewuseridentity', CAP_PROHIBIT, $this->roleid, $contextid, true);
        $this->act_as_teacher();
        $this->assertTrue(has_capability('moodle/site:viewuseridentity', $this->coursecontext), 'precondition');
        $this->assert_hidden('phone1', self::PHONE, 'prohibited in the activity');
    }

    /**
     * An identity field the site does not list in showuseridentity is hidden even with the capability.
     *
     * The control is the same teacher while the site lists it.
     *
     * @return void
     */
    public function test_an_identity_field_outside_showuseridentity_is_hidden(): void {
        $this->teacher_with('moodle/site:viewuseridentity', CAP_ALLOW);
        $this->assert_shown('phone1', self::PHONE, 'control: listed');
        set_config('showuseridentity', 'email');
        $this->teacher_with('moodle/site:viewuseridentity', CAP_ALLOW);
        $this->assert_hidden('phone1', self::PHONE, 'not listed');
    }

    /**
     * A field in hiddenuserfields needs moodle/course:viewhiddenuserfields.
     *
     * The controls are the capability, and a city hiddenuserfields does not hide.
     *
     * @return void
     */
    public function test_a_hidden_field_needs_viewhiddenuserfields(): void {
        set_config('hiddenuserfields', 'city,country');
        $this->teacher_with('moodle/course:viewhiddenuserfields', CAP_ALLOW);
        $this->assert_shown('city', self::CITY, 'control: hidden, with viewhiddenuserfields');
        $this->teacher_with('moodle/course:viewhiddenuserfields', CAP_PROHIBIT);
        $this->assert_hidden('city', self::CITY, 'hidden, without viewhiddenuserfields');

        set_config('hiddenuserfields', 'country');
        $this->assert_shown('city', self::CITY, 'control: not hidden, without viewhiddenuserfields');
    }

    /**
     * A custom profile field visible to the user alone needs moodle/user:viewalldetails.
     *
     * An editing teacher does not hold it by default, so the default role is the hidden case; the control is the
     * same teacher holding it.
     *
     * @return void
     */
    public function test_a_private_profile_field_needs_viewalldetails(): void {
        $this->act_as_teacher();
        $this->assert_hidden('profile_field_nick', self::NICK, 'private, the default teacher');
        $this->teacher_with('moodle/user:viewalldetails', CAP_ALLOW);
        $this->assert_shown('profile_field_nick', self::NICK, 'private, with viewalldetails');
    }

    /**
     * report.php hands the page the viewer's sortable columns, not the setting's.
     *
     * Structural, because report.php is a script; what it calls is pinned by the cases above.
     *
     * @return void
     */
    public function test_report_page_offers_the_viewers_sortable_columns(): void {
        global $CFG;
        $source = file_get_contents($CFG->dirroot . '/mod/flexbook/report.php');
        $this->assertSame(1, preg_match_all("/'sortable' => (.+)$/m", $source, $matches));
        $this->assertSame('\mod_flexbook\local\report_descriptor::sortable_columns($context),', trim($matches[1][0]));
    }

    /**
     * A custom field whose short name has capitals is formatted, as the server-side table formats it.
     *
     * A date: its stored value is a timestamp, which is what the table showed when the field was not found.
     *
     * @return void
     */
    public function test_a_custom_field_is_found_whatever_the_case_of_its_name(): void {
        global $DB;
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'datetime',
            'shortname' => 'StartDate',
            'name' => 'Start date',
            'visible' => PROFILE_VISIBLE_ALL,
            'param1' => 2000,
            'param2' => 2050,
        ]);
        set_config('reportfields', 'profile_field_StartDate', 'mod_flexbook');
        $learnerid = (int) $DB->get_field('user', 'id', ['firstname' => 'Dora'], MUST_EXIST);
        $DB->insert_record('user_info_data', (object) [
            'userid' => $learnerid,
            'fieldid' => $field->id,
            'data' => '1700000000',
            'dataformat' => 0,
        ]);
        $this->act_as_teacher();

        $rows = \mod_flexbook\util::get_report_data_by_group($this->flexbook->cmid, 0, $this->flexbook->contextid);
        $this->assertSame('1700000000', $rows[$learnerid]->profile_field_startdate, 'the control: the value is selected');
        $fields = $rows[$learnerid]->customfields;
        $this->assertSame([['startdate', 'datetime']], array_map(fn($info) => [$info['shortname'], $info['type']], $fields));
        $this->assertStringContainsString('2023', $fields[0]['formatted']);
    }
}

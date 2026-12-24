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

use core_courseformat\local\overview\overviewfactory;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The counts on core's activity overview follow separate groups and count the learners of the report.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\courseformat\overview::class)]
final class overview_groups_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The course. */
    private $course;

    /** @var \stdClass A tutor in group A without moodle/site:accessallgroups. */
    private $tutor;

    /** @var \stdClass A viewer holding moodle/site:accessallgroups, in no group. */
    private $manager;

    /** @var \stdClass[] Learners: two in group A, one in group B, one in none. */
    private $learners;

    /**
     * A course with groups A and B, a group tutor, a manager and four learners.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $groupa = $generator->create_group(['courseid' => $this->course->id]);
        $groupb = $generator->create_group(['courseid' => $this->course->id]);

        $system = \context_system::instance()->id;
        $tutorrole = (int) create_role('Overview tutor', 'fboverviewtutor', '');
        $managerrole = (int) create_role('Overview manager', 'fboverviewmanager', '');
        foreach ([$tutorrole, $managerrole] as $roleid) {
            assign_capability('mod/flexbook:view', CAP_ALLOW, $roleid, $system);
            assign_capability('mod/flexbook:viewreport', CAP_ALLOW, $roleid, $system);
        }
        assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $managerrole, $system);

        $this->tutor = $generator->create_user();
        $this->manager = $generator->create_user();
        $generator->enrol_user($this->tutor->id, $this->course->id, $tutorrole);
        $generator->enrol_user($this->manager->id, $this->course->id, $managerrole);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->tutor->id]);

        $this->learners = [];
        foreach (['a1', 'a2', 'b1', 'none'] as $key) {
            $this->learners[$key] = $generator->create_and_enrol($this->course, 'student');
        }
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->learners['a1']->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->learners['a2']->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->learners['b1']->id]);
    }

    /**
     * An activity in a group mode whose four learners have each started, three of them completed and ended.
     *
     * @param int $groupmode SEPARATEGROUPS, VISIBLEGROUPS or NOGROUPS.
     * @return \cm_info
     */
    private function activity(int $groupmode): \cm_info {
        global $DB;
        $instance = $this->create_flexbook([], $this->course, ['groupmode' => $groupmode]);
        $this->create_item($instance);
        foreach (['a1' => true, 'a2' => true, 'b1' => true, 'none' => false] as $key => $done) {
            $DB->insert_record('flexbook_completion', (object) [
                'cmid' => $instance->cmid,
                'userid' => $this->learners[$key]->id,
                'timecreated' => time(),
                'timecompleted' => $done ? time() : 0,
                'timeended' => $done ? time() : 0,
                'completeditems' => '[]',
                'completiondetails' => '[]',
                'completionpercentage' => 0,
                'xp' => 0,
            ]);
        }
        return get_fast_modinfo($this->course)->get_cm($instance->cmid);
    }

    /**
     * The three student counts the overview shows a viewer, as "n / total" strings.
     *
     * @param \cm_info $cm The activity.
     * @param \stdClass $viewer The viewer.
     * @return string[] Keyed started, completed, ended.
     */
    private function counts(\cm_info $cm, \stdClass $viewer): array {
        $this->setUser($viewer);
        $items = overviewfactory::create($cm)->get_extra_overview_items();
        return [
            'started' => $items['studentstarted']->get_content(),
            'completed' => $items['studentcompleted']->get_content(),
            'ended' => $items['studentended']->get_content(),
        ];
    }

    /**
     * A tutor under separate groups counts their group's learners, against their group's denominator.
     *
     * @return void
     */
    public function test_separate_groups_narrow_the_counts(): void {
        $cm = $this->activity(SEPARATEGROUPS);
        // Group A holds the tutor too, who is no learner.
        $this->assertSame(
            ['started' => '2 / 2', 'completed' => '2 / 2', 'ended' => '2 / 2'],
            $this->counts($cm, $this->tutor)
        );
    }

    /**
     * Controls: visible groups, and a viewer with accessallgroups, count every learner.
     *
     * @return void
     */
    public function test_open_viewers_count_everyone(): void {
        $visible = $this->activity(VISIBLEGROUPS);
        // Six are enrolled: the tutor, the manager and four learners.
        $everyone = ['started' => '4 / 4', 'completed' => '3 / 4', 'ended' => '3 / 4'];
        $this->assertSame($everyone, $this->counts($visible, $this->tutor));

        $separate = $this->activity(SEPARATEGROUPS);
        $this->assertSame($everyone, $this->counts($separate, $this->manager));

        $none = $this->activity(NOGROUPS);
        $this->assertSame($everyone, $this->counts($none, $this->tutor));
    }

    /**
     * A user with a completion row who is not enrolled is not counted, as the denominator does not count them.
     *
     * @return void
     */
    public function test_users_not_enrolled_are_not_counted(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $cm = $this->activity(SEPARATEGROUPS);
        $groupa = $DB->get_record('groups_members', ['userid' => $this->tutor->id], 'groupid', MUST_EXIST)->groupid;

        // A member of the tutor's group whose enrolment is gone, and a learner of another course, both with rows.
        $leaver = $generator->create_user();
        $generator->enrol_user($leaver->id, $this->course->id);
        $generator->create_group_member(['groupid' => $groupa, 'userid' => $leaver->id]);
        $stranger = $generator->create_and_enrol($generator->create_course(), 'student');
        foreach ([$leaver, $stranger] as $user) {
            $DB->insert_record('flexbook_completion', (object) [
                'cmid' => $cm->id,
                'userid' => $user->id,
                'timecreated' => time(),
                'timecompleted' => time(),
                'timeended' => time(),
                'completeditems' => '[]',
                'completiondetails' => '[]',
                'completionpercentage' => 0,
                'xp' => 0,
            ]);
        }
        $plugin = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $plugin->unenrol_user($instance, $leaver->id);
        // Unenrolling removes the group membership too; put it back so the row is a member without an enrolment.
        $generator->create_group_member(['groupid' => $groupa, 'userid' => $leaver->id]);

        $this->assertSame(
            ['started' => '2 / 2', 'completed' => '2 / 2', 'ended' => '2 / 2'],
            $this->counts($cm, $this->tutor)
        );
        $this->assertSame(
            ['started' => '4 / 4', 'completed' => '3 / 4', 'ended' => '3 / 4'],
            $this->counts($cm, $this->manager)
        );
    }

    /**
     * The overview counts the people the report lists: staff who tried the activity are not among them, a learner of two
     * groups is one, and a learner whose enrolment is suspended is still there.
     *
     * @return void
     */
    public function test_the_overview_counts_who_the_report_lists(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $cm = $this->activity(SEPARATEGROUPS);
        foreach ([$this->tutor, $this->manager] as $staff) {
            $DB->insert_record('flexbook_completion', (object) [
                'cmid' => $cm->id,
                'userid' => $staff->id,
                'timecreated' => time(),
                'timecompleted' => time(),
                'timeended' => time(),
                'completeditems' => '[]',
                'completiondetails' => '[]',
                'completionpercentage' => 0,
                'xp' => 0,
            ]);
        }
        $groupb = groups_get_user_groups($this->course->id, $this->learners['b1']->id)[0][0];
        $generator->create_group_member(['groupid' => $groupb, 'userid' => $this->tutor->id]);
        $generator->create_group_member(['groupid' => $groupb, 'userid' => $this->learners['a1']->id]);
        $generator->enrol_user($this->learners['none']->id, $this->course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->assertSame(
            ['started' => '4 / 4', 'completed' => '3 / 4', 'ended' => '3 / 4'],
            $this->counts($cm, $this->manager)
        );
        $this->assertCount(4, util::get_report_data_by_group($cm->id, 0, $cm->context->id, $this->course->id));
        $this->assertSame(
            ['started' => '3 / 3', 'completed' => '3 / 3', 'ended' => '3 / 3'],
            $this->counts($cm, $this->tutor)
        );

        // Nobody is graded, so the report is empty.
        set_config('gradebookroles', '');
        $this->assertSame(
            ['started' => '0 / 0', 'completed' => '0 / 0', 'ended' => '0 / 0'],
            $this->counts($cm, $this->manager)
        );
        $this->assertCount(0, util::get_report_data_by_group($cm->id, 0, $cm->context->id, $this->course->id));
    }

    /**
     * A tutor in no group sees zero, not everyone.
     *
     * @return void
     */
    public function test_tutor_in_no_group_sees_zero(): void {
        global $DB;
        $cm = $this->activity(SEPARATEGROUPS);
        $DB->delete_records('groups_members', ['userid' => $this->tutor->id]);
        $this->assertSame(
            ['started' => '0 / 0', 'completed' => '0 / 0', 'ended' => '0 / 0'],
            $this->counts($cm, $this->tutor)
        );
    }
}

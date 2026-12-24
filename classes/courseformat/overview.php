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

namespace mod_flexbook\courseformat;

use cm_info;
use cache;
use core\output\action_link;
use core\output\local\properties\text_align;
use core_courseformat\local\overview\overviewitem;
use mod_flexbook\local\coursestaff;
use moodle_url;

/**
 * Flexbook overview integration (for Moodle 5.1+)
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview extends \core_courseformat\activityoverviewbase {
    /** @var array The flexbook items. */
    private array $items;

    /** @var int The total number of students the viewer may count. */
    private int $allstudents;

    /** @var int[]|null The groups the counts are narrowed to, null for the whole activity. */
    private ?array $groupids;

    /** @var \core\output\renderer_helper The renderer helper. */
    protected $rendererhelper;

    /**
     * Constructor.
     *
     * @param \cm_info $cm the course module instance.
     * @param \core\output\renderer_helper $rendererhelper the renderer helper.
     */
    public function __construct(
        \cm_info $cm,
        \core\output\renderer_helper $rendererhelper
    ) {
        parent::__construct($cm);
        $this->rendererhelper = $rendererhelper;

        $this->groupids = $this->narrowed_groups();
        $this->allstudents = $this->count_students();

        $this->items = \mod_flexbook\util::get_cached_items($cm->id);
    }

    /**
     * The groups a viewer holding viewreport may count, or null when they may count everyone.
     *
     * Under separate groups a viewer without moodle/site:accessallgroups sees only the learners of the
     * groups they may use in the activity, as the report does ({@see \mod_flexbook\util::resolve_report_group()}),
     * and a viewer in no group sees nobody. Visible groups and no groups restrict nothing.
     *
     * @return int[]|null Group ids, possibly none; null for no restriction.
     */
    private function narrowed_groups(): ?array {
        if (
            groups_get_activity_groupmode($this->cm) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $this->cm->context)
        ) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_activity_allowed_groups($this->cm)));
    }

    /**
     * Count the students the viewer may see, all of them or those with a completion row whose given time column is set.
     *
     * They are the learners the report lists, whose link is beside the counts: the users holding a gradebook role in
     * the course ({@see \mod_interactivevideo\local\report_population::count()}), so not the teachers enrolled in it.
     *
     * @param string|null $column One of timecreated, timecompleted or timeended; null for all of them.
     * @return int
     */
    private function count_students(?string $column = null): int {
        global $DB;

        $roles = get_config('core', 'gradebookroles');
        if (empty($roles) || $this->groupids === []) {
            return 0;
        }
        [$rolesql, $params] = $DB->get_in_or_equal(array_map('intval', explode(',', $roles)), SQL_PARAMS_NAMED, 'role');
        $params['coursecontext'] = \context_course::instance($this->cm->course)->id;
        $where = "ra.contextid = :coursecontext AND ra.roleid $rolesql";
        if ($this->groupids !== null) {
            [$groupsql, $groupparams] = $DB->get_in_or_equal($this->groupids, SQL_PARAMS_NAMED, 'grp');
            $where .= " AND ra.userid IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid $groupsql)";
            $params += $groupparams;
        }
        $join = '';
        if ($column !== null) {
            // The course module id: flexbook_completion.cmid holds it, unlike the sibling's column of that name.
            $join = "JOIN {flexbook_completion} c ON c.userid = ra.userid AND c.cmid = :cmid AND c.$column > 0";
            $params['cmid'] = $this->cm->id;
        }
        return (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT ra.userid) FROM {role_assignments} ra $join WHERE $where",
            $params
        );
    }

    #[\Override]
    public function get_actions_overview(): ?overviewitem {
        if (!coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        $viewresults = get_string('fullreport', 'mod_flexbook');
        $reporturl = new moodle_url('/mod/flexbook/report.php', ['id' => $this->cm->id]);
        $content = new action_link(
            $reporturl,
            $viewresults,
            null,
            ['class' => 'btn btn-outline-secondary'],
        );

        return new overviewitem(
            get_string('actions', 'mod_flexbook'),
            '',
            $content,
            text_align::CENTER,
        );
    }

    #[\Override]
    public function get_extra_overview_items(): array {
        return [
            'interactions' => $this->get_extra_interactions(),
            'userxp' => $this->get_extra_user_xp(),
            'usercompletion' => $this->get_extra_user_completion(),
            'studentstarted' => $this->get_extra_students_started(),
            'studentcompleted' => $this->get_extra_students_completed(),
            'studentended' => $this->get_extra_students_ended(),
        ];
    }

    /**
     * Get the number of interactions for the given module instance.
     *
     * @return overviewitem|null An overview item or null if the user lacks the required capability.
     */
    private function get_extra_interactions(): ?overviewitem {
        if (coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        return new overviewitem(
            get_string('interactions', 'mod_flexbook'),
            count($this->items),
            count($this->items),
        );
    }

    /**
     * Get the XP earned by the current user.
     *
     * @return overviewitem|null An overview item or null if the user lacks the required capability.
     */
    private function get_extra_user_xp(): ?overviewitem {
        if (coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        global $DB, $USER;
        $xp = $DB->get_field_sql("SELECT c.xp FROM {flexbook_completion} c
                WHERE c.cmid = :cmid AND c.userid = :userid", ['cmid' => $this->cm->id, 'userid' => $USER->id]);

        if (empty($xp)) {
            return new overviewitem(
                get_string('xp', 'mod_flexbook'),
                '-',
                '-'
            );
        }

        return new overviewitem(
            get_string('xp', 'mod_flexbook'),
            $xp,
            $xp,
        );
    }

    /**
     * Get the completion percentage for the current user.
     *
     * @return overviewitem|null An overview item or null if the user lacks the required capability.
     */
    private function get_extra_user_completion(): ?overviewitem {
        if (coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        global $DB, $USER;
        $completion = $DB->get_field_sql("SELECT c.completionpercentage FROM {flexbook_completion} c
                WHERE c.cmid = :cmid AND c.userid = :userid", ['cmid' => $this->cm->id, 'userid' => $USER->id]);

        if (empty($completion)) {
            return new overviewitem(
                get_string('completionpercentage', 'mod_flexbook'),
                '-',
                '-'
            );
        }

        return new overviewitem(
            get_string('completionpercentage', 'mod_flexbook'),
            $completion,
            $completion . '%',
        );
    }

    /**
     * Get the students started overview item.
     *
     * @return overviewitem|null An overview item or null if the user lacks the required capability.
     */
    private function get_extra_students_started(): ?overviewitem {
        if (!coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        $started = $this->count_students('timecreated');

        return new overviewitem(
            get_string('studentsstarted', 'mod_flexbook'),
            $started,
            $started . " / " . $this->allstudents,
        );
    }

    /**
     * Get the number of students who completed the activity.
     *
     * @return overviewitem|null An overview item or null if the user lacks the required capability.
     */
    private function get_extra_students_completed(): ?overviewitem {
        if (!coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        if (count($this->items) == 0) {
            return new overviewitem(
                get_string('studentscompleted', 'mod_flexbook'),
                '-',
                '-'
            );
        }

        $completed = $this->count_students('timecompleted');

        return new overviewitem(
            get_string('studentscompleted', 'mod_flexbook'),
            $completed,
            $completed . " / " . $this->allstudents,
        );
    }

    /**
     * Get the number of students who reached the end.
     *
     * @return overviewitem|null An overview item or null if the user lacks the required capability.
     */
    private function get_extra_students_ended(): ?overviewitem {
        if (!coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')) {
            return null;
        }

        $ended = $this->count_students('timeended');

        return new overviewitem(
            get_string('studentsended', 'mod_flexbook'),
            $ended,
            $ended . " / " . $this->allstudents,
        );
    }
}

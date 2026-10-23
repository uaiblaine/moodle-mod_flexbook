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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including
// /config.php. A bare die() here exits the whole Behat process with code 0, silently, for every
// plugin on the site.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat step definitions for mod_flexbook
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_flexbook extends behat_base {
    /**
     * Convert page names to URLs for steps like 'When I am on the "[identifier]" "[page type]" page'.
     *
     * Recognised page types are:
     * | pagetype | identifier meaning | description                                      |
     * | View     | Activity name      | The player (view.php)                            |
     * | View with options | Activity name | The player, reached the way a shared link does |
     * | Interactions | Activity name  | The interaction editor (interactions.php)        |
     * | Report   | Activity name      | The completion report (report.php)               |
     * | Index    | Course shortname   | The activity list for a course (index.php)       |
     * | Manage   | Course shortname   | The course-level defaults page (manage.php)      |
     * | Embed    | Activity name > interaction title | One interaction on its own (embed.php) |
     * | Iframe   | Activity name > embed key | The app embed route (view.php?iframe=1&key=) |
     *
     * @param string $type The page type from the step.
     * @param string $identifier The activity name, course shortname, or activity > interaction pair.
     * @return moodle_url The corresponding URL.
     * @throws Exception When the page type or the identifier cannot be resolved.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;

        switch (strtolower($type)) {
            case 'view':
                return new moodle_url('/mod/flexbook/view.php', [
                    'id' => $this->get_cm_by_activity_name('flexbook', $identifier)->id,
                ]);

            case 'view with options':
                /*
                 * The player as a shared link reaches it: the moment to open at, plus the display
                 * options the page reads further down. A scenario uses this to follow a visitor
                 * through the login redirect, where $SESSION->wantsurl has to carry the whole query
                 * string back. Anything set here has to be a parameter view.php actually reads,
                 * since what is being tested is that none of them are dropped.
                 */
                return new moodle_url('/mod/flexbook/view.php', [
                    'id' => $this->get_cm_by_activity_name('flexbook', $identifier)->id,
                    't' => 42,
                    'dm' => 1,
                ]);

            case 'interactions':
                return new moodle_url('/mod/flexbook/interactions.php', [
                    'id' => $this->get_cm_by_activity_name('flexbook', $identifier)->id,
                ]);

            case 'report':
                return new moodle_url('/mod/flexbook/report.php', [
                    'id' => $this->get_cm_by_activity_name('flexbook', $identifier)->id,
                ]);

            case 'index':
                return new moodle_url('/mod/flexbook/index.php', [
                    'id' => $this->get_course_id($identifier),
                ]);

            case 'manage':
                return new moodle_url('/mod/flexbook/manage.php', [
                    'courseid' => $this->get_course_id($identifier),
                ]);

            case 'iframe':
                /*
                 * The app embed route, reachable with whatever key the feature file wants to try.
                 * The identifier is "Activity name > key" so a scenario can present one the server
                 * will refuse, which is the case worth testing: the page must not answer with an
                 * exception.
                 */
                [$activity, $key] = array_map('trim', explode('>', $identifier, 2) + [1 => '']);
                return new moodle_url('/mod/flexbook/view.php', [
                    'id' => $this->get_cm_by_activity_name('flexbook', $activity)->id,
                    'iframe' => 1,
                    'key' => $key,
                ]);

            case 'embed':
                /*
                 * embed.php takes a flexbook_items id, which a feature file has no way to know, so
                 * the interaction is named by its activity and title. Both halves are needed: titles
                 * are not unique across activities, and the id convention here means the row is
                 * found through the course module rather than the instance.
                 */
                [$activity, $title] = array_map('trim', explode('>', $identifier, 2) + [1 => '']);
                if ($title === '') {
                    throw new Exception(
                        'An embed page identifier must be "Activity name > Interaction title", got "'
                            . $identifier . '".'
                    );
                }
                $cm = $this->get_cm_by_activity_name('flexbook', $activity);
                $itemid = $DB->get_field('flexbook_items', 'id', ['cmid' => $cm->id, 'title' => $title], IGNORE_MULTIPLE);
                if (!$itemid) {
                    throw new Exception('There is no interaction titled "' . $title . '" in "' . $activity . '".');
                }
                return new moodle_url('/mod/flexbook/embed.php', ['id' => $itemid]);

            default:
                throw new Exception('Unrecognised flexbook page type "' . $type . '".');
        }
    }

    /**
     * Look up a course id from its shortname.
     *
     * @param string $shortname The course shortname used in the feature file.
     * @return int The course id.
     * @throws Exception When no such course exists.
     */
    protected function get_course_id(string $shortname): int {
        global $DB;

        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname]);
        if (!$courseid) {
            throw new Exception('There is no course with shortname "' . $shortname . '".');
        }

        return (int) $courseid;
    }

    /**
     * Take one interaction out of its activity's sequence, leaving the row itself in place.
     *
     * The generator places every interaction in the sequence, as the editor does. A row the sequence
     * does not name is still reachable in production, though: the item form inserts it and leaves the
     * sequence to the browser's next save of the order, which a closed tab never makes.
     *
     * @Given the :title interaction of the :activity flexbook is out of its sequence
     * @param string $title The interaction title.
     * @param string $activity The activity name.
     * @return void
     * @throws Exception When no such interaction exists.
     */
    public function the_interaction_is_out_of_its_sequence(string $title, string $activity): void {
        global $DB;

        $cm = $this->get_cm_by_activity_name('flexbook', $activity);
        $itemid = (int) $DB->get_field('flexbook_items', 'id', ['cmid' => $cm->id, 'title' => $title], IGNORE_MULTIPLE);
        if (!$itemid) {
            throw new Exception('There is no interaction titled "' . $title . '" in "' . $activity . '".');
        }

        \mod_flexbook\util::modify_sequence($cm->instance, function (array $sequence) use ($itemid) {
            return array_values(array_diff($sequence, [(string) $itemid]));
        });
        \mod_flexbook\util::invalidate_items_cache((int) $cm->id);
    }
}

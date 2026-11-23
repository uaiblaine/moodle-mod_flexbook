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

namespace mod_flexbook\completion;

use core_completion\activity_custom_completion;
use mod_flexbook\util;

/**
 * Class custom_completion
 *
 * @package    mod_flexbook
 * @copyright  2024 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * Plugins with completion.
     *
     * @var array
     */
    public $subplugins = [];

    /**
     * activity_custom_completion constructor.
     *
     * @param \cm_info $cm The course module info.
     * @param int $userid The user ID.
     * @param array|null $completionstate The current state of the core completion criteria.
     */
    public function __construct(\cm_info $cm, int $userid, ?array $completionstate = null) {
        $allsubplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
        $subpluginclass = [];
        foreach ($allsubplugins as $subplugin) {
            $class = $subplugin . '\\fbcompletion';
            if (class_exists($class)) {
                $subpluginclass[] = $class;
            }
        }
        $this->subplugins = $subpluginclass;
        parent::__construct($cm, $userid, $completionstate);
    }

    /**
     * Fetches the completion state for a given completion rule.
     *
     * The derivation itself lives in derive_state(). This wrapper directs every read the rule
     * performs at the primary database: core calls this while re-deriving activity completion —
     * on save, on view, on grade change, on a bulk recalculation — and the answer decides what
     * core stores in course_modules_completion. On a site with a read replica, a copy that
     * predates the learner's last save would revoke a completion they earned. Defending at the
     * read covers every trigger at once, on every supported branch: 5.2 pins the tables through
     * the driver, earlier branches wrap the derivation in a transaction. The wrap encloses the
     * whole body on purpose — the content types dispatched from derive_state() read
     * flexbook_items and flexbook_completion directly in their fbcompletion classes, and
     * flexbook_log is named alongside because that delivered set is open-ended and the log is
     * the third table a per-interaction rule would reach for. A 5.2 pin lasts only the
     * configured replica latency, so derive_state() re-arms it before each decisive read; the
     * transaction on earlier branches covers the body for its whole duration and needs no
     * re-arming.
     *
     * The helpers are inherited from \interactivevideo_util, which is not autoloadable — but
     * autoloading \mod_flexbook\util is what guarantees it is present: classes/util.php
     * requires mod_interactivevideo's locallib.php before declaring the class.
     *
     * @param string $rule The completion rule.
     * @return int The completion state.
     */
    public function get_state(string $rule): int {
        return util::read_from_primary(
            function () use ($rule) {
                return $this->derive_state($rule);
            },
            'flexbook_completion',
            'flexbook_items',
            'flexbook_log'
        );
    }

    /**
     * Derive the state for one rule, reading whatever the rule needs.
     *
     * Only ever called through get_state(), which routes the reads made here — and by the
     * content type classes this dispatches to — at the primary database.
     *
     * @param string $rule The completion rule.
     * @return int The completion state.
     * @throws \moodle_exception When the rule is not used by this activity.
     */
    private function derive_state(string $rule): int {
        global $DB;

        if (!$this->is_defined($rule)) {
            return COMPLETION_COMPLETE;
        }

        if (!$this->is_available($rule)) {
            throw new \moodle_exception("Custom completion rule '$rule' is not used by this activity.");
        }

        if ($rule === 'completionpercentage') {
            $userid = $this->userid;
            $cm = $this->cm;
            $completionpercentage = $cm->customdata['customcompletionrules']['completionpercentage'];

            $items = $DB->get_records(
                'flexbook_items',
                ['annotationid' => $cm->instance, 'hascompletion' => 1]
            );

            // Fallback to prevent marking complete when no items are configured.
            if (empty($items)) {
                return COMPLETION_INCOMPLETE;
            }

            /* Two sets, on purpose. The NUMERATOR stays every trackable interaction, so work the
               learner already did still counts after its content type is deactivated. The
               DENOMINATOR is only what the learner can actually reach: view.php serves
               get_usable_activitytypes(), so a deactivated interaction never renders, and counting
               it would cap the achievable percentage below the threshold and lock the activity.

               Filtering both would be the obvious reading and is the wrong one: it withdraws the
               learner's completed work from the numerator as well, so someone who had finished on
               the strength of that content loses a completion they had already been awarded. This
               shape cannot lower anyone's percentage, because the numerator is unchanged and the
               denominator can only shrink. */
            $relevantitems = [];
            $reachableitems = [];
            foreach ($items as $item) {
                $relevantitems[] = $item->id;
                if (util::type_is_usable($item->type ?? '')) {
                    $reachableitems[] = $item->id;
                }
            }

            /* A pin lasts only the configured replica latency, and the items query above can
               outlive it on a loaded site; the transaction on pre-5.2 branches needs no re-arming. */
            util::pin_tables_to_primary('flexbook_completion');
            $usercompletion = $DB->get_field(
                'flexbook_completion',
                'completeditems',
                ['userid' => $userid, 'cmid' => $cm->id]
            );
            if (!$usercompletion) {
                return COMPLETION_INCOMPLETE;
            }
            $usercompletion = json_decode($usercompletion, true);
            $usercompletion = array_intersect($usercompletion, $relevantitems);
            $usercompletioncount = count($usercompletion);

            /* Every type deactivated at once: fall back to the full set rather than divide by
               zero. That leaves the activity exactly as it behaves today -- no completion is
               granted that was not already earned, and none is taken away. */
            $denominator = !empty($reachableitems) ? count($reachableitems) : count($relevantitems);

            /* Rounded as util::calculate_completion_percentage() stores it, which util::meets_completion_rule() stamps the
               completion instant from: compared unrounded, 2 of 3 at a threshold of 67 would be complete in the report
               and not in the course. */
            $percentage = min(100, (int) round($usercompletioncount / $denominator * 100));

            if ($percentage >= $completionpercentage) {
                return COMPLETION_COMPLETE;
            }
            return COMPLETION_INCOMPLETE;
        } else if ($rule === 'reachend') {
            $userid = $this->userid;
            $cm = $this->cm;
            /* Re-armed because is_defined() above walks the installed content types through
               caches whose round-trip can outlive the pin window. */
            util::pin_tables_to_primary('flexbook_completion');
            $usercompletion = $DB->get_field(
                'flexbook_completion',
                'timeended',
                ['userid' => $userid, 'cmid' => $cm->id]
            );
            if (!$usercompletion) {
                return COMPLETION_INCOMPLETE;
            }
            if ($usercompletion > 0) {
                return COMPLETION_COMPLETE;
            }
            return COMPLETION_INCOMPLETE;
        } else {
            // The content type classes read the items and completion tables directly; re-arm for them.
            util::pin_tables_to_primary('flexbook_completion', 'flexbook_items', 'flexbook_log');
            foreach ($this->subplugins as $class) {
                if ($class::get_state($rule, $this->cm, $this->userid)) {
                    return COMPLETION_COMPLETE;
                }
            }
            return COMPLETION_INCOMPLETE;
        }
    }

    /**
     * Fetch the list of custom completion rules that this module defines.
     *
     * @return string[] The list of custom completion rules.
     */
    public static function get_defined_custom_rules(): array {
        $rules = ['completionpercentage', 'reachend'];
        $allsubplugins = \mod_flexbook\local\installed_contenttypes::get_enabled();
        foreach ($allsubplugins as $subplugin) {
            $class = $subplugin . '\\fbcompletion';
            if (class_exists($class)) {
                $rules = $class::get_defined_custom_rules($rules);
            }
        }
        return $rules;
    }

    /**
     * Returns an associative array of the descriptions of custom completion rules.
     *
     * @return string[] The list of custom completion rule descriptions.
     */
    public function get_custom_rule_descriptions(): array {
        $completionpercentage = $this->cm->customdata['customcompletionrules']['completionpercentage'];
        $description = [
            'completionpercentage' => get_string('completiondetail:percentage', 'flexbook', $completionpercentage),
            'reachend' => get_string('completiondetail:reachend', 'flexbook'),
        ];
        $extendedcompletion = $this->get_extended_completion();
        // Filter out the conditions that are no longer available.
        $allcustomrules = $this->get_defined_custom_rules();
        $nonexistentrules = array_diff(array_keys($extendedcompletion), $allcustomrules);
        foreach ($nonexistentrules as $rule) {
            $description[$rule] = get_string('completiondetail:nonexistent', 'flexbook', $rule);
            unset($extendedcompletion[$rule]);
        }
        foreach ($this->subplugins as $class) {
            $description = $class::get_descriptions($description, $extendedcompletion);
        }
        return $description;
    }

    /**
     * Returns an array of all completion rules, in the order they should be displayed to users.
     *
     * @return string[] The list of completion rules.
     */
    public function get_sort_order(): array {
        $customrules = $this->get_defined_custom_rules();
        // What if we restore the module from other sites with custom ivplugins and we don't have the plugin anymore?
        $extendedcompletion = $this->get_extended_completion();
        $customrules = array_merge($customrules, array_keys($extendedcompletion));
        // Add completionview as the first element.
        array_unshift($customrules, 'completionview');
        $customrules[] = 'completionusegrade';
        $customrules[] = 'completionpassgrade';
        return $customrules;
    }

    /**
     * The activity's extended completion conditions, keyed by rule name.
     *
     * The form and the CSV import both store an empty string when no extended condition is set, so
     * anything that does not decode to an array means no conditions.
     *
     * @return array Rule name => value.
     */
    private function get_extended_completion(): array {
        $decoded = json_decode((string) ($this->cm->customdata['extendedcompletion'] ?? ''), true);
        return is_array($decoded) ? $decoded : [];
    }
}

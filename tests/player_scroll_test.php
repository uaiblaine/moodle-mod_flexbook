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

/**
 * Tests for the player scrolling itself into view on open.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_flexbook;

/**
 * The player scrolls into view in the normal layout only.
 *
 * The scroll itself happens in the browser; what the server owns is the decision and handing it to
 * the view module, and that is what these tests pin. view.php is a page script and cannot be run here,
 * so its wiring is checked in the source, bounded on both sides.
 *
 * Metadata stays in docblocks while the plugin supports 4.5: moodle-cs on that leg cannot see
 * attributes.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\util::scroll_player_into_view
 */
final class player_scroll_test extends \advanced_testcase {
    /**
     * Only the normal layout, unframed and with editing off, scrolls.
     *
     * One method over a table rather than a data provider: 4.5's moodle-cs cannot see the attribute,
     * and PHPUnit 11 deprecates the annotation.
     *
     * @return void
     */
    public function test_decision(): void {
        $cases = [
            'normal layout' => [['distractionfreemode' => 0], false, false, true],
            'normal layout, stored as a string' => [['distractionfreemode' => '0'], false, false, true],
            'distraction-free' => [['distractionfreemode' => 1], false, false, false],
            'distraction-free, stored as a string' => [['distractionfreemode' => '1'], false, false, false],
            'unset is distraction-free, as view.php defaults it' => [[], false, false, false],
            'framed in the normal layout' => [['distractionfreemode' => 0], true, false, false],
            'editing on in the normal layout' => [['distractionfreemode' => 0], false, true, false],
        ];
        foreach ($cases as $name => [$displayoptions, $framed, $editing, $expected]) {
            $this->assertSame($expected, util::scroll_player_into_view($displayoptions, $framed, $editing), $name);
        }
    }

    /**
     * view.php hands the decision to the view module, framed by every embedding parameter.
     *
     * @return void
     */
    public function test_view_passes_the_decision_to_the_module(): void {
        global $CFG;
        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $call = strpos($view, "js_call_amd('mod_flexbook/view', 'init'");
        $this->assertNotFalse($call, 'view.php must initialise the view module');
        $flag = strpos($view, "'scrollintoview' => mod_flexbook\\util::scroll_player_into_view(", $call);
        $this->assertNotFalse($flag, 'the view module must receive the decision');
        $end = strpos($view, ']]);', $call);
        $this->assertGreaterThan($flag, $end, 'the decision must be inside the init call');
        $arguments = substr($view, $flag, $end - $flag);
        $this->assertStringContainsString('$moduleinstance->displayoptions', $arguments);
        $this->assertStringContainsString('(bool) ($iframe || $embed || $mobileapp)', $arguments);
        $this->assertStringContainsString('$PAGE->user_is_editing()', $arguments);
        $this->assertStringContainsString("\$mobileapp = optional_param('mobileapp', 0, PARAM_INT);", $view);
    }

    /**
     * The view module scrolls only when told to, and both the source and the build agree.
     *
     * @return void
     */
    public function test_module_honours_the_decision(): void {
        global $CFG;
        $source = file_get_contents($CFG->dirroot . '/mod/flexbook/amd/src/view.js');
        $this->assertStringContainsString('bringPlayerIntoView(config.scrollintoview);', $source);
        $this->assertStringContainsString("if (!enabled || !wrapper || window.location.hash) {", $source);
        $build = file_get_contents($CFG->dirroot . '/mod/flexbook/amd/build/view.min.js');
        $this->assertStringContainsString('scrollintoview', $build);
        $this->assertStringContainsString('scrollIntoView', $build);
    }
}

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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The player goes fullscreen where the browser refuses the real thing, through mod_interactivevideo's controller.
 *
 * Safari on iPhone offers fullscreen to video elements only, and the Moodle App's web view and an iframe without
 * the permission refuse it, so a bare requestFullscreen() on #wrapper hid the button on the iPhone and did nothing
 * in the app. mod_interactivevideo/fullscreen pins the wrapper over the viewport there instead, adding
 * iv-pseudo-fullscreen to it and iv-pseudo-fullscreen-lock to the body. This page needs two things from its own
 * stylesheet for that: the pinning, and the kid theme's clip-path on #interactivevideo-container released while it
 * lasts, since a clip-path clips fixed descendants too. There is no JavaScript test harness here, so these
 * assertions read the source, the bundle's source map (the proof it was rebuilt) and the stylesheet.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class simulated_fullscreen_test extends \basic_testcase {
    /**
     * The sources to check: view.js itself and the copy embedded in its rebuilt bundle's map.
     *
     * @return array Label => source text.
     */
    private function sources(): array {
        $source = file_get_contents(__DIR__ . '/../amd/src/view.js');
        $this->assertNotEmpty($source);
        $map = json_decode(file_get_contents(__DIR__ . '/../amd/build/view.min.js.map'), true);
        $this->assertIsArray($map);
        $this->assertNotEmpty($map['sourcesContent'][0] ?? '', 'the bundle map carries no source');

        return ['amd/src' => $source, 'amd/build map' => $map['sourcesContent'][0]];
    }

    /**
     * Every way into fullscreen goes through the controller, and nothing asks the browser directly.
     *
     * Change that must make it fail: call requestFullscreen() on the wrapper again, or stop creating the controller.
     *
     * @return void
     */
    public function test_fullscreen_goes_through_the_controller(): void {
        foreach ($this->sources() as $label => $source) {
            $this->assertStringContainsString(
                "import * as Fullscreen from 'mod_interactivevideo/fullscreen';",
                $source,
                $label
            );
            $this->assertStringContainsString('Fullscreen.create(wrapperElement, applyFullscreenState)', $source, $label);
            $this->assertStringContainsString('const toggleFullscreen = () => fullscreen.toggle(false);', $source, $label);
            $this->assertStringNotContainsString('requestFullscreen', $source, "$label: the browser is asked directly");
        }
    }

    /**
     * The player is sized from the controller's state, which the simulated mode also sets.
     *
     * Change that must make it fail: read document.fullscreenElement again, which stays null in the simulated mode.
     *
     * @return void
     */
    public function test_sizing_reads_the_controller_state(): void {
        foreach ($this->sources() as $label => $source) {
            $this->assertStringNotContainsString('document.fullscreenElement', $source, $label);
            $this->assertSame(2, substr_count($source, 'fullscreen.isActive()'), $label);
        }
    }

    /**
     * The stylesheet pins the wrapper and releases the kid theme's clip while the simulated mode lasts.
     *
     * Change that must make it fail: delete either rule; without the second, the pinned wrapper stays cut to the
     * page's player box under the footer on a kid-theme book.
     *
     * @return void
     */
    public function test_the_stylesheet_pins_and_unclips(): void {
        $css = file_get_contents(__DIR__ . '/../styles.css');
        $this->assertMatchesRegularExpression(
            '/#page-mod-flexbook-view #wrapper\.iv-pseudo-fullscreen\.fullscreen \{[^}]*position: fixed;[^}]*z-index: 1045;/',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/\.path-mod-flexbook\.kidtheme\.iv-pseudo-fullscreen-lock #interactivevideo-container \{[^}]*clip-path: none;/',
            $css
        );
    }
}

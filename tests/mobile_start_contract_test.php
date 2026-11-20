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
 * Guards the contract the start screen's Resume button depends on.
 *
 * Three defects shipped together in the learner-facing view module, none of which any gate in the
 * pipeline can see: phpcs reads PHP, the mustache lint reads structure, eslint reads syntax, and
 * none of them knows that a button is painted before its handler exists or that Safari on iPhone
 * has no Fullscreen API for a div. Measured on m502 in a 375px viewport, reading jQuery's own
 * handler registry, the button was on screen and inert for 8.6 s, 8.9 s and 11.1 s across three
 * loads, and a tap on it under an iPhone's API surface threw a TypeError that unwound the whole
 * start sequence with nothing visible on screen.
 *
 * This plugin is a fork of an upstream that is re-synced regularly - 1.3.0, 1.3.1 and 1.3.1+ all
 * landed in a single week - and every one of these fixes lives in a file the sync overwrites. Prose
 * in CHANGELOG.md does not survive a merge; this test does, which is the whole reason it exists.
 *
 * Each assertion is written to go red against the exact code that shipped the bug, so a sync that
 * restores upstream's version fails here rather than in a learner's hands.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class mobile_start_contract_test extends \basic_testcase {
    /**
     * The backtick that opens a JavaScript template literal, spelled so phpcs does not see one.
     */
    private const TEMPLATE_QUOTE = "\x60";

    /**
     * Reads one file under the plugin's AMD source tree.
     *
     * @param string $relative Path relative to amd/src.
     * @return string The file contents.
     */
    private function amd_source(string $relative): string {
        $path = __DIR__ . '/../amd/src/' . $relative;
        $this->assertFileExists($path);
        return (string) file_get_contents($path);
    }

    /**
     * Every JavaScript file under amd/src, keyed by its path relative to that directory.
     *
     * @return array Relative path => contents.
     */
    private function amd_sources(): array {
        $root = __DIR__ . '/../amd/src';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        $sources = [];
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'js') {
                $relative = substr($file->getPathname(), strlen($root) + 1);
                $sources[$relative] = (string) file_get_contents($file->getPathname());
            }
        }
        $this->assertNotEmpty($sources, 'No AMD sources found: the scan below would pass vacuously.');
        return $sources;
    }

    /**
     * Splits a dynamic require() call into its top-level arguments.
     *
     * Walks the call from its opening parenthesis, tracking bracket depth and string literals so
     * that commas inside the dependency array, inside a callback body or inside a string are not
     * counted as argument separators.
     *
     * @param string $source The file contents.
     * @param int $callstart Offset of the "require([" occurrence.
     * @return array Top-level argument strings, or an empty array when the call does not close.
     */
    private function require_arguments(string $source, int $callstart): array {
        $open = strpos($source, '(', $callstart);
        if ($open === false) {
            return [];
        }
        $depth = 0;
        $quote = '';
        $args = [];
        $current = '';
        $length = strlen($source);
        for ($i = $open; $i < $length; $i++) {
            $char = $source[$i];
            $previous = $i > 0 ? $source[$i - 1] : '';
            if ($quote !== '') {
                $current .= $char;
                if ($char === $quote && $previous !== '\\') {
                    $quote = '';
                }
                continue;
            }
            if ($char === '"' || $char === "'" || $char === self::TEMPLATE_QUOTE) {
                $quote = $char;
                $current .= $char;
                continue;
            }
            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
                if ($depth === 1) {
                    continue;
                }
            } else if ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
                if ($depth === 0) {
                    $args[] = trim($current);
                    return $args;
                }
            } else if ($char === ',' && $depth === 1) {
                $args[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        return [];
    }

    /**
     * A dynamic require() must carry an errback.
     *
     * Moodle configures requirejs with waitSeconds: 0 (lib/requirejs/moodle-config.js), which
     * disables the load timeout, so a module that never arrives never fails either. A require()
     * whose promise is resolved only from the success callback therefore hangs for ever, and in
     * init() that stopped the function before it bound a single handler - the start button
     * included - with nothing in the console to say so.
     *
     * @return void
     */
    public function test_dynamic_requires_carry_an_errback(): void {
        $checked = 0;
        foreach ($this->amd_sources() as $relative => $source) {
            $offset = 0;
            while (($position = strpos($source, 'require([', $offset)) !== false) {
                $offset = $position + 1;
                $arguments = $this->require_arguments($source, $position);
                if (count($arguments) < 2) {
                    // Not a callback-style require (a bare dependency list or an unparsed call).
                    continue;
                }
                $checked++;
                $this->assertGreaterThanOrEqual(
                    3,
                    count($arguments),
                    "A dynamic require() in amd/src/{$relative} has no errback, so a module that "
                        . 'never loads leaves its promise unsettled and stops init() where it stands.'
                );
            }
        }
        $this->assertGreaterThan(0, $checked, 'No dynamic require() was inspected: the test is vacuous.');
    }

    /**
     * The Fullscreen API is never called without a capability check.
     *
     * Safari on iPhone implements the Fullscreen API on video elements only, so requestFullscreen
     * is undefined on a div and a direct call throws a TypeError synchronously. In the #play
     * handler that exception unwound the start sequence before it opened anything, which is a
     * silent, total failure on one whole platform.
     *
     * @return void
     */
    public function test_fullscreen_is_feature_detected(): void {
        $checked = 0;
        foreach ($this->amd_sources() as $relative => $source) {
            if (!str_contains($source, 'equestFullscreen')) {
                continue;
            }
            $checked++;
            $guarded = preg_match('/!\s*\w+\.requestFullscreen/', $source)
                || preg_match('/\w+\.requestFullscreen\s*$/m', $source)
                || preg_match('/\w+\.requestFullscreen\s*\|\|/', $source);
            $this->assertTrue(
                (bool) $guarded,
                "amd/src/{$relative} uses the Fullscreen API with no capability check: on iPhone "
                    . 'Safari the call throws a TypeError and takes its caller down with it.'
            );
        }
        $this->assertGreaterThan(0, $checked, 'No fullscreen call was inspected: the test is vacuous.');
    }

    /**
     * The start button is disabled until init() has bound its handler.
     *
     * init() reveals the start screen hundreds of lines before it binds the delegated #play
     * handler, and between the two sit awaited barriers that require() every content type's AMD
     * module. Whatever those barriers cost, the button must not be offered while a tap on it would
     * reach no handler at all. The order asserted here is the invariant: disable, barrier, bind,
     * enable.
     *
     * @return void
     */
    public function test_start_button_is_disabled_until_its_handler_is_bound(): void {
        $source = $this->amd_source('view.js');
        $disabled = strpos($source, "\$playbutton.prop('disabled', true)");
        $barrier = strpos($source, 'require([contentType.fbamdmodule]');
        $bound = strpos($source, "on('click', '#play'");
        $enabled = strpos($source, "\$playbutton.prop('disabled', false)");
        $this->assertNotFalse($disabled, 'The start button is never disabled while the page is unwired.');
        $this->assertNotFalse($barrier, 'The content type barrier moved: this test no longer measures anything.');
        $this->assertNotFalse($bound, 'The #play handler binding moved: this test no longer measures anything.');
        $this->assertNotFalse($enabled, 'The start button is never enabled again, so it can never be used.');
        $this->assertLessThan($barrier, $disabled, 'The button is still enabled while the content types load.');
        $this->assertLessThan($enabled, $bound, 'The button is enabled before its handler exists.');
    }

    /**
     * The automatic resume calls the start routine instead of faking a click on the button.
     *
     * A jQuery .trigger('click') carries no user activation, so every gesture-only API inside the
     * handler was guaranteed to fail on that path - it is what printed a fullscreen permission
     * error on every load that carried an aid - and it only worked at all while the button
     * happened to be both bound and enabled at that exact moment.
     *
     * @return void
     */
    public function test_the_automatic_resume_does_not_fake_a_click(): void {
        $source = $this->amd_source('view.js');
        $this->assertStringNotContainsString(
            "\$('#play').trigger(",
            $source,
            'The automatic resume fires a synthetic click on the start button instead of calling '
                . 'the start routine directly.'
        );
        $this->assertStringContainsString(
            'startOrResume(false)',
            $source,
            'Nothing resumes the item automatically any more: the aid branch no longer starts it.'
        );
    }

    /**
     * The start screen focuses a control that is actually there.
     *
     * init() focused #start, which exists in neither branch of the start screen template, so the
     * call had always been a silent no-op on an empty jQuery set and keyboard focus never reached
     * the one control that screen exists to offer. The screen is the cover partial since 1.6.1, so
     * the partials it includes are read with it.
     *
     * @return void
     */
    public function test_start_screen_focuses_an_element_that_exists(): void {
        $source = $this->amd_source('view.js');
        $template = (string) file_get_contents(__DIR__ . '/../templates/canvas/startscreen.mustache');
        // The start screen draws the cover through a partial, so the controls it offers live there.
        $partials = [];
        preg_match_all('/\{\{>\s*mod_flexbook\/([a-z0-9_\/]+)\s*\}\}/i', $template, $partials);
        $this->assertNotEmpty($partials[1], 'The start screen includes no partial: re-read what it renders.');
        foreach ($partials[1] as $partial) {
            $template .= (string) file_get_contents(__DIR__ . '/../templates/' . $partial . '.mustache');
        }
        $matches = [];
        preg_match_all('/\$startscreen\.find\(\'#([a-z0-9_-]+)\'\)/i', $source, $matches);
        $this->assertNotEmpty($matches[1], 'Nothing is looked up inside the start screen: the test is vacuous.');
        foreach (array_unique($matches[1]) as $id) {
            $this->assertStringContainsString(
                'id="' . $id . '"',
                $template,
                "view.js looks up #{$id} inside the start screen, which the template never renders."
            );
        }
    }
}

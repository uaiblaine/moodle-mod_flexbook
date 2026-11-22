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
 * Guards the contract of the reading gate on the player's next-page button.
 *
 * The gate lives in JavaScript, a template and two lang packs, none of which a PHP test executes,
 * and `view.js` is a file the upstream sync overwrites. These checks read the files, so a sync that
 * drops the gate from the navigation, disables the button instead of marking it, or loses the event
 * a page embedding the player listens to fails here. The contract is in docs/reading-gate.md.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class reading_gate_contract_test extends \basic_testcase {
    /**
     * Reads one file of the plugin.
     *
     * @param string $relative Path relative to the plugin root.
     * @return string The file contents.
     */
    private function plugin_file(string $relative): string {
        $path = __DIR__ . '/../' . $relative;
        $this->assertFileExists($path);
        return (string) file_get_contents($path);
    }

    /**
     * The text between two markers, both of which must be present in that order.
     *
     * @param string $source The text.
     * @param string $start The marker that opens the slice.
     * @param string $end The first marker after it that closes the slice.
     * @return string The slice, the opening marker included.
     */
    private function between(string $source, string $start, string $end): string {
        $from = strpos($source, $start);
        $this->assertNotFalse($from, "Marker not found: {$start}");
        $to = strpos($source, $end, $from + strlen($start));
        $this->assertNotFalse($to, "Marker not found after {$start}: {$end}");
        return substr($source, $from, $to - $from);
    }

    /**
     * The next button carries the chevrons and the lock, and is never disabled.
     *
     * A disabled button loses its focus, its tooltip and its click, which is how a held press
     * scrolls the page; the gate marks it with aria-disabled instead.
     */
    public function test_next_button_carries_the_lock_and_is_never_disabled(): void {
        $template = $this->plugin_file('templates/canvas/controls.mustache');
        $this->assertSame(1, preg_match('~<button id="nextanno"([^>]*)>(.*?)</button>~s', $template, $match));
        [, $attributes, $body] = $match;
        $this->assertDoesNotMatchRegularExpression('~(?<![\w-])disabled\b~', $attributes);
        $this->assertStringContainsString('aria-label="{{#str}}nextanno, mod_flexbook{{/str}}"', $attributes);
        $this->assertStringContainsString('bi bi-chevron-right dir-rtl-hide fb-next-chevron', $body);
        $this->assertStringContainsString('bi bi-chevron-left dir-ltr-hide fb-next-chevron', $body);
        $this->assertMatchesRegularExpression('~<i class="bi bi-lock fb-next-lock"[^>]*\bhidden\b~', $body);

        $gate = $this->plugin_file('amd/src/reading_gate.js');
        $this->assertStringContainsString("setAttribute('aria-disabled', 'true')", $gate);
        $this->assertDoesNotMatchRegularExpression("~setAttribute\('disabled'|\.disabled\s*=~", $gate);
    }

    /**
     * The counter reads "Page n/N", the label before the number it qualifies, with the ids kept.
     */
    public function test_counter_is_labelled_as_a_page(): void {
        $template = $this->plugin_file('templates/canvas/controls.mustache');
        $counter = $this->between($template, '<button id="currentanno"', '</button>');
        $label = strpos($counter, '{{#str}}pagecounter, mod_flexbook{{/str}}');
        $this->assertNotFalse($label);
        $this->assertGreaterThan($label, strpos($counter, '<span id="thisanno">'));
        $this->assertStringContainsString('<span id="totalannos">', $counter);
    }

    /**
     * Next consults the gate before it navigates, and previous does not consult it at all.
     */
    public function test_next_annotation_consults_the_gate_and_previous_does_not(): void {
        $view = $this->plugin_file('amd/src/view.js');
        $next = $this->between($view, 'const nextAnnotation = async() => {', 'const prevAnnotation = async() => {');
        $holds = strpos($next, 'ReadingGate.holdsNext()');
        $this->assertNotFalse($holds);
        $this->assertNotFalse(strpos($next, 'ReadingGate.nudge()'));
        // Before the first navigation of the function, so a held press never reaches one.
        $this->assertLessThan(strpos($next, 'navigateTo'), $holds);

        $previous = $this->between($view, 'const prevAnnotation = async() => {', '$controlBar.on(');
        $this->assertStringNotContainsString('ReadingGate.', $previous);
    }

    /**
     * The navigation and the lock read one completion rule, so they cannot disagree.
     */
    public function test_navigation_and_lock_share_the_completion_rule(): void {
        $view = $this->plugin_file('amd/src/view.js');
        $access = $this->between($view, 'const validateAnnotationAccess = async annotation => {', 'const wait = ');
        $this->assertStringContainsString('ReadingGate.completionHolds(state.currentanno, state.direction, rules)', $access);
        $this->assertStringNotContainsString('advanced.locked', $access);

        $gate = $this->plugin_file('amd/src/reading_gate.js');
        $this->assertStringContainsString('export const completionHolds = ', $gate);
        $this->assertStringContainsString("completionHolds(annotation, 'next', options)", $gate);
    }

    /**
     * The gate publishes its state for a page embedding the player, in the source and the build.
     */
    public function test_gate_publishes_the_reading_state(): void {
        $gate = $this->plugin_file('amd/src/reading_gate.js');
        $this->assertStringContainsString("export const EVENT_READINGSTATE = 'flexbook:readingstate';", $gate);
        $this->assertStringContainsString('dispatchEvent(EVENT_READINGSTATE, detail)', $gate);
        foreach (['id', 'index', 'total', 'islast', 'held', 'read'] as $field) {
            $this->assertMatchesRegularExpression("~const detail = \\{[^}]*\\b{$field}:~s", $gate, $field);
        }
        $this->assertStringContainsString('document.body.dataset.fbPageRead', $gate);
        $this->assertStringContainsString('document.body.dataset.fbLastPage', $gate);

        $build = $this->plugin_file('amd/build/reading_gate.min.js');
        $this->assertStringContainsString('flexbook:readingstate', $build);
    }

    /**
     * A PDF.js viewer whose pages have not arrived holds the settle, as a frame still loading.
     *
     * Without it a PDF that takes longer than the settle to load counts as read while the viewer
     * is still empty, and the pages that arrive later are never held.
     */
    public function test_empty_pdf_viewer_is_a_frame_still_loading(): void {
        $gate = $this->plugin_file('amd/src/reading_gate.js');

        $probe = $this->between($gate, 'const emptyPdfViewer = (doc) => {', '};');
        $this->assertStringContainsString("doc.querySelector('#viewerContainer #viewer')", $probe);
        $this->assertStringContainsString("!viewer.querySelector('.page')", $probe);

        $watch = $this->between($gate, 'const watchFrames = (container, depth) => {', "listen(view, 'scroll'");
        $pending = $this->between($watch, 'const pdfpages = emptyPdfViewer(doc);', 'return;');
        $this->assertStringContainsString('gate.pendingFrames.add(iframe);', $pending);
        $this->assertStringContainsString('rewatch();', $pending);
        $this->assertStringContainsString('gate.cleanups.push(() => observer.disconnect());', $pending);
    }

    /**
     * Every string the gate and the counter use exists in English and in Brazilian Portuguese.
     */
    public function test_lang_strings_exist_in_both_packs(): void {
        $keys = ['nextheldcompletion', 'nextheldreading', 'pagecounter', 'readinggatetoast'];
        foreach (['en', 'pt_br'] as $lang) {
            $path = __DIR__ . "/../lang/{$lang}/flexbook.php";
            $this->assertFileExists($path);
            $strings = (static function (string $file): array {
                $string = [];
                include($file);
                return $string;
            })($path);
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $strings, "{$lang}: {$key}");
                $this->assertNotSame('', trim($strings[$key]), "{$lang}: {$key}");
            }
        }
    }
}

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

/**
 * Tests the poster image reaching three attribute sinks as the URL it is.
 *
 * The value was interpolated with a triple stash into two CSS contexts and one data attribute, the
 * same shape fixed in mod_interactivevideo, which this plugin is a fork of and is meant to stay in
 * step with. Nothing in the pipeline reads an interpolation out of a Mustache file for its HTML
 * context, so the defect shipped on a fully green matrix on both sides.
 *
 * The two halves are not interchangeable and both are asserted here. Escaping at the sink is not
 * sufficient on its own, because a style attribute is a CSS context and the HTML parser decodes the
 * entity before the CSS parser sees the value; the server-side PARAM_URL in view.php is what closes
 * that. Escaping is not redundant either, since it is what holds the plain data attribute.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class output_escaping_test extends \advanced_testcase {
    /**
     * A payload that closes the single-quoted CSS url() both style attributes use.
     */
    private const CSS_BREAKOUT = "https://example.com/p.png') ; background:url('//evil/x";

    /**
     * A payload that closes the double-quoted data attribute on the start screen.
     */
    private const ATTRIBUTE_BREAKOUT = 'https://example.com/p.png" onmouseover="alert(1)';

    /**
     * The start screen escapes the poster image into both of the attributes it carries.
     *
     * @return void
     */
    public function test_the_start_screen_escapes_the_poster_image(): void {
        global $OUTPUT;

        $this->resetAfterTest();
        $this->setAdminUser();

        $css = $OUTPUT->render_from_template('mod_flexbook/canvas/startscreen', [
            'displayasstartscreen' => false,
            'posterimage' => self::CSS_BREAKOUT,
            'title' => 'Book',
        ]);
        $this->assertStringNotContainsString("p.png') ", $css);
        $this->assertStringContainsString('p.png&#039;)', $css);

        $attribute = $OUTPUT->render_from_template('mod_flexbook/canvas/startscreen', [
            'displayasstartscreen' => false,
            'posterimage' => self::ATTRIBUTE_BREAKOUT,
            'title' => 'Book',
        ]);
        $this->assertStringNotContainsString('p.png" onmouseover', $attribute);
        $this->assertStringNotContainsString('onmouseover="alert(1)"', $attribute);

        /* The control. Without it the assertions above also pass on a template that stopped
           rendering the poster at all, which is the same observation as a template that escapes it. */
        $legitimate = $OUTPUT->render_from_template('mod_flexbook/canvas/startscreen', [
            'displayasstartscreen' => false,
            'posterimage' => 'https://example.com/p.png?a=1&b=2',
            'title' => 'Book',
        ]);
        $this->assertStringContainsString("url('https://example.com/p.png?a=1&amp;b=2')", $legitimate);
        $this->assertStringContainsString('data-poster="https://example.com/p.png?a=1&amp;b=2"', $legitimate);
    }

    /**
     * The chapter panel escapes the same value into its own background image.
     *
     * This is the third sink and it has no counterpart in mod_interactivevideo, so porting that
     * plugin's fix file for file would have left it open. It is fed from the same key of the same
     * array as the start screen, which is why one normalisation in view.php covers all three.
     *
     * @return void
     */
    public function test_the_chapter_panel_escapes_the_poster_image(): void {
        global $OUTPUT;

        $this->resetAfterTest();
        $this->setAdminUser();

        $rendered = $OUTPUT->render_from_template('mod_flexbook/canvas/chapterpanel', [
            'posterimage' => self::CSS_BREAKOUT,
            'title' => 'Book',
        ]);
        $this->assertStringNotContainsString("p.png') ", $rendered);
        $this->assertStringContainsString('p.png&#039;)', $rendered);

        $legitimate = $OUTPUT->render_from_template('mod_flexbook/canvas/chapterpanel', [
            'posterimage' => 'https://example.com/p.png?a=1&b=2',
            'title' => 'Book',
        ]);
        $this->assertStringContainsString("url('https://example.com/p.png?a=1&amp;b=2')", $legitimate);
    }

    /**
     * view.php normalises the poster image to a URL before any of the three sinks sees it.
     *
     * A source check rather than a render, because view.php is a page script and cannot be invoked
     * from a unit test. It is the half that actually closes the two CSS contexts, so without this
     * assertion the escaping tests above stay green against a tree where it has been removed.
     *
     * @return void
     */
    public function test_view_normalises_the_poster_image_to_a_url(): void {
        global $CFG;

        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $this->assertNotFalse($view);

        $this->assertStringContainsString(
            "clean_param(\$cm->customdata['posterimage'], PARAM_URL)",
            $view,
            'view.php must normalise the poster image to a URL before the templates see it'
        );
    }

    /**
     * PARAM_URL empties the payloads the sinks are shaped around, and keeps a real URL whole.
     *
     * The guard is only worth having if it refuses these, and only safe to add if it refuses nothing
     * else. Measured rather than assumed, because a PARAM_URL that rejected a legitimate value would
     * blank the poster on working sites, which is a louder failure than the one being fixed.
     *
     * @return void
     */
    public function test_param_url_refuses_the_payloads_and_keeps_a_real_url(): void {
        $this->assertSame('', clean_param(self::CSS_BREAKOUT, PARAM_URL));
        $this->assertSame('', clean_param(self::ATTRIBUTE_BREAKOUT, PARAM_URL));
        $this->assertSame('', clean_param('javascript:alert(1)', PARAM_URL));

        $legitimate = 'https://example.com/p.png?a=1&b=2';
        $this->assertSame($legitimate, clean_param($legitimate, PARAM_URL));
    }

    /**
     * A real poster survives the normalisation byte for byte, awkward filename and all.
     *
     * This is the regression the guard could plausibly cause, so it walks the actual path: a file in
     * the posterimage area, the URL flexbook_get_coursemodule_info() builds from it, and the
     * clean_param() view.php then applies. The filename carries a space and a non-ASCII character
     * because both are ordinary here and both percent-encode, and a PARAM_URL that rejected either
     * would silently remove the poster from every activity using one.
     *
     * @return void
     */
    public function test_a_real_poster_url_survives_the_normalisation_unchanged(): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/flexbook/lib.php');

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);
        $cm = get_coursemodule_from_id('flexbook', $instance->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        get_file_storage()->create_file_from_string(
            [
                'contextid' => $context->id,
                'component' => 'mod_flexbook',
                'filearea' => 'posterimage',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => 'lição da capa.png',
            ],
            'not really a png'
        );

        $info = flexbook_get_coursemodule_info($cm);

        /* The precondition, asserted rather than assumed: the file really did reach the area the URL
           is built from. Without it a tree that stopped producing a poster at all reaches the
           comparison below with no value, which is a PHP error rather than a readable failure. */
        $this->assertArrayHasKey('posterimage', $info->customdata);
        $url = $info->customdata['posterimage'];
        $this->assertStringContainsString('li%C3%A7%C3%A3o%20da%20capa.png', $url);

        $this->assertSame($url, clean_param($url, PARAM_URL));
    }
}

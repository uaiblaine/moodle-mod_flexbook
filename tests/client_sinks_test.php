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

use mod_flexbook\tests\fixtures\flexbook_fixture;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * Names and fields people write reach the page as text.
 *
 * There is no JavaScript runner here, so what amd/src does with them is read in the source, one sink at a time; the
 * escaping itself is mod_interactivevideo's sink_text.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\util::get_report_data_by_group
 */
final class client_sinks_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Part of a source file of this plugin.
     *
     * @param string $path The path relative to the plugin root.
     * @param string $from Where the part starts.
     * @param string $to Where it ends.
     * @return string
     */
    private function part(string $path, string $from, string $to): string {
        $source = file_get_contents(dirname(__DIR__) . '/' . $path);
        $start = strpos($source, $from);
        $this->assertNotFalse($start, "$path: $from");
        $end = strpos($source, $to, $start);
        $this->assertNotFalse($end, "$path: $to");
        return substr($source, $start, $end - $start);
    }

    /**
     * A learner's field is escaped in the cell and in the text DataTables searches, which it parses as HTML.
     *
     * The control is what stays as it was: the value a sort compares, and a custom field's server-rendered HTML.
     *
     * @return void
     */
    public function test_identity_columns_are_text(): void {
        $block = $this->part('amd/src/report.js', '$identitycolumn.each(function() {', 'columns = columns.concat([');
        $this->assertMatchesRegularExpression(
            "/const cellText = \(data, type\) => \(\['display', 'filter'\]\.includes\(type\) \? escapeHtml\(data\) : data\);/",
            $block
        );
        $this->assertDoesNotMatchRegularExpression('/return (data|field\.value);/', $block);
        $this->assertDoesNotMatchRegularExpression('/: data;/', $block);
        $this->assertStringContainsString('? field.formatted :', $block, 'control: the HTML the server rendered');
    }

    /**
     * The learner's name, the interaction's title and the server's message are escaped before a dialogue or a toast.
     *
     * @return void
     */
    public function test_names_are_escaped_for_dialogues_and_toasts(): void {
        $block = $this->part('amd/src/report.js', "'td.data-cell .delete-cell'", 'initonreport.forEach(');
        $this->assertStringContainsString('let userfullname = escapeHtml(rowData.fullname);', $block);
        $this->assertMatchesRegularExpression('/let title = escapeHtml\([^;]*\.text\(\)\);/', $block);
        $this->assertStringContainsString('addToast(escapeHtml(resData.error)', $block);
        $this->assertSame(3, substr_count($block, 'user: userfullname'), 'control: where the name goes');

        $block = $this->part('amd/src/report.js', 'const openInteractionReport = ', 'modal.show();');
        $this->assertStringContainsString('let title = escapeHtml(plainText(theAnnotation.formattedtitle));', $block);
        $this->assertStringContainsString('>${title}<', $block, 'control: where the title goes');
    }

    /**
     * A row of the client-side report carries the fields of the learner's picture, never markup with the name in it.
     *
     * Core draws a picture with the name unescaped; mod_interactivevideo/report_picture draws it escaped from these
     * fields, and leaves a row alone that already has its markup. The control is the learner with a plain name.
     *
     * @return void
     */
    public function test_a_row_carries_no_markup_with_the_name(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $generator = $this->getDataGenerator();
        $course = get_course($flexbook->courseid);
        $plain = $generator->create_and_enrol($course, 'student', ['firstname' => 'Dora', 'lastname' => 'Dias']);
        $markup = $generator->create_and_enrol($course, 'student', ['firstname' => 'Eve', 'lastname' => 'Ek']);
        // An account another system wrote, past the cleaning of core's own forms.
        $DB->set_field('user', 'firstname', '<img src=x onerror=alert(1)>', ['id' => $markup->id]);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));

        $rows = util::get_report_data_by_group($flexbook->cmid, 0, $flexbook->contextid);
        $this->assertSame('Dora Dias', $rows[$plain->id]->fullname, 'control');
        $this->assertSame('DD', $rows[$plain->id]->initials, 'control');
        $this->assertSame('<img src=x onerror=alert(1)> Ek', $rows[$markup->id]->fullname, 'the name itself is plain text');
        foreach ($rows as $row) {
            $this->assertObjectNotHasProperty('pictureonly', $row);
            $this->assertObjectNotHasProperty('picture', $row);
        }
    }

    /**
     * The pages that print JSON into a textarea, found in the plugin's own entry scripts.
     *
     * @return array
     */
    public static function pages_with_json(): array {
        $pages = [];
        foreach (glob(dirname(__DIR__) . '/*.php') as $file) {
            if (preg_match("/'content' => json_encode\(/", file_get_contents($file))) {
                $pages[basename($file)] = [$file];
            }
        }
        return $pages;
    }

    /**
     * JSON printed into a textarea keeps its entities, which the browser would decode into markup or a broken string.
     *
     * The control is the same title read back from both spellings, the way the browser reads the textarea.
     *
     * @dataProvider pages_with_json
     * @param string $file The page.
     * @return void
     */
    public function test_json_in_a_textarea_keeps_its_entities(string $file): void {
        $this->assertArrayHasKey('report.php', self::pages_with_json(), 'control: the search finds the pages');
        $source = file_get_contents($file);
        $this->assertSame(1, preg_match('/\$jsonflags = ([A-Z_| ]+);/', $source, $matches));
        $flags = array_reduce(explode(' | ', $matches[1]), fn(int $all, string $name) => $all | constant($name), 0);
        $title = '&lt;img src=x onerror=alert(1)&gt; &quot;A&quot;';
        $read = fn(string $json) => json_decode(html_entity_decode($json, ENT_QUOTES | ENT_HTML5));
        $this->assertSame([$title], $read(json_encode([$title], $flags)));
        $this->assertNotSame([$title], $read(json_encode([$title])), 'control: without the flags');

        preg_match_all("/'content' => json_encode\((.*)\)\]/", $source, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $arguments) {
            $this->assertStringEndsWith(', $jsonflags', $arguments);
        }
    }
}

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
 * Pins the closed client-side HTML sinks of the report and the player's tooltips.
 *
 * There is no JavaScript harness here, so each method reads the AMD sources and looks for the one
 * construct that put a learner's own text into markup. Each pattern is scoped to its sink, so the
 * rest of a file can change freely.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class client_sinks_test extends \advanced_testcase {
    /**
     * Read a source file of the plugin.
     *
     * @param string $path Path relative to the plugin root.
     * @return string The file contents.
     */
    private function source(string $path): string {
        $file = dirname(__DIR__) . '/' . $path;
        $this->assertFileExists($file);
        return file_get_contents($file);
    }

    /**
     * The identity columns render a user field as text; only a custom field's server HTML stays HTML.
     *
     * Change that must make it fail: return `data` unescaped from the identity column's renderer.
     *
     * @return void
     */
    public function test_identity_columns_render_text(): void {
        $source = $this->source('amd/src/report.js');
        $start = strpos($source, "\$identitycolumn.each(function() {");
        $end = strpos($source, 'columns = columns.concat([', (int) $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $block = substr($source, $start, $end - $start);
        $this->assertDoesNotMatchRegularExpression('/return data;/', $block);
        $this->assertSame(2, substr_count($block, 'return plainText(data, type);'));
        $this->assertStringContainsString(
            "type === 'display' ? \$.fn.dataTable.render.text().display(data) : data",
            $block
        );
    }

    /**
     * The learner's name and the column header are escaped before the confirmation and the toast.
     *
     * Change that must make it fail: pass the row's fullname or the header text to the language string
     * unescaped again.
     *
     * @return void
     */
    public function test_names_are_escaped_for_dialogues(): void {
        $report = $this->source('amd/src/report.js');
        $this->assertMatchesRegularExpression('/let userfullname = escapeText\(rowData\.fullname\);/', $report);
        $this->assertMatchesRegularExpression(
            "/let title = escapeText\(\\\$this\.closest\('table'\)\.find\('th'\)\.eq\(cellIndex\)\.text\(\)\);/",
            $report
        );
    }

    /**
     * The navigation tooltip escapes ampersands first, so the entities it adds are not escaped again.
     *
     * Change that must make it fail: move `.replace(/&/g, '&amp;')` back to the end of the chain.
     *
     * @return void
     */
    public function test_tooltip_titles_escape_ampersands_first(): void {
        $source = $this->source('amd/src/type/base.js');
        preg_match_all('/title = title\.replace\(\/(.)\/g/', $source, $matches);
        $this->assertSame(['&'], $matches[1]);
        $this->assertDoesNotMatchRegularExpression("/\.replace\(\/&\/g, '&amp;'\);/", $source);
    }

    /**
     * A completion detail with no text summary is given an empty one before anything reads it as text.
     *
     * DataTables renders every cell of the interaction columns, so one such detail kept the whole table from loading.
     *
     * Change that must make it fail: remove the guard, or move it below the Bootstrap conversion.
     *
     * @return void
     */
    public function test_a_detail_without_a_summary_does_not_stop_the_report(): void {
        $source = $this->source('amd/src/report.js');
        $guard = strpos($source, "if (typeof details.reportView !== 'string') {\n                        details.reportView = '';");
        $this->assertNotFalse($guard);
        foreach (['details.reportView.replace(', 'module.renderReportView('] as $use) {
            $first = strpos($source, $use);
            $this->assertNotFalse($first, $use);
            $this->assertLessThan($first, $guard, $use);
        }
    }

    /**
     * A refused deletion of the learner's own progress is shown to them, not only logged.
     *
     * @return void
     */
    public function test_a_refused_deletion_is_shown(): void {
        $source = $this->source('amd/src/view.js');
        $start = strpos($source, "methodname: 'mod_flexbook_delete_progress'");
        $this->assertNotFalse($start);
        $end = strpos($source, "getStrings([", $start);
        $this->assertStringContainsString('.catch(Notification.exception);', substr($source, $start, $end - $start));
    }
}

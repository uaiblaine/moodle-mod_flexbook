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
 * The report cleans what every content type draws into it.
 *
 * A report cell is built by the interaction's content type from a summary the learner's browser
 * stored, and several content types outside this plugin interpolate it raw. The cleaning is
 * mod_interactivevideo's sanitiseReportHtml(); what this plugin owns is calling it on every cell and
 * escaping its own fallbacks. There is no JavaScript runner here, so the wiring is checked in the
 * source and in the bundle Moodle serves.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class report_sanitiser_test extends \basic_testcase {
    /**
     * Read a file of this plugin.
     *
     * @param string $relative Path relative to the plugin root.
     * @return string
     */
    private function read(string $relative): string {
        $source = file_get_contents(__DIR__ . '/../' . $relative);
        $this->assertNotFalse($source, "Could not read {$relative}");
        return $source;
    }

    /**
     * The cell renderer returns only sanitised markup, whichever branch built it.
     *
     * @return void
     */
    public function test_the_report_sanitises_every_cell(): void {
        $report = $this->read('amd/src/report.js');

        $this->assertStringContainsString(
            "import {sanitiseReportHtml} from 'mod_interactivevideo/report_view';",
            $report
        );
        $this->assertSame(1, substr_count($report, '.renderReportView('), 'one call site, the one checked below');
        $call = strpos($report, 'module.renderReportView(');
        $sanitised = strpos($report, 'return sanitiseReportHtml(res);', (int) $call);
        $this->assertNotFalse($sanitised, 'the cell must be returned through sanitiseReportHtml()');
        $between = substr($report, (int) $call, $sanitised - (int) $call);
        $this->assertStringNotContainsString('return res', $between);
        /* The fallback sanitises rather than escapes, as mod_interactivevideo does: a content type may store a
           span of markup, which escaping showed as text. */
        $this->assertStringContainsString('${sanitiseReportHtml(reportView)}', $between, 'the fallback sanitises the summary');
        $this->assertStringNotContainsString('${escapeHtml(reportView)}', $between);
        $this->assertStringNotContainsString('>${reportView}<', $report);

        $this->assertStringContainsString('mod_interactivevideo/report_view', $this->read('amd/build/report.min.js'));
        $this->assertStringContainsString('sanitiseReportHtml', $this->read('amd/build/report.min.js'));
    }

    /**
     * The base renderer sanitises the stored summary and escapes the segments of the ## format.
     *
     * @return void
     */
    public function test_the_base_renderer_sanitises_the_summary(): void {
        $base = $this->read('amd/src/type/base.js');
        $start = strpos($base, '    renderReportView(annotation, details, data) {');
        $this->assertNotFalse($start);
        $body = substr($base, $start, strpos($base, "\n    }\n", $start) - $start);

        $this->assertStringContainsString(
            "import {escapeHtml, sanitiseReportHtml} from 'mod_interactivevideo/report_view';",
            $base
        );
        $this->assertStringContainsString('${sanitiseReportHtml(details.reportView)}', $body);
        $this->assertStringNotContainsString('${escapeHtml(details.reportView)}', $body);
        foreach ([0, 1, 2] as $segment) {
            $this->assertStringContainsString("\${escapeHtml(rdata[{$segment}]?.trim())}", $body);
        }
        $this->assertStringNotContainsString('${details.reportView}', $body);
        $this->assertStringContainsString('mod_interactivevideo/report_view', $this->read('amd/build/type/base.min.js'));
    }

    /**
     * The delete action and its cell use the plugin classes mod_interactivevideo places, not position-absolute.
     *
     * @return void
     */
    public function test_cell_action_uses_the_plugin_class(): void {
        $sources = ['amd/src/report.js', 'amd/src/type/base.js', 'amd/build/report.min.js', 'amd/build/type/base.min.js'];
        foreach ($sources as $file) {
            $code = $this->read($file);
            $this->assertStringContainsString('iv-report-cell-action delete-cell', $code, $file);
            $this->assertDoesNotMatchRegularExpression('/position-absolute[^"\x60]*delete-cell/', $code, $file);
        }
        foreach (['amd/src/report.js', 'amd/src/type/base.js'] as $file) {
            $this->assertMatchesRegularExpression(
                '/<a href="#" role="button"[^>]*aria-label="\$\{label\}"/s',
                $this->read($file),
                $file
            );
        }
        $this->assertStringContainsString('data-cell iv-report-cell"', $this->read('amd/src/report.js'));
        $this->assertStringContainsString('iv-report-cell', $this->read('amd/build/report.min.js'));
    }
}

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

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');

/**
 * Which file areas are sent as an attachment rather than rendered by the browser.
 *
 * PHPUnit runs the CLI, where header() output cannot be read back, so the disposition decision is a function of its
 * own that is tested for every served area, and a source check pins that flexbook_pluginfile() passes its result to
 * send_stored_file().
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_pluginfile')]
#[CoversFunction('flexbook_pluginfile_forcedownload')]
final class pluginfile_disposition_test extends \advanced_testcase {
    /**
     * Every served area, with whether it is sent as an attachment.
     *
     * @return array
     */
    public static function areas(): array {
        return [
            'attachments' => ['attachments', true],
            'text1' => ['text1', true],
            'text2' => ['text2', true],
            'text3' => ['text3', true],
            'public' => ['public', true],
            'content is framed on purpose' => ['content', false],
            'itext1' => ['itext1', false],
            'itext2' => ['itext2', false],
            'itext3' => ['itext3', false],
            'asset' => ['asset', false],
            'endscreentext' => ['endscreentext', false],
            'posterimage' => ['posterimage', false],
        ];
    }

    /**
     * A learner's areas and the public area are attachments; authored content stays inline.
     *
     * @param string $filearea The area.
     * @param bool $expected Whether it is sent as an attachment.
     * @return void
     */
    #[DataProvider('areas')]
    public function test_the_disposition_of_an_area(string $filearea, bool $expected): void {
        $this->assertSame($expected, flexbook_pluginfile_forcedownload($filearea), $filearea);
    }

    /**
     * A served area added later must be given a disposition here on the day it is added.
     *
     * @return void
     */
    public function test_every_served_area_has_a_decided_disposition(): void {
        $decided = array_column(self::areas(), 0);
        $served = array_keys(flexbook_servable_fileareas());
        sort($decided);
        sort($served);
        $this->assertSame($served, $decided);
    }

    /**
     * An area that is not served is not forced: the decision is for served areas only.
     *
     * @return void
     */
    public function test_an_unknown_area_is_not_forced(): void {
        $this->assertFalse(flexbook_pluginfile_forcedownload('unpacked'));
    }

    /**
     * The learner-owned areas of the deletion list and of the served list are the same set, and all are forced.
     *
     * @return void
     */
    public function test_the_learner_owned_areas_match_the_deletion_list_and_are_forced(): void {
        $logareas = array_keys(array_filter(
            flexbook_servable_fileareas(),
            static fn(string $kind): bool => $kind === 'log'
        ));
        $deleted = (new \ReflectionClassConstant(\mod_flexbook\util::class, 'LOG_FILEAREAS'))->getValue();
        sort($logareas);
        sort($deleted);
        $this->assertSame($deleted, $logareas);
        foreach ($logareas as $area) {
            $this->assertTrue(flexbook_pluginfile_forcedownload($area), $area);
        }
    }

    /**
     * Flexbook_pluginfile() hands the decision to send_stored_file(); the CLI cannot read the header back.
     *
     * @return void
     */
    public function test_pluginfile_passes_the_decision_to_the_sender(): void {
        $function = new \ReflectionFunction('flexbook_pluginfile');
        $lines = file($function->getFileName());
        $source = implode('', array_slice(
            $lines,
            $function->getStartLine() - 1,
            $function->getEndLine() - $function->getStartLine() + 1
        ));

        $this->assertStringContainsString(
            '$forcedownload = $forcedownload || flexbook_pluginfile_forcedownload($filearea);',
            $source
        );
        $this->assertMatchesRegularExpression(
            '~\$forcedownload = [^\n]+\n\s+send_stored_file\(\$file, 0, 0, \$forcedownload,~',
            $source
        );
    }
}

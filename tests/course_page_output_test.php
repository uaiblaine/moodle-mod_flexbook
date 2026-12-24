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
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * What the module gives core's own pages: the icon on the course page and the learner's complete report.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_cm_info_dynamic')]
#[CoversFunction('flexbook_user_complete')]
final class course_page_output_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * The address of the icon carries the theme's revision, without which core sends it uncached.
     *
     * @return void
     */
    public function test_the_icon_can_be_cached(): void {
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook(['type' => 'richtext']);

        $icon = get_fast_modinfo($flexbook->courseid)->get_cm($flexbook->cmid)->get_icon_url();

        $this->assertSame('ivplugin_richtext', $icon->get_param('component'), 'the control: the type\'s own icon');
        $this->assertEquals(theme_get_revision(), $icon->get_param('rev'));
    }

    /**
     * The title of the last page viewed is escaped once.
     *
     * @return void
     */
    public function test_the_complete_report_escapes_a_title_once(): void {
        global $DB;
        $this->resetAfterTest();
        $flexbook = $this->create_flexbook();
        $item = $this->create_item($flexbook, ['title' => 'Q&A <script>alert(1)</script>']);
        $learner = $this->getDataGenerator()->create_user();
        $progress = util::get_or_create_progress($flexbook->cmid, $learner->id, $flexbook->courseid);
        $DB->set_field('flexbook_completion', 'lastviewed', $item->id, ['id' => $progress->id]);

        ob_start();
        flexbook_user_complete(
            get_course($flexbook->courseid),
            $learner,
            get_coursemodule_from_id('flexbook', $flexbook->cmid),
            $flexbook
        );
        $output = ob_get_clean();

        $this->assertStringContainsString('<td>Q&amp;A alert(1)</td>', $output);
    }
}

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
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');

/**
 * A theme named in the URL is forced only as core would allow one, as the activity's own, or as boost.
 *
 * boost is always installed and is honoured on its own account (format_mtube's "Force Boost theme" option
 * sends it), so the other cases use fbtestother, a theme mocked into the plugin list, because core 5.3
 * ships no second theme. Mocking a plugin needs an isolated process, hence the class attribute.
 * nosuchtheme is the theme that is not installed.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('flexbook_url_theme')]
#[RunTestsInSeparateProcesses]
final class url_theme_test extends \advanced_testcase {
    /** @var string An installed theme other than boost, mocked for these tests. */
    private const OTHER = 'fbtestother';

    /**
     * Reset, and install the mocked theme.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->add_mocked_plugin('theme', self::OTHER, __DIR__ . '/fixtures');
        $this->assertArrayHasKey(self::OTHER, \core_component::get_plugin_list('theme'), 'the mocked theme is installed');
    }

    /**
     * With the site setting on, any installed theme is honoured.
     *
     * @return void
     */
    public function test_an_installed_theme_is_honoured_when_the_site_allows_one_in_the_url(): void {
        set_config('allowthemechangeonurl', 1);

        $this->assertSame(self::OTHER, flexbook_url_theme(self::OTHER, ''));
        $this->assertSame(self::OTHER, flexbook_url_theme(self::OTHER, 'boost'));
    }

    /**
     * With the site setting off, the theme the activity itself forces is still honoured.
     *
     * @return void
     */
    public function test_the_activitys_own_theme_is_honoured_without_the_site_setting(): void {
        set_config('allowthemechangeonurl', 0);

        $this->assertSame(self::OTHER, flexbook_url_theme(self::OTHER, self::OTHER));
    }

    /**
     * With the site setting off, boost is still honoured, whatever the activity forces.
     *
     * @return void
     */
    public function test_boost_is_honoured_without_the_site_setting(): void {
        set_config('allowthemechangeonurl', 0);

        $this->assertSame('boost', flexbook_url_theme('boost', ''));
        $this->assertSame('boost', flexbook_url_theme('boost', self::OTHER));
    }

    /**
     * With the site setting off, any other installed theme is ignored.
     *
     * Control: the same request is honoured once the setting is on.
     *
     * @return void
     */
    public function test_another_theme_is_ignored_without_the_site_setting(): void {
        set_config('allowthemechangeonurl', 0);

        $this->assertNull(flexbook_url_theme(self::OTHER, ''));
        $this->assertNull(flexbook_url_theme(self::OTHER, 'boost'));

        set_config('allowthemechangeonurl', 1);
        $this->assertSame(self::OTHER, flexbook_url_theme(self::OTHER, ''), 'control: the setting allows it');
    }

    /**
     * A theme that is not installed is ignored, even with the setting on or as the activity's own.
     *
     * @return void
     */
    public function test_a_theme_that_is_not_installed_is_ignored(): void {
        set_config('allowthemechangeonurl', 1);
        $this->assertNull(flexbook_url_theme('nosuchtheme', ''));
        $this->assertNull(flexbook_url_theme('../boost', ''));
        $this->assertNull(flexbook_url_theme('classic', ''));

        set_config('allowthemechangeonurl', 0);
        $this->assertNull(flexbook_url_theme('nosuchtheme', 'nosuchtheme'));
    }

    /**
     * No parameter, or an empty one, asks for nothing.
     *
     * @return void
     */
    public function test_an_absent_parameter_asks_for_nothing(): void {
        set_config('allowthemechangeonurl', 1);

        $this->assertNull(flexbook_url_theme(null, 'boost'));
        $this->assertNull(flexbook_url_theme('', 'boost'));
    }

    /**
     * view.php and embed.php force a theme from the URL only through flexbook_url_theme().
     *
     * Each page's read of the parameter is bounded on both sides: the parameter is read once, then
     * resolved, then forced.
     *
     * @return void
     */
    public function test_both_pages_resolve_the_url_theme_before_forcing_it(): void {
        global $CFG;

        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $this->assertSame(1, preg_match_all('/optional_param\(\'forcetheme\'/', $view));
        $resolved = strpos(
            $view,
            '$ft = flexbook_url_theme(optional_param(\'forcetheme\', null, PARAM_TEXT), $activitytheme) ?? $activitytheme;'
        );
        $this->assertNotFalse($resolved, 'view.php must resolve forcetheme through flexbook_url_theme()');
        $forced = strpos($view, '$PAGE->force_theme($ft);');
        $this->assertNotFalse($forced);
        $this->assertGreaterThan($resolved, $forced);
        $this->assertSame(1, substr_count($view, '->force_theme('), 'view.php forces a theme in one place');

        $embed = file_get_contents($CFG->dirroot . '/mod/flexbook/embed.php');
        $this->assertSame(1, preg_match_all('/optional_param\(\'forcetheme\'/', $embed));
        $read = strpos($embed, '$forcetheme = optional_param(\'forcetheme\', null, PARAM_TEXT);');
        $resolved = strpos($embed, '$forcetheme = flexbook_url_theme($forcetheme, $activitytheme);');
        $applied = strpos($embed, 'flexbook_apply_embed_page_display($embedoptions, $forcetheme);');
        $this->assertNotFalse($read);
        $this->assertNotFalse($resolved, 'embed.php must resolve forcetheme through flexbook_url_theme()');
        $this->assertNotFalse($applied);
        $this->assertGreaterThan($read, $resolved);
        $this->assertGreaterThan($resolved, $applied);
        $this->assertSame(0, substr_count($embed, '->force_theme('), 'embed.php forces a theme only through lib.php');
    }
}

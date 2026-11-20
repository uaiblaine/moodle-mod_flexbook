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

use mod_flexbook\local\installed_contenttypes;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for how the enabled content types are resolved.
 *
 * The setting `mod_flexbook/enablecontenttypes` used to be read and exploded by seven callers, of
 * which only settings.php fell back to the installed list. An unset setting therefore meant
 * "everything" on the settings page and "nothing" everywhere else, so on a site older than the
 * setting no interaction could resolve a handler and embed.php threw invalidinteractiontype. These
 * tests pin the single reading down.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\local\installed_contenttypes::class)]
final class contenttypes_test extends \advanced_testcase {
    /**
     * An unset setting means every installed type, not none of them.
     *
     * @return void
     */
    public function test_unset_setting_falls_back_to_everything_installed(): void {
        $this->resetAfterTest();
        unset_config('enablecontenttypes', 'mod_flexbook');

        $enabled = installed_contenttypes::get_enabled();

        /*
         * The control. "No types enabled" and "no types installed" produce the same empty array, so
         * without this the assertion below would pass on a site with nothing to enable -- which is
         * exactly the shape of the bug being fixed.
         */
        $this->assertNotEmpty(
            installed_contenttypes::get_default_enabled(),
            'No content types are installed at all, so this test cannot prove anything.'
        );
        $this->assertNotEmpty($enabled);
        $this->assertSame(
            explode(',', installed_contenttypes::get_default_enabled()),
            $enabled
        );
    }

    /**
     * A configured setting is honoured exactly, and the fallback stays out of it.
     *
     * @return void
     */
    public function test_a_configured_setting_is_used_verbatim(): void {
        $this->resetAfterTest();
        set_config('enablecontenttypes', 'ivplugin_richtext', 'mod_flexbook');

        $enabled = installed_contenttypes::get_enabled();

        $this->assertSame(['ivplugin_richtext'], $enabled);
        // The control for the test above: with a value set, the full list must not appear.
        $this->assertNotSame(
            explode(',', installed_contenttypes::get_default_enabled()),
            $enabled
        );
    }

    /**
     * An empty string reads the same as unset, which is what the settings page already showed.
     *
     * @return void
     */
    public function test_an_empty_setting_reads_as_unset(): void {
        $this->resetAfterTest();
        set_config('enablecontenttypes', '', 'mod_flexbook');

        $this->assertSame(
            explode(',', installed_contenttypes::get_default_enabled()),
            installed_contenttypes::get_enabled()
        );
    }

    /**
     * Stray whitespace and empty entries do not become phantom component names.
     *
     * @return void
     */
    public function test_the_list_is_trimmed_and_compacted(): void {
        $this->resetAfterTest();
        set_config('enablecontenttypes', ' ivplugin_richtext , ,ivplugin_iframe,', 'mod_flexbook');

        $this->assertSame(
            ['ivplugin_richtext', 'ivplugin_iframe'],
            installed_contenttypes::get_enabled()
        );
    }

    /**
     * The defect itself: a site with no setting can still resolve interaction handlers.
     *
     * @return void
     */
    /**
     * Listing the installed types makes no network request, whatever the state of the catalog cache.
     *
     * This list is built on every admin page. The paid flag used to come from
     * mod_interactivevideo's remote catalog, fetched on a cold cache once per row, which on a server
     * without internet access froze every admin page for one connect timeout per installed type.
     * Every outbound URL is refused at Moodle's curl security helper here, which reports each
     * attempt through debugging(), so a request would be counted rather than waited for.
     *
     * @return void
     */
    public function test_the_installed_list_makes_no_network_request(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->curlsecurityallowedport = '9';
        \cache::make('mod_interactivevideo', 'iv_plugins_catalog')->purge();

        $rows = installed_contenttypes::get_all();

        $this->assertNotEmpty($rows, 'the control: something must have been listed');
        $this->assertDebuggingNotCalled('the installed list must not fetch the remote catalog');
    }

    public function test_handlers_resolve_when_the_setting_was_never_written(): void {
        $this->resetAfterTest();
        unset_config('enablecontenttypes', 'mod_flexbook');

        $types = util::get_all_activitytypes();

        $this->assertNotEmpty(
            $types,
            'With no setting written, no interaction can resolve a handler and embed.php throws.'
        );
    }
}

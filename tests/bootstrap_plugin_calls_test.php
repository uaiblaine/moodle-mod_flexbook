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
 * No module calls Bootstrap's jQuery interface.
 *
 * On Moodle 5.3 Bootstrap registers $.fn.tooltip and the others only when window.jQuery exists as its module evaluates,
 * which nothing orders, so on some page loads such a call throws and takes the rest of its handler with it. The modules
 * call mod_interactivevideo/bsplugin instead, whose behaviour that plugin's own tests hold.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class bootstrap_plugin_calls_test extends \basic_testcase {
    /** @var string A call of a Bootstrap plugin on a jQuery collection; core/notification has an alert() of its own. */
    private const CALL = '/(?<!otification)\.(?:tooltip|popover|modal|dropdown|collapse|tab|toast|alert|carousel|offcanvas'
        . '|scrollspy|button)(?:\?\.)?\(/';

    /**
     * The AMD sources of the module, by path.
     *
     * @return array
     */
    private static function sources(): array {
        $root = dirname(__DIR__);
        $sources = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/amd/src')) as $file) {
            if ($file->isFile() && $file->getExtension() === 'js') {
                $sources[substr($file->getPathname(), strlen($root) + 1)] = file_get_contents($file->getPathname());
            }
        }
        return $sources;
    }

    /**
     * Every module leaves Bootstrap's jQuery interface alone.
     *
     * @return void
     */
    public function test_no_module_calls_the_jquery_interface(): void {
        $this->assertMatchesRegularExpression(self::CALL, "\$(this).tooltip('hide');");
        $this->assertMatchesRegularExpression(self::CALL, "\$x.tooltip?.('hide');");
        $sources = self::sources();
        $this->assertGreaterThan(15, count($sources), 'the scan reads the sources');
        $this->assertArrayHasKey('amd/src/type/base.js', $sources);

        $found = [];
        foreach ($sources as $path => $source) {
            foreach (explode("\n", $source) as $number => $line) {
                if (preg_match(self::CALL, $line)) {
                    $found[] = $path . ':' . ($number + 1) . ' ' . trim($line);
                }
            }
        }
        $this->assertSame([], $found, 'Call mod_interactivevideo/bsplugin instead');
    }

    /**
     * The base of every content type loads the module that registers a missing interface, for the types that still call it.
     *
     * @return void
     */
    public function test_the_missing_interface_is_registered_for_the_content_types(): void {
        $this->assertStringContainsString("from 'mod_interactivevideo/bsplugin';", self::sources()['amd/src/type/base.js']);
    }
}

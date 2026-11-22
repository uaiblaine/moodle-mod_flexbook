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
 * The player reads a cleared or un-marked interaction's tombstone as no detail.
 *
 * A tombstone ({id, deleted, timedeleted}) carries no xp, so reading it as a detail made the earned XP NaN, which
 * the player then printed. There is no JavaScript harness here: the source and the built source map are read, the
 * map being the only automated sign that the bundle was rebuilt from the guarded source.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class view_tombstone_contract_test extends \basic_testcase {
    /**
     * The block of view.js that reads the stored details into each interaction's earned XP.
     *
     * @param string $source The whole of view.js.
     * @return string From the parse of the stored details to the end of the mapping over the interactions.
     */
    private function earned_block(string $source): string {
        $start = strpos($source, 'safeParse(uprogress.completiondetails');
        $this->assertNotFalse($start, 'view.js no longer reads the stored details where this test looks');
        $end = strpos($source, 'state.annotations = annotations;', $start);
        $this->assertNotFalse($end, 'the block that reads the stored details has no end this test knows');
        return substr($source, $start, $end - $start);
    }

    /**
     * The source skips a detail marked deleted and never hands on a non-finite earned XP.
     *
     * @return void
     */
    public function test_view_skips_a_deleted_detail(): void {
        $source = (string) file_get_contents(__DIR__ . '/../amd/src/view.js');
        $block = $this->earned_block($source);

        $this->assertStringContainsString('!detail.deleted', $block, 'a tombstone is read as a detail');
        $this->assertStringContainsString('Number.isFinite(x.earned)', $block, 'a non-finite earned XP reaches the page');
        // The control: the block still reads the detail's XP, so the guards above sit on the live path.
        $this->assertStringContainsString('Number(thisitem.xp)', $block);
    }

    /**
     * The built bundle was rebuilt from that source: its map embeds the guards.
     *
     * @return void
     */
    public function test_the_built_map_carries_the_guard(): void {
        $map = json_decode((string) file_get_contents(__DIR__ . '/../amd/build/view.min.js.map'));
        $this->assertIsObject($map, 'the source map does not decode');
        $embedded = (string) ($map->sourcesContent[0] ?? '');
        $block = $this->earned_block($embedded);

        $this->assertStringContainsString('!detail.deleted', $block, 'the bundle was built from a source without the guard');
        $this->assertStringContainsString('Number.isFinite(x.earned)', $block);
    }
}

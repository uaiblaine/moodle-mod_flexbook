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
 * Every content type's renderer reads the activity's completion from the page's one state.
 *
 * The server judges a learner's un-mark and clear by the activity's completion, so a renderer drawing its delete
 * control from a copy taken when it was built offers what the server refuses once another content type's save, or
 * the page's save at the end of the book, has changed it. There is no JavaScript harness here: the source and the
 * built source map are read, the map being the only automated sign that the bundle was rebuilt from that source.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class completion_state_contract_test extends \basic_testcase {
    /**
     * The part of the base renderer's constructor that builds its options.
     *
     * @param string $source The whole of type/base.js.
     * @return string From the options object to the cache that follows it.
     */
    private function options_block(string $source): string {
        $start = strpos($source, 'this.options = {');
        $this->assertNotFalse($start, 'type/base.js no longer builds its options where this test looks');
        $end = strpos($source, 'this.cache = {};', $start);
        $this->assertNotFalse($end, 'the options block has no end this test knows');
        return substr($source, $start, $end - $start);
    }

    /**
     * Assert that a copy of the options block keeps the completion as an accessor of the shared state.
     *
     * @param string $block The options block.
     * @param string $where Which copy is read, for the failure message.
     * @return void
     */
    private function assert_shared_completion(string $block, string $where): void {
        $this->assertStringContainsString(
            "Object.defineProperty(this.options, 'isCompleted'",
            $block,
            "$where: the completion is not an accessor"
        );
        $this->assertMatchesRegularExpression(
            '/get:\s*\(\)\s*=>\s*state\.config\.isCompleted/',
            $block,
            "$where: the renderer does not read the page's state"
        );
        $this->assertMatchesRegularExpression(
            '/state\.config\.isCompleted\s*=\s*value/',
            $block,
            "$where: a renderer's save does not reach the page's state"
        );
        $this->assertStringNotContainsString(
            'isCompleted: state.config.isCompleted',
            $block,
            "$where: the renderer keeps a copy taken when it was built"
        );
        // The control: the block is the options object, whose other members are still plain copies.
        $this->assertStringContainsString('isGuest: state.config.isGuest', $block);
    }

    /**
     * The source keeps one completion state.
     *
     * @return void
     */
    public function test_the_renderer_reads_the_shared_state(): void {
        $source = (string) file_get_contents(__DIR__ . '/../amd/src/type/base.js');
        $this->assert_shared_completion($this->options_block($source), 'amd/src');
        // The page's save at the end of the book writes the same state.
        $view = (string) file_get_contents(__DIR__ . '/../amd/src/view.js');
        $this->assertStringContainsString('state.config.isCompleted = true;', $view);
    }

    /**
     * The built bundle was rebuilt from that source.
     *
     * @return void
     */
    public function test_the_built_map_carries_the_shared_state(): void {
        $map = json_decode((string) file_get_contents(__DIR__ . '/../amd/build/type/base.min.js.map'));
        $this->assertIsObject($map, 'the source map does not decode');
        $embedded = (string) ($map->sourcesContent[0] ?? '');
        $this->assert_shared_completion($this->options_block($embedded), 'amd/build');
    }
}

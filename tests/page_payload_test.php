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
 * What a page prints for its script in a textarea reaches the script as it was stored.
 *
 * A textarea decodes the entities printed into it. A stored &quot; then breaks the JSON, which empties the book, the
 * editor and the report, and a stored &lt; becomes markup that the editor saves back in place of the author's text.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class page_payload_test extends \advanced_testcase {
    /** @var string[] The flags that leave nothing in the JSON for the textarea to decode or to be closed by. */
    private const FLAGS = ['JSON_HEX_TAG', 'JSON_HEX_AMP', 'JSON_HEX_APOS', 'JSON_HEX_QUOT'];

    /**
     * The JSON blocks of every page script: page => the arguments of each json_encode() given to a container.
     *
     * @return array
     */
    private function blocks(): array {
        $found = [];
        foreach (glob(dirname(__DIR__) . '/*.php') as $file) {
            preg_match_all("/'content' => json_encode\((.*)\)\],/", file_get_contents($file), $matches);
            if ($matches[1]) {
                $found[basename($file)] = $matches[1];
            }
        }
        return $found;
    }

    /**
     * Every JSON block of every page is encoded with the flags.
     *
     * @return void
     */
    public function test_every_json_block_is_encoded_with_the_hex_flags(): void {
        $blocks = $this->blocks();
        $this->assertSame(
            ['embed.php' => 3, 'interactions.php' => 3, 'report.php' => 3, 'view.php' => 4],
            array_map('count', $blocks),
            'the control: the pages and their blocks were found'
        );
        foreach ($blocks as $page => $calls) {
            $this->assertSame(
                1,
                preg_match('/\$jsonflags = (.+);/', file_get_contents(dirname(__DIR__) . '/' . $page), $flags),
                $page
            );
            foreach (self::FLAGS as $flag) {
                $this->assertStringContainsString($flag, $flags[1], $page);
            }
            foreach ($calls as $arguments) {
                $this->assertStringEndsWith(', $jsonflags', $arguments, $page);
            }
        }
    }

    /**
     * The value of the container, as the browser hands it to the script.
     *
     * @param mixed $data What the page encodes.
     * @param int $flags The flags it encodes it with.
     * @return string
     */
    private function read_back($data, int $flags): string {
        global $OUTPUT;
        $html = $OUTPUT->render_from_template('mod_flexbook/data_containers', [
            'containers' => [['id' => 'items', 'content' => json_encode($data, $flags)]],
        ]);
        // A textarea holds text up to its first end tag, with the character references decoded.
        $this->assertSame(1, preg_match('~<textarea id="items">(.*?)</textarea>~s', $html, $matches));
        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
    }

    /**
     * Text holding entities, markup and the textarea's own end tag is read back as it was stored.
     *
     * @return void
     */
    public function test_entities_survive_the_textarea(): void {
        $this->resetAfterTest();
        $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $quoted = [['content' => '<img alt="the &quot;best&quot; one">']];
        $markup = [['content' => '<code>&lt;div&gt;</code> ação']];

        $this->assertNull(json_decode($this->read_back($quoted, 0)), 'the control: without the flags the JSON breaks');
        $this->assertStringContainsString('<div>', $this->read_back($markup, JSON_UNESCAPED_UNICODE), 'the control');

        foreach ([$quoted, $markup, [['content' => '</textarea><b>&amp;</b>']]] as $items) {
            $this->assertSame($items, json_decode($this->read_back($items, $flags), true));
        }
    }
}

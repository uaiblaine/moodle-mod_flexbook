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
 * What the editor and the report offer to a keyboard and a screen reader.
 *
 * The templates are rendered and read as a browser would. How the report's script answers the keys is tested in
 * js/esm/tests/report.test.ts.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class interface_access_test extends \advanced_testcase {
    /**
     * A rendered template, to be asked with XPath.
     *
     * @param string $name The template without the component.
     * @param array $context Its context.
     * @return \DOMXPath
     */
    private function render(string $name, array $context = []): \DOMXPath {
        global $OUTPUT;
        $document = new \DOMDocument();
        $html = $OUTPUT->render_from_template('mod_flexbook/' . $name, $context + ['bs' => '-bs']);
        @$document->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        return new \DOMXPath($document);
    }

    /**
     * The accessible name an element gets from its attributes or its content.
     *
     * @param \DOMElement $element The element.
     * @return string
     */
    private function name_of(\DOMElement $element): string {
        return trim($element->getAttribute('aria-label') ?: $element->textContent ?: $element->getAttribute('title'));
    }

    /**
     * No template dresses an element the keyboard does not reach as a button.
     *
     * @return void
     */
    public function test_no_template_has_a_button_the_keyboard_misses(): void {
        $scan = function (string $markup): array {
            $found = [];
            preg_match_all('/<(?!button\b|input\b)([a-z]+)\b((?:[^>{]|\{\{.*?\}\})*)>/s', $markup, $tags, PREG_SET_ORDER);
            foreach ($tags as [, $tag, $attributes]) {
                if (preg_match('/\btype="button"/', $attributes)) {
                    $found[] = $tag . ' type';
                } else if (
                    preg_match('/\brole="button"/', $attributes) && !preg_match('/\btabindex="0"/', $attributes)
                        && !($tag === 'a' && preg_match('/\bhref=/', $attributes))
                ) {
                    $found[] = $tag . ' role';
                }
            }
            return $found;
        };
        $this->assertSame(['span role', 'span type'], $scan('<span role="button" title="x"></span><span type="button">'));
        $this->assertSame([], $scan('<button type="button"></button><a role="button" tabindex="0"></a>'));

        $read = 0;
        $root = dirname(__DIR__) . '/templates';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() === 'mustache') {
                $read++;
                $markup = preg_replace('/\{\{!.*?\}\}/s', '', file_get_contents($file->getPathname()));
                $this->assertSame([], $scan($markup), $file->getFilename());
            }
        }
        $this->assertGreaterThan(20, $read);
    }

    /**
     * Every type of the editor's list is chosen with a button, the row's own click untouched.
     *
     * @return void
     */
    public function test_the_editor_offers_each_type_as_a_button(): void {
        $page = $this->render('editor/addcontenttype', ['contenttype' => [[
            'name' => 'richtext', 'title' => 'Rich text', 'icon' => 'bi', 'hascompletion' => true,
            'fbtutorial' => 'https://example.com', 'fbdescription' => 'Text <a href="https://example.com">more</a>',
        ]]]);
        $this->assertSame(1, $page->query('//*[@data-type="richtext"][contains(@class, "dropdown-item")]')->length);
        $button = $page->query('//*[@data-type="richtext"]//button[@type="button"][contains(@class, "contenttype-title")]');
        $this->assertSame(1, $button->length);
        $this->assertSame('Rich text', $this->name_of($button[0]));
        $this->assertSame(0, $page->query('//button//a')->length, 'a link inside a button cannot be used');
    }

    /**
     * Every box and title of the report's header has a name, and the titles are in the tab order.
     *
     * @return void
     */
    public function test_the_report_header_is_named_and_reachable(): void {
        $page = $this->render('reporttable', [
            'completionfilter' => true, 'completionpercentage' => 80, 'showoutcomes' => true, 'outcomesjson' => '[]',
            'items' => [['id' => 11, 'type' => 'richtext', 'title' => 'Quiz "one"', 'typetitle' => 'Rich text', 'icon' => 'bi']],
        ]);
        $boxes = $page->query('//th//input[@type="checkbox"]');
        $this->assertSame(9, $boxes->length);
        $names = [];
        foreach ($boxes as $box) {
            $label = $page->query('ancestor::label', $box);
            $names[] = $label->length ? trim($label[0]->textContent) : $box->getAttribute('aria-label');
        }
        $this->assertNotContains('', $names);
        $this->assertCount(9, array_unique($names));
        $this->assertContains(get_string('completed', 'mod_interactivevideo') . ': Quiz "one"', $names);
        $this->assertSame(1, $page->query('//*[@id="item-11"]')->length);
        $title = $page->query('//th[@id="item-11"]//a')[0];
        $this->assertSame('button', $title->getAttribute('role'));
        $this->assertSame('0', $title->getAttribute('tabindex'));
    }
}

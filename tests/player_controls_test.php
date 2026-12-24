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
 * What the player and the editor promise in the browser, read from their source.
 *
 * PHPUnit runs no JavaScript: each pattern is scoped to its function, so the rest of a file can change freely, and the
 * behaviour itself is for a browser to show.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class player_controls_test extends \advanced_testcase {
    /**
     * The text of a source file between two marks, both of which must be there.
     *
     * @param string $path Path relative to the plugin root.
     * @param string $from Where it starts.
     * @param string $to Where it ends.
     * @return string
     */
    private function part(string $path, string $from, string $to): string {
        $source = file_get_contents(dirname(__DIR__) . '/' . $path);
        $start = strpos($source, $from);
        $this->assertNotFalse($start, "{$path}: {$from}");
        $end = strpos($source, $to, $start + strlen($from));
        $this->assertNotFalse($end, "{$path}: {$to}");
        return substr($source, $start, $end - $start);
    }

    /**
     * Assert that one text comes before another.
     *
     * @param string $first The one that comes first.
     * @param string $second The one that comes after it.
     * @param string $source Where.
     * @return void
     */
    private function assert_before(string $first, string $second, string $source): void {
        $this->assertStringContainsString($first, $source);
        $this->assertStringContainsString($second, $source);
        $this->assertLessThan(strpos($source, $second), strpos($source, $first), "{$first} comes before {$second}");
    }

    /**
     * Every key of the player is left to whoever is typing.
     *
     * @return void
     */
    public function test_no_shortcut_takes_a_key_from_a_field(): void {
        $handler = $this->part('amd/src/view.js', "document.addEventListener('keydown'", '// Swipe left/right');
        foreach (['ArrowLeft', 'ArrowRight', 's', 'f', 'c'] as $key) {
            $case = strstr($handler, "case '{$key}':");
            $this->assertNotFalse($case, $key);
            $case = strstr($case, 'break;', true);
            $this->assert_before('if (ignoreShortcut) {', 'e.preventDefault();', $case);
        }
        $rule = $this->part('amd/src/view.js', 'const KEYBOARD_WIDGETS', '/**');
        foreach (["'select'", 'contenteditable', "'slider'", "'tablist'", "'radiogroup'", "'listbox'", "'menu'"] as $widget) {
            $this->assertStringContainsString($widget, $rule);
        }
        $this->assertStringContainsString(
            '[e.target, document.activeElement]',
            $this->part('amd/src/view.js', 'const shouldIgnoreKeyboardShortcut', '/**')
        );
    }

    /**
     * A map PHP wrote as a list is read as a map, with what it holds.
     *
     * @return void
     */
    public function test_a_stored_list_is_read_as_a_map(): void {
        $read = $this->part('amd/src/view.js', 'const asMap = ', '/**');
        $this->assertStringContainsString('Array.isArray(stored)', $read);
        $this->assertStringContainsString('Object.fromEntries(Object.entries(stored).filter(([, entry]) => entry))', $read);
        $this->assertStringContainsString(
            'const interactionData = asMap(safeParse(uprogress.details, {}));',
            file_get_contents(dirname(__DIR__) . '/amd/src/view.js')
        );
    }

    /**
     * A target that is gone leads to the neighbour of the current page, and Back never forward.
     *
     * @return void
     */
    public function test_a_lost_target_leads_to_a_neighbour(): void {
        $search = $this->part('amd/src/view.js', '// 3. Handle non-existent', '// 4. Actual navigation');
        $this->assertStringNotContainsString('visibleAnnos[0]', $search);
        // The end screen counts as the place after the last page both ways: a jump that arrives on it stays there.
        $this->assertStringContainsString(
            'const here = onendscreen ? state.sequence.length : state.sequence.indexOf(String(state.currentanno?.id));',
            $search
        );
        $this->assertStringContainsString("direction === 'prev' ? Math.max(here - 1, 0) : here + 1", $search);
        $this->assertStringContainsString("resolvedId = state.sequence[neighbour] || 'endscreen';", $search);
        $this->assertStringContainsString(
            "navigateToInteraction(aid, false, 'prev', true)",
            $this->part('amd/src/view.js', "addEventListener('popstate'", '});')
        );
    }

    /**
     * A navigation says which way it goes while it runs, however long it waited, and one the browser's history asked for
     * adds nothing to that history. js/esm/tests/player.test.ts shows both.
     *
     * @return void
     */
    public function test_a_navigation_knows_its_way(): void {
        $this->assert_before(
            'state.direction = direction;',
            '// 1. Resolve special identifiers.',
            $this->part('amd/src/view.js', 'state.isTransitioning = true;', '// 2. Normalize numeric ID.')
        );
        $this->assertStringContainsString(
            "window.history[replace ? 'replaceState' : 'pushState']({aid}, '', url);",
            $this->part('amd/src/view.js', 'const setAddress = ', "\n    };")
        );
        $navigate = $this->part('amd/src/view.js', 'const navigateToInteraction = ', "\n    };");
        $this->assertSame(2, substr_count($navigate, 'setAddress(resolvedId, replace);'));
        $this->assertStringContainsString('pendingNavigation = {id, force, direction, replace};', $navigate);
        $this->assertStringContainsString('queued.direction, queued.replace);', $navigate);
        // A learner sent to the page to complete first goes the way they were going.
        $this->assertStringContainsString(
            'state.navigateToInteraction(incomplete.id, false, direction);',
            $this->part('amd/src/view.js', 'const validateAnnotationAccess', "\n    };")
        );
    }

    /**
     * The player reads from the stored completion whether it brought the answers.
     *
     * @return void
     */
    public function test_a_stored_completion_says_whether_it_brought_the_answers(): void {
        $this->assertStringContainsString(
            'x.answerslogged = thisitem.hasDetails;',
            $this->part('amd/src/view.js', 'if (completionitem) {', '} else {')
        );
    }

    /**
     * A press that arrives while the end screen opens is answered from the end of the book, not from its first page.
     *
     * @return void
     */
    public function test_the_end_screen_comes_after_the_last_page(): void {
        $special = $this->part('amd/src/view.js', '// 1. Resolve special identifiers.', '// 2. Normalize numeric ID.');
        $this->assertStringContainsString("state.currentanno.id == 'endscreen';", $special);
        $previous = $this->part('amd/src/view.js', "id === 'previousinteraction'", "id === 'nextinteraction'");
        $this->assertStringContainsString('onendscreen ? state.sequence.length', $previous);
        $next = $this->part('amd/src/view.js', "id === 'nextinteraction'", '// 2. Normalize numeric ID.');
        $this->assertStringContainsString('!onendscreen && index < state.sequence.length - 1', $next);
    }

    /**
     * The start of the book is asked for as the first page, never as a page that may be gone.
     *
     * @return void
     */
    public function test_the_start_of_the_book_is_its_first_page(): void {
        // The heading the chapter plugin puts over the pages before the first chapter carries the id 0.
        $this->assertStringContainsString(
            "} else if (id === 'firstpage' || id === 0) {",
            $this->part('amd/src/view.js', '// 1. Resolve special identifiers.', '// 2. Normalize numeric ID.')
        );
        // Back to the address the book was opened at, which names no page.
        $back = $this->part('amd/src/view.js', "addEventListener('popstate'", "\n    });");
        $this->assertStringContainsString("navigateToInteraction('firstpage', false, 'prev', true)", $back);
        $this->assertStringNotContainsString('annotations[0].id', $back);
        // Restart is pressed on the end screen, from where a page that is gone leads nowhere.
        $restart = $this->part('amd/src/view.js', "'click', '#restart'", "\n    });");
        $this->assertStringContainsString("isGlobalInteraction(first) ? first.id : 'firstpage'", $restart);
    }

    /**
     * A page the stored order does not name is shown, after the ones it does.
     *
     * @return void
     */
    public function test_a_page_out_of_the_order_is_shown(): void {
        $order = $this->part('amd/src/view.js', '// Order the annotations by sequence.', 'const completedItems');
        $this->assertStringContainsString('ordered.concat(annotations.filter(x => !ordered.includes(x))', $order);
    }

    /**
     * Sharing says a link was copied only when it was.
     *
     * @return void
     */
    public function test_a_failed_copy_is_not_announced_as_a_copy(): void {
        $share = $this->part('amd/src/view.js', "'click', '#share'", '// The chapter plugin');
        [$copied, $failed] = explode('} catch', $share);
        $this->assertStringContainsString("getString('copiedtoclipboard'", $copied);
        $this->assertStringNotContainsString('copied to clipboard', $failed);
        $this->assertStringContainsString("getString('linknotcopied', 'mod_flexbook')", $failed);
    }

    /**
     * A completion that was not saved gives the button back and is told; one on view is asked for again.
     *
     * @return void
     */
    public function test_a_completion_not_saved_is_told(): void {
        $manual = $this->part('amd/src/type/base.js', 'enableManualCompletion(annotation) {', '    /**');
        $this->assertStringContainsString("await self.toggleCompletion(annoid, action, 'manual', {quiet: true});", $manual);
        $failed = strstr($manual, '} catch (error) {');
        $this->assertNotFalse($failed);
        $this->assertStringContainsString('restore();', $failed);
        $this->assertStringContainsString('self.notifyNotSaved(error);', $failed);

        $onview = $this->part('amd/src/type/base.js', 'async completiononview(annotation) {', '    /**');
        $this->assertSame(1, substr_count($onview, 'toggleCompletion('));
        $this->assert_before('if (saving) {', 'saving = true;', $onview);
        $this->assert_before(
            "await self.toggleCompletion(annotation.id, 'mark-done', 'automatic', {quiet: true});",
            '} catch (error) {',
            $onview
        );
        $this->assertStringContainsString('attempts >= MAX_COMPLETION_ATTEMPTS', $onview);
        $this->assertStringContainsString('self.notifyNotSaved(error);', $onview);
    }

    /**
     * A content type that saves without waiting has the learner told, a page that cannot be drawn says so, and a content type
     * that does not load takes its pages with it. How each behaves is in js/esm/tests/player.test.ts.
     *
     * @return void
     */
    public function test_what_fails_is_told(): void {
        $save = $this->part('amd/src/type/base.js', 'let saveProgress;', '/* Adopt the completion id');
        $this->assertMatchesRegularExpression(
            '/catch \(error\) \{[^}]*if \(!details\.quiet\) \{\s+this\.notifyNotSaved\(error\);\s+\}\s+throw error;/',
            $save
        );
        $this->assertStringContainsString(
            'this.showContentError(',
            strstr($this->part('amd/src/type/base.js', 'async presentContent(', '    /**'), '} catch (error) {')
        );
        $this->assertStringContainsString(
            'await self.presentContent(annotation, $message);',
            $this->part('amd/src/type/base.js', 'async runInteraction(', "\n    }\n")
        );
        $open = $this->part('amd/src/view.js', 'const animateInNew', "\n    };");
        $this->assert_before('await renderer.runInteraction(annotation, $wrapper);', '} catch (error) {', $open);
        $this->assert_before('renderer.showContentError(', 'hideBackgroundLoader();', strstr($open, '} catch (error) {'));
        $this->assertMatchesRegularExpression(
            '/^    dropUnloadedPages\(\);$/m',
            $this->part('amd/src/view.js', '// Initialize the content type renderers', '// Run the init function')
        );
        $this->assertStringContainsString(
            'x.order = isGlobalInteraction(x) ? 0 : ++order;',
            $this->part('amd/src/view.js', 'const dropUnloadedPages', "\n    };")
        );
    }

    /**
     * A report whose data does not come, or whose content type cannot start, does not wait for ever.
     *
     * @return void
     */
    public function test_the_report_does_not_wait_for_what_failed(): void {
        $load = $this->part('amd/src/report.js', 'data = await getReportData;', 'const globalContentTypes');
        $this->assert_before('} catch (error) {', "\$('#background-loading').hide();", $load);
        $this->assert_before("'reportnotloaded'", 'return;', $load);
        $start = $this->part('amd/src/report.js', 'require([contentType.fbamdmodule], (Module) => {', 'resolve();');
        $this->assert_before('new Module(itemsdata, contentType);', '} catch (error) {', $start);
    }

    /**
     * Refreshing a page, or closing one opened over it, tells its listeners while what they read of it is still there, and
     * after it went when a result completed it, whose log holds the answers. A completion by view or by hand holds none.
     * The log is read after the saves they started. js/esm/tests shows all of it.
     *
     * @return void
     */
    public function test_the_answers_are_saved_before_their_page_goes(): void {
        $refresh = $this->part('amd/src/view.js', "'#message [data-action=\"refresh\"]'", '}, 1000);');
        $this->assertStringNotContainsString('state.currentanno = null', $refresh);
        $this->assertMatchesRegularExpression(
            '/if \(annotation\?\.completed && annotation\.answerslogged !== false\) \{\s+\$message\.remove\(\);\s+\}\s+'
                . 'dispatchEvent\(\'interactionrefresh\', \{annotation: annotation\}\);\s+\$message\.remove\(\);/',
            $refresh
        );
        $this->assert_before('if (state.currentanno?.id != id) {', "dispatchEvent('interactionrefresh'", $refresh);

        $close = $this->part('amd/src/type/base.js', '// 5. Dispatch closing events', '// 6. Restore background');
        $this->assert_before(
            'if (annotation?.completed && annotation.answerslogged !== false) {',
            "dispatchEvent('interactionclose'",
            $close
        );
        $this->assert_before("dispatchEvent('interactionrefresh'", 'modal.destroy();', $close);
        $this->assertStringContainsString(
            'thisItem.answerslogged = completionDetails.hasDetails === true;',
            $this->part('amd/src/type/base.js', 'async toggleCompletion(', "methodname: 'mod_flexbook_save_progress'")
        );

        $this->assertStringContainsString(
            'this.savingLog = Promise.allSettled([this.savingLog, saving]);',
            $this->part('amd/src/type/base.js', 'async saveLog(', 'return saving;')
        );
        $this->assert_before(
            'await this.savingLog;',
            'mod_flexbook_get_logs',
            $this->part('amd/src/type/base.js', 'async getLogs(', "\n    }\n")
        );
    }

    /**
     * What is shown takes the focus: the end screen and a page come back to, as a page drawn for the first time does.
     *
     * @return void
     */
    public function test_what_is_shown_takes_the_focus(): void {
        $show = $this->part('amd/src/view.js', 'const animateInNew', "\n    };");
        $this->assertStringContainsString('$endscreen[0]?.focus({preventScroll: true});', $show);
        $this->assertStringContainsString('$existingMessage[0].focus({preventScroll: true});', $show);
        $this->assertStringContainsString(
            '$message[0].focus();',
            $this->part('amd/src/type/base.js', 'async runInteraction(', "\n    }\n")
        );
    }

    /**
     * What is said when the connection is gone comes with the page: nothing can be fetched by then.
     *
     * @return void
     */
    public function test_what_a_lost_connection_leaves_to_say_comes_with_the_page(): void {
        $said = [
            'view.php' => ['completionnotsaved', 'pagesnotloaded', 'completionreseterror', 'contentnotloaded', 'retry'],
            'interactions.php' => ['contentnotloaded', 'retry'],
        ];
        foreach ($said as $page => $strings) {
            preg_match_all('/strings_for_js\(\[(.*?)\], /', file_get_contents(dirname(__DIR__) . '/' . $page), $calls);
            foreach ($strings as $string) {
                $this->assertStringContainsString("'{$string}'", implode(',', $calls[1]), $page);
            }
        }
        $this->assertStringContainsString(
            "Prefetch.prefetchTemplate('mod_flexbook/toastmessage');",
            $this->part('amd/src/view.js', 'initInstructions();', '// Initialize interaction tracking')
        );
    }

    /**
     * Instructions that arrive after the learner left their page are dropped, and only then.
     *
     * @return void
     */
    public function test_late_instructions_are_dropped(): void {
        $this->assertStringContainsString(
            'renderToken++;',
            $this->part('amd/src/instructions.js', 'export const destroy', '};')
        );
        $render = $this->part('amd/src/instructions.js', 'export const render', '/**');
        $this->assert_before('currentAnnotationId = annotation.id;', 'await formatContent(', $render);
        $this->assert_before('const token = renderToken;', 'await formatContent(', $render);
        $this->assert_before('if (token !== renderToken) {', '$mount.append($sidebar);', $render);
    }

    /**
     * A page of the chapter list is a button that says where the learner is and what state the page is in.
     *
     * @return void
     */
    public function test_the_chapter_list_is_made_of_buttons(): void {
        $button = $this->part('amd/src/type/base.js', 'renderChapterItemButton(annotation) {', '    /**');
        $this->assertMatchesRegularExpression(
            '~<button type="button" class="fb-chapter-item[^>]*\$\{current\}\s+'
                . '\$\{this\.isClickable\(annotation\) \? \'\' : \'disabled\'\}>'
                . '\$\{annotation\.formattedtitle\}\$\{status\}</button>~',
            $button
        );
        $this->assertStringContainsString(
            '${this.renderChapterItemButton(annotation)}',
            $this->part('amd/src/type/base.js', '    renderChapterItem(annotation) {', 'return html;')
        );
        foreach (['aria-current="page"', "'pagecompleted'", "'pagelocked'", 'visually-hidden'] as $said) {
            $this->assertStringContainsString($said, $button);
        }
        // They are read synchronously, so the page has to bring them.
        $this->assertMatchesRegularExpression(
            "/strings_for_js\(\[[^]]*'pagecompleted', 'pagelocked'[^]]*\], 'mod_flexbook'\)/",
            file_get_contents(dirname(__DIR__) . '/view.php')
        );
        $this->assertStringContainsString(
            "attr('aria-expanded'",
            $this->part('amd/src/view.js', 'const syncChapterButton', '};')
        );
    }

    /**
     * Every control of the player has a name, and the ones that show a value say it.
     *
     * @return void
     */
    public function test_every_control_of_the_player_has_a_name(): void {
        $controls = $this->render('mod_flexbook/canvas/controls', [
            'bs' => '-bs',
            'displayoptions' => array_fill_keys(
                ['controlbar', 'chaptertoggle', 'xpcounter', 'interactionnavigation', 'interactioncounter', 'share', 'fullscreen'],
                true
            ),
        ]);
        $buttons = $controls->query('//button');
        $this->assertSame(6, $buttons->length);
        foreach ($buttons as $button) {
            $name = trim($button->getAttribute('aria-label') . $button->textContent);
            $this->assertNotSame('', $name, $button->getAttribute('id'));
        }
        $counter = $controls->query('//div[@id="xpcounter"]')->item(0);
        $this->assertFalse($counter->hasAttribute('aria-label'));
        $this->assertSame('XP 0/0', preg_replace('/\s+/', ' ', trim($counter->textContent)));
        $this->assertSame('false', $controls->query('//button[@id="chapterbutton"]')->item(0)->getAttribute('aria-expanded'));
    }

    /**
     * The completion button is named by its state, whatever hides its visible text.
     *
     * @return void
     */
    public function test_the_completion_button_is_named_by_its_state(): void {
        $names = [];
        foreach ([false, true] as $completed) {
            $context = ['id' => 1, 'manual' => true, 'iscompleted' => $completed];
            $page = $this->render('mod_flexbook/canvas/completionbutton', $context);
            $button = $page->query('//button[@id="completiontoggle"]')->item(0);
            $this->assertFalse($button->hasAttribute('aria-label'));
            $this->assertFalse($button->hasAttribute('aria-pressed'));
            $hidden = $page->query('.//span[not(@aria-hidden)]', $button);
            $this->assertSame(1, $hidden->length);
            $this->assertSame('visually-hidden', $hidden->item(0)->getAttribute('class'));
            $names[] = trim($hidden->item(0)->textContent);
        }
        $this->assertSame([
            get_string('completionmarkcomplete', 'mod_interactivevideo'),
            get_string('completionmarkincomplete', 'mod_interactivevideo'),
        ], $names);
        // The rule that hides the text with a hidden header, and in the kid theme, leaves the name alone.
        $css = file_get_contents(dirname(__DIR__) . '/styles.css');
        $this->assertDoesNotMatchRegularExpression('/#completiontoggle span\s*[,{]/', $css);
    }

    /**
     * The menu of a page in the editor is made of buttons, reordering and selecting among them.
     *
     * @return void
     */
    public function test_the_editors_page_menu_is_made_of_buttons(): void {
        $page = $this->render('mod_flexbook/editor/annotationlistitem', []);
        $entries = $page->query('//*[contains(concat(" ", @class, " "), " dropdown-item ")]');
        $classes = [];
        foreach ($entries as $entry) {
            $this->assertSame('button', $entry->nodeName);
            $this->assertSame('button', $entry->getAttribute('type'));
            $classes[] = trim(str_replace('dropdown-item', '', $entry->getAttribute('class')));
        }
        $this->assertSame(
            ['edit', 'copy', 'delete', 'toggleselect', 'moveup', 'movedown', 'insertbefore', 'insertafter'],
            $classes
        );

        $menu = $this->part('amd/src/interactions.js', "'click', 'tr.annotation .more-actions'", "\$(document).on('paste'");
        $this->assertStringContainsString("find('.dropdown-item').first().trigger('focus')", $menu);
        $this->assertStringContainsString("ev.key === 'Escape'", $menu);
        $this->assertStringContainsString("\$toggle.trigger('focus')", $menu);
        $this->assertMatchesRegularExpression('/hasClass\(\'global-interaction\'\) \|\| !movableNeighbour\(/', $menu);
        $move = $this->part('amd/src/interactions.js', "'click', 'tr.annotation .moveup", '// Implement more actions.');
        $this->assertStringContainsString('syncOrderFromDom();', $move);
        $this->assertStringContainsString("\$('#savedraft').prop('disabled', false);", $move);
        $this->assertStringContainsString(
            '.global-interaction',
            $this->part('amd/src/interactions.js', 'const movableNeighbour', '};')
        );
    }

    /**
     * Render a template of the plugin.
     *
     * @param string $template The template.
     * @param array $context Its context.
     * @return \DOMXPath The output, to be queried.
     */
    private function render(string $template, array $context): \DOMXPath {
        global $OUTPUT;
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><body>' . $OUTPUT->render_from_template($template, $context) . '</body>');
        libxml_clear_errors();
        return new \DOMXPath($document);
    }
}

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
use mod_flexbook\tests\fixtures\unavailable_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/unavailable_lock_factory.php');

/**
 * A page added, duplicated or pasted has its place in the book in the same request, or is not there at all.
 *
 * A page the stored order does not name counts towards completion while no learner sees it.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'place_new_item')]
#[CoversMethod(\mod_flexbook\util::class, 'copy_item')]
#[CoversMethod(\mod_flexbook\util::class, 'import_items')]
#[CoversMethod(\mod_flexbook\util::class, 'relink_imported_items')]
#[CoversMethod(\mod_flexbook\util::class, 'undo_import')]
#[CoversClass(\mod_flexbook\form\base_form::class)]
final class new_page_order_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity edited. */
    private $flexbook;

    /**
     * An activity, edited by the administrator.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->flexbook = $this->create_flexbook();
    }

    /**
     * The stored order.
     *
     * @return int[]
     */
    private function order(): array {
        global $DB;
        $sequence = $DB->get_field('flexbook', 'sequence', ['id' => $this->flexbook->id], MUST_EXIST);
        return array_map('intval', array_filter(explode(',', (string) $sequence)));
    }

    /**
     * The ids of the activity's pages.
     *
     * @return int[]
     */
    private function pages(): array {
        global $DB;
        $ids = $DB->get_fieldset_select('flexbook_items', 'id', 'cmid = ? ORDER BY id', [$this->flexbook->cmid]);
        return array_map('intval', $ids);
    }

    /**
     * Submit the form of a new page.
     *
     * @param int $timestamp Where the page stands: below 0 is out of the order of the pages.
     * @return int The new page's id.
     */
    private function add_page(int $timestamp = 0): int {
        $submitted = [
            'id' => 0,
            'annotationid' => $this->flexbook->id,
            'contextid' => $this->flexbook->contextid,
            'cmid' => $this->flexbook->cmid,
            'courseid' => $this->flexbook->courseid,
            'type' => 'richtext',
            'title' => 'New',
            'content' => ['text' => '<p>Body</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'audiofile' => 0,
            'intg1' => 0,
            'completiontracking' => 'none',
            'xp' => 0,
            'timestamp' => $timestamp,
            'hascompletion' => 0,
            '_qf__ivplugin_richtext_fbform' => 1,
        ];
        \ivplugin_richtext\fbform::mock_submit($submitted);
        $form = new \ivplugin_richtext\fbform(null, null, 'post', '', null, true, $submitted, true);
        return (int) $form->process_dynamic_submission()->id;
    }

    /**
     * Paste pages into the activity.
     *
     * @param \stdClass[] $items The pages, as copied.
     * @return int[] The new ids.
     */
    private function paste(array $items): array {
        $copied = util::import_items(
            $items[0]->courseid,
            $this->flexbook->courseid,
            $this->flexbook->cmid,
            $items[0]->cmid,
            $this->flexbook->id,
            array_map(fn($item) => clone $item, $items),
            $this->flexbook->contextid
        );
        return array_map(fn($item) => (int) $item->id, $copied);
    }

    /**
     * Run something no lock is available to.
     *
     * @param callable $action What to run.
     * @return void
     */
    private function assert_refused_without_locks(callable $action): void {
        global $CFG;
        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            $action();
            $this->fail('The order without its lock should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('savelocktimeout', $e->errorcode);
        } finally {
            unset($CFG->lock_factory);
        }
    }

    /**
     * The form's save names the page in the order: at the end, or on top when it is out of the order.
     *
     * @return void
     */
    public function test_a_page_added_with_the_form_is_in_the_order(): void {
        $first = $this->add_page();
        $second = $this->add_page();
        $global = $this->add_page(-1);

        $this->assertSame([$global, $first, $second], $this->order());

        $this->assert_refused_without_locks(fn() => $this->add_page());
        $this->assertSame([$first, $second, $global], $this->pages(), 'A refused page is not left behind.');
        $this->assertCount(3, util::get_cached_items($this->flexbook->cmid));
    }

    /**
     * A duplicate follows its original, and a refused one leaves neither a row nor its files.
     *
     * @return void
     */
    public function test_a_duplicate_is_in_the_order(): void {
        $first = $this->create_item($this->flexbook);
        $second = $this->create_item($this->flexbook);
        util::append_to_sequence($this->flexbook->id, [$first->id, $second->id]);
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $this->flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $first->id,
            'filepath' => '/',
            'filename' => 'page.txt',
        ], 'hello');

        $copy = (int) util::copy_item($first->id, $this->flexbook->contextid)->id;

        $this->assertSame([$first->id, $copy, $second->id], $this->order());
        $files = fn() => count($fs->get_area_files($this->flexbook->contextid, 'mod_flexbook', 'content', false, 'id', false));
        $this->assertSame(2, $files());

        $this->assert_refused_without_locks(fn() => util::copy_item($first->id, $this->flexbook->contextid));
        $this->assertSame([$first->id, $second->id, $copy], $this->pages());
        $this->assertSame(2, $files());
    }

    /**
     * A paste that cannot write the order leaves neither rows nor files.
     *
     * @return void
     */
    public function test_a_refused_paste_leaves_nothing(): void {
        $source = $this->create_flexbook();
        $items = [$this->create_item($source), $this->create_item($source)];
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $source->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'content',
            'itemid' => $items[0]->id,
            'filepath' => '/',
            'filename' => 'page.txt',
        ], 'hello');

        $this->assert_refused_without_locks(fn() => $this->paste($items));
        $this->assertSame([], $this->pages());
        $this->assertTrue($fs->is_area_empty($this->flexbook->contextid, 'mod_flexbook', 'content'));
        $this->assertSame([], util::get_cached_items($this->flexbook->cmid));

        // The control: with the lock the same paste lands whole.
        $pasted = $this->paste($items);
        $this->assertCount(2, $pasted);
        $this->assertSame($pasted, $this->order());
        $this->assertFalse($fs->is_area_empty($this->flexbook->contextid, 'mod_flexbook', 'content'));
    }

    /**
     * A target that was not pasted is emptied; one that was, or that is in this book already, is kept.
     *
     * @return void
     */
    public function test_a_pasted_page_jumps_only_to_pages_of_its_book(): void {
        global $DB, $PAGE;
        $source = $this->create_flexbook();
        $left = $this->create_item($source);
        $jumping = $this->create_item($source, ['advanced' => json_encode([
            'jumpto' => '@@ANNOID#' . $left->id,
            'backto' => 'previouslyviewed',
            'jumptopass' => (string) $left->id,
            'jumptofail' => 'endscreen',
            'locked' => 0,
        ])]);
        $targets = function (int $id) use ($DB): array {
            $stored = json_decode($DB->get_field('flexbook_items', 'advanced', ['id' => $id], MUST_EXIST), true);
            return [$stored['jumpto'], $stored['backto'], $stored['jumptopass'], $stored['jumptofail'], $stored['locked']];
        };

        // Alone, its target stays in the other book.
        [$alone] = $this->paste([$jumping]);
        $this->assertSame(['', 'previouslyviewed', '', 'endscreen', 0], $targets($alone));

        // With its target, it follows the copy.
        [$newleft, $both] = $this->paste([$left, $jumping]);
        $this->assertSame('@@ANNOID#' . $newleft, $targets($both)[0]);

        // Back into the book it came from, on that book's own page, the target is still there.
        $PAGE = new \moodle_page();
        $this->flexbook = $source;
        [$again] = $this->paste([$jumping]);
        $this->assertSame('@@ANNOID#' . $left->id, $targets($again)[0]);
    }

    /**
     * The editor goes on with the rows a paste answers with, so they are the stored ones, their targets included.
     *
     * @return void
     */
    public function test_a_paste_answers_with_the_targets_it_stored(): void {
        global $DB;
        $source = $this->create_flexbook();
        $target = $this->create_item($source);
        $placeholder = '@@ANNOID#' . $target->id;
        $jumping = $this->create_item($source, [
            'content' => $placeholder,
            'text1' => $placeholder,
            'char1' => $placeholder,
            'advanced' => json_encode(['jumpto' => $placeholder]),
        ]);

        $copied = util::import_items(
            $source->courseid,
            $this->flexbook->courseid,
            $this->flexbook->cmid,
            $source->cmid,
            $this->flexbook->id,
            [clone $jumping, clone $target],
            $this->flexbook->contextid
        );

        [$newjumping, $newtarget] = $copied;
        $this->assertSame('@@ANNOID#' . $newtarget->id, json_decode($newjumping->advanced)->jumpto);
        $stored = $DB->get_record('flexbook_items', ['id' => $newjumping->id], '*', MUST_EXIST);
        foreach (['content', 'advanced', 'text1', 'char1'] as $field) {
            $this->assertSame($stored->$field, $newjumping->$field, $field);
        }
    }
}

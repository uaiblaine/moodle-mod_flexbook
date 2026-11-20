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
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');

/**
 * The `public` file area is served without a login, so no copy path may carry it.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\util::class, 'copy_item')]
#[CoversMethod(\mod_flexbook\util::class, 'copy_item_files')]
#[CoversMethod(\mod_flexbook\util::class, 'import_items')]
#[CoversMethod(\mod_flexbook\util::class, 'import_pack_from_draft')]
#[CoversMethod(\mod_flexbook\util::class, 'download_items')]
final class public_area_test extends \advanced_testcase {
    use flexbook_fixture;

    /**
     * Reset after every test and make the item type usable.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_all_contenttypes();
    }

    /**
     * Store one file in an item file area.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $itemid The item id.
     * @param string $area The file area.
     * @param string $name The file name.
     * @return void
     */
    private function put_file(\stdClass $flexbook, int $itemid, string $area, string $name): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => $area,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $name,
        ], 'data ' . $area);
    }

    /**
     * Whether an item has a file in an area.
     *
     * @param \stdClass $flexbook The activity.
     * @param int $itemid The item id.
     * @param string $area The file area.
     * @param string $name The file name.
     * @return bool
     */
    private function has_file(\stdClass $flexbook, int $itemid, string $area, string $name): bool {
        return (bool) get_file_storage()->get_file($flexbook->contextid, 'mod_flexbook', $area, $itemid, '/', $name);
    }

    /**
     * Duplicating an item copies its content file but not its public copy.
     *
     * @return void
     */
    public function test_duplicate_does_not_copy_the_public_area(): void {
        $flexbook = $this->create_flexbook();
        $item = $this->create_item($flexbook);
        $this->put_file($flexbook, (int) $item->id, 'content', 'doc.txt');
        $this->put_file($flexbook, (int) $item->id, 'public', 'doc.txt');

        $copy = util::copy_item($item->id, $flexbook->contextid);

        $this->assertTrue($this->has_file($flexbook, (int) $copy->id, 'content', 'doc.txt'), 'control: content is copied');
        $this->assertFalse($this->has_file($flexbook, (int) $copy->id, 'public', 'doc.txt'));
        $this->assertTrue($this->has_file($flexbook, (int) $item->id, 'public', 'doc.txt'), 'the original keeps its own');
    }

    /**
     * Importing an item into another activity copies its content file but not its public copy.
     *
     * @return void
     */
    public function test_import_does_not_copy_the_public_area(): void {
        global $DB;
        $source = $this->create_flexbook();
        $target = $this->create_flexbook();
        $item = $this->create_item($source);
        $this->put_file($source, (int) $item->id, 'content', 'doc.txt');
        $this->put_file($source, (int) $item->id, 'public', 'doc.txt');

        util::import_items(
            $target->courseid,
            $target->courseid,
            $target->cmid,
            $source->cmid,
            $target->id,
            [$DB->get_record('flexbook_items', ['id' => $item->id], '*', MUST_EXIST)],
            $target->contextid
        );

        $newid = (int) $DB->get_field('flexbook_items', 'id', ['annotationid' => $target->id], MUST_EXIST);
        $this->assertTrue($this->has_file($target, $newid, 'content', 'doc.txt'), 'control: content is copied');
        $this->assertFalse($this->has_file($target, $newid, 'public', 'doc.txt'));
    }

    /**
     * A pack that carries a public file is ingested without it.
     *
     * @return void
     */
    public function test_pack_import_ignores_a_public_entry(): void {
        global $USER;
        $flexbook = $this->create_flexbook();
        $pack = ['format' => 'flexbook', 'version' => 1, 'items' => [[
            'id' => 5,
            'type' => 'richtext',
            'title' => 'Packed',
            'timestamp' => 0,
            'xp' => 0,
            'hascompletion' => 0,
            'files' => [
                ['area' => 'content', 'filename' => 'page.txt', 'formattedfilename' => '$$5$$page.txt', 'itemid' => 5],
                ['area' => 'public', 'filename' => 'open.txt', 'formattedfilename' => '$$5$$open.txt', 'itemid' => 5],
            ],
        ]]];
        $draftitemid = file_get_unused_draft_itemid();
        (new \zip_packer())->archive_to_storage(
            [
                'items.json' => [json_encode($pack)],
                '$$5$$page.txt' => ['content'],
                '$$5$$open.txt' => ['public'],
            ],
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftitemid,
            '/',
            'pack.fbz'
        );

        $result = util::import_pack_from_draft(
            $flexbook->contextid,
            $flexbook->id,
            $flexbook->cmid,
            $flexbook->courseid,
            $draftitemid
        );
        $newid = (int) $result['items'][0]->id;

        $this->assertTrue($this->has_file($flexbook, $newid, 'content', 'page.txt'), 'control: content is ingested');
        $this->assertFalse($this->has_file($flexbook, $newid, 'public', 'open.txt'));
    }

    /**
     * An exported pack lists and archives the content file but no public one.
     *
     * @return void
     */
    public function test_export_carries_no_public_entry(): void {
        global $USER, $DB;
        $flexbook = $this->create_flexbook();
        $item = $this->create_item($flexbook);
        $this->put_file($flexbook, (int) $item->id, 'content', 'doc.txt');
        $this->put_file($flexbook, (int) $item->id, 'public', 'open.txt');

        $url = util::download_items(
            json_encode([$DB->get_record('flexbook_items', ['id' => $item->id], '*', MUST_EXIST)]),
            $flexbook->cmid,
            $flexbook->courseid,
            $flexbook->contextid
        );

        $draftid = (int) explode('/', (string) preg_replace('~^.*/draftfile\.php/\d+/user/draft/~', '', $url))[0];
        $zip = get_file_storage()->get_file(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftid,
            '/',
            $flexbook->cmid . '.fbz'
        );
        $this->assertNotFalse($zip, 'control: the pack was written');
        $dir = make_request_directory();
        $extracted = (new \zip_packer())->extract_to_pathname($zip, $dir);
        $this->assertIsArray($extracted);
        $this->assertArrayHasKey('$$' . $item->id . '$$doc.txt', $extracted, 'control: the content file is archived');
        $this->assertArrayNotHasKey('$$' . $item->id . '$$open.txt', $extracted);

        $listed = json_decode(file_get_contents($dir . '/items.json'), true)['items'][0]['files'];
        $this->assertSame(['content'], array_column($listed, 'area'), 'only the content area is listed');
    }
}

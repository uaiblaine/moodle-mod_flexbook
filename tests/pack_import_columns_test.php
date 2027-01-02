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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/unavailable_lock_factory.php');

/**
 * A .fbz pack is an uploaded file: only the installed columns are read from it and the server owns the rest.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\util::import_pack_from_draft
 * @covers     \mod_flexbook\util::pack_item_record
 * @covers     \mod_flexbook\util::pack_limits
 * @covers     \mod_flexbook\util::require_pack_within_limits
 */
final class pack_import_columns_test extends \advanced_testcase {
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
     * Upload a pack made of the given rows and import it into an activity.
     *
     * @param \stdClass $flexbook The destination activity.
     * @param array $rows The rows of items.json.
     * @param array $extra Further archive entries, name => [content].
     * @return array The import result.
     */
    private function import_rows(\stdClass $flexbook, array $rows, array $extra = []): array {
        global $USER;
        $pack = ['format' => 'flexbook', 'version' => 1, 'items' => $rows];
        $draftitemid = file_get_unused_draft_itemid();
        (new \zip_packer())->archive_to_storage(
            ['items.json' => [json_encode($pack)]] + $extra,
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftitemid,
            '/',
            'pack.fbz'
        );
        return util::import_pack_from_draft(
            $flexbook->contextid,
            $flexbook->id,
            $flexbook->cmid,
            $flexbook->courseid,
            $draftitemid
        );
    }

    /**
     * A well-formed row used by every test.
     *
     * @param array $extra Keys to add or replace.
     * @return array
     */
    private function row(array $extra = []): array {
        return $extra + [
            'id' => 5,
            'type' => 'richtext',
            'title' => 'Packed',
            'timestamp' => 12.5,
            'xp' => 3,
            'hascompletion' => 1,
            'content' => '<p>Body</p>',
        ];
    }

    /**
     * A normal pack round-trips: the columns it names are stored as written.
     *
     * @return void
     */
    public function test_a_normal_pack_round_trips(): void {
        global $DB;
        $flexbook = $this->create_flexbook();
        $result = $this->import_rows($flexbook, [$this->row()]);

        $this->assertCount(1, $result['items']);
        $this->assertSame(0, $result['rejected']);
        $record = $DB->get_record('flexbook_items', ['id' => $result['items'][0]->id], '*', MUST_EXIST);
        $this->assertSame('Packed', $record->title);
        $this->assertSame('<p>Body</p>', $record->content);
        $this->assertEquals(12.5, (float) $record->timestamp);
        $this->assertSame(3, (int) $record->xp);
        $this->assertSame(1, (int) $record->hascompletion);
        $this->assertSame('richtext', $record->type);
    }

    /**
     * A column this version does not have (a newer pack) is dropped and the row is kept.
     *
     * @return void
     */
    public function test_an_unknown_future_column_is_dropped_and_the_row_kept(): void {
        global $DB;
        $flexbook = $this->create_flexbook();
        $result = $this->import_rows($flexbook, [$this->row(['futurecolumn' => 'x', 'another' => ['a' => 1]])]);

        $this->assertCount(1, $result['items']);
        $this->assertSame(0, $result['rejected']);
        $record = $DB->get_record('flexbook_items', ['id' => $result['items'][0]->id], '*', MUST_EXIST);
        $this->assertSame('Packed', $record->title);
        $this->assertObjectNotHasProperty('futurecolumn', $record);
        $this->assertObjectNotHasProperty('futurecolumn', $result['items'][0]);
        $this->assertObjectNotHasProperty('another', $result['items'][0]);
    }

    /**
     * Every column the server owns is rewritten whatever the pack says.
     *
     * @return void
     */
    public function test_server_owned_columns_are_overridden(): void {
        global $DB;
        $flexbook = $this->create_flexbook();
        $other = $this->create_flexbook();
        $existing = $this->create_item($other);
        $before = time();

        $result = $this->import_rows($flexbook, [$this->row([
            'id' => (int) $existing->id,
            'courseid' => (int) $other->courseid,
            'cmid' => (int) $other->cmid,
            'annotationid' => (int) $other->id,
            'contextid' => (int) $other->contextid,
            'timecreated' => 1,
            'timemodified' => 1,
            'contentid' => 99,
        ])]);

        $newid = (int) $result['items'][0]->id;
        $this->assertNotEquals((int) $existing->id, $newid);
        $record = $DB->get_record('flexbook_items', ['id' => $newid], '*', MUST_EXIST);
        $this->assertSame((int) $flexbook->courseid, (int) $record->courseid);
        $this->assertSame((int) $flexbook->cmid, (int) $record->cmid);
        $this->assertSame((int) $flexbook->id, (int) $record->annotationid);
        $this->assertSame((int) $flexbook->contextid, (int) $record->contextid);
        $this->assertGreaterThanOrEqual($before, (int) $record->timecreated);
        $this->assertGreaterThanOrEqual($before, (int) $record->timemodified);
        $this->assertNull($record->contentid);
        // The other activity's row was not touched.
        $this->assertSame((int) $other->id, (int) $DB->get_field('flexbook_items', 'annotationid', ['id' => $existing->id]));
    }

    /**
     * A row whose value cannot be stored is skipped and counted; its neighbours import.
     *
     * @return void
     */
    public function test_a_row_with_an_unstorable_value_is_skipped_and_counted(): void {
        global $DB;
        $flexbook = $this->create_flexbook();
        $result = $this->import_rows($flexbook, [
            $this->row(['id' => 1, 'hascompletion' => 'lots']),
            $this->row(['id' => 2, 'title' => ['nested']]),
            $this->row(['id' => 3, 'title' => 'Kept']),
            $this->row(['id' => 4, 'xp' => 'lots']),
        ]);

        $this->assertSame(3, $result['rejected']);
        $this->assertCount(1, $result['items']);
        $this->assertSame(1, $DB->count_records('flexbook_items', ['annotationid' => $flexbook->id]));
        $this->assertSame('Kept', $result['items'][0]->title);
    }

    /**
     * Control: a type that is not usable is skipped, as before, and is not counted as rejected.
     *
     * @return void
     */
    public function test_a_type_that_is_not_installed_is_skipped(): void {
        global $DB;
        $flexbook = $this->create_flexbook();
        $result = $this->import_rows($flexbook, [
            $this->row(['id' => 1, 'type' => 'notinstalled']),
            $this->row(['id' => 2]),
        ]);

        $this->assertCount(1, $result['items']);
        $this->assertSame(0, $result['rejected']);
        $this->assertSame(1, $DB->count_records('flexbook_items', ['annotationid' => $flexbook->id]));
    }

    /**
     * A value longer than its char column, or out of range for its numeric one, rejects the row.
     *
     * @return void
     */
    public function test_a_value_that_does_not_fit_its_column_is_rejected(): void {
        global $DB;
        $flexbook = $this->create_flexbook();
        $result = $this->import_rows($flexbook, [
            $this->row(['id' => 1, 'title' => str_repeat('a', 256)]),
            $this->row(['id' => 2, 'hascompletion' => 1.0e19]),
            $this->row(['id' => 3, 'xp' => 1000000000]),
            $this->row(['id' => 4, 'title' => str_repeat('é', 255), 'xp' => 99999999.99]),
        ]);

        $this->assertSame(3, $result['rejected']);
        $this->assertCount(1, $result['items']);
        $this->assertSame(1, $DB->count_records('flexbook_items', ['annotationid' => $flexbook->id]));
        $this->assertSame(255, \core_text::strlen($result['items'][0]->title), 'control: the largest fitting row imports');
    }

    /**
     * An import that fails after its rows were written leaves no rows, no files, no content bank entry
     * and nothing of the unpacked archive.
     *
     * @return void
     */
    public function test_a_failed_import_leaves_nothing_behind(): void {
        global $CFG, $DB;
        $h5p = $CFG->dirroot . '/h5p/tests/fixtures/basic_essay.h5p';
        if (!file_exists($h5p)) {
            $this->markTestSkipped('The core H5P fixture is not available.');
        }
        $flexbook = $this->create_flexbook();
        $fs = get_file_storage();
        $coursecontextid = \context_course::instance($flexbook->courseid)->id;
        $rows = [
            $this->row(['files' => [
                ['area' => 'content', 'filename' => 'page.txt', 'formattedfilename' => '$$5$$page.txt', 'itemid' => 5],
            ]]),
            $this->row(['id' => 6, 'type' => 'contentbank', 'files' => [
                ['area' => 'content', 'filename' => 'essay.h5p', 'formattedfilename' => '$$6$$essay.h5p', 'itemid' => 6],
            ]]),
        ];
        $extra = ['$$5$$page.txt' => ['hello'], '$$6$$essay.h5p' => [file_get_contents($h5p)]];

        $CFG->lock_factory = unavailable_lock_factory::class;
        try {
            $this->import_rows($flexbook, $rows, $extra);
            $this->fail('The sequence write without its lock should have failed the import.');
        } catch (\moodle_exception $e) {
            $this->assertSame('savelocktimeout', $e->errorcode);
        }
        unset($CFG->lock_factory);

        $this->assertSame(0, $DB->count_records('flexbook_items', ['annotationid' => $flexbook->id]));
        $this->assertSame(0, $DB->count_records('contentbank_content', ['contextid' => $coursecontextid]));
        $this->assertSame(['pack.fbz'], $this->draft_files(), 'the unpacked files were left in the importer\'s drafts');
        $this->assertTrue($fs->is_area_empty($flexbook->contextid, 'mod_flexbook', 'content'), 'No item file is left.');
        $this->assertTrue($fs->is_area_empty($coursecontextid, 'contentbank', 'public'), 'No content bank file is left.');

        // Control: with the lock available the same pack imports, one content bank entry included.
        $result = $this->import_rows($flexbook, $rows, $extra);
        $this->assertCount(2, $result['items']);
        $this->assertSame(1, $DB->count_records('contentbank_content', ['contextid' => $coursecontextid]));
        $this->assertFalse($fs->is_area_empty($flexbook->contextid, 'mod_flexbook', 'content'));
    }

    /**
     * The names of the files in the current user's draft areas.
     *
     * @return array
     */
    private function draft_files(): array {
        global $DB, $USER;
        return array_values($DB->get_fieldset_select(
            'files',
            'filename',
            "contextid = :contextid AND component = 'user' AND filearea = 'draft' AND filename <> '.'",
            ['contextid' => \context_user::instance($USER->id)->id]
        ));
    }

    /**
     * An import unpacks into an area of its own, as the importer's files, and removes it.
     *
     * What another import of the same activity has unpacked meanwhile, where this one used to unpack too, is
     * neither read nor deleted. The control is the import itself, whose file lands and belongs to the importer.
     *
     * @return void
     */
    public function test_an_import_keeps_to_its_own_unpacked_files(): void {
        $flexbook = $this->create_flexbook();
        $teacher = $this->getDataGenerator()->create_and_enrol(get_course($flexbook->courseid), 'editingteacher');
        $fs = get_file_storage();
        $other = [
            'contextid' => $flexbook->contextid,
            'component' => 'mod_flexbook',
            'filearea' => 'unpacked',
            'itemid' => $flexbook->cmid,
            'filepath' => '/',
            'filename' => '$$5$$other.txt',
        ];
        $fs->create_file_from_string($other, 'another import');
        $this->setUser($teacher);

        $result = $this->import_rows($flexbook, [$this->row(['files' => [
            ['area' => 'content', 'filename' => 'page.txt', 'formattedfilename' => '$$5$$page.txt'],
            ['area' => 'content', 'filename' => 'other.txt', 'formattedfilename' => '$$5$$other.txt'],
        ]])], ['$$5$$page.txt' => ['mine']]);

        $itemid = (int) $result['items'][0]->id;
        $file = $fs->get_file($flexbook->contextid, 'mod_flexbook', 'content', $itemid, '/', 'page.txt');
        $this->assertNotFalse($file, 'control: the file of the pack was not imported');
        $this->assertSame('mine', $file->get_content());
        $this->assertSame((int) $teacher->id, (int) $file->get_userid(), 'the file is not the importer\'s');
        $this->assertFalse(
            $fs->file_exists($flexbook->contextid, 'mod_flexbook', 'content', $itemid, '/', 'other.txt'),
            'a file another import unpacked was read'
        );
        $this->assertTrue($fs->file_exists(...array_values($other)), 'a file another import unpacked was deleted');
        $this->assertSame(['pack.fbz'], $this->draft_files(), 'the unpacked files were left behind');
    }

    /**
     * A file that is no pack leaves nothing of what it unpacked to; the same archive with its list imports.
     *
     * @return void
     */
    public function test_a_refused_pack_leaves_nothing_unpacked(): void {
        global $USER;
        $flexbook = $this->create_flexbook();
        $draftitemid = file_get_unused_draft_itemid();
        (new \zip_packer())->archive_to_storage(
            ['page.txt' => ['hello']],
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftitemid,
            '/',
            'pack.fbz'
        );

        try {
            util::import_pack_from_draft($flexbook->contextid, $flexbook->id, $flexbook->cmid, $flexbook->courseid, $draftitemid);
            $this->fail('An archive without items.json was imported.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidpack', $e->errorcode);
        }
        $this->assertSame(['pack.fbz'], $this->draft_files(), 'the refused archive stayed unpacked');

        // Control: the importer may import here.
        $this->assertCount(1, $this->import_rows($flexbook, [$this->row()], ['page.txt' => ['hello']])['items']);
    }

    /**
     * Two content bank interactions of one pack whose items share a file name are both imported.
     *
     * The export keeps the packed files apart by a prefix and gives each item its own file name back, which two
     * items of one activity can share.
     *
     * @return void
     */
    public function test_two_items_sharing_a_file_name_are_both_imported(): void {
        global $CFG, $DB;
        $h5p = file_get_contents($CFG->dirroot . '/h5p/tests/fixtures/filltheblanks.h5p');
        $flexbook = $this->create_flexbook();
        $item = fn(int $id) => $this->row(['id' => $id, 'type' => 'contentbank', 'files' => [
            ['area' => 'content', 'filename' => 'blanks.h5p', 'formattedfilename' => '$$' . $id . '$$blanks.h5p'],
        ]]);

        $result = $this->import_rows($flexbook, [$item(5), $item(6)], [
            '$$5$$blanks.h5p' => [$h5p],
            '$$6$$blanks.h5p' => [$h5p],
        ]);

        $this->assertCount(2, $result['items']);
        $contentids = $DB->get_fieldset_select('flexbook_items', 'contentid', 'annotationid = ?', [$flexbook->id]);
        $this->assertCount(2, array_unique(array_filter($contentids)), 'each interaction names an item of its own');
        $this->assertSame(2, $DB->count_records('contentbank_content', [
            'contextid' => \context_course::instance($flexbook->courseid)->id,
            'name' => 'blanks.h5p',
        ]));
    }

    /**
     * A pack over either limit, or one whose directory cannot be read, is refused before anything is unpacked.
     *
     * @return void
     */
    public function test_a_pack_over_the_limits_is_refused_before_unpacking(): void {
        global $DB, $USER;
        $flexbook = $this->create_flexbook();
        $usercontextid = \context_user::instance($USER->id)->id;
        $draft = function (array $extra) use ($usercontextid): int {
            $draftitemid = file_get_unused_draft_itemid();
            $pack = json_encode(['format' => 'flexbook', 'version' => 1, 'items' => [$this->row()]]);
            (new \zip_packer())->archive_to_storage(
                ['items.json' => [$pack]] + $extra,
                $usercontextid,
                'user',
                'draft',
                $draftitemid,
                '/',
                'pack.fbz'
            );
            return $draftitemid;
        };
        $broken = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => $usercontextid,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $broken,
            'filepath' => '/',
            'filename' => 'pack.fbz',
        ], 'no archive');
        // Three entries and a thousand bytes, instead of what a real book needs.
        $limited = new class extends util {
            /**
             * Limits a test pack can go over.
             *
             * @param int $packsize The size of the pack.
             * @return int[]
             */
            protected static function pack_limits(int $packsize): array {
                return [3, 1000];
            }
        };
        $import = fn(int $draftitemid) => $limited::import_pack_from_draft(
            $flexbook->contextid,
            $flexbook->id,
            $flexbook->cmid,
            $flexbook->courseid,
            $draftitemid
        );
        // Compresses to a few bytes, so only its declared size gives it away.
        $large = ['large.txt' => [str_repeat('a', 1001)]];
        $many = ['a.txt' => ['a'], 'b.txt' => ['b'], 'c.txt' => ['c']];
        $cases = [[$draft($large), 'packtoolarge'], [$draft($many), 'packtoolarge'], [$broken, 'invalidpack']];
        foreach ($cases as [$draftitemid, $code]) {
            // Written last, so a file left by the refusal is told from one that was there.
            $before = (int) $DB->get_field_sql('SELECT MAX(id) FROM {files}');
            try {
                $import($draftitemid);
                $this->fail("Imported a pack that should be refused with {$code}");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
            $this->assertSame($before, (int) $DB->get_field_sql('SELECT MAX(id) FROM {files}'), 'nothing was unpacked');
        }
        $this->resetDebugging();
        $this->assertSame(0, $DB->count_records('flexbook_items'));

        $result = $import($draft(['a.txt' => ['a'], 'b.txt' => ['b']]));
        $this->assertCount(1, $result['items'], 'the control: a pack at the limit');
    }

    /**
     * The limits leave room for a book of many files and for a long video.
     *
     * @return void
     */
    public function test_the_limits_follow_the_size_of_the_pack(): void {
        $limits = new \ReflectionMethod(util::class, 'pack_limits');
        [$entries, $small] = $limits->invoke(null, 1000);
        $this->assertGreaterThanOrEqual(5000, $entries);
        $this->assertSame(500 * 1024 * 1024, $small);
        // A video does not compress: a pack of 2 GB unpacks to about as much.
        $this->assertGreaterThan(2 * 1024 ** 3, $limits->invoke(null, 2 * 1024 ** 3)[1]);
    }

    /**
     * A file whose directory cannot be listed is refused by the size rule itself, before anything is unpacked.
     *
     * The rule is asked directly: an import of the same file fails later anyway, for want of its list of items, with
     * the same code. The control is a file that can be listed.
     *
     * @return void
     */
    public function test_a_pack_that_cannot_be_listed_is_refused(): void {
        global $USER;
        $record = [
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
        ];
        $fs = get_file_storage();
        $broken = $fs->create_file_from_string($record + ['filename' => 'broken.fbz'], 'no archive');
        $packer = new \zip_packer();
        $good = $packer->archive_to_storage(['items.json' => ['{}']], ...array_values($record + ['filename' => 'good.fbz']));
        $this->assertFalse($broken->list_files($packer), 'precondition: it cannot be listed');
        $this->resetDebugging();

        $rule = new \ReflectionMethod(util::class, 'require_pack_within_limits');
        $rule->invoke(null, $good, $packer);
        try {
            $rule->invoke(null, $broken, $packer);
            $this->fail('A file that cannot be listed passed the size rule.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidpack', $e->errorcode);
        }
        // The packer says what it could not open.
        $this->resetDebugging();
    }
}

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

/**
 * Tests that a draft upload never deletes a file and is refused before anything is written.
 *
 * The refusal tests count the files in the user's draft area before and after: without that
 * control an exception could come from a broken fixture and the test would still pass.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\draft_upload
 *
 * The coverage metadata stays in this docblock because the plugin still supports Moodle 4.5,
 * where moodle-cs cannot see PHP attributes.
 */
final class draft_upload_test extends \advanced_testcase {
    /**
     * Write a small source file in a request directory.
     *
     * @param string $content File content.
     * @return string Path of the file.
     */
    private function make_source(string $content): string {
        $path = make_request_directory() . '/source.bin';
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * Call the protected storing half of the upload, as store_uploaded_file() does after its checks.
     *
     * @param int $contextid Module context id.
     * @param int $draftitemid Draft item id, or 0.
     * @param string $pathname Source file.
     * @param string $filename File name.
     * @return array The result of draft_upload::store_file().
     */
    private function store(int $contextid, int $draftitemid, string $pathname, string $filename): array {
        $method = new \ReflectionMethod(draft_upload::class, 'store_file');
        return $method->invoke(null, $contextid, $draftitemid, '/', $pathname, $filename);
    }

    /**
     * Count the files in a user's draft area, directories excluded.
     *
     * @param int $userid User id.
     * @return int Number of files.
     */
    private function count_draft_files(int $userid): int {
        global $DB;

        $usercontext = \context_user::instance($userid);
        return $DB->count_records_select(
            'files',
            "contextid = :contextid AND component = 'user' AND filearea = 'draft' AND filename <> '.'",
            ['contextid' => $usercontext->id]
        );
    }

    /**
     * A second upload of the same name into the same draft item keeps the first file.
     *
     * @return void
     */
    public function test_same_name_in_a_reused_draft_item_gets_a_unique_name(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $contextid = (int) \context_module::instance($flexbook->cmid)->id;

        $first = $this->store($contextid, 0, $this->make_source('first'), 'image.png');
        $second = $this->store($contextid, (int) $first['itemid'], $this->make_source('second'), 'image.png');

        $this->assertSame((int) $first['itemid'], (int) $second['itemid']);
        $this->assertSame('image.png', $first['filename']);
        $this->assertNotSame('image.png', $second['filename']);
        $this->assertStringEndsWith($first['filename'], rawurldecode($first['url']));
        $this->assertStringEndsWith($second['filename'], rawurldecode($second['url']));

        $usercontextid = (int) \context_user::instance($teacher->id)->id;
        $fs = get_file_storage();
        $kept = $fs->get_file($usercontextid, 'user', 'draft', (int) $first['itemid'], '/', 'image.png');
        $this->assertNotFalse($kept);
        $this->assertSame('first', $kept->get_content());
        $added = $fs->get_file($usercontextid, 'user', 'draft', (int) $first['itemid'], '/', $second['filename']);
        $this->assertNotFalse($added);
        $this->assertSame('second', $added->get_content());
    }

    /**
     * Draft item 0 allocates a fresh item and keeps the name as given.
     *
     * @return void
     */
    public function test_new_draft_item_keeps_the_name(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $contextid = (int) \context_module::instance($flexbook->cmid)->id;

        $result = $this->store($contextid, 0, $this->make_source('data'), 'image.png');

        $this->assertGreaterThan(0, (int) $result['itemid']);
        $this->assertSame('image.png', $result['filename']);
    }

    /**
     * A student without mod/flexbook:edit is refused before any file is written.
     *
     * @return void
     */
    public function test_user_without_edit_capability_is_refused(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $flexbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $contextid = (int) \context_module::instance($flexbook->cmid)->id;
        $source = $this->make_source('data');

        $before = $this->count_draft_files((int) $student->id);
        try {
            $this->store($contextid, 0, $source, 'image.png');
            $this->fail('A student must not be able to upload.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermission', $e->errorcode);
        }
        $this->assertSame($before, $this->count_draft_files((int) $student->id));

        // Control: the same call succeeds for a user who may edit.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $teacherbefore = $this->count_draft_files((int) $teacher->id);
        $this->store($contextid, 0, $source, 'image.png');
        $this->assertSame($teacherbefore + 1, $this->count_draft_files((int) $teacher->id));
    }

    /**
     * A context that is not a Flexbook module is refused.
     *
     * @return void
     */
    public function test_non_module_context_is_refused(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setAdminUser();
        $coursecontextid = (int) \context_course::instance($course->id)->id;

        $before = $this->count_draft_files((int) get_admin()->id);
        try {
            $this->store($coursecontextid, 0, $this->make_source('data'), 'image.png');
            $this->fail('A course context must be refused.');
        } catch (\moodle_exception $e) {
            // The admin holds the capability there, so only the level check can refuse; without it the
            // course module lookup would throw a different exception and a bare expectException passes.
            $this->assertSame('invalidcontext', $e->errorcode);
        }
        $this->assertSame($before, $this->count_draft_files((int) get_admin()->id));
    }
}

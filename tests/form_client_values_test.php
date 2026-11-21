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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The interaction form takes no id, context or type from what the browser posts.
 *
 * Two channels carry them: the hidden inputs, and the advanced JSON the editor sends on the display
 * leg, whose keys used to be merged over the derived values. Each test pairs the refusal with a
 * control showing the same call does what the author meant.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_flexbook\form\base_form::class)]
final class form_client_values_test extends \advanced_testcase {
    /** @var \stdClass The activity the actor edits. */
    private $own;

    /** @var \stdClass An activity in a course the actor has no role in. */
    private $foreign;

    /**
     * Two activities in two courses, and an editing teacher of the first only.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // A save refuses a type the stored list leaves out, so the suite must not depend on the site's list.
        set_config('enablecontenttypes', \mod_flexbook\local\installed_contenttypes::get_default_enabled(), 'mod_flexbook');
        $generator = $this->getDataGenerator();
        $owncourse = $generator->create_course();
        $foreigncourse = $generator->create_course();
        $this->own = $this->create_activity((int) $owncourse->id);
        $this->foreign = $this->create_activity((int) $foreigncourse->id);
        $this->setUser($generator->create_and_enrol($owncourse, 'editingteacher'));
    }

    /**
     * A Flexbook with one richtext interaction that has an audio file in its itext1 area.
     *
     * @param int $courseid The course.
     * @return \stdClass instance, course module, context and item, plus the audio file's name.
     */
    private function create_activity(int $courseid): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_flexbook');
        $instance = $generator->create_instance(['course' => $courseid]);
        $cm = get_coursemodule_from_instance('flexbook', $instance->id, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $item = $generator->create_item($instance, ['type' => 'richtext', 'completiontracking' => 'none', 'xp' => 0]);
        $filename = 'audio' . $instance->id . '.mp3';
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_flexbook',
            'filearea' => 'itext1',
            'itemid' => $item->id,
            'filepath' => '/',
            'filename' => $filename,
        ], 'audio bytes');
        return (object) [
            'instance' => $instance,
            'cm' => $cm,
            'context' => $context,
            'item' => $item,
            'filename' => $filename,
        ];
    }

    /**
     * Build the richtext Flexbook form the way core_form_dynamic_form does.
     *
     * @param array $data The form data the browser sends.
     * @return \ivplugin_richtext\fbform
     */
    private function build(array $data): \ivplugin_richtext\fbform {
        return new \ivplugin_richtext\fbform(null, null, 'post', '', null, true, $data, true);
    }

    /**
     * The advanced JSON naming the foreign interaction's id and context, plus one ordinary key.
     *
     * @return string
     */
    private function forged_advanced(): string {
        return json_encode([
            'id' => (int) $this->foreign->item->id,
            'contextid' => (int) $this->foreign->context->id,
            'annotationid' => (int) $this->foreign->instance->id,
            'cmid' => (int) $this->foreign->cm->id,
            'courseid' => (int) $this->foreign->instance->course,
            'type' => 'iframe',
            'autolaunch' => 0,
        ]);
    }

    /**
     * The file names in a draft area of the current user.
     *
     * @param int $draftid The draft item id.
     * @return string[]
     */
    private function draft_filenames(int $draftid): array {
        global $USER;
        $files = get_file_storage()->get_area_files(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftid,
            'filename',
            false
        );
        return array_values(array_map(fn($file) => $file->get_filename(), $files));
    }

    /**
     * Editing, the advanced JSON cannot point the draft area at another activity's interaction.
     *
     * @return void
     */
    public function test_advanced_json_cannot_name_the_files_copied_on_edit(): void {
        $form = $this->build([
            'id' => (int) $this->own->item->id,
            'annotationid' => (int) $this->own->instance->id,
            'advanced' => $this->forged_advanced(),
        ]);

        $data = $form->set_data_default();

        $this->assertSame((int) $this->own->item->id, (int) $data->id);
        $this->assertSame((int) $this->own->context->id, (int) $data->contextid);
        $this->assertSame((int) $this->own->instance->id, (int) $data->annotationid);
        $this->assertSame((int) $this->own->cm->id, (int) $data->cmid);
        $this->assertSame((int) $this->own->instance->course, (int) $data->courseid);
        $this->assertSame('richtext', $data->type);
        // Control: the JSON was read, so the keys above were refused rather than never merged.
        $this->assertSame(0, (int) $data->autolaunch);

        $data = \ivplugin_richtext\helper::prepare_editor_data($data, 'mod_flexbook', $form);
        $names = $this->draft_filenames((int) $data->audiofile);
        $this->assertContains($this->own->filename, $names, 'the own audio file is missing from the draft area');
        $this->assertNotContains($this->foreign->filename, $names, 'a foreign interaction\'s file was copied');
    }

    /**
     * Creating, the advanced JSON cannot turn the new interaction into the foreign one.
     *
     * Without course defaults the posted JSON is merged on this leg too.
     *
     * @return void
     */
    public function test_advanced_json_cannot_name_the_files_copied_on_create(): void {
        $form = $this->build([
            'id' => 0,
            'annotationid' => (int) $this->own->instance->id,
            'advanced' => $this->forged_advanced(),
        ]);

        $data = $form->set_data_default();

        $this->assertSame(0, (int) $data->id);
        $this->assertSame((int) $this->own->context->id, (int) $data->contextid);
        $this->assertSame('richtext', $data->type);
        // Control: the JSON was read on this leg.
        $this->assertSame(0, (int) $data->autolaunch);

        $data = \ivplugin_richtext\helper::prepare_editor_data($data, 'mod_flexbook', $form);
        $this->assertNotContains($this->foreign->filename, $this->draft_filenames((int) $data->audiofile));
    }

    /**
     * Submit the richtext Flexbook form as the editor's save does.
     *
     * @param array $fields Values that differ from a plain save of the own interaction.
     * @return \stdClass What process_dynamic_submission() returned.
     */
    private function submit(array $fields): \stdClass {
        $submitted = $fields + [
            'id' => (int) $this->own->item->id,
            'annotationid' => (int) $this->own->instance->id,
            'contextid' => (int) $this->own->context->id,
            'cmid' => (int) $this->own->cm->id,
            'courseid' => (int) $this->own->instance->course,
            'type' => 'richtext',
            'title' => 'Saved title',
            'content' => ['text' => '<p>Body</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'audiofile' => 0,
            'intg1' => 0,
            'completiontracking' => 'none',
            'xp' => 0,
            'timestamp' => 0,
            'hascompletion' => 0,
        ];
        $submitted['_qf__ivplugin_richtext_fbform'] = 1;
        \ivplugin_richtext\fbform::mock_submit($submitted);
        return $this->build($submitted)->process_dynamic_submission();
    }

    /**
     * Saving an existing interaction keeps its stored type, whatever type is posted.
     *
     * The control is the title, saved by the same submission.
     *
     * @return void
     */
    public function test_a_forged_type_is_ignored_on_edit(): void {
        global $DB;

        $this->submit(['type' => 'iframe', 'title' => 'Renamed']);

        $row = $DB->get_record('flexbook_items', ['id' => $this->own->item->id], '*', MUST_EXIST);
        $this->assertSame('Renamed', $row->title, 'the submission did not save');
        $this->assertSame('richtext', $row->type, 'the posted type was written');
    }

    /**
     * Creating an interaction takes the type of the form class.
     *
     * @return void
     */
    public function test_a_new_interaction_takes_the_type_of_its_form(): void {
        global $DB;
        $saved = $this->submit(['id' => 0, 'type' => 'iframe']);

        $this->assertNotEquals((int) $this->own->item->id, (int) $saved->id);
        $this->assertSame('richtext', $DB->get_field('flexbook_items', 'type', ['id' => $saved->id]));
    }

    /**
     * A save of a type the site does not enable is refused, on edit and on create.
     *
     * The content types' forms write what get_data() returns without calling the base save, so the
     * refusal has to come from there. The control is the same save while the type is enabled.
     *
     * @return void
     */
    public function test_an_unusable_type_is_refused_on_save(): void {
        global $DB;
        $this->submit(['title' => 'Usable']);
        $this->assertSame(
            'Usable',
            $DB->get_field('flexbook_items', 'title', ['id' => $this->own->item->id]),
            'control: a usable type saves'
        );
        $before = $DB->count_records('flexbook_items', ['annotationid' => $this->own->instance->id]);

        set_config('enablecontenttypes', 'ivplugin_iframe', 'mod_flexbook');
        foreach (['edit' => ['title' => 'Refused'], 'create' => ['id' => 0, 'title' => 'Refused']] as $name => $fields) {
            try {
                $this->submit($fields);
                $this->fail("the {$name} saved a disabled type");
            } catch (\moodle_exception $e) {
                $this->assertSame('contenttypeunknown', $e->errorcode, $name);
            }
        }
        $this->assertSame('Usable', $DB->get_field('flexbook_items', 'title', ['id' => $this->own->item->id]));
        $this->assertSame($before, $DB->count_records('flexbook_items', ['annotationid' => $this->own->instance->id]));
    }
}

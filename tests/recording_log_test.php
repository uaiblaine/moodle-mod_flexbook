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

use mod_flexbook\external\actions;
use mod_flexbook\tests\fixtures\flexbook_fixture;
use mod_flexbook\tests\fixtures\unavailable_lock_factory;
use PHPUnit\Framework\Attributes\CoversMethod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/unavailable_lock_factory.php');

/**
 * Recordings from H5P content, and the log rows that carry them.
 *
 * A recording is a file of the learner's log row for the interaction, and the log's text1 keeps its
 * address as @@PLUGINFILE@@. These tests pin where that file lands, whose row it lands on, and that
 * the two writers which rewrite the address only ever touch a row they wrote themselves.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\external\actions::class, 'upload_recording')]
#[CoversMethod(\mod_flexbook\util::class, 'get_or_create_recording_log')]
#[CoversMethod(\mod_flexbook\util::class, 'save_progress')]
#[CoversMethod(\mod_flexbook\util::class, 'save_log')]
final class recording_log_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var string The start of a WebM file, which is all recording_store checks before storing it. */
    private const WEBM = "\x1A\x45\xDF\xA3" . 'recorded speech';

    /** @var \stdClass The activity under test. */
    private $flexbook;

    /** @var \stdClass Its one interaction. */
    private $item;

    /** @var \stdClass A learner enrolled on it. */
    private $learner;

    /**
     * One activity with one interaction and a learner enrolled on it.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->flexbook = $this->create_flexbook();
        $this->item = $this->create_item($this->flexbook);
        $this->learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->flexbook->courseid, 'student');
        $this->setUser($this->learner);
    }

    /**
     * Upload a recording through the web service.
     *
     * @param \stdClass $item The interaction the recording belongs to.
     * @param \stdClass $posted The activity whose contextid and cmid the request names.
     * @return array The web service result.
     */
    private function upload(\stdClass $item, \stdClass $posted): array {
        return actions::upload_recording(
            $posted->contextid,
            $posted->cmid,
            $item->id,
            'webm',
            base64_encode(self::WEBM)
        );
    }

    /**
     * The recordings stored in one context, across every log row.
     *
     * @param int $contextid The module context id.
     * @return \stored_file[]
     */
    private function recordings_in(int $contextid): array {
        return get_file_storage()->get_area_files($contextid, 'mod_flexbook', 'text1', false, 'id', false);
    }

    /**
     * The interaction decides the activity the file lands in; the posted context decides nothing.
     *
     * @return void
     */
    public function test_the_recording_lands_in_the_interactions_own_activity(): void {
        global $DB;

        $other = $this->create_flexbook();
        $otheritem = $this->create_item($other);
        $this->getDataGenerator()->enrol_user($this->learner->id, $other->courseid, 'student');

        // The request names this activity and an interaction of the other one.
        $result = $this->upload($otheritem, $this->flexbook);

        $log = $DB->get_record(
            'flexbook_log',
            ['userid' => $this->learner->id, 'annotationid' => $otheritem->id],
            '*',
            MUST_EXIST
        );
        $this->assertEquals($other->cmid, $log->cmid);
        $this->assertCount(1, $this->recordings_in($other->contextid));
        $this->assertCount(0, $this->recordings_in($this->flexbook->contextid));
        $this->assertStringContainsString("/{$other->contextid}/mod_flexbook/text1/{$log->id}/", $result['url']);
    }

    /**
     * A guest is refused before anything is written: every guest is the same account.
     *
     * @return void
     */
    public function test_a_guest_is_refused_and_nothing_is_written(): void {
        global $DB;

        $guestenrol = enrol_get_plugin('guest');
        $instance = $DB->get_record('enrol', ['courseid' => $this->flexbook->courseid, 'enrol' => 'guest']);
        if ($instance) {
            $guestenrol->update_status($instance, ENROL_INSTANCE_ENABLED);
        } else {
            $guestenrol->add_instance(get_course($this->flexbook->courseid), ['status' => ENROL_INSTANCE_ENABLED]);
        }
        $this->setGuestUser();

        try {
            $this->upload($this->item, $this->flexbook);
            $this->fail('A guest stored a recording.');
        } catch (\moodle_exception $e) {
            // The precondition: the guest got past the login and capability checks, so this is the guest
            // clause refusing and not the course turning a visitor away.
            $this->assertSame('guestsarenotallowed', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('flexbook_log', ['annotationid' => $this->item->id]));
        $this->assertSame(0, $DB->count_records('flexbook_completion', ['cmid' => $this->flexbook->cmid]));
        $this->assertCount(0, $this->recordings_in($this->flexbook->contextid));
    }

    /**
     * A second recording reuses the learner's row, which is tied to their completion record.
     *
     * @return void
     */
    public function test_a_second_recording_reuses_the_learners_log(): void {
        global $DB;

        $this->upload($this->item, $this->flexbook);
        $this->upload($this->item, $this->flexbook);

        $logs = $DB->get_records('flexbook_log', ['userid' => $this->learner->id, 'annotationid' => $this->item->id]);
        $this->assertCount(1, $logs);
        $log = reset($logs);
        $completion = $DB->get_record(
            'flexbook_completion',
            ['cmid' => $this->flexbook->cmid, 'userid' => $this->learner->id],
            '*',
            MUST_EXIST
        );
        $this->assertEquals($completion->id, $log->completionid);
        $this->assertSame('richtext', $log->char1);
        $this->assertCount(1, $this->recordings_in($this->flexbook->contextid));
    }

    /**
     * The save that follows updates the recording's row and keeps the address as @@PLUGINFILE@@.
     *
     * @return void
     */
    public function test_saving_progress_updates_the_recording_log_and_encodes_its_address(): void {
        global $DB;

        $url = $this->upload($this->item, $this->flexbook)['url'];
        $logid = (int) $DB->get_field('flexbook_log', 'id', ['annotationid' => $this->item->id], MUST_EXIST);

        util::save_progress(
            $this->flexbook->cmid,
            $this->learner->id,
            json_encode([(string) $this->item->id]),
            $this->completion_details($this->item->id, 10, true),
            true,
            'richtext',
            json_encode(['answer' => $url]),
            0,
            0,
            0,
            0,
            0,
            false,
            $this->flexbook->courseid
        );

        $logs = $DB->get_records('flexbook_log', ['annotationid' => $this->item->id]);
        $this->assertSame([$logid], array_map('intval', array_keys($logs)));
        $text = $logs[$logid]->text1;
        $this->assertStringContainsString('@@PLUGINFILE@@', $text);
        $this->assertStringNotContainsString('pluginfile.php', $text);
    }

    /**
     * A log made before the completion is adopted only when it belongs to this activity.
     *
     * @return void
     */
    public function test_saving_progress_adopts_only_this_activitys_orphan_log(): void {
        global $DB;

        $second = $this->create_item($this->flexbook);
        $orphan = function (\stdClass $item, int $cmid) use ($DB): int {
            return (int) $DB->insert_record('flexbook_log', (object) [
                'userid' => $this->learner->id,
                'annotationid' => $item->id,
                'cmid' => $cmid,
                'completionid' => null,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        };
        $save = function (\stdClass $item): void {
            util::save_progress(
                $this->flexbook->cmid,
                $this->learner->id,
                json_encode([(string) $item->id]),
                $this->completion_details($item->id, 10, true),
                true,
                'richtext',
                'the answer',
                0,
                0,
                0,
                0,
                0,
                false,
                $this->flexbook->courseid
            );
        };

        // The control: an orphan of this activity is adopted rather than joined by a second row.
        $mine = $orphan($second, (int) $this->flexbook->cmid);
        $save($second);
        $this->assertSame(1, $DB->count_records('flexbook_log', ['annotationid' => $second->id]));
        $this->assertNotNull($DB->get_field('flexbook_log', 'completionid', ['id' => $mine]));

        // An orphan naming another course module is left alone.
        $foreign = $orphan($this->item, (int) $this->flexbook->cmid + 1000);
        $save($this->item);
        $this->assertSame(2, $DB->count_records('flexbook_log', ['annotationid' => $this->item->id]));
        $this->assertNull($DB->get_field('flexbook_log', 'completionid', ['id' => $foreign]));
        $this->assertSame('', (string) $DB->get_field('flexbook_log', 'text1', ['id' => $foreign]));
    }

    /**
     * save_log rewrites the address only on a row it wrote, never on the id a payload names.
     *
     * @return void
     */
    public function test_save_log_encodes_only_a_row_it_wrote(): void {
        global $CFG, $DB;

        $second = $this->create_item($this->flexbook);

        // The control: an update of the learner's own row is encoded, so the rewrite is switched on.
        $own = util::save_log(
            $this->learner->id,
            $this->item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => 'draft']),
            $this->flexbook->contextid,
            1
        );
        $ownurl = \moodle_url::make_pluginfile_url(
            $this->flexbook->contextid,
            'mod_flexbook',
            'text1',
            $own->id,
            '/',
            'a.webm'
        );
        util::save_log(
            $this->learner->id,
            $this->item->id,
            $this->flexbook->cmid,
            json_encode(['text1' => $ownurl->out(false)]),
            $this->flexbook->contextid,
            1
        );
        $this->assertSame('@@PLUGINFILE@@/a.webm', $DB->get_field('flexbook_log', 'text1', ['id' => $own->id]));

        // Somebody else's row, named by id in a payload that ends up writing nothing.
        $victim = (int) $DB->insert_record('flexbook_log', (object) [
            'userid' => $this->getDataGenerator()->create_user()->id,
            'annotationid' => $second->id,
            'cmid' => $this->flexbook->cmid,
            'text1' => 'untouched',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $victimurl = \moodle_url::make_pluginfile_url(
            $this->flexbook->contextid,
            'mod_flexbook',
            'text1',
            $victim,
            '/',
            'b.webm'
        );
        // The precondition: this text is one the rewrite changes for that row, so leaving it alone is a decision.
        $this->assertNotSame(
            $victimurl->out(false),
            \mod_interactivevideo\local\recording_store::encode_urls(
                $victimurl->out(false),
                (int) $this->flexbook->contextid,
                'mod_flexbook',
                $victim
            )
        );

        $CFG->lock_factory = unavailable_lock_factory::class;
        util::save_log(
            $this->learner->id,
            $second->id,
            $this->flexbook->cmid,
            json_encode(['id' => $victim, 'text1' => $victimurl->out(false)]),
            $this->flexbook->contextid,
            0
        );

        $this->assertSame('untouched', $DB->get_field('flexbook_log', 'text1', ['id' => $victim]));
        $this->assertSame(0, $DB->count_records('flexbook_log', ['userid' => $this->learner->id, 'annotationid' => $second->id]));
    }
}

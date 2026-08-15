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

use mod_flexbook\output\mobile;

/**
 * Tests for the key the Moodle app trades for a session on the embedded player.
 *
 * The app renders the activity in a web view that carries no session, so something in the URL has to
 * open one. That used to be the caller's permanent web-service token, honoured by a query that
 * checked neither its validity nor the state of the account behind it. These tests pin down what
 * replaced it: a single-use key, bound to one activity and one address, that expires, and that
 * refuses an account no longer allowed to log in.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_flexbook\output\mobile::create_embed_key
 * @covers     \mod_flexbook\output\mobile::login_with_embed_key
 * @covers     \mod_flexbook\output\mobile::discard_embed_key
 */
final class embed_key_test extends \advanced_testcase {
    /** @var \stdClass The Flexbook activity the key is minted against. */
    private $flexbook;

    /** @var \stdClass An ordinary enrolled learner. */
    private $learner;

    /**
     * Build a course with one Flexbook and one enrolled learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $this->flexbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $course->id]);
        $this->learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
    }

    /**
     * Put the site in the state the embed path requires, so a refusal means what it says.
     *
     * Without this every test would stop at the https or web-services guard and prove nothing about
     * the key itself.
     *
     * @return void
     */
    private function enable_embedding(): void {
        global $CFG;
        $CFG->wwwroot = 'https://www.example.com/moodle';
        $CFG->enablewebservices = 1;
        $CFG->enablemobilewebservice = 1;
        $_SERVER['REMOTE_ADDR'] = '10.1.2.3';
    }

    /**
     * The key carries the bounds that make it narrow.
     *
     * @return void
     */
    public function test_key_records_its_bounds(): void {
        global $DB;
        $this->enable_embedding();
        $this->setUser($this->learner);

        $before = time();
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $record = $DB->get_record('user_private_key', ['value' => $value], '*', MUST_EXIST);
        $this->assertSame(mobile::EMBED_KEY_SCRIPT, $record->script);
        $this->assertSame((int) $this->learner->id, (int) $record->userid);
        $this->assertSame((int) $this->flexbook->cmid, (int) $record->instance);
        $this->assertSame('10.1.2.3', $record->iprestriction);
        $this->assertGreaterThanOrEqual($before + mobile::EMBED_KEY_TTL, (int) $record->validuntil);
        $this->assertLessThanOrEqual(time() + mobile::EMBED_KEY_TTL, (int) $record->validuntil);
    }

    /**
     * Minting a second key does not leave the first one usable.
     *
     * @return void
     */
    public function test_a_new_key_retires_the_previous_one(): void {
        global $DB;
        $this->enable_embedding();
        $this->setUser($this->learner);

        $first = mobile::create_embed_key($this->flexbook->cmid);
        $second = mobile::create_embed_key($this->flexbook->cmid);

        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $first]));
        // The control: the replacement is really there, so the absence above is not just an empty table.
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $second]));
    }

    /**
     * A good key logs the user in, and only once.
     *
     * @return void
     */
    public function test_a_valid_key_logs_in_once(): void {
        global $USER;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $this->setUser(null);
        /*
         * Suppressed the way core's own test does it -- lib/tests/moodlelib_test.php:3191 calls
         * @complete_user_login() with the comment "Hide session header errors". Under CLI there is no
         * active session for session_regenerate_id() to regenerate, so it warns; the warning belongs
         * to the test environment rather than to this code, and CI runs phpunit --fail-on-warning.
         */
        @mobile::login_with_embed_key($value, $this->flexbook->cmid);
        $this->assertSame((int) $this->learner->id, (int) $USER->id);

        // Spent. Replaying it from a log must not work.
        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * A key minted for one activity does not open another.
     *
     * @return void
     */
    public function test_a_key_is_bound_to_its_activity(): void {
        $this->enable_embedding();
        $other = $this->getDataGenerator()->create_module('flexbook', ['course' => $this->flexbook->course]);
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $other->cmid);
    }

    /**
     * A key past its minute is refused.
     *
     * @return void
     */
    public function test_an_expired_key_is_refused(): void {
        global $DB;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $DB->set_field('user_private_key', 'validuntil', time() - 1, ['value' => $value]);

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * A key presented from a different address is refused.
     *
     * @return void
     */
    public function test_a_key_from_another_address_is_refused(): void {
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $_SERVER['REMOTE_ADDR'] = '10.9.9.9';

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * An account suspended after the key was minted cannot use it.
     *
     * @return void
     */
    public function test_a_suspended_user_is_refused(): void {
        global $DB;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $DB->set_field('user', 'suspended', 1, ['id' => $this->learner->id]);

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * An administrator is refused, because the session this opens is worth the whole site.
     *
     * @return void
     */
    public function test_an_administrator_is_refused(): void {
        $this->enable_embedding();
        $this->setAdminUser();
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * Over plain http the key is refused, because anything on the path can read it.
     *
     * @return void
     */
    public function test_plain_http_is_refused(): void {
        global $CFG;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $CFG->wwwroot = 'http://www.example.com/moodle';

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * Turning the mobile service off revokes the embed path, which the old token flow ignored.
     *
     * @return void
     */
    public function test_the_mobile_service_being_off_is_refused(): void {
        global $CFG;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $CFG->enablemobilewebservice = 0;

        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        mobile::login_with_embed_key($value, $this->flexbook->cmid);
    }

    /**
     * A key that arrives on a request which already has a session is spent, not left lying around.
     *
     * If the app's web view authenticates on its own, nothing would otherwise consume the key and it
     * stays replayable from the access log for the rest of its minute.
     *
     * @return void
     */
    public function test_a_key_is_discarded_when_a_session_already_exists(): void {
        global $DB;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        // The control: it is really there before the call, so its absence after means it was spent.
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));

        mobile::discard_embed_key($value);

        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $value]));
    }

    /**
     * Discarding is a no-op when no key was sent, so an ordinary page load costs nothing.
     *
     * @return void
     */
    public function test_discarding_nothing_leaves_a_live_key_alone(): void {
        global $DB;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        mobile::discard_embed_key('');

        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));
    }
}

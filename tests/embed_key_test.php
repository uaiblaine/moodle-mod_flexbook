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
use PHPUnit\Framework\Attributes\CoversMethod;

/**
 * Tests for the key the Moodle app trades for a session on the embedded player.
 *
 * The app renders the activity in a web view that carries no session, so something in the URL has to
 * open one. That used to be the caller's permanent web-service token, honoured by a query that
 * checked neither its validity nor the state of the account behind it. These tests pin down what
 * replaced it: a single-use key, bound to one activity and one address, that expires, and that
 * refuses an account no longer allowed to log in.
 *
 * They also cover the handler view.php runs on an embedded request, which has to answer a learner
 * with a page rather than with an exception, and has to decide from the session it arrives with
 * which of redeeming and spending the key is the right answer.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(\mod_flexbook\output\mobile::class, 'create_embed_key')]
#[CoversMethod(\mod_flexbook\output\mobile::class, 'login_with_embed_key')]
#[CoversMethod(\mod_flexbook\output\mobile::class, 'discard_embed_key')]
#[CoversMethod(\mod_flexbook\output\mobile::class, 'handle_embed_request')]
final class embed_key_test extends \advanced_testcase {
    /** @var \stdClass The course holding the activity. */
    private $course;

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

        $this->course = $this->getDataGenerator()->create_course();
        $this->flexbook = $this->getDataGenerator()->create_module('flexbook', ['course' => $this->course->id]);
        $this->learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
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

    /**
     * Discarding does nothing under a guest session, because that account is shared site-wide.
     *
     * Spending "the guest's key" would revoke it for every concurrent guest. The clause is otherwise
     * unreachable through view.php, since a guest now takes the redemption branch, so nothing but
     * this test says whether it is load-bearing or leftover.
     *
     * @return void
     */
    public function test_discarding_under_a_guest_session_leaves_the_key_alone(): void {
        global $DB;
        $this->enable_embedding();

        /*
         * The key has to belong to the guest account for this to test anything: delete_user_key()
         * deletes by script and userid, so a key owned by a real learner survives a guest discard
         * whether the clause is there or not, and the obvious version of this test passes against
         * the very mutation it was written for.
         */
        $this->setGuestUser();
        $value = mobile::create_embed_key($this->flexbook->cmid);
        // The control: the key really is there, so its survival below is not an empty table.
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));

        mobile::discard_embed_key($value);

        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));
    }

    /**
     * An anonymous embedded request trades its key for the learner's session.
     *
     * @return void
     */
    public function test_the_embed_handler_redeems_a_valid_key(): void {
        global $DB, $USER;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $this->setUser(null);
        /*
         * Suppressed the way core's own moodlelib_test does it: under CLI there is no active session
         * for session_regenerate_id() to regenerate, so complete_user_login() warns, and CI runs
         * phpunit --fail-on-warning.
         */
        @mobile::handle_embed_request($value, $this->flexbook->cmid);

        $this->assertSame((int) $this->learner->id, (int) $USER->id);
        // And it is spent, so the same URL replayed from a log opens nothing.
        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $value]));
    }

    /**
     * A guest session does not stand in the way of a key opening the learner's real session.
     *
     * Reachable because a refused key falls through to require_login() with autologinguest on, and
     * the login page that lands on offers "Log in as a guest" whenever $CFG->guestloginbutton is
     * set, which it is by default. Treating that cookie as a session would leave the learner looking
     * at a guest view of an activity they are enrolled in, with their key neither redeemed nor
     * spent -- the state the discard exists to prevent. Core reads it the same way: autologin.php
     * takes its already-logged-in branch on "isloggedin() and !isguestuser()".
     *
     * @return void
     */
    public function test_the_embed_handler_redeems_a_valid_key_over_a_guest_session(): void {
        global $USER;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $this->setGuestUser();
        // The control: the request really does arrive holding a session, just not a usable one.
        $this->assertTrue(isloggedin());

        @mobile::handle_embed_request($value, $this->flexbook->cmid);

        $this->assertSame((int) $this->learner->id, (int) $USER->id);
    }

    /**
     * A request that already has a session spends the key it carries; it never redeems one.
     *
     * Mint the key for someone other than the session holder, because minting it for the same person
     * makes the test unable to fail: redeeming would log in that same user and would delete that
     * same key, so both assertions would hold in either world. With two people, dropping the session
     * guard turns an embedded request into session takeover -- present A's key while holding B's
     * session and the page answers as A.
     *
     * @return void
     */
    public function test_the_embed_handler_does_not_trade_another_users_key_for_a_session(): void {
        global $DB, $USER;
        $this->enable_embedding();

        $bystander = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        $this->setUser($bystander);
        mobile::handle_embed_request($value, $this->flexbook->cmid);

        $this->assertSame((int) $bystander->id, (int) $USER->id);
        // The control: the key really was redeemable, so this did not pass on a dead one.
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));
    }

    /**
     * The handler spends a key that arrived on a request which already carries a session.
     *
     * Not redundant with the discard test above: that one calls the helper directly and proves the
     * helper works, this one proves the handler still calls it. Neither of the other two tests that
     * reach this branch can see it -- the bystander test asserts the key survives, which a deleted
     * call produces just as well, and delete_user_key() deletes by script and userid, so somebody
     * else's key is untouched either way. The session holder has to own the key for the deletion to
     * have anything to delete.
     *
     * @return void
     */
    public function test_the_embed_handler_spends_a_key_on_a_request_that_is_already_logged_in(): void {
        global $DB, $USER;
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        // The control: the key really is live before the call, so its absence after means it was spent.
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));

        mobile::handle_embed_request($value, $this->flexbook->cmid);

        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $value]));
        // Still the session it arrived with: the key was spent, not traded for a second login.
        $this->assertSame((int) $this->learner->id, (int) $USER->id);
    }

    /**
     * A key the server will not redeem leaves the request anonymous instead of raising an exception.
     *
     * @return void
     */
    public function test_the_embed_handler_falls_through_on_a_refused_key(): void {
        $this->enable_embedding();
        $this->setUser($this->learner);
        $value = mobile::create_embed_key($this->flexbook->cmid);

        // Refused for a reason the learner cannot act on and the app produces routinely: another address.
        $_SERVER['REMOTE_ADDR'] = '10.9.9.9';

        $this->setUser(null);
        mobile::handle_embed_request($value, $this->flexbook->cmid);

        $this->assertFalse(isloggedin());
        /*
         * And it stays quiet about it. debugging() means a developer made a mistake; a spent key on
         * a second visit is ordinary operation, and reporting it that way would fail every Behat
         * scenario and PHPUnit test that reloads an embedded page. Asserted rather than left to the
         * runner: only the 4.05 leg turns a notice into a failure, so on 5.1 and 5.2 a debugging()
         * added here later would ship green.
         */
        $this->assertDebuggingNotCalled();
    }

    /**
     * view.php hands the embedded request to the helper, before require_login, without demanding a
     * key, and keeps the early page URL scoped to that request.
     *
     * A source check rather than a render: view.php is a page script and cannot be invoked from a
     * unit test. The Behat suite reaches the one branch a browser can reach -- an anonymous request
     * carrying a key the server refuses -- and routes.feature covers it, but it cannot see the
     * ordering, and the branches that decide who the page answers as need a key that only lives for
     * a minute. Everything the helper decides is tested above; what this pins is that the page still
     * calls it, still calls it early enough, still tolerates a request with no key, and still leaves
     * every other visitor's return URL alone.
     *
     * @return void
     */
    public function test_view_hands_the_embedded_request_to_the_helper(): void {
        global $CFG;

        $view = file_get_contents($CFG->dirroot . '/mod/flexbook/view.php');
        $this->assertNotFalse($view);

        $this->assertStringContainsString(
            "optional_param('key', '', PARAM_ALPHANUMEXT)",
            $view,
            'view.php must tolerate an embedded request with no key; cached app HTML sends none'
        );
        $this->assertStringNotContainsString(
            "required_param('key'",
            $view,
            'a missing key must not be a missingparam exception a learner cannot act on'
        );

        $handled = strpos($view, 'mobile::handle_embed_request(');
        $this->assertNotFalse($handled, 'view.php must hand the embedded request to the helper');
        $requirelogin = strpos($view, 'require_login($course, true, $cm)');
        $this->assertNotFalse($requirelogin);
        $this->assertLessThan(
            $requirelogin,
            $handled,
            'the key must be settled before require_login, which is what the fall-through falls to'
        );

        /*
         * Scoped to the embedded request: qualified_me() answers from $PAGE->url once one is set, so
         * an early unconditional call truncates $SESSION->wantsurl for every visitor sent to the
         * login page. Behat proves the consequence end to end; this pins the shape, because the two
         * revert together.
         */
        $embedded = strpos($view, 'if ($iframe) {');
        $this->assertNotFalse($embedded);
        $seturl = strpos($view, '$PAGE->set_url');
        $this->assertNotFalse($seturl);
        $this->assertGreaterThan(
            $embedded,
            $seturl,
            'setting the page URL before the embedded branch drops the display options from every '
                . 'ordinary visitor\'s return URL'
        );
        /*
         * Bounded on both sides, because the page sets its url a second time further down: with only
         * the lower bound, deleting the embedded branch's call entirely leaves that later one as the
         * first match and the assertion passes -- while the key it was added to withhold goes back
         * into $SESSION->wantsurl.
         */
        $this->assertLessThan(
            $requirelogin,
            $seturl,
            'the embedded request must settle its own page URL before require_login, or the key '
                . 'reaches $SESSION->wantsurl'
        );

        $this->assertStringContainsString(
            "['no-referrer', 'origin', 'strict-origin']",
            $view,
            'an embedded request must raise the referrer policy unless it already withholds the path'
        );
    }
}

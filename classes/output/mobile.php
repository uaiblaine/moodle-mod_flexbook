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

namespace mod_flexbook\output;

use context_module;

/**
 * Class mobile
 *
 * @package    mod_flexbook
 * @copyright  2024 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /**
     * Seconds an embed key stays valid. The same window tool_mobile allows its autologin key.
     */
    public const EMBED_KEY_TTL = 60;

    /**
     * The user_private_key script embed keys are issued under.
     */
    public const EMBED_KEY_SCRIPT = 'mod_flexbook/embed';

    /**
     * Returns the flexbook course view for the mobile app.
     *
     * @param mixed $args
     * @return array The templates to render in the app.
     */
    public static function mobile_module_view($args) {
        global $DB, $OUTPUT;
        $args = (object)$args;

        /*
         * tool_mobile hands this callback a cmid straight from the request and validates none of it;
         * core's own docblock makes the callback responsible. Authorise before doing anything else,
         * and in particular before minting the key below.
         */
        $cm = get_coursemodule_from_id('flexbook', $args->cmid, 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        require_login($course, false, $cm, false, true);
        require_capability('mod/flexbook:view', context_module::instance($cm->id));

        $data = [
            'lang' => $args->applang,
            'cmid' => $args->cmid,
            'key' => self::create_embed_key($args->cmid),
        ];

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('mod_flexbook/mobile', $data),
                ],
            ],
        ];
    }

    /**
     * Mint a one-time key the app can trade for a web session on this activity.
     *
     * The app renders the activity in a web view that carries no Moodle session, so something in the
     * URL has to establish one. That used to be a web service token, which is the wrong credential
     * for the job: it is the account's long-lived API credential rather than a pass for one page,
     * and core hands back an existing one rather than minting a fresh one for the call.
     *
     * A user_private_key is what core itself uses here, in tool_mobile's autologin. It is single
     * use, expires in a minute, and is bound to both the requesting address and this one course
     * module -- so the worst a leaked URL is worth is this activity, for the rest of that minute,
     * from that address.
     *
     * @param int $cmid The course module the key is good for.
     * @return string The key value.
     */
    public static function create_embed_key($cmid) {
        global $USER;

        // One live key per user: minting a second must not leave the first usable.
        delete_user_key(self::EMBED_KEY_SCRIPT, $USER->id);

        return create_user_key(
            self::EMBED_KEY_SCRIPT,
            $USER->id,
            $cmid,
            getremoteaddr(),
            time() + self::EMBED_KEY_TTL
        );
    }

    /**
     * Establish a session from an embed key, or fail.
     *
     * Mirrors admin/tool/mobile/autologin.php, which is core's own answer to this problem: validate
     * the key, consume it, then prove the user is still allowed to log in at all. Keep all three
     * steps and their order -- proving the account is still active matters as much as the key being
     * good, because a key outlives nothing but a minute while an account can be suspended.
     *
     * Administrators are refused, exactly as tool_mobile refuses them: complete_user_login() opens a
     * session for the whole site rather than for this activity, so an admin key is worth the site.
     *
     * @param string $key The key from the request.
     * @param int $cmid The course module being viewed.
     * @return void
     * @throws \moodle_exception When the key is unusable or the user may not log in this way.
     */
    public static function login_with_embed_key($key, $cmid) {
        global $CFG;

        if (empty($CFG->enablewebservices) || empty($CFG->enablemobilewebservice)) {
            throw new \moodle_exception('enablewsdescription', 'webservice');
        }
        // A credential in a query string is readable by anything between the app and the site.
        if (!is_https()) {
            throw new \moodle_exception('httpsrequired', 'tool_mobile');
        }

        // Bound to this course module, so a key minted for one activity cannot open another.
        $key = validate_user_key($key, self::EMBED_KEY_SCRIPT, $cmid);
        delete_user_key(self::EMBED_KEY_SCRIPT, $key->userid);

        if (is_siteadmin($key->userid) || has_capability('moodle/site:config', \context_system::instance(), $key->userid)) {
            throw new \moodle_exception('autologinnotallowedtoadmins', 'tool_mobile');
        }

        $user = \core_user::get_user($key->userid, '*', MUST_EXIST);
        \core_user::require_active_user($user, true, true);

        if (!$user = get_complete_user_data('id', $user->id)) {
            throw new \moodle_exception('cannotfinduser', '', '', $key->userid);
        }

        complete_user_login($user);
        \core\session\manager::apply_concurrent_login_limit($user->id, session_id());
    }

    /**
     * Consume an embed key that arrived on a request which already carries a session.
     *
     * Core's autologin.php burns the key before it considers whether a session exists, and so must
     * this. The app's own auto-login runs on the first activity opened in each six-minute window, so
     * a request that already holds a session is routine rather than theoretical; without this the
     * key it also carried would sit unspent in the access log for the rest of its minute, replayable
     * by anyone able to read that log.
     *
     * What it spends is the session user's key, not the row named by $key -- the app's web view
     * carries its own session alongside its own key, so those are the same row, and keying on the
     * session means this can never be pointed at somebody else's. Core is looser here: autologin.php
     * deletes by a userid taken straight from the request, before validating anything.
     *
     * The guest account is skipped because it is shared site-wide: spending "the guest's key" would
     * revoke it for every concurrent guest. Nothing in view.php reaches that clause any more, since
     * a guest now takes the redemption branch in handle_embed_request(), so only its own test says
     * whether it is load-bearing.
     *
     * @param string $key The key from the request; an empty string when none was sent.
     * @return void
     */
    public static function discard_embed_key($key) {
        global $USER;

        if ($key === '' || !isloggedin() || isguestuser()) {
            return;
        }

        delete_user_key(self::EMBED_KEY_SCRIPT, $USER->id);
    }

    /**
     * Settle an embedded request: open a session from its key, or spend the key, and never throw.
     *
     * This lives here rather than inline in view.php so that it can be tested. A page script cannot
     * be invoked from a unit test, and the Behat suite can only reach the branch a browser can reach
     * -- an anonymous request carrying a key it will refuse. The two branches that decide who the
     * page answers as are unreachable from a feature file, because minting a key needs a session and
     * the key lasts a minute.
     *
     * A key the server will not redeem is not a reason to answer a learner with an exception page.
     * The app caches the HTML a key was minted into and reloads it, so the second visit presents a
     * key the first visit already spent -- which is the key working as designed, since it is single
     * use. Every other refusal arrives here too: expired, another address, an administrator, plain
     * http, web services switched off. For a learner the answer is the same in all of them, which is
     * to fall through to the caller's require_login(): a web view holding a session renders the
     * page, and one without gets the login page, which a learner can act on.
     *
     * The refusal is deliberately silent rather than reported through debugging(). That call means
     * "a developer made a mistake", and both PHPUnit and Behat fail a test that triggers one, so a
     * spent key on a second visit -- ordinary operation -- would turn every such visit into a failed
     * test. The refusals worth shouting about are configuration, and an administrator sees those on
     * the site itself rather than through a learner's page load.
     *
     * A guest session does not count as a session, which is core's own reading: autologin.php takes
     * its already-logged-in branch on "isloggedin() and !isguestuser()" and lets a guest fall
     * through to redemption. That matters here because the fall-through above reaches require_login()
     * with autologinguest on, so a site that offers the guest login button -- on by default -- can
     * answer a refused key with a guest cookie. Treating that cookie as a session would then block
     * the learner's next key from opening their real one, while leaving it unspent, which is the
     * exact state the discard exists to prevent.
     *
     * @param string $key The key from the request; an empty string when none was sent.
     * @param int $cmid The course module being viewed.
     * @return void
     */
    public static function handle_embed_request($key, $cmid) {
        if ((!isloggedin() || isguestuser()) && $key !== '') {
            try {
                self::login_with_embed_key($key, $cmid);
            } catch (\moodle_exception $e) {
                unset($e);
            }
            return;
        }

        // Spend it anyway. An unspent key stays replayable from the access log for its full minute.
        self::discard_embed_key($key);
    }
}

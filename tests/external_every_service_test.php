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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every web service calls an authorising helper, found from the tree.
 *
 * What it proves: every service listed in db/services.php CALLS one of the plugin's authorising helpers
 * (require_in_context(), require_course_capability() or a validate_*_context() of the actions class) or, in a
 * standalone class, validate_context() and require_capability(); and each helper reaches validate_context().
 * What it does not prove: which capability is asked, that the context was derived from the object rather than
 * posted, or that the call is reachable. Those stay the job of the per-service behavioural tests
 * (tests/external_authorisation_test.php and tests/security_audit_external_test.php). Its value is the service
 * nobody listed: one added to db/services.php without an authorising call fails the day it is added.
 * Files are read only.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class external_every_service_test extends \basic_testcase {
    /** @var string[] Helpers of the actions class that authorise, each entering the context itself or through another. */
    private const HELPERS = [
        'require_in_context',
        'require_course_capability',
        'validate_edit_context',
        'validate_view_context',
        'validate_manage_context',
    ];

    /** @var array Helpers that reach validate_context() through another helper, and the helper they call. */
    private const DELEGATES = [
        'require_course_capability' => 'require_in_context',
        'validate_edit_context' => 'require_in_context',
        'validate_manage_context' => 'require_in_context',
    ];

    /** @var array Services that authorise another way, each with the reason. */
    private const EXEMPT = [];

    /**
     * The services of db/services.php, resolved to class and method.
     *
     * @return array Map of function name to [class, method].
     */
    private static function services(): array {
        global $CFG;
        $functions = [];
        require($CFG->dirroot . '/mod/flexbook/db/services.php');
        $members = [];
        foreach ($functions as $name => $definition) {
            $members[$name] = [$definition['classname'], $definition['methodname'] ?? 'execute'];
        }
        return $members;
    }

    /**
     * The members as a data provider.
     *
     * @return array Cases keyed by function name.
     */
    public static function members(): array {
        $cases = [];
        foreach (self::services() as $name => $member) {
            $cases[$name] = [$name, $member[0], $member[1]];
        }
        return $cases;
    }

    /**
     * PHP source with its comments and string contents removed.
     *
     * A call named in a comment or inside a string literal does not count: each string token (quoted,
     * interpolated, heredoc or nowdoc body) is replaced by an empty string literal, so the stream stays valid.
     *
     * @param string $source PHP source, with or without the opening tag.
     * @return string
     */
    private static function without_comments_and_strings(string $source): string {
        $code = '';
        $strings = [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE];
        $inheredoc = false;
        foreach (token_get_all('<?php ' . preg_replace('/^<\?php\s*/', '', $source)) as $token) {
            if (!is_array($token)) {
                $code .= $token;
                continue;
            }
            if ($token[0] === T_START_HEREDOC) {
                $inheredoc = true;
                $code .= "''";
            } else if ($token[0] === T_END_HEREDOC) {
                $inheredoc = false;
            } else if ($inheredoc) {
                continue;
            } else if (in_array($token[0], $strings, true)) {
                $code .= "''";
            } else if (!in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= $token[1];
            }
        }
        return $code;
    }

    /**
     * The code of a method with comments and string contents removed.
     *
     * @param \ReflectionMethod $method The method.
     * @return string
     */
    private static function code_of(\ReflectionMethod $method): string {
        $lines = file($method->getFileName());
        $count = $method->getEndLine() - $method->getStartLine() + 1;
        return self::without_comments_and_strings(implode('', array_slice($lines, $method->getStartLine() - 1, $count)));
    }

    /**
     * Whether a method body authorises: one of the helpers is called, or, standalone, a context is
     * validated and a capability is required in it, directly or through the staff rule
     * ({@see \mod_flexbook\local\coursestaff::require_staff()}).
     *
     * @param string $code The code of the method, without comments and string contents.
     * @return bool
     */
    private static function authorises(string $code): bool {
        foreach (self::HELPERS as $helper) {
            if (preg_match('/\b(?:self|static|actions)::' . preg_quote($helper, '/') . '\(/', $code)) {
                return true;
            }
        }
        return preg_match('/\bvalidate_context\(/', $code)
            && preg_match('/\brequire_capability\(|\bcoursestaff::require_staff\(/', $code);
    }

    /**
     * Each service calls an authorising helper, or is exempt with a reason.
     *
     * This proves the call is present in the method body. It does not prove which capability is asked, that
     * the context comes from the object, or that the call is reachable: the behavioural tests hold those.
     *
     * @param string $name The function name.
     * @param string $class The class.
     * @param string $method The method.
     * @return void
     */
    #[DataProvider('members')]
    public function test_every_service_authorises(string $name, string $class, string $method): void {
        if (isset(self::EXEMPT[$name])) {
            $this->assertNotSame('', self::EXEMPT[$name]);
            return;
        }
        $this->assertTrue(method_exists($class, $method), "$name names a method that does not exist.");
        $code = self::code_of(new \ReflectionMethod($class, $method));
        $this->assertTrue(
            self::authorises($code),
            "$name ($class::$method) calls no authorising helper; use one, or exempt it with the reason."
        );
    }

    /**
     * The scan finds the services, so it cannot pass on an empty list.
     *
     * @return void
     */
    public function test_the_scan_finds_the_services(): void {
        $services = self::services();
        $this->assertGreaterThanOrEqual(20, count($services));
        $this->assertArrayHasKey('mod_flexbook_duplicate', $services);
    }

    /**
     * Every exemption names a service that exists.
     *
     * @return void
     */
    public function test_every_exemption_names_a_service(): void {
        $services = self::services();
        foreach (self::EXEMPT as $name => $reason) {
            $this->assertArrayHasKey($name, $services);
            $this->assertNotSame('', $reason);
        }
    }

    /**
     * Each helper of the list enters the context itself, or through the helper it delegates to.
     *
     * @return void
     */
    public function test_every_helper_validates_the_context(): void {
        foreach (self::HELPERS as $helper) {
            $seen = [];
            $current = $helper;
            $validates = false;
            while ($current !== null && !in_array($current, $seen, true)) {
                $seen[] = $current;
                $this->assertTrue(method_exists(\mod_flexbook\external\actions::class, $current), "$current is gone.");
                $code = self::code_of(new \ReflectionMethod(\mod_flexbook\external\actions::class, $current));
                if (preg_match('/\bvalidate_context\(/', $code)) {
                    $validates = true;
                    break;
                }
                $current = self::DELEGATES[$current] ?? null;
            }
            $this->assertTrue($validates, "$helper no longer reaches validate_context().");
        }
    }

    /**
     * The checker can fail: a body without a helper is refused, and one with a helper is accepted.
     *
     * @return void
     */
    public function test_the_checker_can_fail(): void {
        $bare = '<?php public static function x($id) { $r = util::get($id); return util::copy($r); }';
        $this->assertFalse(self::authorises($bare));
        $incomment = '// self::require_in_context($c, "x");' . "\n" . 'return 1;';
        $this->assertFalse(self::authorises(self::without_comments_and_strings($incomment)));
        $instring = '<?php $x = \'self::require_in_context($c, 1)\'; return 1;';
        $this->assertFalse(self::authorises(self::without_comments_and_strings($instring)));
        $standalone = '<?php $x = \'validate_context($c)\'; $y = "require_capability(\'a\', \$c)"; return 1;';
        $this->assertFalse(self::authorises(self::without_comments_and_strings($standalone)));
        $this->assertFalse(self::authorises('<?php self::validate_context($c); return 1;'));
        $this->assertTrue(self::authorises('<?php self::require_in_context($c, "mod/flexbook:edit");'));
        $this->assertTrue(self::authorises('<?php self::validate_context($c); require_capability("x", $c);'));
        $this->assertTrue(self::authorises('<?php self::validate_context($c); coursestaff::require_staff($c, "x");'));
        $this->assertFalse(self::authorises('<?php coursestaff::require_staff($c, "x");'));
    }
}

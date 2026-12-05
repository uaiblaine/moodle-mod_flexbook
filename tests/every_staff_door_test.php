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

use mod_flexbook\local\coursestaff;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every staff capability of the plugin is decided by the one staff rule.
 *
 * A course role outlives its holder's lapsed enrolment, and core's course entry admits that holder as a temporary
 * guest where a guest method needs no password, so a bare has_capability() on a staff capability is a door the
 * lapsed teacher walks through. The members are read from the tree, not listed: every production PHP file of the
 * plugin (tests and built JavaScript left out) is tokenised, and every call of a core capability function that names
 * a staff capability, or a capability the scan cannot read, must be in {@see coursestaff} or in the exemptions below,
 * each with its reason. The twin of mod_interactivevideo's test of the same name.
 *
 * @package    mod_flexbook
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(coursestaff::class)]
final class every_staff_door_test extends \advanced_testcase {
    /**
     * @var string The staff capabilities: the ones a course role grants to who teaches or manages, never to a learner,
     * and the content bank's access, which this module asks only on an authoring path (a pack's files).
     */
    private const STAFF = '~^(?:mod/flexbook:(?:edit|manage|viewreport|editreport|addinstance)|moodle/contentbank:access)$~';

    /** @var string[] Core's capability functions, the reads the scan looks for. */
    private const READS = ['has_capability', 'require_capability', 'has_any_capability', 'has_all_capabilities'];

    /** @var string The file of the rule itself, where the reads are the rule. */
    private const RULE = 'classes/local/coursestaff.php';

    /** @var string The label of a call whose capability is not a literal the scan can read. */
    private const DYNAMIC = '(not a literal)';

    /**
     * The calls that may stay bare, by file, each with what it reads; the reason is beside each.
     *
     * @var array
     */
    private const EXEMPT = [
        // Asked of the restore's own user ($this->task->get_userid()), not $USER: an adhoc restore runs as nobody in
        // particular. Core's restore pages are the door, and they decide who restores.
        'backup/moodle2/restore_flexbook_course_settings.php' => ['mod/flexbook:manage'],
    ];

    /**
     * The staff reads of a piece of PHP code, as labels in the order they appear.
     *
     * A read is a call of one of core's capability functions (not a method of the same name, not its declaration)
     * whose first argument is a staff capability, a list holding one, or anything that is not a string literal.
     *
     * @param string $code The PHP code.
     * @return string[] One label per read: the staff capabilities it names joined by '|', or the dynamic label.
     */
    private static function staff_reads(string $code): array {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            fn(\PhpToken $token) => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG])
        ));
        $reads = [];
        foreach ($tokens as $i => $token) {
            $name = strtolower(ltrim($token->text, '\\'));
            if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || !in_array($name, self::READS, true)) {
                continue;
            }
            $before = $tokens[$i - 1] ?? null;
            if ($before && $before->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])) {
                continue;
            }
            if (($tokens[$i + 1]->text ?? '') !== '(') {
                continue;
            }
            // The first argument: every token up to the comma or the bracket that closes it at its own depth.
            $argument = [];
            $depth = 0;
            for ($j = $i + 2; isset($tokens[$j]); $j++) {
                $text = $tokens[$j]->text;
                if ($depth === 0 && ($text === ',' || $text === ')')) {
                    break;
                }
                if ($text === '(' || $text === '[') {
                    $depth++;
                } else if ($text === ')' || $text === ']') {
                    $depth--;
                }
                $argument[] = $tokens[$j];
            }
            $literals = [];
            $readable = $argument !== [];
            foreach ($argument as $part) {
                if ($part->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $literals[] = substr($part->text, 1, -1);
                } else if (!in_array($part->text, ['[', ']', ','], true)) {
                    $readable = false;
                }
            }
            if (!$readable) {
                $reads[] = self::DYNAMIC;
                continue;
            }
            $staff = array_values(preg_grep(self::STAFF, $literals));
            if ($staff) {
                $reads[] = implode('|', $staff);
            }
        }
        return $reads;
    }

    /**
     * The production PHP files of the plugin, relative to the plugin's root.
     *
     * @return string[]
     */
    private static function production_files(): array {
        global $CFG;
        $root = $CFG->dirroot . '/mod/flexbook';
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if (
                $file->getExtension() !== 'php'
                || preg_match('~^(?:tests|mutations|amd|vendor|node_modules)/|/(?:tests|vendor|node_modules)/~', $relative)
            ) {
                continue;
            }
            $files[] = $relative;
        }
        sort($files);
        return $files;
    }

    /**
     * No staff capability is read outside the rule, except where an exemption says why.
     *
     * Changes that must make it fail: a door that asks has_capability() or require_capability() on a staff
     * capability itself, or one that asks it through a variable.
     *
     * @return void
     */
    public function test_every_staff_read_goes_through_the_rule(): void {
        global $CFG;
        $files = self::production_files();
        $this->assertContains('classes/external/actions.php', $files, 'the scan no longer reads the plugin');
        $this->assertContains('backup/moodle2/restore_flexbook_course_settings.php', $files, 'nor its subdirectories');
        $this->assertContains(self::RULE, $files);

        $found = [];
        foreach ($files as $relative) {
            if ($relative === self::RULE) {
                continue;
            }
            $reads = self::staff_reads(file_get_contents($CFG->dirroot . '/mod/flexbook/' . $relative));
            if ($reads) {
                $found[$relative] = $reads;
            }
        }
        ksort($found);
        $exempt = self::EXEMPT;
        ksort($exempt);

        $this->assertSame($exempt, $found);
    }

    /**
     * The rule's own file reads the capability, so the scan has something to see there.
     *
     * @return void
     */
    public function test_the_rule_is_where_the_capability_is_read(): void {
        global $CFG;
        $reads = self::staff_reads(file_get_contents($CFG->dirroot . '/mod/flexbook/' . self::RULE));
        $this->assertSame([self::DYNAMIC, self::DYNAMIC], $reads, 'is_staff() and require_staff() ask the capability');
    }

    /**
     * The scan tells a bare read from what is not one.
     *
     * The control for the test above: a scan that matched nothing would pass it on a clean tree.
     *
     * @return void
     */
    public function test_the_scan_tells_the_shapes_apart(): void {
        $code = <<<'PHP'
            <?php
            require_capability('mod/flexbook:edit', $context);
            if (!\has_capability("mod/flexbook:viewreport", $context)) {
                return;
            }
            has_any_capability(['mod/flexbook:manage', 'mod/flexbook:addinstance'], $context);
            has_capability($capability, $context);
            has_capability("$prefix:edit", $context);
            has_capability('moodle/contentbank:access', $context);
            require_capability('mod/flexbook:view', $context);
            has_capability('moodle/site:accessallgroups', $context);
            self::require_capability($courseid, 'mod/flexbook:manage');
            $this->has_capability('mod/flexbook:edit', $context);
            coursestaff::require_staff($context, 'mod/flexbook:edit');
            // A comment: has_capability('mod/flexbook:edit', $context).
            function require_capability($capability, $context) {
            }
            PHP;
        $this->assertSame([
            'mod/flexbook:edit',
            'mod/flexbook:viewreport',
            'mod/flexbook:manage|mod/flexbook:addinstance',
            self::DYNAMIC,
            self::DYNAMIC,
            'moodle/contentbank:access',
        ], self::staff_reads($code));
    }
}

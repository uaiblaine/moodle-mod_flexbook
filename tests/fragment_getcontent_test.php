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
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/flexbook/lib.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/flexbook_fixture.php');
require_once($CFG->dirroot . '/mod/flexbook/tests/fixtures/servergraded_contenttype.php');

/**
 * Tests for the getcontent fragment callback.
 *
 * The interaction type in these fixtures is the test-only fbtestfixture_graded, whose get_content()
 * answers with the arguments it was handed. That is what makes the rebuild observable: the payload
 * comes back as JSON, and every value in it can be compared against the row and against what the
 * request tried to substitute. A type no content type provides would not do: a learner gets nothing
 * for such a row.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\flexbook_output_fragment_getcontent::class)]
final class fragment_getcontent_test extends \advanced_testcase {
    use flexbook_fixture;

    /** @var \stdClass The activity under test. */
    private $flexbook;

    /** @var \stdClass An interaction of the fixture type, which echoes its arguments. */
    private $item;

    /**
     * One activity with one interaction of the fixture type.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->flexbook = $this->create_flexbook();
        set_config(
            'enablecontenttypes',
            get_config('mod_flexbook', 'enablecontenttypes') . ',fbtestfixture_graded',
            'mod_flexbook'
        );
        $this->item = $this->create_item($this->flexbook, [
            'type' => 'testgraded',
            'content' => 'stored',
            'contentid' => 42,
        ]);
    }

    /**
     * Everything the handler reads is rebuilt from the row, not taken from the posted payload.
     *
     * The prop names a class that really exists, because that is the payload the old callback
     * accepted: it instantiated whatever class the blob named. Instantiating \stdClass with an
     * argument is an error, so a callback that still reads the class from the request fails here
     * rather than quietly agreeing with the assertions.
     *
     * @return void
     */
    public function test_arguments_are_rebuilt_from_the_row(): void {
        $learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $this->flexbook->courseid, 'student');
        $this->setUser($learner);

        $result = json_decode(flexbook_output_fragment_getcontent([
            'id' => $this->item->id,
            'contextid' => $this->flexbook->contextid,
            'content' => 'injected',
            'contentid' => 999999,
            'editmode' => 1,
            'prop' => json_encode(['class' => '\\stdClass']),
        ]), true);

        $this->assertIsArray($result, 'The callback should have answered with its rebuilt arguments.');
        $this->assertSame('stored', $result['content']);
        $this->assertEquals(42, $result['contentid']);
        $this->assertEquals($this->item->id, $result['id']);
        $this->assertSame('flexbook', $result['plugin']);
        $this->assertArrayNotHasKey('prop', $result);
    }

    /**
     * editmode is the one argument that survives, and only for someone who may edit here.
     *
     * @return void
     */
    public function test_editmode_is_granted_only_to_an_editor(): void {
        $learner = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $this->flexbook->courseid, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $this->flexbook->courseid, 'editingteacher');

        $request = [
            'id' => $this->item->id,
            'contextid' => $this->flexbook->contextid,
            'editmode' => 1,
        ];

        $this->setUser($learner);
        $aslearner = json_decode(flexbook_output_fragment_getcontent($request), true);
        $this->assertFalse($aslearner['editmode']);

        // The control: the same request from an editor keeps it, so the false above is the
        // capability check and not the argument being dropped outright.
        $this->setUser($teacher);
        $asteacher = json_decode(flexbook_output_fragment_getcontent($request), true);
        $this->assertTrue($asteacher['editmode']);
    }

    /**
     * The callback is authorised against the activity that owns the interaction.
     *
     * @return void
     */
    public function test_refuses_an_activity_the_caller_cannot_view(): void {
        $stranger = $this->getDataGenerator()->create_user();
        $this->setUser($stranger);

        $this->expectException(\moodle_exception::class);
        flexbook_output_fragment_getcontent([
            'id' => $this->item->id,
            'contextid' => $this->flexbook->contextid,
        ]);
    }

    /**
     * An enrolled learner without view access is refused too, not only an outsider.
     *
     * Which guard does the refusing is core's business rather than this callback's: taking
     * mod/flexbook:view away makes the course module not uservisible, so require_login() throws
     * before require_capability() is reached. The capability line stays as defence in depth — it is
     * what would refuse if core ever stopped feeding the capability into uservisible — but no test
     * can pin it while core refuses first, and pretending otherwise would be the kind of assertion
     * that certifies nothing.
     *
     * @return void
     */
    public function test_refuses_a_learner_whose_view_capability_is_prohibited(): void {
        $learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $this->flexbook->courseid, 'student');

        $context = \context_module::instance($this->flexbook->cmid);
        $studentrole = $this->getDataGenerator()->create_role();
        role_assign($studentrole, $learner->id, $context->id);
        assign_capability('mod/flexbook:view', CAP_PROHIBIT, $studentrole, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($learner);
        // The preconditions: really enrolled, and really without the capability.
        $this->assertTrue(is_enrolled($context, $learner->id));
        $this->assertFalse(has_capability('mod/flexbook:view', $context));

        $this->expectException(\moodle_exception::class);
        flexbook_output_fragment_getcontent([
            'id' => $this->item->id,
            'contextid' => $this->flexbook->contextid,
        ]);
    }

    /**
     * An interaction id that names nothing is refused rather than half-answered.
     *
     * @return void
     */
    public function test_refuses_a_request_without_an_interaction_id(): void {
        $this->setAdminUser();

        try {
            flexbook_output_fragment_getcontent(['contextid' => $this->flexbook->contextid]);
            $this->fail('A request naming no interaction should have been refused.');
        } catch (\moodle_exception $e) {
            /* Named, because MUST_EXIST further down raises a moodle_exception too: asserting only
               the class leaves the guard removable without the test noticing. */
            $this->assertSame('invalidaccess', $e->errorcode);
        }
    }

    /**
     * A content type this site may not use cannot be driven through the fragment.
     *
     * The licence half of the allow list, ported from upstream's fragment_allowlist_test and
     * rewritten against this callback: upstream reads the class out of the browser payload and so
     * can assert on a made-up class name, while here the class comes from the row's own type, so
     * the type has to be real and then taken out of use underneath it.
     *
     * The control matters. Asserting only that a deactivated type is refused would also pass if
     * the class had never resolved at all -- which is the state every other test in this file is
     * in, because the fixture type has no handler. So the same row is driven once while the type
     * is usable, and that call must NOT produce the refusal shape.
     *
     * @return void
     */
    public function test_a_deactivated_content_type_is_refused(): void {
        $this->setAdminUser();

        /* The authoring list, not the $fromview one: build_activitytypes() unsets stringcomponent
           when $fromview is true, and that is the component name the activation config is keyed by.
           The names are the same in both lists, which is what the callback's class map is keyed on. */
        $target = null;
        foreach (\mod_flexbook\util::get_all_activitytypes() as $properties) {
            $component = $properties['stringcomponent'] ?? '';
            if ($component === '' || empty($properties['class']) || !class_exists($properties['class'])) {
                continue;
            }
            if (!\mod_interactivevideo\local\contenttype_activation::is_usable($component)) {
                continue;
            }
            $target = $properties;
            break;
        }
        if ($target === null) {
            $this->markTestSkipped('No usable flexbook content type with a loadable handler is installed here');
        }

        $item = $this->create_item($this->flexbook, [
            'type' => $target['name'],
            'content' => 'stored',
            'contentid' => 43,
        ]);
        $args = ['id' => $item->id, 'contextid' => $this->flexbook->contextid];

        /* Control: while the type is usable the class resolves, so the callback either returns the
           handler's output or fails inside it. Either way it must not return the refusal shape --
           if it does, the assertion below proves nothing. */
        $refusal = null;
        try {
            $refusal = flexbook_output_fragment_getcontent($args);
        } catch (\Throwable $e) {
            $refusal = null;
        }
        if ($refusal !== null) {
            $rebuilt = json_decode($refusal, true);
            $this->assertFalse(
                is_array($rebuilt) && ($rebuilt['id'] ?? null) == $item->id && !isset($rebuilt['html']),
                'Precondition: a usable content type must not take the refusal path'
            );
        }

        // Mark the component paid and leave it unactivated, as registering a purchase would.
        $known = \mod_interactivevideo\local\contenttype_activation::get_paid_components();
        $known[] = $target['stringcomponent'];
        set_config(
            \mod_interactivevideo\local\contenttype_activation::CONFIG_PAIDCOMPONENTS,
            implode(',', array_unique($known)),
            'mod_interactivevideo'
        );
        \mod_flexbook\util::invalidate_items_cache($this->flexbook->cmid);
        $this->assertFalse(
            \mod_interactivevideo\local\contenttype_activation::is_usable($target['stringcomponent']),
            'Precondition: the content type must now be unusable'
        );

        $result = json_decode(flexbook_output_fragment_getcontent($args), true);
        $this->assertIsArray($result, 'A refused fragment echoes its rebuilt arguments back');
        $this->assertEquals($item->id, $result['id']);
        $this->assertSame('flexbook', $result['plugin']);
    }
}

# Server-graded items in Flexbook

The contract is `mod_interactivevideo`'s, and its full text is that plugin's
`docs/server-graded-items.md` (version `2026101500`, the dependency floor of this one). A content type
written against it works in both modules. This note records what is specific to Flexbook.

## The content type side

Unchanged: the type overrides `learner_item(\stdClass $item, \context $context): \stdClass` and
declares `public $servergraded = true;` on its main class (both declared on `\ivplugin_richtext\main`).
A type reaches Flexbook only when its `get_property()` answers `'flexbook' => true`.

## Where Flexbook calls `learner_item()`

For a viewer without `mod/flexbook:edit` (the parent's projection helpers read this module's
capability through `util::item_edit_capability()`; `mod/interactivevideo:edit` decides nothing here):

| Path | Where |
|---|---|
| the player's `annotations` block | `view.php`, `util::get_items_for_viewer($cm->id, $context)` |
| the embed page's `annotation` block | `embed.php`, `util::project_item_for_viewer()` |
| the `$arg` handed to `get_content()` | `flexbook_output_fragment_getcontent()` in `lib.php` |

Flexbook's rows are arrays on the payload paths: the type receives an object and the module turns the
result back into an array. A learner gets no row whose type no enabled content type declares, and an
empty render for one. `id`, `type`, `annotationid`, `cmid` and `contextid` are copied back from the
stored row after the projection, and a server-graded type with no `learner_item()` makes the payload
throw rather than send its rows whole. The editor page (`interactions.php`) requires `mod/flexbook:edit`.
`import_items` asks `util::require_import_source_access()` of every source activity before it copies anything:
the caller may enter the source course (an active enrolment, or a role that views the course without one), sees
the activity (`uservisible`, so a hidden or restricted one is refused) and holds `mod/flexbook:edit` on it. The
capability alone is not the rule, because core keeps a role after the enrolment that gave it is suspended or
ends. `mod_interactivevideo` keeps the same rule for its import, and `tests/import_source_rule_test.php` asks
both about the same callers. The report (`report.php`) sends the stored
rows, answer keys included, to every `mod/flexbook:viewreport` holder (manager and editingteacher by
default): **granting `:viewreport` without `:edit` to a learner-like role exposes the keys.**

## `save_progress` and `record_graded_completion()`

- `\mod_flexbook\util::save_progress()` (the `mod_flexbook_save_progress` web service), and the
  `mod_flexbook_save_log` and `mod_flexbook_upload_recording` web services, refuse a server-graded
  interaction (mark-done and un-mark alike) with `moodle_exception('servergradeditem', 'mod_flexbook')`,
  deciding from the stored row's type, through the inherited `require_client_writable_type()`. They
  also refuse a type no enabled content type declares (`contenttypeunknown`). That matters more here
  than in the parent: Flexbook's completion items keep interactions of disabled types, so without it
  switching a grading type off would make its interactions writable from the browser.
- A learner's `mod_flexbook_delete_own_completion_data` refuses a server-graded interaction with the same
  `servergradeditem`. The activity's "Allow deleting own progress data" is wider on purpose, and its setting
  says so: `mod_flexbook_delete_progress` then deletes the learner's whole row, server-graded results included.
- The same clear refuses an interaction whose type keeps its own log rows (`is_log_owned_type()` on the
  stored type) with `moodle_exception('ownedlogitem', 'mod_flexbook')`: its records are withdrawn through
  the type's own services, or by a grader's `mod_flexbook_delete_completion_data`.
- `\mod_flexbook\util::record_graded_completion(int $cmid, int $userid, int $itemid, array $detail,
  string $logdetails, bool $markdone = true, bool $replace = false): \stdClass` overrides the parent's.
  `$replace` is the parent's "last attempt counts" switch. Flexbook has no XP floor, so every write
  already replaces the learner's own earlier result; what the flag decides here is the XP a teacher set in the report
  (`xpOverridden`), which stands against every later write but one with `$replace = true`: a retake that is not "the last
  attempt counts" keeps the teacher's XP, higher or lower, also after the learner withdrew the interaction. A withdrawal
  (`$markdone = false`) of an interaction whose tracking is neither `manual` nor `view` is a failed retake and ends it. A type
  whose last attempt counts passes `$replace = true` always, also when the interaction is not completed at that moment: the
  learner may have cleared it, and the teacher's XP is kept then. **It takes the course
  module id**, as everything keyed on `flexbook_completion.cmid` does, where the parent takes an
  interactivevideo instance id. Call it positionally.
- What it checks and trusts is the parent's list, with two Flexbook differences: the interaction must
  have `hascompletion` (Flexbook has no trim window or skip segments), and a missing `xp` is stored as
  0 explicitly, because `util::sum_completed_xp()` credits a detail without `xp` the interaction's
  configured worth.
- It writes through the same private `commit_item_completion()` as `save_progress()`: the completion
  lock (`COMPLETION_LOCK_WAIT`), the merge, the log row in the same transaction, the grade from the
  XP, the outcomes and `update_state`. Without a completion threshold the activity counts as complete
  once every reachable interaction is completed (the client path still takes the client's flag).
- A client save's clamped XP now also recomputes the detail's `percent` and patches its `reportView`,
  which `mod_interactivevideo` already did and Flexbook did not.

## Types that keep their own log rows: `$ownslog`

A content type that keeps its own records in `flexbook_log` (told apart by `char1`) and validates them
in its own services declares `public $ownslog = true;` on its main class, as described in the parent's
document. `is_log_owned_type()` and `require_client_writable_log_type()` are inherited from the parent
and resolve through this class's handler lookup. For an interaction of such a type, deciding from the
stored row's type:

- `mod_flexbook_save_log` and `mod_flexbook_upload_recording` refuse it with
  `moodle_exception('ownedlogitem', 'mod_flexbook')`, after everything `require_client_writable_type()`
  refuses.
- A client `save_progress` (mark-done or un-mark) saves the completion as usual, an un-mark of a completed
  interaction under the rule of the learner's own clear as for any type, and skips the log block whole: no
  row is inserted, none is overwritten with the posted type and details, and an un-mark deletes none.

Not changed: `record_graded_completion()` still writes and withdraws the log row a grader hands it, and
the teacher's clears, the progress deletes and privacy erasure still delete the rows and their files.

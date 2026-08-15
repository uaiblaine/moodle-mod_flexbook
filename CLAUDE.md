# Claude instructions for `mod_flexbook`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin.

Plugin context: a Moodle **activity module** ("Flexbook") that presents a
sequence of interactions — rich text, quizzes, embedded content — as a
navigable book, tracking per-learner completion and XP. It owns five tables
(`flexbook`, `flexbook_items`, `flexbook_completion`, `flexbook_log`,
`flexbook_settings`, `flexbook_defaults`) and its interaction types are
separate `local_iv*` plugins shared with `mod_interactivevideo`. Supports
Moodle **4.5 through 5.2** (`$plugin->requires = 2024100700`,
`$plugin->supported = [405, 502]`). CI is the moodle-an-hochschulen reusable
workflow, one job per supported branch in `.github/workflows/ci.yml` —
**update those jobs when `supported` changes**. This repo is mounted into
m405, m501 and m502 at `mod/flexbook` (see `~/dev/moodle-dev/plugins.conf`).

This is a **fork** of `sokunthearithmakara/moodle-mod_flexbook` (remote
`upstream`). Much of the tree is upstream-authored; where a fleet rule and the
upstream style collide, prefer the fleet rule in code you are already
rewriting and leave the rest alone — a sweep makes every future upstream merge
a conflict.

## Commands

```sh
mdl ci moodle-mod_flexbook                          # one leg (5.1/php8.3/pgsql), NOT the pipeline
mdl ci moodle-mod_flexbook --branch MOODLE_405_STABLE   # the floor — run before every push
mdl ci moodle-mod_flexbook --branch MOODLE_502_STABLE   # the ceiling — likewise
mdl phpunit m501 mod_flexbook                       # targeted tests
mdl grunt m501 mod/flexbook                         # rebuild amd/build (commit with src)
```

`mdl ci` resolves `$plugin->dependencies` from `plugins.conf` and mounts
`mod_interactivevideo` as an extra plugin. GitHub does the same through
`plugin-dependencies` in `ci.yml`. **Without it nothing under `classes/` can
load at all** — see the dependency gotcha below.

## Architecture gotchas

- **`cmid` means a `course_modules.id` here. This is INVERTED relative to
  `mod_interactivevideo`, where the column of the same name holds an instance
  id.** `flexbook_items.cmid`, `flexbook_completion.cmid` and
  `flexbook_log.cmid` are all course-module ids (`db/install.xml:64,90,123`
  declare `REFTABLE="course_modules"`); the column that holds the **instance**
  id is `flexbook_items.annotationid`. Porting code from the sibling plugin
  without re-checking every id silently addresses the wrong activity, and the
  failure is quiet in both directions: a predicate that matches nothing looks
  like "no data", and one that matches an unrelated activity looks like
  success. Four separate defects of exactly this shape have been fixed —
  instance deletion, course reset, backup/restore, and the privacy export —
  and each was invisible until a test asserted the row count. **Check every id
  you touch, and prefer the `resolve_*` helpers over reading a column.**

- **`classes/util.php` shares nothing with its parent.** It declares
  `extends \interactivevideo_util` and overrides ~29 of its methods, every one
  a self-contained full copy operating on flexbook's own tables
  (`grep -c 'parent::' classes/util.php` → 0). No fix made in
  `mod_interactivevideo` reaches this plugin; each has to be ported by hand and
  re-checked against the id convention above. The constants and helpers this
  class adds are deliberately named so they cannot collide with the parent's
  (`COMPLETION_LOCK_WAIT`, `ITEM_QUICK_EDIT_COLUMNS`, `get_or_create_progress`),
  because the parent declares near-identical names whose positional parameters
  mean different things.

- **`mod_interactivevideo` is a load-time dependency, not just a declared
  one.** `classes/util.php:20` does `require_once` on its `locallib.php` and
  the class extends `interactivevideo_util`, so nothing under `classes/` can be
  autoloaded without it present. That is why every CI leg cross-installs it,
  and why a PHPUnit run that "passes" without it has run nothing.

- **The PHP floor comes from that dependency, and is why `supported` starts at
  405.** `interactivevideo_util::copy_item()` declares a `mixed` return type;
  return types are covariant, so this plugin's override must repeat it. Before
  PHP 8.0 `mixed` is not reserved, so inside `namespace mod_flexbook` it parses
  as a class name and every class in the plugin becomes a fatal at autoload
  (measured on `MOODLE_401_STABLE` with PHP 7.4). Any branch whose minimum PHP
  is below 8.0 cannot be supported, whatever `version.php` claims.

- **Every writer of `flexbook_completion` holds the per-(course module, user)
  lock**, via `util::get_completion_lock()`. The exceptions are named in
  `util::COMPLETION_UNLOCKED_COLUMNS` — `details`, `lastviewed`, `timeended` —
  which `save_interaction_data` writes one column at a time and deliberately
  without the lock, because the browser sends that request through
  `navigator.sendBeacon` on every tab switch and unload. That is only sound
  while locked writers stay inside the columns they computed, so they must go
  through `util::write_owned_completion_fields()`, which **throws** rather than
  accept one of those three. Handing `update_record()` a whole record read
  before a beacon landed puts the learner's reading position back.

- **Authorisation is evaluated against the record, never against the
  `contextid` in the request.** Every web service accepts one and it decides
  nothing: `classes/external/actions.php` resolves the course module from the
  object being written (`util::resolve_item_context()`,
  `resolve_cm_context()`, `resolve_instance_context()`,
  `resolve_completion_context()`) and checks the capability there, then passes
  the *resolved* context id down. Anything naming a user id also goes through
  `util::require_user_access()`. Adding an endpoint that checks
  `has_capability(..., context::instance_by_id($contextid))` reopens a hole
  where the capability held in one course reaches every course.

- **XP is recomputed, and must not be ratcheted.** `save_progress()` totals the completed
  interactions through `util::sum_completed_xp()`, which credits a detail's own `xp` when it has one
  and the interaction's configured worth when it does not. The obvious-looking guard — refusing a
  recomputed total lower than the stored one — is a trap that shipped once already: with any detail
  predating per-interaction XP present it silently swallows the XP just earned on a mark-done
  (stored 10 plus a fresh 10 recomputes to 10, which is not lower, so 10 is kept), and it does not
  apply at all on an un-mark, where the same under-count writes zero. Both directions must recompute
  under the same rule. `report_helper::sum_earned_xp()` is the shared helper that under-counts; do
  not call it from the save path.

- **`util::quick_edit()` writes a column name into the statement.**
  `$DB->set_field()` interpolates the column rather than binding it, so the
  field is checked against `util::ITEM_QUICK_EDIT_COLUMNS` — an allowlist, so a
  column added by a later upgrade is unwritable until someone decides
  otherwise. Adding an inline-editable field means adding it there too; the
  failure is an exception naming the field, not a silently ignored edit.

- **The `fb_items` cache is keyed by the course module id.** Read through
  `util::get_cached_items()` and invalidate through
  `util::invalidate_items_cache()`; the miss is an identity check against
  `false`, so an activity with no interactions caches its empty list instead of
  querying on every page load. `invalidate_items_cache()` is public because
  several `local_iv*` content types insert into `flexbook_items` from their own
  forms without passing through `classes/form/base_form.php` and have to be
  able to call it. `util::save_progress()` re-reads and re-invalidates once
  before refusing an unknown interaction id, so a stale cache cannot tell a
  learner their answer is not a real one.

- **`flexbook_output_fragment_getcontent()` takes only the interaction id from
  the request.** The handler class comes from the row's own `type` through the
  content-type registry, and the arguments the handler reads are rebuilt from
  the row. The posted `prop` blob is a decoration the editor's JavaScript
  attaches from the client-side registry — it is not a stored column and must
  never decide a class name or a `contentid`.

## Testing notes

- **Tests that load `classes/external/actions.php` must be
  `@runTestsInSeparateProcesses`.** That class is written against the
  unqualified `external_*` names and gets them from
  `require_once($CFG->libdir . '/externallib.php')`, which from Moodle 4.6
  refuses to be included by a test in the shared process. The namespaced
  `core_external\*` classes only exist from 4.2, and `supported` starts at 405,
  so the unqualified names could be modernised — but only in a commit that
  also drops 4.5. Keep web-service tests in their own file so the isolation
  cost is not paid by the rest.
- **`@covers` stays in docblocks, not PHP attributes,** while `supported`
  includes 405: moodle-cs on the 4.05 leg cannot see attributes and reports
  `TestCaseCovers.Missing` for every method in the file. Convert in the same
  commit that raises the floor above 405. Note the two moodle-cs divergences
  measured here — a camelCase method name fails only on 5.02, a lowercase
  comment start fails only on 4.05 — so neither end of the range is a superset
  of the other. Run both.
- **There is no test generator**, so `tests/fixtures/flexbook_fixture.php`
  hand-inserts the `course_modules` and `{flexbook}` rows. That means
  `flexbook_add_instance()` is exercised by nothing; a test that needs the
  grade item, the poster file area or the calendar event has to build them.
- **Lock-refusal tests** point `$CFG->lock_factory` at
  `tests/fixtures/unavailable_lock_factory.php`. Keep its `supports_recursion()`
  and `extend_lock()` methods: `core\lock\lock_factory` declares them on 4.01
  and 4.02, and a class missing them is a fatal raised by the test file itself,
  which kills the whole PHPUnit leg rather than one test.
- **Assertions about absence need a control.** Every id-convention defect above
  produces "no rows", which is also what a broken fixture produces — so a test
  that a reset removed something must also assert that a row keyed by a
  colliding number survived, and a test that a backup carried something must
  assert the activity itself arrived.

## Known gaps

Recorded so nobody rediscovers them; none are fixed yet.

- `classes/output/mobile.php:77` mints a browser session from a token in the
  query string without checking `validuntil`, `iprestriction`, `tokentype`, the
  service being enabled, or the user being active — and `view.php` reaches it
  before `require_login()`. Replacing it means redesigning the app embed, not
  just deleting the path.
- `db/services.php` registers `mod_flexbook_get_draft_itemid` against a method
  that does not exist.
- No `lang/pt_br`; `lang/km` is 29 keys behind `lang/en`.
- No Behat coverage, so no test of any kind renders `view.php`, `report.php`,
  `index.php`, `embed.php` or `manage.php`.
- `classes/form/base_form.php` authorises `mod/flexbook:addinstance` against the
  submitted `contextid` and then writes the submitted item id. Two reviewers
  raised it and two verifiers refuted it — the dynamic-form machinery may already
  bind them — but it has not been settled either way, and the sibling plugin
  fixed a hole of exactly this shape.
- The 21 web service functions all return their payload as one `PARAM_RAW`
  scalar, so `execute_returns()` is not the allowlist the fleet standard expects.
  Declaring real structures means rewriting every AMD consumer of `result.data`.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.

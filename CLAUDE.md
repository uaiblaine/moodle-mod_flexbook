# Claude instructions for `mod_flexbook`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin.

Plugin context: a Moodle **activity module** ("Flexbook") that presents a
sequence of interactions — rich text, quizzes, embedded content — as a
navigable book, tracking per-learner completion and XP. It owns six tables
(`flexbook`, `flexbook_items`, `flexbook_completion`, `flexbook_log`,
`flexbook_settings`, `flexbook_defaults`) and its interaction types are
separate `local_iv*` plugins shared with `mod_interactivevideo`. Supports
Moodle **5.3.1 and later, 5.3 only** (`$plugin->requires = 2026100501`,
`$plugin->supported = [503, 503]`), since version 2026112000: the range of
`mod_interactivevideo` from its 2026111900, whose report classes this module's
report is built on. CI is the moodle-an-hochschulen reusable workflow, one job
per supported branch in `.github/workflows/ci.yml` (only `ci-503` now) —
**update those jobs when `supported` changes**. This repo is mounted into
every stack its `supported` range covers (m503, m503b) at `mod/flexbook` (see `~/dev/moodle-dev/plugins.conf`).

This is a **fork** of `sokunthearithmakara/moodle-mod_flexbook` (remote
`upstream`). Much of the tree is upstream-authored; where a fleet rule and the
upstream style collide, prefer the fleet rule in code you are already
rewriting and leave the rest alone — a sweep makes every future upstream merge
a conflict.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-mod_flexbook --branch MOODLE_503_STABLE   # one leg; a bare `mdl ci` picks 5.1, which this plugin no longer supports
mdl ci moodle-mod_flexbook --matrix                 # every leg of ci.yml (5.3 x PHP x DB)
mdl phpunit m503 mod_flexbook                       # targeted tests
mdl grunt m503 mod/flexbook                         # rebuild amd/build (commit with src)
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

- **The server-graded item helpers are inherited, not copied.**
  `project_items_for_viewer()`, `project_item_for_viewer()`,
  `get_items_for_viewer()`, `get_contenttype_handler()` and
  `is_server_graded_type()` come from the parent and dispatch through `static::`
  into this class's `get_items()`, `get_all_activitytypes_unfiltered()`,
  `enabled_types_config()` and `item_edit_capability()` overrides. Its own
  `record_graded_completion()` (keyed by course module id) and the private
  `commit_item_completion()` it shares with `save_progress()` are copies, as
  everything else here is. Contract: `docs/server-graded-items.md`, and the
  parent's document of the same name.

- **`mod_interactivevideo` is a load-time dependency, not just a declared
  one.** `classes/util.php:20` does `require_once` on its `locallib.php` and
  the class extends `interactivevideo_util`, so nothing under `classes/` can be
  autoloaded without it present. That is why every CI leg cross-installs it,
  and why a PHPUnit run that "passes" without it has run nothing.

- **`copy_item()` keeps its `: mixed` return type deliberately, and the reason
  changed with the 2026-09-05 upstream sync.** It used to be simple covariance:
  the parent declared `: mixed`, so the override had to repeat it. Upstream then
  dropped the declaration from both (their `d90cc48`), and this fork **declined**
  that half of the commit. PHP permits a child to ADD a return type where the
  parent declares none, but **not** to omit one where the parent declares
  `mixed` — that is a fatal at class load. Measured both directions on PHP 8.3
  (m405) and 8.4 (m502). So `: mixed` is the only spelling valid against both
  parents, and the dependency pin cannot pick between them: the sibling's
  `fdd84c1` (with `: mixed`) and `a9bd142` (without) **both** carry version
  `2026090302`. Raising the floor is therefore not an alternative fix. Note the
  cost is real but already paid — `mixed` is unreserved before PHP 8.0, so inside
  `namespace mod_flexbook` it would parse as a class name and fatal every class
  at autoload (measured on `MOODLE_401_STABLE` with PHP 7.4).

- **The 5.3.1 floor comes from the dependency, not from this module's code.**
  `mod_interactivevideo` is 5.3.1+ only from its 2026111900, and this module's
  report rows and sortable columns filter through its `report_field_visibility`
  (2026112002), so no older line of it can carry this one. The 4.5-5.2 stacks keep
  the frozen IV 2.4 line, which this module's 2026112000 cannot install against.
  Before that, the 405 floor came from the dependency's own `version.php`, from
  `db/hooks.php`'s 4.4+ hook classes and from `classes/courseformat/overview.php`'s
  5.0 API. Upstream's `[400, 502]` is unreachable for this fork.

- **The completion percentage has two sets, and they are not the same set.** The
  NUMERATOR is every `hascompletion` interaction, so work a learner already did
  still counts after its content type is deactivated. The DENOMINATOR is only the
  subset whose type the site may use, because `view.php` serves
  `get_usable_activitytypes()` and a deactivated interaction never renders —
  counting it capped the achievable percentage below the threshold. Concretely:
  an activity was uncompletable whenever the threshold exceeded the share of
  interactions still usable, so at the common threshold of 100% a single
  deactivated page was enough. Filtering BOTH sets is the obvious reading and is
  wrong: it withdraws the learner's own completed work, so someone who had
  finished on the strength of that content loses a completion already awarded.
  The shape as written cannot lower anyone's percentage — the numerator is fixed
  and the denominator can only shrink. With every type deactivated it falls back
  to the full set rather than dividing by zero, which is exactly today's
  behaviour. `util::get_completion_inputs()` returns both as `items` and
  `reachable`; `items` must stay whole because it also feeds the XP total and the
  save-path validation, and narrowing it would shrink a learner's stored XP the
  moment a licence lapsed. The rule and the stored percentage are separate
  implementations reading separate sources — the rule queries the table so its
  reads stay inside the primary-database pin, the save path reads the items cache
  — so `custom_completion_test` pins that they agree.

- **Three getters name the content types, and which one a caller uses is a
  decision, not a detail.** `util::get_usable_activitytypes()` drops an
  unactivated type outright and is what `view.php` and `embed.php` serve
  learners. `get_all_activitytypes($fromview)` keeps it but flags it `inactive`
  so a teacher still sees their content — `interactions.php`, `report.php`,
  `manage.php` and `actions.php` use it on purpose, and switching them to the
  usable list would delete those rows from the teacher's editor
  (`amd/src/interactions.js` filters annotations against this list) and make the
  `iv-type-inactive` styling dead code. `get_all_activitytypes_unfiltered()`
  enforces nothing and exists for the parent's `get_component_for_type()` memo.
  `lib.php`'s fragment callback uses `get_all_activitytypes(true)`, which already
  excludes unusable types because the builder `continue`s them when `$fromview`.

- **`util::enabled_types_config()` is an override the parent calls by name, and
  it must route through `installed_contenttypes::get_enabled()`.** Upstream's
  version reads `get_config()` raw, which loses the fallback and makes an unset
  setting mean "no content types at all" instead of "every installed one" — the
  exact defect this fork fixed. It has to keep returning a comma-separated
  **string**, because the parent uses it as a memo key.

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

- **What follows the progress is written by `\mod_flexbook\local\learner_results::derive()`,
  never by the writer.** The grade, the outcome ratings and core's completion come
  after the completion lock, so two writers can reach them in the opposite order
  of their commits; `derive()` reads the row again under the learner's results lock
  (Interactive Video's `learner_results::serialise()`) and writes the three from it.
  A new writer of a completion row calls it after its commit, with no completion lock
  held; `learner_results_test::test_the_writers_of_a_grade_are_the_ones_known` fails on
  a `grade_update()` elsewhere. `flexbook_update_grades()`, core's door to the grades,
  computes them all from the stored XP and writes them outside the lock;
  `flexbook_settle_grades()` then derives again the learners whose progress moved
  meanwhile. It is not called on a settings save: an interaction added or removed
  must not move a grade until its learner's next save, so only switching grading on
  queues it (`\mod_flexbook\task\backfill_grades`). Upstream calls it on every save
  and reads the grades back from the gradebook: keep ours on a sync.

- **`allowdeleteprogress` lives in two groups and nowhere else.** The form stores it in
  `beforecompletionbehavior` and `aftercompletionbehavior`; `view.php` flattens the group
  of the learner's state in memory only. The server asks
  `util::own_progress_deletion_allowed()` or, for one interaction,
  `require_own_item_deletion_allowed()`, which also accepts the clear that follows the
  learner's own un-mark. A top-level key in a test fixture is a state no form writes.

- **`interactionclose` and `interactionrefresh` are told while the page is still in the document**, because the content types
  read their answers from its frame. On Refresh and when a page opened over another closes, a page completed with its answers
  goes first: a listener would save over the work the completion was given for. `toggleCompletion()` sets `answerslogged` on
  the page, false for a completion by view or by hand, whose answers only that save keeps; `view.js` reads it from the stored
  detail's `hasDetails` for a page completed on an earlier visit, and one whose detail does not say goes first. Turning
  the page leaves it in the document, so there the listener decides.
  Same rule and same name as in Interactive Video's base class, which this one does not extend. `getLogs()` waits for the
  `saveLog()` calls on their way.

- **The JSON in `advanced` goes into a backup through `backup_flexbook_json_element`**, which unescapes its slashes: the link
  encoders do not find `https:\/\/`. A new JSON column that can hold a link needs it, and its place in the decoder.

- **Every JSON block printed into `data_containers` is encoded with `$jsonflags`** (the HEX
  flags): the template prints it raw into a textarea, which decodes entities. Upstream has
  no flags in `view.php`, `interactions.php` and `report.php`;
  `page_payload_test` fails when a sync brings a bare one back.

- **One progress row per (cmid, userid), unique in the database since 2026122300**,
  as in Interactive Video (its `CLAUDE.md` says how the upgrade step works and why).
  `util::create_progress()` answers a refused insert with the row that won, so a new
  insert into `flexbook_completion` goes through it. Nothing searches for duplicates
  any more (the nightly task went in 2026122301): `completion_reconciler` is only the
  merge the 2026122300 step runs, for a site coming from any older version, and
  `settle()`, which the ad hoc task `settle_merged_progress` runs after it. The plugin
  has no `db/tasks.php`; core drops the old task's row at the upgrade. A test that needs
  two rows for a learner uses `tests/fixtures/duplicate_progress.php`, and its
  `merge_duplicates()` to merge them.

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
  not call it from the save path. An interaction that is not in `items` any more (deleted, no longer
  tracked) adds nothing and a detail adds at most its `percent` of today's worth, because the total it is divided by is
  today's; the share and its rounding are Interactive Video's `report_helper::gradable_xp()`, asked for one detail at a time; a
  deactivated type stays in `items` and keeps its XP. Interactive Video keeps the stored XP
  whole and takes the lost part out of the grade alone (`gradable_xp()`): do not mix the two rules.

- **The XP a teacher sets stands until a grader's `$replace` or the teacher changes it.** A live detail marks it with
  `xpOverridden`; the tombstone of the learner's own un-mark or clear keeps it as `overriddenXp`, and `commit_item_completion()`
  gives it back at the next completion. The share it was of the worth then is kept beside it (`percent`, `overriddenPercent` in
  a tombstone), and `teachers_xp_today()` alone says what the XP counts for once the worth changed: the save stores its answer
  in the detail and `sum_completed_xp()` counts by it. Do not send that XP through `gradable_xp()`, whose allowance for the
  rounding of old quizzes reads 1 of 2 as all of a lowered 1. The keys are the server's: `clean_posted_completion_detail()`
  drops a posted one.

- **`navigateToInteraction()` sets `state.direction` from its argument when its turn comes**, because the animation of the page
  before resets it. The skip rules and Interactive Video's chapter type read it: a chapter that is no cover leads on that way.
  The `popstate` handler passes `prev` and `replace`: a page the browser's history asked for gets no entry of its own, or
  Back could never pass a book that starts with such a chapter. The address without a page id stays in the history, since
  "Previously viewed" on the page a learner resumed at leads there.

- **The overview counts the learners the report lists** (a gradebook role in the course), not everybody enrolled.

- **What `flexbook_get_coursemodule_info()` puts in `customdata` is published** by core's course contents service to every
  learner the activity is listed for, locked or not. The end screen stays out of it, and `flexbook_cm_info_dynamic()` empties
  `intro` for a learner the activity is closed for (`locked_activity_data_test`).

- **No module calls Bootstrap's jQuery interface** (`.tooltip(`, `.modal(`, ...): on 5.3 some page loads have none. Use
  `mod_interactivevideo/bsplugin`. An upstream sync brings such calls back; `bootstrap_plugin_calls_test` fails on them.

- **`toggleCompletion()` tells the learner about a failed save itself**, because content types call it without waiting. A caller
  that says it its own way passes `{quiet: true}` in the details, which the overrides of the content types hand on.

- **`util::quick_edit()` writes a column name into the statement.**
  `$DB->set_field()` interpolates the column rather than binding it, so the
  field is checked against `util::ITEM_QUICK_EDIT_COLUMNS` — an allowlist, so a
  column added by a later upgrade is unwritable until someone decides
  otherwise. Adding an inline-editable field means adding it there too; the
  failure is an exception naming the field, not a silently ignored edit.
  A `content` edit that names a draft moves it through
  `\mod_interactivevideo\local\video\save_guard::save_draft()`, with `$requirefile`
  when the content points at that draft, and deletes nothing first: the
  interactivevideo type keeps its video in that area, and the guard is the only
  check on what becomes it. `local_ivform` sends `content` with no draft, which
  writes the text and leaves the files alone.

- **A pack import writes a video page's video through the same save guard.**
  `util::import_pack_from_draft()` never copies a `content` file of an
  `interactivevideo` row (`util::VIDEO_PAGE_TYPE`) from the archive:
  `stage_pack_videos()` puts each such page's files in a draft of the importer's
  and asks the guard before the transaction opens, and the loop moves that draft
  with `save_draft()`. The held set is `pasteable_video_hashes()`: bytes a video
  page holds in its own activity where the importer passes
  `require_import_source_access()`, so a pack brings no video a paste could not.
  Duplicate, paste (`copy_item_files()`) and restore still copy site files
  unguarded; that is the exemption's premise, not an oversight to copy.

- **A new row of `flexbook_items` gets its place in `flexbook.sequence` in the same request**, through
  `util::place_new_item()`, which deletes the row when the order cannot be written. The forms do it in
  `base_form::data_post_processing()`, where every content type's save ends, those that insert for
  themselves included. A row inserted elsewhere, or by a request that died, is still shown: `view.js` puts
  what the order misses last, as `sortForEditList()` does for the editor, because completion counts it.
  `import_items()` and `import_pack_from_draft()` write rows in a transaction and the order after it
  (core forbids a lock inside one); `undo_import()` is what both leave behind on a failure.

- **A pack is unpacked in a draft area of its own** (`$unpackedid`), never in a place two imports share.
  `util::PACK_VERSION` 2 says the text is as stored; upstream unescapes `&lt;` and `&gt;` in every pack, and
  `decode_pack()` does it only for what its version 1.1 wrote. Keep ours on a sync.

- **The map in `flexbook_completion.details` is written as an object** (`json_encode((object) ...)`): PHP
  writes an empty one as a list, which the player would fill as an array.

- **A completion percentage is read through `util::reachable_threshold()`.** The forms refuse more than
  100, but a restore and core's bulk completion forms do not ask them.

- **`mod_flexbook/enablecontenttypes` has exactly one reader:**
  `installed_contenttypes::get_enabled()`, which falls back to every installed
  type when the setting is unset or empty. Do not read the config directly —
  seven callers used to, and because only `settings.php` fell back, an unset
  setting meant "everything" on that page and "nothing" everywhere else. The
  one deliberate exception is `installed_contenttypes::get_all()`, which needs
  to know whether the setting exists in order to render the admin list.
- **The `fb_items` cache is keyed by the course module id.** Read through
  `util::get_cached_items()` and invalidate through
  `util::invalidate_items_cache()`; the miss is an identity check against
  `false`, so an activity with no interactions caches its empty list instead of
  querying on every page load. `invalidate_items_cache()` is public because
  several `local_iv*` content types insert into `flexbook_items` from their own
  forms without passing through `classes/form/base_form.php` and have to be
  able to call it. `util::save_progress()` re-reads and re-invalidates once
  before refusing an unknown interaction id, so a stale cache cannot tell a
  learner their answer is not a real one. The entry carries the mark the last
  `invalidate_items_cache()` left (`mark_<cmid>`, read before the rows), so a list
  read before a write and stored after it is a miss; a bare `delete()` of the key
  still empties it, without that protection.

- **`flexbook_output_fragment_getcontent()` takes only the interaction id from
  the request.** The handler class comes from the row's own `type` through the
  content-type registry, and the arguments the handler reads are rebuilt from
  the row. The posted `prop` blob is a decoration the editor's JavaScript
  attaches from the client-side registry — it is not a stored column and must
  never decide a class name or a `contentid`.

- **The app embed authenticates with a one-time key, not a token, and the
  distinction is the whole point.** `classes/output/mobile.php` mints a
  `user_private_key` (`EMBED_KEY_SCRIPT`, 60s, bound to `getremoteaddr()` and to
  the one cmid, deleted on redemption) and `view.php` trades it for a session
  through `login_with_embed_key()`, which follows
  `admin/tool/mobile/autologin.php` step for step. Do not "simplify" this back
  to a web service token: `generate_token_for_current_user()` hands back the
  account's **existing** long-lived token rather than minting one, so a token is
  an API credential for the account, not a pass for one page view. Three
  consequences that read like bugs and are not — administrators are refused,
  non-HTTPS sites are refused, and disabling web services disables the embed.
  `view.php` reads the key with `optional_param` on purpose, because the app
  serves cached template HTML that still lacks a key for a while after an
  upgrade.
- **The app auto-logins the iframe too, but only once every six minutes — which
  is exactly why the key is load-bearing.** Measured against moodleapp `main`
  (9237d70, 2026-08-13): `core-iframe`'s `allowAutoLogin` defaults to true
  (`src/core/components/iframe/iframe.ts:87`) and same-site URLs go through
  `CoreSite.getAutoLoginUrl()`, but that returns the URL **unchanged** when the
  site has no `privatetoken`, when the `tool_mobile_get_autologin_key` call
  fails, and when less than `tool_mobile_autologinmintimebetweenreq` has passed
  since the last one (`src/core/classes/sites/site.ts:686-739`; the app falls
  back to 6 minutes and core's own default is 360s). So the **first** activity
  a learner opens in a six-minute window arrives already logged in — which is
  what `discard_embed_key()` is for, and it fires routinely, not in theory —
  and **every one after it inside that window arrives logged out**, where the
  embed key is the only thing that lets them in. Deleting the credential and
  relying on the app's auto-login would therefore have broken the embed for
  most navigations while looking correct on the first click.
- **Testing the embed in a browser needs `MoodleMobile` in the user agent, or
  you are testing something else.** Two core behaviours hang off the one
  substring check `core_useragent::is_moodle_app()`: `tool_mobile`'s
  `get_autologin_key` throws `apprequired`
  (`admin/tool/mobile/classes/external.php:311`), and the session cookie is
  issued `SameSite=Lax` instead of `None`
  (`lib/classes/session/manager.php:390`). Without it the app's auto-login can
  never run and the cookie is never sent into the cross-site iframe, so every
  load arrives logged out and only the first one — the one holding an unspent
  key — works. Measured: same URL, `SameSite=Lax` with a plain Chrome agent and
  `SameSite=None` with `MoodleMobile` appended. In Chrome, DevTools → Network
  conditions → User agent, and leave DevTools open. Verified end to end on
  m502 with all three states: core auto-login then `discard_embed_key`, key-only
  redemption inside the cooldown, and a refused key falling through to login.
- **`mobile_module_view()` must authorise its own `cmid`.** `tool_mobile` passes
  it straight from the request and validates nothing; core's docblock says the
  callback is responsible. The sibling `mod_interactivevideo` carried the same
  hole until its PR #10 (2026-08-15) closed it the same way, so that file is a
  reference again — with one difference this plugin has not taken: it feeds the
  template and the key `$cm->id`, the resolved course module, where this one
  still passes `$args->cmid` straight through. Not a hole (the key and the URL
  agree, and a value that resolves to a different row simply refuses), but the
  resolved id is the one to prefer.
- **A guest cookie is a session to `isloggedin()` and must not be one here.**
  `isloggedin()` returns true for the visitor account, so the obvious guard
  `!isloggedin() && $key !== ''` sends a guest-cookied request down the discard
  branch — which returns immediately for a guest, because that account is shared
  site-wide and spending "the guest's key" would revoke it for every concurrent
  guest. The key is then neither redeemed nor spent, which is the state the
  discard exists to prevent, and the learner reads an activity they are enrolled
  in as a visitor. Core reads it the other way in one line:
  `admin/tool/mobile/autologin.php:36` guards its already-logged-in branch with
  `isloggedin() and !isguestuser()`. Reachable on a default site — a refused key
  falls through to `require_login($course, true, $cm)`, and the login page that
  lands on offers guest access whenever `$CFG->guestloginbutton` is set, whose
  default is `'1'`. `handle_embed_request()` matches core; the `isguestuser()`
  clause in `discard_embed_key()` is now unreachable from `view.php` and only its
  own test says whether it is load-bearing.
- **An early `$PAGE->set_url()` truncates the return URL of every visitor, not
  just an embedded one.** `qualified_me()` answers from `$PAGE->url` the moment
  one is set (`lib/weblib.php`, guarded on `has_set_url()`), and that is what
  `require_login()` stores in `$SESSION->wantsurl` — so settling the URL early to
  keep the embed key out of the session also dropped `t`, `dm`, `df`, `embed`,
  `preview` and `forcetheme` for anyone sent to the login page, and a link shared
  to one page of a book came back pointing at its start. Scope it to
  `if ($iframe)`. The non-embedded path then matches what shipped before the embed
  work: `require_login()`, then one `set_url()` further down. `redirect()` never
  reads `$PAGE->url` — it only sets context, pagelayout and title — so the
  capability redirect above that call is safe with no URL set.
- **Only three of the nine `referrerpolicy` values withhold the path.** The list in
  `admin/settings/security.php` is identical on 4.5 and 5.2; `no-referrer`,
  `origin` and `strict-origin` are the three, and the other six — `default`,
  `unsafe-url`, `no-referrer-when-downgrade`, `same-origin`,
  `origin-when-cross-origin` and `strict-origin-when-cross-origin` — all send the
  whole URL to a **same-origin** subresource, which every asset on this page is.
  So a guard that only fires when the setting is unset looks configured and
  withholds nothing. Raise it from an allowlist. Defence in depth rather than a
  live leak: on most paths the key is spent before anything renders, and the
  exceptions are a session presenting somebody else's key and a refusal raised
  before the key is validated at all (plain http, web services off).

## Testing notes

- **The AMD modules can be run in a test**: `js/esm/tests/amd_page.ts` (Interactive Video's, adapted) reads `amd/src` of both
  modules and puts stand-ins in core's place, and the `jest` gate of `mdl ci` runs `player.test.ts` and `report.test.ts` on it.
  GitHub's pipeline and a mutation sweep run PHPUnit alone, so a guard of a script also has its line in
  `tests/player_controls_test.php`.
- **`classes/external/actions.php` imports the namespaced `core_external\*`
  classes** (as of the 1.5 sync) and no longer includes `externallib.php`. The
  web-service test files keep `#[RunTestsInSeparateProcesses]` as a precaution;
  keep web-service tests in their own file so that cost is not paid by the rest.
- **Test metadata is in PHP attributes** (`#[CoversClass]`, `#[CoversMethod]`,
  `#[CoversFunction]`, `#[CoversNothing]`, `#[RunTestsInSeparateProcesses]`), on
  the class: converted from docblocks when the floor went to 5.3.1. PHPUnit 11
  deprecates the docblock forms, and moodle-cs on 5.3 reads the attributes.
- **Two ways to build an activity, and they are not interchangeable.**
  `tests/generator/lib.php` goes through `add_moduleinfo()`, so it is the only
  path that runs `flexbook_add_instance()` and produces the grade item — use it
  whenever the test cares about anything that function creates.
  `tests/fixtures/flexbook_fixture.php` still hand-inserts the `course_modules`
  and `{flexbook}` rows; it is cheaper and stays for tests that only need
  something to point at. Two traps the generator absorbs, both silent if you
  build the record yourself: `endscreentext` has to arrive as the editor array
  with a **non-zero draft itemid**, because `add_instance()` only persists the
  text inside `if (!empty($moduleinstance->text['itemid']))` and otherwise
  stores an empty endscreen while reporting success; and a draft area belongs
  to a user, so the generator borrows the admin account when nothing is logged
  in, which is the normal state before a test's first `setUser()`.
- **Behat covers the routes, and only the routes** — with two deliberate
  exceptions, both properties no unit test can reach. `tests/behat/routes.feature`
  opens each of the six pages and asserts an element unique to that page —
  never the activity name, which the breadcrumb renders on all of them and
  which would therefore pass on a page whose body died. Interactions are
  declared with `the following "mod_flexbook > interactions" exist`, keyed by
  activity name; `tests/behat/behat_mod_flexbook.php` resolves the page URLs, so
  `embed.php` is reachable from a feature file that cannot know an item id. The
  exceptions are a refused embed key falling through to the login page, and a
  visitor followed through that redirect to prove the return URL kept its display
  options — the latter via the `View with options` page type and core's
  `the url should match` step, whose captured pattern **includes the quotes**, so
  the quote character is the preg delimiter and `/` inside needs no escaping.
- **Four ways an embed test passed against the very mutation it was written for.**
  All four were only found by reverting the guard and watching the suite stay
  green, and all four read like correct tests:
  - **Minting the key for the session holder.** Redeeming and discarding then
    produce the same two observations — that user logged in, that key gone — so
    the test cannot fail. Mint for **someone else**; the mutation it then catches
    is session takeover.
  - **Testing the guest clause with a learner's key.** `delete_user_key()` deletes
    by script and userid, so a learner's key survives a guest discard whether the
    clause is there or not. Mint the key **as the guest**.
  - **Leaving the silence of the refusal path to the runner.** Only the 4.05 leg
    fails an unexpected `debugging()` on its own. `advanced_testcase` reports one
    as `E_USER_NOTICE` (`lib/phpunit/classes/advanced_testcase.php:88`, same on
    both branches); 4.5's `phpunit.xml.dist` carries PHPUnit 9's
    `convertNoticesToExceptions="true"`, while 5.1 and 5.2 replaced that with
    `failOnDeprecation` and `failOnWarning` and **no** `failOnNotice`. So a
    diagnostic added here later ships green on three legs of four and then fails
    every reload of an embedded page. `assertDebuggingNotCalled()` closes it.
  - **Pinning a source ordering from one side.** `view.php` sets its page URL a
    second time further down, so a `strpos` bounded only from below still matched
    that later call once the embedded one was deleted — the check passed while the
    key went back into `wantsurl`. Bound both sides.
  Separately: a helper being correct is not the helper being **called**. Deleting
  `discard_embed_key()` from `handle_embed_request()` passed every other test in
  the file, because the test that covers spending calls the helper directly. One
  test asserts the wiring through the handler.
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

## The 1.3.1 sync (2026-09-10)

Upstream 1.3.1 is one fix (`1932ce5`, their PR #7): grade item lookups scoped to the activity's own
item. An outcome ticked on the settings form makes core add a sibling `grade_items` row for the same
instance — itemtype `mod`, same itemmodule and iteminstance, itemnumber 1000 and up
(`edit_module_post_actions()` in `course/modlib.php`) — and `flexbook_supports()` does not answer
`FEATURE_GRADE_OUTCOMES`, which `plugin_supports()` defaults to true, so every graded Flexbook offers
outcomes. Two consequences: `grade_item::fetch()` throws `morethanonerecordinfetch` on the second
candidate, and `flexbook_get_user_grades()`'s join returned a learner graded on the outcome twice
under one `userid` key, so `flexbook_update_grades()` fed whichever row won back into the module
grade — on PostgreSQL the outcome's row, whose `rawgrade` is null, so a regrade **wiped the activity
grade** (measured pre-merge: the learner's 50 became null, with the duplicate-key `debugging()` as
the only trace).

`git merge upstream/master` conflicted only in `version.php`; `lib.php` and the override site in
`classes/util.php` auto-merged. Done by hand, and worth checking again on the next sync:

- **Upstream fixes one of the fork's three `grade_item::fetch()` sites.** Their `util.php` has one
  lookup (the override); this fork has three, because `save_progress()` resolves the grade item
  server-side (the client's grade item is not trusted) and the undo path
  (`delete_completion_data()` → `push_grade_from_xp()`) rewrites the grade from the remaining XP.
  The same `'itemnumber' => 0` was applied to both, with upstream's comment. `view.php:324` already
  pinned it. Rule for the next sync: every `grade_item::fetch(` in this repo carries `itemnumber` —
  `rg -n -A5 'grade_item::fetch\(' | rg -c itemnumber` must equal `rg -c 'grade_item::fetch\('`.
- **`version.php`: upstream's number (`2026091000`, higher than ours), the fork's `requires`,
  `supported` and dependency floor.** Upstream raised its floor on `mod_interactivevideo` to
  `2026091000` (their 2.0.1, the sibling's copy of this fix); ours stays `2026090300`, because this
  class overrides `save_progress()` and `override_completion_xp()` outright, calls nothing through
  `parent::`, and never uses `grade_sync` — the three places the sibling's fix touched. Re-check
  whenever an upstream fix lands in a parent method this class does not override. Release is
  `1.3.1+`: the fork had already shipped its own `1.3.1` on 2026-09-05, so upstream's number alone
  would name two different trees.
- **`tests/outcome_grade_item_test.php`** pins all four paths (learner save, undo, override, regrade
  through `flexbook_update_grades()`), each after proving the sibling row exists and the learner is
  graded on the outcome. Against the pre-merge tree it was red at every site: three
  `morethanonerecordinfetch` at `util.php` 1690 / 2200 / 2370 and the regrade asserting null against
  50. Same shape as `mod_interactivevideo/tests/outcome_grade_item_test.php`; the activity comes from
  the generator, not the fixture, because only `flexbook_add_instance()` creates the grade item. A
  fifth, structural method scans every production PHP file for `grade_item::fetch(` and asserts each
  call names `'itemnumber'` (the three `util.php` sites and `view.php` today) — the only guard that
  reaches a page script, and the one that fails when a site is added without the pin. Its expected
  list is the inventory: a moved or added site fails it until the list is updated.

**Verified on the merged tree (2026-09-10/11).** `mdl ci moodle-mod_flexbook --matrix --behat`, the
thirteen legs the MAH `ci.yml` declares (5.02 × PHP 8.3/8.4 × pgsql/mariadb; 5.01, 5.00 and 4.05 on
pgsql, three PHP versions each): every gate green on every leg — phplint, phpcs, leftover, phpdoc,
validate, savepoints, mustache, grunt, PHPUnit **123 tests / 450 assertions** (122 / 441 before the
structural method was added; the new file accounts for 5 / 37 of them, and upstream's three commits
touch no test) and Behat **8 scenarios**. Four
legs of the first pass (501/8.3 and all three 500) died inside `moodle-plugin-ci install`, at
`composer install` of Moodle's own dependencies, exit 100 mid-download, all four within the same few
seconds, with the neighbouring legs on the same branches green — a network blip, not the plugin; each
was re-run singly with the full step set and passed. Full suite on m502b: 122 / 441 green before the
structural method, the test file 5 / 37 after. Mutation-checked by deleting the pin in
`push_grade_from_xp()`: the undo scenario errored with `morethanonerecordinfetch` and the scan named
`util.php:2207`, while the other three scenarios stayed green — so each scenario is specific to its
site and the scan is the guard for sites no scenario reaches. Not done: a browser check of a Flexbook
with a real outcome ticked; the tests are the whole evidence. No `amd/src` changed upstream, so no
rebuild. GitHub Actions credit is still exhausted: the local run is the whole gate and every commit
carries `[skip ci]`.

**Stacks.** m502 was busy with another session's suite while this ran, so the pre/post-merge runs
went to m502b, whose PHPUnit site had to be re-initialised three times in one evening — once for our
own `version.php`, once because the sibling `mod_interactivevideo` bumped its version on the shared
mount (any mounted plugin's bump stales a stack's test site). After the merge: `mdl upgrade` and
`mdl phpunit-init` on m502 and m502b with `master` checked out; m405 and m501 were stopped and still
owe both.

## The 1.5 sync (2026-10-04)

Merged upstream `a1765b4` (their 1.5: outcomes on the start/end screen and report, recordings stored as
log files, peerwork hooks). Version `2026100101`, `supported = [405, 503]`, release `1.5+`; the
`mod_interactivevideo` floor is `2026100100`. Full account in `CHANGELOG.md` under `[1.5+]`. Facts a
future sync needs:

- Upstream's side of a `util.php` conflict usually undoes a fork fix (locks, `write_owned_completion_fields`,
  `LOG_FILEAREAS`, no guest persistence): keep the fork's structure and add the new behaviour inside it.
- Upstream's form code reads `annotationid`/`cmid` from the submitted fields; here they come from
  `base_form::get_target_cm()`. `tests/dynamic_form_context_test.php` pins it.
- `upload_recording` resolves the interaction from its own row and refuses guests; the log row comes from
  `util::get_or_create_recording_log()`, under the completion lock. `recording_store::get_log_id()` is not used.
- `outcome_source::gradable_items_for_cm()` goes through `util::get_cached_items()`: an empty list is a valid cached answer.
- `mdl mutate --fast` cannot run on this repo (moodle-plugin-ci writes `.moodle-plugin-ci.yml` into the
  checkout and the runner reports it as a change); mutations were run by patching and re-running `mdl ci --only phpunit`.
- `local_ivpeerwork` is not checked out locally, so its calls here are checked only against the sibling's usage.

## The 1.6 sync (2026-10-26)

Merged upstream `453b03f` (their 1.6: interface work for Bootstrap 5's dark mode, the floating chapter panel,
the full-width card, `limitedwidth` off by default, an empty start screen skipped for a returning learner).
Version `2026102601`, release `1.6+`; the `mod_interactivevideo` floor is `2026102601`, the fork's merge of
IV 2.3, whose stylesheet carries rules 1.6 relies on. Nothing in `db/`. Facts a future sync needs:

- Upstream still resumes with `$('#play').trigger('click')`; here the page calls `startOrResume(false)`, and
  `tests/mobile_start_contract_test.php` fails on the synthetic click. Upstream's new empty-start-screen case
  joined the `aid` case in `shouldOpenOnLoad()`, which also keeps `init`'s eslint complexity under 20 (the
  merged shape measured 22, and this repo's grunt cap is 0).
- Upstream's colour fallbacks name tokens Bootstrap does not define (`--bs-body-bg-subtle`,
  `--bs-danger-hover`, `--bs-body-secondary-color`): harmless, the fallback always applies. One is not
  harmless: `--bs-box-shadow-sm` is a whole shadow in Bootstrap 5, so `0 2px 5px var(--bs-box-shadow-sm, x)`
  is invalid on 5.x and the shadow disappears. The fork names the colour; check new `box-shadow` lines on
  every sync.
- `styles.css` conflicts are the fork's `:where(.path-mod-flexbook *)` scoping against upstream's new values:
  keep our selector lines and take their declarations.
- The readiness test splits a selector list at top-level commas only, so upstream's
  `:not(.kidtheme, .default-mode)` reads as one scoped selector: keep upstream's spelling. The splitter is the
  fleet template's (`moodle-dev/templates/tests/`).

## The 1.6.1 sync (2026-11-10)

Merged upstream `9e0b0a1` (their 1.6.1: "show start screen only", where the page shows a cover and the book opens
in a full-viewport popup; the cover as the player's start screen in every mode; Interactive Video's generated
sound effects; dark-mode colours). Version `2026110902`, release `1.6.1+`; the `mod_interactivevideo` floor is
`2026111001`, the fork's merge of IV 2.4, for `mod_interactivevideo/sound` (2.4 deleted the MP3 files the old
code loaded). Nothing in `db/`. Facts a future sync needs:

- `mod_flexbook_get_cover` is `classes/external/get_cover.php`, not upstream's `actions::get_cover()`: the
  context comes from the course module id, the posted `contextid` is optional and refused when it is not that
  context, guests are refused, `mod/flexbook:view` is required. An upstream edit to `actions::get_cover()`
  merges into `actions.php`, where the method no longer is: port it to `get_cover.php` by hand.
- The popup opens `view.php?embed=1&autostart=1`. Upstream reads `autostart` into its `$('#play')` trigger;
  here it is one more case of `shouldOpenOnLoad()`, which `startOrResume(false)` follows.
- `canvas/startscreen.mustache` is only `{{> mod_flexbook/cover}}` now, so `id="play"` lives in `cover.mustache`
  (non-standalone). `mobile_start_contract_test` reads the partials the start screen includes, and
  `output_escaping_test` checks the poster in the cover's `<img src>` plus `cover.php`'s own `PARAM_URL`.
- The cover escapes once: `get_formatted_name(['escape' => false])` into double stashes, and the outcome rows
  from `outcome_mapping::screen_rows()` (already `format_string()`-escaped) into triple stashes. Upstream
  double-escaped the title and the rating; IV's `player/outcomelist` still double-escapes them.
- `cover.php` is a fifth `grade_item::fetch(` site, pinned to `itemnumber` 0; the structural scan's inventory
  and a cover scenario in `outcome_grade_item_test` carry it. The cover lists no interactions, so the learner
  projection is not involved; its `flexbook_completion` read decides no write, so it is not pinned to the
  primary (a replica can show a cover one save behind).
- Upstream's new selectors (`.fb-cover*`, `.fb-launch-*`, `.fb-startscreenonly`) got the fork's
  `:where(.path-mod-flexbook *)`. They keep upstream's `@container` queries, `max()` in `padding-inline` and the
  `!important` visually-hidden heading: core stylelint on 4.5, 5.2 and 5.3 passes all three.
- `gha.yml` and the root `phpunit.xml` stay deleted; upstream edited both.

## The 1.7.1 sync (2026-12-13)

Merged upstream `4fe6052` (their 1.6.2 security release "tie requests to the activity they were authorised for",
renamed 1.7.1 with a Moodle 4.1 / PHP 7.4 pass). Version `2026121001`, release `1.7.1+`; `requires` and
`supported` stay ours; the `mod_interactivevideo` floor was `2026121000`, upstream's (their IV 2.5.1, which the
fork's IV has not merged yet: nothing here calls into it, so the number qualifies every fork release above it).
Nothing in `db/` and no `amd/src`. Facts a future sync needs:

- **Upstream's model and this fork's are different, and the fork's wins.** Upstream checks the capability on the
  posted `contextid` and forces every posted id into that context; here the record the request names decides
  (`resolve_item_context()`, `resolve_cm_context()`, `resolve_instance_context()`, `resolve_completion_context()`),
  through the staff rule and groups. All fifteen `actions.php` conflicts and the six in `util.php` kept the fork's
  side. Upstream's `tests/scope_test.php` is kept, adapted to that model: where upstream asserts a write landing in
  the posted context, it asserts the write landing in the named record's activity, or refused.
- **Upstream's helpers were kept by name and signature, on the fork's terms**, so their next edits merge:
  `require_item_in_context()` and `get_item_context()` decide on `annotationid` (not the `contextid`/`cmid`
  columns), `resolve_target_userid()` delegates to `require_user_access()` (a bare `has_capability()` there fails
  `every_staff_door_test`). `get_item()` now throws `invalidrecord` instead of returning null.
- **Two defects the merge made without a marker:** a second `base_form::get_data()` (upstream's beside the fork's,
  a fatal redeclaration; the fork's already forces every placement column and the type), and upstream's
  `require_completion_in_context($id, $context)` landing in `override_completion_xp()` before `$context` exists.
  Both removed. Also redundant and removed: upstream's course override in `settings_form` and `save_defaults`
  (the fork's `get_data()` and `require_course_capability()` already decide it).
- **Taken from upstream around the fork's guards:** `editreport` (not `viewreport`) to write another user's
  progress, interaction data or log, as the IV fork already asks (`tests/external_authorisation_test.php` has
  the refusal with its control); an existing interaction named by a staff clear must be the cleared activity's;
  `copy_item()`, `delete_item()`, `download_items()` and `get_item()` check the item themselves.
- **Not taken:** `db/install.php`'s write of `enablecontenttypes`. Upstream needs it because its add-ons append
  to an unset list; the fork's add-ons (`contenttype_setting::add()`) leave an unset list to the defaults pass,
  which runs after `upgrade_finished()` and lists every type (the `t_` and `b_` sites on m503 hold all fifteen).
  Written during the install, while `get_plugins_with_function()` answers `[]`, the list would miss
  `mod_interactivevideo`'s content type, which registers through its `fbplugin` callback and installs after
  flexbook. Also not taken: the client's title and timestamp on a paste (the stored row is copied whole), the
  4.1 / 7.4 range, and the root `phpunit.xml` (stays deleted). Taken though only needed for 7.4, to keep the
  tree close to upstream: `strpos()` for `str_contains()` in `cover.php`.
- The `grade_item::fetch(` inventory is unchanged (five sites, all pinned).

## Known gaps

Recorded so nobody rediscovers them; none are fixed yet.

- **The activation enforcement cannot be exercised by hand on any fleet stack.**
  `contenttype_activation::is_usable()` short-circuits on
  `development_site::is_development_site()`, whose hosts include `localhost`, so
  every stack and the Behat site are development sites. PHPUnit is the exception,
  because `lib/phpunit/bootstrap.php` sets `wwwroot` to `www.example.com`. Anyone
  who "checks it in a browser" and sees paid types working has verified nothing.
- `interactions.php`, `report.php`, `manage.php` and `actions.php` still hand out
  the handler class of an inactive type, unlike `view.php` and `embed.php`. That
  is deliberate (see the getter split above) and is not reachable through this
  plugin's hardened fragment callback, but it is what the parent's
  `get_usable_activitytypes()` docblock warns about.
- Rotating mobile tokens issued before 1.2.3 is an operator action nothing in
  the plugin performs. The embed key changed things prospectively only.
- `lang/km` is 34 keys behind `lang/en` — 213 keys against 247, counted
  2026-08-15. Recount before quoting it; the gap grows with every English
  string added. Deliberately left alone: nobody here reads Khmer, so a machine
  translation could not be reviewed, and Moodle falls back to English per
  missing key. `lang/pt_br` is complete and kept in lockstep with `lang/en`.
- The `local_iv*` content types override `get_context_for_dynamic_submission()`
  in their own form classes with the shape this plugin's `base_form` just
  stopped using — authorise the submitted `contextid`, write the submitted id.
  Those repos are outside this one; the same fix belongs in each.
- 21 of the 22 web service functions still return their payload as one
  `PARAM_RAW` scalar, so `execute_returns()` is not the allowlist the fleet
  standard expects. Only `duplicate` and `upload_recording` (a typed structure) are converted; copy `actions::item_structure()`.
  **`quick_edit` returns the same interaction and is held back on purpose:**
  `local_ivform/amd/src/fbmain.js` does `JSON.parse(response.data)` on it, so
  declaring the structure throws a SyntaxError there rather than degrading. The
  two convert in the same release as that repo, and a test pins the string
  contract so converting one without the other fails here first. Before
  converting any endpoint, grep the companion repos for its name — `duplicate`
  was safe only because nothing outside this plugin calls it. They divide into
  three groups,
  and the third is the reason this is not simply a chore:
  - **trivial scalars** — `delete`, `delete_progress`, `update_sequence` return
    an id or a literal string; converting them is nearly free but buys little.
  - **fixed rows** — `save_progress` and friends return a table row, so the
    columns come straight from `db/install.xml`. `save_progress` is the hottest
    endpoint in the plugin, so convert it when there is time to watch it.
  - **`get_report_data` cannot be expressed today.** Its rows carry the site's
    configured identity fields and custom profile field shortnames
    (`classes/util.php:1619`), which vary per install, and a fixed allowlist
    would silently strip exactly those columns. It needs a different answer, not
    more typing.

  Whatever you convert, put every computed field in the structure, not just the
  database columns: `util::get_item()` adds `formattedtitle`, four places in the
  JS render titles from it, and omitting it from the allowlist blanks them all
  without erroring anywhere. There is a mutation test for that in
  `tests/external_authorisation_test.php`.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.

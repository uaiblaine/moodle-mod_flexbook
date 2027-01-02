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
Moodle **4.5 through 5.2** on this frozen line (`$plugin->requires = 2024100700`,
`$plugin->supported = [405, 502]`; 5.3 runs `master`). CI is the moodle-an-hochschulen reusable
workflow, one job per supported branch in `.github/workflows/ci.yml` —
**update those jobs when `supported` changes**. This repo is mounted into
m405, m501, m502 and m502b at `mod/flexbook`, by an explicit stacks column (see `~/dev/moodle-dev/plugins.conf`).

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
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `high` | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `high` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; it has no `effort` parameter, so
  the role's effort comes from that definition (`mdl claude-setup` installs them). Where they
  are not installed, pass `model`. Aliases only; never `fable`; `xhigh` only for a long-horizon
  implementer whose prompt says why; never `xhigh`/`max` on Sonnet or Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.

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

- **The 405 floor does NOT rest on that, and never really did.** It comes from
  the dependency's own `version.php` (`requires = 2024100700`,
  `supported = [405, 502]`), from `db/hooks.php`'s 4.4+ hook classes, and from
  `classes/courseformat/overview.php`'s 5.0 API. Upstream's `[400, 502]` is
  unreachable for this fork whatever `copy_item` looks like.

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
  learner their answer is not a real one.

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

- **`classes/external/actions.php` imports the namespaced `core_external\*`
  classes** (as of the 1.5 sync) and no longer includes `externallib.php`. The
  web-service test files keep `@runTestsInSeparateProcesses` as a precaution;
  keep web-service tests in their own file so that cost is not paid by the rest.
- **`@covers` stays in docblocks, not PHP attributes,** while `supported`
  includes 405: moodle-cs on the 4.05 leg cannot see attributes and reports
  `TestCaseCovers.Missing` for every method in the file. Convert in the same
  commit that raises the floor above 405. Note the two moodle-cs divergences
  measured here — a camelCase method name fails only on 5.02, a lowercase
  comment start fails only on 4.05 — so neither end of the range is a superset
  of the other. Run both.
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

## The 1.7.1 sync of the frozen line (2026-12-13)

Merged upstream `4fe6052` into `frozen/moodle-405-502`, on the decisions of master's 1.7.1 sync (its CLAUDE.md
section and merge commit `14fd48d`, branch `sync/upstream-1.7.1`). Version `2026110903`, release `1.7.1+`;
`requires` and `supported` stay; the `mod_interactivevideo` floor stays `2026111001` (nothing taken calls into IV,
and upstream's `2026121000` is above the frozen IV line). Only where this line differs from master's merge:

- **No staff rule and no groups at the time of this merge** (they came with the security port, next section).
  `util::require_user_access()` is a bare `require_capability()` (default
  "View report") on this line, and `actions::require_in_context()` a bare `has_capability()`. Upstream's
  "Edit report" for writes for another user (save_progress, save_interaction_data, save_log) is therefore the only
  thing between a report reader and a learner's progress, and was taken; `resolve_target_userid()` delegates to
  that bare rule. The tests from master that pin it (`report_reader()` and the two `*_need(s)_editreport` tests in
  `external_authorisation_test.php`) need no staff fixture.
- **Three silent merge defects instead of two.** As on master: upstream's second `base_form::get_data()` (this
  line's own already forces annotationid, cmid, courseid and contextid from the row the posted id names) and
  `require_completion_in_context($id, $context)` in `override_completion_xp()` before `$context` exists. Only here:
  upstream's `$item = self::require_item_in_context(...)` sat inside a `quick_edit()` conflict while its next line,
  `require_usable_type($item->type)`, merged clean, leaving `$item` undefined; and `import_items()` came out a
  hybrid, the frozen head with upstream's loop body reading an undefined `$cm` and `$context`. Both restored to the
  frozen side; `actions::import_items()` already reloads every row and asks "Edit Flexbook" on each source
  activity (resolved from `annotationid`), which is upstream's source rule.
- **Not on this line at the time, and not supplied by upstream either:** master's later fork guards (base_form's type and id
  pinning and registered-form check, `coursestaff`, `require_learner_in_visible_group()`,
  `require_own_withdrawal_allowed()`, `require_import_source_access()`). Upstream's 1.6.2 does not cover them, so
  this merge neither adds nor removes them.
- **Uncalled upstream helpers are kept on purpose.** `util::require_completion_in_context()`,
  `util::resolve_target_userid()` and `util::get_item_context()` are called by no door of this fork; they keep
  upstream's names and signatures so its next edits merge (master records the same decision), and flexbook's `util`
  extends `\interactivevideo_util`, so deleting an override would fall back silently to IV's version over IV's
  tables. Each is pinned in `tests/security_low_hardening_test.php`; do not delete them.
- `tests/scope_test.php` is master's adaptation with its attributes turned into class-level `@covers` tags.
- Upstream's 0ab6408 (comments off `if` lines) was lost in `lib.php`'s conflict, which kept this side, and the
  current moodle-cs refuses the same shape in `util::save_progress()`: both comments moved above their `if`.

## The security rules taken from master

The rules of master's pull requests #43 to #73 that this line's code needed, without the features around them. Gates in
`mutations/frozen_security.conf`. What differs from master, so nobody "restores" it by a merge:

- **A staff capability is asked through `\mod_flexbook\local\coursestaff`**, never `has_capability()` alone;
  `tests/every_staff_door_test.php` reads every production file for a bare one. Groups: `util::require_user_access()` and
  `require_learner_in_visible_group()`, whose rule is Interactive Video's `group_visibility`.
- **An un-mark leaves no tombstone here**, unlike master: the detail goes, as it always did on this line. The dated
  tombstone exists for master's merge of duplicate rows, which weighs it; this line's `completion_reconciler` does not, so
  a merge of a learner's duplicate rows can bring a cleared interaction back.
- **`util::import_unpacked()` exists only here.** Master unpacks a pack into the importer's drafts too, inline, and brings a
  video page's video through Interactive Video's save guard, which the 4.5-5.2 line of that plugin does not have.
- **The public area opens with a link signed for `mod_flexbook`** (`\mod_interactivevideo\local\public_link`) or a login; a
  content type that hands an unsigned address to an online viewer shows the viewer the login page.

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

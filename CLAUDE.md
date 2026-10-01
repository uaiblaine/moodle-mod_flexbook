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

## Agent orchestration budget (fleet rule, repeated here on purpose)

This is section 6 of `~/dev/CLAUDE.md`, mirrored into every repo of the fleet.
It is the one fleet rule these files are allowed to duplicate: a session opened
inside a plugin directory does not always carry the fleet file in context, and
the cost of missing this rule is paid immediately, in tokens, before anyone
notices it was missing.

**Every `Agent` call and every `agent()` inside a Workflow sets `model`
explicitly.** An omitted `model` runs that subagent on the session model — the
most expensive one — and is a defect, not a default:

- `sonnet` — readers, graders, refuters, verifiers, measurers, stale-reference
  sweeps, mechanical renames, test files written against a stated contract, and
  **well-scoped implementation**: a bug fix whose cause is already established, an
  iteration on a feature whose design is settled, a repeated task with a written
  recipe (a comment-audit batch). That last group follows Anthropic's guidance for
  Sonnet 5.5. The alias means the **newest Sonnet**: since 2026-10-01 that is
  Claude Sonnet 5.5 (`claude-sonnet-5-5`), measured by asking a subagent launched
  with `model: 'sonnet'` which model it runs on. Claude Code resolves the alias to
  5.5 from version 2.1.284; an older CLI still runs Sonnet 5. Never pin
  `claude-sonnet-5` or any older Sonnet id.
- `opus` — implementers of non-trivial code (the design is still being decided,
  the change spans several files, or the task runs long), ADR and documentation
  drafters, consolidators, critics, estimators. The alias means the **newest
  Opus**: since 2026-09-22 that is Claude Opus 5.5 (`claude-opus-5-5`), measured
  the same way. Never pin `claude-opus-5` or any older Opus id. The `Agent` tool
  accepts aliases only (`sonnet`, `opus`, `haiku`, `fable`); `agent()` in a
  Workflow accepts an explicit id as well, but the alias is what to write — it
  follows the newest model of its tier without an edit here.
- the session model — only for work done inline in the main loop, never for a
  subagent.
- `effort` is set beside `model` on every call, never inherited. An omitted
  effort inherits the session's, and both 5.5 models default to `medium` in
  Claude Code, so neither the session nor the model picks the role's level:
  - `medium` — mechanical sweeps, greps, renames, stale-reference checks.
  - `high` — verifiers, readers, refuters, graders, and Sonnet's well-scoped
    implementers.
  - `xhigh` — Opus implementers and fixers (the owner's rule of 2026-09-17).

  Never `xhigh` or `max` on Sonnet: Anthropic recommends them only where an
  evaluation shows a gain, and a task that needs them is not well scoped — give
  it to `opus`. Sonnet 5.5 recalibrated its effort levels, so a level does not
  buy the thinking it bought on Sonnet 5; judge the output, not the label.
- Every subagent that changes code is told in its prompt which gate to run
  (`mdl phpunit <stack> <component>`, `mdl ci <repo> --only …`) and reports the
  command it ran with its counts. Anthropic recommends exactly this for code
  changes at lower effort; a report without counts is unverified, whatever it
  claims.

Multi-agent workflows stay opt-in and lean whatever mode is on: size the fan-out
to the question (roughly 10 to 25 agents), one refuter per finding and only for
blocking findings, no open-ended "investigate every gap" rounds. Stop and resume
with `resumeFromRunId` rather than relaunching, so completed agents stay cached.
State which model each role got when reporting a launch.

Measured 2026-09-02 on the hub category-context gap analysis: 7 lenses x 2
refuters x 2 measurers plus a critic round, every one of them on the session
model, had to be interrupted for cost — 36 agents with the refuters on Sonnet
produced the same verified result. The rule has been restated three times
(2026-09-01, 2026-09-02, 2026-09-04), the last time over implementers launched
without `model` while the reviewers around them were correctly downgraded.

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
  opens each of the five pages and asserts an element unique to that page —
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
- 20 of the 21 web service functions still return their payload as one
  `PARAM_RAW` scalar, so `execute_returns()` is not the allowlist the fleet
  standard expects. Only `duplicate` is converted; copy `actions::item_structure()`.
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

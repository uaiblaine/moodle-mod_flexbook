# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

Needs Interactive Video `2027010102`.

### Security (version `2027010101`)

- **The report's search no longer reads a learner's text as HTML.** A custom profile field a learner can edit was handed to the
  search as written.

### Fixed (version `2027010101`)

- **A pack with two content bank items of one file name is imported.** The second one stopped the whole import.
- A refused action says so in a sentence. It showed `error/nopermission`.

### Fixed (version `2027010100`)

- **SoundCloud, Bunny Stream and other videos play for learners again.** A video page stayed black for a learner, with no
  message, while the teacher saw it play: Interactive Video gives a learner the provider's data only for the videos the
  activity lists, and a flexbook listed none. Videos from Rumble, DynTube and SproutVideo were refused the same way.

### Fixed (version `2026122401`)

- **Lowering the XP of a page no longer turns part of its answers into all of them.** Half the answers of a page counted in
  full once the page was worth no more than the XP they had earned. They stay half, also after the learner's next save. The
  XP a teacher set keeps its share too, whatever the numbers: 9 of 10 counts 4.5 of a lowered 5, and the report shows the same
  4.5 once the learner saves the page again. Progress already stored follows at the learner's next save, and the grade can
  then be lower. XP that a quiz rounded to a whole number, as quizzes did before version 2.0.0, keeps its rounding.
- **An H5P completed by view or by hand saves the answers given on later visits too.** Only the visit that completed it did.
- **The browser's Back button leaves a book that starts with a chapter not shown as a cover.** The chapter led forward again
  each time. Back also passes such a chapter when the page after it is gone, or when it was pressed while a page was opening,
  and it is free on a page that has to be completed before going on, as the book's own Back button is.
- The course overview counts as students the learners the report lists. It counted teachers enrolled in the course as well.

### Security and privacy (version `2026122400`)

- **A locked activity no longer gives its end screen away.** Core's course contents service, which the Moodle App uses,
  answers what the course cache holds of every activity a learner sees on the course page, one still closed by an access
  restriction included. The end screen left the cache, and the description is empty for a learner the activity is closed for,
  unless the restriction shows it on the course page. Code outside this plugin that read `customdata['endscreentext']` has to
  read the activity's row.
- **A teacher's XP stands.** After a teacher changed the XP of a page, the learner's next save of it put their own score back.
  It is kept now, also when the learner takes the completion back or clears it and does the page again. A server-graded retake
  that replaces the score still replaces it, a server-graded retake that fails ends it, and a teacher's own clear removes it.
  The mark that shows an override in the report can no longer be sent by the browser. Update `local_ivquiz` with this version:
  the release where a passing attempt always replaces the teacher's XP is the one that goes with it.

### Fixed (version `2026122400`)

- **The player and the report work on every page load.** They called Bootstrap's jQuery interface, which Moodle 5.3 does not
  always register: on such a load a page with a minimum time stayed under the spinner, and Fullscreen, Share and the chapter
  button did nothing. Every script now uses Bootstrap directly, through Interactive Video.
- A page whose content cannot be fetched says so and offers to try again. It opened under an endless spinner, with no way on.
- The pages of a content type that does not load are left out, with a notice, instead of stopping the book at the first of
  them. The activity is not taken for complete while one of them is still to be done.
- The report says so when its data does not come, and is shown without a content type that cannot start.
- A completion that a content type sends by itself (H5P, a poll, a PDF) tells the learner when it was not saved, and so does a
  deletion of the learner's own completion that failed. The message no longer needs the connection that was lost.
- **Refresh keeps the unfinished answers of a page that saves them.** The page was taken away before the content type could
  read them. The page comes back after the save it started, and a completed page that goes after completion is drawn again
  instead of the next one opening. A page opened over another one saves its answers when it closes, too. So does a page
  completed by view or by hand, whose completion carries no answers; answers a result brought with it are not written over.
  An H5P page completed that way also needs the release of its content type that saves them: Interactive Video's content bank
  from `2026122401`, `local_ivh5pupload` from `2026122400`.
- Deleting the last page linked to an outcome removes the ratings that came from it. Ratings a teacher gave stay.
- After a paste or the import of a pack, the editor opens a page with the targets it was stored with. Editing it before a
  reload erased its "Jump to", or led it to the original page.
- A course backup carries the images of the course's default end screen. They are restored with it, and left out of a course
  that keeps its own defaults.
- Links in a page's instructions, and in those of the course's defaults, lead to the copied course after a course copy.
- A course reset without "Delete all grades" no longer raises a PHP warning.

### Accessibility (version `2026122400`)

- The list of content types in the editor and the titles of the report work from the keyboard.
- The boxes of the report that select a learner, a page or a filter have names.
- The full-screen book, a page opened over another, an interaction's report and the list of content types are dialogs with a
  name. The end screen takes the focus when it opens, and so does a page the learner comes back to.

### Fixed (version `2026122302`)

- **A page whose text holds an entity no longer empties the book.** The player, the editor and the report print their data
  into a textarea, which decodes entities: a stored `&quot;` left the book, the editor's list and the report with no pages,
  and a stored `&lt;div&gt;` came back to the editor as markup and was saved in place of the author's text. Every JSON block
  of the three pages is now encoded as `embed.php` encodes its own. Text already saved back as markup is not repaired.
- **"Allow deleting own progress data" works.** The form stores the option for before and for after completion, and the
  server read it in a third place that nothing writes, so the reset button always ended in a refusal the learner was not
  told about. The server now reads the group of the learner's completion state, as the page does, and a refusal is shown.
- **The gradebook is answered from the learners' progress.** The activity handed the gradebook the grades the gradebook
  already held, so work done before grading was switched on, or while the grade item was locked, was never graded.
  Switching grading on queues an ad hoc task (`\mod_flexbook\task\backfill_grades`) that grades the existing progress;
  unlocking brings the grades up to date. Any other settings save leaves the grades alone.
- One completion detail with no text summary no longer stops the whole report from loading, and a posted summary that is
  not text is not stored.
- Files that arrive through the plugin's own upload doors (a file dropped on the editor, `mod_flexbook_upload_file` and a
  learner's recording) pass the site's antivirus before they are stored.
- The course overview counts, under separate groups, only the learners of the viewer's groups, and never people who are no
  longer enrolled.
- A pack is refused before it is unpacked when its directory cannot be read, or lists more than 5,000 files or more than
  500 MB (ten times the pack's own size, for a larger pack).
- A teacher's XP override no longer drops the XP of the learner's other interactions whose detail carries none.
- A new activity takes the images of the course's default end screen with its text. Activities already created from it keep
  the broken image: saving the end screen again with the image repairs one.
- A restore leaves out the answers and files of a user it cannot map, as it does their progress.
- The privacy export no longer dates a completion or an end never reached as 1 January 1970.
- The report formats a custom profile field whose short name has capitals on PostgreSQL too (a date was shown as a number).
- A replaced log keeps the time it was made. Logs are returned by their last save, so a content type still resumes from the
  newest answer.
- **Links to pages of the site work in a copy.** A duplicate, a restore and a course copy left the links in the pages, the
  end screen, the learners' answers and the course defaults as unreadable codes. Copies made before keep them: edit the
  link, or make the copy again.
- **A page is in the book from the moment it is added.** Its place was written by a second request of the browser. When that
  one never came, learners did not see the page and it still counted towards their completion. Adding, duplicating and
  pasting write it at once, and when they cannot, nothing is left of the page. The player shows a page the order misses,
  as the editor does, so a book that has one can be completed again.
- **A page that is gone no longer sends the learner to the first page.** When the page named by "Jump to", "Back to",
  "Jump to on passing grade" or "Jump to on failing grade" was deleted, or is hidden after completion, the learner goes to
  the page next to the current one. Back from the end screen leads to the last page left, and pressing Next twice on the
  last page stays on the end screen, with or without a "Jump to": both opened the first page. A pasted or imported page
  whose target was not brought along loses that setting.
- **Escaped text survives an export and an import.** Importing a pack turned a written `&lt;h1&gt;` into a heading. Exports
  are now marked as version 2 and read as they are. A pack exported before is read as it is too when it holds any markup;
  one with none is still read as the first version wrote it.
- **The XP of a page deleted, no longer tracked or worth less since counts at today's worth.** It counted in full against a
  smaller total, so a grade could reach the maximum with pages undone. A stored XP and its grade are computed again at the
  learner's next save, clear or XP override, and can then be lower.
- A learner whose stored reading data was an empty list (after a clear or a restore) keeps their reading position, time
  spent and end of the book again.
- The arrow keys, S, F and C are left to whoever is typing or using a list, a slider, tabs or a menu, and to the browser when
  Alt, Ctrl or Command is held.
- A completion that could not be saved gives the button back and tells the learner. One that comes from viewing the page is
  sent again up to twice before it says so.
- Deleting the progress of several learners settles each one's grade, outcomes, completion and log entry before the next.
  When the deletion stopped half way, the learners already deleted kept their grade.
- The minimum completion percentage is refused above 100 in the activity and in the course defaults. A higher number that is
  already stored asks for 100. Activity completion follows at the learner's next save.
- Two packs imported into one activity at the same time no longer mix or delete each other's files.
- A list of pages read just before an edit can no longer stay in the cache after it.
- Instructions that arrive after the learner left their page no longer open over the next one.
- Sharing a link no longer says it was copied when it was not.
- The complete activity report no longer escapes the title of the last page viewed twice.
- The icon of an activity with a primary content type can be cached by the browser.

### Accessibility (version `2026122302`)

- The pages of the chapter list are buttons, and say which one is current, completed or locked. The button of the list says
  whether it is open. (The chapter headings and their arrows are drawn by Interactive Video's chapter plugin.)
- The menu of a page in the editor works from the keyboard, and has new entries to move the page up or down and to select it
  for the bulk actions. As after a drag, the new order is kept with _Save_.
- The previous button has a name, the completion button is named by what it does now, and the XP counter is read with its
  figures.

### Changed (version `2026122302`)

- `mod/flexbook:viewreport` declares the personal data risk, which the permissions page shows. No role changes.

### Removed (version `2026122301`)

- **The nightly search for duplicate progress rows.** Since `2026122300` the database refuses a learner's second row in
  an activity, so the search could no longer find anything. Gone with it: the scheduled task _Merge duplicate Flexbook
  progress records_ (`\mod_flexbook\task\reconcile_completion`), the script `cli/reconcile_completion.php`, the setting
  _Progress merge: windows per run_ (`reconcilemaxwindows`), the table `flexbook_reconcile` with its privacy declaration,
  and the index on `(timecreated, id)` of `flexbook_completion`, which only the search used. A cron or script of the site
  that calls the command line script has to stop calling it.
- The merge itself stays: the upgrade to `2026122300` runs it on a site that comes from any older version.
- Learners the nightly task had merged but not yet graded are handed to the ad hoc task `settle_merged_progress` before
  its table is dropped.

### Changed (version `2026122301`)

- When the upgrade stops at a learner whose progress rows cannot be merged, the message says why, instead of naming the
  script that is gone.

### Fixed (version `2026122300`)

- **The grade follows the stored progress when two requests of one learner cross.** The grade was written after the
  completion lock was released, from the XP the request had computed: two saves from two devices, or a save during a
  teacher's XP override, clear or progress deletion, could leave the older grade, and with it the outcome ratings and the
  activity completion. Every writer now goes through `\mod_flexbook\local\learner_results`, which reads the stored row
  again under a lock of its own and writes the three from it. A grade that is already wrong is put right by the learner's
  next save.
- Rating a whole flexbook's outcomes after a mapping changes no longer puts back what a save made in the meantime had
  written.
- **One progress row per learner and activity, held by the database.** `(cmid, userid)` is unique on `flexbook_completion`.
  The upgrade first merges the duplicate rows a site still has, as the nightly task does, and leaves their grades, outcomes
  and activity completion to an ad hoc task (`settle_merged_progress`). A learner whose rows cannot be merged stops the
  upgrade with nothing lost, and running it again continues. When two requests create the row at the same moment, even
  without the lock, the second goes on with the first's row.
- Restoring a backup that holds two progress rows for one learner keeps the one that shows more progress, with the logs of
  both, and the progress of a user the restore cannot map is left out instead of being stored for nobody.
- Requires the Interactive Video fork at `2026122300` or later.

### Fixed

- **`util::quick_edit()` checks the interaction itself.** It trusted its only caller to have tied the item to the
  context; it now requires the item to belong to the activity of the context it is given.
- **Clearing an interaction from a learner's progress is no longer an existence oracle.** A staff clear of an id that
  belongs to another activity and one of an id that never existed are refused alike; a deleted interaction is
  accepted only when the completion record itself names it (`util::require_clearable_item_for_record()`).
- **`base_form::get_data()` pins `id`** to the resolved interaction (0 when creating), so the content types that
  write `get_data()->id` without calling the parent never take the posted text.

### Upstream 1.7.1 merged (version `2026121001`, release `1.7.1+`)

- **Upstream 1.6.2's scoping is in, decided on this fork's terms.** Every door already resolved its activity from
  the record it acts on (the interaction's `annotationid`, the completion row, the instance) and asked the staff
  rule there, so upstream's checks against the posted context were not taken in place of them. Taken around
  them: an interaction a staff clear names must belong to the cleared record's activity
  (`mod_flexbook_delete_completion_data`); `util::get_item()`, `copy_item()`, `delete_item()` and
  `download_items()` refuse an interaction of another activity themselves. Upstream's null-sequence fix was
  already here (`util::modify_sequence()` casts the column).
- **Saving progress, interaction data or a log for somebody else needs "Edit report".** It asked "View report",
  a reading capability, for a write. Still through the staff rule and the caller's groups; the learner's own saves
  are unchanged. Interactive Video's fork already asks the same.
- `util::require_item_in_context()` and `util::get_item_context()` decide on the interaction's `annotationid`,
  and `util::resolve_target_userid()` on `require_user_access()`, not on the `contextid` and `cmid` columns or a
  bare capability as upstream's do.
- **Not taken:** the install step that writes `enablecontenttypes` (this fork's content types already leave an
  unset list to the defaults pass, which enables every installed type; written during the install, the list
  would leave out the Interactive Video content type); the client's title and timestamp on a paste (the stored
  row is copied whole); the Moodle 4.1 and PHP 7.4 range.
- Requires the Interactive Video fork at `2026121000` or later, upstream 1.7.1's floor.

### Security (version `2026120401`)

- **A teacher whose own enrolment is suspended or has ended no longer edits, reports on or manages Flexbooks in a
  course open to guests.** Core keeps the role a lapsed enrolment gave, so "Edit Flexbook", "View report", "Edit
  report" and "Manage Flexbook" still answered yes, and where the course's guest access needs no password core let
  that teacher in as a temporary guest. Every door that decides on one of those capabilities, or on the content bank's
  access when a pack is imported, now also asks an active way into the course as staff (an active enrolment, or
  `moodle/course:view`, in a course visible to them): the editing and report services, the interactions editor, the
  report page, its export and paging services, the course management page and its settings form, every interaction's
  form, the course's default end screen, learners' log files, the XP override, deleting and withdrawing progress,
  preview mode, the format-text fragment and the staff links and figures of the activity page, its navigation and the
  course overview. Learners' own doors (viewing, saving progress) are unchanged. The rule is
  `\mod_flexbook\local\coursestaff::require_staff()`, the twin of Interactive Video's from its 2026120400, and
  `tests/every_staff_door_test.php` holds every staff capability read of the tree to it.

### Security (version `2026120400`)

- **The poster image and the public copy of a document are no longer served to anyone without a session.** The
  poster is read like the rest of the activity (login, then "View Flexbook"). The `public` area, which
  local_ivofficeviewer fills for the Office 365 and Google Drive viewers, opens without a login only through a link
  signed by `mod_interactivevideo` (`\mod_interactivevideo\local\public_link`, verified here with this module's
  own component, so a link signed for an interactive video opens nothing here) and valid until the end of the next
  whole hour. A bad, expired or partial signature is answered as a missing file; a request without one needs the
  login and the view capability. Requires `mod_interactivevideo` 2026120403.
- **The import source rule asks the edit capability before the course,** in the order of Interactive Video's rule
  since its 2026120400, so both answer a caller with no role in the source course alike ("no permission").

### Security (version `2026120100`)

- **An editor whose own enrolment has lapsed no longer pastes or imports pages from a course open to guests.** The
  role a suspended or ended enrolment leaves behind still holds "Edit Flexbook", and in a course whose guest access
  needs no password core lets that editor in as a temporary guest, so the source rule of a paste, an import and a
  pack import admitted them. The source course must now be entered as staff (an active enrolment, or
  `moodle/course:view`), as Interactive Video's import asks from its version `2026120103`.

### Security (version `2026113001`)

- **Importing a pack can no longer bring in a video the upload never checked.** A pack (`.fbz`) is a zip the editor
  uploads, and its Interactive Video pages took their video straight from it, so a pack made by hand or on another
  site placed any file as a page's video without the video rules or their acknowledgement. A pack's video now goes
  through the same check as Interactive Video's own forms and the quick edit: it passes when your own video upload
  in this course accepted those bytes, or when they are the video of a page you could paste from (you can enter
  that course, see that activity and edit it). Anything else refuses the whole import with the reason, and nothing
  of the pack is kept.

### Security (version `2026113000`)

- **A quick edit of an interaction's content can no longer empty a video page or bring in a video the upload never
  checked.** The quick edit service deleted the interaction's files before saving the draft it was given, so a call
  naming an empty draft, or none, left an Interactive Video page without its video, and a file put in a draft by the
  file picker became the page's video without the video rules or their acknowledgement. The draft now goes through
  the same check Interactive Video applies to its own forms: every file must be the page's own or one its video
  upload accepted, a content that points at an empty draft is refused, and a refusal leaves the files and the text
  as they were. A quick edit without a draft (local_ivform's editor saves this way) changes the text and keeps the
  files, where it used to delete them. Requires Interactive Video `2026113002`.

### Fixed (version `2026112900`)

- **Fullscreen works on an iPhone and in the Moodle App.** The player asked the browser for fullscreen directly, and
  Safari on iPhone offers it to video elements only, so the button disappeared on the first tap; the app's web view
  and an embed without the fullscreen permission refuse it, so the button did nothing. The player now uses
  Interactive Video's fullscreen, which pins it over the screen where the real one is refused, with the same button,
  the F key and Esc, the kid theme included.

### Security (version `2026112701`)

- **Pasting interactions from another activity asks whether you can still enter its course and see it.** The source
  of a paste was checked by the edit capability alone, and Moodle keeps the role an enrolment gave after that
  enrolment is suspended or ends. A former editor of a course could therefore still copy its interactions and their
  files, answer keys included, into an activity they edit elsewhere, and a hidden or restricted activity could be
  copied by somebody who could not open it. A source is now refused unless the caller may enter its course (an
  active enrolment, or a role that views the course without one, as a manager's), can see the activity and may edit
  it: the rule Interactive Video keeps for its own import. Every source of a paste is asked before anything is
  copied. A course that lets visitors in without a password still lets a former editor in as one, as it does on
  the course's own pages.

### Fixed (version `2026112700`)

- **Deleting a course removes the activity's configuration of that course.** The course's Flexbook defaults (the
  settings for new activities, their cached copy and the defaults of each interaction type) stayed in the database and
  the cache after the course was deleted, where nothing could reach them. They now go with the course, and the upgrade
  removes those already left behind by courses deleted before. No user data is involved.

### Security (version `2026112401`)

- **A file request answers "not found" for two odd inputs.** A request for a folder entry of a served area is "not
  found" instead of an empty page, as in Interactive Video, and an item id that is not a plain number is "not found"
  before any query sees it (it was a database error on PostgreSQL for a learner's answer area, and elsewhere it was
  read as item 0). Nothing new is served.

### Fixed (version `2026112400`)

- **The delete button of an interaction follows the activity's current completion in every content type.** Each
  content type kept its own copy of the activity's state, so after another content type's save, or after the book was
  read to the end, a delete button could be offered that the activity then refused, with no message. The page now
  keeps one state that every content type reads.

### Security (version `2026112015`)

- **The separate-groups rule now has one definition, shared with Interactive Video.** The activity asks the
  host's rule instead of keeping its own copy, so the two cannot drift apart. There is no change in behaviour.
- **A test now lists every web service and checks that each one calls an authorising helper.** It proves the call
  is present (and that each helper reaches `validate_context()`); which capability is asked, that the context is
  derived from the object and that the call is reachable stay with the per-service behavioural tests. Its value
  is the service nobody listed: one added without an authorising call fails the day it is added.

### Security (version `2026112014`)

- **Files a learner attached to an answer, and the copies in the public area, are now always downloaded.** They are
  no longer opened in the browser when their address is followed; an image or a recording shown inside a page
  still shows as before.

### Security (version `2026112013`)

- **A learner's un-mark no longer deletes the learner's answers.** Un-marking an interaction now only withdraws
  the completion: the learner's saved answers for it, such as a poll vote, a form submission or a recording, and
  their files stay, whether or not the interaction was completed. They leave through the learner's clear where the
  interaction offers it, a teacher's clear, or a grader's withdrawal, all unchanged.

### Security (version `2026112012`)

- **A learner can no longer withdraw their own completion of an interaction that does not offer it.** Un-marking
  an interaction the learner has completed now follows the same rule as the learner's own clear: it is accepted on
  an interaction completed by hand (_manual_ tracking), under the interaction's _before completion_ setting while
  the activity is not complete for the learner and its _after completion_ setting once it is, where the activity
  lets learners delete their progress, and for whoever may edit the report's completions. Otherwise it is refused
  and the learner's progress is left as it was. Un-marking an interaction that is not completed changes nothing
  and is still accepted, the browser's un-mark of a server-graded interaction is refused as before, and a
  teacher's clear and a grader's withdrawal are unchanged.
- **The player offers the clear of an interaction from the activity's state after the learner's last save.** It
  read that state from the wrong part of the server's answer, so after any save it drew the controls as if the
  activity were not complete, and could offer a clear the server now refuses.

### Security (version `2026112011`)

- **A learner can no longer clear their own result in an interaction that keeps its own records.** Polls, forms,
  reactions, video tracks and analytics keep the learner's answers themselves; the learner's own clear of such an
  interaction is now refused by the server, as their browser saves already were, and the answers stay. A teacher's
  clear from the report is unchanged. The learner's own clear of other interactions still follows the
  interaction's settings: _before completion_ while the activity is not complete for the learner, _after
  completion_ once it is, a failed completion included, as the player offers it.
- **The clear the player offers after completion is no longer refused once the player's own un-mark has taken
  the activity back to incomplete.** An interaction set to be cleared _after completion_ can now be cleared when
  the learner's record no longer lists it as completed, which is what the player leaves before it asks for the
  clear. One still listed as completed in an activity that is not complete is refused as before, and an
  interaction that offers neither setting is refused in every state.
- **The course's default end screen files are served only to those who edit the course defaults or add a
  Flexbook.** They used to be served to anyone who could enter the course. No learner page reads them: an
  activity's end screen and poster are served from the activity itself. A user who holds the capability through
  a category role but cannot enter the course is refused too.
- **The completion detail the player sends is stored as the server owns it.** The interaction must be named by a
  positive whole number, a completion time later than now is stored as now and one that is not a number is
  dropped, and a clear's marks sent from the browser are not stored. A completion time set in the future can
  therefore no longer outlast a teacher's clear when the nightly task merges a learner's duplicate progress
  records.
- **The merge task's retry list follows its activities, courses and learners.** A learner's entry on the list of
  merges to try again is now removed when the activity, its course or the learner's account is deleted, and when a
  course reset resets completion; before, only a privacy request removed it. The privacy metadata now declares the
  entry's key, which names the activity and the learner.
- **The activity's completion percentage rule agrees with the stored percentage.** The rule compares the
  percentage rounded as the report stores it, so with 2 of 3 interactions done and a threshold of 67% the
  activity is complete in the course as it is in the report.

### Fixed (version `2026112010`)

- **Merging a learner's duplicate progress records no longer leaves a completion time on a record that stopped
  meeting the rule.** When one record held the clear of an interaction another record had completed, the merged
  record could keep the earliest completion time although the percentage, recomputed from what is left, no longer
  met the activity's completion rule. The nightly task _Merge duplicate Flexbook progress records_ now takes the
  completion time away in that case, as a clear does on a single record. Without a clear, or when the merged
  record still meets the rule, the earliest completion time is kept.
- **A server-graded content type's withdrawal of a completion leaves the same dated record an un-mark leaves.** It
  used to drop the interaction's detail, so the nightly merge of duplicate progress records could bring the
  completion back from the learner's other record; it now keeps it withdrawn unless the other record completed
  it after the withdrawal. The XP and the percentage after a withdrawal are unchanged.

### Fixed (version `2026112009`)

- **Clearing an interaction recomputes the learner's completion.** When a teacher clears one interaction of a
  learner from the report, or the learner clears their own, the completion percentage is now recomputed from
  what is left, and a learner who no longer meets the activity's completion rule loses the stored completion
  time; the activity's completion in the course goes back to incomplete when it depends on that rule. A clear
  only ever takes a completion away: a learner who still meets the rule keeps the original completion time, and
  one who meets it only because the rule was lowered since is not given one. Before, the percentage and the
  completion stayed as they were until the learner's next save.
- **An un-marked interaction stays un-marked when a learner's duplicate progress records are merged.** Un-marking
  an interaction in the player now leaves the same dated record a clear leaves, so the nightly task _Merge
  duplicate Flexbook progress records_ keeps it un-marked unless the other record completed it after the
  un-mark. The XP and the percentage after an un-mark are unchanged.
- **The player reads a cleared or un-marked interaction as not earned.** It used to read the record the clear
  leaves as the interaction's result, whose XP is not a number, so an XP figure the player showed afterwards
  could read "NaN".

### Changed (version `2026112008`)

- **A cleared interaction stays cleared when a learner's duplicate progress records are merged.** When a
  teacher clears one interaction of a learner from the report, or the learner clears their own, the clear is
  now recorded with its time. The nightly task _Merge duplicate Flexbook progress records_ used to bring the
  interaction back, with its XP, from the learner's other record; it now keeps it cleared unless the other
  record completed it again after the clear. Clears made before this version have no time and count as later
  than any completion.
- **The nightly merge task keeps its place in a table of its own, not in the plugin settings.** It used to
  store where it stopped, when it last ran and the learners to try again as plugin settings, rewriting them
  after every 1000 rows it read; each rewrite made every web node of a cluster reload the plugin's settings.
  They are now rows of a new table, `flexbook_reconcile`, and the settings are never touched during a run.
  The upgrade moves the stored values into the table and removes the old settings (`reconcile_cursor`,
  `reconcile_lastrun`, `reconcile_lastfull`, `reconcile_retry`), so a site upgraded while a sweep was half
  done carries on where it was. The table names learners (those whose merge failed, at most 500, each kept
  for a few nights at most), so the privacy provider declares it and a privacy deletion for a learner or an
  activity removes their entries. What the task merges is otherwise unchanged.
- **New setting: _Progress merge: windows per run_ (`reconcilemaxwindows`).** Under _Site administration >
  Plugins > Activity modules > Flexbook > General settings_. One nightly run reads at most this many windows
  of 1000 rows (500 by default, the value it always used; from 1 to 10000) before it stops and leaves the
  rest to the next night; it still also stops after 15 minutes. `cli/reconcile_completion.php` gains
  `--max-windows=N` to cap a run by hand; without it the command line reads every window, as before.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

### Fixed (version `2026112007`)

- **A PDF that is slow to load no longer counts as read before it shows.** The reading gate measured the PDF
  viewer as soon as its frame loaded; with the file still on its way the viewer was empty, read as content that
  fits and counted as read after 600 ms, so the pages that arrived later were never held. A PDF.js viewer
  without its pages now counts as a frame still loading: the gate measures when the first page arrives, and a
  document that never arrives stops holding the page after 10 seconds, as any frame does.

### Security (version `2026112006`)

- **The module's generic log writes leave alone the records a content type keeps for itself.** Several content
  types keep their own rows in the shared log and check them in their own services (votes, form submissions,
  posts). A type that says so (`$ownslog` on its main class) is now refused by the module's `save_log` and
  recording upload, with a message of its own, and a learner's mark-done or un-mark of such an interaction saves
  the completion without creating, overwriting or deleting its log row. A server-graded type's grader, the
  teacher's clears, the progress deletes and privacy erasure are unchanged. Requires `mod_interactivevideo`
  `2026112028`, which ships the two checks this module inherits.
- **A backup no longer carries the name, settings and file hash of a content bank item that lives outside the
  activity's course.** An interaction pointing at such an item is still backed up, without that item's details;
  restore treats it as it treats an item whose source is gone.
- **A restore writes a course's Flexbook settings and per-type defaults only for a user who may manage them.** They
  were written into the destination course for whoever ran the restore. They are now written only when the
  restoring user holds `mod/flexbook:manage` in that course (a site administrator always does); otherwise the
  activity restores normally and the course keeps its own settings.
- **A theme named in the address (`forcetheme`) is used only as core would allow one.** The player and the embed
  page forced any theme the address named, for any viewer. They now use it only when it is an installed theme and
  the site allows a theme in the address (`allowthemechangeonurl`), or it is the theme the activity itself is set
  to force, or it is Boost, which format_mtube's "Force Boost theme" course option sends, so that option keeps
  working; otherwise it is ignored and the page keeps its usual theme.

### Fixed (after version `2026112005`)

- **The page counter shows on phones.** A rule hid the whole counter below 576 px, leaving only the previous and
  next buttons; it now shows as "n/N" and is hidden only below 360 px, where it would reach the share button.
- **The control bar's icons show in the site's dark mode with the kid theme.** Interactive Video turns those
  icons white in dark mode, on the kid theme's light buttons; they keep the theme's dark grey.
- **The counter reads "1/11" in right-to-left languages.** Its two numbers were separate items of a flex
  button and swapped places; they are one left-to-right group now, in the player and in the editor.

### Added (version `2026112005`)

- **Next waits until the page has been read to the end.** While the page on screen has content below the fold
  that the learner has not scrolled to, a press on next (the button, the swipe or the arrow key) scrolls the
  content down by most of a screen and says so, instead of moving on; pressing next again reaches the end.
  It never applies to an editor, an activity complete when the page loaded, a page completed when it opened,
  a page this user already read to the end in this browser, or the end screen. Content that fits, or that
  sits in a frame of another origin, counts as read.
- **The next button shows a lock whenever next is held**, by that reading rule or by the page's completion
  settings (prevent skipping, locked until completed), with `aria-disabled` and a label that says why. The
  button is never disabled, so it keeps its focus, tooltip and click. The completion rule is now one
  function that both the navigation and the lock read.
- **The counter reads "Page n/N"** on screens from the medium breakpoint up.
- **A page that embeds the player hears the reading state**: the `flexbook:readingstate` event on the player's
  document and two `data-` attributes on its body. Contract in `docs/reading-gate.md`.

### Security (version `2026112004`)

- **Files are served by context level, and only the form of an interaction's type may edit it.** Core calls the
  module's file function for any context of the component, with no course module outside a module context: a
  course or system context reached the activity's areas, and the log area read the missing course module and
  handed the course context to a group check typed for a module. At course level only the default end screen the
  course settings save is served, to anyone who may enter the course; every other level, area or a module context
  without its course module is not found, and inside a module a non-open area also asks `mod/flexbook:view`. The
  interaction form refuses `base_form` itself, opens an existing interaction only through the flexbook form its
  content type registers, and the shared save writes the authorised row and type after a content type's own
  `get_data()`.

### Fixed (version `2026112003`)

- **A report that names a learner outside the teacher's groups says why it shows no answers.** The server refuses
  such a list whole (separate groups); the content types got a rejected call and showed nothing. The page now asks
  the teacher to reload it, since group memberships changed since it opened.

### Content bank scope and usable types (after version `2026112002`)

- **Exporting interactions packs a content bank item's file only for a user who may see it.** The package
  (`.fbz`) used to carry the file of every content bank item an exported interaction points at, so an
  unlisted item reached an editor the content bank would not show it to. The file is now packed only when
  Interactive Video's `can_use_content()` holds for the exporting user in the activity's course; the
  interaction itself is still exported. The export also removes both temporary files `tempnam()` leaves in
  `tempdir`, on every exit path.
- **A restore binds a content bank item by file hash only when the hash names a file the restorer may use.**
  The restore looked the target course's bank up by the hash the backup carries. The empty string's hash is
  every directory entry's, so a backup carrying it bound the interaction to whichever item of the target
  course came first, unlisted ones included, and a known hash bound an item the restoring user may not see.
  The empty string and its hash are refused, directory entries are excluded, and a match is bound only when
  `can_use_content()` holds for the restoring user. A refused match falls through to the existing cases: an
  item this restore already created, a rebuild from the backup when the item lived in the source course's
  bank (which can leave a second copy of a file the target course already holds), the original item when
  the restorer may use it, or no link.
- **Copying a content bank interaction into another course needs upload rights in that course's bank.** The
  copy is created in the destination course's content bank, which `can_copy()` on the source never looked
  at. The content type, in the destination course's context, must now also allow `can_upload()`; when it
  does not, nothing is created there and the copied interaction keeps no link to the source course's item.
- **Saving an interaction refuses a content type the site does not enable or has not activated.** The
  chooser hid such a type, but the interaction form's save never checked it. The check sits in the form's
  `get_data()`, the one step every content type's form passes through, on the type derived from the stored
  interaction or the form class. Content types' own tests that save through their Flexbook form now need
  their type in `mod_flexbook/enablecontenttypes` (an unset setting enables every installed type).

### Ids, groups, grades and client text (version `2026112002`)

- **Separate groups now apply to every web service acting on one learner's data** (progress, interaction data,
  logs, completion deletion, the XP override) and to log files. A role without `moodle/site:accessallgroups`
  reaches only the learners it shares a group with, and a learner in no group is out of its reach, as in core. A
  learner's own data, visible groups and no groups are unchanged.
- **The interaction form no longer takes id, context or type from the posted advanced settings or hidden
  type field.** The type comes from the stored interaction, or from the form's content type when creating, and
  the peer-work score resync follows the stored interaction type.
- **An activity whose extended completion is an empty string no longer breaks its completion rules.** The
  settings form stores an empty string when no extended condition is set; the rule descriptions, the sort order
  and the course module info now read it as no conditions instead of throwing or warning.
- **Deleting progress clears the learner's gradebook grade.** `delete_progress_by_id()` and
  `delete_progress_by_ids()` push a null grade for each owner before the completion state is derived, so a grade
  condition no longer reads the grade of progress that is gone. Other learners' grades are untouched.
- **The report shows user fields as text.** The identity columns render a standard user field as text on display
  (a custom profile field keeps the server's formatted HTML), and the learner's name and the column header are
  escaped in the delete confirmation and its toast. The player's navigation tooltip escapes ampersands first, so
  an apostrophe in a title no longer shows as `&amp;apos;`.

### An override on the activity reaches the report's user columns (version `2026112001`)

- Requires the Interactive Video fork at `2026112004`, which decides every report user field in the activity's
  module context. Before it, a prohibit of `moodle/site:viewuseridentity` (or `moodle/course:viewhiddenuserfields`)
  on the activity alone, with the course allowing it, still let the report fields through: the shared filter decided
  them in the course context. This module's own calls already passed the module context, so its code does not
  change; the header, the server-side table and the export are the fork's classes and follow from the new floor.

### The report follows core's user field visibility (version `2026112000`)

- **Moodle 5.3.1 or later only** (`requires 2026100501`, `supported [503, 503]`), the range of the
  Interactive Video fork this module depends on since its 2026111900. Sites on Moodle 4.5 to 5.2 stay on
  the previous release, which pairs with Interactive Video 2.4. CI runs the 5.3 job alone, and the tests
  declare their coverage with PHP attributes instead of docblock annotations.
- **The report fields setting is a cap, not a grant, in the client-side table too.** The rows
  `mod_flexbook_get_report_data` sends and the sortable columns the report page offers now carry only the
  fields core shows the viewer, as Interactive Video's `report_field_visibility` decides them: an identity
  field (ID number, phone, department, institution, username, email, address) only when it is in
  `showuseridentity` and the viewer holds `moodle/site:viewuseridentity`; city and country unless
  `hiddenuserfields` hides them from a viewer without `moodle/course:viewhiddenuserfields`; a custom profile
  field by its own visibility (`moodle/user:viewalldetails` for a private one). The header, the server-side
  table and the export already followed it. On a default site, teachers no longer see the ID number, phone,
  department, institution and username columns the setting used to grant.
- **Listing email in the setting no longer shows it.** The address reaches a viewer only as an identity field
  core shows them.
- Requires the Interactive Video fork at `2026112002`, which ships `report_field_visibility`.

### Upstream 1.6.1 merged (version `2026110902`, release `1.6.1+`)

- **Upstream's "Show start screen only" is in**: the activity page shows a cover (title, poster, progress,
  description, outcome ratings, due date, points and completion conditions) and its button opens the book in
  a full-window popup; closing it saves the learner's place and redraws the cover. The cover is also the
  player's start screen in every mode. Sound effects come from Interactive Video's generated tones.
- **The cover service is a class of its own and decides on the course module.**
  `mod_flexbook_get_cover` lives in `classes/external/get_cover.php` (upstream put it in `actions`), resolves
  the context from the course module id rather than the posted context id, which is still accepted and must
  match, refuses guests, and declares `mod/flexbook:view`.
- **The cover escapes the activity name once.** Upstream passed the already-escaped formatted name to a double
  stash, so a name with `&` showed `&amp;`; the outcome rating, already escaped on the server, is no longer
  escaped a second time. The poster URL is normalised with `PARAM_URL`, as the player's already is.
- **Every cover selector names `path-mod-flexbook`** (inside `:where()`, so no specificity changed), like the
  rest of the stylesheet.
- The popup still starts the book through the start routine, never a synthetic click, so it keeps the
  mobile start contract; `autostart=1` joined the cases `shouldOpenOnLoad()` answers.
- Requires the Interactive Video fork at `2026111001` (its merge of 2.4), which ships the `sound` module.

### Upstream 1.6 merged (version `2026102601`, release `1.6+`)

- **Upstream's 1.6 interface work is in**: the floating chapter panel, the full-width player card, colours
  read from the theme for Bootstrap 5's dark mode, the start screen's top shade, and the player shell
  hidden until it is revealed. `limitedwidth` now defaults to off, as upstream decided.
- **A returning learner skips a start screen that has nothing on it but the play button.** The book
  opens through the start routine itself, as the `aid` resume already does here, never through a
  synthetic click on the button: a scripted click carries no user activation.
- **Shadows survive on Moodle 5.x.** Upstream wrote two shadows as `var(--bs-box-shadow-sm, <colour>)`,
  but Bootstrap 5 defines that token as a whole shadow, so on 5.x the declaration was invalid and the
  item close badge and the embed fullscreen toggle lost their shadow. They name the colour directly.
- Requires the Interactive Video fork at `2026102601` (its merge of 2.3), whose stylesheet carries the
  rules 1.6 relies on.

### Security

- **The report sends a learner's email address only to a viewer who may read it.** The client-side
  report (`mod_flexbook_get_report_data`) sent every learner's address, because core's picture fields
  include it. A row now keeps it only when email is one of the report fields or an identity field the
  viewer may see (`showuseridentity`, read under `moodle/site:viewuseridentity`); the picture is still
  rendered on the server from it. The server-side page and its search follow the same rule through
  `mod_interactivevideo`'s shared report classes.
- **A `.fbz` pack is read through the installed `flexbook_items` columns** (version `2026101502`). The
  columns are read from the database at run time, so a column a later version adds needs no code
  change; keys the table does not have are dropped silently, and `id`, the destination course, module,
  instance and context, both timestamps and `contentid` are always the server's. A value a column
  cannot hold (a nested value, a non-numeric string for a numeric column) skips that row, which is
  counted in the new `rejected` key of the result. Export is unchanged. A value longer than its char column or out of range for its numeric one skips the row
  the same way, and the import is one transaction (rows and sequence) that also removes the unpacked
  area and any item files it wrote when it fails (version `2026101503`). The content bank entries it created are removed too (version `2026101504`).
- **Duplicating, importing and packing an interaction no longer carries its `public` file area**
  (version `2026101501`). That area is served without a login; a content type now decides for itself
  when an item has a public copy and recreates it from `content`, so a copied or ingested file could
  expose what the item's own flag says is off. A `.fbz` pack neither exports nor ingests it; backup
  never annotated it.

### Fixed

- **An interaction made by the data generator is listed in the editor and shown by the player.**
  `create_interaction()` inserted the row without adding it to `{flexbook}.sequence`, and both
  `interactions.php` and the player keep only what the sequence names, so the interaction existed in
  the database and on no page until an editor save merged it in. The generator now places it as
  `util::create_instance()` does: a global interaction at the top, any other at the end. Test code
  only; a new Behat scenario opens the interaction editor, the one route the route feature had not.
- **The interaction editor lists an interaction its sequence does not name** (version `2026102302`).
  `amd/src/interactions.js` dropped such a row before ordering the list, so the only page that can
  edit or delete it never showed it, although the next save of the order merges it in. The item form
  and copying an interaction both insert the row and leave the sequence to that save, as do content
  types that write `flexbook_items` from their own forms. Such rows are now listed after the
  sequenced ones, by id, which is the order that save writes. The player is unchanged.
- **A course backup carries an interaction's `asset` files** (version `2026102301`). The area travels
  with an interaction on duplicate, import and pack, and pluginfile serves it, but the backup never
  annotated it, so a course copy or restore pointed at files it had not copied. `public` stays out of
  the backup on purpose: a content type rebuilds it from `content`.
- **Ninety stylesheet selectors no longer reach pages outside Flexbook.** Every selector of
  `styles.css` now names `path-mod-flexbook` (inside `:where()`, so no rule's specificity and no
  cascade order changed); before, rules such as `.iv-type-inactive .title` and `#wrapper:fullscreen`
  applied on every page of the site, mod_interactivevideo's among them.
- **A second upload of the same name into a reused draft item no longer deletes the first file.**
  `draft_upload` stored the new file over the existing one; it now stores it under a unique name
  (`image (1).png`), never deleting a draft file, and the response carries the stored `filename`
  beside `itemid` and `url` (version `2026102300`).

### Changed

- **The privacy provider and the README say why authors' files are not personal data.** The files
  authors upload into an interaction (`content`, `itext1`-`itext3`, `asset`, `public`) or the activity
  (`intro`, `endscreentext`, `posterimage`), images from content types such as local_ivblocks
  included, are course content, as in core's mod_page, mod_book, mod_resource, mod_folder and
  mod_lesson: no `core_files` link, no context or user list for an uploader, and no erasure path
  touches them. Behaviour is unchanged; two new privacy tests pin it.
- **Plugins directory submission guidelines** (version `2026102301`). The package carries a `LICENSE`
  (a copy of `COPYING.txt`) and ships English strings only: `lang/pt_br` and `lang/km` are
  `export-ignore`d and stay in the repository. `amd/src/character.js` carries the GPL boilerplate (its
  build changes only in the source map). The README states the mod_interactivevideo floor
  `version.php` declares (it named an older one) and gains "Capabilities", "Settings", "Data stored",
  "External services and paid content types" and "Translations". New
  `tests/marketplace_readiness_test.php` from the fleet template; the privacy tests assert
  `component_is_compliant()` and run an export as another user who holds data of their own.

### Added

- **The player scrolls into view when the activity opens in the normal layout** (version `2026102600`),
  as mod_interactivevideo's does: the page moves past the navbar, the activity header and the secondary
  navigation to the book, smoothly unless the reader prefers reduced motion. The whole player comes into
  view when it fits, its top when it does not. Distraction-free mode, the iframe, the embed and the app
  are unchanged, and so is a user with editing on, who stays next to the secondary navigation. The
  browser keeps the last word: an address with a fragment, or a scroll position restored on a reload or
  a back navigation, is left alone. A deep link to an interaction (`aid`) scrolls like any other open.
  `util::scroll_player_into_view()` decides; `tests/player_scroll_test.php` pins it and its wiring.

- **The report pages on the server above the learner limit** (version `2026102100`). Above
  mod_interactivevideo's `reportmaxlearners` (10,000 by default, 0 for no limit) the report table no
  longer shows a message: it loads one page at a time from the new `mod_flexbook_get_report_page`, with
  sorting, the search (case- and accent-insensitive, from two characters, debounced, stale answers
  ignored) and the filters applied on the server, by name by default; the interaction columns sort in the
  browser only, below the limit. An interaction report that needs every learner asks for a group of up to
  the limit. Both modes gain the server export above the table: up to `reportexportsyncmax` the file
  streams from `report_export.php`, above it the tab builds it from `mod_flexbook_get_report_export_chunk`;
  the client-side CSV and Excel buttons are gone, and Copy stays in client mode. The table, the export and
  their two services are mod_interactivevideo's shared report classes with this module's descriptor
  (`classes/local/report_descriptor.php`: completion rows and services keyed by the course module id);
  both services require `mod/flexbook:viewreport`, are `readonlysession` and close the session after their
  checks. Requires mod_interactivevideo `2026102100`. The `reporttoolarge` notice and its string are gone;
  `mod_flexbook_get_report_data` still refuses a population above the limit, with mod_interactivevideo's
  string.

### Fixed

- **The report no longer tries to load a population it cannot hold** (version `2026102000`). Above
  mod_interactivevideo's `reportmaxlearners` setting (10,000 by default, 0 for no limit) the report page
  shows the group menu and a message instead of the table, and `mod_flexbook_get_report_data` refuses
  the request with `reporttoolarge` before building any row. Before, a 100,000-learner course ran the
  web worker out of time or memory. The service is declared `readonlysession` and closes the session
  itself after its access checks, so a long report no longer blocks the teacher's other tabs (the
  interaction editor answered 500 while it ran). Server-side paging is a separate change.
- **Report cells show a content type's markup instead of its tags as text**, as in mod_interactivevideo:
  the stored report view is sanitised rather than escaped (the `##` date/duration/number segments stay
  escaped).
- **Report clicks run once**: a second click while an interaction report opens, or while a cell's data
  is being deleted, is ignored; clicking an interaction title no longer also sorts its column. Learner
  pictures load lazily, and a content type's `displayReportView()` receives the group as its fifth
  argument, as mod_interactivevideo passes it.

### Changed

- **Teachers are warned about what the learner reset erases** (version `2026101501`): the activity form says
  that "Allow deleting own progress data" also erases the results recorded by server-graded quizzes and
  questions and lets the learner answer them again regardless of the retry settings. Behaviour unchanged.

## [1.5++++++] - 2026-10-15

Server-graded interactions, as in `mod_interactivevideo` 2026101500, which is now the dependency
floor. Version `2026101500`.

### Added

- **A content type can keep fields of its interactions away from learners.** Its `learner_item()`
  decides what of each interaction a viewer without `mod/flexbook:edit` receives, on the player's
  `annotations` block, the embed page and the arguments its `get_content()` is rendered with; editors
  still receive the whole interaction. Interactions whose content type is not enabled are left out
  for learners, who were never shown them.
- **A content type can grade on the server.** One that declares `$servergraded` has every completion
  save from the browser refused, marking done and un-marking alike, and records completions through
  `\mod_flexbook\util::record_graded_completion()`, keyed by course module id, which writes the
  completion, the XP (clamped to the interaction's), the log row, the grade, the outcomes and the
  completion state exactly as a save does. No content type uses it yet. Developer contract:
  `docs/server-graded-items.md`.

### Changed

- **The browser can no longer save the completion, the log row or a recording of a server-graded
  interaction, or of one whose content type is not enabled.** Interactions of a disabled type used to
  accept a completion save.
- **A clamped XP no longer leaves the completion's percent and report text behind.** When a saved
  completion claims more XP than the interaction is worth, its percent is recomputed and the XP shown
  in the report is the clamped one, as in `mod_interactivevideo`.

## [1.5+++++] - 2026-10-14

- The delete icon in a report cell is a labelled link marked `iv-report-cell-action`, and the cell is
  marked `iv-report-cell`: the classes `mod_interactivevideo` 2026101401 places in the cell's corner and
  reveals on hover and focus. It used to carry `position-absolute`, which the report now strips, so it
  rendered misplaced. The `mod_interactivevideo` dependency is now 2026101401.

## [1.5++++] - 2026-10-14

The duplicate-completion reconciler made safe on very large databases, as `mod_interactivevideo`'s
was. Version `2026101401`; the `mod_interactivevideo` dependency floor is unchanged.

### Upgrade note

- **The upgrade builds two indexes on `flexbook_completion`, `(timecreated, id)` and
  `(cmid, userid)`.** On a large table that takes time and, on PostgreSQL, holds a lock that blocks writes to the table while it is built, so
  learners' progress saves wait: run the upgrade in a maintenance window.

### Changed

- **The scheduled task is incremental, bounded and resumable.** It looks only at completion rows
  created since its last completed run (less a day), walking `flexbook_completion` in windows of
  1000 rows by `(timecreated, id)`, and makes a full sweep by primary key once a week. It stops after
  15 minutes or 500 windows and stores a cursor after every window, so a run that is stopped, or dies,
  resumes where it left off; the watermark moves only when a period is finished. Each window costs
  the same two statements however many learners it holds; only a learner with duplicate rows takes
  the lock and is re-read from the primary, and the time limit is checked before each of them.
- **Learners whose merge failed, or whose lock was busy, are retried by the next run**, before the
  window walk and whether or not the walk would reach them again. A learner whose merge committed but
  whose grade, outcome or completion work failed is retried with that work alone. The list keeps at
  most 500 learners and lets one go after five failed runs, leaving it to the weekly full sweep. It is
  stored with the cursor after every window, so a run killed mid-walk loses none of its failures, and
  the retries share the run's time limit.
- **A merge fills an empty reading position from the newest removed row** that has one; a survivor's
  own position is never replaced.
- **For an interaction both rows carry a detail for, the detail showing more progress wins**: the
  later `timecompleted`, then the higher `percentage`, then the higher `xp`, each compared only when
  both details carry it; when nothing tells them apart the surviving row's detail stays, as before.
- **The grade, the outcomes and activity completion are re-derived from the committed row, re-read
  from the primary**, after the learner's lock is released.

### Added

- **`cli/reconcile_completion.php`**: the same merge by hand, for one Flexbook (`--instanceid`, or
  `--cmid` with the course module id), one course (`--courseid`; it says so when the course has no
  Flexbooks) or the whole site, incremental from
  the task's watermark by default, or `--since`, or `--full`; `--time-limit` and `--dry-run`. Ids must
  be positive whole numbers. It never moves the task's watermark, cursor or retry list, and exits
  with status 1 when a merge failed. Activity completion is always re-derived after a merge, as in the
  task; there is no opt-in switch as in `mod_interactivevideo`'s command line. `--help` has examples.

## [1.5+++] - 2026-10-13

Security fixes, the same findings `mod_interactivevideo` closed in its `2026101300`, ported to this
plugin's tables and capabilities. Version `2026101301`; the dependency floor on
`mod_interactivevideo` rises to `2026101300`, which ships the helpers these fixes call
(`resolve_report_group()`, `ivplugin_contentbank\main::can_use_content()` and
`content_in_course_scope()`, and `sanitiseReportHtml()` in the `report_view` AMD module).

### Fixed

- **The interaction form asks for `mod/flexbook:edit`**, the capability of the editor it belongs to,
  instead of `mod/flexbook:addinstance`, and **its submitted data always names the activity it was
  authorised for**: `get_data()` forces the activity, course module, course and context, so a
  content type that writes what `get_data()` returns can no longer be pointed at another activity.
  A content bank item it names must be one the course can reach and the author may use.
- **The course settings form writes the course of the context it authorised**, with
  `mod/flexbook:manage` checked in that course, instead of the posted course id.
- **Files are served from the plugin's own areas only**, and a learner's answer file is served
  through the activity its log belongs to.
- **The report respects separate groups**: the group shown and the one the data request asks for
  are checked against the activity's group mode, so a teacher without "Access all groups" sees only
  their own groups and cannot ask for everyone.
- **`preview=1` only previews for staff** (edit or report capability on the activity, manage in the
  course). A learner adding it skipped the view event, view completion and the saving of progress.
- **Restoring** keeps the course settings and interaction defaults of every course restored or
  backed up in one cron process, rebuilds, keeps or clears each content bank link by where the item
  lives and whether the restoring user may use it, records the restoring user (or the original
  author on this site) as the author of a rebuilt item instead of user 0, and tolerates completion
  rows whose details are missing, NULL or undecodable.
- **The privacy export carries the learner's answer files** and points the exported text at them.
- **Pasting interactions copies a content bank item the destination cannot reach**, decided by
  where the item lives rather than by the source course the request names; a pack writes only the
  interaction's own file areas, and creates content bank items only for a user allowed to upload
  them.
- **The interaction data beacon stores a JSON map of at most 64 KiB.**
- **A learner clears one interaction's completion only where the activity offers it** (the
  interaction's "delete before/after completion" settings, or the activity's "Allow deleting own
  progress data").
- **Course interaction defaults need the capability in the course** (`mod/flexbook:manage`, for
  saving as well as deleting), not in one activity of it.
- **The format_text fragment formats only under a Flexbook the caller can open**, or a course whose
  Flexbooks they manage, using the context core validated rather than a `contextid` argument.
- **The report cleans every cell** a content type draws into it with `sanitiseReportHtml()`, and
  the base renderer escapes the learner's summary.
- **Only a newly chosen content bank item is checked**, against the stored value read from the
  primary, and a refusal is a form error: a second editor can still save an interaction whose
  unlisted item another teacher picked.
- **The standalone embed is authorised by the interaction's own activity** (its instance), not by
  the course module id stored on the row.
- **Clearing one interaction's completion follows the player exactly**: only on an interaction with
  automatic completion tracking, with the rows read from the primary.
- **The editor offers "set as default" only to those who may save course defaults**
  (`mod/flexbook:manage` in the course).
- **The privacy export writes each answer's files under a folder whose name is not a bare number**,
  so the rewritten links point at the exported files.

## [1.5++] - 2026-10-13

Read-replica and lock fixes. On a site with `$CFG->dboptions['readonly']`, core sends a table's
reads to the primary only after a write to it in the same request, so a read that decides a write
could still be answered by a replica that had not seen the previous request's commit. Version
`2026101300`.

### Fixed

- **Every read that decides a write, or is published into a cache, now goes to the primary**
  (`read_from_primary()` inherited from `mod_interactivevideo`): the completion lookups that choose
  between insert and update (`get_or_create_progress`, `get_progress`, `save_log`), the in-lock
  re-reads of `delete_completion_data` and `override_completion_xp`, the log lookups of `save_log`
  and `get_or_create_recording_log`, the learner's own log read on resume, the reads that decide
  what a deletion removes (completion rows, logs and their files, the privacy erasure's user list,
  the bulk progress delete), and the reads behind the `fb_items` and `fb_settings` caches, which
  have no TTL.
- **Course settings are read in one place**, `util::get_course_settings()`, used by the activity
  form and the course settings form; the form no longer edits the cached object in place, and a
  course without settings is not cached, so a restored row is seen at once.
- **The interaction sequence is written under a per-activity lock**, read from the primary inside
  it, and written as the one column: two editors adding interactions at once no longer drop one of
  them from the book, and the write no longer puts back the rest of the activity row as it was
  read. A busy lock refuses with `savelocktimeout`.
- **Course interaction defaults are saved under a per-(course, type) lock**, so two saves cannot
  insert two rows for one type; rows already duplicated are tolerated, the oldest updated.
- **Core's activity-completion re-derivation is pinned to the primary** before every
  `update_state()` on Moodle 5.2+, and a markdone passes `COMPLETION_COMPLETE` so core can skip a
  derivation that cannot change anything. Deleting a progress record re-derives its owner's
  completion even when they had no log rows.

### Added

- **A nightly task merges duplicate completion rows** (`\mod_flexbook\task\reconcile_completion`,
  `\mod_flexbook\completion_reconciler`) that replica lag created: items, details and logs move to
  the oldest row, XP and the percentage are recomputed, the earliest completion and reached-the-end
  instants are kept, under the learner's completion lock.
- **The reconciler isolates each pair** (a pair that throws is reported as `[FAIL]`, counted as
  `failed` and the run goes on), stamps `timecompleted` when the union of two below-threshold rows
  reaches the threshold, keeps the earliest `timeended` of the pair whichever row holds it, re-rates
  the activity's outcomes from the merged row. No log is deleted: logs are repointed to the
  survivor, and the readers that expect one log per (learner, interaction) take the newest
  deterministically (`util::newest_log()`), so a replace converges on it without a warning.
- **A reorder in the editor merges** with what the activity holds instead of replacing it: an
  interaction added after the editor loaded is kept (appended, globals first), a posted id that no
  longer exists is dropped, and an id that belongs to another activity is still refused.
- **A read of one user's logs goes to the primary** for any caller, so a teacher saving on a
  learner's behalf resumes from the same row the save will update.

## [1.5+] - 2026-10-04

Merges upstream `sokunthearithmakara/moodle-mod_flexbook` up to `a1765b4`, their 1.5: three commits,
`a3d278b` (editor and kid-theme layout fixes), `f1109fd` (outcomes, recordings, peer review hooks)
and `a1765b4` (formatting). Upstream files the notes under 1.4.0, kept as released below.
`$plugin->version` is `2026100101` (one above upstream's `2026100100`, as the sibling does); the release is `1.5+`. The dependency floor on
`mod_interactivevideo` rises to `2026100100`, the release that ships `outcome_mapping`,
`recording_store`, `report_helper::mark_graded()`, the `report_outcomes` AMD module and the
`player/outcomelist` template, all of which this release calls.

### Added

- **Outcome rating from interactions**, as upstream describes below: an Outcomes section on the
  scored interaction forms, ratings written to the activity's outcome grade items on every
  progress change, a re-rating pass when a mapping or the activity's outcomes change, mappings
  restricted on copy and import and remapped on restore, and ratings cleared on course reset.
- **Outcomes on the start screen, the end screen and the report**, three activity settings, with
  the screen lists redrawn from each save's response.
- **Recordings from H5P content** are stored as files of the learner's log for the interaction
  (`mod_flexbook_upload_recording`), and the log keeps their addresses as `@@PLUGINFILE@@` so they
  survive a restore elsewhere.
- **Optional `local_ivpeerwork` hooks**: an allocated reviewer may read the submission's files, the
  reviewers' copies are removed with the log, and peer scores are resynced when work is removed.
- The privacy metadata declares the gradebook, where the outcome ratings live.

### Security

- **A learner's log files are served only to that learner, to report viewers and to an allocated
  peer reviewer.** `flexbook_pluginfile()` checked nothing beyond course access for `attachments`
  and `text1`-`text3`, so anyone who could enter the activity could fetch another learner's
  uploads by URL. Upstream's fix, taken as is.
- **The interaction form's outcome section follows the activity the form was authorised for.**
  Upstream's section, its validation, the mapping it collects and the re-rating it queues all read
  the posted `annotationid` and `cmid`, which are hidden fields: a teacher editing an interaction
  in their own course could list another activity's outcomes, link to its settings, store a
  mapping to them and queue a re-rating of that activity. They now use the course module
  `base_form` already resolves from the interaction itself. `process_advanced_settings()` matters
  most here, because it runs before the submission's activity columns are overwritten.
- **The recording upload is authorised against the interaction, like every other web service
  here.** Upstream's version checked the posted context and then confirmed the interaction's
  `cmid` column matched it; the activity and the context the file lands in now come from the
  interaction's own instance, and the posted `contextid` and `cmid` decide nothing. Guests are
  refused: every guest is one account, so a guest's log row and its recordings would be shared by
  all of them.

### Changed

- Upstream's additions are ported into this fork's write paths rather than over them, so every
  writer of `flexbook_completion` still holds the per-learner lock and writes only the columns it
  computed:
  - `save_progress()` adopts a log made before the completion row (`completionid` null) inside the
    locked transaction, scoped to this activity and learner, and rewrites the log's file addresses
    there. The outcome rating and the fresh screen rows are computed after the commit, outside the
    lock, from the record just written; two overlapping saves can therefore leave the older one's
    ratings written last, the same race `grade_update()` already has.
  - `delete_completion_data()` keeps the lock, the XP recompute and the column-only write of
    `details`; the outcome re-rating runs after the grade, outside the lock.
  - `override_completion_xp()` marks pending work graded inside its locked rewrite and re-rates
    after the grade.
  - The progress deletions keep `delete_completion_row()` and read the owners before the rows go,
    so their ratings can be cleared. `delete_interaction_logs()` keeps the activity in its key.
  - `save_log()` rewrites file addresses under the lock and only on a row it wrote. An `id` in the
    payload is the client's, and a write that falls through without the lock leaves it in place, so
    keying the rewrite on it would have let a learner overwrite another learner's log text.
  - The recording's log row is created under the completion lock (`get_or_create_recording_log()`),
    tied to the learner's completion record and stamped with the interaction's type, so the save
    that follows updates it and the report's typed log lookup finds it.
  - `outcome_source` reads and drops the interaction list through `util::get_cached_items()` and
    `util::invalidate_items_cache()`; its own copy treated an empty list as a cache miss.
- The reviewers' copies of a learner's files are also removed by the privacy erasure and by the
  per-row progress deletion, which upstream's hooks do not reach.
- `classes/external/actions.php` takes upstream's `core_external` imports but not
  `external_compat::load()`, which only matters below Moodle 4.2.

### Declined from upstream

- `requires` stays at `2024100700` and the floor at 4.5; upstream declares `[400, 503]`. `supported` rises to `[405, 503]`, so
  Moodle 5.3 is now a target (ci.yml gains a 5.03 job and the README says so).
- `phpunit.xml` stays deleted, as since 1.3.0.
- Upstream's `tests/generator/lib.php`. This fork has had its own since 1.2.3, built through
  `add_moduleinfo()`; it gains `create_item()`, the signature upstream's two new tests call.
- `recording_store::get_log_id()`, which reads and inserts the learner's log without the lock.

### Already in this fork

- The `(string)` cast before decoding `details` in `delete_completion_data()` (`f1109fd`) has been
  here since 1.2.2.
## [1.7.1] - 2026-12-10

### Security
- **Requests are tied to the activity they were authorised for.** The editor, player and report
  checked a capability on the activity the browser named, then acted on whatever item, progress
  record, course or user ids came with it. Now:
  - Copying, editing, deleting, exporting and reordering interactions, and the interaction form,
    only reach interactions of that activity, and new or imported interactions land in it.
  - Pasting interactions copies the stored originals, and needs edit rights in the activity
    they come from.
  - Progress, interaction data and logs are saved for the current user, in that activity and
    against its own course and grade item; acting for another user needs the edit report
    capability. Reading other users' logs needs the view report capability.
  - Report data, progress resets, completion data and XP overrides only reach records of that
    activity, and groups of its course.
  - Course defaults and settings are saved for the course of the page.

### Fixed
- Moodle 4.1 to 4.4 and PHP 7.4: the progress report's activity-wide log query and the cover
  page's due dates used functions those versions don't have.
- On a new site installed together with content type add-ons, the built-in interaction types
  started out disabled. Installing now enables every installed type, as the setting's default does.

## [1.6.1] - 2026-11-09

Requires **Interactive Video 2.4** or later.

### Added
- **Show start screen only:** A new appearance setting, available when distraction-free mode
  is off. Instead of the book, the activity page shows a cover: the title and poster with a
  Start, Resume or Review button and the learner's progress, the description, the learning
  outcomes with the learner's rating on each, and what to expect (due date, points and the
  completion conditions, with the ones met marked). The button opens the book in a popup that
  fills the browser window. The book loads only when the popup opens, and the activity view is
  recorded then. Closing the popup saves the learner's place and redraws the cover without
  reloading the page.

### Changed
- **Start screen:** The player's start screen, in default and distraction-free modes, is now
  the same cover. The description and the learning outcomes appear on it as the "Display as
  start screen" and start screen outcome settings say, and a returning learner still skips it
  when neither is shown.
  In the player the cover fills the start screen edge to edge, and in distraction-free dark
  mode it takes the player's colour instead of blending into the page.
- **Sound effects:** Flexbook plays Interactive Video's generated sound effects instead of
  loading its own audio files, and marking an interaction as not done plays its own sound.
- **Manage page:** The page now has a heading.

### Fixed
- **Start screen popup:** When completing the book unlocks other activities, closing the popup
  now reloads the page so they show.
- **Embedded control bar:** In the popup, the control bar sits beside an open chapter panel
  instead of running under it.
- **Dark mode:** The close chapter button, the title button and the completion toggle have the
  right colours.

## [1.6.0] - 2026-10-26

Requires **Interactive Video 2.2.0** or later.
### Changed
- UI improvements, especially for BS5 dark mode.

## [1.4.0] - 2026-09-22

Requires **Interactive Video 2.1.0** or later.

### Added
- **Outcome links survive copying safely:** An interaction copied or imported into a course
  keeps only the outcome links that course can honour, so a pack from another site cannot
  attach an interaction to an unrelated outcome. Backup and restore continue to remap links
  properly. Attaching an outcome to an activity now queues a rating pass, so learners who
  already have progress are rated without having to attempt the activity again.
- **Outcomes on the report:** A third setting adds an outcome column to the report, showing
  how many of the activity's outcomes each learner has been rated on. Selecting the column
  heading opens a summary of how the learners currently in the table are spread across each
  outcome's scale, and selecting a cell shows that learner's rating on every outcome with
  their result on each interaction feeding it. Both modals name the interactions each
  outcome is rated from. The heading also filters the table by rated or unrated, and the
  footer gives the share of learners rated. Outcome short names are shown in brackets
  throughout. The column costs one extra query for the whole report, whatever the
  number of learners.
- **Outcomes on the start and end screens:** Two new activity settings, in the Outcomes
  section of the activity form, list the outcomes attached to the activity and the learner's
  current rating on each. Where the description (start screen) or the end screen text is
  shown, the list follows it; otherwise the screen shows the list on its own. The list is
  redrawn as the learner completes interactions, so the end screen reflects what they just
  earned.
- **Outcome rating from interactions:** Same feature as Interactive Video 2.1.0. Every scored
  interaction form gains an "Outcomes" section when the site has outcomes enabled; ratings
  are computed from the learner's score (thresholds) or awarded as a fixed level on
  completion, averaged across the interactions feeding each outcome, and written to the
  activity's outcome grade items on every progress change. A mapping change queues a
  re-rating of existing progress. Mappings survive backup and restore.

## [1.3.1+] - 2026-09-12

Continues the `1.3.1+` line with four mobile fixes on the start screen. `$plugin->version` becomes
`2026091200`.

### Fixed

- The Resume button is no longer painted before it works. `init()` binds its `#play` handler at the
  far end of the function, behind two awaited `Promise.all` barriers that `require()` every content
  type's AMD module, while the start screen is revealed hundreds of lines earlier. Measured on m502
  in a 375px viewport, reading jQuery's own handler registry: the button was on screen and completely
  inert for 8.6 s, 8.9 s and 11.1 s across three loads. A tap inside that window reached no handler at
  all, and the item then appeared to start by itself when `init()` finally finished - one mechanism
  producing both halves of the reported symptom, on every platform. The button is now disabled until
  every handler is bound, and enabled again at the end of `init()`.
- A content type whose AMD module never arrives no longer takes the page with it. The `require()` in
  `init()` had no errback, and Moodle configures requirejs with `waitSeconds: 0`
  (`lib/requirejs/moodle-config.js`), which disables the load timeout - so a module that stalled left
  the promise unsettled for ever, `init()` stopped before binding any handler, and the start button
  stayed dead silently, with nothing in the console. The errback now resolves the promise, logs the
  error and leaves that renderer null; a broken content type fails on its own instead of everywhere.
  The regression test below found the same shape in five more places, all fixed with it: the embed
  view (`embed.js`), the editor's content type loader (`interactions.js`) and four call sites in
  `report.js`, where the completion-data promise now rejects through the errback instead of hanging.
- Tapping Resume works on iPhone. `toggleFullscreen()` called `elem.requestFullscreen()` with no
  capability check, and Safari on iPhone implements the Fullscreen API on video elements only, so the
  call raised a `TypeError` synchronously inside the `#play` handler - the auto-fullscreen branch runs
  for every mobile user agent - and every statement after it, including the `navigateToAnnotation()`
  that actually opens the item, never ran. Reproduced by removing `Element.prototype.requestFullscreen`
  in a mobile viewport: the tap left the start screen in place and raised an unhandled rejection with
  nothing visible on screen. The call is now feature-detected, the fullscreen control is hidden where
  the API is absent, and the call site is wrapped so a fullscreen failure can never abort the start.
  `embed.js` already guarded the identical call, and `mod_interactivevideo` ships the full detection
  ladder; only this file was unguarded.
- Keyboard focus reaches the start button. `init()` focused `#start`, which exists in neither branch of
  `templates/canvas/startscreen.mustache` - the button is `#play` - so the call had always been a
  silent no-op on an empty set. It now focuses the real button once it is enabled, with `preventScroll`
  so the page does not jump.

- The automatic resume no longer fakes a click on the start button. `init()` ended with
  `$('#play').trigger('click')` whenever the URL carried `aid`, which replayed the entire click
  handler with no user activation behind it: the fullscreen request inside it was refused by the
  browser on every such load - the `requestFullscreen ... can only be initiated by a user gesture`
  pair in the console came from there - and the whole automatic path depended on the button being
  bound and enabled at that exact instant. The handler body is now a `startOrResume(isgesture)`
  function that both entry points call, and the fullscreen attempt is gated on the gesture, so a
  real tap still goes fullscreen on mobile and an automatic start simply does not ask.

### Added

- `tests/mobile_start_contract_test.php` pins all four fixes above by scanning `amd/src`: every dynamic
  `require()` carries an errback, the Fullscreen API is never called without a capability check, the
  start button is disabled before the content type barrier and enabled only after its handler is bound,
  and the start screen focuses an id the template actually renders. This plugin is a fork of an upstream
  that is re-synced often, and all four fixes live in files a sync overwrites - prose in this file does
  not survive a merge, a failing test does. Each assertion was mutation-checked: restoring the shipped
  bug turns exactly one test red, and nothing else.

## [1.3.1+] - 2026-09-10

Merges upstream `sokunthearithmakara/moodle-mod_flexbook` up to `4b66d9d` (their 1.3.1, one fix).
The `+` marks this tree as upstream's 1.3.1 plus this fork's changes; the fork's own 1.3.1 below
predates upstream's release of that number. `$plugin->version` takes upstream's `2026091000`.

### Fixed

- Grade writes no longer fail once an outcome is attached to the activity. An outcome ticked on the
  settings form makes core add a second `grade_items` row for the same instance (itemnumber 1000 and
  up), and every lookup that omitted `itemnumber` then threw `morethanonerecordinfetch`: the learner's
  save, the learner clearing an interaction, and the teacher's XP override. Upstream pins the override
  lookup; the two write paths this fork added on top — the server-side grade in `save_progress()` and
  the undo's `push_grade_from_xp()` — are pinned the same way here. `view.php` already was.
- `flexbook_get_user_grades()` reads only the activity's own grade item. Its join matched every item
  of the instance, so a learner also graded on the outcome came back twice under one `userid` key,
  and whichever row won was fed back into the module grade by `flexbook_update_grades()` — on
  PostgreSQL the outcome's row, whose raw grade is null, which wiped the learner's grade on regrade.
  Upstream's fix, taken as is.
- A regression test pins all four paths, each after proving the sibling grade item exists and the
  learner is graded on it; against the previous tree it failed at every one of them.

### Declined from upstream

- `requires`/`supported` stay at `2024100700` / `[405, 502]`, as in 1.3.0.
- The dependency floor on `mod_interactivevideo` stays at `2026090300`. Upstream raised it to
  `2026091000` (their 2.0.1, the sibling's copy of this fix), but this plugin overrides
  `save_progress()` and `override_completion_xp()` and never calls `grade_sync`, so it inherits no
  grade lookup the sibling's fix changes.

## [1.3.1] - 2026-09-05

### Fixed

- A deactivated content type no longer blocks completion. `view.php` serves learners
  `get_usable_activitytypes()`, so an interaction of a deactivated type never renders, but the
  completion rule still counted it — so the activity was uncompletable whenever the required
  percentage exceeded the share of interactions still usable, which at the common threshold of 100%
  meant a single deactivated page. The denominator is now the reachable subset.

  The numerator is deliberately left whole. Filtering both sets is the obvious reading and would
  withdraw the learner's own completed work: someone who had finished on the strength of content
  that is later deactivated would lose a completion core had already awarded. As written the change
  cannot lower anyone's percentage. With every type deactivated it falls back to the full set rather
  than dividing by zero, leaving today's behaviour.

  `util::get_completion_inputs()` gains a `reachable` key alongside `items`. `items` stays whole
  because it also feeds the XP total and the save-path validation — narrowing it would shrink a
  learner's stored XP the moment a licence lapsed.

## [1.3.0] - 2026-09-05

Merges upstream `sokunthearithmakara/moodle-mod_flexbook` up to `d90cc48` (their 1.3).

### Added

- Content-type activation is enforced. An unactivated paid content type is dropped from the learner
  view and from `embed.php`, kept but locked in the editor, and refused by every path that writes a
  `flexbook_items` row: `create_instance`, `copy_item`, `quick_edit`, `import_items` and
  `import_pack_from_draft`. `util` gains `enabled_types_config()`, `get_all_activitytypes_unfiltered()`
  and a shared `build_activitytypes()` so this module resolves its own enabled list rather than
  inheriting Interactive Video's.
- Install and upgrade print a warning naming enabled content types that still need activating.
- A PHPUnit case covering the fragment callback's refusal of a deactivated content type, with a
  control so it cannot pass while the enforcement is absent.

### Changed

- Scale is removed from the grading form; only None and Point remain. A negative stored grade (how a
  scale was recorded) normalises to zero on upgrade and is clamped in the form's defaults, including
  the course-level defaults helper that writes the field after `data_preprocessing()` has run.

### Fixed

- The grade normalisation is re-gated at `2026090500`. Upstream's step is guarded at `2026090201`,
  which every release of this fork already sits above, so it would never have run here. The
  statement is idempotent, so a site that came through upstream is unaffected.
- `import_items()` reads its fallback source context before the new usability filter, so which
  content types a site has activated can no longer decide which context the surviving interactions
  copy their files from. Both import paths now map a skipped interaction's id to `0` when remapping
  `@@ANNOID#` references — an unmapped placeholder previously kept a *source* activity's row id,
  which in the destination addresses an unrelated interaction.
- The editor withdraws Edit and Clone for an inactive content type from the more-actions menu, which
  is cloned per click; upstream disabled a selector that matches nothing at render time.
- The inactive-type icon colour reads `--bs-warning` before `--warning`, so it follows the site's own
  warning colour on 5.x as well as 4.5.

### Declined from upstream

- `copy_item()` keeps its `: mixed` return type. PHP allows a child to add a return type where the
  parent declares none but not to omit one where the parent declares `mixed`, and both parent shapes
  ship under dependency version `2026090302`, so `: mixed` is the only spelling valid against both.
- `requires`/`supported` stay at `2024100700` / `[405, 502]`. Upstream's `[400, 502]` is unreachable
  while the dependency itself declares `[405, 502]`.
- `.github/workflows/gha.yml` stays deleted; this fork uses the moodle-an-hochschulen reusable
  workflow in `ci.yml`.
- `phpunit.xml` is not shipped. It is generated by `admin/tool/phpunit/cli/init.php`, and
  moodle-plugin-ci drives every leg from a committed one — including 4.5, which cannot read a 5.x
  config. It is now gitignored and export-ignored.
- Upstream's `tests/fragment_allowlist_test.php` is not shipped: it posts `id => 1` against this
  fork's `MUST_EXIST` lookup, so all four cases fail here. Its one idea not already covered was
  ported into `tests/fragment_getcontent_test.php`.
- `custom_completion` keeps its direct `flexbook_items` query. Upstream routes it through
  `util::get_items()`, which reads the `fb_items` MUC cache and so bypasses the primary-database pin
  this fork added, and which also calls `$PAGE->set_context()` inside completion derivation.

## [1.2.3] - 2026-08-15

### Security

- **The poster image is now treated as the URL it is, at all three places it is rendered.** It was
  interpolated with a triple stash into two CSS contexts — the start screen's `background` and the
  chapter panel's `background-image` — and into the start screen's `data-poster` attribute. The
  three sinks now escape, and `view.php` normalises the value once with `PARAM_URL` before any of
  them sees it. Both halves are needed and neither is sufficient: a `style` attribute is a CSS
  context, where the HTML parser decodes the entity before the CSS parser reads the value, so the
  server-side `PARAM_URL` is what actually closes those two; escaping is what holds the plain data
  attribute.

  This mirrors the fix already made in `mod_interactivevideo`, which this plugin is a fork of. Note
  the sinks differ: that plugin has two and stores the value through a free-text form field, while
  this one has three and builds the value itself in `flexbook_get_coursemodule_info()`, so porting
  the fix file for file would have left the chapter panel open.

  **No exploitable path was found in this plugin at the time of the fix**, and the change is
  defence in depth rather than a repair. Here the value is only ever a `pluginfile` URL built from
  a file in the `posterimage` area, and two independent layers already prevented a quote reaching
  an attribute: `PARAM_FILE` strips `' " & < > / \ : |` from a stored filename, and
  `moodle_url::out()` percent-encodes what survives. The guard is what keeps that true if the value
  ever gains another writer — which is exactly how the sibling's field came to be attacker-supplied.

  Measured before shipping, because the plausible regression was blanking working posters: a
  `PARAM_URL` that rejected a legitimate value would be a louder failure than the one being fixed.
  It returns every real poster URL byte-identical, spaces and non-ASCII filenames included, with
  `slasharguments` both on and off, and returns empty for a CSS `url()` breakout, a quote-carrying
  value and a `javascript:` scheme.

- **The Moodle app embed now authenticates with a purpose-minted, one-time key.** The iframe URL
  used to carry a web service token. It now carries a `user_private_key` that expires in 60 seconds,
  is bound to the requesting address and to that one course module, and is deleted the moment it is
  redeemed; redemption follows the sequence core uses in `admin/tool/mobile/autologin.php`, so the
  account is checked for being suspended, deleted or unconfirmed. A key arriving on a request that
  already has a session is spent rather than left usable.

  `mobile_module_view()` also authorises the course module it is asked for. `tool_mobile` passes
  that id straight from the request and makes the callback responsible for checking it; this one
  now resolves the course module and requires `mod/flexbook:view` on it.

  Supporting changes: `view.php` no longer copies the credential into the player's JavaScript
  config, it settles its own page URL before `require_login()`, and the iframe request sends
  `Referrer-Policy: strict-origin`, which Moodle does not set by default.

  **Three behaviour changes, all deliberate:**
  - **Site administrators cannot use the app embed.** Core's own auto-login refuses them for the
    same reason: the session this opens is for the whole site, not for one activity. Testers are
    usually administrators, so this is the first thing you will hit.
  - **Sites not served over HTTPS lose the embed**, because a credential in a query string is
    readable by anything on the path.
  - **Turning off web services or the mobile service now disables the embed.** It used to keep
    working regardless.

  **A key the server will not redeem no longer produces an error page.** The app caches the HTML a
  key was minted into and reloads it, so a second visit presents a key the first visit already
  spent — which is the key working as intended, not a fault. That used to answer the learner with
  an "Invalid key" exception; it now falls through to `require_login()`, which renders the page for
  a web view holding a session and shows the login page for one without. Found by driving the real
  Moodle App, not by reading the code.

  **Operators upgrading from an earlier version should rotate mobile tokens.** The change is
  prospective. Purging the mobile service's rows from `{external_tokens}` is what retires
  credentials issued before it; that forces users to sign in to the app again.

- **A guest session no longer stands between a learner and their own.** An embedded request now
  reads the shared visitor account the way core's auto-login does — `admin/tool/mobile/autologin.php`
  takes its already-logged-in branch on `isloggedin() and !isguestuser()` — so a web view that has
  picked up a guest cookie still trades its key for the learner's real session, rather than leaving
  them reading an activity they are enrolled in as a visitor while their key goes neither redeemed
  nor spent. This is reachable on a site with default settings.

  Two supporting changes, both to guards this release introduced:
  - **A link into the player keeps its display options across the login redirect.** `view.php`
    settles its own page URL before `require_login()` so that an embed key can never reach
    `$SESSION->wantsurl`, and `qualified_me()` answers from `$PAGE->url` as soon as one is set — so
    doing it for every request also truncated the return URL of every logged-out visitor, and a link
    shared to one page of a book came back pointing at its start. That guard is now scoped to the
    embedded request, which is the only one that can carry a credential.
  - **`Referrer-Policy` on the embedded request is raised from an allowlist.** Only three of the nine
    values `admin/settings/security.php` offers withhold the path from a same-origin subresource,
    which every asset on this page is, so a site configured with one of the other six kept a guard
    that looked configured. An administrator's choice still stands on every other page.

  The logic an embedded request runs before `require_login()` now lives in
  `\mod_flexbook\output\mobile::handle_embed_request()`, where unit tests can reach the branches a
  browser cannot: a key presented alongside somebody else's session, and one presented under guest.

### Added

- **A Brazilian Portuguese language pack.** `lang/pt_br` carries all 247 keys of `lang/en`, in the
  same order, and is kept in lockstep with it. Terminology follows the official Moodle pt_br pack
  rather than a literal reading, so the words match the rest of the site a teacher is looking at.
- **A data generator, and the first tests that open the pages.** `tests/generator/lib.php` creates
  activities through `add_moduleinfo()`, so `flexbook_add_instance()` and the grade item it builds
  are exercised for the first time; interactions are created from a single activity id, with the
  course module and instance columns derived rather than accepted. Six Behat scenarios open
  `view.php`, `report.php`, `index.php`, `embed.php` and `manage.php`, each asserting an element only
  its own route renders. Nothing had rendered any of those pages before.

### Changed

- **`duplicate` returns a declared structure instead of a JSON string.** It answers with an
  interaction, and `execute_returns()` described that as one `PARAM_RAW` scalar — so the allowlist
  `clean_returnvalue()` applies had two entries and inspected nothing inside. It now declares a real
  `external_single_structure` covering every column of `{flexbook_items}` plus `formattedtitle`.
  **Breaking for any client of this function:** `result.data` is an object now, not a string to
  parse. The two consumers in this plugin were updated; a third-party caller doing
  `JSON.parse(result.data)` must stop.

  `quick_edit` returns the same interaction and could share the declaration, but it is deliberately
  left as a JSON string for now: `local_ivform` parses it, and handing that plugin an object throws
  there rather than degrading. The two convert together. The other 19 functions are unchanged; they
  fall into trivial scalars, rows with a fixed schema, and `get_report_data`, whose payload includes
  the site's configured identity fields and custom profile fields and so cannot be expressed as a
  fixed allowlist at all.

### Fixed

- **The completion derivation now reads from the primary database.** Core re-derives activity
  completion on save, on view, on grade change and on bulk recalculation, and the statements those
  re-derivations run against `flexbook_completion` and `flexbook_items` are this plugin's own, in
  `custom_completion::get_state()`. On a site with `$CFG->dboptions['readonly']` configured, a read
  replica could answer with a copy predating the learner's last save, and core would record the
  activity as incomplete for a learner who had just finished it. The whole derivation — content
  type dispatch included, since `fbcompletion` classes read the tables directly — now runs through
  `read_from_primary()`, inherited from `mod_interactivevideo`: Moodle 5.2 pins the tables through
  the driver (re-armed before each decisive read, because a pin lasts only the configured replica
  latency), earlier branches wrap the derivation in a transaction. Ports the sibling plugin's fix
  of 2026-08-16; the dependency floor rises to the `mod_interactivevideo` release that ships the
  helpers.

- **Refusing an unused completion rule now raises the intended exception.** The `throw new
  moodle_exception(...)` in `custom_completion` was unqualified in a namespaced file with no use
  statement, so it resolved to `mod_flexbook\completion\moodle_exception` and reaching it was a
  class-not-found PHP Error instead of the message it meant to carry.

- **On a site older than the content-type setting, no interaction could resolve a handler.**
  `mod_flexbook/enablecontenttypes` was read and split by seven callers, and only the settings page
  fell back to the installed list when it was unset — so an unset setting meant "every type" on that
  page and "no types at all" everywhere else, and `embed.php` answered `invalidinteractiontype` for
  every interaction. A fresh install is unaffected, because `admin_apply_default_settings()` writes
  the value; a site upgraded from before the setting existed is not. There is now one reader,
  `installed_contenttypes::get_enabled()`, and it falls back. Note this settles an empty setting as
  meaning "all installed types", which is what the settings page already showed.

### Removed

- **A web service that pointed at nothing.** `mod_flexbook_get_draft_itemid` was registered against
  a `get_draft_itemid()` method that has never existed on `mod_flexbook\external\actions`, and
  nothing in the plugin ever called it. Registered functions are advertised to every client that
  reads the site's service list, so the entry promised a call that could only ever fail. It is gone;
  the upgrade that ships with this version deregisters it.

## [1.2.2] - 2026-08-14

### Security

- **Quick edit could name any column.** The inline editor's field name was passed straight to a
  column-name position in the update statement, which the database layer interpolates rather than
  binds. It is now an allowlist of the columns the editor actually edits, and the web service
  parameter is `PARAM_ALPHANUMEXT`.
- **The interaction editor form authorised one activity and wrote to another.** `id`, `contextid`
  and `annotationid` are hidden fields the client submits; the capability was checked against the
  submitted context while the update wrote the submitted id, with nothing tying them together — so
  holding `mod/flexbook:addinstance` in a single course was enough to rewrite any interaction on the
  site, including its content and XP. The form now resolves its context from the interaction being
  edited (or, when creating, from the destination instance), and forces the columns that say which
  activity an interaction belongs to from that course module.
- **Authorisation is evaluated against the record being touched.** Every web service accepted a
  context id from the caller, checked its capability there, and then acted on an item, completion
  row or instance id that was never tied to that context — so the capability held in one course
  reached every course. Each function now resolves the course module from the object it is about
  (`resolve_item_context()`, `resolve_cm_context()`, `resolve_instance_context()`,
  `resolve_completion_context()`) and checks there. Writes naming a user id also check
  `require_user_access()`, which `save_progress` and `save_log` never did.
- **The `getcontent` fragment instantiated a class named by the caller.** It read a handler class
  out of the posted `prop` blob — a decoration the editor's JavaScript attaches — with no capability
  check at all. It now reads only the interaction id, loads the row, authorises against that
  activity, takes the handler from the row's own type, and rebuilds the handler arguments from the
  row.

### Fixed

- **A contended first page load lost the reading position for that session.** When the learner's
  progress row could not be created because their completion lock was held, the page was answered
  with a record carrying no id, and nothing afterwards recovered one — so every beacon posted
  `completionid: 0` and the reading position, the timespent map and the reached-the-end marker were
  all dropped until the next reload. The first save now adopts the id the server settled.
- **Pasting interactions could pull them out of an activity the caller cannot edit.** The importer
  copies each source interaction's file areas out of the context its record names, and the record
  came from the request — so naming another activity's context brought that activity's files along,
  and every other column was inserted as the caller wrote it. Only the ids are taken from the
  payload now; the rows are re-read, the source context is resolved from each row's own
  `annotationid`, and `mod/flexbook:edit` is required there.
- **Clearing one interaction left the XP and the grade behind.** The row kept the cleared
  interaction's value and the gradebook kept the grade derived from it until the learner happened to
  save again.
- **Clearing one interaction reached other courses.** The caller was authorised against a completion
  record and then supplied a user id and an interaction id beside it, neither of which was checked
  against anything; the log deletion keyed on `(userid, annotationid)` alone, which spans every
  Flexbook on the site. Both are now read off the record, and the deletion is scoped to its activity.
- **Reading logs was unscoped when no interaction was named.** The activity entered the query only
  alongside a type filter, so `get_logs` with neither returned the named users' rows across every
  Flexbook — from a capability held in one course.
- **Guests could write to the log table.** `save_log()` skipped only the completion row for a guest
  and inserted the log row regardless, so on a guest-access course it was an unauthenticated write
  into the unbounded `text*` columns — and because every visitor shares one guest account, the
  `replaceexisting` flag handed each of them whatever the last one wrote. Nothing is persisted for a
  guest now; progress for guests already lived in the session cache.
- **Course reset removed nothing.** The predicate matched `flexbook_completion.cmid` and
  `flexbook_log.cmid` — both course module ids — against `{flexbook}.id`, an instance id. Reset
  reported success and left every learner's progress in place, while the file and grade blocks in
  the same function ran, so it destroyed the attachments and the grades and kept the rows pointing
  at them. Where an instance id happened to equal another activity's course module id it deleted
  that activity's learners instead.
- **Backup and restore never carried learner progress.** The backup filtered both tables on
  `backup::VAR_ACTIVITYID` (the instance id) where the column holds a course module id, so no
  backup, course copy or archive ever contained a completion or log row; the restore wrote the same
  column back from the new instance id, so even a correct backup would have landed under a key no
  reader looks up. `flexbook_completion.courseid`, a declared foreign key, was left holding the
  source site's course id.
- **The privacy export returned no log rows.** Its join went through the instance id, so a subject
  access request answered with the learner's completion record and none of their answers.
- **Privacy erasure left the learner's files on disk.** Every log file area is stored under its log
  row's id, so deleting the rows first made the files unreachable forever. They are now removed
  before the rows, from all three erasure paths.
- **Concurrent writes to a learner's progress no longer lose data.** `save_progress()`,
  `save_log()`, `delete_completion_data()`, `override_completion_xp()`, the progress deletions and
  the privacy erasures all hold a per-(course module, user) lock, and the locked writers write only
  the columns they computed so they cannot reinstate the reading position or the reached-the-end
  marker that `save_interaction_data()` writes without the lock.
- **Duplicate completion rows.** The first read of a learner's progress inserted its row without
  serialising, so two first-time requests could mint two rows; the create is now under the lock, and
  a contended read serves an unsaved record rather than inserting one.
- **Stored XP, percentage and grade are computed server-side.** They were taken from the request,
  along with the grade item and course; the interaction being toggled is now checked to be a
  gradable interaction of the activity being written to, its XP is clamped to what it is configured
  to be worth, and the completed list is merged per item instead of being replaced by the client's
  snapshot.
- **Interaction cache key.** `view.php` looked the interaction list up by the flexbook instance id
  while every other reader uses the course module id, so one activity could be served another's
  interactions. An empty interaction list is also cached now, instead of re-querying on every load.
- **Instance deletion used the instance id for course-module-keyed rows.** Deleting a Flexbook left
  its own completion and log rows behind and could delete those of an unrelated activity whose
  course module id happened to equal the instance id.
- **Progress data for guests and preview mode** is returned in the same shape as for a learner, so
  `view.php` no longer destructures an associative array into nulls.
- **ESLint warnings** in `interactions.js`, `type/base.js`, `utils.js` and `view.js`, which had been
  failing the `grunt` CI gate on every branch.

### Added

- **Events for the destructive and mark-affecting actions.** None of the 21 web service functions
  fired one, so after a teacher cleared a learner's progress there was no record of what had been
  removed or by whom. Five events now cover it: `interaction_created`, `interaction_deleted`,
  `interaction_updated`, `progress_deleted` and `xp_overridden`. Each carries what the row can no
  longer say — the type of a deleted interaction, the learner a deleted progress record belonged to,
  the XP value an override replaced. Course-level interaction defaults are deliberately not covered:
  recoverable configuration, not learner data.

### Changed

- **Supported Moodle versions are now 4.5 (LTS) to 5.2**, down from a declared floor of 4.0. The old
  floor was not achievable: `mod_flexbook\util::copy_item()` must repeat the `mixed` return type its
  parent `interactivevideo_util::copy_item()` declares, and on PHP 7.4 — which Moodle 4.0 and 4.1
  both permit — `mixed` is not a reserved type, so it resolves to a class named `mod_flexbook\mixed`
  and PHP fatals while comparing the two signatures. Every class in the plugin is unreachable on
  such a site. Measured with `moodle-plugin-ci` on `MOODLE_401_STABLE` with PHP 7.4.
- **CI now runs the shared moodle-an-hochschulen workflow**, one job per supported branch (4.5, 5.0,
  5.1, 5.2), with `mod_interactivevideo` cross-installed on every leg. The workflow it replaces
  never ran the development-leftover checker and never passed `--max-warnings 0` to `grunt`, so both
  gates were reporting green without having run.
- **Release automation.** Tagging `v*` now builds and publishes the plugin, and `.gitattributes`
  keeps `.github/`, `docs/` and the lint configuration out of the install zip.

### Removed

- **Fabric.js.** The vendored copy under `amd/src` was never loaded: nothing required
  `mod_flexbook/fabric`, and the only mention of it in the plugin was a CSS class name used as a
  defensive swipe-exclusion selector. It also declared version 7.3.1 while shipping 5.3.0. Removing
  it takes about 930 KB out of the release zip and clears the last `grunt` warning, since any file
  declared in `thirdpartylibs.xml` and living under `amd/src` is added to `.eslintignore` and then
  linted anyway. Sites with their own code loading `mod_flexbook/fabric` should bundle Fabric.js
  themselves.

## [1.2] - 2026-08-02

Requires **Interactive Video 1.9.3** or later.

### Added
- **Pro content type activation:** Establish a shared helper to activate/deactivate paid content types. You can use the paid plugins without activation until Interactive video 2.0 (September 2026).

### Improved
- **Content type manager:** A single modal to enable/disable installed content types and explore available content types.

## [1.1] - 2026-06-24

Requires **Interactive Video 1.9** or later.

### Added

- **Report — completion detail modal:** When you open a learner’s completion cell, the modal includes profile link (photo/name → Moodle profile in a new tab), **Previous / Next** buttons, and a position counter. Navigation follows the learners currently visible in the filtered/sorted report.
- **Report — XP override:** Teachers with report edit permission can change earned XP from that navigation bar. Overridden scores are **highlighted in the report table**; the learner’s **row total XP** and **gradebook grade** update automatically.
- **Manage Flexbook — Interaction defaults:** Course-level page (course navigation) lists saved per-interaction-type defaults and lets you delete individual defaults.
- **Editor — save course defaults:** Bulk toolbar action **Set as defaults for this course** saves the selected interaction’s settings as the default for that type in the course.
- **Editor — defaults on create:** Drag-and-drop and new interaction forms apply **course-saved defaults** (XP, completion, display options, etc.) when available.
- **Global interactions:** Interaction types configured as global (singleton) stay pinned at the top in the editor, are excluded from the learner navigation sequence and interaction counter, and are handled separately during playback.
- **Editor — import packs:** Drop a `.fbz` pack file onto the editor to import interactions.
- **Video segments:** On the segment replay screen, learners get a **Next** button (as well as Replay) to continue to the next interaction.

### Fixed

- **Chapters:** Global interactions are excluded when listing interactions inside a chapter, so chapter boundaries and progress counts stay correct.
- **Content bank drag-and-drop:** New items respect course defaults for completion settings instead of always forcing completion on.
- **Backup & restore:** Placeholder text in interaction items is decoded after restore (e.g. model viewer “go to interaction” links), so internal navigation works again.

### Improved

- **Report page** uses the shared completion-detail review flow (profile, pager, and XP editing in one modal).
- **Editor drag-and-drop uploads** support larger files with progress feedback, clearer error messages, and a type picker when the file type is ambiguous.

## 1.0.2 - 2026-06-16

### Added

- Embed preview from edit mode: Ctrl+click navigation targets open the interaction in player mode via `embed.php` inside the standard modal shell.
- `state.saveInteractionData({ force: true })` for immediate persistence when needed.

### Changed

- Removed control-bar interaction dot indicators; prev/next navigation and the chapter panel are the primary navigation affordances.
- Interaction counter excludes chapters and respects per-type visibility rules; hides when there is nothing to count.
- Control bar uses a balanced three-column layout with centered prev/next buttons.
- Updated clickability and visibility language strings to refer to the chapter panel instead of the control bar.
- Dropped the `interactionbar` appearance option from activity settings and site defaults.

### Fixed

- `formatContent` runs template JavaScript returned with the format-text fragment.
- Navigation timing: defer incomplete-interaction redirects until the current transition finishes; animate out before updating the counter.
- End-screen interaction counter shows the final position.
- Embed preview iframe sizing and embed-mode player height.
- RTL play-button centering and distraction-free chapter-panel layout in default mode.

## 1.0.1 - 2026-06-10

### Fixed

- Interaction item files were saved to `text1`/`text2`/`text3` file areas instead of `itext1`/`itext2`/`itext3`. Item embedded files belong in `itext*` (backup, copy, and delete already used those areas); `text*` file areas are reserved for learner log payloads. Updated compatible interaction plugins: `local_fbboard`, `local_ivggb`, `local_ivh5pupload`, `local_ivquiz`, and `local_ivvrtour`. Re-upload item files that were saved under the old areas if needed.

## 1.0 - 2026-06-08

First stable release.

### Added

- Instructions sidebar with editor-configurable content per interaction.
- Header actions kebab menu (share, fullscreen, chapter toggle, and related actions).
- Embed mode for displaying individual interactions (`embed.php`).
- Khmer language pack.

### Fixed

- Navigation regression when chapter interactions trigger recursive annotation navigation.
- Mustache validation for instructions toggle `aria-controls` (set dynamically in AMD).
- ESLint and Stylelint issues in AMD modules and `styles.css`.

moodle-mod_flexbook
====================

[![ci](https://github.com/uaiblaine/moodle-mod_flexbook/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/uaiblaine/moodle-mod_flexbook/actions/workflows/ci.yml?query=branch%3Amaster)

Built with similar concepts and architecture as the Interactive Video plugin, Flexbook lets you create interactive content such as quizzes, games, and learning activities. It is a flexible and powerful tool that can be used to create engaging and interactive learning experiences for your students.

## Requirements ##

- **Moodle 5.3.1 or later, on the 5.3 branch.** Declared in `version.php` as
  `$plugin->requires = 2026100501` and `$plugin->supported = [503, 503]`, the same range as
  mod_interactivevideo, on which Flexbook depends. Earlier releases of this fork supported 4.5 to 5.3.
- **PHP 8.2 or later**, the minimum for Moodle 5.3.
- **[mod_interactivevideo](https://github.com/uaiblaine/moodle-mod_interactivevideo) 2026112004 or
  later** (`$plugin->dependencies` in `version.php`), as a hard dependency — Flexbook's classes
  extend its `interactivevideo_util`, its report pages and exports are built on its shared report
  classes, its content types are Interactive Video's `ivplugin_*` subplugins, and the content-type
  activation enforcement calls into its `contenttype_activation` and `activation_notice`. Moodle
  will refuse to install Flexbook until Interactive Video is present.

This repository is a fork of
[sokunthearithmakara/moodle-mod_flexbook](https://github.com/sokunthearithmakara/moodle-mod_flexbook).

## Main Features: ##
- Distract-Free Mode: Display video/audio in a mode that maximizes focus.
- Completion Tracking: Track completion based on content type: manual, view, or automatic.
- Activity Completion: Set activity completion based on the percentage of interactions completed and/or when the user reaches the end of the content.
- Experience Points: Award participants experience points after each content/interaction completion.
- Detailed Reports: Access completion reports with details for each interaction.
- Mobile Support: Compatible with mobile apps both on Android and iOS.
- Modular Design: Administrators can add, remove, enable, or disable content types as plugins/subplugins. Developers can extend Flexbook through custom plugins.

## Out-of-the-box interaction/content types: ##
- Chapter: Break the book into chapters.
- Content bank item: Add content from the course's content bank.
- External content: Embed an external content using OEmbed library.
- Rich text: Text content using the text editor.

## Optional content types: ##
https://buymeacoffee.com/tsmakara

Some optional content types are sold by the upstream author; see "External services and paid
content types" below for what they need and what the plugin sends.

## Installing via uploaded ZIP file ##

1. Log in to your Moodle site as an admin and go to _Site administration >
   Plugins > Install plugins_.
2. Upload the ZIP file with the plugin code. You should only be prompted to add
   extra details if your plugin type is not automatically detected.
3. Check the plugin validation report and finish the installation.

## Installing manually ##

The plugin can be also installed by putting the contents of this directory to

    {your/moodle/dirroot}/mod/flexbook

Afterwards, log in to your Moodle site as an admin and go to _Site administration >
Notifications_ to complete the installation.

Alternatively, you can run

    $ php admin/cli/upgrade.php

to complete the installation from the command line.

## Capabilities ##

| Capability | Context | Given by default to | What it allows |
|---|---|---|---|
| `mod/flexbook:addinstance` | Course | Manager, editing teacher | Add a Flexbook to a course |
| `mod/flexbook:view` | Activity | Guest, student, teacher, editing teacher, manager | Open a Flexbook |
| `mod/flexbook:edit` | Activity | Manager, editing teacher | Add, edit, reorder and delete its interactions |
| `mod/flexbook:viewreport` | Activity | Manager, editing teacher | Open the report of learners' progress and answers |
| `mod/flexbook:editreport` | Activity | Manager, editing teacher | Delete learners' progress from the report and override their XP |
| `mod/flexbook:manage` | Course | Manager, editing teacher | Open the course's "Manage Flexbook" page and its course-level defaults |

## Settings ##

Under _Site administration > Plugins > Activity modules > Flexbook_, all stored in the plugin's
own configuration (`mod_flexbook/<name>`):

- `enablecontenttypes` — which installed content types teachers may use. Unset means every
  installed type.
- `enablecoursesettings` — whether teachers may keep course-level defaults (the
  `flexbook_settings` and `flexbook_defaults` tables).
- `defaulttheme`, `allowcustomtheme` — the theme a Flexbook is shown in, and whether a teacher
  may choose another.
- `defaultappearance`, `defaultaspectratio` — the appearance options a new Flexbook starts with.
- `defaultbehavior` — the behaviour options a new Flexbook starts with, among them whether
  learners may delete their own progress.
- `reportfields` — the user fields the report and its export may show as columns. A cap, not a grant:
  a field reaches a viewer only when core would show it to them elsewhere. See "Data stored".
- `reconcilemaxwindows` (_Progress merge: windows per run_, 500 by default, from 1 to 10000) — how
  many windows of 1000 rows one nightly run of the progress merge task reads before it stops and
  leaves the rest to the next night; it also stops after 15 minutes.

The report's population limit and the outcome settings are read from mod_interactivevideo's own
settings.

## Data stored ##

Flexbook keeps its data in seven tables of its own, in Moodle's file storage, in the gradebook and
in Moodle's caches. Apart from the progress merge's retry list, nothing expires on its own: everything
below stays until one of the removals named for it happens.

| Table | What it keeps | Removed by |
|---|---|---|
| `flexbook` | One row per activity: name, description, end screen text, completion threshold, grade, display options | Deleting the activity |
| `flexbook_items` | The interactions of each activity and their settings and content (no user data) | Deleting the interaction or the activity |
| `flexbook_completion` | One row per learner per activity: when they started, finished and last viewed it, the interactions they completed, their XP, their completion percentage and their reading position | Deleting the activity; a course reset with user data; a teacher deleting the learner's progress from the report (`mod/flexbook:editreport`); the learner deleting their own progress when the activity allows it; a privacy deletion request |
| `flexbook_log` | One row per learner per interaction: what they answered or recorded (numbers, short texts and long texts the content type defines), with the files they attached | The same removals as `flexbook_completion`, row by row |
| `flexbook_settings` | Per-course defaults for new activities (no user data) | Saving the defaults again replaces them; uninstalling the plugin. Deleting the course leaves its row behind |
| `flexbook_defaults` | Per-course defaults for new interactions, by content type (no user data) | Resetting a content type's defaults; uninstalling the plugin. Deleting the course leaves its rows behind |
| `flexbook_reconcile` | The working state of the nightly _Merge duplicate Flexbook progress records_ task: where a run that stopped part-way resumes (`cursor`), when the last run and the last full weekly sweep began (`lastrun`, `lastfull`), and one row per learner whose merge failed (`retry:<course module>:<user>`: the activity, the user, the attempts so far and whether only the grade and completion update is left). At most 500 learners | A retry entry when the merge succeeds or after five nightly runs that failed; a privacy deletion for the learner or the activity. The rest stays while the plugin is installed |

- **Files** (component `mod_flexbook`, in the activity's context): `intro`, `endscreentext` and
  `posterimage` of the activity; `content`, `itext1`-`itext3`, `asset` and `public` of each
  interaction; and, for each learner's answer, `attachments` and `text1`-`text3` (uploads, images
  in typed answers, recordings). The course-level end screen default keeps its images in the
  course context under `endscreentext`. Learners' files are removed with the `flexbook_log` row
  that owns them.
- **Gradebook**: the activity grade, computed from the learner's XP, and the outcome ratings
  computed from interaction scores, written through `grade_update()`. Core's gradebook keeps and
  removes them.
- **Caches**: `fb_settings` and `fb_items` (application caches of course defaults and
  interactions) and `fb_progress` (a session cache holding the progress of guests and of preview
  mode, which is never written to the database).
- **Logs**: the events the activity raises (viewed, interaction created, updated or deleted,
  progress deleted, XP overridden) go to the site's standard log.
- **Report columns**: the report shows a learner's name and picture, and those fields chosen in
  `reportfields` that core shows the viewer: username, ID number, email, phones, department,
  institution and address when they are listed in `showuseridentity` and the viewer holds
  `moodle/site:viewuseridentity`; city and country unless `hiddenuserfields` hides them from a viewer
  without `moodle/course:viewhiddenuserfields`; a custom profile field by its own visibility. The
  email address is shown only as such an identity field. It is open to `mod/flexbook:viewreport` only.
- A scheduled task, `\mod_flexbook\task\reconcile_completion` (nightly), merges duplicate
  `flexbook_completion` rows of one learner into one; it deletes nothing else. An interaction a teacher
  or the learner cleared stays cleared through the merge unless the other row completed it again after
  the clear. A run reads at most `reconcilemaxwindows` windows of 1000 rows or 15 minutes, and keeps
  its place in `flexbook_reconcile` (`cli/reconcile_completion.php` runs it by hand, with
  `--max-windows` for a cap of its own).

**Privacy API.** The provider declares `flexbook_completion`, `flexbook_log`, `flexbook_reconcile`
and the link to the gradebook. A data export carries, per activity, the learner's completion row, every
log row with its files (each answer in its own folder, its links rewritten to the exported files) and the
activity's own data. The progress merge's retry list is not exported: an entry says only that the
learner's completion rows, exported with the rest, await a merge. A deletion request removes the
learner's completion and log rows and their files, under the learner's own completion lock so a save in
flight cannot write them back, and the learner's entries on the retry list. Deleting a whole activity
context removes every learner's rows the same way.

The files authors upload (an interaction's `content`, `itext1`-`itext3`, `asset` and `public`
areas, and the activity's `intro`, `endscreentext` and `posterimage`, including the images content
types such as Editor.js blocks or rich text store there) are course content, not the uploader's
personal data, and the provider neither exports them as the author's nor deletes them on an
author's request. This follows Moodle core: the Page, Book, File and Folder resources keep a
teacher's files the same way and declare no personal data, and the Lesson activity exports its
page files only beside a learner's attempt. A file record names its uploader, but erasing a
teacher must not take the page away from every learner who reads it. Those files are removed
with the interaction or the activity.

## External services and paid content types ##

Flexbook itself is free and calls no external service. Through mod_interactivevideo, which owns
the code below, a site with Flexbook installed reaches two services of the upstream author:

- **The content type catalog.** When an administrator opens _Manage_ next to the content types
  setting, mod_interactivevideo fetches the public catalog of content types from
  `raw.githubusercontent.com` (the upstream repository's `plugins.json`). Nothing about the site
  is sent beyond the request itself. Without internet access the dialog falls back to the catalog
  bundled with mod_interactivevideo.
- **The licence server for paid content types.** Some optional content types (`local_iv*`
  plugins) are sold separately by the upstream author (the shop link in the "add content type"
  dialog and the link above). Activating one sends the site URL, the content type's component
  name, the purchase email address, a timestamp and a signature to
  `https://license.tmakara.com/register.php`, and a scheduled task of mod_interactivevideo
  re-confirms it. No credentials are configured in Flexbook. A paid content type that is not
  activated on a public site cannot be used: Flexbook does not show its interactions to learners,
  shows them to teachers marked inactive, and leaves them out of the completion percentage.
  Development, staging and intranet sites need no activation (see mod_interactivevideo's README).
  Flexbook and the content types that come with mod_interactivevideo work without either service.

## Translations ##

This repository is a fork. The plugins directory entry for `mod_flexbook` and its AMOS component
belong to the upstream project, so translations of the upstream strings are contributed there.
The repository keeps `lang/pt_br` (Brazilian Portuguese, complete) and `lang/km` (Khmer, from
upstream, partial) for development, but the release package ships English only: both are
`export-ignore`d in `.gitattributes`, as the plugins directory accepts only English strings in a
package. A site that wants the Portuguese strings can copy `lang/pt_br/flexbook.php` into its
language pack customisation.

## Standalone interaction embed ##

Single interactions can be embedded via `embed.php` (e.g. in a Page iframe). See [docs/embed.md](docs/embed.md) for usage, the postMessage protocol, and the **phase 2** roadmap (token auth, full parent ↔ embed communication).

## License ##

2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE.  See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with
this program.  If not, see <https://www.gnu.org/licenses/>.

This project is tested with BrowserStack
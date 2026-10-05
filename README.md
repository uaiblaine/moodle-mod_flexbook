moodle-mod_flexbook
====================

[![ci](https://github.com/uaiblaine/moodle-mod_flexbook/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/uaiblaine/moodle-mod_flexbook/actions/workflows/ci.yml?query=branch%3Amaster)

Built with similar concepts and architecture as the Interactive Video plugin, Flexbook lets you create interactive content such as quizzes, games, and learning activities. It is a flexible and powerful tool that can be used to create engaging and interactive learning experiences for your students.

## Requirements ##

- **Moodle 4.5 (LTS) to 5.3.** Declared in `version.php` as `$plugin->supported = [405, 503]`.
- **PHP 8.1 or later**, which is the minimum for Moodle 4.5 anyway. The plugin will not load at all
  on PHP 7.4: its `util` class overrides `interactivevideo_util::copy_item()` with a `mixed` return
  type, which PHP only reserves from 8.0 and otherwise reads as a class name.
- **[mod_interactivevideo](https://github.com/uaiblaine/moodle-mod_interactivevideo) 2026090300 or
  later**, as a hard dependency — Flexbook's classes extend its `interactivevideo_util` and its
  shared report helper, and the content-type activation enforcement calls into its
  `contenttype_activation` and `activation_notice`. Moodle will refuse to install Flexbook until
  Interactive Video is present.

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
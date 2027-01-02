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

/**
 * Version information for Flexbook
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component    = 'mod_flexbook';
$plugin->release      = '1.7.1+';
$plugin->version      = 2027010101;
$plugin->requires = 2026100501;   // Requires Moodle 5.3.1 or later, as mod_interactivevideo does.
$plugin->supported = [503, 503];  // Supported on Moodle 5.3 only.
$plugin->maturity = MATURITY_STABLE;
$plugin->dependencies = [
    // The fork's release that ships the nopermission string, which every refusal under that code is raised with here.
    // Before that, it was the release whose report_helper::gradable_xp() counts the share answered of what an
    // interaction is worth now, which \mod_flexbook\util::sum_completed_xp() asks, and whose chapter type leads on the way
    // the player says it is going. Before that, it was the release that ships the mod_interactivevideo/bsplugin module,
    // which every script here
    // calls instead of Bootstrap's jQuery interface, and what a page or a report that cannot be loaded says. Before that, it was
    // the fork's release that ships \mod_interactivevideo\local\learner_results, whose lock
    // \mod_flexbook\local\learner_results writes the grade, the outcomes and the completion under. Before that, it was
    // upstream 1.7.1's floor, Interactive Video 2.5.1's number. Nothing this module calls is new in 2.5.1: the
    // scope helpers 1.7.1 added (get_context_cm(), require_item_in_context(), resolve_target_userid()) are this
    // module's own, with the signatures 2.5.1 gives the parent's methods of the same names, so they still override
    // them once the fork merges 2.5.1. Every fork release numbered above it qualifies. Before that, it was the fork's
    // release that ships \mod_interactivevideo\local\public_link, which flexbook_pluginfile_resolve() asks to verify
    // a signed link to the public area. Before that, it was the fork's
    // release whose save guard takes $requirefile (save_guard::save_draft()'s last parameter): util::quick_edit()
    // passes it, and an older guard would drop the argument without a word and let a content naming an empty draft
    // empty the item's video. Before that, it was the fork's release that ships
    // is_log_owned_type() and require_client_writable_log_type(), which
    // \mod_flexbook\util inherits: save_log, upload_recording and save_progress leave the log rows of a type that
    // declares $ownslog to that type's own services. Before that, it was the fork's release that decides every report
    // user field in the activity's module context (report_field_visibility::require_module_context()), so an override
    // on the activity reaches the columns of the
    // header, the shared server-side table and the export, which are the fork's classes, as it reaches this module's
    // client-side rows. Before that, it was the release that ships report_field_visibility and the
    // email_shown(\context) rule: the client-side report rows (util::get_report_data_by_group()) and the sortable
    // columns report.php hands the page filter the report fields setting through them, so the setting caps the
    // columns instead of granting them. Before that, it was the fork's merge of Interactive Video 2.4, which ships
    // the mod_interactivevideo/sound module:
    // 1.6.1's player (view.js) and interaction editor (interactions.js) take their sound effects from its
    // effects(), including the undo sound the content types' mark-undone plays (type/base.js), in place of the
    // sounds/*.mp3 files 2.4 deleted. Nothing else 1.6.1 adds calls into 2.4: the cover's and the launch popup's
    // styles are this module's own, and the iv-modal classes and backgroundloading template it reuses are older.
    // Before that, it was the fork's merge of Interactive Video 2.3, whose stylesheet carries the rules 1.6's
    // chapter panel and player layout rely on (the chapter title's width, the embedded wrapper's radius, the dark
    // controller buttons). Before that, it was the release whose report classes take a module descriptor
    // (report_module, and the respond()/parameters()/require_window() halves of its two report services) and whose
    // tab-bound export reads its chunk service from the page: this module's server-side report is built on them.
    // Before that, it was the release that ships the server-graded item contract this one calls: the projection
    // helpers (project_items_for_viewer(), project_item_for_viewer(), get_items_for_viewer()),
    // get_contenttype_handler() and is_server_graded_type(), and the content type's learner_item() and
    // $servergraded. Before that, it was the release that ships the security fixes: resolve_report_group(), which
    // \mod_flexbook\util inherits, ivplugin_contentbank\main::can_use_content() and content_in_course_scope(), and
    // the sanitiseReportHtml() export of the report_view AMD module. Before that, it was the release that ships the
    // outcome rating (outcome_mapping, outcome_source_base and the rate_outcomes task), recording_store,
    // report_helper::mark_graded(), the report_outcomes AMD module and the player/outcomelist template, all of
    // which 1.5 calls. It also covers the earlier reasons for raising it: read_from_primary() and
    // pin_tables_to_primary(), which custom_completion inherits through \mod_flexbook\util, and
    // contenttype_activation::is_paid(), which resolve_activation_fields() calls.
    'mod_interactivevideo' => 2027010102,
];

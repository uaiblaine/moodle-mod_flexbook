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

namespace mod_flexbook\local;

use mod_interactivevideo\local\video_source_provider;

/**
 * The videos a flexbook plays to its learners, for the lookups Interactive Video's players make on its pages.
 *
 * Several of those players ask Interactive Video for the provider's data before they can draw the video, and a learner
 * is answered only for the videos the module lists here ({@see \mod_interactivevideo\local\metadata_lookup}). Without
 * this class every learner is refused, and the page stays black.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class video_sources implements video_source_provider {
    /** @var string The interaction type of a video page: Interactive Video's own content type. */
    const VIDEO_TYPE = 'interactivevideo';

    /**
     * The videos of a flexbook's video pages.
     *
     * {@see \mod_interactivevideo\main} stores the player's name in char1 and the address in content, the two values the
     * page's player is loaded with.
     *
     * @param \stdClass $cm The course module row.
     * @return array A list of ['type' => player type, 'url' => video URL].
     */
    public static function videos_for_cm(\stdClass $cm): array {
        $sources = [];
        foreach (\mod_flexbook\util::get_cached_items((int) $cm->id) as $item) {
            $item = (object) $item;
            if ($item->type === self::VIDEO_TYPE) {
                $sources[] = ['type' => (string) $item->char1, 'url' => (string) $item->content];
            }
        }
        return $sources;
    }
}

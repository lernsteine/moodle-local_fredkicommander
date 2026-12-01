<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Library functions for local_fredkicommander.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds "FredKI® Commander" to the course "More" menu for users who may use it.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context_course $context
 */
function local_fredkicommander_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context) {
    if ($course->id == SITEID || !get_config('local_fredkicommander', 'coursechat')) {
        return;
    }
    if (!has_capability('local/fredkicommander:use', $context)) {
        return;
    }
    $url = new moodle_url('/local/fredkicommander/index.php', ['contextid' => $context->id]);
    $navigation->add(
        get_string('pluginname', 'local_fredkicommander'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_fredkicommander',
        new pix_icon('i/settings', '')
    );
}

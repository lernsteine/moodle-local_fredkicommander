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

namespace local_fredkicommander;

use context;
use local_fredkicommander\tool\base;
use moodle_exception;

/**
 * List of the tools FredKI® Commander offers.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** All tool classes. */
    const TOOLS = [
        tool\search_settings::class,
        tool\get_setting::class,
        tool\set_setting::class,
        tool\toggle_plugin::class,
        tool\list_categories::class,
        tool\list_courses::class,
        tool\course_overview::class,
        tool\course_report::class,
        tool\site_report::class,
        tool\create_category::class,
        tool\create_course::class,
        tool\update_course::class,
        tool\add_section::class,
        tool\update_section::class,
        tool\add_activity::class,
        tool\manage_activity::class,
        tool\search_images::class,
        tool\add_image::class,
        tool\set_course_image::class,
        tool\set_image_size::class,
        tool\add_block::class,
        tool\find_users::class,
        tool\create_user::class,
        tool\enrol_user::class,
        tool\unenrol_user::class,
        tool\update_user::class,
        tool\role_assignment::class,
        tool\list_cohorts::class,
        tool\create_cohort::class,
        tool\cohort_member::class,
        tool\enrol_cohort::class,
        tool\update_category::class,
        tool\set_enrol_method::class,
        tool\create_group::class,
        tool\group_member::class,
        tool\set_activity_visibility::class,
        tool\rename_activity::class,
        tool\get_activity_settings::class,
        tool\update_activity_setting::class,
        tool\add_quiz_questions::class,
        tool\add_glossary_entries::class,
        tool\add_book_chapters::class,
        tool\add_forum_discussion::class,
        tool\create_event::class,
        // Transfer course contents into FredKI® with the activity "FredKI® course data".
        tool\course_data_status::class,
        tool\course_data_sync::class,
        // FredKI® chat: knowledge bases and agents in FredKI®.
        tool\fredki_overview::class,
        tool\fredki_agent_settings::class,
        tool\fredki_create_knowledge::class,
        tool\fredki_create_agent::class,
        tool\fredki_link_knowledge::class,
        tool\fredki_unlink_knowledge::class,
        tool\fredki_update_agent::class,
        tool\fredki_create_api_key::class,
        tool\fredki_api_access::class,
        tool\fredki_course_data::class,
    ];

    /**
     * Tools the current user may use in this chat.
     *
     * @param context $chat
     * @param string $area '' for Moodle, 'fredki' for the FredKI® chat
     * @return base[] name => tool
     */
    public static function available(context $chat, string $area = ''): array {
        $tools = [];
        foreach (self::TOOLS as $class) {
            /** @var base $tool */
            $tool = new $class($chat, $area);
            if (in_array($tool->chat_scope(), $tool->scopes(), true) && $tool->available()) {
                $tools[$tool->name()] = $tool;
            }
        }
        return $tools;
    }

    /**
     * One available tool.
     *
     * @param context $chat
     * @param string $name
     * @param string $area '' for Moodle, 'fredki' for the FredKI® chat
     * @return base
     */
    public static function get(context $chat, string $name, string $area = ''): base {
        $tools = self::available($chat, $area);
        if (!isset($tools[$name])) {
            throw new moodle_exception('toolnotavailable', 'local_fredkicommander', '', s($name));
        }
        return $tools[$name];
    }

    /**
     * A tool without availability check (used for reverting; the tool checks rights itself).
     *
     * @param context $chat
     * @param string $name
     * @return base
     */
    public static function instance(context $chat, string $name): base {
        foreach (self::TOOLS as $class) {
            // FredKI® tools work in the FredKI® area; all tools check the rights again when they revert.
            $tool = new $class($chat, strpos($name, 'fredki_') === 0 ? base::SCOPE_FREDKI : '');
            if ($tool->name() === $name) {
                return $tool;
            }
        }
        throw new moodle_exception('toolnotavailable', 'local_fredkicommander', '', s($name));
    }
}

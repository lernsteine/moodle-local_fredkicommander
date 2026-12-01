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

namespace local_fredkicommander\tool;

use local_fredkicommander\settings_helper;

/**
 * Read tool: search site administration settings.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_settings extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Search site administration settings. Best: the technical setting name or part of it in English, ' .
            'e.g. "forcelogin", "guestloginbutton", "theme". Words in the language of the site also work. ' .
            'Settings marked "protected" cannot be read or changed by you. ' .
            'Use it to find the exact name and plugin of a setting before reading or changing it.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return ['query' => [PARAM_TEXT, true, 'technical name or search words, e.g. "forcelogin" or "force login"']];
    }

    /**
     * Whether the tool changes something.
     * @return bool
     */
    public function is_write(): bool {
        return false;
    }

    /**
     * Where the tool is offered.
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->site_cap('moodle/site:config');
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_search_settings', 'local_fredkicommander', $args['query']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $list = [];
        foreach (settings_helper::search($args['query'], 25) as [$setting, $page]) {
            $blocked = settings_helper::is_blocked($setting);
            $item = [
                'name' => $setting->name,
                'plugin' => $setting->plugin ?: 'core',
                'title' => strip_tags((string)$setting->visiblename),
                'page' => strip_tags((string)$page->visiblename),
                'type' => preg_replace('/^admin_setting_/', '', get_class($setting)),
                'value' => $blocked ? '(protected)' : settings_helper::to_text(settings_helper::value($setting)),
                'protected' => $blocked,
            ];
            if (\core_text::strtolower($setting->name) === \core_text::strtolower(trim($args['query']))) {
                $item['exact'] = true;
            }
            // For the best hits also the allowed values, so FredKI can plan right away.
            if (!$blocked && count($list) < 5) {
                if ($setting instanceof \admin_setting_configcheckbox) {
                    $item['allowed'] = [$setting->yes => 'on', $setting->no => 'off'];
                } else if ($choices = settings_helper::choices($setting)) {
                    $item['allowed'] = $choices;
                }
            }
            $list[] = $item;
        }
        return ['result' => ['settings' => $list], 'summary' => '', 'undo' => null];
    }
}

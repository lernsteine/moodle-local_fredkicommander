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
use moodle_exception;

/**
 * Read tool: read one setting with description, default and choices.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_setting extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Read one site setting: current value, default, description and allowed choices.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'name' => [PARAM_ALPHANUMEXT, true, 'setting name, e.g. "guestloginbutton"'],
            'plugin' => [PARAM_COMPONENT, false, 'plugin of the setting, e.g. "theme_boost"; empty or "core" for core settings'],
        ];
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
        return get_string('tool_get_setting', 'local_fredkicommander', $args['name']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $setting = settings_helper::find($args['name'], $args['plugin'] ?? '');
        if (settings_helper::is_blocked($setting)) {
            throw new moodle_exception('settingprotected', 'local_fredkicommander', '', $setting->name);
        }
        $result = [
            'name' => $setting->name,
            'plugin' => $setting->plugin ?: 'core',
            'title' => strip_tags((string)$setting->visiblename),
            'description' => shorten_text(strip_tags((string)$setting->description), 400),
            'type' => preg_replace('/^admin_setting_/', '', get_class($setting)),
            'value' => settings_helper::value($setting),
            'default' => $setting->get_defaultsetting(),
        ];
        if ($choices = settings_helper::choices($setting)) {
            $result['choices'] = $choices;
        }
        return ['result' => $result, 'summary' => '', 'undo' => null];
    }
}

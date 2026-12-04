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

use context_system;
use local_fredkicommander\settings_helper;
use moodle_exception;

/**
 * Write tool: change one site setting through the admin tree.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_setting extends base {
    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Change one site setting. For checkboxes use 1 or 0, for multi selections a comma separated list of keys. ' .
            'Read the setting with get_setting first if you are not sure about name, plugin or allowed values.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'name' => [PARAM_ALPHANUMEXT, true, 'setting name'],
            'plugin' => [PARAM_COMPONENT, false, 'plugin of the setting; empty or "core" for core settings'],
            'value' => [PARAM_RAW, true, 'new value'],
        ];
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
     * Finds the setting and checks protection.
     *
     * @param array $args
     * @return \admin_setting
     */
    protected function setting(array $args): \admin_setting {
        require_capability('moodle/site:config', context_system::instance());
        $setting = settings_helper::find($args['name'], $args['plugin'] ?? '');
        if (settings_helper::is_blocked($setting)) {
            throw new moodle_exception('settingprotected', 'local_fredkicommander', '', $setting->name);
        }
        return $setting;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $setting = $this->setting($args);
        return get_string('tool_set_setting', 'local_fredkicommander', (object)[
            'title' => strip_tags((string)$setting->visiblename),
            'name' => ($setting->plugin ? $setting->plugin . '/' : '') . $setting->name,
            'old' => settings_helper::to_text(settings_helper::value($setting)),
            'new' => settings_helper::to_text(settings_helper::prepare($setting, $args['value'])),
        ]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $setting = $this->setting($args);
        $old = settings_helper::value($setting);
        settings_helper::write($setting, settings_helper::prepare($setting, $args['value']));
        $new = settings_helper::value($setting);
        return [
            'result' => ['name' => $setting->name, 'plugin' => $setting->plugin ?: 'core', 'value' => $new],
            'summary' => get_string('done_set_setting', 'local_fredkicommander', (object)[
                'title' => strip_tags((string)$setting->visiblename),
                'new' => settings_helper::to_text($new),
            ]),
            'undo' => ['name' => $setting->name, 'plugin' => (string)$setting->plugin, 'value' => $old],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        // Also when a manager undoes the change of someone else: only site administrators change site settings.
        require_capability('moodle/site:config', \context_system::instance());
        $setting = $this->setting($undo);
        settings_helper::write($setting, $undo['value'] ?? '');
    }
}

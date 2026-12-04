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
use moodle_exception;

/**
 * Write tool: enable or disable a plugin (activity modules, blocks, filters, editors, ...).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class toggle_plugin extends base {
    /** Plugin types FredKI must not switch (login security). */
    const PROTECTED_TYPES = ['auth'];

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Enable or disable an installed plugin, e.g. "mod_forum", "block_calendar_month", "filter_mathjaxloader". ' .
            'Authentication plugins cannot be switched.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'component' => [PARAM_COMPONENT, true, 'frankenstyle name, e.g. "mod_wiki"'],
            'enabled' => [PARAM_BOOL, true, '1 = enable, 0 = disable'],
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
     * Checks the plugin and returns [plugininfo class, plugin name, currently enabled].
     *
     * @param string $component
     * @return array
     */
    protected function info(string $component): array {
        require_capability('moodle/site:config', context_system::instance());
        [$type, $name] = \core_component::normalize_component($component);
        if (in_array($type, self::PROTECTED_TYPES, true) || $component === 'local_fredkicommander') {
            throw new moodle_exception('pluginprotected', 'local_fredkicommander', '', $component);
        }
        if (!\core_plugin_manager::instance()->get_plugin_info($type . '_' . $name)) {
            throw new moodle_exception('pluginnotfound', 'local_fredkicommander', '', $component);
        }
        $class = \core_plugin_manager::resolve_plugininfo_class($type);
        if (!$class::plugintype_supports_disabling()) {
            throw new moodle_exception('plugincannotdisable', 'local_fredkicommander', '', $component);
        }
        $enabled = in_array($name, $class::get_enabled_plugins() ?? [], true);
        return [$class, $name, $enabled];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [, , $enabled] = $this->info($args['component']);
        return get_string(
            $args['enabled'] ? 'tool_enable_plugin' : 'tool_disable_plugin',
            'local_fredkicommander',
            (object)['component' => $args['component'], 'pluginname' => $this->pluginname($args['component']),
            'state' => get_string(
                $enabled ? 'stateenabled' : 'statedisabled',
                'local_fredkicommander'
            )]
        );
    }

    /**
     * Readable plugin name.
     *
     * @param string $component
     * @return string
     */
    protected function pluginname(string $component): string {
        $sm = get_string_manager();
        return $sm->string_exists('pluginname', $component) ? get_string('pluginname', $component) : $component;
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$class, $name, $enabled] = $this->info($args['component']);
        $class::enable_plugin($name, (int)$args['enabled']);
        return [
            'result' => ['component' => $args['component'], 'enabled' => (bool)$args['enabled']],
            'summary' => get_string(
                $args['enabled'] ? 'done_enable_plugin' : 'done_disable_plugin',
                'local_fredkicommander',
                $this->pluginname($args['component'])
            ),
            'undo' => ['component' => $args['component'], 'enabled' => $enabled ? 1 : 0],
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
        [$class, $name] = $this->info($undo['component']);
        $class::enable_plugin($name, (int)$undo['enabled']);
    }
}

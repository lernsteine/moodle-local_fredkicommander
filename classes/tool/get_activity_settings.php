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

use local_fredkicommander\activity_settings;

/**
 * Read tool: all settings of one activity (e.g. a glossary, forum or quiz).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_activity_settings extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Read all settings of one activity or resource (cmid from course_overview): field name, label, ' .
            'type, current value and, for lists, the allowed "choices" (value => label). Use it before ' .
            'update_activity_setting.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id'],
        ];
    }

    /**
     * Read tool.
     *
     * @return bool
     */
    public function is_write(): bool {
        return false;
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:manageactivities');
    }

    /**
     * Readable description of the call.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_get_activity_settings', 'local_fredkicommander', $args['cmid']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$cm, $instance] = activity_settings::load($args['cmid']);
        $this->get_course($cm->course);
        $settings = [];
        foreach (activity_settings::columns($cm->modname) as $name => $column) {
            $value = $instance->$name;
            if ($column->meta_type === 'X') {
                $value = $this->short($value, 200);
            }
            $entry = ['field' => $name, 'type' => $this->column_type($column), 'value' => $value];
            $label = activity_settings::label($cm->modname, $name);
            if ($label !== null) {
                $entry['label'] = $label;
            }
            if (!in_array($column->meta_type, ['I', 'R', 'N', 'F', 'X'], true)) {
                $choices = activity_settings::choices($cm->modname, $name, (string)$value);
                if ($choices) {
                    $entry['choices'] = $choices;
                }
            }
            $settings[] = $entry;
        }
        $settings[] = ['field' => 'groupmode', 'type' => 'integer', 'value' => (int)$cm->groupmode,
            'label' => get_string('groupmode', 'group') . ' (0 = none, 1 = separate, 2 = visible)'];
        $settings[] = ['field' => 'idnumber', 'type' => 'text', 'value' => (string)$cm->idnumber,
            'label' => get_string('idnumbermod')];
        return [
            'result' => [
                'cmid' => (int)$cm->id,
                'type' => $cm->modname,
                'name' => format_string($cm->name),
                'settings' => $settings,
            ],
            'summary' => '',
            'undo' => null,
        ];
    }

    /**
     * Friendly type of a column.
     *
     * @param \database_column_info $column
     * @return string
     */
    protected function column_type(\database_column_info $column): string {
        switch ($column->meta_type) {
            case 'I':
            case 'R':
                return 'integer';
            case 'N':
            case 'F':
                return 'number';
            case 'X':
                return 'text/html';
            default:
                return 'text';
        }
    }
}

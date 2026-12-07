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
use moodle_exception;

/**
 * Write tool: change one setting of an activity (e.g. glossary, forum, quiz).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_activity_setting extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Change one setting of an activity or resource. "field" is a field name from get_activity_settings ' .
            '(e.g. glossary "allowcomments", "displayformat", "entbypage"; forum "maxattachments"; any due date ' .
            'as YYYY-MM-DD). For lists use a value from "choices"; the label also works. One step per setting.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id'],
            'field' => [PARAM_ALPHANUMEXT, true, 'field name from get_activity_settings'],
            'value' => [PARAM_RAW, true, 'new value (yes/no = 1/0, dates as YYYY-MM-DD)'],
        ];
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
     * Checks the call and works out the old and new value.
     *
     * @param array $args
     * @return array [cm, field, old value, new value, label]
     */
    protected function prepare(array $args): array {
        [$cm, $instance] = activity_settings::load($args['cmid']);
        $this->get_course($cm->course);
        $field = strtolower($args['field']);
        if (in_array($field, activity_settings::CM_FIELDS, true)) {
            $old = $field === 'groupmode' ? (int)$cm->groupmode : (string)$cm->idnumber;
            $new = $field === 'groupmode' ? (int)$args['value'] : clean_param(trim($args['value']), PARAM_RAW_TRIMMED);
            if ($field === 'groupmode' && !in_array($new, [NOGROUPS, SEPARATEGROUPS, VISIBLEGROUPS], true)) {
                throw new moodle_exception('invalidarg', 'local_fredkicommander', '', $field);
            }
        } else {
            $columns = activity_settings::columns($cm->modname);
            // Texts: "content" of a label is its "intro", and the other way round for a page.
            $alias = ['content' => 'intro', 'text' => 'intro', 'description' => 'intro', 'intro' => 'content'][$field] ?? '';
            if (!isset($columns[$field]) && $alias !== '' && isset($columns[$alias])) {
                $field = $alias;
            }
            if (!isset($columns[$field])) {
                $a = (object)['field' => $field, 'type' => $cm->modname];
                throw new moodle_exception('unknownactivitysetting', 'local_fredkicommander', '', $a);
            }
            $column = $columns[$field];
            $value = $args['value'];
            $isdate = preg_match('/^\d{1,2}\.\d{1,2}\.\d{4}|^\d{4}-\d{2}-\d{2}/', trim($value));
            if ($isdate && in_array($column->meta_type, ['I', 'R'], true)) {
                $value = (string)$this->parse_date($value);
            }
            $old = $instance->$field;
            $choices = in_array($column->meta_type, ['I', 'R', 'N', 'F', 'X'], true) ? []
                : activity_settings::choices($cm->modname, $field, (string)$old);
            if ($choices) {
                $value = activity_settings::match_choice($choices, (string)$value);
                if ($value === null) {
                    $allowed = implode(', ', array_keys($choices));
                    throw new moodle_exception('invalidchoice', 'local_fredkicommander', '', $allowed);
                }
            }
            $new = activity_settings::clean($column, (string)$value);
        }
        if ((string)$old === (string)$new) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        $label = activity_settings::label($cm->modname, $field) ?? $field;
        return [$cm, $field, $old, $new, $label];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$cm, , , $new, $label] = $this->prepare($args);
        return get_string('tool_update_activity_setting', 'local_fredkicommander', (object)[
            'activity' => format_string($cm->name), 'setting' => $label, 'value' => $this->short((string)$new)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$cm, $field, $old, $new, $label] = $this->prepare($args);
        activity_settings::write($cm, $field, $new);
        return [
            'result' => ['cmid' => (int)$cm->id, 'field' => $field, 'value' => $new],
            'summary' => get_string('done_update_activity_setting', 'local_fredkicommander', (object)[
                'activity' => format_string($cm->name), 'setting' => $label, 'value' => $this->short((string)$new)]),
            'undo' => ['cmid' => (int)$cm->id, 'field' => $field, 'value' => $old],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        [$cm] = activity_settings::load($undo['cmid']);
        activity_settings::write($cm, $undo['field'], $undo['value']);
    }
}

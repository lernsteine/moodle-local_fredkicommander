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

use moodle_exception;

/**
 * Write tool: change one setting of an agent in FredKI®.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_update_agent extends fredki_base {
    /** Fields that can be changed: field => [only simple agents]. */
    const FIELDS = [
        'name' => false,
        'description' => false,
        'systemprompt' => true,
        'prologue' => true,
        'model' => true,
        'history' => true,
    ];

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Change one setting of an agent: "name", "description", "systemprompt" (role prompt), "prologue" ' .
            '(opening message), "model" (name of the AI model) or "history" (number of earlier messages). Workflow ' .
            'agents: only name and description. Read the current settings with fredki_agent_settings first when you ' .
            'change a prompt, and send the complete new text. The agent is published again afterwards.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'agentid' => [PARAM_ALPHANUMEXT, true, 'id of the agent'],
            'field' => [PARAM_ALPHA, true, implode(', ', array_keys(self::FIELDS))],
            'value' => [PARAM_RAW, true, 'new value'],
        ];
    }

    /**
     * The change for FredKI® and the old values to undo it.
     *
     * @param array $args
     * @return array [changes, old values, agent detail]
     */
    protected function changes(array $args): array {
        $this->require_fredki();
        $field = strtolower($args['field']);
        if (!array_key_exists($field, self::FIELDS)) {
            throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'field');
        }
        $agent = $this->api()->agent($args['agentid']);
        if (self::FIELDS[$field] && ($agent['type'] ?? 'SIMPLE') !== 'SIMPLE') {
            throw new moodle_exception('fredkiworkflowfield', 'local_fredkicommander');
        }
        $value = trim((string)$args['value']);
        switch ($field) {
            case 'name':
                if ($value === '' || \core_text::strlen($value) > 64) {
                    throw new moodle_exception('fredkinametoolong', 'local_fredkicommander');
                }
                return [['name' => clean_param($value, PARAM_TEXT)], ['name' => (string)$agent['name']], $agent];
            case 'description':
                return [['desc' => \core_text::substr(clean_param($value, PARAM_TEXT), 0, 256)],
                    ['desc' => (string)($agent['desc'] ?? '')], $agent];
            case 'prologue':
                return [['prologue' => $value], ['prologue' => (string)($agent['prologue'] ?? '')], $agent];
            case 'systemprompt':
                $setting = is_array($agent['model_setting'] ?? null) ? $agent['model_setting'] : [];
                $setting += ['no_references_prompt' => '{question}'];
                $new = $setting;
                $new['system'] = $value;
                return [['model_setting' => $new], ['model_setting' => $setting], $agent];
            case 'model':
                return [['model_id' => $this->api()->model_id('LLM', $value)],
                    ['model_id' => (string)($agent['model_id'] ?? '')], $agent];
            case 'history':
                return [['dialogue_number' => max(0, min(1024, (int)$value))],
                    ['dialogue_number' => (int)($agent['dialogue_number'] ?? 0)], $agent];
        }
        throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'field');
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [, , $agent] = $this->changes($args);
        return get_string('tool_fredki_update_agent', 'local_fredkicommander', (object)['agent' => (string)$agent['name'],
            'field' => get_string('fredkifield_' . strtolower($args['field']), 'local_fredkicommander'),
            'value' => $this->short($args['value'], 80)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$changes, $old, $agent] = $this->changes($args);
        $this->api()->update_agent($args['agentid'], $changes);
        return [
            'result' => ['agentid' => $args['agentid']],
            'summary' => get_string('done_fredki_update_agent', 'local_fredkicommander', (object)[
                'agent' => (string)$agent['name'],
                'field' => get_string('fredkifield_' . strtolower($args['field']), 'local_fredkicommander')]),
            'undo' => ['agentid' => $args['agentid'], 'changes' => $old],
        ];
    }

    /**
     * Sets the old value again.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $this->require_fredki();
        $changes = $undo['changes'];
        if (array_key_exists('model_id', $changes) && $changes['model_id'] === '') {
            $changes['model_id'] = null;
        }
        $this->api()->update_agent((string)$undo['agentid'], $changes);
    }
}

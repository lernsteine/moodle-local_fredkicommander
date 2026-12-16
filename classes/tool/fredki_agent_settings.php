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

use local_fredkicommander\fredki\api;

/**
 * Read tool: the settings of one agent in FredKI®.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_agent_settings extends fredki_base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Settings of one agent: name, description, type, model, role prompt (system prompt), opening message, ' .
            'chat history, knowledge bases and the address for the FredKI® plugins in Moodle.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return ['agentid' => [PARAM_ALPHANUMEXT, true, 'id of the agent (from fredki_overview)']];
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
     * Readable description of the look-up.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_fredki_agent_settings', 'local_fredkicommander', $this->agent_name($args['agentid']));
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $this->require_fredki();
        $api = $this->api();
        $agent = $api->agent($args['agentid']);
        $knowledge = $api->knowledge_bases();
        $models = $api->models('LLM');
        $simple = ($agent['type'] ?? 'SIMPLE') === 'SIMPLE';
        $result = [
            'id' => (string)$agent['id'],
            'name' => (string)($agent['name'] ?? ''),
            'description' => (string)($agent['desc'] ?? ''),
            'type' => $simple ? 'SIMPLE' : 'WORK_FLOW',
            'folder' => (string)$agent['path'],
            'published' => !empty($agent['is_publish']),
            'knowledge' => array_map(
                fn($id) => ['id' => $id, 'name' => (string)($knowledge[$id]['name'] ?? '(outside this area)')],
                api::linked($agent)
            ),
            'endpoint' => api::agent_endpoint((string)$agent['id']),
        ];
        if ($simple) {
            $modelid = (string)($agent['model_id'] ?? '');
            $result['model'] = $modelid !== '' ? (string)($models[$modelid]['name'] ?? $modelid) : '';
            $result['role_prompt'] = shorten_text((string)($agent['model_setting']['system'] ?? ''), 2000);
            $result['opening_message'] = shorten_text((string)($agent['prologue'] ?? ''), 1000);
            $result['chat_history'] = (int)($agent['dialogue_number'] ?? 0);
        } else {
            $workflow = $agent['work_flow'] ?? [];
            $result['note'] = 'Workflow agent: role prompt, model and chat history belong to its AI chat nodes and can ' .
                'be changed with fredki_update_agent (give "node" if there are several). Knowledge bases can only be ' .
                'changed if it has exactly one knowledge search node.';
            $result['ai_chat_nodes'] = array_map(function ($node) use ($models) {
                $data = $node['properties']['node_data'] ?? [];
                $modelid = (string)($data['model_id'] ?? '');
                return [
                    'node' => api::node_name($node),
                    'model' => $modelid !== '' ? (string)($models[$modelid]['name'] ?? $modelid) : '',
                    'role_prompt' => shorten_text((string)($data['system'] ?? ''), 2000),
                    'chat_history' => (int)($data['dialogue_number'] ?? 0),
                ];
            }, api::nodes_of_type($workflow, api::CHATNODE));
            $start = api::nodes_of_type($workflow, api::BASENODE);
            $result['opening_message'] = shorten_text((string)($start[0]['properties']['node_data']['prologue'] ?? ''), 1000);
            $result['knowledge_search_nodes'] = count(api::search_nodes($workflow));
        }
        $result['models_available'] = array_values(array_map(fn($m) => (string)$m['name'], $models));
        return ['result' => $result, 'summary' => '', 'undo' => null];
    }
}

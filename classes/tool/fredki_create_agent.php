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
 * Write tool: create an agent (simple agent) in FredKI®.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_create_agent extends fredki_base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Create an agent in FredKI® that answers with its knowledge bases. Write a fitting role prompt ' .
            '(who the agent is, for whom, tone, language) and a short opening message in the language of the user if ' .
            'she does not give them. The result contains its id ("$N.id").';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'name' => [PARAM_TEXT, true, 'name of the agent (max. 64 characters)'],
            'description' => [PARAM_TEXT, false, 'short description'],
            'systemprompt' => [PARAM_RAW, false, 'role prompt (system prompt)'],
            'prologue' => [PARAM_RAW, false, 'opening message shown when a chat starts'],
            'model' => [PARAM_TEXT, false, 'name of the AI model (default: as configured)'],
            'history' => [PARAM_INT, false, 'number of earlier messages the agent remembers (default 3)'],
            'knowledgeids' => [PARAM_RAW_TRIMMED, false, 'knowledge base ids, comma separated, or "$N.id"'],
            'folderid' => [PARAM_ALPHANUMEXT, false, 'subfolder from "agent_folders" (default: the top folder of the area)'],
        ];
    }

    /**
     * Checks name and knowledge bases.
     *
     * @param array $args
     */
    protected function check(array $args): void {
        $this->require_fredki();
        if (\core_text::strlen($args['name']) > 64) {
            throw new moodle_exception('fredkinametoolong', 'local_fredkicommander');
        }
        $name = \core_text::strtolower(trim($args['name']));
        foreach ($this->api()->agents() as $agent) {
            if (\core_text::strtolower(trim((string)$agent['name'])) === $name) {
                throw new moodle_exception('fredkinametaken', 'local_fredkicommander', '', s($args['name']));
            }
        }
        foreach (self::ids((string)($args['knowledgeids'] ?? '')) as $id) {
            $this->api()->knowledge($id);
        }
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $this->check($args);
        $names = array_map(fn($id) => $this->knowledge_name($id), self::ids((string)($args['knowledgeids'] ?? '')));
        return get_string('tool_fredki_create_agent', 'local_fredkicommander', (object)['name' => $args['name'],
            'knowledge' => $names ? implode(', ', $names) : '–']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $this->check($args);
        $new = $this->api()->create_agent([
            'name' => $args['name'],
            'desc' => (string)($args['description'] ?? ''),
            'system' => (string)($args['systemprompt'] ?? ''),
            'prologue' => (string)($args['prologue'] ?? ''),
            'model' => (string)($args['model'] ?? ''),
            'history' => array_key_exists('history', $args) ? (int)$args['history'] : 3,
            'knowledge' => self::ids((string)($args['knowledgeids'] ?? '')),
            'folderid' => (string)($args['folderid'] ?? ''),
        ]);
        return [
            'result' => ['id' => $new['id'], 'agentid' => $new['id'], 'name' => $new['name']],
            'summary' => get_string('done_fredki_create_agent', 'local_fredkicommander', $new['name']),
            'undo' => ['agentid' => $new['id']],
        ];
    }

    /**
     * Deletes the agent again.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $this->require_fredki();
        $this->api()->delete_agent((string)$undo['agentid']);
    }
}

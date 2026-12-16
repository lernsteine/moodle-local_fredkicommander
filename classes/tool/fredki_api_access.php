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
 * Write tool: switch the access with API keys of agents on (or off).
 *
 * Since FredKI® 3 an agent answers API keys (and so the FredKI® plugins in Moodle) only if this is switched on;
 * the update to FredKI® 3 switched it off for all existing agents.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_api_access extends fredki_base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Switch on (or off) the access with API keys for an agent, or for all agents of the area with "all": 1. ' .
            'Without it an agent cannot be used from Moodle (FredKI® Chat, Flex Agent, The Agent ...). See ' .
            '"api_key_access" in fredki_overview.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'agentid' => [PARAM_ALPHANUMEXT, false, 'id of the agent (not needed with "all")'],
            'all' => [PARAM_BOOL, false, '1 = all agents of the area'],
            'on' => [PARAM_BOOL, false, '1 = switch on (default), 0 = switch off'],
        ];
    }

    /**
     * The agents to change: id => name, only those whose setting differs.
     *
     * @param array $args
     * @return array
     */
    protected function targets(array $args): array {
        $this->require_fredki();
        $on = !array_key_exists('on', $args) || !empty($args['on']);
        if (!empty($args['all'])) {
            $agents = array_map(fn($a) => (string)$a['name'], $this->api()->agents());
        } else if (!empty($args['agentid'])) {
            $agents = [$args['agentid'] => $this->agent_name($args['agentid'])];
        } else {
            throw new moodle_exception('missingarg', 'local_fredkicommander', '', 'agentid');
        }
        return array_filter($agents, fn($id) => $this->api()->api_access((string)$id) !== $on, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $targets = $this->targets($args);
        $on = !array_key_exists('on', $args) || !empty($args['on']);
        return get_string(
            $on ? 'tool_fredki_api_access_on' : 'tool_fredki_api_access_off',
            'local_fredkicommander',
            $targets ? implode(', ', $targets) : '–'
        );
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $targets = $this->targets($args);
        $on = !array_key_exists('on', $args) || !empty($args['on']);
        foreach (array_keys($targets) as $id) {
            $this->api()->set_api_access((string)$id, $on);
        }
        $names = $targets ? implode(', ', $targets) : get_string('fredkinoagentchanged', 'local_fredkicommander');
        return [
            'result' => ['agents' => array_keys($targets)],
            'summary' => get_string(
                $on ? 'done_fredki_api_access_on' : 'done_fredki_api_access_off',
                'local_fredkicommander',
                $names
            ),
            'undo' => $targets ? ['agents' => array_map('strval', array_keys($targets)), 'on' => $on] : null,
        ];
    }

    /**
     * Sets the access back for the agents that were changed.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $this->require_fredki();
        foreach ($undo['agents'] as $id) {
            $this->api()->set_api_access((string)$id, empty($undo['on']));
        }
    }
}

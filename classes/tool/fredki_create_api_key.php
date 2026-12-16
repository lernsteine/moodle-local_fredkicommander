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
 * Write tool: a new API key for an agent, e.g. for the FredKI® plugins in Moodle.
 *
 * The key is shown once in the chat. The change log only keeps its beginning.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_create_api_key extends fredki_base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Create an API key for an agent (needed to use it in Moodle, e.g. with FredKI® Chat or Flex Agent). ' .
            'Moodle shows the key and the address to the user; you never see the key.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return ['agentid' => [PARAM_ALPHANUMEXT, true, 'id of the agent, or "$N.id" of a new one']];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $this->require_fredki();
        return get_string('tool_fredki_create_api_key', 'local_fredkicommander', $this->agent_name($args['agentid']));
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $this->require_fredki();
        $name = $this->agent_name($args['agentid']);
        $key = $this->api()->create_api_key($args['agentid']);
        $a = (object)['agent' => $name, 'key' => $key['secret'], 'endpoint' => api::agent_endpoint($args['agentid'])];
        $short = clone $a;
        $short->key = \core_text::substr($key['secret'], 0, 12) . '…';
        return [
            'result' => ['agentid' => $args['agentid']],
            'summary' => get_string('done_fredki_create_api_key', 'local_fredkicommander', $a),
            // The change log keeps only the beginning of the key.
            'logsummary' => get_string('done_fredki_create_api_key', 'local_fredkicommander', $short),
            'undo' => $key['id'] !== '' ? ['agentid' => $args['agentid'], 'keyid' => $key['id']] : null,
        ];
    }

    /**
     * Deletes the key again.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $this->require_fredki();
        $this->api()->delete_api_key((string)$undo['agentid'], (string)$undo['keyid']);
    }
}

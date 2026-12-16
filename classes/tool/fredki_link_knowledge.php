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
use moodle_exception;

/**
 * Write tool: connect a knowledge base with an agent in FredKI® (or, with "unlink", disconnect it).
 *
 * The other knowledge bases of the agent stay as they are.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_link_knowledge extends fredki_base {
    /** @var bool true: connect, false: disconnect */
    protected $link = true;

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Connect a knowledge base with an agent, so the agent answers with it. Its other knowledge bases stay. ' .
            'The agent is published again afterwards.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'agentid' => [PARAM_ALPHANUMEXT, true, 'id of the agent'],
            'knowledgeid' => [PARAM_ALPHANUMEXT, true, 'id of the knowledge base, or "$N.id" of a new one'],
        ];
    }

    /**
     * Current knowledge bases of the agent, after checking that both belong to the area.
     *
     * @param array $args
     * @return string[]
     */
    protected function current(array $args): array {
        $this->require_fredki();
        $this->api()->knowledge($args['knowledgeid']);
        $agent = $this->api()->agent($args['agentid']);
        if (($agent['type'] ?? 'SIMPLE') !== 'SIMPLE' && count(api::search_nodes($agent['work_flow'] ?? [])) !== 1) {
            throw new moodle_exception(
                'fredkiworkflownodes',
                'local_fredkicommander',
                '',
                count(api::search_nodes($agent['work_flow'] ?? []))
            );
        }
        $linked = api::linked($agent);
        if ($this->link && in_array($args['knowledgeid'], $linked, true)) {
            throw new moodle_exception('fredkialreadylinked', 'local_fredkicommander');
        }
        if (!$this->link && !in_array($args['knowledgeid'], $linked, true)) {
            throw new moodle_exception('fredkinotlinked', 'local_fredkicommander');
        }
        return $linked;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $this->current($args);
        return get_string('tool_' . $this->name(), 'local_fredkicommander', (object)[
            'agent' => $this->agent_name($args['agentid']), 'knowledge' => $this->knowledge_name($args['knowledgeid'])]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $linked = $this->current($args);
        $names = (object)['agent' => $this->agent_name($args['agentid']),
            'knowledge' => $this->knowledge_name($args['knowledgeid'])];
        $new = $this->link ? array_merge($linked, [$args['knowledgeid']])
            : array_values(array_diff($linked, [$args['knowledgeid']]));
        $this->api()->set_linked($args['agentid'], $new);
        return [
            'result' => ['agentid' => $args['agentid'], 'knowledgeid' => $args['knowledgeid']],
            'summary' => get_string('done_' . $this->name(), 'local_fredkicommander', $names),
            'undo' => ['agentid' => $args['agentid'], 'knowledgeid' => $args['knowledgeid']],
        ];
    }

    /**
     * Reverts the change; other changes made in the meantime stay.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $this->require_fredki();
        $linked = api::linked($this->api()->agent((string)$undo['agentid']));
        $id = (string)$undo['knowledgeid'];
        $new = $this->link ? array_values(array_diff($linked, [$id])) : array_values(array_unique(array_merge($linked, [$id])));
        if ($new != $linked) {
            $this->api()->set_linked((string)$undo['agentid'], $new);
        }
    }
}

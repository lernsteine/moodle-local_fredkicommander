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
 * Read tool: agents, knowledge bases and folders of the area in FredKI®, and which agent uses which knowledge base.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_overview extends fredki_base {
    /** Agents whose knowledge bases are looked up. */
    const DETAILS = 30;

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'All agents and knowledge bases of this Moodle site in FredKI® with ids, folders, number of documents and ' .
            'which knowledge bases each agent uses. Optional "search" filters by name.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return ['search' => [PARAM_TEXT, false, 'optional part of a name']];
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
        return get_string('tool_fredki_overview', 'local_fredkicommander');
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
        $search = \core_text::strtolower(trim((string)($args['search'] ?? '')));
        $match = fn($name) => $search === '' || strpos(\core_text::strtolower((string)$name), $search) !== false;

        $knowledge = $api->knowledge_bases();
        $names = array_map(fn($k) => (string)$k['name'], $knowledge);
        $usedby = [];
        $agents = [];
        $i = 0;
        foreach ($api->agents() as $id => $agent) {
            $item = ['id' => $id, 'name' => (string)$agent['name'], 'type' => (string)($agent['type'] ?? ''),
                'published' => !empty($agent['is_publish']), 'folder' => (string)$agent['path']];
            if ($i++ < self::DETAILS) {
                try {
                    $detail = $api->agent($id);
                    $linked = api::linked($detail);
                    $item['knowledge'] = array_values(array_map(
                        fn($k) => ['id' => $k, 'name' => $names[$k] ?? '(outside this area)'],
                        $linked
                    ));
                    if (($detail['type'] ?? 'SIMPLE') !== 'SIMPLE') {
                        $item['knowledge_search_nodes'] = count(api::search_nodes($detail['work_flow'] ?? []));
                    }
                    foreach ($linked as $k) {
                        $usedby[$k][] = (string)$agent['name'];
                    }
                    // Since FredKI® 3 agents answer API keys (Moodle plugins) only if this is on.
                    $item['api_key_access'] = $api->api_access($id);
                } catch (\Throwable $e) {
                    $item['error'] = $e->getMessage();
                }
            }
            if ($match($agent['name'])) {
                $agents[] = $item;
            }
        }
        $bases = [];
        foreach ($knowledge as $id => $k) {
            if (!$match($k['name'])) {
                continue;
            }
            $bases[] = ['id' => $id, 'name' => (string)$k['name'], 'description' => shorten_text((string)($k['desc'] ?? ''), 120),
                'documents' => (int)($k['document_count'] ?? 0), 'folder' => (string)$k['path'],
                'used_by_agents' => $usedby[$id] ?? []];
        }
        $folders = fn($source) => array_values(array_map(
            fn($f) => ['id' => $f['id'], 'path' => $f['path']],
            $api->folders($source)
        ));
        return ['result' => [
            'area' => trim((string)get_config('local_fredkicommander', 'fredkifolder')) ?: '(whole workspace)',
            'agents' => $agents,
            'knowledge_bases' => $bases,
            'agent_folders' => $folders(api::AGENTS),
            'knowledge_folders' => $folders(api::KNOWLEDGE),
        ], 'summary' => '', 'undo' => null];
    }
}

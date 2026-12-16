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
 * Write tool: create an empty knowledge base in FredKI® (e.g. for the course data plugin).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_create_knowledge extends fredki_base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Create an empty knowledge base in FredKI® (contents come later, e.g. from a course with the FredKI® ' .
            'course data activity). The result contains its id ("$N.id"). Check fredki_overview first that the name ' .
            'is not taken.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'name' => [PARAM_TEXT, true, 'name of the knowledge base'],
            'description' => [PARAM_TEXT, false, 'short description'],
            'folderid' => [PARAM_ALPHANUMEXT, false, 'subfolder from "knowledge_folders" (default: the top folder of the area)'],
            'embeddingmodel' => [PARAM_TEXT, false, 'name of the embedding model (default: as configured)'],
        ];
    }

    /**
     * Checks the name.
     *
     * @param array $args
     */
    protected function check(array $args): void {
        $this->require_fredki();
        $name = \core_text::strtolower(trim($args['name']));
        foreach ($this->api()->knowledge_bases() as $k) {
            if (\core_text::strtolower(trim((string)$k['name'])) === $name) {
                throw new moodle_exception('fredkinametaken', 'local_fredkicommander', '', s($args['name']));
            }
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
        return get_string('tool_fredki_create_knowledge', 'local_fredkicommander', $args['name']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $this->check($args);
        $new = $this->api()->create_knowledge(
            $args['name'],
            (string)($args['description'] ?? ''),
            (string)($args['folderid'] ?? ''),
            (string)($args['embeddingmodel'] ?? '')
        );
        return [
            'result' => ['id' => $new['id'], 'knowledgeid' => $new['id'], 'name' => $new['name']],
            'summary' => get_string('done_fredki_create_knowledge', 'local_fredkicommander', $new['name']),
            'undo' => ['knowledgeid' => $new['id']],
        ];
    }

    /**
     * Deletes the knowledge base again, but only while it is still empty.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $this->require_fredki();
        $knowledge = $this->api()->knowledge((string)$undo['knowledgeid']);
        if ((int)($knowledge['document_count'] ?? 0) > 0) {
            throw new moodle_exception('fredkiknowledgenotempty', 'local_fredkicommander', '', s($knowledge['name']));
        }
        $this->api()->delete_knowledge((string)$undo['knowledgeid']);
    }
}

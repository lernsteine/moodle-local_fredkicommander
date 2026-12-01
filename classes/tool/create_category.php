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
 * Write tool: create a course category.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_category extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Create a course category. The result contains its id, which later steps can use as "$N.id".';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'name' => [PARAM_TEXT, true, 'category name'],
            'parentid' => [PARAM_INT, false, 'id of the parent category, 0 or empty = top level'],
            'idnumber' => [PARAM_RAW_TRIMMED, false, 'optional ID number'],
            'description' => [PARAM_CLEANHTML, false, 'optional description'],
        ];
    }

    /**
     * Where the tool is offered.
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return !$this->in_course() && has_capability('moodle/category:manage', \context_system::instance());
    }

    /**
     * Context of the parent.
     *
     * @param array $args
     * @return \context
     */
    protected function parent_context(array $args): \context {
        $parentid = (int)($args['parentid'] ?? 0);
        $context = $parentid ? \context_coursecat::instance($parentid) : \context_system::instance();
        require_capability('moodle/category:manage', $context);
        return $context;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $this->parent_context($args);
        $parent = empty($args['parentid']) ? get_string('toplevel', 'local_fredkicommander')
            : \core_course_category::get($args['parentid'])->get_formatted_name();
        return get_string('tool_create_category', 'local_fredkicommander', (object)['name' => $args['name'], 'parent' => $parent]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $this->parent_context($args);
        $data = (object)[
            'name' => $args['name'],
            'parent' => (int)($args['parentid'] ?? 0),
            'idnumber' => $args['idnumber'] ?? '',
            'description' => $args['description'] ?? '',
            'descriptionformat' => FORMAT_HTML,
        ];
        $category = \core_course_category::create($data);
        return [
            'result' => ['id' => (int)$category->id, 'name' => $category->name],
            'summary' => get_string('done_create_category', 'local_fredkicommander', $category->get_formatted_name()),
            'undo' => ['id' => (int)$category->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $category = \core_course_category::get($undo['id'], MUST_EXIST, true);
        require_capability('moodle/category:manage', $category->get_context());
        if ($category->get_courses_count() || $category->get_children_count()) {
            throw new moodle_exception('categorynotempty', 'local_fredkicommander');
        }
        $category->delete_full(false);
    }
}

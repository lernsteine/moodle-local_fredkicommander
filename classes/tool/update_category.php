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
 * Write tool: rename, move, show or hide a course category.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_category extends base {

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Change a course category: name, description, move it to another parent (0 = top level), show or hide it.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'categoryid' => [PARAM_INT, true, 'category id'],
            'name' => [PARAM_TEXT, false, 'new name'],
            'description' => [PARAM_CLEANHTML, false, 'new description'],
            'parentid' => [PARAM_INT, false, 'new parent category id, 0 = top level'],
            'visible' => [PARAM_BOOL, false, '1 = show, 0 = hide'],
        ];
    }

    /**
     * Where the tool is offered.
     *
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->site_cap('moodle/category:manage');
    }

    /**
     * Checks and builds the changes.
     *
     * @param array $args
     * @return array [category, changes, old]
     */
    protected function changes(array $args): array {
        $category = \core_course_category::get($args['categoryid'], MUST_EXIST, true);
        require_capability('moodle/category:manage', $category->get_context());
        $changes = [];
        $old = [];
        foreach (['name', 'description'] as $field) {
            if (isset($args[$field]) && (string)$category->$field !== (string)$args[$field]) {
                $changes[$field] = $args[$field];
                $old[$field] = $category->$field;
            }
        }
        if (array_key_exists('parentid', $args) && (int)$category->parent !== (int)$args['parentid']) {
            $target = $args['parentid'] ? \context_coursecat::instance($args['parentid']) : \context_system::instance();
            require_capability('moodle/category:manage', $target);
            if ($args['parentid'] && in_array($category->id, \core_course_category::get($args['parentid'])->get_parents())) {
                throw new moodle_exception('cannotmovecategory', 'local_fredkicommander');
            }
            if ((int)$args['parentid'] === (int)$category->id) {
                throw new moodle_exception('cannotmovecategory', 'local_fredkicommander');
            }
            $changes['parent'] = (int)$args['parentid'];
            $old['parent'] = (int)$category->parent;
        }
        if (array_key_exists('visible', $args) && (int)$category->visible !== (int)$args['visible']) {
            $changes['visible'] = (int)$args['visible'];
            $old['visible'] = (int)$category->visible;
        }
        if (!$changes) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$category, $changes, $old];
    }

    /**
     * Applies changes.
     *
     * @param \core_course_category $category
     * @param array $changes
     */
    protected function apply(\core_course_category $category, array $changes): void {
        $data = array_intersect_key($changes, ['name' => 1, 'description' => 1, 'parent' => 1]);
        if ($data) {
            if (isset($data['description'])) {
                $data['descriptionformat'] = FORMAT_HTML;
            }
            $category->update((object)$data);
        }
        if (array_key_exists('visible', $changes)) {
            $category = \core_course_category::get($category->id, MUST_EXIST, true);
            if ($changes['visible']) {
                $category->show();
            } else {
                $category->hide();
            }
        }
    }

    /**
     * Readable list of changes.
     *
     * @param array $changes
     * @return string
     */
    protected function describe(array $changes): string {
        $parts = [];
        foreach ($changes as $field => $value) {
            if ($field === 'visible') {
                $parts[] = $value ? get_string('show') : get_string('hide');
            } else if ($field === 'parent') {
                $parts[] = get_string('parentcategory') . ' → ' . ($value
                    ? \core_course_category::get($value, MUST_EXIST, true)->get_formatted_name()
                    : get_string('toplevel', 'local_fredkicommander'));
            } else {
                $parts[] = $field . ' → ' . $this->short((string)$value, 60);
            }
        }
        return implode('; ', $parts);
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$category, $changes] = $this->changes($args);
        return get_string('tool_update_category', 'local_fredkicommander', (object)[
            'category' => $category->get_formatted_name(), 'changes' => $this->describe($changes)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$category, $changes, $old] = $this->changes($args);
        $description = $this->describe($changes);
        $this->apply($category, $changes);
        return [
            'result' => ['categoryid' => (int)$category->id] + $changes,
            'summary' => get_string('done_update_category', 'local_fredkicommander', (object)[
                'category' => $category->get_formatted_name(), 'changes' => $description]),
            'undo' => ['categoryid' => (int)$category->id, 'old' => $old],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $category = \core_course_category::get($undo['categoryid'], MUST_EXIST, true);
        require_capability('moodle/category:manage', $category->get_context());
        $this->apply($category, $undo['old']);
    }
}

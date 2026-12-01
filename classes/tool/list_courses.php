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

/**
 * Read tool: search courses.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_courses extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Search courses by name or short name (empty search lists the newest courses). Returns id, names, category, format.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'search' => [PARAM_TEXT, false, 'search words'],
            'categoryid' => [PARAM_INT, false, 'only courses in this category'],
        ];
    }

    /**
     * Whether the tool changes something.
     * @return bool
     */
    public function is_write(): bool {
        return false;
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
        return !$this->in_course();
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_list_courses', 'local_fredkicommander', $args['search'] ?? '');
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $DB;
        $params = [];
        $where = 'c.id <> :siteid';
        $params['siteid'] = SITEID;
        if (!empty($args['search'])) {
            $where .= ' AND (' . $DB->sql_like('c.fullname', ':s1', false) . ' OR ' .
                $DB->sql_like('c.shortname', ':s2', false) . ')';
            $params['s1'] = $params['s2'] = '%' . $DB->sql_like_escape($args['search']) . '%';
        }
        if (!empty($args['categoryid'])) {
            $where .= ' AND c.category = :cat';
            $params['cat'] = $args['categoryid'];
        }
        $sql = "SELECT c.id, c.shortname, c.fullname, c.category, c.format, c.visible, cc.name AS categoryname
                  FROM {course} c
                  JOIN {course_categories} cc ON cc.id = c.category
                 WHERE $where
              ORDER BY c.id DESC";
        $list = [];
        foreach ($DB->get_records_sql($sql, $params, 0, 40) as $course) {
            $context = \context_course::instance($course->id);
            if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context)) {
                continue;
            }
            $list[] = [
                'id' => (int)$course->id,
                'shortname' => $course->shortname,
                'fullname' => format_string($course->fullname, true, ['context' => $context]),
                'category' => format_string($course->categoryname),
                'categoryid' => (int)$course->category,
                'format' => $course->format,
                'visible' => (bool)$course->visible,
            ];
        }
        return ['result' => ['courses' => $list], 'summary' => '', 'undo' => null];
    }
}

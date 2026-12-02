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
 * Write tool: create a group in a course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_group extends base {

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Create a group inside a course (not a site-wide cohort). The result contains its id ("$N.id").';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'name' => [PARAM_TEXT, true, 'group name'],
            'description' => [PARAM_CLEANHTML, false, 'optional description'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:managegroups');
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $course = $this->get_course($args['courseid']);
        require_capability('moodle/course:managegroups', \context_course::instance($course->id));
        return get_string('tool_create_group', 'local_fredkicommander', (object)['name' => $args['name'],
            'course' => format_string($course->fullname)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $course = $this->get_course($args['courseid']);
        require_capability('moodle/course:managegroups', \context_course::instance($course->id));
        $id = groups_create_group((object)['courseid' => $course->id, 'name' => $args['name'],
            'description' => $args['description'] ?? '', 'descriptionformat' => FORMAT_HTML]);
        return [
            'result' => ['id' => (int)$id, 'courseid' => (int)$course->id],
            'summary' => get_string('done_create_group', 'local_fredkicommander', (object)['name' => $args['name'],
                'course' => format_string($course->fullname)]),
            'undo' => ['id' => (int)$id, 'courseid' => (int)$course->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        require_capability('moodle/course:managegroups', \context_course::instance($undo['courseid']));
        groups_delete_group($undo['id']);
    }
}

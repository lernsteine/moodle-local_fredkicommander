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
 * Write tool: add a section at the end of a course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_section extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Add a new section at the end of a course. The result contains the section number ("$N.section").';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'name' => [PARAM_TEXT, false, 'section name'],
            'summary' => [PARAM_CLEANHTML, false, 'section description'],
            'visible' => [PARAM_BOOL, false, '1 = visible (default), 0 = hidden'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:update');
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $course = $this->get_course($args['courseid']);
        require_capability('moodle/course:update', \context_course::instance($course->id));
        return get_string('tool_add_section', 'local_fredkicommander', (object)[
            'course' => format_string($course->fullname), 'name' => $args['name'] ?? '']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = $this->get_course($args['courseid']);
        require_capability('moodle/course:update', \context_course::instance($course->id));
        $section = course_create_section($course, 0);
        $data = [];
        if (isset($args['name'])) {
            $data['name'] = $args['name'];
        }
        if (isset($args['summary'])) {
            $data['summary'] = $args['summary'];
            $data['summaryformat'] = FORMAT_HTML;
        }
        if ($data) {
            course_update_section($course, $section, $data);
        }
        if (isset($args['visible']) && !$args['visible']) {
            set_section_visible($course->id, $section->section, 0);
        }
        return [
            'result' => ['courseid' => (int)$course->id, 'section' => (int)$section->section, 'sectionid' => (int)$section->id],
            'summary' => get_string('done_add_section', 'local_fredkicommander', (object)[
                'course' => format_string($course->fullname), 'name' => $args['name'] ?? '#' . $section->section]),
            'undo' => ['courseid' => (int)$course->id, 'sectionid' => (int)$section->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = get_course($undo['courseid']);
        require_capability('moodle/course:update', \context_course::instance($course->id));
        $section = $DB->get_record('course_sections', ['id' => $undo['sectionid'], 'course' => $course->id], '*', MUST_EXIST);
        course_delete_section($course, $section, true);
    }
}

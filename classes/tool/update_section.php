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
 * Write tool: rename, describe, show or hide a section.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_section extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Change name, description or visibility of a course section (identified by its section number).';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'section' => [PARAM_INT, true, 'section number (0 = general section)'],
            'name' => [PARAM_TEXT, false, 'new name'],
            'summary' => [PARAM_CLEANHTML, false, 'new description'],
            'visible' => [PARAM_BOOL, false, '1 = visible, 0 = hidden'],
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
     * Loads course and section.
     *
     * @param array $args
     * @return array [course, section record]
     */
    protected function load(array $args): array {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:update', $context);
        if (isset($args['visible'])) {
            require_capability('moodle/course:sectionvisibility', $context);
        }
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $args['section']]);
        if (!$section) {
            throw new moodle_exception('sectionnotfound', 'local_fredkicommander', '', $args['section']);
        }
        if (!isset($args['name']) && !isset($args['summary']) && !isset($args['visible'])) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$course, $section];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $section] = $this->load($args);
        $changes = [];
        foreach (['name', 'summary'] as $field) {
            if (isset($args[$field])) {
                $changes[] = $field . ' → ' . $this->short($args[$field], 60);
            }
        }
        if (isset($args['visible'])) {
            $changes[] = $args['visible'] ? get_string('show') : get_string('hide');
        }
        return get_string('tool_update_section', 'local_fredkicommander', (object)[
            'course' => format_string($course->fullname),
            'section' => get_section_name($course, $section->section),
            'changes' => implode('; ', $changes)]);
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
        [$course, $section] = $this->load($args);
        $old = ['name' => $section->name, 'summary' => $section->summary, 'visible' => (int)$section->visible];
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
        if (isset($args['visible'])) {
            set_section_visible($course->id, $section->section, $args['visible']);
        }
        return [
            'result' => ['courseid' => (int)$course->id, 'section' => (int)$section->section],
            'summary' => get_string('done_update_section', 'local_fredkicommander', (object)[
                'course' => format_string($course->fullname), 'section' => $section->section]),
            'undo' => ['courseid' => (int)$course->id, 'sectionid' => (int)$section->id, 'old' => $old],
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
        $section = $DB->get_record('course_sections', ['id' => $undo['sectionid']], '*', MUST_EXIST);
        course_update_section($course, $section, ['name' => $undo['old']['name'], 'summary' => $undo['old']['summary']]);
        set_section_visible($course->id, $section->section, $undo['old']['visible']);
    }
}

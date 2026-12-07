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
 * Read tool: structure of one course (settings, sections, activities, blocks).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_overview extends base {
    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Show the structure of a course: names, format, visibility, dates, sections with their activities, ' .
            'blocks and number of participants. Use it before changing a course.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return ['courseid' => [PARAM_INT, true, 'course id']];
    }

    /**
     * Whether the tool changes something.
     * @return bool
     */
    public function is_write(): bool {
        return false;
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
        return get_string('tool_course_overview', 'local_fredkicommander', $args['courseid']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:update', $context);

        $modinfo = get_fast_modinfo($course);
        $sections = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $modules = [];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->deletioninprogress) {
                    continue;
                }
                $modules[] = ['cmid' => (int)$cm->id, 'type' => $cm->modname, 'name' => $cm->get_formatted_name(),
                    'visible' => (bool)$cm->visible];
                if (count($modules) >= 30) {
                    break;
                }
            }
            $sections[] = [
                'section' => (int)$section->section,
                'name' => get_section_name($course, $section),
                'visible' => (bool)$section->visible,
                'summary' => shorten_text(strip_tags((string)$section->summary), 150),
                'activities' => $modules,
            ];
            if (count($sections) >= 60) {
                break;
            }
        }
        $blocks = [];
        $instances = $DB->get_records(
            'block_instances',
            ['parentcontextid' => $context->id],
            'id',
            'id, blockname, defaultregion'
        );
        foreach ($instances as $b) {
            $blocks[] = ['id' => (int)$b->id, 'block' => $b->blockname, 'region' => $b->defaultregion];
        }
        return ['result' => [
            'id' => (int)$course->id,
            'fullname' => format_string($course->fullname, true, ['context' => $context]),
            'shortname' => $course->shortname,
            'categoryid' => (int)$course->category,
            'format' => $course->format,
            'visible' => (bool)$course->visible,
            'startdate' => $course->startdate ? userdate($course->startdate, '%Y-%m-%d') : '',
            'enddate' => $course->enddate ? userdate($course->enddate, '%Y-%m-%d') : '',
            'summary' => shorten_text(strip_tags((string)$course->summary), 300),
            'course_image' => $this->course_image($context),
            'participants' => count_enrolled_users($context),
            'sections' => $sections,
            'blocks' => $blocks,
            'groups' => array_values(array_map(
                fn($g) => ['id' => (int)$g->id, 'name' => format_string($g->name)],
                groups_get_all_groups($course->id)
            )),
        ], 'summary' => '', 'undo' => null];
    }

    /**
     * Name of the current course image (empty = none).
     *
     * @param \context_course $context
     * @return string
     */
    protected function course_image(\context_course $context): string {
        $files = get_file_storage()->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false);
        return $files ? reset($files)->get_filename() : '';
    }
}

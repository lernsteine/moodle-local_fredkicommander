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
 * Write tool: create a course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_course extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Create a course. Short names must be unique. The result contains its id ("$N.id" for later steps).';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'fullname' => [PARAM_TEXT, true, 'full course name'],
            'shortname' => [PARAM_TEXT, true, 'unique short name'],
            'categoryid' => [PARAM_INT, true, 'category id'],
            'format' => [PARAM_PLUGIN, false, 'course format, e.g. "topics", "weeks", "singleactivity", "fredki"'],
            'numsections' => [PARAM_INT, false, 'number of sections'],
            'summary' => [PARAM_CLEANHTML, false, 'course summary'],
            'startdate' => [PARAM_TEXT, false, 'start date YYYY-MM-DD'],
            'enddate' => [PARAM_TEXT, false, 'end date YYYY-MM-DD'],
            'visible' => [PARAM_BOOL, false, '1 = visible to participants (default), 0 = hidden'],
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
        return !$this->in_course() && has_capability('moodle/course:create', \context_system::instance());
    }

    /**
     * Checks category and rights.
     *
     * @param array $args
     * @return \core_course_category
     */
    protected function check(array $args): \core_course_category {
        global $DB;
        $category = \core_course_category::get($args['categoryid'], MUST_EXIST, true);
        require_capability('moodle/course:create', $category->get_context());
        if ($DB->record_exists('course', ['shortname' => $args['shortname']])) {
            throw new moodle_exception('shortnametaken', '', '', $args['shortname']);
        }
        if (!empty($args['format']) && !array_key_exists($args['format'], \core_component::get_plugin_list('format'))) {
            throw new moodle_exception('formatnotfound', 'local_fredkicommander', '', $args['format']);
        }
        return $category;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $category = $this->check($args);
        return get_string('tool_create_course', 'local_fredkicommander', (object)[
            'fullname' => $args['fullname'], 'shortname' => $args['shortname'],
            'category' => $category->get_formatted_name(),
            'format' => $args['format'] ?? get_config('moodlecourse', 'format'),
        ]);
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
        $this->check($args);
        $data = (object)[
            'fullname' => $args['fullname'],
            'shortname' => $args['shortname'],
            'category' => $args['categoryid'],
            'summary' => $args['summary'] ?? '',
            'summaryformat' => FORMAT_HTML,
            'visible' => array_key_exists('visible', $args) ? $args['visible'] : get_config('moodlecourse', 'visible'),
        ];
        if (!empty($args['format'])) {
            $data->format = $args['format'];
        }
        if (!empty($args['numsections'])) {
            $data->numsections = max(0, min(100, $args['numsections']));
        }
        if (!empty($args['startdate'])) {
            $data->startdate = $this->parse_date($args['startdate']);
        }
        if (!empty($args['enddate'])) {
            $data->enddate = $this->parse_date($args['enddate']);
        }
        $course = create_course($data);
        return [
            'result' => ['id' => (int)$course->id, 'shortname' => $course->shortname,
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false)],
            'summary' => get_string('done_create_course', 'local_fredkicommander', format_string($course->fullname)),
            'undo' => ['id' => (int)$course->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $context = \context_course::instance($undo['id']);
        require_capability('moodle/course:delete', $context);
        if (count_enrolled_users($context) > 0) {
            throw new moodle_exception('coursenotempty', 'local_fredkicommander');
        }
        delete_course($undo['id'], false);
    }
}

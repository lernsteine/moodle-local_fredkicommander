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
 * Write tool: show or hide an activity or resource.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_activity_visibility extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Show or hide one activity or resource of a course (cmid from course_overview).';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id'],
            'visible' => [PARAM_BOOL, true, '1 = show, 0 = hide'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:activityvisibility');
    }

    /**
     * Checks and loads the course module.
     *
     * @param array $args
     * @return array [course, cm]
     */
    protected function load(array $args): array {
        $cm = get_coursemodule_from_id('', $args['cmid'], 0, false, MUST_EXIST);
        $course = $this->get_course($cm->course);
        require_capability('moodle/course:activityvisibility', \context_module::instance($cm->id));
        if ((int)$cm->visible === (int)$args['visible']) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$course, $cm];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $cm] = $this->load($args);
        return get_string(
            $args['visible'] ? 'tool_activity_show' : 'tool_activity_hide',
            'local_fredkicommander',
            (object)['name' => format_string($cm->name), 'course' => format_string($course->fullname)]
        );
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
        [$course, $cm] = $this->load($args);
        set_coursemodule_visible($cm->id, $args['visible']);
        $a = (object)['name' => format_string($cm->name), 'course' => format_string($course->fullname)];
        return [
            'result' => ['cmid' => (int)$cm->id, 'visible' => (bool)$args['visible']],
            'summary' => get_string($args['visible'] ? 'done_activity_show' : 'done_activity_hide', 'local_fredkicommander', $a),
            'undo' => ['cmid' => (int)$cm->id, 'visible' => (int)$cm->visible, 'courseid' => (int)$course->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_capability('moodle/course:activityvisibility', \context_module::instance($undo['cmid']));
        set_coursemodule_visible($undo['cmid'], $undo['visible']);
    }
}

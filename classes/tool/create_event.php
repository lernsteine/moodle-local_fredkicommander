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
 * Write tool: add an event to the calendar of the site or of a course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_event extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Add an event to the calendar: for a course (courseid) or, in the site chat without courseid, for the whole site.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, false, 'course id; empty in the site chat = site event'],
            'name' => [PARAM_TEXT, true, 'title of the event'],
            'start' => [PARAM_TEXT, true, 'start, YYYY-MM-DD HH:MM'],
            'duration' => [PARAM_INT, false, 'duration in minutes, default 60'],
            'description' => [PARAM_CLEANHTML, false, 'description'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/calendar:manageentries');
    }

    /**
     * Builds the event data and checks rights.
     *
     * @param array $args
     * @return array [data, where]
     */
    protected function data(array $args): array {
        if (!empty($args['courseid'])) {
            $course = $this->get_course($args['courseid']);
            require_capability('moodle/calendar:manageentries', \context_course::instance($course->id));
            $type = 'course';
            $courseid = $course->id;
            $where = format_string($course->fullname);
        } else {
            if ($this->in_course()) {
                throw new moodle_exception('wrongcourse', 'local_fredkicommander');
            }
            require_capability('moodle/calendar:manageentries', \context_system::instance());
            $type = 'site';
            $courseid = SITEID;
            $where = get_string('scopetabsite', 'local_fredkicommander');
        }
        $data = (object)[
            'name' => $args['name'],
            'description' => $args['description'] ?? '',
            'format' => FORMAT_HTML,
            'eventtype' => $type,
            'courseid' => $courseid,
            'groupid' => 0,
            'userid' => 0,
            'modulename' => '',
            'instance' => 0,
            'timestart' => $this->parse_date($args['start']),
            'timeduration' => max(0, (int)($args['duration'] ?? 60)) * 60,
            'visible' => 1,
        ];
        return [$data, $where];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$data, $where] = $this->data($args);
        return get_string('tool_create_event', 'local_fredkicommander', (object)['name' => $data->name, 'where' => $where,
            'start' => userdate($data->timestart, get_string('strftimedatetimeshort', 'langconfig'))]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        [$data, $where] = $this->data($args);
        $event = \calendar_event::create($data, false);
        $a = (object)['name' => $data->name, 'where' => $where,
            'start' => userdate($data->timestart, get_string('strftimedatetimeshort', 'langconfig'))];
        return [
            'result' => ['id' => (int)$event->id],
            'summary' => get_string('done_create_event', 'local_fredkicommander', $a),
            'undo' => ['id' => (int)$event->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $event = \calendar_event::load($undo['id']);
        $context = $event->courseid == SITEID ? \context_system::instance() : \context_course::instance($event->courseid);
        require_capability('moodle/calendar:manageentries', $context);
        $event->delete();
    }
}

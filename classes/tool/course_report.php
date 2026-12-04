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

use local_fredkicommander\report_data;

/**
 * Read tool: reports and statistics of one course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_report extends base {
    /** Reports the tool knows. */
    const REPORTS = ['overview', 'users', 'activities', 'grades', 'completion'];

    /** Most rows in one list. */
    const MAXROWS = 60;

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Reports and statistics of a course from the Moodle logs, grades and completion. "report": ' .
            '"overview" (participants, active users, actions, estimated total and average time spent, completion, ' .
            'average grade), "users" (per participant: estimated time spent, sessions, actions, first and last ' .
            'access, completed activities, course grade; also for one user with "userid"), "activities" (views, ' .
            'users and completions per activity), "grades" (grade items with averages and course total per ' .
            'participant), "completion" (completion per activity and course completion). "days": period in days ' .
            '(default 90). Time spent is an estimate from the log (sessions with pauses up to 30 minutes); say so.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'report' => [PARAM_ALPHA, false, implode(', ', self::REPORTS) . ' (default overview)'],
            'userid' => [PARAM_INT, false, 'only this participant (report "users")'],
            'days' => [PARAM_INT, false, 'period in days, default 90, at most 730'],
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
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('report/log:view') || $this->chat_cap('moodle/grade:viewall');
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_course_report', 'local_fredkicommander', $args['courseid']);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        $report = in_array($args['report'] ?? '', self::REPORTS, true) ? $args['report'] : 'overview';
        $days = max(1, min(730, (int)($args['days'] ?? 0) ?: 90));
        $since = time() - $days * DAYSECS;
        $data = new report_data($course, $since);

        $result = [
            'course' => format_string($course->fullname, true, ['context' => $context]),
            'courseid' => (int)$course->id,
            'period' => userdate($since, '%Y-%m-%d') . ' – ' . userdate(time(), '%Y-%m-%d'),
            'report' => $report,
        ];
        if ($report === 'grades') {
            require_capability('moodle/grade:viewall', $context);
            return $this->answer($result + $data->grades(self::MAXROWS));
        }
        require_capability('report/log:view', $context);
        if (!$data->logging()) {
            $result['note'] = 'The standard log is switched off on this site; times and actions are not available.';
        }
        switch ($report) {
            case 'users':
                $result += $data->users((int)($args['userid'] ?? 0), self::MAXROWS);
                break;
            case 'activities':
                $result += $data->activities(self::MAXROWS);
                break;
            case 'completion':
                $result += $data->completion(self::MAXROWS);
                break;
            default:
                $result += $data->overview();
                if (has_capability('moodle/grade:viewall', $context)) {
                    $result['averagecoursegrade'] = $data->average_course_grade();
                }
        }
        return $this->answer($result);
    }

    /**
     * Wraps a result.
     *
     * @param array $result
     * @return array
     */
    protected function answer(array $result): array {
        return ['result' => $result, 'summary' => '', 'undo' => null];
    }
}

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
 * Read tool: statistics of the whole site.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_report extends base {
    /** Most courses in the list. */
    const MAXROWS = 30;

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Statistics of the whole site: user accounts (total, suspended, new, active in the last 1/7/30 days, ' .
            'never logged in), logins, courses, and the most active courses in the period (actions, active users, ' .
            'participants). "days": period in days (default 30). For details of one course use course_report.';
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
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return ['days' => [PARAM_INT, false, 'period in days, default 30, at most 730']];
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
        return $this->site_cap('report/log:view');
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_site_report', 'local_fredkicommander');
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG, $DB;
        require_capability('report/log:view', \context_system::instance());
        $days = max(1, min(730, (int)($args['days'] ?? 0) ?: 30));
        $now = time();
        $since = $now - $days * DAYSECS;
        $real = 'deleted = 0 AND id <> :guest';
        $guest = ['guest' => $CFG->siteguest];
        $active = function (int $d) use ($DB, $real, $guest, $now): int {
            return $DB->count_records_select('user', "$real AND lastaccess >= :t", $guest + ['t' => $now - $d * DAYSECS]);
        };

        $result = [
            'period' => userdate($since, '%Y-%m-%d') . ' – ' . userdate($now, '%Y-%m-%d'),
            'users' => $DB->count_records_select('user', $real, $guest),
            'suspended' => $DB->count_records_select('user', "$real AND suspended = 1", $guest),
            'newinperiod' => $DB->count_records_select('user', "$real AND timecreated >= :t", $guest + ['t' => $since]),
            'activelast1day' => $active(1),
            'activelast7days' => $active(7),
            'activelast30days' => $active(30),
            'neverloggedin' => $DB->count_records_select('user', "$real AND lastaccess = 0", $guest),
            'courses' => $DB->count_records_select('course', 'id <> :site', ['site' => SITEID]),
            'visiblecourses' => $DB->count_records_select('course', 'id <> :site AND visible = 1', ['site' => SITEID]),
        ];
        $stores = explode(',', (string)get_config('tool_log', 'enabled_stores'));
        if (!in_array('logstore_standard', $stores, true)) {
            $result['note'] = 'The standard log is switched off; logins and course activity are not available.';
            return ['result' => $result, 'summary' => '', 'undo' => null];
        }
        $result['loginsinperiod'] = $DB->count_records_select(
            'logstore_standard_log',
            'eventname = :event AND timecreated >= :since',
            ['event' => '\\core\\event\\user_loggedin', 'since' => $since]
        );
        $courses = $DB->get_records_sql(
            'SELECT l.courseid, COUNT(1) AS actions, COUNT(DISTINCT l.userid) AS users
               FROM {logstore_standard_log} l
              WHERE l.courseid > :site AND l.timecreated >= :since AND l.userid > 0
           GROUP BY l.courseid
           ORDER BY COUNT(1) DESC',
            ['site' => SITEID, 'since' => $since],
            0,
            self::MAXROWS
        );
        $rows = [];
        foreach ($courses as $c) {
            $course = $DB->get_record('course', ['id' => $c->courseid], 'id, fullname, shortname');
            if (!$course) {
                continue;
            }
            $context = \context_course::instance($course->id);
            $rows[] = [
                'courseid' => (int)$course->id,
                'name' => format_string($course->fullname, true, ['context' => $context]),
                'actions' => (int)$c->actions,
                'activeusers' => (int)$c->users,
                'participants' => count_enrolled_users($context),
            ];
        }
        $result['mostactivecourses'] = $rows;
        return ['result' => $result, 'summary' => '', 'undo' => null];
    }
}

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

namespace local_fredkicommander;

/**
 * Statistics of one course from the standard log, grades and completion.
 *
 * Time spent is estimated like in common Moodle reports: the log entries of a user are split into sessions
 * wherever two entries are more than SESSIONGAP seconds apart; the time within the sessions is added up.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_data {
    /** Longest pause (seconds) that still belongs to the same session. */
    const SESSIONGAP = 1800;

    /** @var \stdClass the course */
    protected $course;

    /** @var \context_course */
    protected $context;

    /** @var int start of the period */
    protected $since;

    /** @var array|null participants id => user */
    protected $participants = null;

    /** @var array|null log figures per user */
    protected $sessions = null;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param int $since start of the period (timestamp)
     */
    public function __construct(\stdClass $course, int $since) {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->course = $course;
        $this->context = \context_course::instance($course->id);
        $this->since = $since;
    }

    /**
     * Whether the standard log is switched on.
     *
     * @return bool
     */
    public function logging(): bool {
        $stores = explode(',', (string)get_config('tool_log', 'enabled_stores'));
        return in_array('logstore_standard', $stores, true);
    }

    /**
     * Enrolled users of the course.
     *
     * @return array id => user record
     */
    public function participants(): array {
        if ($this->participants === null) {
            $fields = \core_user\fields::for_name()->get_required_fields();
            $select = 'u.id, u.' . implode(', u.', $fields);
            $this->participants = get_enrolled_users($this->context, '', 0, $select, 'u.lastname, u.firstname');
        }
        return $this->participants;
    }

    /**
     * Time spent, sessions and actions per user in the period, from the standard log.
     *
     * @return array userid => ['seconds', 'sessions', 'actions', 'first', 'last']
     */
    public function sessions(): array {
        global $DB;
        if ($this->sessions !== null) {
            return $this->sessions;
        }
        $this->sessions = [];
        if (!$this->logging()) {
            return $this->sessions;
        }
        $sql = 'SELECT id, userid, timecreated
                  FROM {logstore_standard_log}
                 WHERE courseid = :courseid AND timecreated >= :since AND userid > 0 AND anonymous = 0
              ORDER BY userid, timecreated, id';
        $rs = $DB->get_recordset_sql($sql, ['courseid' => $this->course->id, 'since' => $this->since]);
        $user = 0;
        $previous = 0;
        foreach ($rs as $row) {
            $time = (int)$row->timecreated;
            if ((int)$row->userid !== $user) {
                $user = (int)$row->userid;
                $this->sessions[$user] = ['seconds' => 0, 'sessions' => 1, 'actions' => 0, 'first' => $time, 'last' => $time];
                $previous = $time;
            }
            $gap = $time - $previous;
            if ($gap > self::SESSIONGAP) {
                $this->sessions[$user]['sessions']++;
            } else {
                $this->sessions[$user]['seconds'] += $gap;
            }
            $this->sessions[$user]['actions']++;
            $this->sessions[$user]['last'] = $time;
            $previous = $time;
        }
        $rs->close();
        return $this->sessions;
    }

    /**
     * Overview of the course.
     *
     * @return array
     */
    public function overview(): array {
        global $DB;
        $participants = $this->participants();
        $sessions = array_intersect_key($this->sessions(), $participants);
        $access = $this->last_access();
        $now = time();
        $active7 = count(array_filter($access, fn($t) => $t >= $now - 7 * DAYSECS));
        $active30 = count(array_filter($access, fn($t) => $t >= $now - 30 * DAYSECS));
        $seconds = array_sum(array_column($sessions, 'seconds'));
        $withtime = count(array_filter($sessions, fn($s) => $s['seconds'] > 0));

        $result = [
            'participants' => count($participants),
            'activelast7days' => $active7,
            'activelast30days' => $active30,
            'neveraccessed' => count($participants) - count($access),
            'activeinperiod' => count($sessions),
            'actionsinperiod' => array_sum(array_column($sessions, 'actions')),
            'totaltime' => $this->duration($seconds),
            'averagetimeperactiveparticipant' => $this->duration($withtime ? intdiv($seconds, $withtime) : 0),
            'averagetimeperparticipant' => $this->duration($participants ? intdiv($seconds, count($participants)) : 0),
        ];
        $completion = new \completion_info($this->course);
        if ($completion->is_enabled()) {
            $result['activitieswithcompletion'] = count($completion->get_activities());
            $result['coursecompleted'] = $this->course_completed();
        }
        $result['lastaccessofanyone'] = $access ? userdate(max($access), '%Y-%m-%d %H:%M') : '';
        $result['forumpostsinperiod'] = $DB->count_records_sql(
            'SELECT COUNT(p.id) FROM {forum_posts} p JOIN {forum_discussions} d ON d.id = p.discussion
              WHERE d.course = ? AND p.created >= ?',
            [$this->course->id, $this->since]
        );
        return $result;
    }

    /**
     * Figures per participant.
     *
     * @param int $userid only this user (0 = all)
     * @param int $max most rows
     * @return array
     */
    public function users(int $userid, int $max): array {
        global $CFG;
        $participants = $this->participants();
        if ($userid && !isset($participants[$userid])) {
            return ['users' => [], 'note' => 'This user is not enrolled in the course.'];
        }
        $sessions = $this->sessions();
        $access = $this->last_access();
        $completed = $this->completed_per_user();
        $grades = [];
        if (has_capability('moodle/grade:viewall', $this->context)) {
            require_once($CFG->libdir . '/gradelib.php');
            $grades = $this->course_grades();
        }
        $rows = [];
        foreach ($participants as $id => $user) {
            if ($userid && $id != $userid) {
                continue;
            }
            $s = $sessions[$id] ?? ['seconds' => 0, 'sessions' => 0, 'actions' => 0, 'first' => 0, 'last' => 0];
            $rows[] = [
                'userid' => (int)$id,
                'name' => pseudonyms::name($user),
                'timespent' => $this->duration($s['seconds']),
                'minutes' => intdiv($s['seconds'], 60),
                'sessions' => $s['sessions'],
                'actions' => $s['actions'],
                'firstinperiod' => $s['first'] ? userdate($s['first'], '%Y-%m-%d %H:%M') : '',
                'lastaccess' => isset($access[$id]) ? userdate($access[$id], '%Y-%m-%d %H:%M') : 'never',
                'completedactivities' => $completed[$id] ?? 0,
                'coursegrade' => $grades[$id] ?? '',
            ];
        }
        usort($rows, fn($a, $b) => $b['minutes'] <=> $a['minutes']);
        return ['participants' => count($participants), 'shown' => min($max, count($rows)),
            'users' => array_slice($rows, 0, $max)];
    }

    /**
     * Views, users and completions per activity.
     *
     * @param int $max most rows
     * @return array
     */
    public function activities(int $max): array {
        global $DB;
        $views = [];
        if ($this->logging()) {
            $views = $DB->get_records_sql(
                "SELECT contextinstanceid, COUNT(1) AS views, COUNT(DISTINCT userid) AS users
                   FROM {logstore_standard_log}
                  WHERE courseid = :courseid AND contextlevel = :level AND crud = 'r' AND timecreated >= :since
                        AND userid > 0
               GROUP BY contextinstanceid",
                ['courseid' => $this->course->id, 'level' => CONTEXT_MODULE, 'since' => $this->since]
            );
        }
        $completed = $this->completed_per_activity();
        $rows = [];
        foreach (get_fast_modinfo($this->course)->get_cms() as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }
            $row = [
                'cmid' => (int)$cm->id,
                'type' => $cm->modname,
                'name' => $cm->get_formatted_name(),
                'section' => (int)$cm->sectionnum,
                'views' => (int)($views[$cm->id]->views ?? 0),
                'users' => (int)($views[$cm->id]->users ?? 0),
            ];
            if ($cm->completion) {
                $row['completed'] = $completed[$cm->id] ?? 0;
            }
            $rows[] = $row;
        }
        usort($rows, fn($a, $b) => $b['views'] <=> $a['views']);
        return ['participants' => count($this->participants()), 'activities' => array_slice($rows, 0, $max)];
    }

    /**
     * Completion per activity and for the course.
     *
     * @param int $max most rows
     * @return array
     */
    public function completion(int $max): array {
        $completion = new \completion_info($this->course);
        $count = count($this->participants());
        if (!$completion->is_enabled()) {
            return ['note' => 'Completion tracking is switched off in this course.', 'participants' => $count];
        }
        $completed = $this->completed_per_activity();
        $rows = [];
        foreach ($completion->get_activities() as $cm) {
            $done = $completed[$cm->id] ?? 0;
            $rows[] = ['cmid' => (int)$cm->id, 'type' => $cm->modname, 'name' => $cm->get_formatted_name(),
                'completed' => $done, 'percent' => $count ? round(100 * $done / $count) : 0];
            if (count($rows) >= $max) {
                break;
            }
        }
        $finished = $this->course_completed();
        return [
            'participants' => $count,
            'coursecompleted' => $finished,
            'coursecompletedpercent' => $count ? round(100 * $finished / $count) : 0,
            'activities' => $rows,
        ];
    }

    /**
     * Grade items with averages and the course total per participant.
     *
     * @param int $max most rows
     * @return array
     */
    public function grades(int $max): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $participants = $this->participants();
        $items = [];
        foreach (\grade_item::fetch_all(['courseid' => $this->course->id]) ?: [] as $item) {
            if ($item->itemtype === 'course' || $item->itemtype === 'category') {
                continue;
            }
            $stats = $DB->get_record_sql(
                'SELECT AVG(finalgrade) AS average, COUNT(1) AS graded
                   FROM {grade_grades} WHERE itemid = ? AND finalgrade IS NOT NULL',
                [$item->id]
            );
            $items[] = [
                'name' => $item->get_name(),
                'module' => (string)$item->itemmodule,
                'max' => round((float)$item->grademax, 2),
                'average' => $stats->graded ? round((float)$stats->average, 2) : '',
                'graded' => (int)$stats->graded,
            ];
            if (count($items) >= $max) {
                break;
            }
        }
        $grades = $this->course_grades();
        $rows = [];
        foreach ($participants as $id => $user) {
            $rows[] = ['userid' => (int)$id, 'name' => pseudonyms::name($user), 'coursegrade' => $grades[$id] ?? ''];
        }
        return [
            'participants' => count($participants),
            'averagecoursegrade' => $this->average_course_grade(),
            'gradeitems' => $items,
            'users' => array_slice($rows, 0, $max),
        ];
    }

    /**
     * Average course total of the participants.
     *
     * @return string
     */
    public function average_course_grade(): string {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch_course_item($this->course->id);
        $values = array_intersect_key($this->raw_course_grades(), $this->participants());
        if (!$values) {
            return '';
        }
        return round(array_sum($values) / count($values), 2) . ' / ' . round((float)$item->grademax, 2);
    }

    /**
     * Last access per participant.
     *
     * @return array userid => timestamp
     */
    protected function last_access(): array {
        global $DB;
        $access = $DB->get_records_menu('user_lastaccess', ['courseid' => $this->course->id], '', 'userid, timeaccess');
        return array_map('intval', array_intersect_key($access, $this->participants()));
    }

    /**
     * Number of participants who completed the course.
     *
     * @return int
     */
    protected function course_completed(): int {
        global $DB;
        $done = $DB->get_fieldset_sql(
            'SELECT userid FROM {course_completions} WHERE course = ? AND timecompleted IS NOT NULL',
            [$this->course->id]
        );
        return count(array_intersect($done, array_keys($this->participants())));
    }

    /**
     * Completed activities per user.
     *
     * @return array userid => count
     */
    protected function completed_per_user(): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            'SELECT cmc.userid, COUNT(1)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = ? AND cmc.completionstate > 0
           GROUP BY cmc.userid',
            [$this->course->id]
        ));
    }

    /**
     * Participants who completed each activity.
     *
     * @return array cmid => count
     */
    protected function completed_per_activity(): array {
        global $DB;
        $ids = array_keys($this->participants());
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['courseid'] = $this->course->id;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT cmc.coursemoduleid, COUNT(1)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :courseid AND cmc.completionstate > 0 AND cmc.userid $insql
           GROUP BY cmc.coursemoduleid",
            $params
        ));
    }

    /**
     * Course total per user as text.
     *
     * @return array userid => "12.5 / 20"
     */
    protected function course_grades(): array {
        $item = \grade_item::fetch_course_item($this->course->id);
        $max = round((float)$item->grademax, 2);
        return array_map(fn($g) => round($g, 2) . ' / ' . $max, $this->raw_course_grades());
    }

    /**
     * Course total per user as number.
     *
     * @return array userid => float
     */
    protected function raw_course_grades(): array {
        global $DB;
        $item = \grade_item::fetch_course_item($this->course->id);
        $grades = $DB->get_records_sql_menu(
            'SELECT userid, finalgrade FROM {grade_grades} WHERE itemid = ? AND finalgrade IS NOT NULL',
            [$item->id]
        );
        return array_map('floatval', $grades);
    }

    /**
     * Readable duration.
     *
     * @param int $seconds
     * @return string e.g. "3 h 25 min"
     */
    protected function duration(int $seconds): string {
        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return $minutes . ' min';
        }
        return intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min';
    }
}

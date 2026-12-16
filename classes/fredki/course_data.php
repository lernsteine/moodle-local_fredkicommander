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

namespace local_fredkicommander\fredki;

use moodle_exception;

/**
 * Bridge to the activity "FredKI® course data" (mod_fredkicourseimport), which transfers course contents into
 * a knowledge base.
 *
 * Which knowledge base a course uses is decided by an administrator (FredKI® chat): that creates the activity
 * with the knowledge base. Trainers can then only start the transfer into this knowledge base; the knowledge base
 * of an activity cannot be changed afterwards (the activity locks it). The transfer itself is done by the course
 * data activity, with its rules (e.g. hidden contents only if a trainer ticked them).
 *
 * The activity logs in with the service account of FredKI® Commander. The login is kept (encrypted) for the main
 * administrator, never for the trainer, so a trainer cannot reuse it for other knowledge bases.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_data {
    /** Module name. */
    const MODULE = 'fredkicourseimport';

    /**
     * Whether the course data activity is installed and switched on.
     *
     * @return bool
     */
    public static function installed(): bool {
        global $DB;
        return \core_component::get_component_directory('mod_' . self::MODULE) !== null
            && $DB->record_exists('modules', ['name' => self::MODULE, 'visible' => 1])
            && class_exists('\\mod_fredkicourseimport\\local\\sync_runner')
            && class_exists('\\mod_fredkicourseimport\\local\\token_manager');
    }

    /**
     * Checks that the course data activity and FredKI® Commander use the same FredKI®.
     */
    public static function check_server(): void {
        $own = api::baseurl();
        $theirs = rtrim(trim((string)get_config('mod_' . self::MODULE, 'baseurl')), '/');
        $theirs = (string)preg_replace('~/(admin|chat)(/.*)?$~', '', $theirs);
        $host = fn($url) => \core_text::strtolower((string)parse_url($url, PHP_URL_HOST)) .
            rtrim((string)parse_url($url, PHP_URL_PATH), '/');
        if ($theirs === '' || $host($own) !== $host($theirs)) {
            throw new moodle_exception('coursedataotherserver', 'local_fredkicommander', '', (object)[
                'commander' => $own, 'coursedata' => $theirs ?: '-']);
        }
    }

    /**
     * The course data activities of a course.
     *
     * @param int $courseid
     * @return array cmid => ['cmid', 'instance', 'name', 'knowledgeid', 'knowledge', 'record']
     */
    public static function activities(int $courseid): array {
        global $DB;
        $list = [];
        foreach (get_fast_modinfo($courseid)->get_instances_of(self::MODULE) as $cm) {
            if (!empty($cm->deletioninprogress)) {
                continue;
            }
            $record = $DB->get_record(self::MODULE, ['id' => $cm->instance]);
            if (!$record) {
                continue;
            }
            $list[(int)$cm->id] = ['cmid' => (int)$cm->id, 'instance' => (int)$cm->instance,
                'name' => $cm->get_formatted_name(), 'knowledgeid' => (string)$record->knowledgeid,
                'knowledge' => (string)$record->knowledgebasename, 'record' => $record];
        }
        return $list;
    }

    /**
     * How far the transfer of an activity is: counts by status and the last result.
     *
     * @param \stdClass $record activity record
     * @return array
     */
    public static function status(\stdClass $record): array {
        global $DB;
        $counts = [];
        $rows = $DB->get_records_sql(
            'SELECT status, COUNT(1) AS n, MAX(timesynced) AS lastsync
               FROM {fredkicourseimport_map}
              WHERE activityid = :id
           GROUP BY status',
            ['id' => $record->id]
        );
        $last = 0;
        foreach ($rows as $row) {
            $counts[$row->status] = (int)$row->n;
            $last = max($last, (int)$row->lastsync);
        }
        $queued = \core\task\manager::get_adhoc_tasks('\\local_fredkicommander\\task\\sync_course_data');
        $waiting = false;
        foreach ($queued as $task) {
            if ((int)($task->get_custom_data()->instance ?? 0) === (int)$record->id) {
                $waiting = true;
            }
        }
        return [
            'documents_in_fredki' => (int)($counts['synced'] ?? 0),
            'waiting' => (int)($counts['pending'] ?? 0),
            'errors' => (int)($counts['error'] ?? 0),
            'last_transfer' => $last ? userdate($last, get_string('strftimedatetimeshort', 'langconfig')) : '',
            'last_result' => (string)($record->autosyncstatus ?? ''),
            'transfer_queued' => $waiting,
        ];
    }

    /**
     * Names of the documents that were transferred into FredKI® successfully, with the activity they come from.
     *
     * @param \stdClass $record instance of the course data activity
     * @param int $limit
     * @return array list of "file (activity)"
     */
    public static function documents(\stdClass $record, int $limit = 200): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT m.id, m.filename, m.sourcecmid
               FROM {fredkicourseimport_map} m
              WHERE m.activityid = :id AND m.status = :status
           ORDER BY m.filename",
            ['id' => $record->id, 'status' => 'synced'],
            0,
            $limit
        );
        $names = [];
        $modinfo = get_fast_modinfo((int)$record->course);
        foreach ($rows as $row) {
            $from = '';
            if ($row->sourcecmid && isset($modinfo->cms[$row->sourcecmid])) {
                $from = ' (' . $modinfo->cms[$row->sourcecmid]->get_formatted_name() . ')';
            }
            $names[] = $row->filename . $from;
        }
        return $names;
    }

    /**
     * Creates the course data activity with a knowledge base (hidden from participants, at the top of the course).
     *
     * @param \stdClass $course
     * @param string $knowledgeid
     * @param string $knowledgename
     * @return int cmid
     */
    public static function create(\stdClass $course, string $knowledgeid, string $knowledgename): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/modlib.php');
        $info = (object)[
            'modulename' => self::MODULE,
            'course' => $course->id,
            'section' => 0,
            'visible' => 0,
            'name' => get_string('coursedataname', 'local_fredkicommander'),
            'cmidnumber' => '',
            'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'knowledgeid' => $knowledgeid,
            'knowledgebasename' => $knowledgename,
            'workspace' => api::workspace(),
            'syncenabled' => 1,
            'autosync' => 0,
            'agentid' => '',
            'agentcoursevisible' => 0,
        ];
        $result = create_module($info);
        $cm = get_coursemodule_from_id(self::MODULE, (int)$result->coursemodule, $course->id, false, MUST_EXIST);
        self::authorise($DB->get_record(self::MODULE, ['id' => $cm->instance], '*', MUST_EXIST));
        return (int)$cm->id;
    }

    /**
     * Lets the activity log in with the current service account (the password may have changed in the meantime).
     *
     * @param \stdClass $record activity record
     */
    public static function authorise(\stdClass $record): void {
        global $DB;
        $login = api::get()->service_login();
        $owner = (int)get_admin()->id;
        \mod_fredkicourseimport\local\token_manager::store(
            (int)$record->id,
            $owner,
            $login['user'],
            $login['token'],
            $login['password'],
            true
        );
        if ((int)$record->authorizedbyuserid !== $owner) {
            $DB->set_field(self::MODULE, 'authorizedbyuserid', $owner, ['id' => $record->id]);
        }
    }

    /**
     * Queues the transfer of an activity (it runs with the next cron, usually within a minute).
     *
     * A transfer that is already queued is not queued twice, whoever asked for it.
     *
     * @param int $instance activity id
     */
    public static function queue(int $instance): void {
        $task = new \local_fredkicommander\task\sync_course_data();
        $task->set_custom_data(['instance' => $instance]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Transfers the contents of an activity now, with its saved choice of contents.
     *
     * @param int $instance activity id
     * @return string result for the status
     */
    public static function run(int $instance): string {
        global $DB;
        $record = $DB->get_record(self::MODULE, ['id' => $instance]);
        if (!$record) {
            return '';
        }
        $cm = get_coursemodule_from_instance(self::MODULE, $record->id, $record->course, false, IGNORE_MISSING);
        if (!$cm || !empty($cm->deletioninprogress)) {
            return '';
        }
        try {
            self::check_server();
            self::authorise($record);
            $record = $DB->get_record(self::MODULE, ['id' => $instance], '*', MUST_EXIST);
            $counts = \mod_fredkicourseimport\local\sync_runner::run(
                get_course($record->course),
                $cm,
                $record,
                [],
                false,
                [],
                false,
                true,
                60
            );
            $status = get_string('autosyncok', 'mod_' . self::MODULE, (object)$counts);
        } catch (\Throwable $e) {
            $status = get_string('autosyncfailed', 'mod_' . self::MODULE, $e->getMessage());
        }
        $DB->set_field(self::MODULE, 'autosyncstatus', \core_text::substr($status, 0, 255), ['id' => $record->id]);
        return $status;
    }
}

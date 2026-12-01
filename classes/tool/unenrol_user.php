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
 * Write tool: remove a manual enrolment from a course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unenrol_user extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Remove a user from a course (only manual enrolments). Course data of the user such as grades may be lost.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'userid' => [PARAM_INT, true, 'user id'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('enrol/manual:unenrol');
    }

    /**
     * Checks and loads data.
     *
     * @param array $args
     * @return array [course, context, instance, user]
     */
    protected function check(array $args): array {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('enrol/manual:unenrol', $context);
        $user = $DB->get_record('user', ['id' => $args['userid'], 'deleted' => 0], '*', MUST_EXIST);
        $sql = "SELECT e.*
                  FROM {enrol} e
                  JOIN {user_enrolments} ue ON ue.enrolid = e.id
                 WHERE e.courseid = ? AND e.enrol = 'manual' AND ue.userid = ?";
        $instance = $DB->get_record_sql($sql, [$course->id, $user->id], IGNORE_MULTIPLE);
        if (!$instance) {
            throw new moodle_exception('notmanuallyenrolled', 'local_fredkicommander');
        }
        return [$course, $context, $instance, $user];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, , , $user] = $this->check($args);
        return get_string('tool_unenrol_user', 'local_fredkicommander', (object)[
            'user' => fullname($user), 'course' => format_string($course->fullname)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$course, $context, $instance, $user] = $this->check($args);
        $roles = array_values(array_map(fn($r) => (int)$r->roleid, get_user_roles($context, $user->id, false)));
        enrol_get_plugin('manual')->unenrol_user($instance, $user->id);
        return [
            'result' => ['courseid' => (int)$course->id, 'userid' => (int)$user->id],
            'summary' => get_string('done_unenrol_user', 'local_fredkicommander', (object)[
                'user' => fullname($user), 'course' => format_string($course->fullname)]),
            'undo' => ['instanceid' => (int)$instance->id, 'userid' => (int)$user->id, 'roles' => $roles,
                'contextid' => (int)$context->id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $DB;
        $context = \context::instance_by_id($undo['contextid']);
        require_capability('enrol/manual:enrol', $context);
        $instance = $DB->get_record('enrol', ['id' => $undo['instanceid']], '*', MUST_EXIST);
        $roles = $undo['roles'] ?? [];
        $plugin = enrol_get_plugin('manual');
        $plugin->enrol_user($instance, $undo['userid'], array_shift($roles) ?: null);
        foreach ($roles as $roleid) {
            role_assign($roleid, $undo['userid'], $context->id);
        }
    }
}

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
 * Write tool: enrol a user into a course (manual enrolment) with a role.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_user extends base {
    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Enrol a user into a course with a role (manual enrolment). If the user is already enrolled, ' .
            'the role is added. Roles: "student", "teacher" (non-editing), "editingteacher", or another role short name.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'userid' => [PARAM_INT, true, 'user id (find it with find_users)'],
            'role' => [PARAM_ALPHANUMEXT, false, 'role short name, default "student"'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('enrol/manual:enrol');
    }

    /**
     * Checks everything and returns the data needed.
     *
     * @param array $args
     * @return array [course, context, instance, user, role, alreadyenrolled]
     */
    protected function check(array $args): array {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('enrol/manual:enrol', $context);
        if (!enrol_is_enabled('manual')) {
            throw new moodle_exception('nomanualenrol', 'local_fredkicommander');
        }
        $instance = $DB->get_record(
            'enrol',
            ['courseid' => $course->id, 'enrol' => 'manual', 'status' => ENROL_INSTANCE_ENABLED],
            '*',
            IGNORE_MULTIPLE
        );
        if (!$instance) {
            throw new moodle_exception('nomanualenrol', 'local_fredkicommander');
        }
        $user = $DB->get_record('user', ['id' => $args['userid'], 'deleted' => 0], '*', MUST_EXIST);
        if (isguestuser($user)) {
            throw new moodle_exception('invaliduser');
        }
        $shortname = $args['role'] ?? 'student';
        $role = $DB->get_record('role', ['shortname' => $shortname]);
        if (!$role || !array_key_exists($role->id, get_assignable_roles($context))) {
            throw new moodle_exception('rolenotassignable', 'local_fredkicommander', '', $shortname);
        }
        $already = $DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id]);
        return [$course, $context, $instance, $user, $role, $already];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $context, , $user, $role] = $this->check($args);
        return get_string('tool_enrol_user', 'local_fredkicommander', (object)[
            'user' => fullname($user), 'course' => format_string($course->fullname),
            'role' => role_get_name($role, $context)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$course, $context, $instance, $user, $role, $already] = $this->check($args);
        $hadrole = user_has_role_assignment($user->id, $role->id, $context->id);
        if ($already) {
            role_assign($role->id, $user->id, $context->id);
        } else {
            enrol_get_plugin('manual')->enrol_user($instance, $user->id, $role->id);
        }
        return [
            'result' => ['courseid' => (int)$course->id, 'userid' => (int)$user->id, 'role' => $role->shortname],
            'summary' => get_string('done_enrol_user', 'local_fredkicommander', (object)[
                'user' => fullname($user), 'course' => format_string($course->fullname),
                'role' => role_get_name($role, $context)]),
            'undo' => ['instanceid' => (int)$instance->id, 'userid' => (int)$user->id, 'roleid' => (int)$role->id,
                'contextid' => (int)$context->id, 'wasenrolled' => $already, 'hadrole' => $hadrole],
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
        if (empty($undo['wasenrolled'])) {
            require_capability('enrol/manual:unenrol', $context);
            $instance = $DB->get_record('enrol', ['id' => $undo['instanceid']], '*', MUST_EXIST);
            enrol_get_plugin('manual')->unenrol_user($instance, $undo['userid']);
        } else if (empty($undo['hadrole'])) {
            require_capability('moodle/role:assign', $context);
            role_unassign($undo['roleid'], $undo['userid'], $context->id);
        }
    }
}

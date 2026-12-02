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
 * Write tool: enrol all members of a site-wide group (cohort) into a course.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_cohort extends base {

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Enrol all members of a site-wide group (cohort) into a course with a role (cohort sync). ' .
            'New members of the cohort are enrolled automatically.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'cohortid' => [PARAM_INT, true, 'cohort id'],
            'role' => [PARAM_ALPHANUMEXT, false, 'role short name, default "student"'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return enrol_is_enabled('cohort') && $this->chat_cap('enrol/cohort:config');
    }

    /**
     * Checks and loads the data.
     *
     * @param array $args
     * @return array [course, context, cohort, role]
     */
    protected function load(array $args): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:enrolconfig', $context);
        require_capability('enrol/cohort:config', $context);
        if (!enrol_is_enabled('cohort')) {
            throw new moodle_exception('enrolmethoddisabled', 'local_fredkicommander', '', 'cohort');
        }
        $cohort = $DB->get_record('cohort', ['id' => $args['cohortid']], '*', MUST_EXIST);
        if (!cohort_can_view_cohort($cohort, $context)) {
            throw new moodle_exception('nopermissions', 'error', '', 'cohort');
        }
        $shortname = $args['role'] ?? 'student';
        $role = $DB->get_record('role', ['shortname' => $shortname]);
        if (!$role || !array_key_exists($role->id, get_assignable_roles($context))) {
            throw new moodle_exception('rolenotassignable', 'local_fredkicommander', '', $shortname);
        }
        if ($DB->record_exists('enrol', ['courseid' => $course->id, 'enrol' => 'cohort', 'customint1' => $cohort->id])) {
            throw new moodle_exception('alreadysynced', 'local_fredkicommander');
        }
        return [$course, $context, $cohort, $role];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $context, $cohort, $role] = $this->load($args);
        return get_string('tool_enrol_cohort', 'local_fredkicommander', (object)['cohort' => format_string($cohort->name),
            'course' => format_string($course->fullname), 'role' => role_get_name($role, $context)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/enrol/cohort/locallib.php');
        [$course, $context, $cohort, $role] = $this->load($args);
        $plugin = enrol_get_plugin('cohort');
        $instanceid = $plugin->add_instance($course, ['customint1' => $cohort->id, 'roleid' => $role->id, 'customint2' => 0]);
        enrol_cohort_sync(new \null_progress_trace(), $course->id);
        $a = (object)['cohort' => format_string($cohort->name), 'course' => format_string($course->fullname),
            'role' => role_get_name($role, $context)];
        return [
            'result' => ['instanceid' => (int)$instanceid, 'courseid' => (int)$course->id],
            'summary' => get_string('done_enrol_cohort', 'local_fredkicommander', $a),
            'undo' => ['instanceid' => (int)$instanceid],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $undo['instanceid'], 'enrol' => 'cohort'], '*', MUST_EXIST);
        require_capability('enrol/cohort:config', \context_course::instance($instance->courseid));
        enrol_get_plugin('cohort')->delete_instance($instance);
    }
}

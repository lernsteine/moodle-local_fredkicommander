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
 * Write tool: add a participant to a course group or remove her from it.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_member extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Add a participant of the course to a course group or remove her from it. The user must be enrolled.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'groupid' => [PARAM_INT, true, 'group id (see course_overview)'],
            'userid' => [PARAM_INT, true, 'user id'],
            'remove' => [PARAM_BOOL, false, '1 = remove, default 0 = add'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:managegroups');
    }

    /**
     * Checks and loads the data.
     *
     * @param array $args
     * @return array [course, group, user]
     */
    protected function load(array $args): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:managegroups', $context);
        $group = $DB->get_record('groups', ['id' => $args['groupid'], 'courseid' => $course->id], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['id' => $args['userid'], 'deleted' => 0], '*', MUST_EXIST);
        $ismember = groups_is_member($group->id, $user->id);
        if (empty($args['remove'])) {
            if (!is_enrolled($context, $user)) {
                throw new moodle_exception('notenrolled', 'local_fredkicommander');
            }
            if ($ismember) {
                throw new moodle_exception('nochanges', 'local_fredkicommander');
            }
        } else if (!$ismember) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$course, $group, $user];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $group, $user] = $this->load($args);
        return get_string(
            empty($args['remove']) ? 'tool_group_add' : 'tool_group_remove',
            'local_fredkicommander',
            (object)['user' => fullname($user), 'group' => format_string($group->name)]
        );
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$course, $group, $user] = $this->load($args);
        $remove = !empty($args['remove']);
        if ($remove) {
            groups_remove_member($group, $user);
        } else {
            groups_add_member($group, $user);
        }
        $a = (object)['user' => fullname($user), 'group' => format_string($group->name)];
        return [
            'result' => ['groupid' => (int)$group->id, 'userid' => (int)$user->id],
            'summary' => get_string($remove ? 'done_group_remove' : 'done_group_add', 'local_fredkicommander', $a),
            'undo' => ['groupid' => (int)$group->id, 'userid' => (int)$user->id, 'courseid' => (int)$course->id,
                'removed' => $remove],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        require_capability('moodle/course:managegroups', \context_course::instance($undo['courseid']));
        if (!empty($undo['removed'])) {
            groups_add_member($undo['groupid'], $undo['userid']);
        } else {
            groups_remove_member($undo['groupid'], $undo['userid']);
        }
    }
}

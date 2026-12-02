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
 * Write tool: give or take a role for the whole site or a course category.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class role_assignment extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Give a user a role for the whole site (categoryid empty) or for a course category, or take it away ' .
            '(remove = 1). Roles e.g. "manager", "coursecreator". For roles in a course use enrol_user.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'userid' => [PARAM_INT, true, 'user id'],
            'role' => [PARAM_ALPHANUMEXT, true, 'role short name'],
            'categoryid' => [PARAM_INT, false, 'course category id; empty = whole site'],
            'remove' => [PARAM_BOOL, false, '1 = take the role away, default 0 = give it'],
        ];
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
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->site_cap('moodle/role:assign');
    }

    /**
     * Checks and loads the data.
     *
     * @param array $args
     * @return array [context, user, role, hasrole]
     */
    protected function load(array $args): array {
        global $DB;
        $context = empty($args['categoryid']) ? \context_system::instance() : \context_coursecat::instance($args['categoryid']);
        require_capability('moodle/role:assign', $context);
        $user = $DB->get_record('user', ['id' => $args['userid'], 'deleted' => 0], '*', MUST_EXIST);
        if (isguestuser($user)) {
            throw new moodle_exception('invaliduser');
        }
        $role = $DB->get_record('role', ['shortname' => $args['role']]);
        if (!$role || !array_key_exists($role->id, get_assignable_roles($context))) {
            throw new moodle_exception('rolenotassignable', 'local_fredkicommander', '', $args['role']);
        }
        $hasrole = user_has_role_assignment($user->id, $role->id, $context->id);
        if (!empty($args['remove']) && !$hasrole) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        if (empty($args['remove']) && $hasrole) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$context, $user, $role];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$context, $user, $role] = $this->load($args);
        return get_string(
            empty($args['remove']) ? 'tool_role_assign' : 'tool_role_unassign',
            'local_fredkicommander',
            (object)['user' => fullname($user), 'role' => role_get_name($role, $context),
            'where' => $context->get_context_name(
                false,
                true
            )]
        );
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$context, $user, $role] = $this->load($args);
        $remove = !empty($args['remove']);
        if ($remove) {
            role_unassign($role->id, $user->id, $context->id);
        } else {
            role_assign($role->id, $user->id, $context->id);
        }
        $a = (object)['user' => fullname($user), 'role' => role_get_name($role, $context),
            'where' => $context->get_context_name(false, true)];
        return [
            'result' => ['userid' => (int)$user->id, 'role' => $role->shortname, 'contextid' => (int)$context->id],
            'summary' => get_string($remove ? 'done_role_unassign' : 'done_role_assign', 'local_fredkicommander', $a),
            'undo' => ['userid' => (int)$user->id, 'roleid' => (int)$role->id, 'contextid' => (int)$context->id,
                'removed' => $remove],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $context = \context::instance_by_id($undo['contextid']);
        require_capability('moodle/role:assign', $context);
        if (!empty($undo['removed'])) {
            role_assign($undo['roleid'], $undo['userid'], $context->id);
        } else {
            role_unassign($undo['roleid'], $undo['userid'], $context->id);
        }
    }
}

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
 * Write tool: change a user account (names, email, city, institution, department) or suspend it.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_user extends base {
    /** Fields that may be changed. */
    const FIELDS = ['firstname', 'lastname', 'email', 'city', 'institution', 'department', 'suspended'];

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Change a user account: first name, last name, email, city, institution, department, or suspend it ' .
            '(suspended = 1 blocks the login, 0 allows it again). Only give the fields you want to change.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'userid' => [PARAM_INT, true, 'user id'],
            'firstname' => [PARAM_NOTAGS, false, 'new first name'],
            'lastname' => [PARAM_NOTAGS, false, 'new last name'],
            'email' => [PARAM_EMAIL, false, 'new email address'],
            'city' => [PARAM_NOTAGS, false, 'new city'],
            'institution' => [PARAM_NOTAGS, false, 'new institution'],
            'department' => [PARAM_NOTAGS, false, 'new department'],
            'suspended' => [PARAM_BOOL, false, '1 = suspend, 0 = activate'],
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
        return $this->site_cap('moodle/user:update');
    }

    /**
     * Checks and builds the changes.
     *
     * @param array $args
     * @return array [user, changes, old]
     */
    protected function changes(array $args): array {
        global $DB, $USER;
        require_capability('moodle/user:update', \context_system::instance());
        $user = $DB->get_record('user', ['id' => $args['userid'], 'deleted' => 0], '*', MUST_EXIST);
        if (isguestuser($user) || (is_siteadmin($user) && !is_siteadmin())) {
            throw new moodle_exception('nopermissions', 'error', '', 'update user');
        }
        if (isset($args['suspended']) && $args['suspended'] && ($user->id == $USER->id || is_siteadmin($user))) {
            throw new moodle_exception('cannotsuspend', 'local_fredkicommander');
        }
        if (isset($args['email']) && !validate_email($args['email'])) {
            throw new moodle_exception('invalidemail');
        }
        $changes = [];
        $old = [];
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $args) && (string)$user->$field !== (string)$args[$field]) {
                $changes[$field] = $args[$field];
                $old[$field] = $user->$field;
            }
        }
        if (!$changes) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$user, $changes, $old];
    }

    /**
     * Readable list of changes.
     *
     * @param array $changes
     * @return string
     */
    protected function describe(array $changes): string {
        $parts = [];
        foreach ($changes as $field => $value) {
            if ($field === 'suspended') {
                $parts[] = get_string($value ? 'statesuspended' : 'stateactive', 'local_fredkicommander');
            } else {
                $parts[] = $field . ' → ' . $value;
            }
        }
        return implode('; ', $parts);
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$user, $changes] = $this->changes($args);
        return get_string('tool_update_user', 'local_fredkicommander', (object)['user' => fullname($user),
            'changes' => $this->describe($changes)]);
    }

    /**
     * Saves the changes.
     *
     * @param \stdClass $user
     * @param array $changes
     */
    protected function save(\stdClass $user, array $changes): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/lib.php');
        user_update_user((object)(['id' => $user->id] + $changes), false, true);
        if (!empty($changes['suspended'])) {
            if (method_exists(\core\session\manager::class, 'destroy_user_sessions')) {
                \core\session\manager::destroy_user_sessions($user->id);
            } else {
                \core\session\manager::kill_user_sessions($user->id);
            }
        }
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$user, $changes, $old] = $this->changes($args);
        $this->save($user, $changes);
        return [
            'result' => ['userid' => (int)$user->id] + $changes,
            'summary' => get_string('done_update_user', 'local_fredkicommander', (object)['user' => fullname($user),
                'changes' => $this->describe($changes)]),
            'undo' => ['userid' => (int)$user->id, 'old' => $old],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $DB;
        require_capability('moodle/user:update', \context_system::instance());
        $user = $DB->get_record('user', ['id' => $undo['userid'], 'deleted' => 0], '*', MUST_EXIST);
        $this->save($user, $undo['old']);
    }
}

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
 * Write tool: create a user account (manual authentication, password is sent by email).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_user extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Create a user account. Moodle generates a password and sends it by email; ' .
            'the user must change it at first login. ' .
            'The result contains the user id ("$N.id").';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'firstname' => [PARAM_NOTAGS, true, 'first name'],
            'lastname' => [PARAM_NOTAGS, true, 'last name'],
            'email' => [PARAM_EMAIL, true, 'email address'],
            'username' => [PARAM_USERNAME, false, 'username; default = email address'],
        ];
    }

    /**
     * Where the tool is offered.
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->site_cap('moodle/user:create');
    }

    /**
     * Checks the data.
     *
     * @param array $args
     * @return string username
     */
    protected function check(array $args): string {
        global $DB, $CFG;
        require_capability('moodle/user:create', \context_system::instance());
        if (!validate_email($args['email'])) {
            throw new moodle_exception('invalidemail');
        }
        $username = \core_text::strtolower($args['username'] ?? $args['email']);
        $username = clean_param($username, PARAM_USERNAME);
        if ($username === '') {
            throw new moodle_exception('missingarg', 'local_fredkicommander', '', 'username');
        }
        if ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
            throw new moodle_exception('usernameexists');
        }
        if (empty($CFG->allowaccountssameemail) && $DB->record_exists('user', ['email' => $args['email'], 'deleted' => 0])) {
            throw new moodle_exception('emailexists');
        }
        return $username;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $username = $this->check($args);
        return get_string('tool_create_user', 'local_fredkicommander', (object)[
            'name' => $args['firstname'] . ' ' . $args['lastname'], 'email' => $args['email'], 'username' => $username]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');
        $username = $this->check($args);
        $user = (object)[
            'username' => $username,
            'firstname' => $args['firstname'],
            'lastname' => $args['lastname'],
            'email' => $args['email'],
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
        ];
        $id = user_create_user($user, false, true);
        $user = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
        setnew_password_and_mail($user);
        set_user_preference('auth_forcepasswordchange', 1, $user);
        return [
            'result' => ['id' => (int)$id, 'username' => $username],
            'summary' => get_string('done_create_user', 'local_fredkicommander', fullname($user)),
            'undo' => ['id' => (int)$id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $DB;
        require_capability('moodle/user:delete', \context_system::instance());
        $user = $DB->get_record('user', ['id' => $undo['id'], 'deleted' => 0], '*', MUST_EXIST);
        if ($user->lastaccess) {
            throw new moodle_exception('useractive', 'local_fredkicommander');
        }
        delete_user($user);
    }
}

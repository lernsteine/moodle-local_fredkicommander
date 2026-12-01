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
 * Read tool: find users (site chat) or participants (course chat).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_users extends base {

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        if ($this->in_course()) {
            return 'Find participants of this course by name or email (empty search lists participants). ' .
                'Returns id, name and roles.';
        }
        return 'Find user accounts by name, username or email. Returns id and name. Use the id for enrol_user.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return ['search' => [PARAM_TEXT, !$this->in_course(), 'name, username or email (or part of it)']];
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
        if ($this->in_course()) {
            return has_capability('moodle/course:viewparticipants', $this->chat);
        }
        return has_capability('moodle/user:viewdetails', \context_system::instance());
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_find_users', 'local_fredkicommander', $args['search'] ?? '');
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $DB, $CFG;
        $personal = (bool)get_config('local_fredkicommander', 'sendpersonal');
        $search = trim($args['search'] ?? '');
        $params = ['guest' => $CFG->siteguest];
        $where = 'u.deleted = 0 AND u.id <> :guest';
        if ($search !== '') {
            $fields = ['u.firstname', 'u.lastname', 'u.email', 'u.username', $DB->sql_concat('u.firstname', "' '", 'u.lastname')];
            $likes = [];
            foreach ($fields as $i => $field) {
                $likes[] = $DB->sql_like($field, ':s' . $i, false);
                $params['s' . $i] = '%' . $DB->sql_like_escape($search) . '%';
            }
            $where .= ' AND (' . implode(' OR ', $likes) . ')';
        }
        $join = '';
        if ($this->in_course()) {
            require_capability('moodle/course:viewparticipants', $this->chat);
            [$esql, $eparams] = get_enrolled_sql($this->chat);
            $join = "JOIN ($esql) e ON e.id = u.id";
            $params += $eparams;
        } else {
            require_capability('moodle/user:viewdetails', \context_system::instance());
        }
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT u.id, u.username, u.email, u.suspended, $names
                  FROM {user} u $join
                 WHERE $where
              ORDER BY u.lastname, u.firstname";
        $list = [];
        foreach ($DB->get_records_sql($sql, $params, 0, 30) as $user) {
            $item = ['id' => (int)$user->id, 'name' => fullname($user), 'suspended' => (bool)$user->suspended];
            if ($personal) {
                $item['email'] = $user->email;
                $item['username'] = $user->username;
            }
            if ($this->in_course()) {
                $item['roles'] = array_values(array_map(fn($r) => $r->shortname, get_user_roles($this->chat, $user->id, false)));
            }
            $list[] = $item;
        }
        return ['result' => ['users' => $list], 'summary' => '', 'undo' => null];
    }
}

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
 * Write tool: add a user to or remove a user from a site-wide group (cohort).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cohort_member extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Add a user to a site-wide group (cohort) or remove her from it. Find ids with list_cohorts and find_users.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cohortid' => [PARAM_INT, true, 'cohort id'],
            'userid' => [PARAM_INT, true, 'user id'],
            'remove' => [PARAM_BOOL, false, '1 = remove from the cohort, default 0 = add'],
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
        return $this->site_cap('moodle/cohort:assign');
    }

    /**
     * Checks and loads cohort and user.
     *
     * @param array $args
     * @return array [cohort, user, ismember]
     */
    protected function load(array $args): array {
        global $DB;
        $cohort = $DB->get_record('cohort', ['id' => $args['cohortid']], '*', MUST_EXIST);
        require_capability('moodle/cohort:assign', \context::instance_by_id($cohort->contextid));
        $user = $DB->get_record('user', ['id' => $args['userid'], 'deleted' => 0], '*', MUST_EXIST);
        $ismember = $DB->record_exists('cohort_members', ['cohortid' => $cohort->id, 'userid' => $user->id]);
        $remove = !empty($args['remove']);
        if ($remove && !$ismember) {
            throw new moodle_exception('notincohort', 'local_fredkicommander');
        }
        if (!$remove && $ismember) {
            throw new moodle_exception('alreadyincohort', 'local_fredkicommander');
        }
        return [$cohort, $user, $ismember];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$cohort, $user] = $this->load($args);
        return get_string(
            empty($args['remove']) ? 'tool_cohort_add' : 'tool_cohort_remove',
            'local_fredkicommander',
            (object)['user' => fullname($user), 'cohort' => format_string($cohort->name)]
        );
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        [$cohort, $user] = $this->load($args);
        $remove = !empty($args['remove']);
        if ($remove) {
            cohort_remove_member($cohort->id, $user->id);
        } else {
            cohort_add_member($cohort->id, $user->id);
        }
        $a = (object)['user' => fullname($user), 'cohort' => format_string($cohort->name)];
        return [
            'result' => ['cohortid' => (int)$cohort->id, 'userid' => (int)$user->id],
            'summary' => get_string($remove ? 'done_cohort_remove' : 'done_cohort_add', 'local_fredkicommander', $a),
            'undo' => ['cohortid' => (int)$cohort->id, 'userid' => (int)$user->id, 'removed' => $remove],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $cohort = $DB->get_record('cohort', ['id' => $undo['cohortid']], '*', MUST_EXIST);
        require_capability('moodle/cohort:assign', \context::instance_by_id($cohort->contextid));
        if (!empty($undo['removed'])) {
            cohort_add_member($cohort->id, $undo['userid']);
        } else {
            cohort_remove_member($cohort->id, $undo['userid']);
        }
    }
}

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
 * Read tool: list site-wide groups (cohorts).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_cohorts extends base {

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'List site-wide groups (cohorts, in German "Globale Gruppen") with id, name, ID number and number of members.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return ['search' => [PARAM_TEXT, false, 'part of the name or ID number']];
    }

    /**
     * Whether the tool changes something.
     *
     * @return bool
     */
    public function is_write(): bool {
        return false;
    }

    /**
     * Where the tool is offered.
     *
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM, self::SCOPE_COURSE];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return has_capability('moodle/cohort:view', \context_system::instance());
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_list_cohorts', 'local_fredkicommander', $args['search'] ?? '');
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_capability('moodle/cohort:view', \context_system::instance());
        $found = cohort_get_all_cohorts(0, 50, $args['search'] ?? '');
        $list = [];
        foreach ($found['cohorts'] as $cohort) {
            $list[] = ['id' => (int)$cohort->id, 'name' => format_string($cohort->name), 'idnumber' => $cohort->idnumber,
                'members' => $DB->count_records('cohort_members', ['cohortid' => $cohort->id]),
                'visible' => (bool)$cohort->visible];
        }
        return ['result' => ['cohorts' => $list], 'summary' => '', 'undo' => null];
    }
}

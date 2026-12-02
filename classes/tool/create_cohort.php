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
 * Write tool: create a site-wide group (cohort).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_cohort extends base {

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Create a site-wide group (cohort, in German "Globale Gruppe"). The result contains its id ("$N.id").';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'name' => [PARAM_TEXT, true, 'name of the cohort'],
            'idnumber' => [PARAM_RAW_TRIMMED, false, 'optional unique ID number'],
            'description' => [PARAM_CLEANHTML, false, 'optional description'],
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
        return $this->site_cap('moodle/cohort:manage');
    }

    /**
     * Checks rights and data.
     *
     * @param array $args
     */
    protected function check(array $args): void {
        global $DB;
        require_capability('moodle/cohort:manage', \context_system::instance());
        if (!empty($args['idnumber']) && $DB->record_exists('cohort', ['idnumber' => $args['idnumber']])) {
            throw new moodle_exception('duplicateidnumber', 'cohort');
        }
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $this->check($args);
        return get_string('tool_create_cohort', 'local_fredkicommander', $args['name']);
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
        $this->check($args);
        $id = cohort_add_cohort((object)[
            'contextid' => \context_system::instance()->id,
            'name' => $args['name'],
            'idnumber' => $args['idnumber'] ?? '',
            'description' => $args['description'] ?? '',
            'descriptionformat' => FORMAT_HTML,
        ]);
        return [
            'result' => ['id' => (int)$id, 'name' => $args['name']],
            'summary' => get_string('done_create_cohort', 'local_fredkicommander', $args['name']),
            'undo' => ['id' => (int)$id],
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
        require_capability('moodle/cohort:manage', \context_system::instance());
        $cohort = $DB->get_record('cohort', ['id' => $undo['id']], '*', MUST_EXIST);
        cohort_delete_cohort($cohort);
    }
}

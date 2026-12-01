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

namespace local_fredkicommander\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_fredkicommander\logger;

/**
 * Reverts one change.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class revert extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'logid' => new external_value(PARAM_INT, 'log id'),
        ]);
    }

    /**
     * Reverts.
     *
     * @param int $logid
     * @return array
     */
    public static function execute(int $logid): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['logid' => $logid]);
        $log = $DB->get_record('local_fredkicommander_log', ['id' => $params['logid']], '*', MUST_EXIST);
        self::validate_context(\context::instance_by_id($log->contextid));
        $log = logger::revert($log->id);
        return ['ok' => true, 'message' => get_string('reverted', 'local_fredkicommander', $log->summary)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'success'),
            'message' => new external_value(PARAM_TEXT, 'message'),
        ]);
    }
}

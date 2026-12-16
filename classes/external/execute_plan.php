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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_fredkicommander\chat_context;
use local_fredkicommander\plan;

/**
 * Executes a confirmed plan.
 *
 * The plan comes back from the browser. That is safe: every step is checked
 * again against the rights of the current user before it runs.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class execute_plan extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'chat context'),
            'plan' => new external_value(PARAM_RAW, 'JSON plan'),
            'area' => new external_value(PARAM_ALPHA, 'empty for Moodle, "fredki" for the FredKI® chat', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Runs the plan.
     *
     * @param int $contextid
     * @param string $plan
     * @param string $area
     * @return array
     */
    public static function execute(int $contextid, string $plan, string $area = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'plan' => $plan, 'area' => $area]
        );
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $context = chat_context::get($params['contextid'], $params['area']);
        $steps = json_decode($params['plan'], true);
        if (!is_array($steps) || !$steps) {
            throw new \invalid_parameter_exception('empty plan');
        }
        return ['results' => plan::execute($context, $steps, $params['area'])];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'results' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'step number'),
                'tool' => new external_value(PARAM_ALPHANUMEXT, 'tool'),
                'ok' => new external_value(PARAM_BOOL, 'success'),
                'summary' => new external_value(PARAM_TEXT, 'what happened'),
                'error' => new external_value(PARAM_TEXT, 'error'),
                'logid' => new external_value(PARAM_INT, 'log id'),
                'revertible' => new external_value(PARAM_BOOL, 'can be reverted'),
                'generate' => new external_value(PARAM_INT, 'quiz questions still to be written', VALUE_DEFAULT, 0),
                'cmid' => new external_value(PARAM_INT, 'quiz for the questions', VALUE_DEFAULT, 0),
                'focus' => new external_value(PARAM_TEXT, 'topic of the questions', VALUE_DEFAULT, ''),
                'quiz' => new external_value(PARAM_TEXT, 'name of the activity', VALUE_DEFAULT, ''),
                'kind' => new external_value(PARAM_ALPHA, 'kind of contents to write', VALUE_DEFAULT, ''),
            ])),
        ]);
    }
}

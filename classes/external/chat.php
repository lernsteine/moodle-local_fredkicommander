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
use local_fredkicommander\agent;
use local_fredkicommander\chat_context;
use local_fredkicommander\plan;
use local_fredkicommander\pseudonyms;

/**
 * Sends an instruction to FredKI.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'chat context'),
            'message' => new external_value(PARAM_RAW, 'instruction'),
            'history' => new external_value(PARAM_RAW, 'JSON list of earlier messages', VALUE_DEFAULT, '[]'),
            'document' => new external_value(PARAM_RAW, 'text of an attached document', VALUE_DEFAULT, ''),
            'documentname' => new external_value(PARAM_FILE, 'name of the attached document', VALUE_DEFAULT, ''),
            'area' => new external_value(PARAM_ALPHA, 'empty for Moodle, "fredki" for the FredKI® chat', VALUE_DEFAULT, ''),
            'origincontextid' => new external_value(PARAM_INT, 'context where the chat window was opened', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Asks FredKI.
     *
     * @param int $contextid
     * @param string $message
     * @param string $history
     * @param string $document
     * @param string $documentname
     * @param string $area
     * @param int $origincontextid
     * @return array
     */
    public static function execute(
        int $contextid,
        string $message,
        string $history = '[]',
        string $document = '',
        string $documentname = '',
        string $area = '',
        int $origincontextid = 0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'message' => $message,
            'history' => $history,
            'document' => $document,
            'documentname' => $documentname,
            'area' => $area,
            'origincontextid' => $origincontextid,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $context = chat_context::get($params['contextid'], $params['area']);

        $message = \core_text::substr(trim(clean_param($params['message'], PARAM_NOTAGS)), 0, 4000);
        if ($message === '') {
            throw new \invalid_parameter_exception('empty message');
        }
        $history = json_decode($params['history'], true);
        $history = is_array($history) ? $history : [];

        $switchto = ['contextid' => 0, 'area' => ''];
        try {
            $document = clean_param($params['document'], PARAM_NOTAGS);
            $agent = new agent($context, $params['area']);
            if ($params['origincontextid']) {
                $agent->set_origin($params['origincontextid']);
            }
            $answer = $agent->ask($message, $history, $document, $params['documentname']);
            // The instruction belongs to another area of the chat (e.g. a course wish in FredKI® Setup): switch and ask
            // there once more, if the user may work in that area.
            if (!empty($answer['switch'])) {
                $target = $answer['switch'];
                $context = chat_context::get($target['contextid'], $target['area']);
                $params['area'] = $target['area'];
                $switchto = ['contextid' => (int)$context->id, 'area' => $target['area']];
                $agent = new agent($context, $target['area']);
                if ($params['origincontextid']) {
                    $agent->set_origin($params['origincontextid']);
                }
                $agent->no_switch();
                $answer = $agent->ask($message, $history, $document, $params['documentname']);
            }
        } catch (\moodle_exception $e) {
            if (
                !in_array($e->errorcode, ['agenterror', 'agenthtml', 'agentservererror', 'notconfigured',
                    'agentapikeyoff', 'fredkierror', 'fredkihtml', 'fredkiloginfailed', 'fredkifoldermissing'], true)
            ) {
                throw $e;
            }
            // Connection problems are shown as a readable answer in the chat.
            $answer = ['reply' => $e->getMessage(), 'reads' => [], 'steps' => [], 'plan' => [], 'valid' => true, 'raw' => ''];
        }

        // Carry out the plan right away if configured and every step is valid.
        $results = [];
        $executed = false;
        $allok = $answer['steps'] && !in_array(false, array_column($answer['steps'], 'ok'), true);
        if ($allok && get_config('local_fredkicommander', 'autoexecute')) {
            $results = plan::execute($context, $answer['plan'], $params['area']);
            $executed = true;
        }
        // For admins: show what the agent really sent when the answer could not be used.
        $debug = '';
        if (!$answer['valid'] && has_capability('local/fredkicommander:viewlog', \context_system::instance())) {
            $debug = \core_text::substr((string)$answer['raw'], 0, 3000);
            if ($debug === '') {
                $debug = '(empty)';
            }
        }
        return [
            'reply' => $answer['reply'],
            'reads' => $answer['reads'],
            'steps' => $answer['steps'],
            'plan' => json_encode($answer['plan'], JSON_UNESCAPED_UNICODE),
            'executed' => $executed,
            'results' => $results,
            'debug' => $debug,
            'names' => pseudonyms::names(),
            'switchto' => $switchto,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'reply' => new external_value(PARAM_RAW, 'text answer of FredKI'),
            'reads' => new external_multiple_structure(new external_value(PARAM_TEXT, 'what FredKI looked up')),
            'steps' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'step number'),
                'tool' => new external_value(PARAM_ALPHANUMEXT, 'tool'),
                'preview' => new external_value(PARAM_TEXT, 'what will happen'),
                'ok' => new external_value(PARAM_BOOL, 'allowed and valid'),
                'error' => new external_value(PARAM_TEXT, 'why not'),
            ])),
            'plan' => new external_value(PARAM_RAW, 'JSON plan to confirm'),
            'executed' => new external_value(PARAM_BOOL, 'plan was carried out right away'),
            'debug' => new external_value(PARAM_RAW, 'raw answer of the agent, only for admins and only if unusable'),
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
            'names' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'user id'),
                'name' => new external_value(PARAM_TEXT, 'full name'),
            ]), 'real names for the pseudonyms [[user:ID]] in the reply (never sent to FredKI)', VALUE_DEFAULT, []),
            'switchto' => new external_single_structure([
                'contextid' => new external_value(PARAM_INT, 'context the chat switched to (0 = no switch)'),
                'area' => new external_value(PARAM_ALPHA, 'area the chat switched to'),
            ], 'area the instruction was handed over to', VALUE_DEFAULT, ['contextid' => 0, 'area' => '']),
        ]);
    }
}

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
use local_fredkicommander\question_job;

/**
 * Contents from a document: starts the job, writes its next batch, reports its progress or stops it.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'start, status, step or stop'),
            'contextid' => new external_value(PARAM_INT, 'chat context'),
            'jobid' => new external_value(PARAM_INT, 'job (status, stop)', VALUE_DEFAULT, 0),
            'cmid' => new external_value(PARAM_INT, 'quiz (start)', VALUE_DEFAULT, 0),
            'total' => new external_value(PARAM_INT, 'questions to write (start)', VALUE_DEFAULT, 0),
            'focus' => new external_value(PARAM_TEXT, 'topic (start)', VALUE_DEFAULT, ''),
            'document' => new external_value(PARAM_RAW, 'text of the attached document (start)', VALUE_DEFAULT, ''),
            'kind' => new external_value(PARAM_ALPHA, 'questions, glossary or book (start)', VALUE_DEFAULT, 'questions'),
        ]);
    }

    /**
     * Runs the action.
     *
     * @param string $action
     * @param int $contextid
     * @param int $jobid
     * @param int $cmid
     * @param int $total
     * @param string $focus
     * @param string $document
     * @param string $kind
     * @return array
     */
    public static function execute(
        string $action,
        int $contextid,
        int $jobid = 0,
        int $cmid = 0,
        int $total = 0,
        string $focus = '',
        string $document = '',
        string $kind = 'questions'
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'action' => $action,
            'contextid' => $contextid,
            'jobid' => $jobid,
            'cmid' => $cmid,
            'total' => $total,
            'focus' => $focus,
            'document' => $document,
            'kind' => $kind,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $chat = chat_context::get($params['contextid']);
        switch ($params['action']) {
            case 'start':
                $job = question_job::start(
                    $chat,
                    $params['cmid'],
                    $params['total'],
                    $params['focus'],
                    $params['document'],
                    $params['kind']
                );
                break;
            case 'stop':
                question_job::stop($params['jobid']);
                $job = question_job::get($params['jobid']);
                break;
            case 'status':
                $job = question_job::get($params['jobid']);
                break;
            case 'step':
                // The open chat writes the next batch itself, so neither the cron nor a PHP path is needed.
                $job = question_job::get($params['jobid']);
                $timeout = max(30, (int)get_config('local_fredkicommander', 'timeout') ?: 180);
                \core_php_time_limit::raise($timeout + 60);
                question_job::step((int)$job->id, $timeout);
                $job = question_job::get($params['jobid']);
                break;
            default:
                throw new \moodle_exception('invalidarg', 'local_fredkicommander', '', 'action');
        }
        return question_job::status($job);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'jobid' => new external_value(PARAM_INT, 'job'),
            'status' => new external_value(PARAM_ALPHA, 'queued, running, stopping, stopped, done or failed'),
            'done' => new external_value(PARAM_INT, 'questions written'),
            'total' => new external_value(PARAM_INT, 'questions to write'),
            'error' => new external_value(PARAM_TEXT, 'last error'),
            'logids' => new external_multiple_structure(new external_value(PARAM_INT, 'log entry, for undo')),
            'waiting' => new external_value(PARAM_INT, 'seconds the job has been waiting for the background task'),
            'kind' => new external_value(PARAM_ALPHA, 'questions, glossary or book'),
        ]);
    }
}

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
use local_fredkicommander\agent;
use local_fredkicommander\chat_context;
use local_fredkicommander\document;
use local_fredkicommander\plan;
use local_fredkicommander\question_writer;
use local_fredkicommander\registry;

/**
 * Writes one small batch of quiz questions from the attached document and adds them to the quiz.
 *
 * The chat calls this several times (e.g. 4 x 3 questions), so every request stays short and the user sees the progress.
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
            'contextid' => new external_value(PARAM_INT, 'chat context'),
            'cmid' => new external_value(PARAM_INT, 'quiz'),
            'count' => new external_value(PARAM_INT, 'questions in this batch'),
            'batch' => new external_value(PARAM_INT, 'number of this batch, from 0', VALUE_DEFAULT, 0),
            'batches' => new external_value(PARAM_INT, 'number of batches', VALUE_DEFAULT, 1),
            'focus' => new external_value(PARAM_TEXT, 'topic', VALUE_DEFAULT, ''),
            'document' => new external_value(PARAM_RAW, 'text of the attached document', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Writes and adds the questions.
     *
     * @param int $contextid
     * @param int $cmid
     * @param int $count
     * @param int $batch
     * @param int $batches
     * @param string $focus
     * @param string $document
     * @return array
     */
    public static function execute(
        int $contextid,
        int $cmid,
        int $count,
        int $batch = 0,
        int $batches = 1,
        string $focus = '',
        string $document = ''
    ): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'cmid' => $cmid,
            'count' => $count,
            'batch' => $batch,
            'batches' => $batches,
            'focus' => $focus,
            'document' => $document,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $chat = chat_context::get($params['contextid']);
        registry::get($chat, 'add_quiz_questions'); // Checks that the user may add questions here.

        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        $count = max(1, min(question_writer::BATCH + 2, $params['count']));
        $focus = trim($params['focus']);
        [$text] = document::limit(trim(clean_param($params['document'], PARAM_NOTAGS)));
        $excerpt = '';
        if ($text !== '') {
            $words = preg_split('/[^\p{L}\p{N}_]+/u', \core_text::strtolower($focus), -1, PREG_SPLIT_NO_EMPTY);
            $words = array_values(array_filter($words, fn($w) => \core_text::strlen($w) >= 4));
            $excerpt = document::slice($text, $words, question_writer::BUDGET, $params['batch'], $params['batches']);
        }
        $existing = question_writer::existing((int)$cm->instance);
        $prompt = question_writer::prompt($excerpt, $focus, format_string($cm->name), $count, $existing, (int)$cm->id);

        $result = ['added' => 0, 'ok' => false, 'summary' => '', 'error' => '', 'logid' => 0];
        $agent = new agent($chat);
        $raw = '';
        try {
            $raw = $agent->complete($prompt);
            $questions = question_writer::parse($raw);
            if ($questions === null) {
                $again = $prompt . "\n\nYour last answer contained no questions. Write the {$count} questions now, " .
                    'in "plan" as shown. Do not ask the user.';
                $raw = $agent->complete($again);
                $questions = question_writer::parse($raw);
            }
        } catch (\moodle_exception $e) {
            $result['error'] = $e->getMessage();
            return $result;
        }
        // Administrators see the beginning of an unusable answer, to find the cause.
        $hint = has_capability('local/fredkicommander:viewlog', \context_system::instance())
            ? ' – ' . shorten_text(trim(strip_tags($raw)), 300) : '';
        if (!$questions) {
            $result['error'] = get_string('questionsunreadable', 'local_fredkicommander') . $hint;
            return $result;
        }
        $args = ['cmid' => $cm->id, 'questions' => array_slice($questions, 0, $count)];
        $steps = plan::execute($chat, [['tool' => 'add_quiz_questions', 'args' => $args]]);
        $step = reset($steps);
        $result['ok'] = (bool)$step['ok'];
        $result['error'] = $step['ok'] ? '' : (string)$step['error'] . $hint;
        $result['summary'] = (string)$step['summary'];
        $result['logid'] = (int)$step['logid'];
        if ($step['ok']) {
            $undo = json_decode((string)$DB->get_field('local_fredkicommander_log', 'undodata', ['id' => $step['logid']]), true);
            $result['added'] = count($undo['questionids'] ?? []);
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'success'),
            'added' => new external_value(PARAM_INT, 'questions added'),
            'summary' => new external_value(PARAM_TEXT, 'what happened'),
            'error' => new external_value(PARAM_TEXT, 'error'),
            'logid' => new external_value(PARAM_INT, 'log entry, for undo'),
        ]);
    }
}

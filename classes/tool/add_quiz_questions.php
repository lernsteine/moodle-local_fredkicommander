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
 * Write tool: writes questions into the question bank of a quiz and adds them to the quiz.
 *
 * Supported: multiple choice (one or several correct answers), true/false and short answer.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_quiz_questions extends base {
    /** Most questions in one step. */
    const MAXQUESTIONS = 40;

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Add questions to a quiz (cmid of a quiz, e.g. "$1.cmid" after add_activity type quiz). "questions" is a ' .
            'JSON list, each item one of: {"type":"multichoice","text":"Question?","answers":[{"text":"A","correct":true,' .
            '"feedback":"Why"},{"text":"B","correct":false}],"feedback":"Explanation"} (one or more correct answers, ' .
            '3-5 answers) | {"type":"truefalse","text":"Statement.","correct":true,"feedback":"Explanation"} | ' .
            '{"type":"shortanswer","text":"Question?","answers":["accepted answer","other accepted spelling"]}. ' .
            'With an attached document give "count" (and optional "focus") instead of "questions": Moodle writes the ' .
            'questions from the document afterwards.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id of the quiz'],
            'questions' => [self::PARAM_JSON, false, 'list of questions as described'],
            'count' => [PARAM_INT, false, 'number of questions Moodle writes from the attached document (instead of questions)'],
            'focus' => [PARAM_TEXT, false, 'topic or chapter of the document the questions are about (with count)'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('mod/quiz:manage');
    }

    /**
     * Loads the quiz and checks the rights.
     *
     * @param int $cmid
     * @return array [cm, quiz record, module context]
     */
    protected function load(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $this->get_course($cm->course);
        $context = \context_module::instance($cm->id);
        require_capability('mod/quiz:manage', $context);
        require_capability('moodle/question:add', $context);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $quiz->cmid = $cm->id;
        return [$cm, $quiz, $context];
    }

    /**
     * Checks and cleans the questions. AI models write them in many slightly different formats; all common ones are
     * understood. Questions that are still unusable are left out; an error only follows if none is usable.
     *
     * @param array $questions
     * @return array
     */
    public static function normalise(array $questions): array {
        if (self::first($questions, ['text', 'question', 'frage', 'type']) !== null) {
            $questions = [$questions]; // A single question instead of a list.
        } else if (is_array(self::first($questions, ['questions', 'fragen', 'quiz', 'items']))) {
            $questions = self::first($questions, ['questions', 'fragen', 'quiz', 'items']);
        }
        $clean = [];
        foreach (array_values($questions) as $q) {
            $item = is_array($q) ? self::question($q) : null;
            if ($item) {
                $clean[] = $item;
            }
            if (count($clean) >= self::MAXQUESTIONS) {
                break;
            }
        }
        if (!$clean) {
            throw new moodle_exception('invalidquestion', 'local_fredkicommander', '', 1);
        }
        return $clean;
    }

    /**
     * One question in the internal format, or null if it is unusable.
     *
     * @param array $q
     * @return array|null
     */
    protected static function question(array $q): ?array {
        $text = self::text(self::first($q, ['text', 'question', 'frage', 'questiontext', 'prompt', 'stem', 'title']));
        if ($text === '') {
            return null;
        }
        $type = preg_replace('~[^a-z]~', '', strtolower((string)(self::first($q, ['type', 'qtype', 'typ']) ?? '')));
        $type = ['truefalse' => 'truefalse', 'boolean' => 'truefalse', 'wahrfalsch' => 'truefalse', 'tf' => 'truefalse',
            'shortanswer' => 'shortanswer', 'short' => 'shortanswer', 'kurzantwort' => 'shortanswer'][$type] ?? 'multichoice';
        $raw = self::first($q, ['answers', 'options', 'choices', 'antworten', 'answeroptions', 'answer_options', 'alternatives']);
        $key = self::first($q, ['correct', 'correct_answer', 'correctanswer', 'correctAnswer', 'answer', 'solution',
            'richtig', 'richtige_antwort', 'loesung', 'lösung', 'correct_option', 'correctOption', 'correct_index']);
        if (!is_array($raw) && $type === 'multichoice' && $key !== null && !is_array($key) && self::bool($key) !== null) {
            $type = 'truefalse'; // A statement that is true or false.
        }
        $item = ['type' => $type, 'text' => $text, 'name' => self::text(self::first($q, ['name'])),
            'feedback' => self::text(self::first($q, ['feedback', 'explanation', 'erklaerung', 'erklärung', 'begruendung',
                'rationale', 'generalfeedback']))];
        if ($type === 'truefalse') {
            $item['correct'] = self::bool($key) ?? true;
            return $item;
        }
        if (!is_array($raw)) {
            return null;
        }
        // Answers as a list or as an object with letters as keys.
        $answers = [];
        $labels = [];
        foreach ($raw as $label => $answer) {
            $correct = null;
            $feedback = '';
            if (is_array($answer)) {
                $correct = self::bool(self::first($answer, ['correct', 'is_correct', 'isCorrect', 'iscorrect', 'right',
                    'richtig', 'true']));
                $feedback = self::text(self::first($answer, ['feedback', 'explanation', 'erklaerung', 'erklärung']));
                $answer = self::first($answer, ['text', 'answer', 'option', 'label', 'value', 'antwort', 'content']);
            }
            $answertext = self::text(is_scalar($answer) ? (string)$answer : '');
            // Remove "A) " or "1. " in front of an answer.
            $answertext = preg_replace('~^\(?[A-Ha-h1-8][\).:]\s+~u', '', $answertext);
            if ($answertext === '') {
                continue;
            }
            $answers[] = ['text' => $answertext, 'correct' => $correct ?? ($type === 'shortanswer'), 'feedback' => $feedback];
            $labels[] = is_string($label) ? strtolower(trim($label)) : null;
        }
        $answers = array_slice($answers, 0, 10);
        if (!$answers) {
            return null;
        }
        // The correct answer given beside the list: as text, letter, number or list of those.
        if ($key !== null && !array_filter($answers, fn($a) => $a['correct'])) {
            foreach ((array)$key as $one) {
                $index = self::answer_index($answers, $labels, $one);
                if ($index !== null) {
                    $answers[$index]['correct'] = true;
                }
            }
        }
        $numcorrect = count(array_filter($answers, fn($a) => $a['correct']));
        if ($type === 'multichoice' && (count($answers) < 2 || $numcorrect < 1)) {
            return null;
        }
        if ($type === 'shortanswer') {
            foreach ($answers as $i => $answer) {
                $answers[$i]['correct'] = true;
            }
        }
        $item['answers'] = $answers;
        return $item;
    }

    /**
     * Which answer a correct-answer value means: its text, its letter (A, B, ...) or its number (from 0 or 1).
     *
     * @param array $answers
     * @param array $labels keys of the answers, if they were given as {"A": "..."}
     * @param mixed $value
     * @return int|null
     */
    protected static function answer_index(array $answers, array $labels, $value): ?int {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string)$value);
        $lower = \core_text::strtolower($value);
        foreach ($answers as $i => $answer) {
            if (\core_text::strtolower($answer['text']) === $lower) {
                return $i;
            }
        }
        $short = strtolower(rtrim($value, ').:'));
        $label = array_search($short, $labels, true);
        if ($label !== false) {
            return (int)$label;
        }
        if (preg_match('~^[a-h]$~', $short)) {
            $index = ord($short) - ord('a');
            return $index < count($answers) ? $index : null;
        }
        if (preg_match('~^\d+$~', $short)) {
            $number = (int)$short;
            if ($number >= 1 && $number <= count($answers)) {
                return $number - 1;
            }
            return $number === 0 ? 0 : null;
        }
        foreach ($answers as $i => $answer) {
            if ($lower !== '' && strpos(\core_text::strtolower($answer['text']), $lower) === 0) {
                return $i;
            }
        }
        return null;
    }

    /**
     * First of several keys that exists (case-insensitive).
     *
     * @param array $data
     * @param string[] $keys
     * @return mixed
     */
    protected static function first(array $data, array $keys) {
        $lower = array_change_key_case($data, CASE_LOWER);
        foreach ($keys as $key) {
            $key = strtolower($key);
            if (array_key_exists($key, $lower) && $lower[$key] !== null && $lower[$key] !== '') {
                return $lower[$key];
            }
        }
        return null;
    }

    /**
     * Plain text of a value.
     *
     * @param mixed $value
     * @return string
     */
    protected static function text($value): string {
        return is_scalar($value) ? trim(clean_param(strip_tags((string)$value), PARAM_TEXT)) : '';
    }

    /**
     * Yes/no value, or null if the value is no such thing.
     *
     * @param mixed $value
     * @return bool|null
     */
    protected static function bool($value): ?bool {
        if (is_bool($value)) {
            return $value;
        }
        if (!is_scalar($value)) {
            return null;
        }
        $value = \core_text::strtolower(trim((string)$value));
        if (in_array($value, ['1', 'true', 'wahr', 'richtig', 'yes', 'ja', 'korrekt', 'correct', 'stimmt'], true)) {
            return true;
        }
        if (in_array($value, ['0', 'false', 'falsch', 'no', 'nein', 'wrong', 'incorrect', 'stimmt nicht'], true)) {
            return false;
        }
        return null;
    }

    /**
     * Number of questions to write from the document.
     *
     * @param array $args
     * @return int
     */
    protected static function count(array $args): int {
        $count = (int)($args['count'] ?? 0);
        return max(1, min(self::MAXQUESTIONS, $count ?: 10));
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$cm] = $this->load($args['cmid']);
        if (empty($args['questions'])) {
            return get_string('tool_generate_quiz_questions', 'local_fredkicommander', (object)[
                'count' => self::count($args), 'quiz' => format_string($cm->name)]);
        }
        $questions = self::normalise($args['questions']);
        return get_string('tool_add_quiz_questions', 'local_fredkicommander', (object)[
            'count' => count($questions), 'quiz' => format_string($cm->name)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        [$cm, $quiz, $context] = $this->load($args['cmid']);
        if (empty($args['questions'])) {
            // The questions are written afterwards, a few at a time (see external\questions).
            $count = self::count($args);
            return [
                'result' => ['cmid' => (int)$cm->id, 'generate' => $count, 'kind' => 'questions',
                    'focus' => (string)($args['focus'] ?? ''),
                    'quiz' => format_string($cm->name)],
                'summary' => get_string('done_generate_quiz_questions', 'local_fredkicommander', (object)[
                    'count' => $count, 'quiz' => format_string($cm->name)]),
                'undo' => null,
            ];
        }
        $questions = self::normalise($args['questions']);
        if (quiz_has_attempts($quiz->id)) {
            throw new moodle_exception('quizhasattempts', 'local_fredkicommander', '', format_string($quiz->name));
        }
        $category = self::category($context);
        $ids = [];
        foreach ($questions as $i => $question) {
            $ids[] = self::save_question($question, $category, $i + 1);
        }
        foreach ($ids as $id) {
            quiz_add_quiz_question($id, $quiz, 0);
        }
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $DB->set_field('quiz', 'timemodified', time(), ['id' => $quiz->id]);
        return [
            'result' => ['cmid' => (int)$cm->id, 'questions' => count($ids)],
            'summary' => get_string('done_add_quiz_questions', 'local_fredkicommander', (object)[
                'count' => count($ids), 'quiz' => format_string($cm->name)]),
            'undo' => ['cmid' => (int)$cm->id, 'questionids' => $ids],
        ];
    }

    /**
     * Default question category of the quiz (created if needed; works in Moodle 4.5 and 5.x).
     *
     * @param \context_module $context
     * @return \stdClass
     */
    protected static function category(\context_module $context): \stdClass {
        // Moodle 5 creates the category with the second argument; older versions ignore it.
        $category = question_get_default_category($context->id, true);
        if (!$category && function_exists('question_make_default_categories')) {
            $category = question_make_default_categories([$context]);
        }
        if (!$category) {
            throw new moodle_exception('invalidquestion', 'local_fredkicommander', '', 0);
        }
        return $category;
    }

    /**
     * Saves one question in the question bank.
     *
     * @param array $q normalised question
     * @param \stdClass $category
     * @param int $number
     * @return int question id
     */
    protected static function save_question(array $q, \stdClass $category, int $number): int {
        $html = fn(string $text) => ['text' => $text === '' ? '' : '<p>' . s($text) . '</p>', 'format' => FORMAT_HTML];
        $form = new \stdClass();
        $form->category = $category->id . ',' . $category->contextid;
        $form->name = $q['name'] !== '' ? $q['name'] : shorten_text($q['text'], 60);
        $form->questiontext = $html($q['text']);
        $form->generalfeedback = $html($q['feedback']);
        $form->defaultmark = 1;
        $form->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;

        if ($q['type'] === 'truefalse') {
            $form->correctanswer = $q['correct'] ? 1 : 0;
            $form->feedbacktrue = $html('');
            $form->feedbackfalse = $html('');
            $form->showstandardinstruction = 0;
            $form->penalty = 1;
        } else if ($q['type'] === 'shortanswer') {
            $form->usecase = 0;
            $form->penalty = 0.3333333;
            $form->answer = [];
            $form->fraction = [];
            $form->feedback = [];
            foreach ($q['answers'] as $answer) {
                $form->answer[] = $answer['text'];
                $form->fraction[] = '1.0';
                $form->feedback[] = $html($answer['feedback']);
            }
        } else {
            $correct = count(array_filter($q['answers'], fn($a) => $a['correct']));
            $form->single = $correct === 1 ? 1 : 0;
            $form->shuffleanswers = 1;
            $form->answernumbering = 'abc';
            $form->showstandardinstruction = 0;
            $form->shownumcorrect = 1;
            $form->penalty = 0.3333333;
            $form->correctfeedback = $html('');
            $form->partiallycorrectfeedback = $html('');
            $form->incorrectfeedback = $html('');
            $form->answer = [];
            $form->fraction = [];
            $form->feedback = [];
            foreach ($q['answers'] as $answer) {
                $form->answer[] = ['text' => $answer['text'], 'format' => FORMAT_PLAIN];
                $form->fraction[] = $answer['correct'] ? self::fraction($correct) : '0.0';
                $form->feedback[] = $html($answer['feedback']);
            }
        }
        $question = new \stdClass();
        $question->qtype = $q['type'];
        $question->createdby = 0;
        $saved = \question_bank::get_qtype($q['type'])->save_question($question, $form);
        if (empty($saved->id)) {
            throw new moodle_exception('invalidquestion', 'local_fredkicommander', '', $number);
        }
        return (int)$saved->id;
    }

    /**
     * Grade of each correct answer when several answers are correct (one of the values Moodle offers).
     *
     * @param int $correct number of correct answers
     * @return string
     */
    protected static function fraction(int $correct): string {
        $values = [1 => '1.0', 2 => '0.5', 3 => '0.3333333', 4 => '0.25', 5 => '0.2', 6 => '0.1666667', 7 => '0.1428571',
            8 => '0.125', 9 => '0.1111111', 10 => '0.1'];
        return $values[$correct] ?? '0.1';
    }

    /**
     * Reverts a change made by run(): removes the questions from the quiz and the question bank.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $cm = get_coursemodule_from_id('quiz', $undo['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        require_capability('mod/quiz:manage', $context);
        if (quiz_has_attempts($cm->instance)) {
            throw new moodle_exception('quizhasattempts', 'local_fredkicommander', '', format_string($cm->name));
        }
        $quizobj = \mod_quiz\quiz_settings::create($cm->instance);
        $structure = $quizobj->get_structure();
        $ids = array_map('intval', (array)$undo['questionids']);
        $slots = [];
        foreach ($structure->get_slots() as $slot) {
            if (in_array((int)($slot->questionid ?? 0), $ids, true)) {
                $slots[] = (int)$slot->slot;
            }
        }
        rsort($slots);
        foreach ($slots as $number) {
            $structure = \mod_quiz\quiz_settings::create($cm->instance)->get_structure();
            $structure->remove_slot($number);
        }
        foreach ($ids as $id) {
            if ($DB->record_exists('question', ['id' => $id])) {
                question_delete_question($id);
            }
        }
        \mod_quiz\quiz_settings::create($cm->instance)->get_grade_calculator()->recompute_quiz_sumgrades();
    }
}

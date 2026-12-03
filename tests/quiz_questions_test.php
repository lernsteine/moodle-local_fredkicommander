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

namespace local_fredkicommander;

/**
 * Tests of documents and quiz questions.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\document
 * @covers     \local_fredkicommander\tool\add_quiz_questions
 * @covers     \local_fredkicommander\question_writer
 */
final class quiz_questions_test extends \advanced_testcase {
    /**
     * Text of Word and PDF documents.
     */
    public function test_document(): void {
        $this->resetAfterTest();
        foreach (['sample.docx', 'sample.pdf'] as $file) {
            $text = document::extract(__DIR__ . '/fixtures/' . $file, $file);
            $this->assertStringContainsString('MBSR-Programm', $text, $file);
            $this->assertStringContainsString('Körperwahrnehmung', $text, $file);
        }
        try {
            document::extract(__DIR__ . '/fixtures/sample.docx', 'virus.exe');
            $this->fail('Unknown file types must be refused');
        } catch (\moodle_exception $e) {
            $this->assertEquals('documenttype', $e->errorcode);
        }
        [$short, $shortened] = document::limit(str_repeat('Wort ', 60000));
        $this->assertTrue($shortened);
        $this->assertEquals(document::MAXCHARS, \core_text::strlen($short));

        // Long documents: parts that fit the instruction, otherwise parts spread over the document.
        $long = '';
        for ($i = 1; $i <= 100; $i++) {
            $extra = $i == 77 ? 'Die Methodik nutzt Interviews.' : '';
            $long .= "Kapitel $i\n" . str_repeat("Allgemeiner Text zu Kapitel $i. ", 30) . $extra . "\n\n";
        }
        $spread = document::excerpt($long, [], 12000);
        $this->assertLessThanOrEqual(12000, \core_text::strlen($spread));
        $this->assertStringContainsString('Kapitel 1', $spread);
        $this->assertMatchesRegularExpression('~\[Part (8\d|9\d) of~', $spread);
        $this->assertStringContainsString('Interviews', document::excerpt($long, ['methodik'], 12000));
        $this->assertEquals('kurz', document::excerpt('kurz', [], 12000));
    }

    /**
     * A new quiz with questions in one plan, and undo.
     */
    public function test_quiz_with_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $chat = \context_course::instance($course->id);
        $questions = [
            ['type' => 'multichoice', 'text' => 'Wie lange dauert das MBSR-Programm?', 'feedback' => 'Acht Wochen.',
                'answers' => [['text' => 'Acht Wochen', 'correct' => true], ['text' => 'Zwei Wochen', 'correct' => false],
                    ['text' => 'Ein Jahr', 'correct' => false], ['text' => 'Drei Tage', 'correct' => false]]],
            ['type' => 'multichoice', 'text' => 'Welche Aussagen stimmen?', 'answers' => [
                ['text' => 'A', 'correct' => true], ['text' => 'B', 'correct' => true], ['text' => 'C', 'correct' => false]]],
            ['type' => 'truefalse', 'text' => 'Der Body-Scan dauert etwa 20 Minuten.', 'correct' => true],
            ['type' => 'shortanswer', 'text' => 'Wer entwickelte MBSR?', 'answers' => ['Jon Kabat-Zinn', 'Kabat-Zinn']],
        ];
        $results = plan::execute($chat, [
            ['tool' => 'add_activity', 'args' => ['courseid' => $course->id, 'type' => 'quiz', 'section' => 1,
                'name' => 'Achtsamkeit']],
            ['tool' => 'add_quiz_questions', 'args' => ['cmid' => '$1.cmid', 'questions' => json_encode($questions)]],
        ]);
        $this->assertTrue($results[0]['ok'], $results[0]['error']);
        $this->assertTrue($results[1]['ok'], $results[1]['error']);
        $quiz = $DB->get_record('quiz', ['course' => $course->id], '*', MUST_EXIST);
        $this->assertEquals(4, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));
        $this->assertEquals(4, (int)$quiz->sumgrades);
        $this->assertEquals(1, $DB->count_records('question', ['qtype' => 'truefalse']));
        $this->assertEquals(1, $DB->count_records('question', ['qtype' => 'shortanswer']));
        $this->assertEquals(2, $DB->count_records('qtype_multichoice_options', []));
        $this->assertEquals(1, $DB->count_records('qtype_multichoice_options', ['single' => 0]));

        $quizcmid = (int)get_coursemodule_from_instance('quiz', $quiz->id)->id;

        // Undo removes the questions again.
        logger::revert($results[1]['logid']);
        $this->assertEquals(0, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));
        $this->assertEquals(0, $DB->count_records('question', ['qtype' => 'truefalse']));

        // With an attached document the questions are written afterwards: the step only reports how many.
        $results = plan::execute($chat, [['tool' => 'add_quiz_questions', 'args' => ['cmid' => $quizcmid, 'count' => 7,
            'focus' => 'Methodik']]]);
        $this->assertTrue($results[0]['ok'], $results[0]['error']);
        $this->assertEquals(7, $results[0]['generate']);
        $this->assertEquals('Methodik', $results[0]['focus']);
        $this->assertEquals(0, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));

        // Incomplete questions are refused.
        $tool = registry::get($chat, 'add_quiz_questions');
        $cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
        try {
            $tool->preview($tool->clean_args(['cmid' => $cmid, 'questions' => [['text' => 'Ohne Antworten']]]));
            $this->fail('Incomplete questions must be refused');
        } catch (\moodle_exception $e) {
            $this->assertEquals('invalidquestion', $e->errorcode);
        }
    }

    /**
     * Answers of the model are read even with extra text around the JSON list.
     */
    public function test_question_writer_parse(): void {
        $list = '[{"type":"truefalse","text":"A","correct":true}]';
        $this->assertCount(1, question_writer::parse($list));
        $fence = str_repeat(chr(96), 3);
        $this->assertCount(1, question_writer::parse("Gern!\n" . $fence . "json\n" . $list . "\n" . $fence));
        $this->assertCount(1, question_writer::parse('{"questions":' . $list . '}'));
        $this->assertNull(question_writer::parse('Keine Fragen.'));
        // Answers in the plan format of the agent.
        $this->assertNull(question_writer::parse('{"reply": "Bitte bestätige den Plan.", "read": [], "plan": []}'));
        $plan = '{"reply":"","read":[],"plan":[{"tool":"add_quiz_questions","args":{"cmid":5,"questions":' . $list . '}}]}';
        $this->assertCount(1, question_writer::parse($plan));

        // Different formats of AI models are understood; unusable questions are left out.
        $formats = \local_fredkicommander\tool\add_quiz_questions::normalise([
            ['question' => 'Was?', 'options' => ['A) Eins', 'B) Zwei', 'C) Drei'], 'correct_answer' => 'B'],
            ['frage' => 'Was?', 'antworten' => ['A' => 'Eins', 'B' => 'Zwei'], 'richtige_antwort' => 'A'],
            ['text' => 'Was?', 'answers' => ['Eins', 'Zwei'], 'correct' => 2],
            ['text' => 'Stimmt das?', 'correct' => false],
            ['text' => 'Ohne Antworten'],
        ]);
        $this->assertCount(4, $formats);
        $this->assertTrue($formats[0]['answers'][1]['correct']);
        $this->assertEquals('Zwei', $formats[0]['answers'][1]['text']);
        $this->assertTrue($formats[1]['answers'][0]['correct']);
        $this->assertTrue($formats[2]['answers'][1]['correct']);
        $this->assertEquals('truefalse', $formats[3]['type']);

        // Every batch works on a different part of the document.
        $text = '';
        for ($i = 1; $i <= 40; $i++) {
            $text .= "Kapitel $i\n" . str_repeat("Text $i. ", 150) . "\n\n";
        }
        $first = document::slice($text, [], 7000, 0, 4);
        $last = document::slice($text, [], 7000, 3, 4);
        $this->assertStringContainsString('Kapitel 1', $first);
        $this->assertStringNotContainsString('Kapitel 35', $first);
        $this->assertStringContainsString('Kapitel 3', $last);
        $this->assertStringNotContainsString('Kapitel 1', $last);
    }
}

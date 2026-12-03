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
 * Tests of the content tools: glossary entries, book chapters, forum discussions.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\tool\content_tool
 * @covers     \local_fredkicommander\tool\add_glossary_entries
 * @covers     \local_fredkicommander\tool\add_book_chapters
 * @covers     \local_fredkicommander\tool\add_forum_discussion
 * @covers     \local_fredkicommander\content_writer
 */
final class content_tools_test extends \advanced_testcase {
    /**
     * Runs a plan and checks that every step worked.
     *
     * @param \context $chat
     * @param array $steps
     * @return array
     */
    protected function run_plan(\context $chat, array $steps): array {
        $results = plan::execute($chat, $steps);
        foreach ($results as $result) {
            $this->assertTrue($result['ok'], $result['tool'] . ': ' . $result['error']);
        }
        return $results;
    }

    /**
     * Glossary and book with contents in one plan, a forum discussion, renaming, and undo.
     */
    public function test_contents(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $chat = \context_course::instance($course->id);

        $results = $this->run_plan($chat, [
            ['tool' => 'add_activity', 'args' => ['courseid' => $course->id, 'type' => 'glossary', 'name' => 'Begriffe']],
            ['tool' => 'add_glossary_entries', 'args' => ['cmid' => '$1.cmid', 'entries' => json_encode([
                ['concept' => 'Kondratieff-Zyklus', 'definition' => 'Eine lange Konjunkturwelle von 40 bis 60 Jahren.',
                    'aliases' => ['Kondratjew-Zyklus']],
                ['term' => 'Basisinnovation', 'erklärung' => "Eine Erfindung, die eine neue Welle auslöst.\n\n- Dampfmaschine"],
                ['concept' => 'Ohne Erklärung'],
            ])]],
            ['tool' => 'add_activity', 'args' => ['courseid' => $course->id, 'type' => 'book', 'name' => 'Gezeiten']],
            ['tool' => 'add_book_chapters', 'args' => ['cmid' => '$3.cmid', 'chapters' => [
                ['title' => 'Einleitung', 'content' => "Erster Absatz.\n\nZweiter Absatz.\n\n- Punkt eins\n- Punkt zwei"],
                ['titel' => 'Die Wellen', 'inhalt' => 'Text über die Wellen.', 'subchapter' => true],
            ]]],
        ]);
        $glossary = $DB->get_record('glossary', ['course' => $course->id], '*', MUST_EXIST);
        $this->assertEquals(2, $DB->count_records('glossary_entries', ['glossaryid' => $glossary->id]));
        $this->assertEquals(1, $DB->count_records('glossary_alias', []));
        $book = $DB->get_record('book', ['course' => $course->id], '*', MUST_EXIST);
        $chapters = array_values($DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum'));
        $this->assertCount(2, $chapters);
        $this->assertEquals('Einleitung', $chapters[0]->title);
        $this->assertStringContainsString('<li>Punkt eins</li>', $chapters[0]->content);
        $this->assertEquals(1, (int)$chapters[1]->subchapter);

        // Renaming an activity through its settings.
        $bookcm = get_coursemodule_from_instance('book', $book->id);
        $this->run_plan($chat, [['tool' => 'update_activity_setting', 'args' => ['cmid' => $bookcm->id, 'field' => 'name',
            'value' => 'Gezeiten des Wandels']]]);
        $this->assertEquals('Gezeiten des Wandels', $DB->get_field('book', 'name', ['id' => $book->id]));

        // A forum discussion.
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $posted = $this->run_plan($chat, [['tool' => 'add_forum_discussion', 'args' => ['cmid' => $forum->cmid,
            'subject' => 'Willkommen', 'message' => "Hallo zusammen!\n\nViel Freude im Kurs."]]]);
        $this->assertEquals(1, $DB->count_records('forum_discussions', ['forum' => $forum->id]));

        // Undo.
        logger::revert($posted[0]['logid']);
        logger::revert($results[3]['logid']);
        logger::revert($results[1]['logid']);
        $this->assertEquals(0, $DB->count_records('forum_discussions', ['forum' => $forum->id]));
        $this->assertEquals(0, $DB->count_records('book_chapters', ['bookid' => $book->id]));
        $this->assertEquals(0, $DB->count_records('glossary_entries', ['glossaryid' => $glossary->id]));

        // With a document the entries are written in the background.
        $glossarycm = get_coursemodule_from_instance('glossary', $glossary->id);
        $generate = $this->run_plan($chat, [['tool' => 'add_glossary_entries', 'args' => ['cmid' => $glossarycm->id,
            'count' => 15]]]);
        $this->assertEquals(15, $generate[0]['generate']);
        $this->assertEquals('glossary', $generate[0]['kind']);
        $job = question_job::start($chat, $glossarycm->id, 15, '', 'Ein Text.', 'glossary');
        $this->assertEquals('glossary', $DB->get_field('local_fredkicommander_job', 'kind', ['id' => $job->id]));
    }

    /**
     * Answers of the model are read in the common forms.
     */
    public function test_parse(): void {
        $plan = '{"reply":"","read":[],"plan":[{"tool":"add_glossary_entries","args":{"cmid":3,"entries":' .
            '[{"concept":"A","definition":"B"}]}}]}';
        $this->assertCount(1, content_writer::parse('glossary', $plan));
        $this->assertCount(2, content_writer::parse('book', '[{"title":"A","content":"B"},{"title":"C","content":"D"}]'));
        $this->assertNull(content_writer::parse('book', '{"reply":"Bitte bestätigen.","read":[],"plan":[]}'));
        $this->assertStringContainsString('{"tool":"add_book_chapters"', content_writer::prompt(
            'book',
            'Text.',
            '',
            'Buch',
            1,
            ['Einleitung'],
            7
        ));
    }
}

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
 * Tests for reading the answers of FredKI®.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\agent
 */
final class agent_test extends \basic_testcase {
    /**
     * A plain JSON answer is read completely.
     */
    public function test_parse_plain_json(): void {
        $answer = agent::parse('{"reply":"Ok","read":[],"plan":[{"tool":"set_setting",' .
            '"args":{"name":"forcelogin","value":"1"}}]}');
        $this->assertSame('Ok', $answer['reply']);
        $this->assertCount(1, $answer['plan']);
        $this->assertSame('set_setting', $answer['plan'][0]['tool']);
    }

    /**
     * JSON in a code block after a reasoning block is found.
     */
    public function test_parse_fenced_json_with_reasoning(): void {
        $fence = str_repeat(chr(96), 3);
        $raw = "<think>hmm</think>\nHere:\n" . $fence . "json\n{\"reply\":\"Done\",\"read\":[{\"tool\":\"list_categories\"," .
            "\"args\":{}}]}\n" . $fence;
        $answer = agent::parse($raw);
        $this->assertSame('Done', $answer['reply']);
        $this->assertSame('list_categories', $answer['read'][0]['tool']);
        $this->assertSame([], $answer['plan']);
    }

    /**
     * Empty HTML from the endpoint counts as an empty answer.
     */
    public function test_parse_empty_html(): void {
        $answer = agent::parse('<div></div>');
        $this->assertFalse($answer['valid']);
        $this->assertSame('', agent::plain($answer['reply']));
        $this->assertSame("Hello\nWorld", agent::plain('<p>Hello</p>World'));
    }

    /**
     * Text without JSON becomes the reply and nothing is executed.
     */
    public function test_parse_text_only(): void {
        $answer = agent::parse('Just some text');
        $this->assertSame('Just some text', $answer['reply']);
        $this->assertSame([], $answer['read']);
        $this->assertSame([], $answer['plan']);
    }

    /**
     * "Ohne Inhalte", "leer" or "empty" ask for an activity without contents.
     */
    public function test_wants_empty(): void {
        $this->assertTrue(agent::wants_empty('Lege ein Buch "frisch luft" an ohne Inhalte'));
        $this->assertTrue(agent::wants_empty('Lege ein leeres Glossar an'));
        $this->assertTrue(agent::wants_empty('Create an empty book'));
        $this->assertFalse(agent::wants_empty('Lege ein Buch frisch luft an'));
        $this->assertFalse(agent::wants_empty('Buch mit 5 Kapiteln aus dem Dokument'));
    }
}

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
 * Tests for handing an instruction over to another area of the chat.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\agent
 */
final class switch_test extends \advanced_testcase {
    /**
     * An agent that answers with prepared texts instead of asking the AI model.
     *
     * @param \context $context
     * @param string[] $answers
     * @return agent
     */
    protected function agent(\context $context, array $answers): agent {
        return new class ($context, $answers) extends agent {
            /** @var string[] prepared answers */
            public $answers;
            /** @var string[] prompts sent */
            public $prompts = [];

            /**
             * Constructor.
             *
             * @param \context $context
             * @param string[] $answers
             */
            public function __construct(\context $context, array $answers) {
                parent::__construct($context);
                $this->answers = $answers;
            }

            /**
             * Answers with the next prepared text.
             *
             * @param array $messages
             * @return string
             */
            protected function call(array $messages): string {
                $this->prompts[] = $messages[0]['content'];
                return array_shift($this->answers) ?? '{"reply": "ok"}';
            }
        };
    }

    /**
     * In the course chat, a site wish is handed over to the website area; without the right it is not.
     */
    public function test_course_to_website(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursechat', 1, 'local_fredkicommander');
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $agent = $this->agent($context, ['{"switch": "website", "reply": ""}']);
        $answer = $agent->ask('Schalte die Anmeldung für Gäste aus', []);
        $this->assertEquals(\context_system::instance()->id, $answer['switch']['contextid']);
        $this->assertSame('', $answer['switch']['area']);
        $this->assertStringContainsString('"website"', $agent->prompts[0]);

        // After a hand-over FredKI may not hand over again.
        $agent = $this->agent($context, ['{"switch": "website", "reply": ""}', '{"reply": "Das geht hier nicht."}']);
        $agent->no_switch();
        $answer = $agent->ask('Schalte die Anmeldung für Gäste aus', []);
        $this->assertArrayNotHasKey('switch', $answer);
        $this->assertStringNotContainsString('Other areas of this chat', $agent->prompts[0]);

        // A trainer cannot use the website area, so it is not offered.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $agent = $this->agent($context, ['{"switch": "website", "reply": ""}', '{"reply": "Frag bitte eine Administratorin."}']);
        $this->assertArrayNotHasKey('website', $agent->switch_targets());
        $answer = $agent->ask('Schalte die Anmeldung für Gäste aus', []);
        $this->assertArrayNotHasKey('switch', $answer);
    }

    /**
     * The switch field is read from the answer.
     */
    public function test_parse_switch(): void {
        $this->assertSame('course', agent::parse('{"switch": "course", "reply": ""}')['switch']);
        $this->assertSame('', agent::parse('{"reply": "Hallo"}')['switch']);
    }
}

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

namespace filter_fredkitouring;

/**
 * Tests for the FredKI® Touring apps filter.
 *
 * @package    filter_fredkitouring
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \filter_fredkitouring\text_filter
 */
final class text_filter_test extends \advanced_testcase {
    /**
     * Stores an app in the text area of a label and returns its link.
     *
     * @param \stdClass $course
     * @param string $content
     * @return array [module context, link HTML]
     */
    protected function label_with_app(\stdClass $course, string $content): array {
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id]);
        $context = \context_module::instance($label->cmid);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_label', 'filearea' => 'intro', 'itemid' => 0,
            'filepath' => '/', 'filename' => 'vokabeln.fredki.html',
        ], $content);
        $url = \moodle_url::make_pluginfile_url($context->id, 'mod_label', 'intro', null, '/', 'vokabeln.fredki.html');
        return [$context, '<p>Vorher</p><a href="' . $url->out() . '">Vokabeln</a><p>Nachher</p>'];
    }

    /**
     * A link to an app in the same course becomes the app in a sandbox.
     */
    public function test_app_is_embedded(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        [$context, $text] = $this->label_with_app($course, '<html><body><h1>Hola & "adiós"</h1></body></html>');
        $filter = new text_filter($context, []);
        $out = $filter->filter($text);
        $this->assertStringContainsString('<iframe class="fredkiapp-frame"', $out);
        $this->assertStringContainsString('sandbox="allow-scripts', $out);
        $this->assertStringNotContainsString('allow-same-origin', $out);
        $this->assertStringContainsString('&lt;h1&gt;Hola &amp; &quot;adiós&quot;&lt;/h1&gt;', $out);
        $this->assertStringContainsString('title="Vokabeln"', $out);
        $this->assertStringContainsString('<p>Vorher</p>', $out);
        $this->assertStringContainsString('<p>Nachher</p>', $out);
    }

    /**
     * Apps of another course are not shown; texts without apps stay as they are.
     */
    public function test_other_course_and_plain_text(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        [, $text] = $this->label_with_app($other, '<html><body>Geheim</body></html>');
        $filter = new text_filter(\context_course::instance($course->id), []);
        $this->assertEquals($text, $filter->filter($text));
        $this->assertEquals('<p>Nur Text</p>', $filter->filter('<p>Nur Text</p>'));
    }

    /**
     * The course page shows apps of its activities.
     */
    public function test_course_context_sees_its_activities(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        [, $text] = $this->label_with_app($course, '<html><body>App</body></html>');
        $filter = new text_filter(\context_course::instance($course->id), []);
        $this->assertStringContainsString('fredkiapp-frame', $filter->filter($text));
    }
}

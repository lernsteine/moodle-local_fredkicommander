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

use local_fredkicommander\images;
use moodle_exception;

/**
 * Write tool: shows an image on the course page (as a text and media area), by default at the top of a section.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_image extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Show an image on the course page (text and media area with the image, stored in Moodle). ' .
            'image = "attached" (image the user attached in the chat) or a "ref" from search_images. ' .
            'Default: section 0 and position "top" (first item). Images that need credit get a credit line ' .
            'automatically. alt = short description of the image for screen readers.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'image' => [PARAM_TEXT, true, '"attached" or a ref from search_images, e.g. "openverse:abc"'],
            'section' => [PARAM_INT, false, 'section number (default 0 = general section at the top)'],
            'position' => [PARAM_ALPHA, false, '"top" (default) or "bottom" of the section'],
            'alt' => [PARAM_TEXT, false, 'short description of the image'],
            'caption' => [PARAM_TEXT, false, 'optional text below the image'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:manageactivities');
    }

    /**
     * Checks rights and the image.
     *
     * @param array $args
     * @return array [course, image description, section number]
     */
    protected function check(array $args): array {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:manageactivities', $context);
        require_capability('mod/label:addinstance', $context);
        $section = (int)($args['section'] ?? 0);
        if (!$DB->record_exists('course_sections', ['course' => $course->id, 'section' => $section])) {
            throw new moodle_exception('sectionnotfound', 'local_fredkicommander', '', $section);
        }
        return [$course, images::describe($args['image']), $section];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $image, $section] = $this->check($args);
        return get_string('tool_add_image', 'local_fredkicommander', (object)[
            'name' => $image['name'], 'course' => format_string($course->fullname),
            'section' => get_section_name($course, $section)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/filelib.php');
        $checked = $this->check($args);
        $course = $checked[0];
        $section = $checked[2];
        $image = images::load($args['image']);

        // The image goes into a draft area; Moodle moves it into the label when the label is created.
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $image['filename'],
        ], $image['content']);

        $alt = trim((string)($args['alt'] ?? '')) ?: $image['title'];
        $html = \html_writer::empty_tag('img', ['src' => '@@PLUGINFILE@@/' . rawurlencode($image['filename']),
            'alt' => $alt, 'class' => 'img-fluid', 'style' => 'width: 100%; height: auto;']);
        $below = [];
        if (!empty($args['caption'])) {
            $below[] = s($args['caption']);
        }
        if ($image['needs_credit']) {
            $below[] = \html_writer::tag('small', $image['credit']);
        }
        if ($below) {
            $html .= \html_writer::tag('p', implode('<br>', $below), ['class' => 'text-muted']);
        }
        $info = (object)[
            'modulename' => 'label',
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'name' => shorten_text($alt, 40),
            'cmidnumber' => '',
            'introeditor' => ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => $draftid],
        ];
        $result = create_module($info);
        if (($args['position'] ?? 'top') !== 'bottom') {
            $this->place_module($course, (int)$result->coursemodule, $section, 'top');
        }
        return [
            'result' => ['cmid' => (int)$result->coursemodule, 'courseid' => (int)$course->id],
            'summary' => get_string('done_add_image', 'local_fredkicommander', (object)[
                'name' => $image['title'], 'course' => format_string($course->fullname),
                'section' => get_section_name($course, $section)]),
            'undo' => ['cmid' => (int)$result->coursemodule],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $cm = get_coursemodule_from_id('', $undo['cmid'], 0, false, MUST_EXIST);
        require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
        course_delete_module($cm->id);
    }
}

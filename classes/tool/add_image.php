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
            'Default: section 0 and position "top" (first item). With "cmid" of an existing text and media area the ' .
            'image is added below its text instead. Images that need credit get a credit line automatically. ' .
            'alt = short description of the image for screen readers. Never put image refs into HTML of other tools.';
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
            'cmid' => [PARAM_INT, false, 'existing text and media area (label) to put the image into'],
            'width' => [PARAM_TEXT, false, 'displayed width: pixels like "300" or percent like "50%" (default 100%)'],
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
        if (!empty($args['cmid'])) {
            $cm = get_coursemodule_from_id('label', $args['cmid'], $course->id, false, MUST_EXIST);
            require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
            $section = (int)$DB->get_field('course_sections', 'section', ['id' => $cm->section]);
            return [$course, images::describe($args['image']), $section];
        }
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
        if (!empty($args['cmid'])) {
            $cm = get_coursemodule_from_id('label', $args['cmid'], $course->id, false, MUST_EXIST);
            return get_string('tool_add_image_into', 'local_fredkicommander', (object)[
                'name' => $image['name'], 'label' => format_string($cm->name)]);
        }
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
        $html = $this->html($image, $args);
        if (!empty($args['cmid'])) {
            return $this->into_label($course, (int)$args['cmid'], $image, $html);
        }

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
     * HTML of the image with caption and credit line.
     *
     * @param array $image loaded image
     * @param array $args
     * @return string
     */
    protected function html(array $image, array $args): string {
        $alt = trim((string)($args['alt'] ?? '')) ?: $image['title'];
        $width = empty($args['width']) ? '100%' : set_image_size::parse_width($args['width']);
        $html = \html_writer::empty_tag('img', ['src' => '@@PLUGINFILE@@/' . rawurlencode($image['filename']),
            'alt' => $alt, 'class' => 'img-fluid', 'style' => 'width: ' . $width . '; max-width: 100%; height: auto;']);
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
        return $html;
    }

    /**
     * Adds the image below the text of an existing text and media area.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param array $image
     * @param string $html
     * @return array
     */
    protected function into_label(\stdClass $course, int $cmid, array $image, string $html): array {
        global $DB;
        $cm = get_coursemodule_from_id('label', $cmid, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $label = $DB->get_record('label', ['id' => $cm->instance], '*', MUST_EXIST);
        $backup = images::backup_area($context->id, 'mod_label', 'intro', 0);
        $fs = get_file_storage();
        $filename = $image['filename'];
        if ($fs->file_exists($context->id, 'mod_label', 'intro', 0, '/', $filename)) {
            $filename = time() . '-' . $filename;
            $html = str_replace(rawurlencode($image['filename']), rawurlencode($filename), $html);
        }
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_label',
            'filearea' => 'intro',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $image['content']);
        $DB->update_record('label', (object)['id' => $label->id, 'intro' => $label->intro . $html,
            'introformat' => FORMAT_HTML, 'timemodified' => time()]);
        rebuild_course_cache($course->id, true);
        return [
            'result' => ['cmid' => (int)$cm->id, 'courseid' => (int)$course->id],
            'summary' => get_string('done_add_image_into', 'local_fredkicommander', (object)[
                'name' => $image['title'], 'label' => format_string($cm->name)]),
            'undo' => ['into' => (int)$cm->id, 'intro' => $label->intro, 'introformat' => (int)$label->introformat,
                'backupid' => $backup],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        if (!empty($undo['into'])) {
            $cm = get_coursemodule_from_id('label', $undo['into'], 0, false, MUST_EXIST);
            $context = \context_module::instance($cm->id);
            require_capability('moodle/course:manageactivities', $context);
            $DB->update_record('label', (object)['id' => $cm->instance, 'intro' => $undo['intro'],
                'introformat' => $undo['introformat'], 'timemodified' => time()]);
            images::restore_area($context->id, 'mod_label', 'intro', 0, (int)$undo['backupid']);
            rebuild_course_cache($cm->course, true);
            return;
        }
        $cm = get_coursemodule_from_id('', $undo['cmid'], 0, false, MUST_EXIST);
        require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
        course_delete_module($cm->id);
    }
}

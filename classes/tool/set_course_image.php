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
 * Write tool: sets the course image (shown in the course overview, on the dashboard and in course lists).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_course_image extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Set the course image (the picture of the course in "My courses", on the dashboard and in course lists; ' .
            'Moodle calls it "Kursbild"/"course image"). image = "attached" (image the user attached in the chat) or a ' .
            '"ref" from search_images with "needs_credit": false. Replaces the current course image. Only when the user ' .
            'explicitly asks for the course image; an image "in the course" goes onto the course page with add_image.';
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
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        global $CFG;
        return !empty($CFG->courseoverviewfileslimit) && $this->chat_cap('moodle/course:update');
    }

    /**
     * Checks rights and the image.
     *
     * @param array $args
     * @return array [course, image description]
     */
    protected function check(array $args): array {
        $course = $this->get_course($args['courseid']);
        require_capability('moodle/course:update', \context_course::instance($course->id));
        $image = images::describe($args['image']);
        if ($image['needs_credit']) {
            throw new moodle_exception('imageneedscredit', 'local_fredkicommander');
        }
        return [$course, $image];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $image] = $this->check($args);
        return get_string('tool_set_course_image', 'local_fredkicommander', (object)[
            'name' => $image['name'], 'course' => format_string($course->fullname)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$course] = $this->check($args);
        $image = images::load($args['image']);
        $context = \context_course::instance($course->id);
        $backup = images::backup_area($context->id, 'course', 'overviewfiles', 0);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'course', 'overviewfiles', 0);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'course',
            'filearea' => 'overviewfiles',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $image['filename'],
        ], $image['content']);
        self::purge($course->id);
        return [
            'result' => ['courseid' => (int)$course->id],
            'summary' => get_string('done_set_course_image', 'local_fredkicommander', (object)[
                'name' => $image['title'], 'course' => format_string($course->fullname)]),
            'undo' => ['courseid' => (int)$course->id, 'backupid' => $backup],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        $context = \context_course::instance($undo['courseid']);
        require_capability('moodle/course:update', $context);
        images::restore_area($context->id, 'course', 'overviewfiles', 0, (int)$undo['backupid']);
        self::purge((int)$undo['courseid']);
    }

    /**
     * Makes Moodle show the new image at once.
     *
     * @param int $courseid
     */
    protected static function purge(int $courseid): void {
        try {
            \cache::make('core', 'course_image')->delete($courseid);
        } catch (\Throwable $e) {
            unset($e); // The cache does not exist in every Moodle version.
        }
        rebuild_course_cache($courseid, true);
    }
}

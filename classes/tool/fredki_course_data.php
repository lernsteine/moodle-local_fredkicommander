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

use local_fredkicommander\fredki\course_data;
use moodle_exception;

/**
 * Write tool (FredKI® chat): give a course its knowledge base and transfer the course contents into it.
 *
 * Creates the activity "FredKI® course data" in the course (hidden from participants) with the knowledge base and
 * starts the transfer. Afterwards trainers can start further transfers themselves, but only into this knowledge
 * base.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_course_data extends fredki_base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Transfer the contents of a Moodle course into a knowledge base: creates the activity "FredKI® course ' .
            'data" in the course with this knowledge base (or uses the one that is there) and starts the transfer in ' .
            'the background (contents visible to participants; pages, texts, books, glossaries, files ...). Afterwards ' .
            'trainers of the course can update it themselves, but only into this knowledge base.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'id of the course ("opened_in_course" or from list_courses)'],
            'knowledgeid' => [PARAM_ALPHANUMEXT, true, 'id of the knowledge base, or "$N.id" of a new one'],
            'transfer' => [PARAM_BOOL, false, '1 = start the transfer now (default), 0 = only set up'],
        ];
    }

    /**
     * Whether the current user may use this tool.
     *
     * @return bool
     */
    public function available(): bool {
        return parent::available() && course_data::installed();
    }

    /**
     * Checks rights, server and knowledge base.
     *
     * @param array $args
     * @return array [course, knowledge base record, existing activity or null]
     */
    protected function check(array $args): array {
        $this->require_fredki();
        if (!course_data::installed()) {
            throw new moodle_exception('coursedatanotinstalled', 'local_fredkicommander');
        }
        $course = $this->get_course((int)$args['courseid']);
        require_capability('mod/fredkicourseimport:addinstance', \context_course::instance($course->id));
        course_data::check_server();
        $knowledge = $this->api()->knowledge($args['knowledgeid']);
        $existing = null;
        foreach (course_data::activities((int)$course->id) as $activity) {
            if ($activity['knowledgeid'] === $args['knowledgeid']) {
                $existing = $activity;
            }
        }
        return [$course, $knowledge, $existing];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $knowledge] = $this->check($args);
        return get_string('tool_fredki_course_data', 'local_fredkicommander', (object)[
            'course' => format_string($course->fullname), 'knowledge' => (string)$knowledge['name']]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$course, $knowledge, $existing] = $this->check($args);
        $undo = null;
        if ($existing) {
            $cmid = $existing['cmid'];
            $instance = $existing['instance'];
        } else {
            $cmid = course_data::create($course, $args['knowledgeid'], (string)$knowledge['name']);
            $instance = (int)get_coursemodule_from_id(course_data::MODULE, $cmid, 0, false, MUST_EXIST)->instance;
            $undo = ['cmid' => $cmid];
        }
        $transfer = !array_key_exists('transfer', $args) || !empty($args['transfer']);
        if ($transfer) {
            course_data::queue($instance);
        }
        $a = (object)['course' => format_string($course->fullname), 'knowledge' => (string)$knowledge['name']];
        return [
            'result' => ['cmid' => $cmid, 'courseid' => (int)$course->id],
            'summary' => get_string(
                $transfer ? 'done_fredki_course_data' : 'done_fredki_course_data_setup',
                'local_fredkicommander',
                $a
            ),
            'undo' => $undo,
        ];
    }

    /**
     * Deletes the course data activity again; it removes the contents it transferred from FredKI®.
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->require_fredki();
        $cm = get_coursemodule_from_id(course_data::MODULE, $undo['cmid'], 0, false, MUST_EXIST);
        require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
        course_delete_module($cm->id);
    }
}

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
 * Write tool: transfer the contents of a course into its knowledge base again (new, changed and deleted contents).
 *
 * Only into the knowledge base an administrator gave the course (activity "FredKI® course data"); the knowledge
 * base cannot be chosen here.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_data_sync extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Transfer the contents of the course into its FredKI® knowledge base (new, changed and deleted ' .
            'contents; runs in the background). Only possible if the course has the activity "FredKI® course data"; ' .
            'the knowledge base cannot be chosen. Use course_data_status first.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'id of the course'],
            'cmid' => [PARAM_INT, false, 'only this course data activity (if the course has several)'],
        ];
    }

    /**
     * Where the tool is offered.
     *
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM, self::SCOPE_COURSE];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return course_data::installed() && $this->chat_cap('mod/fredkicourseimport:sync');
    }

    /**
     * Not inside a database transaction (it only queues a task).
     *
     * @param array $args
     * @return bool
     */
    public function transactional(array $args): bool {
        return false;
    }

    /**
     * The activities to transfer, after checking the rights.
     *
     * @param array $args
     * @return array [course, activities]
     */
    protected function check(array $args): array {
        $course = $this->get_course((int)$args['courseid']);
        $activities = array_filter(
            course_data::activities((int)$course->id),
            fn($a) => $a['knowledgeid'] !== '' && (empty($args['cmid']) || $a['cmid'] === (int)$args['cmid'])
        );
        if (!$activities) {
            throw new moodle_exception('coursedatamissing', 'local_fredkicommander', '', format_string($course->fullname));
        }
        foreach ($activities as $activity) {
            require_capability('mod/fredkicourseimport:sync', \context_module::instance($activity['cmid']));
        }
        return [$course, $activities];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $activities] = $this->check($args);
        return get_string('tool_course_data_sync', 'local_fredkicommander', (object)[
            'course' => format_string($course->fullname),
            'knowledge' => implode(', ', array_unique(array_column($activities, 'knowledge')))]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$course, $activities] = $this->check($args);
        foreach ($activities as $activity) {
            course_data::queue($activity['instance']);
        }
        return [
            'result' => ['courseid' => (int)$course->id],
            'summary' => get_string('done_course_data_sync', 'local_fredkicommander', (object)[
                'course' => format_string($course->fullname),
                'knowledge' => implode(', ', array_unique(array_column($activities, 'knowledge')))]),
            'undo' => null,
        ];
    }
}

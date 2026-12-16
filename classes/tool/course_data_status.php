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

/**
 * Read tool: which knowledge base a course has (activity "FredKI® course data") and how far its transfer is.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_data_status extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Knowledge base of a course in FredKI® (activity "FredKI® course data") and the state of its transfer: ' .
            'documents in FredKI®, waiting, errors, last transfer and result, whether a transfer is queued, and ' .
            '"transferred_documents": the names of the documents that were transferred successfully (use this list ' .
            'when the user asks what is in the knowledge base).';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return ['courseid' => [PARAM_INT, true, 'id of the course']];
    }

    /**
     * Read tool.
     *
     * @return bool
     */
    public function is_write(): bool {
        return false;
    }

    /**
     * Where the tool is offered.
     *
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM, self::SCOPE_COURSE, self::SCOPE_FREDKI];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        if (!course_data::installed()) {
            return false;
        }
        if ($this->chat_scope() === self::SCOPE_FREDKI) {
            return has_capability(fredki_base::CAPABILITY, \context_system::instance());
        }
        return $this->chat_cap('mod/fredkicourseimport:sync');
    }

    /**
     * Readable description of the look-up.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string(
            'tool_course_data_status',
            'local_fredkicommander',
            format_string($this->get_course((int)$args['courseid'])->fullname)
        );
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $course = $this->get_course((int)$args['courseid']);
        $context = \context_course::instance($course->id);
        if ($this->chat_scope() === self::SCOPE_FREDKI) {
            require_capability(fredki_base::CAPABILITY, \context_system::instance());
        } else {
            require_capability('mod/fredkicourseimport:sync', $context);
        }
        $list = [];
        foreach (course_data::activities((int)$course->id) as $activity) {
            $list[] = ['cmid' => $activity['cmid'], 'name' => $activity['name'],
                'knowledge_base' => $activity['knowledge'], 'knowledgeid' => $activity['knowledgeid']]
                + course_data::status($activity['record'])
                + ['transferred_documents' => course_data::documents($activity['record'])];
        }
        return ['result' => [
            'course' => format_string($course->fullname),
            'course_data_activities' => $list,
            'note' => $list ? '' : 'This course has no knowledge base yet. An administrator gives it one in the ' .
                'FredKI® chat ("FredKI® Setup").',
        ], 'summary' => '', 'undo' => null];
    }
}

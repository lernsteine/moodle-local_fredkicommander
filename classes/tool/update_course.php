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

use moodle_exception;

/**
 * Write tool: change course settings.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_course extends base {

    /** Arguments => [course field, capability]. */
    const FIELDS = [
        'fullname' => ['fullname', 'moodle/course:changefullname'],
        'shortname' => ['shortname', 'moodle/course:changeshortname'],
        'summary' => ['summary', 'moodle/course:changesummary'],
        'format' => ['format', 'moodle/course:update'],
        'visible' => ['visible', 'moodle/course:visibility'],
        'startdate' => ['startdate', 'moodle/course:update'],
        'enddate' => ['enddate', 'moodle/course:update'],
        'categoryid' => ['category', 'moodle/course:changecategory'],
    ];

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Change settings of a course. Only give the fields you want to change.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'fullname' => [PARAM_TEXT, false, 'new full name'],
            'shortname' => [PARAM_TEXT, false, 'new short name'],
            'summary' => [PARAM_CLEANHTML, false, 'new summary'],
            'format' => [PARAM_PLUGIN, false, 'new course format'],
            'visible' => [PARAM_BOOL, false, '1 = visible, 0 = hidden'],
            'startdate' => [PARAM_TEXT, false, 'start date YYYY-MM-DD'],
            'enddate' => [PARAM_TEXT, false, 'end date YYYY-MM-DD'],
            'categoryid' => [PARAM_INT, false, 'move to this category (site chat only)'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:update');
    }

    /**
     * Builds the change set and checks the rights.
     *
     * @param array $args
     * @return array [course, changes (field => new), old (field => old)]
     */
    protected function changes(array $args): array {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:update', $context);
        $changes = [];
        $old = [];
        foreach (self::FIELDS as $arg => [$field, $cap]) {
            if (!array_key_exists($arg, $args)) {
                continue;
            }
            require_capability($cap, $context);
            $value = $args[$arg];
            if ($arg === 'startdate' || $arg === 'enddate') {
                $value = $this->parse_date($value);
            }
            if ($arg === 'categoryid') {
                if ($this->in_course()) {
                    throw new moodle_exception('wrongcourse', 'local_fredkicommander');
                }
                require_capability('moodle/course:changecategory', \context_coursecat::instance($value));
            }
            if ($arg === 'shortname' && $DB->record_exists_select('course', 'shortname = ? AND id <> ?', [$value, $course->id])) {
                throw new moodle_exception('shortnametaken', '', '', $value);
            }
            if ($arg === 'format' && !array_key_exists($value, \core_component::get_plugin_list('format'))) {
                throw new moodle_exception('formatnotfound', 'local_fredkicommander', '', $value);
            }
            if ((string)$course->$field !== (string)$value) {
                $changes[$field] = $value;
                $old[$field] = $course->$field;
            }
        }
        if (!$changes) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$course, $changes, $old];
    }

    /**
     * Readable list of changes.
     *
     * @param array $changes
     * @return string
     */
    protected function describe(array $changes): string {
        $parts = [];
        foreach ($changes as $field => $value) {
            if ($field === 'startdate' || $field === 'enddate') {
                $value = userdate($value, get_string('strftimedate', 'langconfig'));
            } else if ($field === 'visible') {
                $value = $value ? get_string('show') : get_string('hide');
            }
            $parts[] = $field . ' → ' . $this->short((string)$value, 60);
        }
        return implode('; ', $parts);
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $changes] = $this->changes($args);
        return get_string('tool_update_course', 'local_fredkicommander', (object)[
            'course' => format_string($course->fullname), 'changes' => $this->describe($changes)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        [$course, $changes, $old] = $this->changes($args);
        update_course((object)(['id' => $course->id] + $changes));
        return [
            'result' => ['id' => (int)$course->id] + $changes,
            'summary' => get_string('done_update_course', 'local_fredkicommander', (object)[
                'course' => format_string($course->fullname), 'changes' => $this->describe($changes)]),
            'undo' => ['id' => (int)$course->id, 'old' => $old],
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
        $context = \context_course::instance($undo['id']);
        require_capability('moodle/course:update', $context);
        update_course((object)(['id' => $undo['id']] + $undo['old']));
    }
}

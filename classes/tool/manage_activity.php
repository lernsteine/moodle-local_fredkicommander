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
 * Write tool: delete, move or duplicate an activity or resource.
 *
 * Deleted activities go to the recycle bin (if it is switched on) and can be brought back with "undo".
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manage_activity extends base {
    /** Possible actions. */
    const ACTIONS = ['delete', 'move', 'duplicate'];

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Delete, move or duplicate one activity, resource or text and media area of a course (cmid from ' .
            'course_overview). action "delete"; action "move" with "section" and "position" ("top"/"bottom") or ' .
            '"beforecmid"; action "duplicate" (the copy is placed after the original, result "$N.cmid"). ' .
            'One step per activity.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id'],
            'action' => [PARAM_ALPHA, true, 'delete, move or duplicate'],
            'section' => [PARAM_INT, false, 'move: target section number (default: the same section)'],
            'position' => [PARAM_ALPHA, false, 'move: "top" or "bottom" of the section (default bottom)'],
            'beforecmid' => [PARAM_INT, false, 'move: put it before this course module'],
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
     * Delete and duplicate use backup and restore, which manage their own transactions.
     *
     * @param array $args
     * @return bool
     */
    public function transactional(array $args): bool {
        return ($args['action'] ?? '') === 'move';
    }

    /**
     * Checks and loads the course module.
     *
     * @param array $args
     * @return array [course, cm]
     */
    protected function load(array $args): array {
        if (!in_array($args['action'], self::ACTIONS, true)) {
            throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'action');
        }
        $cm = get_coursemodule_from_id('', $args['cmid'], 0, false, MUST_EXIST);
        $course = $this->get_course($cm->course);
        $context = \context_module::instance($cm->id);
        require_capability('moodle/course:manageactivities', $context);
        if ($args['action'] === 'duplicate') {
            require_capability('moodle/backup:backuptargetimport', \context_course::instance($course->id));
            require_capability('moodle/restore:restoretargetimport', \context_course::instance($course->id));
            if (!plugin_supports('mod', $cm->modname, FEATURE_BACKUP_MOODLE2)) {
                throw new moodle_exception('duplicatenotsupported', 'local_fredkicommander', '', $cm->modname);
            }
        }
        return [$course, $cm];
    }

    /**
     * Target section number of a move.
     *
     * @param array $args
     * @param \stdClass $cm
     * @return int
     */
    protected function target_section(array $args, \stdClass $cm): int {
        global $DB;
        if (isset($args['section'])) {
            return (int)$args['section'];
        }
        if (!empty($args['beforecmid'])) {
            $before = get_coursemodule_from_id('', $args['beforecmid'], $cm->course, false, MUST_EXIST);
            return (int)$DB->get_field('course_sections', 'section', ['id' => $before->section]);
        }
        return (int)$DB->get_field('course_sections', 'section', ['id' => $cm->section]);
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, $cm] = $this->load($args);
        $a = (object)['name' => format_string($cm->name), 'course' => format_string($course->fullname), 'section' => ''];
        if ($args['action'] === 'move') {
            $a->section = get_section_name($course, $this->target_section($args, $cm));
        }
        return get_string('tool_manage_activity_' . $args['action'], 'local_fredkicommander', $a);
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
        [$course, $cm] = $this->load($args);
        $a = (object)['name' => format_string($cm->name), 'course' => format_string($course->fullname), 'section' => ''];
        switch ($args['action']) {
            case 'move':
                $before = $this->module_position($cm->id);
                $section = $this->target_section($args, $cm);
                $position = $args['position'] ?? 'bottom';
                $this->place_module($course, $cm->id, $section, $position, (int)($args['beforecmid'] ?? 0));
                $a->section = get_section_name($course, $section);
                return [
                    'result' => ['cmid' => (int)$cm->id, 'section' => $section],
                    'summary' => get_string('done_manage_activity_move', 'local_fredkicommander', $a),
                    'undo' => ['action' => 'move', 'cmid' => (int)$cm->id, 'courseid' => (int)$course->id,
                        'section' => $before['section'], 'beforecmid' => $before['beforecmid']],
                ];
            case 'duplicate':
                $copy = duplicate_module($course, get_fast_modinfo($course)->get_cm($cm->id));
                if (!$copy) {
                    throw new moodle_exception('duplicatenotsupported', 'local_fredkicommander', '', $cm->modname);
                }
                return [
                    'result' => ['cmid' => (int)$copy->id, 'courseid' => (int)$course->id],
                    'summary' => get_string('done_manage_activity_duplicate', 'local_fredkicommander', $a),
                    'undo' => ['action' => 'duplicate', 'cmid' => (int)$copy->id],
                ];
            default:
                $binid = $this->delete($course, $cm);
                $done = $binid ? 'done_manage_activity_delete' : 'done_manage_activity_deleted';
                return [
                    'result' => ['cmid' => (int)$cm->id, 'recyclebin' => $binid > 0],
                    'summary' => get_string($done, 'local_fredkicommander', $a),
                    'undo' => $binid ? ['action' => 'delete', 'courseid' => (int)$course->id, 'binid' => $binid] : null,
                ];
        }
    }

    /**
     * Deletes a course module; with the recycle bin switched on it is kept there.
     *
     * @param \stdClass $course
     * @param \stdClass $cm
     * @return int id of the item in the recycle bin (0 = none)
     */
    protected function delete(\stdClass $course, \stdClass $cm): int {
        global $DB;
        $bin = class_exists('\tool_recyclebin\course_bin') && \tool_recyclebin\course_bin::is_enabled();
        $last = $bin ? (int)$DB->get_field_sql('SELECT MAX(id) FROM {tool_recyclebin_course}') : 0;
        course_delete_module($cm->id);
        if (!$bin) {
            return 0;
        }
        $items = $DB->get_records_select(
            'tool_recyclebin_course',
            'courseid = :courseid AND module = :module AND id > :last',
            ['courseid' => $course->id, 'module' => $cm->module, 'last' => $last],
            'id DESC',
            'id',
            0,
            1
        );
        return $items ? (int)reset($items)->id : 0;
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        switch ($undo['action'] ?? '') {
            case 'move':
                $course = get_course($undo['courseid']);
                require_capability('moodle/course:manageactivities', \context_module::instance($undo['cmid']));
                $this->place_module($course, (int)$undo['cmid'], (int)$undo['section'], 'bottom', (int)$undo['beforecmid']);
                break;
            case 'duplicate':
                $cm = get_coursemodule_from_id('', $undo['cmid'], 0, false, MUST_EXIST);
                require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
                course_delete_module($cm->id);
                break;
            case 'delete':
                require_capability('tool/recyclebin:restoreitems', \context_course::instance($undo['courseid']));
                $bin = new \tool_recyclebin\course_bin($undo['courseid']);
                $bin->restore_item($bin->get_item($undo['binid']));
                break;
            default:
                throw new moodle_exception('notrevertible', 'local_fredkicommander');
        }
    }
}

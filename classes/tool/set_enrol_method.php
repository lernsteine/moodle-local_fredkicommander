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
 * Write tool: switch self enrolment or guest access of a course on or off.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_enrol_method extends base {
    /** Supported methods. */
    const METHODS = ['self', 'guest'];

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Switch self enrolment ("self") or guest access ("guest") of a course on or off, optionally with ' .
            'an enrolment key or guest password. Use an empty key to remove it.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'method' => [PARAM_ALPHA, true, '"self" or "guest"'],
            'enabled' => [PARAM_BOOL, true, '1 = on, 0 = off'],
            'key' => [PARAM_RAW_TRIMMED, false, 'enrolment key / guest password; leave out to keep it'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:enrolconfig');
    }

    /**
     * Checks and loads the data.
     *
     * @param array $args
     * @return array [course, plugin, instance or null]
     */
    protected function load(array $args): array {
        global $DB;
        if (!in_array($args['method'], self::METHODS, true)) {
            throw new moodle_exception('typenotsupported', 'local_fredkicommander', '', $args['method']);
        }
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:enrolconfig', $context);
        require_capability('enrol/' . $args['method'] . ':config', $context);
        if (!enrol_is_enabled($args['method'])) {
            throw new moodle_exception('enrolmethoddisabled', 'local_fredkicommander', '', $args['method']);
        }
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => $args['method']], '*', IGNORE_MULTIPLE);
        return [$course, enrol_get_plugin($args['method']), $instance ?: null];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course] = $this->load($args);
        return get_string(
            $args['enabled'] ? 'tool_enrolmethod_on' : 'tool_enrolmethod_off',
            'local_fredkicommander',
            (object)['method' => get_string('pluginname', 'enrol_' . $args['method']), 'course' => format_string($course->fullname)]
        );
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $DB;
        [$course, $plugin, $instance] = $this->load($args);
        $created = false;
        if (!$instance) {
            if (!$args['enabled']) {
                throw new moodle_exception('nochanges', 'local_fredkicommander');
            }
            $id = $plugin->add_default_instance($course);
            if (!$id) {
                $id = $plugin->add_instance($course);
            }
            $instance = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
            $created = true;
        }
        $old = ['status' => (int)$instance->status, 'password' => (string)$instance->password];
        $plugin->update_status($instance, $args['enabled'] ? ENROL_INSTANCE_ENABLED : ENROL_INSTANCE_DISABLED);
        if (array_key_exists('key', $args)) {
            $DB->set_field('enrol', 'password', $args['key'], ['id' => $instance->id]);
        }
        $a = (object)['method' => get_string('pluginname', 'enrol_' . $args['method']),
            'course' => format_string($course->fullname)];
        return [
            'result' => ['instanceid' => (int)$instance->id, 'courseid' => (int)$course->id],
            'summary' => get_string(
                $args['enabled'] ? 'done_enrolmethod_on' : 'done_enrolmethod_off',
                'local_fredkicommander',
                $a
            ),
            'undo' => ['instanceid' => (int)$instance->id, 'created' => $created, 'old' => $old],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $undo['instanceid']], '*', MUST_EXIST);
        require_capability('moodle/course:enrolconfig', \context_course::instance($instance->courseid));
        $plugin = enrol_get_plugin($instance->enrol);
        if (!empty($undo['created'])) {
            $plugin->delete_instance($instance);
            return;
        }
        $plugin->update_status($instance, $undo['old']['status']);
        $DB->set_field('enrol', 'password', $undo['old']['password'], ['id' => $instance->id]);
    }
}

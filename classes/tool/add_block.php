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
 * Write tool: add a block to a course page.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_block extends base {
    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Add a block to the course page, e.g. "calendar_upcoming", "activity_modules", "html", "fredkitheagent", ' .
            '"fredkiflexagent". Give the technical name or the name shown in Moodle (e.g. "Flex Agent"); Moodle finds ' .
            'the installed block.';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'block' => [PARAM_TEXT, true, 'block name (technical or as shown in Moodle)'],
            'region' => [PARAM_ALPHANUMEXT, false, 'block region, default "side-pre"'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/site:manageblocks');
    }

    /**
     * Prepares a course page and checks that the block may be added.
     *
     * @param array $args
     * @return array [course, moodle_page]
     */
    protected function check(array $args): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/blocklib.php');
        $name = $this->resolve($args['block']);
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        require_capability('moodle/site:manageblocks', $context);
        if (!$DB->record_exists('block', ['name' => $name, 'visible' => 1]) || !($block = block_instance($name))) {
            throw new moodle_exception('pluginnotfound', 'local_fredkicommander', '', 'block_' . $name);
        }
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        if (!blocks_name_allowed_in_format($name, $page->pagetype) || !$block->user_can_addto($page)) {
            throw new moodle_exception('blocknotallowed', 'local_fredkicommander', '', $name);
        }
        if (
            !$block->instance_allow_multiple()
                && $DB->record_exists('block_instances', ['parentcontextid' => $context->id, 'blockname' => $name])
        ) {
            throw new moodle_exception('blockexists', 'local_fredkicommander', '', $name);
        }
        return [$course, $page, $name];
    }

    /**
     * Finds the installed block meant by a name: technical name ("fredkiflexagent", "block_html") or the name
     * shown in Moodle ("FredKI® Flex Agent"), also shortened ("FlexAgent", "Flex Agent").
     *
     * @param string $wanted
     * @return string technical name without "block_"
     */
    protected function resolve(string $wanted): string {
        global $DB;
        $norm = fn(string $text) => preg_replace('/[^a-z0-9]/', '', \core_text::strtolower(
            preg_replace('/^block_/i', '', trim($text))
        ));
        $key = $norm($wanted);
        $names = $DB->get_fieldset_select('block', 'name', 'visible = 1');
        $exact = [];
        $partial = [];
        foreach ($names as $name) {
            $keys = [$norm($name), $norm($this->blockname($name))];
            if (in_array($key, $keys, true)) {
                $exact[] = $name;
            } else if (\core_text::strlen($key) >= 4) {
                foreach ($keys as $candidate) {
                    if ($candidate !== '' && (strpos($candidate, $key) !== false || strpos($key, $candidate) !== false)) {
                        $partial[] = $name;
                        break;
                    }
                }
            }
        }
        $found = $exact ?: array_values(array_unique($partial));
        if (count($found) === 1) {
            return $found[0];
        }
        // Not found or not clear: name the candidates, so FredKI® can choose.
        $list = array_map(fn($n) => $n . ' (' . $this->blockname($n) . ')', $found ?: $names);
        throw new moodle_exception('blocknotfound', 'local_fredkicommander', '', (object)[
            'block' => s($wanted), 'list' => implode(', ', array_slice($list, 0, 40))]);
    }

    /**
     * Readable block name.
     *
     * @param string $name
     * @return string
     */
    protected function blockname(string $name): string {
        if (get_string_manager()->string_exists('pluginname', 'block_' . $name)) {
            return get_string('pluginname', 'block_' . $name);
        }
        return $name;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$course, , $name] = $this->check($args);
        return get_string('tool_add_block', 'local_fredkicommander', (object)[
            'block' => $this->blockname($name), 'course' => format_string($course->fullname)]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $DB;
        [$course, $page, $name] = $this->check($args);
        $context = \context_course::instance($course->id);
        $region = $args['region'] ?? 'side-pre';
        $page->blocks->add_region($region, false); // Theme regions are not loaded outside a page request.
        $page->blocks->add_block($name, $region, 0, false, 'course-view-*');
        $id = (int)$DB->get_field_sql(
            'SELECT MAX(id) FROM {block_instances} WHERE parentcontextid = ? AND blockname = ?',
            [$context->id, $name]
        );
        return [
            'result' => ['blockinstanceid' => $id, 'courseid' => (int)$course->id],
            'summary' => get_string('done_add_block', 'local_fredkicommander', (object)[
                'block' => $this->blockname($name), 'course' => format_string($course->fullname)]),
            'undo' => ['id' => $id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/blocklib.php');
        $instance = $DB->get_record('block_instances', ['id' => $undo['id']], '*', MUST_EXIST);
        require_capability('moodle/site:manageblocks', \context::instance_by_id($instance->parentcontextid));
        blocks_delete_instance($instance);
    }
}

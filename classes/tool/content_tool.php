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
 * Base of tools that add contents to an activity (glossary entries, book chapters, ...).
 *
 * The contents can be given directly, or ("count") be written afterwards from the attached document in the
 * background, a few at a time (see \local_fredkicommander\question_job).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class content_tool extends base {
    /** Most items in one step. */
    const MAXITEMS = 40;

    /**
     * Type of the activity (e.g. "glossary").
     *
     * @return string
     */
    abstract public static function modname(): string;

    /**
     * Kind of content for background jobs (e.g. "glossary").
     *
     * @return string
     */
    abstract public static function kind(): string;

    /**
     * Name of the list parameter (e.g. "entries").
     *
     * @return string
     */
    abstract public static function itemkey(): string;

    /**
     * Capabilities needed in the module context.
     *
     * @return string[]
     */
    abstract protected function capabilities(): array;

    /**
     * Checks and cleans the items; unusable items are left out.
     *
     * @param array $items
     * @return array
     */
    abstract public static function normalise(array $items): array;

    /**
     * Adds the items.
     *
     * @param \stdClass $cm
     * @param \stdClass $instance
     * @param \context_module $context
     * @param array $items normalised
     * @return array ids of the new items
     */
    abstract protected function add(\stdClass $cm, \stdClass $instance, \context_module $context, array $items): array;

    /**
     * Removes items added by add().
     *
     * @param \stdClass $cm
     * @param \stdClass $instance
     * @param \context_module $context
     * @param array $ids
     */
    abstract protected function remove(\stdClass $cm, \stdClass $instance, \context_module $context, array $ids): void;

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id of the ' . static::modname()],
            static::itemkey() => [self::PARAM_JSON, false, 'list of items as described'],
            'count' => [PARAM_INT, false, 'number of items Moodle writes from the attached document (instead of the list)'],
            'focus' => [PARAM_TEXT, false, 'topic or chapter of the document (with count)'],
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
     * Loads the activity and checks the rights.
     *
     * @param int $cmid
     * @return array [cm, instance, context]
     */
    protected function load(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id(static::modname(), $cmid, 0, false, MUST_EXIST);
        $this->get_course($cm->course);
        $context = \context_module::instance($cm->id);
        foreach ($this->capabilities() as $capability) {
            require_capability($capability, $context);
        }
        $instance = $DB->get_record(static::modname(), ['id' => $cm->instance], '*', MUST_EXIST);
        return [$cm, $instance, $context];
    }

    /**
     * Number of items to write from the document.
     *
     * @param array $args
     * @return int
     */
    protected static function count(array $args): int {
        $count = (int)($args['count'] ?? 0);
        return max(1, min(static::MAXITEMS, $count ?: 10));
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$cm] = $this->load($args['cmid']);
        $a = (object)['activity' => format_string($cm->name),
            'kind' => get_string('kind' . static::kind(), 'local_fredkicommander')];
        if (empty($args[static::itemkey()])) {
            $a->count = self::count($args);
            return get_string('tool_generate_content', 'local_fredkicommander', $a);
        }
        $a->count = count(static::normalise($args[static::itemkey()]));
        return get_string('tool_add_content', 'local_fredkicommander', $a);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$cm, $instance, $context] = $this->load($args['cmid']);
        $a = (object)['activity' => format_string($cm->name),
            'kind' => get_string('kind' . static::kind(), 'local_fredkicommander')];
        if (empty($args[static::itemkey()])) {
            $a->count = self::count($args);
            return [
                'result' => ['cmid' => (int)$cm->id, 'generate' => $a->count, 'kind' => static::kind(),
                    'focus' => (string)($args['focus'] ?? ''), 'quiz' => $a->activity],
                'summary' => get_string('done_generate_content', 'local_fredkicommander', $a),
                'undo' => null,
            ];
        }
        $items = static::normalise($args[static::itemkey()]);
        $ids = $this->add($cm, $instance, $context, $items);
        rebuild_course_cache($cm->course, true);
        $a->count = count($ids);
        return [
            'result' => ['cmid' => (int)$cm->id, 'items' => count($ids)],
            'summary' => get_string('done_add_content', 'local_fredkicommander', $a),
            'undo' => ['cmid' => (int)$cm->id, 'ids' => $ids],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        [$cm, $instance, $context] = $this->load((int)$undo['cmid']);
        $this->remove($cm, $instance, $context, array_map('intval', (array)$undo['ids']));
        rebuild_course_cache($cm->course, true);
    }

    /**
     * First of several keys that exists (case-insensitive).
     *
     * @param array $data
     * @param string[] $keys
     * @return mixed
     */
    protected static function first(array $data, array $keys) {
        $lower = array_change_key_case($data, CASE_LOWER);
        foreach ($keys as $key) {
            $key = strtolower($key);
            if (array_key_exists($key, $lower) && $lower[$key] !== null && $lower[$key] !== '') {
                return $lower[$key];
            }
        }
        return null;
    }

    /**
     * Plain text of a value.
     *
     * @param mixed $value
     * @return string
     */
    protected static function text($value): string {
        return is_scalar($value) ? trim(clean_param(strip_tags((string)$value), PARAM_TEXT)) : '';
    }

    /**
     * Long text of a value, line breaks kept.
     *
     * @param mixed $value
     * @return string
     */
    protected static function longtext($value): string {
        if (is_array($value)) {
            $value = implode("\n\n", array_filter(array_map(fn($v) => is_scalar($v) ? (string)$v : '', $value)));
        }
        if (!is_scalar($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", strip_tags((string)$value));
        return trim(clean_param($value, PARAM_RAW_TRIMMED));
    }

    /**
     * Simple HTML from plain text: paragraphs, lists ("- ") and headings ("## ").
     *
     * @param string $text
     * @return string
     */
    public static function html(string $text): string {
        $html = '';
        foreach (preg_split('~\n\s*\n~', trim($text)) as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn($l) => $l !== ''));
            if (!$lines) {
                continue;
            }
            if (count(array_filter($lines, fn($l) => preg_match('~^[-*•]\s+~u', $l))) === count($lines)) {
                $html .= '<ul>' . implode('', array_map(
                    fn($l) => '<li>' . s(preg_replace('~^[-*•]\s+~u', '', $l)) . '</li>',
                    $lines
                )) . '</ul>';
            } else if (count($lines) === 1 && preg_match('~^#{1,4}\s+(.+)$~u', $lines[0], $m)) {
                $html .= '<h4>' . s(trim($m[1], '# ')) . '</h4>';
            } else {
                $html .= '<p>' . implode('<br>', array_map('s', $lines)) . '</p>';
            }
        }
        return $html;
    }
}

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
 * Write tool: adds entries (term and definition) to a glossary.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_glossary_entries extends content_tool {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Add entries to a glossary (cmid of a glossary, e.g. "$1.cmid" after add_activity type glossary). "entries" ' .
            'is a JSON list of {"concept":"Term","definition":"Clear explanation in 2-4 sentences.","aliases":["Other ' .
            'name"]}. With an attached document give "count" (and optional "focus") instead: Moodle writes the entries ' .
            'from the document afterwards.';
    }

    /**
     * Type of the activity.
     *
     * @return string
     */
    public static function modname(): string {
        return 'glossary';
    }

    /**
     * Kind of content.
     *
     * @return string
     */
    public static function kind(): string {
        return 'glossary';
    }

    /**
     * Name of the list parameter.
     *
     * @return string
     */
    public static function itemkey(): string {
        return 'entries';
    }

    /**
     * Capabilities needed.
     *
     * @return string[]
     */
    protected function capabilities(): array {
        return ['mod/glossary:write', 'mod/glossary:manageentries'];
    }

    /**
     * Checks and cleans the entries.
     *
     * @param array $items
     * @return array
     */
    public static function normalise(array $items): array {
        if (self::first($items, ['concept', 'term', 'begriff']) !== null) {
            $items = [$items];
        } else if (is_array(self::first($items, ['entries', 'eintraege', 'einträge', 'items', 'terms']))) {
            $items = self::first($items, ['entries', 'eintraege', 'einträge', 'items', 'terms']);
        }
        $clean = [];
        foreach (array_values($items) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $concept = self::text(self::first($item, ['concept', 'term', 'begriff', 'name', 'title', 'stichwort']));
            $definition = self::longtext(self::first($item, ['definition', 'description', 'erklaerung', 'erklärung',
                'beschreibung', 'text', 'explanation', 'content']));
            if ($concept === '' || $definition === '') {
                continue;
            }
            $aliases = self::first($item, ['aliases', 'alias', 'synonyms', 'synonyme']);
            $aliases = array_values(array_filter(array_map([self::class, 'text'], is_array($aliases) ? $aliases
                : preg_split('~[,;\n]~', (string)$aliases))));
            $clean[] = ['concept' => \core_text::substr($concept, 0, 255), 'definition' => $definition,
                'aliases' => $aliases];
            if (count($clean) >= self::MAXITEMS) {
                break;
            }
        }
        if (!$clean) {
            throw new moodle_exception('invalidcontent', 'local_fredkicommander');
        }
        return $clean;
    }

    /**
     * Adds the entries.
     *
     * @param \stdClass $cm
     * @param \stdClass $instance
     * @param \context_module $context
     * @param array $items
     * @return array
     */
    protected function add(\stdClass $cm, \stdClass $instance, \context_module $context, array $items): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/glossary/lib.php');
        require_once($CFG->libdir . '/filelib.php');
        $course = get_course($cm->course);
        $ids = [];
        foreach ($items as $item) {
            $entry = (object)[
                'id' => 0,
                'concept' => $item['concept'],
                'definition_editor' => ['text' => self::html($item['definition']), 'format' => FORMAT_HTML,
                    'itemid' => file_get_unused_draft_itemid()],
                'aliases' => implode("\n", $item['aliases']),
                'categories' => [],
            ];
            $saved = glossary_edit_entry($entry, $course, $cm, $instance, $context);
            $ids[] = (int)$saved->id;
        }
        return $ids;
    }

    /**
     * Removes entries.
     *
     * @param \stdClass $cm
     * @param \stdClass $instance
     * @param \context_module $context
     * @param array $ids
     */
    protected function remove(\stdClass $cm, \stdClass $instance, \context_module $context, array $ids): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/glossary/lib.php');
        $course = get_course($cm->course);
        foreach ($ids as $id) {
            $entry = $DB->get_record('glossary_entries', ['id' => $id, 'glossaryid' => $instance->id]);
            if ($entry) {
                mod_glossary_delete_entry($entry, $instance, $cm, $context, $course);
            }
        }
    }
}

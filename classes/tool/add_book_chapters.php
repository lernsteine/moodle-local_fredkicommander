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
 * Write tool: adds chapters (title and text) to a book.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_book_chapters extends content_tool {
    /** Most chapters in one step. */
    const MAXITEMS = 30;

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Add chapters to a book (cmid of a book, e.g. "$1.cmid" after add_activity type book). "chapters" is a ' .
            'JSON list of {"title":"Chapter title","content":"Text with paragraphs separated by empty lines, lists with ' .
            '\"- \"","subchapter":false}. With an attached document give "count" (and optional "focus") instead: Moodle ' .
            'writes the chapters from the document afterwards.';
    }

    /**
     * Type of the activity.
     *
     * @return string
     */
    public static function modname(): string {
        return 'book';
    }

    /**
     * Kind of content.
     *
     * @return string
     */
    public static function kind(): string {
        return 'book';
    }

    /**
     * Name of the list parameter.
     *
     * @return string
     */
    public static function itemkey(): string {
        return 'chapters';
    }

    /**
     * Capabilities needed.
     *
     * @return string[]
     */
    protected function capabilities(): array {
        return ['mod/book:edit'];
    }

    /**
     * Checks and cleans the chapters.
     *
     * @param array $items
     * @return array
     */
    public static function normalise(array $items): array {
        if (self::first($items, ['title', 'titel', 'content']) !== null) {
            $items = [$items];
        } else if (is_array(self::first($items, ['chapters', 'kapitel', 'items', 'pages']))) {
            $items = self::first($items, ['chapters', 'kapitel', 'items', 'pages']);
        }
        $clean = [];
        foreach (array_values($items) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = self::text(self::first($item, ['title', 'titel', 'name', 'heading', 'ueberschrift', 'überschrift']));
            $content = self::longtext(self::first($item, ['content', 'text', 'inhalt', 'body', 'paragraphs', 'absaetze']));
            if ($title === '' || $content === '') {
                continue;
            }
            $sub = self::first($item, ['subchapter', 'unterkapitel']);
            $clean[] = ['title' => \core_text::substr($title, 0, 255), 'content' => $content,
                'subchapter' => $sub === true || in_array(strtolower((string)$sub), ['1', 'true', 'yes', 'ja'], true)];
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
     * Adds the chapters at the end of the book.
     *
     * @param \stdClass $cm
     * @param \stdClass $instance
     * @param \context_module $context
     * @param array $items
     * @return array
     */
    protected function add(\stdClass $cm, \stdClass $instance, \context_module $context, array $items): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/book/locallib.php');
        $ids = [];
        $pagenum = (int)$DB->get_field_sql('SELECT MAX(pagenum) FROM {book_chapters} WHERE bookid = ?', [$instance->id]);
        foreach ($items as $i => $item) {
            $now = time();
            $chapter = (object)[
                'bookid' => $instance->id,
                'pagenum' => ++$pagenum,
                // The first page of a book cannot be a subchapter.
                'subchapter' => ($item['subchapter'] && $pagenum > 1) ? 1 : 0,
                'title' => $item['title'],
                'content' => self::html($item['content']),
                'contentformat' => FORMAT_HTML,
                'hidden' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
                'importsrc' => '',
            ];
            $chapter->id = $DB->insert_record('book_chapters', $chapter);
            \mod_book\event\chapter_created::create_from_chapter($instance, $context, $chapter)->trigger();
            $ids[] = (int)$chapter->id;
        }
        $DB->set_field('book', 'revision', $instance->revision + 1, ['id' => $instance->id]);
        book_preload_chapters($instance);
        return $ids;
    }

    /**
     * Removes chapters.
     *
     * @param \stdClass $cm
     * @param \stdClass $instance
     * @param \context_module $context
     * @param array $ids
     */
    protected function remove(\stdClass $cm, \stdClass $instance, \context_module $context, array $ids): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/book/locallib.php');
        foreach ($ids as $id) {
            $chapter = $DB->get_record('book_chapters', ['id' => $id, 'bookid' => $instance->id]);
            if ($chapter) {
                $DB->delete_records('book_chapters', ['id' => $chapter->id]);
                \mod_book\event\chapter_deleted::create_from_chapter($instance, $context, $chapter)->trigger();
            }
        }
        $DB->set_field('book', 'revision', $instance->revision + 1, ['id' => $instance->id]);
        book_preload_chapters($instance);
    }
}

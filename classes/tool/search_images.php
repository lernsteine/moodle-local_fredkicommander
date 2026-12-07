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

use local_fredkicommander\images;

/**
 * Read tool: searches free licensed images (Openverse). Only offered if the administrator switched it on.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_images extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Search free licensed images (Openverse, else Wikimedia Commons) for a course. query = 1-4 English ' .
            'words describing the picture (e.g. "economics market", "classroom books"), never names of people. ' .
            'free_only = true for a course image (only images without credit duty). Returns images with "ref" for ' .
            'set_course_image or add_image.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'query' => [PARAM_TEXT, true, 'search words in English'],
            'free_only' => [PARAM_BOOL, false, 'only CC0/public domain images (needed for the course image)'],
            'count' => [PARAM_INT, false, 'number of images, 1-8 (default 5)'],
        ];
    }

    /**
     * A read tool.
     *
     * @return bool
     */
    public function is_write(): bool {
        return false;
    }

    /**
     * Only if switched on and the user may change course contents.
     *
     * @return bool
     */
    public function available(): bool {
        return images::search_enabled() && ($this->chat_cap('moodle/course:manageactivities')
            || $this->chat_cap('moodle/course:update'));
    }

    /**
     * Readable description.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        return get_string('tool_search_images', 'local_fredkicommander', s($args['query']));
    }

    /**
     * Runs the search.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $free = !empty($args['free_only']);
        $count = (int)($args['count'] ?? 5) ?: 5;
        $found = images::search($args['query'], $free, $count);
        // Nothing found for several words: try again with fewer words.
        $words = preg_split('~\s+~u', trim($args['query']), -1, PREG_SPLIT_NO_EMPTY);
        while (!$found && count($words) > 1) {
            array_pop($words);
            $found = images::search(implode(' ', $words), $free, $count);
        }
        return ['result' => ['images' => $found, 'note' => $found ? 'Choose the image whose title fits best.' :
            'Nothing found: try other or fewer English words.'], 'summary' => '', 'undo' => null];
    }
}

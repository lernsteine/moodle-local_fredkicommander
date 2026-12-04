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

namespace local_fredkicommander;

/**
 * Pseudonyms for names in reports: FredKI® only sees "[[user:ID]]", the chat shows the real name again.
 *
 * Reports contain times, grades and completion of single people. With pseudonyms these figures reach the AI server
 * without names; the names a report used in this request are sent to the browser only.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pseudonyms {
    /** @var array names of this request: id => name */
    protected static $names = [];

    /**
     * Whether names in reports are replaced by pseudonyms.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return get_config('local_fredkicommander', 'pseudonymise') !== '0';
    }

    /**
     * Name of a user as FredKI® may see it.
     *
     * @param \stdClass $user with the name fields
     * @return string
     */
    public static function name(\stdClass $user): string {
        $name = fullname($user);
        if (!self::enabled()) {
            return $name;
        }
        self::$names[(int)$user->id] = $name;
        return '[[user:' . (int)$user->id . ']]';
    }

    /**
     * Names used in this request, for the browser.
     *
     * @return array list of ['id' => int, 'name' => string]
     */
    public static function names(): array {
        $list = [];
        foreach (self::$names as $id => $name) {
            $list[] = ['id' => $id, 'name' => $name];
        }
        return $list;
    }

    /**
     * Forgets the names (e.g. between tests).
     */
    public static function reset(): void {
        self::$names = [];
    }
}

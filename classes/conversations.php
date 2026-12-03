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

use moodle_exception;

/**
 * Chat history (Chronik): conversations are stored per user and per place (site or course).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversations {
    /** Conversations kept per user and place; older ones are deleted. */
    const KEEP = 50;
    /** Maximum size of one conversation in bytes. */
    const MAXSIZE = 1500000;

    /**
     * Conversations of the current user in a context, newest first.
     *
     * @param int $contextid
     * @return array
     */
    public static function list(int $contextid): array {
        global $DB, $USER;
        $params = ['userid' => $USER->id, 'contextid' => $contextid];
        $records = $DB->get_records(
            'local_fredkicommander_conv',
            $params,
            'timemodified DESC',
            'id, title, timemodified',
            0,
            self::KEEP
        );
        $list = [];
        foreach ($records as $record) {
            $list[] = ['id' => (int)$record->id, 'title' => $record->title, 'timemodified' => (int)$record->timemodified];
        }
        return $list;
    }

    /**
     * Loads one conversation of the current user.
     *
     * @param int $id
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB, $USER;
        return $DB->get_record('local_fredkicommander_conv', ['id' => $id, 'userid' => $USER->id], '*', MUST_EXIST);
    }

    /**
     * Creates or updates a conversation of the current user.
     *
     * @param int $id 0 for a new conversation
     * @param int $contextid
     * @param string $data JSON
     * @return int id
     */
    public static function save(int $id, int $contextid, string $data): int {
        global $DB, $USER;
        if (strlen($data) > self::MAXSIZE) {
            throw new moodle_exception('conversationtoolarge', 'local_fredkicommander');
        }
        $decoded = json_decode($data, true);
        if (!is_array($decoded) || !isset($decoded['entries']) || !is_array($decoded['entries'])) {
            throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'data');
        }
        $title = '';
        foreach ($decoded['entries'] as $entry) {
            if (is_array($entry) && ($entry['t'] ?? '') === 'user' && isset($entry['text'])) {
                $title = shorten_text(trim(clean_param((string)$entry['text'], PARAM_TEXT)), 80);
                break;
            }
        }
        $now = time();
        if ($id) {
            $record = self::get($id);
            $record->title = $title;
            $record->data = $data;
            $record->timemodified = $now;
            $DB->update_record('local_fredkicommander_conv', $record);
            return (int)$record->id;
        }
        $record = (object)['userid' => $USER->id, 'contextid' => $contextid, 'title' => $title, 'data' => $data,
            'timecreated' => $now, 'timemodified' => $now];
        $id = $DB->insert_record('local_fredkicommander_conv', $record);
        self::prune($contextid);
        return (int)$id;
    }

    /**
     * Deletes one conversation of the current user.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $record = self::get($id);
        $DB->delete_records('local_fredkicommander_conv', ['id' => $record->id]);
    }

    /**
     * Keeps only the newest conversations of the current user in a context.
     *
     * @param int $contextid
     */
    protected static function prune(int $contextid): void {
        global $DB, $USER;
        $sql = 'SELECT id FROM {local_fredkicommander_conv}
                 WHERE userid = :userid AND contextid = :contextid
              ORDER BY timemodified DESC, id DESC';
        $ids = $DB->get_fieldset_sql($sql, ['userid' => $USER->id, 'contextid' => $contextid]);
        $old = array_slice($ids, self::KEEP);
        if ($old) {
            $DB->delete_records_list('local_fredkicommander_conv', 'id', $old);
        }
    }
}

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

use context;
use moodle_exception;

/**
 * Change log and undo.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class logger {
    /** Table name. */
    const TABLE = 'local_fredkicommander_log';

    /**
     * Writes a log entry.
     *
     * @param context $chat
     * @param string $tool
     * @param array $args
     * @param string $summary
     * @param array|null $undo
     * @param string|null $error
     * @return int id
     */
    public static function add(
        context $chat,
        string $tool,
        array $args,
        string $summary,
        ?array $undo,
        ?string $error = null
    ): int {
        global $DB, $USER;
        return $DB->insert_record(self::TABLE, (object)[
            'userid' => $USER->id,
            'contextid' => $chat->id,
            'tool' => $tool,
            'args' => json_encode($args, JSON_UNESCAPED_UNICODE),
            'summary' => $summary,
            'undodata' => $undo === null ? null : json_encode($undo, JSON_UNESCAPED_UNICODE),
            'status' => $error === null ? 'done' : 'failed',
            'error' => $error,
            'timecreated' => time(),
            'timereverted' => 0,
        ]);
    }

    /**
     * Reverts a logged change.
     *
     * @param int $logid
     * @return \stdClass the log record
     */
    public static function revert(int $logid): \stdClass {
        global $DB, $USER;
        $log = $DB->get_record(self::TABLE, ['id' => $logid], '*', MUST_EXIST);
        $chat = context::instance_by_id($log->contextid);
        if ($log->userid != $USER->id) {
            require_capability('local/fredkicommander:viewlog', \context_system::instance());
        } else {
            require_capability('local/fredkicommander:use', $chat);
        }
        if ($log->status !== 'done' || empty($log->undodata)) {
            throw new moodle_exception('notrevertible', 'local_fredkicommander');
        }
        $tool = registry::instance($chat, $log->tool);
        // No own transaction here: the Moodle functions used to undo manage their own transactions.
        $tool->revert(json_decode($log->undodata, true));
        $log->status = 'reverted';
        $log->timereverted = time();
        $DB->update_record(self::TABLE, $log);
        return $log;
    }
}

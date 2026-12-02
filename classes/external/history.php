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

namespace local_fredkicommander\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_fredkicommander\conversations;

/**
 * Chat history (Chronik): list, load, save and delete conversations of the current user.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'list, get, save or delete'),
            'contextid' => new external_value(PARAM_INT, 'context where the chat was opened'),
            'id' => new external_value(PARAM_INT, 'conversation id, 0 for a new one', VALUE_DEFAULT, 0),
            'data' => new external_value(PARAM_RAW, 'JSON data of the conversation (save)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Runs the action.
     *
     * @param string $action
     * @param int $contextid
     * @param int $id
     * @param string $data
     * @return array
     */
    public static function execute(string $action, int $contextid, int $id = 0, string $data = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'action' => $action,
            'contextid' => $contextid,
            'id' => $id,
            'data' => $data,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        require_capability('local/fredkicommander:use', $context);

        $result = ['id' => 0, 'data' => '', 'conversations' => []];
        switch ($params['action']) {
            case 'list':
                $result['conversations'] = conversations::list($context->id);
                break;
            case 'get':
                $record = conversations::get($params['id']);
                $result['id'] = (int)$record->id;
                $result['data'] = (string)$record->data;
                break;
            case 'save':
                $result['id'] = conversations::save($params['id'], $context->id, $params['data']);
                break;
            case 'delete':
                conversations::delete($params['id']);
                break;
            default:
                throw new \moodle_exception('invalidarg', 'local_fredkicommander', '', 'action');
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'conversation id'),
            'data' => new external_value(PARAM_RAW, 'JSON data of the conversation'),
            'conversations' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'conversation id'),
                'title' => new external_value(PARAM_TEXT, 'title'),
                'timemodified' => new external_value(PARAM_INT, 'last change'),
            ])),
        ]);
    }
}

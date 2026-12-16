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
use local_fredkicommander\fredki\api;

/**
 * Checks the connection to FredKI® with the values of the settings form (saved or not) and returns the folders
 * and models to choose from.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fredki_check extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'url' => new external_value(PARAM_URL, 'address of FredKI®'),
            'user' => new external_value(PARAM_RAW_TRIMMED, 'service account'),
            'password' => new external_value(PARAM_RAW, 'password, empty = the saved one', VALUE_DEFAULT, ''),
            'workspace' => new external_value(PARAM_ALPHANUMEXT, 'workspace', VALUE_DEFAULT, 'default'),
            'adminpath' => new external_value(PARAM_PATH, 'admin path', VALUE_DEFAULT, '/admin'),
        ]);
    }

    /**
     * Logs in and reads folders and models.
     *
     * @param string $url
     * @param string $user
     * @param string $password
     * @param string $workspace
     * @param string $adminpath
     * @return array
     */
    public static function execute(
        string $url,
        string $user,
        string $password = '',
        string $workspace = 'default',
        string $adminpath = '/admin'
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'url' => $url,
            'user' => $user,
            'password' => $password,
            'workspace' => $workspace,
            'adminpath' => $adminpath,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        if ($params['password'] === '') {
            $params['password'] = (string)get_config('local_fredkicommander', 'fredkipassword');
        }
        $result = ['ok' => false, 'message' => '', 'folders' => [], 'llm' => [], 'embedding' => []];
        if (trim($params['url']) === '' || $params['user'] === '' || $params['password'] === '') {
            $result['message'] = get_string('fredkicheckmissing', 'local_fredkicommander');
            return $result;
        }
        api::use_settings([
            'fredkiurl' => $params['url'],
            'fredkiuser' => $params['user'],
            'fredkipassword' => $params['password'],
            'fredkiworkspace' => $params['workspace'],
            'fredkiadminpath' => $params['adminpath'],
            'fredkifolder' => '',
        ]);
        try {
            $api = api::get();
            foreach ($api->folder_names() as $name => $where) {
                $result['folders'][] = ['name' => $name, 'knowledge' => $where['knowledge'], 'agents' => $where['agents']];
            }
            $names = fn($models) => array_values(array_unique(array_map(fn($m) => (string)$m['name'], $models)));
            $result['llm'] = $names($api->models('LLM'));
            $result['embedding'] = $names($api->models('EMBEDDING'));
            $result['ok'] = true;
            $result['message'] = get_string('fredkicheckok', 'local_fredkicommander', (object)[
                'folders' => count($result['folders']), 'llm' => count($result['llm']),
                'embedding' => count($result['embedding'])]);
            if (!$result['llm'] || !$result['embedding'] || !$result['folders']) {
                // Mostly missing rights of the service account in FredKI®.
                $result['message'] .= ' ' . get_string('fredkicheckrights', 'local_fredkicommander');
            }
        } catch (\moodle_exception $e) {
            $result['message'] = $e->getMessage();
        } finally {
            api::reset();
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
            'ok' => new external_value(PARAM_BOOL, 'connected'),
            'message' => new external_value(PARAM_TEXT, 'result for the admin'),
            'folders' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'folder name'),
                'knowledge' => new external_value(PARAM_BOOL, 'exists under knowledge bases'),
                'agents' => new external_value(PARAM_BOOL, 'exists under agents'),
            ])),
            'llm' => new external_multiple_structure(new external_value(PARAM_TEXT, 'AI model')),
            'embedding' => new external_multiple_structure(new external_value(PARAM_TEXT, 'embedding model')),
        ]);
    }
}

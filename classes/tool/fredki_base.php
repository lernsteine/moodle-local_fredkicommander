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

use local_fredkicommander\fredki\api;

/**
 * Base class of the tools for the FredKI® chat (knowledge bases and agents in FredKI®).
 *
 * The tools work with the service account of the site and only inside its area (folder) in FredKI®.
 * Who may use them is decided in Moodle: capability local/fredkicommander:fredki in the system context.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class fredki_base extends base {
    /** Capability for the FredKI® chat. */
    const CAPABILITY = 'local/fredkicommander:fredki';

    /**
     * Where the tool is offered.
     *
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_FREDKI];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return api::configured() && has_capability(self::CAPABILITY, \context_system::instance());
    }

    /**
     * Calls to FredKI® are no database changes.
     *
     * @param array $args
     * @return bool
     */
    public function transactional(array $args): bool {
        return false;
    }

    /**
     * Checks the capability (also when undoing).
     */
    protected function require_fredki(): void {
        require_capability(self::CAPABILITY, \context_system::instance());
    }

    /**
     * The FredKI® API.
     *
     * @return api
     */
    protected function api(): api {
        return api::get();
    }

    /**
     * Name of an agent of the area.
     *
     * @param string $id
     * @return string
     */
    protected function agent_name(string $id): string {
        $agents = $this->api()->agents();
        if (!isset($agents[$id])) {
            throw new \moodle_exception('fredkiagentnotfound', 'local_fredkicommander', '', s($id));
        }
        return (string)$agents[$id]['name'];
    }

    /**
     * Name of a knowledge base of the area.
     *
     * @param string $id
     * @return string
     */
    protected function knowledge_name(string $id): string {
        return (string)$this->api()->knowledge($id)['name'];
    }

    /**
     * Ids from a comma separated list.
     *
     * @param string $list
     * @return string[]
     */
    protected static function ids(string $list): array {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $list)))));
    }
}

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
 * Validates the context of a chat request.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat_context {
    /**
     * Returns the chat context after all checks (login must already be done).
     *
     * Whether the FredKI® chat may be offered: see {@see self::fredki_available()}.
     *
     * @param int $contextid
     * @param string $area '' for Moodle, 'fredki' for the FredKI® chat
     * @return context
     */
    public static function get(int $contextid, string $area = ''): context {
        $context = context::instance_by_id($contextid);
        if ($area === tool\base::SCOPE_FREDKI) {
            // The FredKI® chat belongs to the whole site and has its own capability.
            if ($context->contextlevel != CONTEXT_SYSTEM) {
                throw new moodle_exception('invalidcontext', 'local_fredkicommander');
            }
            if (!fredki\api::configured()) {
                throw new moodle_exception('fredkinotconfigured', 'local_fredkicommander');
            }
            require_capability(tool\fredki_base::CAPABILITY, $context);
            return $context;
        }
        if ($area !== '') {
            throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'area');
        }
        if ($context->contextlevel == CONTEXT_COURSE) {
            if ($context->instanceid == SITEID || !get_config('local_fredkicommander', 'coursechat')) {
                throw new moodle_exception('coursechatdisabled', 'local_fredkicommander');
            }
        } else if ($context->contextlevel != CONTEXT_SYSTEM) {
            throw new moodle_exception('invalidcontext', 'local_fredkicommander');
        }
        require_capability('local/fredkicommander:use', $context);
        return $context;
    }

    /**
     * Whether the current user may use the FredKI® chat (knowledge bases and agents in FredKI®).
     *
     * @return bool
     */
    public static function fredki_available(): bool {
        return fredki\api::configured()
            && has_capability(tool\fredki_base::CAPABILITY, \context_system::instance());
    }
}

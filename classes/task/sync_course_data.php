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

namespace local_fredkicommander\task;

/**
 * Transfers the contents of a course into its knowledge base with the activity "FredKI® course data".
 *
 * Queued from the chat, so the chat does not have to wait for a long transfer.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_course_data extends \core\task\adhoc_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksynccoursedata', 'local_fredkicommander');
    }

    /**
     * Runs the transfer.
     */
    public function execute() {
        if (!\local_fredkicommander\fredki\course_data::installed()) {
            return;
        }
        $data = $this->get_custom_data();
        $status = \local_fredkicommander\fredki\course_data::run((int)($data->instance ?? 0));
        mtrace('FredKI® course data ' . (int)($data->instance ?? 0) . ': ' . $status);
    }
}

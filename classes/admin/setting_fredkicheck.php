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

namespace local_fredkicommander\admin;

/**
 * Button "Check connection" in the settings: logs in to FredKI® with the values in the form (also before saving)
 * and fills the lists of folders and models.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_fredkicheck extends \admin_setting {
    /**
     * Constructor.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     */
    public function __construct($name, $visiblename, $description) {
        $this->nosave = true;
        parent::__construct($name, $visiblename, $description, '');
    }

    /**
     * Nothing is stored.
     *
     * @return bool
     */
    public function get_setting() {
        return true;
    }

    /**
     * Nothing is stored.
     *
     * @return bool
     */
    public function get_defaultsetting() {
        return true;
    }

    /**
     * Nothing is stored.
     *
     * @param mixed $data
     * @return string
     */
    public function write_setting($data) {
        return '';
    }

    /**
     * The button and the place for the result.
     *
     * @param mixed $data
     * @param string $query
     * @return string
     */
    public function output_html($data, $query = '') {
        global $PAGE;
        $PAGE->requires->js_call_amd('local_fredkicommander/settings', 'init');
        $button = \html_writer::tag('button', get_string('fredkicheck', 'local_fredkicommander'), [
            'type' => 'button', 'class' => 'btn btn-secondary', 'data-action' => 'fredkicheck']);
        $status = \html_writer::span('', 'ml-2 ms-2', ['data-region' => 'fredkicheckstatus', 'role' => 'status',
            'aria-live' => 'polite']);
        return format_admin_setting(
            $this,
            $this->visiblename,
            \html_writer::div($button . $status, 'form-control-static'),
            $this->description,
            false,
            '',
            null,
            $query
        );
    }
}

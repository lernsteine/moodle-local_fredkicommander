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
 * A setting that is chosen from a list FredKI® provides (area folder, AI model, embedding model).
 *
 * The value is stored as text. The list is filled in the browser after the connection has been checked, so the
 * settings page never waits for FredKI® and can always be saved, even if FredKI® cannot be reached.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_fredkichoice extends \admin_setting_configtext {
    /** @var string folder, llm or embedding */
    protected $kind;

    /** @var string label of the empty choice */
    protected $emptylabel;

    /**
     * Constructor.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     * @param string $kind folder, llm or embedding
     * @param string $emptylabel label of the empty choice
     */
    public function __construct($name, $visiblename, $description, string $kind, string $emptylabel) {
        $this->kind = $kind;
        $this->emptylabel = $emptylabel;
        parent::__construct($name, $visiblename, $description, '', PARAM_TEXT);
    }

    /**
     * A list with the saved value; the other choices come after the check.
     *
     * @param mixed $data
     * @param string $query
     * @return string
     */
    public function output_html($data, $query = '') {
        $data = (string)$data;
        $options = \html_writer::tag('option', s($this->emptylabel), ['value' => '']);
        if ($data !== '') {
            $options .= \html_writer::tag('option', s($data), ['value' => $data, 'selected' => 'selected']);
        }
        $select = \html_writer::tag('select', $options, [
            'id' => $this->get_id(),
            'name' => $this->get_full_name(),
            'class' => 'custom-select form-select',
            'data-fredkichoice' => $this->kind,
        ]);
        $hint = \html_writer::div(
            get_string('fredkichoosehint', 'local_fredkicommander'),
            'form-text text-muted small',
            ['data-region' => 'fredkichoicehint']
        );
        return format_admin_setting(
            $this,
            $this->visiblename,
            $select . $hint,
            $this->description,
            true,
            '',
            $this->emptylabel,
            $query
        );
    }
}

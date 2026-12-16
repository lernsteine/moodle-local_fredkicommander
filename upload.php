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

/**
 * Upload of a document for the chat: returns its text as JSON, the file itself is not kept.
 * Images (for the course image or an image on the course page) are kept in the user's own file area instead.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

$contextid = required_param('contextid', PARAM_INT);
$context = context::instance_by_id($contextid);
if ($context->contextlevel == CONTEXT_COURSE) {
    require_login($context->instanceid, false);
} else {
    require_login(null, false);
}
require_sesskey();
$context = \local_fredkicommander\chat_context::get($contextid);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/fredkicommander/upload.php', ['contextid' => $context->id]));

echo $OUTPUT->header();

$response = [];
try {
    $file = $_FILES['file'] ?? null;
    $code = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        throw new moodle_exception('documenttoolarge', 'local_fredkicommander', '', display_size(get_max_upload_file_size()));
    }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new moodle_exception('documentupload', 'local_fredkicommander');
    }
    $name = clean_param((string)$file['name'], PARAM_FILE);
    if (\local_fredkicommander\images::is_image($name)) {
        $stored = \local_fredkicommander\images::store_upload($file['tmp_name'], $name);
        $info = get_string('imageattached', 'local_fredkicommander');
        if (\local_fredkicommander\vision::enabled()) {
            // The vision model reads the image once now; its text goes to FredKI® with the next instructions.
            \core_php_time_limit::raise(240);
            try {
                $read = \local_fredkicommander\vision::describe_attached($stored) !== '';
                $info = get_string($read ? 'imageread' : 'imagenotread', 'local_fredkicommander');
            } catch (moodle_exception $e) {
                $info = get_string('imagenotread', 'local_fredkicommander');
                // Administrators see why, so they can fix the settings of the image model.
                if (has_capability('moodle/site:config', context_system::instance())) {
                    $info .= ' ' . get_string('imagenotreadreason', 'local_fredkicommander', $e->getMessage());
                }
            }
        }
        echo json_encode(['name' => $name, 'text' => '', 'chars' => 0, 'shortened' => false,
            'info' => $info, 'image' => true], JSON_UNESCAPED_UNICODE);
        die;
    }
    \core_php_time_limit::raise(120);
    $text = \local_fredkicommander\document::extract($file['tmp_name'], $name);
    [$text, $shortened] = \local_fredkicommander\document::limit($text);
    $budget = (int)get_config('local_fredkicommander', 'documentchars') ?: \local_fredkicommander\document::BUDGET;
    $chars = core_text::strlen($text);
    $info = '';
    if ($shortened) {
        $maxchars = format_float(\local_fredkicommander\document::MAXCHARS, 0);
        $info = get_string('documentshortened', 'local_fredkicommander', $maxchars);
    } else if ($chars > $budget) {
        $info = get_string('documentlong', 'local_fredkicommander', format_float($chars, 0));
    }
    $response = ['name' => $name, 'text' => $text, 'chars' => $chars, 'shortened' => $shortened, 'info' => $info];
} catch (moodle_exception $e) {
    $response = ['error' => $e->getMessage()];
}
echo json_encode($response, JSON_UNESCAPED_UNICODE);

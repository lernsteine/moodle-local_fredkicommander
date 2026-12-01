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
 * Change log of FredKI® Commander with undo.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_fredkicommander_log');
$baseurl = new moodle_url('/local/fredkicommander/log.php');

$revertid = optional_param('revert', 0, PARAM_INT);
if ($revertid && confirm_sesskey()) {
    try {
        $log = \local_fredkicommander\logger::revert($revertid);
        redirect(
            $baseurl,
            get_string('reverted', 'local_fredkicommander', $log->summary),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (Throwable $e) {
        redirect($baseurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('logpage', 'local_fredkicommander'));
echo html_writer::tag('p', get_string('loginfo', 'local_fredkicommander'), ['class' => 'text-muted']);

$userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
$records = $DB->get_records_sql("SELECT l.*, $userfields
                                   FROM {local_fredkicommander_log} l
                                   JOIN {user} u ON u.id = l.userid
                               ORDER BY l.id DESC", [], 0, 300);

$table = new html_table();
$table->head = [get_string('time'), get_string('user'), get_string('where', 'local_fredkicommander'),
    get_string('change', 'local_fredkicommander'), get_string('status'), ''];
$table->attributes['class'] = 'generaltable table-sm';
foreach ($records as $log) {
    $context = context::instance_by_id($log->contextid, IGNORE_MISSING);
    $where = $context ? $context->get_context_name(false, true) : '–';
    $text = $log->status === 'failed' ? $log->tool . ': ' . $log->error : $log->summary;
    $action = '';
    if ($log->status === 'done' && !empty($log->undodata)) {
        $action = $OUTPUT->single_button(
            new moodle_url($baseurl, ['revert' => $log->id, 'sesskey' => sesskey()]),
            get_string('undo', 'local_fredkicommander'),
            'post',
            ['class' => 'm-0']
        );
    }
    $table->data[] = [
        userdate($log->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        fullname($log),
        s($where),
        s($text),
        get_string('status_' . $log->status, 'local_fredkicommander'),
        $action,
    ];
}
echo $records ? html_writer::table($table) : $OUTPUT->notification(get_string('nolog', 'local_fredkicommander'), 'info');
echo $OUTPUT->footer();

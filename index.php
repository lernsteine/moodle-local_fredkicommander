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
 * FredKI® Commander chat page (site or course).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$contextid = optional_param('contextid', context_system::instance()->id, PARAM_INT);
$embed = optional_param('embed', 0, PARAM_BOOL);
// The FredKI® chat (knowledge bases and agents) can be opened directly with area=fredki.
$area = optional_param('area', '', PARAM_ALPHA) === 'fredki' ? 'fredki' : '';
$context = context::instance_by_id($contextid);
$url = new moodle_url('/local/fredkicommander/index.php', ['contextid' => $context->id]);
if ($embed) {
    $url->param('embed', 1);
}
if ($area) {
    $url->param('area', $area);
}

if ($context->contextlevel == CONTEXT_COURSE) {
    $course = get_course($context->instanceid);
    require_login($course);
    $PAGE->set_url($url);
    $PAGE->set_pagelayout($embed ? 'embedded' : 'incourse');
    $PAGE->set_title(get_string('pluginname', 'local_fredkicommander') . ': ' . format_string($course->shortname));
    $PAGE->set_heading(format_string($course->fullname));
    $intro = get_string('introcourse', 'local_fredkicommander', format_string($course->fullname));
    $scopelabel = format_string($course->fullname);
} else if ($embed || !has_capability('local/fredkicommander:use', context_system::instance())) {
    // Slide-in panel: same chat without the admin page frame. Users with only the FredKI® chat get a normal page.
    require_login();
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url($url);
    $PAGE->set_pagelayout($embed ? 'embedded' : 'admin');
    $PAGE->set_title(get_string('pluginname', 'local_fredkicommander'));
    $intro = get_string('introsite', 'local_fredkicommander');
    $scopelabel = format_string($SITE->fullname);
} else {
    admin_externalpage_setup('local_fredkicommander_chat');
    $intro = get_string('introsite', 'local_fredkicommander');
    $scopelabel = format_string($SITE->fullname);
}
$syscontext = context_system::instance();
$fredki = \local_fredkicommander\chat_context::fredki_available();
if ($area && $context->contextlevel != CONTEXT_SYSTEM) {
    $area = ''; // The FredKI® chat belongs to the whole site.
}
if ($area && !$fredki) {
    \local_fredkicommander\chat_context::get($context->id, $area); // Throws the reason.
}
// Users with only the FredKI® chat may open the site page without local/fredkicommander:use.
$moodle = $context->contextlevel == CONTEXT_COURSE || has_capability('local/fredkicommander:use', $syscontext);
if (!$moodle && $fredki) {
    $area = 'fredki';
}
$context = \local_fredkicommander\chat_context::get($context->id, $area);
if ($area) {
    $intro = get_string('introfredki', 'local_fredkicommander');
}

// Users who may work in more than one area get a switch above the input field:
// this course, the whole website and FredKI® (knowledge bases and agents).
$scopes = [];
if ($context->contextlevel == CONTEXT_COURSE) {
    $scopes[] = ['contextid' => $context->id, 'area' => '', 'label' => get_string('scopetabcourse', 'local_fredkicommander'),
        'divider' => format_string($course->fullname),
        'intro' => get_string('introcourse', 'local_fredkicommander', format_string($course->fullname))];
}
if (has_capability('local/fredkicommander:use', $syscontext)) {
    $scopes[] = ['contextid' => $syscontext->id, 'area' => '', 'label' => get_string('scopetabsite', 'local_fredkicommander'),
        'divider' => get_string('scopetabsite', 'local_fredkicommander'),
        'intro' => get_string('introsite', 'local_fredkicommander')];
}
if ($fredki) {
    $fredkilabel = get_string('scopetabfredki', 'local_fredkicommander');
    $scopes[] = ['contextid' => $syscontext->id, 'area' => 'fredki', 'label' => $fredkilabel,
        'labelhtml' => str_replace('®', '<sup>®</sup>', s($fredkilabel)), 'divider' => $fredkilabel,
        'intro' => get_string('introfredki', 'local_fredkicommander')];
}
$scopename = '';
foreach ($scopes as $i => $scope) {
    $scopes[$i]['active'] = $scope['contextid'] == $context->id && $scope['area'] === $area;
    $scopes[$i]['labelhtml'] = $scope['labelhtml'] ?? s($scope['label']);
    if ($scopes[$i]['active']) {
        $scopename = $scopes[$i]['labelhtml'];
        $intro = $scope['intro']; // The text in the middle fits the area that is switched on.
    }
}
if (count($scopes) < 2) {
    $scopes = [];
}

$PAGE->requires->js_call_amd('local_fredkicommander/chat', 'init', [
    ['contextid' => $context->id, 'area' => $area, 'userid' => (int)$USER->id],
]);

$data = [
    'contextid' => $context->id,
    'area' => $area,
    'embedded' => $embed,
    'configured' => trim((string)get_config('local_fredkicommander', 'endpoint')) !== '',
    'intro' => $intro,
    'introhtml' => str_replace('®', '<sup>®</sup>', s($intro)),
    'scopelabel' => $scopelabel,
    'hasscopes' => !empty($scopes),
    'scopes' => $scopes,
    // Without a switch the chat still shows where it works.
    'scopename' => $scopename,
    'logurl' => has_capability('local/fredkicommander:viewlog', context_system::instance())
        ? (new moodle_url('/local/fredkicommander/log.php'))->out(false) : '',
    'settingsurl' => has_capability('moodle/site:config', context_system::instance())
        ? (new moodle_url('/admin/settings.php', ['section' => 'local_fredkicommander']))->out(false) : '',
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_fredkicommander/chat', $data);
echo $OUTPUT->footer();

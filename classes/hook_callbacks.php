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

use core\hook\output\before_footer_html_generation;

/**
 * Hook callbacks: the small quick access button.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Adds a small button (bottom left) that opens FredKI® Commander.
     * In a course it opens the course chat, elsewhere the site chat.
     * Only shown to users who may use the chat there.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $PAGE, $OUTPUT, $CFG;
        // Not on upgrade, install and other bare pages: there the theme styles are missing.
        if (
            !empty($CFG->upgraderunning) || moodle_needs_upgrading()
                || in_array($PAGE->pagelayout, ['maintenance', 'embedded', 'popup', 'print', 'redirect', 'frametop'], true)
        ) {
            return;
        }
        if (
            during_initial_install() || !isloggedin() || isguestuser()
                || (defined('AJAX_SCRIPT') && AJAX_SCRIPT) || !get_config('local_fredkicommander', 'quickbutton')
        ) {
            return;
        }
        // Scopes the user may use here: the current course and/or the whole site.
        $scopes = [];
        try {
            if ($PAGE->has_set_url() && strpos($PAGE->url->get_path(), '/local/fredkicommander/') !== false) {
                return; // Already on a FredKI® page.
            }
            $course = $PAGE->course;
            if ($course && $course->id != SITEID && get_config('local_fredkicommander', 'coursechat')) {
                $context = \context_course::instance($course->id);
                if (has_capability('local/fredkicommander:use', $context)) {
                    $scopes['course'] = [new \moodle_url('/local/fredkicommander/index.php', ['contextid' => $context->id]),
                        get_string('quicklinkcourse', 'local_fredkicommander'),
                        get_string('scopetabcourse', 'local_fredkicommander'), $context->id];
                }
            }
            if (has_capability('local/fredkicommander:use', \context_system::instance())) {
                $scopes['site'] = [new \moodle_url('/local/fredkicommander/index.php'),
                    get_string('quicklinksite', 'local_fredkicommander'), get_string('scopetabsite', 'local_fredkicommander'),
                    \context_system::instance()->id];
            }
            if (!$scopes && chat_context::fredki_available()) {
                // Only the FredKI® chat (knowledge bases and agents).
                $scopes['fredki'] = [new \moodle_url('/local/fredkicommander/index.php', ['area' => 'fredki']),
                    get_string('quicklinksite', 'local_fredkicommander'), get_string('scopetabfredki', 'local_fredkicommander'),
                    \context_system::instance()->id];
            }
        } catch (\Throwable $e) {
            return;
        }
        if (!$scopes) {
            return;
        }
        [$url, $label] = reset($scopes);

        $button = \html_writer::link(
            $url,
            $OUTPUT->pix_icon('i/settings', '') .
            \html_writer::span($label, 'sr-only visually-hidden'),
            ['class' => 'local-fredkicommander-quick', 'title' => $label, 'aria-expanded' => 'false',
            'aria-controls' => 'local-fredkicommander-panel']
        );

        $frames = \html_writer::tag('iframe', '', ['data-src' => (new \moodle_url($url, ['embed' => 1]))->out(false),
            'title' => $label, 'class' => 'fka-panel-frame active']);

        // Administrators get a direct link to the settings of the plugin.
        $settingslink = '';
        if (has_capability('moodle/site:config', \context_system::instance())) {
            $settingslink = \html_writer::link(
                new \moodle_url('/admin/settings.php', ['section' => 'local_fredkicommander']),
                $OUTPUT->pix_icon('i/settings', get_string('settings', 'local_fredkicommander')),
                ['class' => 'fka-panel-full', 'title' => get_string('settings', 'local_fredkicommander')]
            );
        }
        $historyicon = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">' .
            '<path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm0 ' .
            '2v12h5V6zm7 0v12h9V6z"/></svg>';
        $history = \html_writer::tag('button', $historyicon, ['type' => 'button', 'class' => 'fka-panel-history',
            'title' => get_string('history', 'local_fredkicommander'),
            'aria-label' => get_string('history', 'local_fredkicommander')]);
        $header = \html_writer::div(
            $history .
            \html_writer::span('FredKI<sup>®</sup> ' . get_string('commander', 'local_fredkicommander'), 'fka-panel-title') .
            \html_writer::link(
                $url,
                $OUTPUT->pix_icon('i/externallink', get_string('openfull', 'local_fredkicommander')),
                ['class' => 'fka-panel-full', 'title' => get_string('openfull', 'local_fredkicommander')]
            ) .
            $settingslink .
            \html_writer::tag('button', '&times;', ['type' => 'button', 'class' => 'fka-panel-close',
                'title' => get_string('closebuttontitle'), 'aria-label' => get_string('closebuttontitle')]),
            'fka-panel-header'
        );
        $panel = \html_writer::div(
            $header . $frames,
            'local-fredkicommander-panel',
            ['id' => 'local-fredkicommander-panel', 'aria-hidden' => 'true', 'role' => 'dialog',
            'aria-label' => get_string(
                'pluginname',
                'local_fredkicommander'
            )]
        );
        $hook->add_html($button . $panel);
        $PAGE->requires->js_call_amd('local_fredkicommander/quick', 'init');
    }
}

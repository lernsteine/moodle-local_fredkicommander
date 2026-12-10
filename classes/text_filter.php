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

namespace filter_fredkitouring;

/**
 * Shows FredKI® Touring apps inside any text: a link to a file "….fredki.html" that is stored in the same course
 * becomes the running app, isolated in a sandbox (no access to Moodle, cookies or the page around it).
 *
 * @package    filter_fredkitouring
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_filter extends \core_filters\text_filter {
    /** Ending of app files. */
    const SUFFIX = '.fredki.html';

    /** Largest app in bytes. */
    const MAXBYTES = 3 * 1024 * 1024;

    /** @var bool whether the script for the page was added */
    protected static $jsadded = false;

    /**
     * Replaces links to app files by the apps.
     *
     * @param string $text
     * @param array $options
     * @return string
     */
    public function filter($text, array $options = []) {
        if (!is_string($text) || stripos($text, self::SUFFIX) === false) {
            return $text;
        }
        $pattern = '~<a\s[^>]*href\s*=\s*(["\'])([^"\']*' . preg_quote(self::SUFFIX, '~') . ')\1[^>]*>(.*?)</a>~is';
        $result = preg_replace_callback($pattern, function (array $m): string {
            $file = $this->find_file(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
            return $file ? $this->render($file, trim(strip_tags($m[3]))) : $m[0];
        }, $text);
        return $result ?? $text;
    }

    /**
     * Finds the stored file of a pluginfile.php link, but only within the same course (or the same context outside courses).
     *
     * @param string $url
     * @return \stored_file|null
     */
    protected function find_file(string $url): ?\stored_file {
        $url = rawurldecode($url);
        if (!preg_match('~pluginfile\.php(?:/|\?file=/)(\d+)/([a-z0-9_]+)/([a-z0-9_]+)/(.+)$~i', $url, $m)) {
            return null;
        }
        [, $contextid, $component, $filearea, $rest] = $m;
        $rest = preg_replace('~[?#].*$~', '', $rest);
        $filename = basename($rest);
        $context = \context::instance_by_id((int)$contextid, IGNORE_MISSING);
        if (!$context || !$this->same_place($context)) {
            return null;
        }
        $files = get_file_storage()->get_area_files($context->id, $component, $filearea, false, 'itemid, filepath', false);
        foreach ($files as $file) {
            if ($file->get_filename() === $filename) {
                return $file;
            }
        }
        return null;
    }

    /**
     * Whether a file context belongs to the place of the filtered text.
     *
     * @param \context $context
     * @return bool
     */
    protected function same_place(\context $context): bool {
        if ($context->id == $this->context->id) {
            return true;
        }
        $course = $this->context->get_course_context(false);
        return $course && ($context->id == $course->id || strpos($context->path . '/', $course->path . '/') === 0);
    }

    /**
     * HTML of the running app.
     *
     * @param \stored_file $file
     * @param string $title link text
     * @return string
     */
    protected function render(\stored_file $file, string $title): string {
        if ($file->get_filesize() > self::MAXBYTES) {
            return \html_writer::div(get_string('toolarge', 'filter_fredkitouring'), 'alert alert-warning');
        }
        $this->add_js();
        $html = $file->get_content();
        // The app tells the page its height (the body, so that apps with 100vh do not keep growing).
        $script = '<script>(function(){function s(){var b=document.body;if(!b){return;}var m=getComputedStyle(b);' .
            'parent.postMessage({fredkiapp:1,h:Math.ceil(b.scrollHeight+parseFloat(m.marginTop)+' .
            'parseFloat(m.marginBottom))},"*");}addEventListener("load",s);setInterval(s,800);})();</script>';
        $html = stripos($html, '</body>') !== false ? str_ireplace('</body>', $script . '</body>', $html) : $html . $script;
        $title = $title !== '' ? $title : get_string('app', 'filter_fredkitouring');
        $frame = '<iframe class="fredkiapp-frame" title="' . s($title) . '" loading="lazy" ' .
            'sandbox="allow-scripts allow-forms allow-modals allow-popups allow-downloads" ' .
            'allow="fullscreen; autoplay; clipboard-write" ' .
            'srcdoc="' . htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></iframe>';
        $button = '<button type="button" class="fredkiapp-full" title="' . s(get_string('fullscreen', 'filter_fredkitouring')) .
            '" aria-label="' . s(get_string('fullscreen', 'filter_fredkitouring')) . '">&#x26F6;</button>';
        return '<div class="fredkiapp">' . $button . $frame . '</div>';
    }

    /**
     * Adds styles and the script for height and full screen once per page.
     */
    protected function add_js(): void {
        global $PAGE;
        if (self::$jsadded) {
            return;
        }
        self::$jsadded = true;
        $PAGE->requires->js_init_code(<<<'JS'
(function() {
    if (window.fredkiAppsReady) {
        return;
    }
    window.fredkiAppsReady = true;
    var style = document.createElement('style');
    style.textContent = '.fredkiapp{position:relative;margin:1rem 0;border-radius:18px;overflow:hidden;' +
        'box-shadow:0 10px 30px rgba(20,30,60,.12);background:#fff}' +
        '.fredkiapp-frame{display:block;width:100%;height:420px;border:0;transition:height .2s}' +
        '.fredkiapp-full{position:absolute;top:10px;right:10px;z-index:2;width:34px;height:34px;border:0;' +
        'border-radius:50%;background:rgba(255,255,255,.85);box-shadow:0 2px 8px rgba(0,0,0,.15);cursor:pointer;' +
        'font-size:18px;line-height:34px;opacity:.6}' +
        '.fredkiapp-full:hover,.fredkiapp-full:focus{opacity:1}';
    document.head.appendChild(style);
    window.addEventListener('message', function(e) {
        if (!e.data || e.data.fredkiapp !== 1) {
            return;
        }
        document.querySelectorAll('iframe.fredkiapp-frame').forEach(function(frame) {
            if (frame.contentWindow !== e.source || document.fullscreenElement || frame.dataset.fixed) {
                return;
            }
            var h = Math.min(Math.max(parseInt(e.data.h, 10) || 0, 150), 5000);
            var current = frame.offsetHeight;
            if (Math.abs(current - h) <= 4) {
                return;
            }
            // Apps that size themselves by the window would grow without end: stop after a few growths in a row.
            var grows = h > current ? (parseInt(frame.dataset.grows || '0', 10) + 1) : 0;
            frame.dataset.grows = grows;
            if (grows > 4) {
                frame.dataset.fixed = '1';
                frame.style.height = Math.max(current, Math.round(window.innerHeight * 0.8)) + 'px';
                return;
            }
            frame.style.height = h + 'px';
        });
    });
    document.addEventListener('click', function(e) {
        var button = e.target.closest ? e.target.closest('.fredkiapp-full') : null;
        if (button) {
            var frame = button.parentNode.querySelector('iframe');
            if (frame && frame.requestFullscreen) {
                frame.requestFullscreen();
            }
        }
    });
})();
JS
        );
    }
}

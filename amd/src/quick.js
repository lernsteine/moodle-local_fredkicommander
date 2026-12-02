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
 * FredKI® Commander quick access panel.
 *
 * @module     local_fredkicommander/quick
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Opens and closes the slide-in panel and switches between course and site chat.
 */
export const init = () => {
    const button = document.querySelector('.local-fredkicommander-quick');
    const panel = document.getElementById('local-fredkicommander-panel');
    if (!button || !panel || panel.dataset.ready) {
        return;
    }
    panel.dataset.ready = '1';
    const frames = Array.from(panel.querySelectorAll('iframe'));
    const tabs = Array.from(panel.querySelectorAll('.fka-scope-tab'));
    const full = panel.querySelector('.fka-panel-full');
    const closebutton = panel.querySelector('.fka-panel-close');

    const activeFrame = () => frames.find((frame) => frame.classList.contains('active')) || frames[0];

    const focusInput = (frame) => {
        const doc = frame.contentDocument;
        const input = doc && doc.querySelector('[data-region="input"]');
        if (input) {
            input.focus();
        }
    };

    const load = (frame) => {
        if (!frame.getAttribute('src')) {
            frame.addEventListener('load', () => focusInput(frame), {once: true});
            frame.setAttribute('src', frame.dataset.src);
        } else {
            focusInput(frame);
        }
    };

    const setOpen = (open) => {
        panel.classList.toggle('open', open);
        button.classList.toggle('active', open);
        panel.setAttribute('aria-hidden', open ? 'false' : 'true');
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            load(activeFrame());
        } else {
            button.focus();
        }
    };

    const setScope = (scope) => {
        tabs.forEach((tab) => {
            const active = tab.dataset.scope === scope;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-pressed', active ? 'true' : 'false');
            if (active) {
                if (full) {
                    full.href = tab.dataset.full;
                }
                // Same chat, new scope: tell the chat in the frame where the next instructions apply.
                const frame = activeFrame();
                const message = {
                    type: 'local_fredkicommander_scope',
                    contextid: parseInt(tab.dataset.contextid, 10),
                    label: tab.dataset.label,
                };
                if (frame.getAttribute('src') && frame.contentWindow) {
                    frame.contentWindow.postMessage(message, window.location.origin);
                } else {
                    frame.dataset.src = tab.dataset.full + (tab.dataset.full.indexOf('?') >= 0 ? '&' : '?') + 'embed=1';
                }
            }
        });
        load(activeFrame());
    };

    button.addEventListener('click', (e) => {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) {
            return; // Open as full page in a new tab.
        }
        e.preventDefault();
        setOpen(!panel.classList.contains('open'));
    });
    tabs.forEach((tab) => tab.addEventListener('click', () => setScope(tab.dataset.scope)));
    closebutton.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && panel.classList.contains('open')) {
            setOpen(false);
        }
    });
};

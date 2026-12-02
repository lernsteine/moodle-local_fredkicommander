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
 * FredKI® Commander chat.
 *
 * @module     local_fredkicommander/chat
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from "core/ajax";
import Notification from "core/notification";
import {getStrings} from "core/str";

const KEYS = [
    'agenttimeout', 'errordetails', 'scopeswitched', 'rawanswer', 'thinking', 'planheading', 'execute', 'discard', 'undo',
    'discarded', 'lookedup', 'executing', 'stepfailed', 'planblocked', 'you', 'fredki', 'executed', 'stopped',
];
/** How long a conversation is kept in the browser (12 hours). */
const KEEP = 12 * 60 * 60 * 1000;
const S = {};

/**
 * Creates an element.
 *
 * @param {String} tag
 * @param {String} className
 * @param {String} text
 * @returns {HTMLElement}
 */
const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined && text !== null) {
        node.textContent = text;
    }
    return node;
};

/**
 * Starts the chat.
 *
 * @param {Object} config
 * @param {Number} config.contextid
 * @param {Number} config.userid
 */
export const init = async(config) => {
    const root = document.querySelector('[data-region="fredkicommander"]');
    if (!root) {
        return;
    }
    const strings = await getStrings(KEYS.map((key) => ({key, component: 'local_fredkicommander'})));
    KEYS.forEach((key, i) => {
        S[key] = strings[i];
    });

    const messages = root.querySelector('[data-region="messages"]');
    const form = root.querySelector('[data-region="form"]');
    const input = root.querySelector('[data-region="input"]');
    const sendbutton = root.querySelector('[data-action="send"]');
    const history = [];
    let busy = false;

    // The conversation is kept in the browser, so it survives opening the chat in full size or reloading the page.
    const storekey = 'local_fredkicommander_' + (config.userid || 0) + '_' + config.contextid;
    const storage = (() => {
        try {
            const test = '__fka';
            window.localStorage.setItem(test, test);
            window.localStorage.removeItem(test);
            return window.localStorage;
        } catch (e) {
            return null;
        }
    })();
    const newchat = root.querySelector('[data-action="newchat"]');
    let restoring = false;

    const scroll = () => {
        messages.scrollTop = messages.scrollHeight;
    };

    const empty = root.querySelector('[data-region="empty"]');

    const hideEmpty = () => {
        if (empty) {
            empty.remove();
        }
    };

    const save = () => {
        if (!storage || restoring) {
            return;
        }
        const hasmessages = !messages.querySelector('[data-region="empty"]') && messages.children.length > 0;
        if (newchat) {
            newchat.hidden = !hasmessages;
        }
        try {
            if (!hasmessages && !input.value) {
                storage.removeItem(storekey);
                return;
            }
            const copy = messages.cloneNode(true);
            copy.querySelectorAll('.fka-typing, .fka-actions').forEach((node) => node.remove());
            storage.setItem(storekey, JSON.stringify({
                time: Date.now(),
                html: hasmessages ? copy.innerHTML : '',
                history,
                draft: input.value,
                contextid: config.contextid,
            }));
        } catch (e) {
            // Storage full or not allowed: the chat still works, it is just not kept.
        }
    };

    const ICON = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">' +
        '<path fill="currentColor" d="M12 2l1.9 5.6L19.5 9.5l-5.6 1.9L12 17l-1.9-5.6L4.5 9.5l5.6-1.9z' +
        'M19 14l.9 2.6 2.6.9-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9z"/></svg>';
    const avatar = () => {
        const node = el('div', 'fka-avatar');
        node.innerHTML = ICON;
        return node;
    };

    const addMessage = (role, text) => {
        hideEmpty();
        const row = el('div', 'fka-row fka-row-' + role);
        if (role === 'assistant') {
            row.appendChild(avatar());
        }
        const box = el('div', 'fka-msg fka-' + role);
        box.appendChild(el('span', 'sr-only visually-hidden', (role === 'user' ? S.you : S.fredki) + ': '));
        box.appendChild(el('div', 'fka-text', text));
        row.appendChild(box);
        messages.appendChild(row);
        scroll();
        return row;
    };

    const addTyping = () => {
        hideEmpty();
        const row = el('div', 'fka-row fka-row-assistant fka-typing');
        row.appendChild(avatar());
        const box = el('div', 'fka-msg fka-assistant');
        box.appendChild(el('span', 'sr-only visually-hidden', S.thinking));
        const dots = el('div', 'fka-dots');
        dots.appendChild(el('span'));
        dots.appendChild(el('span'));
        dots.appendChild(el('span'));
        box.appendChild(dots);
        row.appendChild(box);
        messages.appendChild(row);
        scroll();
        return row;
    };

    const autosize = () => {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 160) + 'px';
        sendbutton.disabled = busy || !input.value.trim();
    };

    const setBusy = (value) => {
        busy = value;
        input.disabled = value;
        autosize();
    };

    const remember = (role, content) => {
        history.push({role, content});
        while (history.length > 12) {
            history.shift();
        }
        save();
    };

    const undo = (button, logid) => {
        button.disabled = true;
        Promise.resolve(Ajax.call([{methodname: 'local_fredkicommander_revert', args: {logid}}])[0])
            .then((response) => {
                button.replaceWith(el('span', 'fka-undone', response.message));
                remember('assistant', response.message);
                return response;
            })
            .catch((error) => {
                button.disabled = false;
                Notification.exception(error);
            });
    };

    const renderResults = (card, results) => {
        const list = el('ul', 'fka-results');
        const done = [];
        results.forEach((result) => {
            const item = el('li', result.ok ? 'fka-ok' : 'fka-failed');
            item.appendChild(el('span', '', (result.ok ? '✓ ' : '✗ ') +
                (result.ok ? result.summary : S.stepfailed + ' ' + result.error)));
            done.push(result.ok ? result.summary : S.stepfailed + ' ' + result.error);
            if (result.ok && result.revertible) {
                const button = el('button', 'btn btn-link btn-sm fka-undo', S.undo);
                button.type = 'button';
                button.dataset.logid = result.logid;
                button.addEventListener('click', () => undo(button, result.logid));
                item.appendChild(button);
            }
            list.appendChild(item);
        });
        card.appendChild(list);
        const stopped = results.length && !results[results.length - 1].ok;
        card.appendChild(el('div', 'fka-status', stopped ? S.stopped : S.executed));
        remember('assistant', S.executed + '\n' + done.join('\n'));
        scroll();
    };

    const showResults = (results) => {
        const card = el('div', 'fka-plan fka-done');
        renderResults(card, results);
        messages.appendChild(card);
        scroll();
    };

    const execute = (card, plan) => {
        const actions = card.querySelector('.fka-actions');
        actions.replaceChildren(el('span', 'fka-status', S.executing));
        Promise.resolve(Ajax.call([{methodname: 'local_fredkicommander_execute', args: {contextid: config.contextid, plan}}])[0])
            .then((response) => {
                actions.remove();
                renderResults(card, response.results);
                return response;
            })
            .catch((error) => {
                actions.replaceChildren();
                Notification.exception(error);
            });
    };

    const showPlan = (response) => {
        const card = el('div', 'fka-plan');
        card.appendChild(el('div', 'fka-planheading', S.planheading));
        const list = el('ol', 'fka-steps');
        let allok = true;
        response.steps.forEach((step) => {
            const item = el('li', step.ok ? '' : 'fka-blocked', step.preview);
            if (!step.ok) {
                allok = false;
                item.appendChild(el('div', 'fka-error', step.error));
            }
            list.appendChild(item);
        });
        card.appendChild(list);
        const actions = el('div', 'fka-actions');
        if (allok) {
            const run = el('button', 'btn btn-primary btn-sm fka-pill', S.execute);
            run.type = 'button';
            run.addEventListener('click', () => execute(card, response.plan));
            actions.appendChild(run);
        } else {
            actions.appendChild(el('span', 'fka-error', S.planblocked));
        }
        const discard = el('button', 'btn btn-outline-secondary btn-sm fka-pill', S.discard);
        discard.type = 'button';
        discard.addEventListener('click', () => {
            actions.replaceChildren(el('span', 'fka-status', S.discarded));
            remember('user', S.discarded);
        });
        actions.appendChild(discard);
        card.appendChild(actions);
        messages.appendChild(card);
        scroll();
    };

    const plainText = (html) => {
        const box = document.createElement('div');
        box.innerHTML = String(html || '');
        return (box.textContent || '').trim();
    };

    const showError = (error) => {
        const message = plainText(error && (error.message || error.error));
        addMessage('assistant', message || S.agenttimeout);
        // Technical details help to find the cause (e.g. a timeout of the web server).
        const details = el('details', 'fka-debug');
        details.appendChild(el('summary', '', S.errordetails));
        const info = {};
        ['errorcode', 'message', 'error', 'exception', 'debuginfo', 'backtrace', 'status', 'statusText'].forEach((key) => {
            if (error && error[key] !== undefined && error[key] !== '') {
                info[key] = error[key];
            }
        });
        if (!Object.keys(info).length) {
            info.error = String(error);
        }
        details.appendChild(el('pre', '', JSON.stringify(info, null, 2)));
        messages.appendChild(details);
        scroll();
    };

    const send = (text) => {
        if (busy || !text.trim()) {
            return;
        }
        addMessage('user', text);
        const thinking = addTyping();
        setBusy(true);
        const previous = JSON.stringify(history);
        remember('user', text);
        Promise.resolve(Ajax.call([{methodname: 'local_fredkicommander_chat',
            args: {contextid: config.contextid, message: text, history: previous}}])[0])
            .then((response) => {
                thinking.remove();
                if (response.reads.length) {
                    const reads = el('div', 'fka-reads');
                    reads.appendChild(el('span', 'fka-reads-label', S.lookedup));
                    response.reads.forEach((read) => reads.appendChild(el('span', 'fka-chip', read)));
                    messages.appendChild(reads);
                }
                if (response.reply) {
                    addMessage('assistant', response.reply);
                }
                if (response.debug) {
                    const details = el('details', 'fka-debug');
                    details.appendChild(el('summary', '', S.rawanswer));
                    details.appendChild(el('pre', '', response.debug));
                    messages.appendChild(details);
                }
                const planText = response.steps.map((step) => step.index + '. ' + step.preview).join('\n');
                remember('assistant', response.reply + (planText ? '\n' + S.planheading + '\n' + planText : ''));
                if (response.executed) {
                    showResults(response.results);
                } else if (response.steps.length) {
                    showPlan(response);
                }
                return response;
            })
            .catch((error) => {
                thinking.remove();
                showError(error);
            })
            .finally(() => {
                setBusy(false);
                input.focus();
            });
    };

    const switchScope = (contextid, label) => {
        contextid = parseInt(contextid, 10);
        if (!contextid || contextid === config.contextid) {
            return;
        }
        config.contextid = contextid;
        root.querySelectorAll('[data-action="scope"]').forEach((tab) => {
            const active = parseInt(tab.dataset.contextid, 10) === contextid;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        hideEmpty();
        messages.appendChild(el('div', 'fka-divider', S.scopeswitched + ' ' + (label || '')));
        scroll();
        save();
        input.focus();
    };

    root.querySelectorAll('[data-action="scope"]').forEach((tab) => {
        tab.addEventListener('click', () => switchScope(tab.dataset.contextid, tab.dataset.label));
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const text = input.value;
        input.value = '';
        autosize();
        send(text);
    });
    input.addEventListener('input', autosize);
    autosize();
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.requestSubmit();
        }
    });

    const restore = () => {
        if (!storage) {
            return;
        }
        let saved = null;
        try {
            saved = JSON.parse(storage.getItem(storekey) || 'null');
        } catch (e) {
            saved = null;
        }
        if (!saved || !saved.time || Date.now() - saved.time > KEEP) {
            storage.removeItem(storekey);
            return;
        }
        restoring = true;
        if (saved.html) {
            messages.innerHTML = saved.html;
            messages.querySelectorAll('.fka-undo[data-logid]').forEach((button) => {
                button.disabled = false;
                button.addEventListener('click', () => undo(button, parseInt(button.dataset.logid, 10)));
            });
            messages.querySelectorAll('.fka-plan:not(.fka-done)').forEach((card) => {
                if (!card.querySelector('.fka-results')) {
                    card.appendChild(el('div', 'fka-status', S.discarded));
                }
            });
        }
        (saved.history || []).forEach((entry) => history.push(entry));
        if (saved.draft) {
            input.value = saved.draft;
        }
        const tab = root.querySelector('[data-action="scope"][data-contextid="' + parseInt(saved.contextid, 10) + '"]');
        if (tab && !tab.classList.contains('active')) {
            config.contextid = parseInt(saved.contextid, 10);
            root.querySelectorAll('[data-action="scope"]').forEach((other) => {
                other.classList.toggle('active', other === tab);
                other.setAttribute('aria-pressed', other === tab ? 'true' : 'false');
            });
        }
        restoring = false;
        autosize();
        scroll();
        save();
    };

    if (newchat) {
        newchat.addEventListener('click', () => {
            if (busy) {
                return;
            }
            history.length = 0;
            messages.replaceChildren();
            if (empty) {
                messages.appendChild(empty);
            }
            input.value = '';
            autosize();
            if (storage) {
                storage.removeItem(storekey);
            }
            newchat.hidden = true;
            input.focus();
        });
    }

    restore();
    new MutationObserver(save).observe(messages, {childList: true, subtree: true, characterData: true});
    input.addEventListener('input', save);
    window.addEventListener('pagehide', save);
};

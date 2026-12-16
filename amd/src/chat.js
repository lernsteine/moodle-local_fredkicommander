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
import Config from "core/config";
import Notification from "core/notification";
import {getStrings} from "core/str";

const KEYS = [
    'agenttimeout', 'errordetails', 'scopeswitched', 'rawanswer', 'thinking', 'planheading', 'execute', 'discard', 'undo',
    'discarded', 'lookedup', 'executing', 'stepfailed', 'planblocked', 'you', 'fredki', 'executed', 'stopped',
    'deleteconversation', 'conversationtoolarge', 'attaching', 'attached', 'documentupload', 'questionswriting',
    'questionsprogress', 'questionsdone', 'questionsstopped', 'questionscontinue', 'questionsstop', 'questionsundoall',
    'questionsremoved', 'questionsunreadable', 'retry', 'errortitle', 'questionselapsed', 'questionsremaining',
    'timeseconds', 'timeminutes', 'questionswaiting', 'kindquestions', 'kindglossary', 'kindbook', 'contentwriting',
    'contentdone', 'contentstopped', 'contentremoved',
];
/** Seconds between two questions about the progress of a background job. */
const POLL = 3000;

/**
 * Waits.
 *
 * @param {Number} ms
 * @returns {Promise}
 */
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const S = {};

/**
 * Fills the placeholders {$a->name} of a language string.
 *
 * @param {String} text
 * @param {Object} values
 * @returns {String}
 */
const fill = (text, values) => text.replace(/\{\$a->(\w+)\}/g, (match, key) => (values[key] ?? '') + '');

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
 * Shows the real names for the pseudonyms [[user:ID]] of a report. Only the browser knows the names; FredKI® and the
 * chat history sent to it keep the pseudonyms.
 *
 * @param {String} text
 * @param {Array} names list of {id, name}
 * @returns {String}
 */
const realNames = (text, names) => {
    if (!names || !names.length) {
        return text;
    }
    return String(text).replace(/\[\[user:(\d+)\]\]/g, (token, id) => {
        const found = names.find((item) => String(item.id) === id);
        return found ? found.name : token;
    });
};

/**
 * Calls a web service function.
 *
 * @param {String} methodname
 * @param {Object} args
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Starts the chat.
 *
 * Everything shown in the chat is kept as a list of entries. The entries are saved in the history (Chronik) on
 * the server and drawn again when a conversation is opened, e.g. after opening the chat in full size.
 *
 * @param {Object} config
 * @param {Number} config.contextid context where the chat was opened
 * @param {String} config.area '' for Moodle, 'fredki' for the FredKI® chat (knowledge bases and agents)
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

    const homecontextid = config.contextid;
    config.area = config.area || '';
    const shell = root.querySelector('.fka-shell');
    const messages = root.querySelector('[data-region="messages"]');
    const form = root.querySelector('[data-region="form"]');
    const input = root.querySelector('[data-region="input"]');
    const sendbutton = root.querySelector('[data-action="send"]');
    const empty = root.querySelector('[data-region="empty"]');
    const historypanel = root.querySelector('[data-region="history"]');
    const historylist = root.querySelector('[data-region="historylist"]');
    const historyempty = root.querySelector('[data-region="historyempty"]');
    const historybutton = root.querySelector('[data-action="togglehistory"]');
    const embedded = root.classList.contains('fka-embedded');
    const fileinput = root.querySelector('[data-region="file"]');
    const attachbutton = root.querySelector('[data-action="attach"]');
    const attachment = root.querySelector('[data-region="attachment"]');
    const attachmentname = root.querySelector('[data-region="attachmentname"]');
    const attachmentinfo = root.querySelector('[data-region="attachmentinfo"]');

    let history = [];
    let entries = [];
    let conversationid = 0;
    let busy = false;
    let savetimer = null;
    let uploading = false;
    // Attached document: {name, text, shortened, announced}.
    let doc = null;

    // The open conversation and the text being typed are remembered in the browser, so they survive opening the
    // chat in full size or reloading the page. The conversation itself is stored on the server.
    const statekey = 'local_fredkicommander_' + (config.userid || 0) + '_' + homecontextid;
    const storage = (() => {
        try {
            window.localStorage.setItem('__fka', '1');
            window.localStorage.removeItem('__fka');
            return window.localStorage;
        } catch (e) {
            return null;
        }
    })();
    const readState = () => {
        try {
            return JSON.parse((storage && storage.getItem(statekey)) || '{}') || {};
        } catch (e) {
            return {};
        }
    };
    const writeState = () => {
        if (!storage) {
            return;
        }
        try {
            storage.setItem(statekey, JSON.stringify({id: conversationid, draft: input.value, time: Date.now()}));
        } catch (e) {
            // Not allowed or full: the chat still works.
        }
    };

    const scroll = () => {
        messages.scrollTop = messages.scrollHeight;
    };

    const updateNewChat = () => {
        root.querySelectorAll('.fka-scopebar [data-action="newchat"]').forEach((button) => {
            button.hidden = entries.length === 0;
        });
    };

    const clearMessages = () => {
        messages.replaceChildren();
        if (empty) {
            messages.appendChild(empty);
        }
    };

    const hideEmpty = () => {
        if (empty && empty.parentNode) {
            empty.remove();
        }
    };

    // Saving -----------------------------------------------------------------------------------------------------

    const saveNow = () => {
        savetimer = null;
        if (!entries.length) {
            return Promise.resolve();
        }
        const data = JSON.stringify({entries, history, contextid: config.contextid, area: config.area,
            document: doc ? {name: doc.name, text: doc.text, info: doc.info, announced: doc.announced} : null});
        return call('local_fredkicommander_history', {action: 'save', contextid: homecontextid, id: conversationid, data})
            .then((response) => {
                conversationid = response.id;
                writeState();
                if (!historypanel.hidden) {
                    loadList();
                }
                return response;
            })
            .catch(() => {
                // The history is a convenience; the chat keeps working without it.
            });
    };
    const save = () => {
        updateNewChat();
        if (savetimer) {
            clearTimeout(savetimer);
        }
        savetimer = setTimeout(saveNow, 600);
    };

    const remember = (role, content) => {
        history.push({role, content});
        while (history.length > 12) {
            history.shift();
        }
    };

    // Drawing ----------------------------------------------------------------------------------------------------

    const ICON = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">' +
        '<path fill="currentColor" d="M12 2l1.9 5.6L19.5 9.5l-5.6 1.9L12 17l-1.9-5.6L4.5 9.5l5.6-1.9z' +
        'M19 14l.9 2.6 2.6.9-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9z"/></svg>';
    const avatar = () => {
        const node = el('div', 'fka-avatar');
        node.innerHTML = ICON;
        return node;
    };

    const drawMessage = (role, text) => {
        const row = el('div', 'fka-row fka-row-' + role);
        if (role === 'assistant') {
            row.appendChild(avatar());
        }
        const box = el('div', 'fka-msg fka-' + role);
        box.appendChild(el('span', 'sr-only visually-hidden', (role === 'user' ? S.you : S.fredki) + ': '));
        box.appendChild(el('div', 'fka-text', text));
        row.appendChild(box);
        return row;
    };

    const drawDetails = (summary, text) => {
        const details = el('details', 'fka-debug');
        details.appendChild(el('summary', '', summary));
        details.appendChild(el('pre', '', text));
        return details;
    };

    const drawReads = (items) => {
        const reads = el('div', 'fka-reads');
        reads.appendChild(el('span', 'fka-reads-label', S.lookedup));
        items.forEach((read) => reads.appendChild(el('span', 'fka-chip', read)));
        return reads;
    };

    const undo = (button, entry, logid) => {
        button.disabled = true;
        call('local_fredkicommander_revert', {logid})
            .then((response) => {
                button.replaceWith(el('span', 'fka-undone', response.message));
                entry.undone = entry.undone || {};
                entry.undone[logid] = response.message;
                remember('assistant', response.message);
                save();
                return response;
            })
            .catch((error) => {
                button.disabled = false;
                Notification.exception(error);
            });
    };

    const drawResults = (entry, card) => {
        card = card || el('div', 'fka-plan fka-done');
        const list = el('ul', 'fka-results');
        entry.results.forEach((result) => {
            const item = el('li', result.ok ? 'fka-ok' : 'fka-failed');
            item.appendChild(el('span', '', (result.ok ? '✓ ' : '✗ ') +
                (result.ok ? result.summary : S.stepfailed + ' ' + result.error)));
            const undone = entry.undone && entry.undone[result.logid];
            if (undone) {
                item.appendChild(el('span', 'fka-undone', undone));
            } else if (result.ok && result.revertible) {
                const button = el('button', 'btn btn-link btn-sm fka-undo', S.undo);
                button.type = 'button';
                button.addEventListener('click', () => undo(button, entry, result.logid));
                item.appendChild(button);
            }
            list.appendChild(item);
        });
        card.appendChild(list);
        const stopped = entry.results.length && !entry.results[entry.results.length - 1].ok;
        card.appendChild(el('div', 'fka-status', stopped ? S.stopped : S.executed));
        return card;
    };

    const execute = (card, entry) => {
        const actions = card.querySelector('.fka-actions');
        actions.replaceChildren(el('span', 'fka-status', S.executing));
        call('local_fredkicommander_execute', {contextid: entry.contextid || config.contextid, plan: entry.plan,
            area: entry.contextid ? (entry.area || '') : config.area})
            .then((response) => {
                actions.remove();
                entry.state = 'done';
                entry.results = response.results;
                drawResults(entry, card);
                response.results.filter((result) => result.ok && result.generate > 0).forEach((result) => startQuestions(result));
                remember('assistant', S.executed + '\n' + response.results.map((r) => r.ok ? r.summary :
                    S.stepfailed + ' ' + r.error).join('\n'));
                save();
                scroll();
                return response;
            })
            .catch((error) => {
                actions.replaceChildren();
                Notification.exception(error);
            });
    };

    const drawPlan = (entry, live) => {
        const card = el('div', 'fka-plan');
        card.appendChild(el('div', 'fka-planheading', S.planheading));
        const list = el('ol', 'fka-steps');
        let allok = true;
        entry.steps.forEach((step) => {
            const item = el('li', step.ok ? '' : 'fka-blocked', step.preview);
            if (!step.ok) {
                allok = false;
                item.appendChild(el('div', 'fka-error', step.error));
            }
            list.appendChild(item);
        });
        card.appendChild(list);
        if (entry.state === 'done' && entry.results) {
            drawResults(entry, card);
            return card;
        }
        if (!live || entry.state === 'discarded') {
            card.appendChild(el('div', 'fka-status', S.discarded));
            return card;
        }
        const actions = el('div', 'fka-actions');
        if (allok) {
            const run = el('button', 'btn btn-primary btn-sm fka-pill', S.execute);
            run.type = 'button';
            run.addEventListener('click', () => execute(card, entry));
            actions.appendChild(run);
        } else {
            actions.appendChild(el('span', 'fka-error', S.planblocked));
        }
        const discard = el('button', 'btn btn-outline-secondary btn-sm fka-pill', S.discard);
        discard.type = 'button';
        discard.addEventListener('click', () => {
            entry.state = 'discarded';
            actions.replaceChildren(el('span', 'fka-status', S.discarded));
            remember('user', S.discarded);
            save();
        });
        actions.appendChild(discard);
        card.appendChild(actions);
        return card;
    };

    // Quiz questions from a document, written a few at a time ----------------------------------------------------

    const cards = new WeakMap();
    const timers = new Map();

    const duration = (ms) => {
        const seconds = Math.max(1, Math.round(ms / 1000));
        return seconds < 90 ? S.timeseconds.replace('{$a}', seconds) : S.timeminutes.replace('{$a}', Math.round(seconds / 60));
    };

    const progressText = (entry) => {
        let text = fill(S.questionsprogress, {done: entry.done, total: entry.total});
        if (entry.state === 'running' && entry.done === 0 && entry.waiting > 60) {
            return text + ' · ' + S.questionswaiting;
        }
        // The estimate only counts the time the background task really works (not the wait for the cron).
        const run = entry.runfrom;
        if (entry.state === 'running' && run) {
            const now = Date.now();
            if (entry.lastdone && entry.lastdone.done > run.done) {
                const perquestion = (entry.lastdone.t - run.t) / (entry.lastdone.done - run.done);
                const left = Math.max(perquestion * (entry.total - entry.done) - (now - entry.lastdone.t), 5000);
                text += ' · ' + S.questionsremaining.replace('{$a}', duration(left));
            } else {
                text += ' · ' + S.questionselapsed.replace('{$a}', duration(now - run.t));
            }
        }
        return text;
    };

    setInterval(() => {
        timers.forEach((node, entry) => {
            if (entry.state !== 'running' || !node.isConnected) {
                timers.delete(entry);
                return;
            }
            node.textContent = progressText(entry);
        });
    }, 1000);

    const renderQuestions = (entry) => {
        const card = cards.get(entry);
        if (!card) {
            return;
        }
        card.replaceChildren();
        card.classList.toggle('fka-running', entry.state === 'running');
        const head = el('div', 'fka-progress-head');
        head.appendChild(el('span', 'fka-progress-icon', {done: '✓', undone: '↺'}[entry.state] || ''));
        const titles = el('div', 'fka-progress-titles');
        titles.appendChild(el('div', 'fka-progress-title', progressTitle(entry)));
        if (entry.quiz && entry.state === 'running') {
            titles.appendChild(el('div', 'fka-progress-sub', entry.quiz + (entry.focus ? ' · ' + entry.focus : '')));
        }
        head.appendChild(titles);
        card.appendChild(head);
        if (entry.state !== 'undone') {
            const bar = el('div', 'fka-progress');
            const fillbar = el('div', 'fka-progress-bar');
            fillbar.style.width = Math.round(100 * Math.min(entry.done, entry.total) / Math.max(1, entry.total)) + '%';
            bar.appendChild(fillbar);
            card.appendChild(bar);
            const count = el('div', 'fka-progress-count', progressText(entry));
            card.appendChild(count);
            if (entry.state === 'running') {
                timers.set(entry, count);
            }
        }
        if (entry.error && entry.state === 'stopped') {
            card.appendChild(el('div', 'fka-error', entry.error));
        }
        const actions = progressActions(entry);
        if (actions.children.length) {
            card.appendChild(actions);
        }
    };

    const kindLabel = (entry) => S['kind' + (entry.kind || 'questions')] || S.kindquestions;

    const progressTitle = (entry) => {
        const values = {done: entry.done, total: entry.total, quiz: entry.quiz, kind: kindLabel(entry)};
        switch (entry.state) {
            case 'done':
                return fill(S.contentdone, values);
            case 'stopped':
                return fill(S.contentstopped, values);
            case 'undone':
                return S.contentremoved.replace('{$a}', kindLabel(entry));
            default: {
                const label = kindLabel(entry);
                return S.contentwriting.replace('{$a}', label.charAt(0).toUpperCase() + label.slice(1));
            }
        }
    };

    const progressActions = (entry) => {
        const actions = el('div', 'fka-actions');
        const button = (label, className, handler) => {
            const node = el('button', 'btn btn-sm fka-pill ' + className, label);
            node.type = 'button';
            node.addEventListener('click', handler);
            actions.appendChild(node);
        };
        if (entry.state === 'running') {
            button(S.questionsstop, 'btn-outline-secondary', (e) => stopQuestions(entry, e.currentTarget));
        } else if (entry.state === 'stopped' && entry.done < entry.total) {
            button(S.questionscontinue, 'btn-primary', () => startJob(entry));
        }
        if (entry.state !== 'running' && entry.state !== 'undone' && entry.logids.length) {
            button(S.questionsundoall, 'btn-link fka-undo', (e) => undoQuestions(entry, e.currentTarget));
        }
        return actions;
    };

    const drawQuestions = (entry, live) => {
        if (!live && entry.state === 'running') {
            if (entry.jobid) {
                // The job keeps running on the server: show its progress again.
                setTimeout(() => poll(entry), 0);
            } else {
                entry.state = 'stopped';
            }
        }
        const card = el('div', 'fka-plan fka-progress-card');
        cards.set(entry, card);
        renderQuestions(entry);
        return card;
    };

    const polling = new WeakSet();

    const applyStatus = (entry, status) => {
        entry.done = (entry.base || 0) + status.done;
        entry.logids = (entry.baselogids || []).concat(status.logids);
        entry.waiting = status.waiting;
        entry.error = status.error;
        if (status.status === 'running') {
            if (!entry.runfrom) {
                entry.runfrom = {t: Date.now(), done: entry.done};
            } else if (!entry.lastdone || entry.done > entry.lastdone.done) {
                entry.lastdone = {t: Date.now(), done: entry.done};
            }
        }
        if (status.status === 'done') {
            entry.state = 'done';
            entry.error = '';
        } else if (['stopped', 'failed'].includes(status.status)) {
            entry.state = 'stopped';
        } else {
            entry.state = 'running';
        }
    };

    const finish = (entry) => {
        delete entry.runfrom;
        delete entry.lastdone;
        remember('assistant', progressTitle(entry));
    };

    const poll = async(entry) => {
        if (polling.has(entry)) {
            return;
        }
        polling.add(entry);
        let misses = 0;
        let wait = 0;
        while (entry.state === 'running' && entry.jobid && misses < 20) {
            await sleep(wait);
            const before = entry.done;
            const started = Date.now();
            try {
                // The open chat writes the next batch itself (no cron needed). If the background task is working
                // on the job right now, the server only reports the progress.
                const status = await call('local_fredkicommander_questions', {action: 'step',
                    contextid: config.contextid, jobid: entry.jobid});
                misses = 0;
                applyStatus(entry, status);
                if (entry.done !== before || entry.state !== 'running') {
                    save();
                }
            } catch (error) {
                // A short network problem or a time limit of the web server: try again.
                misses++;
            }
            // Go on at once after a batch; wait a little while someone else is working on the job.
            wait = Date.now() - started > POLL ? 500 : POLL;
            renderQuestions(entry);
            scroll();
        }
        polling.delete(entry);
        if (entry.state !== 'running') {
            finish(entry);
            save();
        }
    };

    const startJob = async(entry) => {
        entry.base = entry.done;
        entry.baselogids = entry.logids.slice();
        entry.state = 'running';
        entry.error = '';
        delete entry.runfrom;
        delete entry.lastdone;
        renderQuestions(entry);
        try {
            const status = await call('local_fredkicommander_questions', {action: 'start', contextid: config.contextid,
                cmid: entry.cmid, total: entry.total - entry.done, focus: entry.focus || '', document: doc ? doc.text : '',
                kind: entry.kind || 'questions'});
            entry.jobid = status.jobid;
            applyStatus(entry, status);
            save();
            poll(entry);
        } catch (error) {
            entry.state = 'stopped';
            entry.error = plainText(error && (error.message || error.error)) || S.agenttimeout;
            renderQuestions(entry);
            save();
        }
    };

    const stopQuestions = async(entry, node) => {
        node.disabled = true;
        try {
            const status = await call('local_fredkicommander_questions', {action: 'stop', contextid: config.contextid,
                jobid: entry.jobid});
            applyStatus(entry, status);
        } catch (error) {
            node.disabled = false;
            Notification.exception(error);
        }
        renderQuestions(entry);
        save();
    };

    const startQuestions = (result) => {
        const entry = add({t: 'questions', kind: result.kind || 'questions', cmid: result.cmid, quiz: result.quiz || '',
            focus: result.focus || '',
            total: result.generate, done: 0, logids: [], state: 'running', error: '', jobid: 0});
        startJob(entry);
    };

    const undoQuestions = async(entry, node) => {
        node.disabled = true;
        try {
            for (const logid of entry.logids.slice().reverse()) {
                await call('local_fredkicommander_revert', {logid});
            }
            entry.logids = [];
            entry.baselogids = [];
            entry.done = 0;
            entry.base = 0;
            entry.state = 'undone';
            remember('assistant', S.contentremoved.replace('{$a}', kindLabel(entry)));
        } catch (error) {
            node.disabled = false;
            Notification.exception(error);
        }
        renderQuestions(entry);
        save();
    };

    const drawError = (entry) => {
        const card = el('div', 'fka-errorcard');
        const head = el('div', 'fka-errorcard-head');
        head.appendChild(el('span', 'fka-errorcard-icon', '!'));
        head.appendChild(el('span', 'fka-errorcard-title', S.errortitle));
        card.appendChild(head);
        card.appendChild(el('div', 'fka-errorcard-text', entry.text));
        if (entry.retry) {
            const again = el('button', 'btn btn-primary btn-sm fka-pill', S.retry);
            again.type = 'button';
            again.addEventListener('click', () => send(entry.retry, true));
            const actions = el('div', 'fka-actions');
            actions.appendChild(again);
            card.appendChild(actions);
        }
        if (entry.details) {
            card.appendChild(drawDetails(S.errordetails, entry.details));
        }
        return card;
    };

    const draw = (entry, live) => {
        switch (entry.t) {
            case 'user':
                return drawMessage(entry.t, entry.text);
            case 'assistant':
                return drawMessage(entry.t, realNames(entry.text, entry.names));
            case 'reads':
                return drawReads(entry.items || []);
            case 'details':
                return drawDetails(entry.summary, entry.text);
            case 'divider':
                return el('div', 'fka-divider', entry.text);
            case 'questions':
                return drawQuestions(entry, live);
            case 'error':
                return drawError(entry);
            case 'file': {
                const row = el('div', 'fka-row fka-row-user');
                row.appendChild(el('span', 'fka-file-entry', S.attached + ': ' + entry.name));
                return row;
            }
            case 'results':
                return drawResults(entry);
            case 'plan':
                return drawPlan(entry, live);
            default:
                return null;
        }
    };

    /**
     * Adds an entry to the conversation and shows it.
     *
     * @param {Object} entry
     * @returns {Object} the entry
     */
    const add = (entry) => {
        hideEmpty();
        entries.push(entry);
        const node = draw(entry, true);
        if (node) {
            messages.appendChild(node);
        }
        scroll();
        save();
        return entry;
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

    // Input ------------------------------------------------------------------------------------------------------

    const autosize = () => {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 160) + 'px';
        sendbutton.disabled = busy || uploading || !input.value.trim();
        attachbutton.disabled = busy || uploading;
    };

    const setBusy = (value) => {
        busy = value;
        input.disabled = value;
        autosize();
    };

    const plainText = (html) => {
        // DOMParser runs no scripts and loads no images, unlike innerHTML on an element of the page.
        const parsed = new DOMParser().parseFromString(String(html || ''), 'text/html');
        return (parsed.body.textContent || '').trim();
    };

    const showError = (error, retry) => {
        const message = plainText(error && (error.message || error.error));
        // Technical details help to find the cause (e.g. a timeout of the web server).
        const info = {};
        ['errorcode', 'message', 'error', 'exception', 'debuginfo', 'backtrace', 'status', 'statusText'].forEach((key) => {
            if (error && error[key] !== undefined && error[key] !== '') {
                info[key] = error[key];
            }
        });
        if (!Object.keys(info).length) {
            info.error = String(error);
        }
        add({t: 'error', text: message || S.agenttimeout, details: JSON.stringify(info, null, 2), retry: retry || ''});
    };

    const send = (text, again) => {
        if (busy || !text.trim()) {
            return;
        }
        if (doc && !doc.announced) {
            add({t: 'file', name: doc.name});
            doc.announced = true;
        }
        if (!again) {
            add({t: 'user', text});
        }
        const thinking = addTyping();
        setBusy(true);
        const previous = JSON.stringify(history);
        if (!again) {
            remember('user', text);
        }
        let pending = [];
        const args = {contextid: config.contextid, message: text, history: previous, area: config.area,
            origincontextid: homecontextid};
        if (doc) {
            args.document = doc.text;
            args.documentname = doc.name;
        }
        call('local_fredkicommander_chat', args)
            .then((response) => {
                thinking.remove();
                // FredKI handed the instruction over to another area: switch the tabs, the plan belongs there.
                const target = response.switchto || {};
                if (target.contextid) {
                    const tab = root.querySelector('[data-action="scope"][data-contextid="' + target.contextid +
                        '"][data-area="' + (target.area || '') + '"]');
                    switchScope(target.contextid, tab ? tab.dataset.label : '', target.area);
                    args.contextid = config.contextid;
                    args.area = config.area;
                }
                if (response.reads.length) {
                    add({t: 'reads', items: response.reads});
                }
                if (response.reply) {
                    add({t: 'assistant', text: response.reply, names: response.names || []});
                }
                if (response.debug) {
                    add({t: 'details', summary: S.rawanswer, text: response.debug});
                }
                const planText = response.steps.map((step) => step.index + '. ' + step.preview).join('\n');
                remember('assistant', response.reply + (planText ? '\n' + S.planheading + '\n' + planText : ''));
                if (response.executed) {
                    add({t: 'results', results: response.results});
                    pending = response.results.filter((result) => result.ok && result.generate > 0);
                    remember('assistant', S.executed + '\n' + response.results.map((r) => r.ok ? r.summary :
                        S.stepfailed + ' ' + r.error).join('\n'));
                } else if (response.steps.length) {
                    const steps = response.steps.map((step) => ({preview: step.preview, ok: step.ok, error: step.error}));
                    // The plan belongs to the area it was made in, even if the user switches before confirming.
                    add({t: 'plan', steps, plan: response.plan, state: 'open', contextid: args.contextid, area: args.area});
                }
                save();
                return response;
            })
            .catch((error) => {
                thinking.remove();
                showError(error, text);
            })
            .finally(() => {
                setBusy(false);
                input.focus();
                pending.forEach((result) => startQuestions(result));
            });
    };

    // Attached document --------------------------------------------------------------------------------------------

    const showDocument = () => {
        attachment.classList.remove('fka-error-state');
        if (!doc) {
            attachment.hidden = true;
            return;
        }
        attachment.hidden = false;
        attachmentname.textContent = doc.name;
        attachmentinfo.textContent = doc.info || '';
    };

    const removeDocument = () => {
        doc = null;
        fileinput.value = '';
        showDocument();
        save();
    };

    const uploadDocument = async(file) => {
        if (!file || busy || uploading) {
            return;
        }
        uploading = true;
        autosize();
        attachment.hidden = false;
        attachment.classList.remove('fka-error-state');
        attachmentname.textContent = file.name;
        attachmentinfo.textContent = S.attaching;
        const body = new FormData();
        body.append('file', file);
        body.append('contextid', config.contextid);
        body.append('sesskey', Config.sesskey);
        try {
            const response = await window.fetch(Config.wwwroot + '/local/fredkicommander/upload.php',
                {method: 'POST', body, credentials: 'same-origin'});
            const result = await response.json();
            if (result.error || typeof result.text !== 'string') {
                throw new Error(result.error || S.documentupload);
            }
            doc = {name: result.name, text: result.text, info: result.info || '', announced: false};
            showDocument();
            save();
            input.focus();
        } catch (error) {
            doc = null;
            attachment.hidden = false;
            attachment.classList.add('fka-error-state');
            attachmentname.textContent = file.name;
            attachmentinfo.textContent = (error && error.message) || S.documentupload;
        } finally {
            uploading = false;
            fileinput.value = '';
            autosize();
        }
    };

    attachbutton.addEventListener('click', () => fileinput.click());
    fileinput.addEventListener('change', () => uploadDocument(fileinput.files[0]));
    // Paste an image (e.g. a screenshot) or a copied file into the input field. Text keeps its normal paste:
    // Word or Excel also put a picture of the copied text into the clipboard.
    input.addEventListener('paste', (e) => {
        const data = e.clipboardData;
        if (!data || (data.getData('text/plain') || '').trim() !== '') {
            return;
        }
        const file = Array.from(data.files || []).find((f) => f && f.size > 0);
        if (!file) {
            return;
        }
        e.preventDefault();
        let name = file.name;
        if (!name || /^image\.(png|jpe?g|gif|webp)$/i.test(name)) {
            const stamp = new Date().toISOString().slice(0, 19).replace(/[-:]/g, '').replace('T', '-');
            const ext = ((file.type || '').split('/')[1] || 'png').replace('jpeg', 'jpg');
            name = 'image-' + stamp + '.' + ext;
        }
        uploadDocument(new File([file], name, {type: file.type}));
    });
    root.querySelector('[data-action="removedocument"]').addEventListener('click', removeDocument);
    shell.addEventListener('dragover', (e) => {
        if (e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files')) {
            e.preventDefault();
            shell.classList.add('fka-dragover');
        }
    });
    shell.addEventListener('dragleave', (e) => {
        if (!shell.contains(e.relatedTarget)) {
            shell.classList.remove('fka-dragover');
        }
    });
    shell.addEventListener('drop', (e) => {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
            e.preventDefault();
            shell.classList.remove('fka-dragover');
            uploadDocument(e.dataTransfer.files[0]);
        }
    });

    // Scope switch (course / website) ----------------------------------------------------------------------------

    const markScope = (contextid, area) => {
        root.querySelectorAll('[data-action="scope"]').forEach((tab) => {
            const active = parseInt(tab.dataset.contextid, 10) === contextid && (tab.dataset.area || '') === (area || '');
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-pressed', active ? 'true' : 'false');
            // The text in the middle of an empty chat says what can be set up in this area.
            const introtext = root.querySelector('[data-region="introtext"]');
            if (active && introtext && tab.dataset.intro) {
                introtext.textContent = tab.dataset.intro;
                introtext.innerHTML = introtext.innerHTML.replace(/®/g, '<sup>®</sup>');
            }
        });
    };

    const switchScope = (contextid, label, area) => {
        contextid = parseInt(contextid, 10);
        area = area || '';
        if (!contextid || (contextid === config.contextid && area === config.area)) {
            return;
        }
        config.contextid = contextid;
        config.area = area;
        markScope(contextid, area);
        if (entries.length) {
            add({t: 'divider', text: S.scopeswitched + ' ' + (label || '')});
        }
        input.focus();
    };

    root.querySelectorAll('[data-action="scope"]').forEach((tab) => {
        tab.addEventListener('click', () => switchScope(tab.dataset.contextid, tab.dataset.label, tab.dataset.area));
    });

    // History (Chronik) ------------------------------------------------------------------------------------------

    const startNew = () => {
        if (busy) {
            return;
        }
        if (savetimer) {
            clearTimeout(savetimer);
            savetimer = null;
        }
        conversationid = 0;
        entries = [];
        history = [];
        doc = null;
        showDocument();
        clearMessages();
        input.value = '';
        autosize();
        writeState();
        updateNewChat();
        markList();
        input.focus();
    };

    const open = (id) => {
        if (busy) {
            return Promise.resolve();
        }
        return call('local_fredkicommander_history', {action: 'get', contextid: homecontextid, id})
            .then((response) => {
                const data = JSON.parse(response.data || '{}');
                conversationid = response.id;
                entries = Array.isArray(data.entries) ? data.entries : [];
                history = Array.isArray(data.history) ? data.history : [];
                doc = data.document && typeof data.document.text === 'string' ? data.document : null;
                showDocument();
                clearMessages();
                if (entries.length) {
                    hideEmpty();
                }
                entries.forEach((entry) => {
                    const node = draw(entry, false);
                    if (node) {
                        messages.appendChild(node);
                    }
                });
                const scope = parseInt(data.contextid, 10);
                const area = data.area || '';
                if (scope && root.querySelector('[data-action="scope"][data-contextid="' + scope + '"][data-area="' +
                        area + '"]')) {
                    config.contextid = scope;
                    config.area = area;
                    markScope(scope, area);
                }
                writeState();
                updateNewChat();
                markList();
                scroll();
                return response;
            });
    };

    const markList = () => {
        historylist.querySelectorAll('.fka-history-item').forEach((item) => {
            item.classList.toggle('active', parseInt(item.dataset.id, 10) === conversationid);
        });
    };

    const formatDate = (timestamp) => {
        const date = new Date(timestamp * 1000);
        const today = new Date();
        if (date.toDateString() === today.toDateString()) {
            return date.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'});
        }
        return date.toLocaleDateString([], {day: 'numeric', month: 'short'}) + ', ' +
            date.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'});
    };

    const openFromList = (id) => {
        open(id)
            .then(() => {
                if (!shell.classList.contains('fka-docked')) {
                    toggleHistory(false);
                }
                return null;
            })
            .catch(Notification.exception);
    };

    const deleteFromList = (id) => {
        call('local_fredkicommander_history', {action: 'delete', contextid: homecontextid, id})
            .then(() => {
                if (id === conversationid) {
                    startNew();
                }
                loadList();
                return null;
            })
            .catch(Notification.exception);
    };

    const historyItem = (conversation) => {
        const item = el('li', 'fka-history-item');
        item.dataset.id = conversation.id;
        const openbutton = el('button', 'fka-history-open');
        openbutton.type = 'button';
        openbutton.appendChild(el('span', 'fka-history-name', conversation.title || '…'));
        openbutton.appendChild(el('span', 'fka-history-date', formatDate(conversation.timemodified)));
        openbutton.addEventListener('click', () => openFromList(conversation.id));
        const deletebutton = el('button', 'fka-history-delete', '×');
        deletebutton.type = 'button';
        deletebutton.title = S.deleteconversation;
        deletebutton.setAttribute('aria-label', S.deleteconversation + ': ' + (conversation.title || ''));
        deletebutton.addEventListener('click', () => deleteFromList(conversation.id));
        item.appendChild(openbutton);
        item.appendChild(deletebutton);
        return item;
    };

    const loadList = () => call('local_fredkicommander_history', {action: 'list', contextid: homecontextid})
        .then((response) => {
            historylist.replaceChildren(...response.conversations.map(historyItem));
            historyempty.hidden = response.conversations.length > 0;
            markList();
            return response;
        })
        .catch(Notification.exception);

    const toggleHistory = (show) => {
        show = show === undefined ? historypanel.hidden : show;
        historypanel.hidden = !show;
        historybutton.setAttribute('aria-expanded', show ? 'true' : 'false');
        if (!embedded) {
            shell.classList.toggle('fka-docked', show && window.innerWidth >= 900);
        }
        if (show) {
            loadList();
        }
    };

    historybutton.addEventListener('click', () => toggleHistory());
    root.querySelector('[data-action="closehistory"]').addEventListener('click', () => toggleHistory(false));
    root.querySelectorAll('[data-action="newchat"]').forEach((button) => {
        button.addEventListener('click', () => {
            startNew();
            if (!shell.classList.contains('fka-docked')) {
                toggleHistory(false);
            }
        });
    });

    // Start ------------------------------------------------------------------------------------------------------

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const text = input.value;
        input.value = '';
        autosize();
        writeState();
        send(text);
    });
    input.addEventListener('input', () => {
        autosize();
        writeState();
    });
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.requestSubmit();
        }
    });
    window.addEventListener('pagehide', () => {
        writeState();
        if (savetimer) {
            clearTimeout(savetimer);
            saveNow();
        }
    });

    const state = readState();
    if (state.draft) {
        input.value = state.draft;
    }
    autosize();
    if (state.id) {
        open(parseInt(state.id, 10)).catch(() => {
            conversationid = 0;
            writeState();
        });
    }
    if (!embedded && window.innerWidth >= 900) {
        toggleHistory(true);
    }
};

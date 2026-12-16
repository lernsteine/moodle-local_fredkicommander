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
 * Settings of FredKI® Commander: check the connection to FredKI® and choose area and models from lists.
 *
 * @module     local_fredkicommander/settings
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getStrings} from 'core/str';

const PREFIX = 's_local_fredkicommander_';

/**
 * Value of a field of the settings form (also before saving).
 *
 * @param {String} name setting name
 * @returns {String}
 */
const value = (name) => {
    const field = document.querySelector('[name="' + PREFIX + name + '"]');
    return field ? String(field.value || '').trim() : '';
};

/**
 * Fills a list, keeping the chosen value (marked if FredKI® does not know it).
 *
 * @param {HTMLSelectElement} select
 * @param {Array} choices [{value, label}]
 * @param {String} unknown label suffix for a saved value that FredKI® does not have
 */
const fill = (select, choices, unknown) => {
    const current = select.value;
    const empty = select.options[0];
    select.replaceChildren(empty);
    let found = current === '';
    choices.forEach((choice) => {
        const option = document.createElement('option');
        option.value = choice.value;
        option.textContent = choice.label;
        if (choice.value === current) {
            option.selected = true;
            found = true;
        }
        select.appendChild(option);
    });
    if (!found) {
        const option = document.createElement('option');
        option.value = current;
        option.textContent = current + ' ' + unknown;
        option.selected = true;
        select.appendChild(option);
    }
    const hint = select.parentNode.querySelector('[data-region="fredkichoicehint"]');
    if (hint) {
        hint.hidden = true;
    }
};

/**
 * Sets up the button "Check connection".
 */
export const init = async() => {
    const button = document.querySelector('[data-action="fredkicheck"]');
    const status = document.querySelector('[data-region="fredkicheckstatus"]');
    if (!button || button.dataset.ready) {
        return;
    }
    button.dataset.ready = '1';
    const [checking, unknown, onlyknowledge, onlyagents] = await getStrings([
        {key: 'fredkichecking', component: 'local_fredkicommander'},
        {key: 'fredkichoiceunknown', component: 'local_fredkicommander'},
        {key: 'fredkifolderonlyknowledge', component: 'local_fredkicommander'},
        {key: 'fredkifolderonlyagents', component: 'local_fredkicommander'},
    ]);

    const check = (quiet) => {
        const args = {
            url: value('fredkiurl'),
            user: value('fredkiuser'),
            password: value('fredkipassword'),
            workspace: value('fredkiworkspace') || 'default',
            adminpath: value('fredkiadminpath') || '/admin',
        };
        if (quiet && (!args.url || !args.user)) {
            return;
        }
        button.disabled = true;
        status.className = 'ml-2 ms-2 text-muted';
        status.textContent = checking;
        // Native promise: the AJAX promise of Moodle has no finally().
        Promise.resolve(Ajax.call([{methodname: 'local_fredkicommander_fredki_check', args}])[0])
            .then((result) => {
                status.className = 'ml-2 ms-2 ' + (result.ok ? 'text-success' : 'text-danger');
                status.textContent = (result.ok ? '✓ ' : '✗ ') + result.message;
                if (!result.ok) {
                    return result;
                }
                const lists = {
                    folder: result.folders.map((folder) => ({value: folder.name, label: folder.name +
                        (folder.knowledge && !folder.agents ? ' ' + onlyknowledge : '') +
                        (folder.agents && !folder.knowledge ? ' ' + onlyagents : '')})),
                    llm: result.llm.map((name) => ({value: name, label: name})),
                    embedding: result.embedding.map((name) => ({value: name, label: name})),
                };
                document.querySelectorAll('select[data-fredkichoice]').forEach((select) => {
                    fill(select, lists[select.dataset.fredkichoice] || [], unknown);
                });
                return result;
            })
            .catch((error) => {
                status.className = 'ml-2 ms-2 text-danger';
                status.textContent = '✗ ' + (error.message || error.error || String(error));
            })
            .finally(() => {
                button.disabled = false;
            });
    };

    button.addEventListener('click', () => check(false));
    // With saved access data the lists are filled right away.
    check(true);
};

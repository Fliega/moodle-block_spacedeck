// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Deck management page of the SpaceDeck block: delete confirmation and import from CSV or Anki text.
 *
 * @module     block_spacedeck/deck_manager
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';

/**
 * Ask before a card is deleted, then send the form.
 *
 * @param {HTMLElement} root Page root.
 */
const registerDeleteConfirm = (root) => {
    root.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-confirm="delete"]');
        if (!button) {
            return;
        }
        event.preventDefault();
        Notification.saveCancelPromise(
            getString('deletecard', 'block_spacedeck'),
            getString('deletecardconfirm', 'block_spacedeck'),
            getString('delete', 'core'),
        ).then(() => {
            const form = button.form;
            const action = document.createElement('input');
            action.type = 'hidden';
            action.name = 'action';
            action.value = 'delete';
            form.append(action);
            form.submit();
            return true;
        }).catch(() => false);
    });
};

/**
 * Guess the format of a file from its name.
 *
 * @param {string} name File name.
 * @returns {string|null} csv, tsv or null when unknown.
 */
const formatFromName = (name) => {
    const lower = name.toLowerCase();
    if (lower.endsWith('.tsv') || lower.endsWith('.txt')) {
        return 'tsv';
    }
    return lower.endsWith('.csv') ? 'csv' : null;
};

/**
 * Show the result of an import.
 *
 * @param {HTMLElement} region Result region.
 * @param {Object} result Web service result.
 * @returns {Promise<void>}
 */
const showResult = async(region, result) => {
    region.replaceChildren();
    const summary = document.createElement('div');
    summary.className = result.created ? 'alert alert-success' : 'alert alert-warning';
    summary.textContent = await getString('importdone', 'block_spacedeck', {
        created: result.created,
        skipped: result.errors.length,
    });
    region.append(summary);
    if (!result.errors.length) {
        return;
    }
    const list = document.createElement('ul');
    list.className = 'small text-body-secondary';
    const rowlabel = await getString('importrow', 'block_spacedeck');
    result.errors.forEach((error) => {
        const item = document.createElement('li');
        item.textContent = `${rowlabel.replace('{$a}', error.row)}: ${error.message}`;
        list.append(item);
    });
    region.append(list);
};

/**
 * Wire up the import form.
 *
 * @param {HTMLFormElement} form Import form.
 * @param {number} courseid Course.
 */
const registerImport = (form, courseid) => {
    const content = form.elements.content;
    const format = form.elements.format;
    const result = form.querySelector('[data-region="import-result"]');
    const listlink = form.querySelector('[data-region="import-list"]');
    const submit = form.querySelector('button[type="submit"]');

    form.elements.file.addEventListener('change', () => {
        const file = form.elements.file.files[0];
        if (!file) {
            return;
        }
        const guessed = formatFromName(file.name);
        if (guessed) {
            format.value = guessed;
        }
        const reader = new FileReader();
        reader.addEventListener('load', () => {
            content.value = String(reader.result);
            content.classList.remove('is-invalid');
        });
        reader.readAsText(file);
    });

    form.addEventListener('submit', async(event) => {
        event.preventDefault();
        const text = content.value.trim();
        content.classList.toggle('is-invalid', text === '');
        if (text === '') {
            content.focus();
            return;
        }
        const pending = new Pending('block_spacedeck/deck_manager:import');
        submit.disabled = true;
        try {
            const response = await Promise.resolve(Ajax.call([{
                methodname: 'block_spacedeck_import_cards',
                args: {courseid, content: content.value, format: format.value},
            }])[0]);
            await showResult(result, response);
            if (response.created) {
                content.value = '';
                form.elements.file.value = '';
                listlink.hidden = false;
            }
        } catch (error) {
            Notification.exception(error);
        } finally {
            submit.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Set up the management page.
 *
 * @param {number} courseid Course.
 */
export const init = (courseid) => {
    const root = document.querySelector(`[data-region="spacedeck-manage"][data-courseid="${courseid}"]`);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    registerDeleteConfirm(root);
    const form = root.querySelector('[data-region="import-form"]');
    if (form) {
        registerImport(form, courseid);
    }
};

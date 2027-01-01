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
 * Deck management page of the SpaceDeck block: delete confirmation, import from CSV, Anki text or Moodle XML,
 * and turning question bank categories into cards.
 *
 * @module     block_spacedeck/deck_manager
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {clear, IMPORT_TIMEOUT, prepare, request, tell} from 'block_spacedeck/request';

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
    if (lower.endsWith('.xml')) {
        return 'xml';
    }
    return lower.endsWith('.csv') ? 'csv' : null;
};

/**
 * Show the result of an import.
 *
 * @param {HTMLElement} region Result region.
 * @param {Object} result Web service result.
 * @param {string} summaryText Summary line.
 * @param {string|null} noteText Extra line under the summary, or null.
 * @returns {Promise<void>}
 */
const showResult = async(region, result, summaryText, noteText = null) => {
    region.replaceChildren();
    const summary = document.createElement('div');
    summary.className = result.created ? 'alert alert-success' : 'alert alert-warning';
    summary.textContent = summaryText;
    region.append(summary);
    if (noteText) {
        const note = document.createElement('p');
        note.className = 'small';
        note.textContent = noteText;
        region.append(note);
    }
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
 * Text of a file, also of one that was not saved as UTF-8.
 *
 * Spreadsheets save "Unicode text" as UTF-16, and CSV in the character set of Windows. Read as UTF-8, every umlaut and
 * accent of such a file is lost.
 *
 * @param {File} file
 * @returns {Promise<string>}
 */
const readFile = async(file) => {
    const bytes = new Uint8Array(await file.arrayBuffer());
    if (bytes[0] === 0xFF && bytes[1] === 0xFE) {
        return new TextDecoder('utf-16le').decode(bytes);
    }
    try {
        return new TextDecoder('utf-8', {fatal: true}).decode(bytes);
    } catch (error) {
        return new TextDecoder('windows-1252').decode(bytes);
    }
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
        readFile(file).then((text) => {
            content.value = text;
            content.classList.remove('is-invalid');
            return text;
        }).catch(Notification.exception);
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
        clear(form);
        try {
            const response = await request('block_spacedeck_import_cards', {
                courseid,
                content: content.value,
                format: format.value,
            }, IMPORT_TIMEOUT);
            const summary = await getString('importdone', 'block_spacedeck', {
                created: response.created,
                skipped: response.errors.length,
            });
            await showResult(result, response, summary);
            if (response.created) {
                content.value = '';
                form.elements.file.value = '';
                listlink.hidden = false;
            }
        } catch (error) {
            result.replaceChildren();
            tell(form, error);
        } finally {
            submit.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Wire up the question bank form.
 *
 * @param {HTMLFormElement} form Question bank form.
 * @param {number} courseid Course.
 */
const registerQuestionBank = (form, courseid) => {
    const result = form.querySelector('[data-region="import-result"]');
    const listlink = form.querySelector('[data-region="import-list"]');
    const submit = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', async(event) => {
        event.preventDefault();
        const pending = new Pending('block_spacedeck/deck_manager:questions');
        submit.disabled = true;
        clear(form);
        try {
            const response = await request('block_spacedeck_import_questions', {
                courseid,
                categoryid: Number(form.elements.categoryid.value),
                subcategories: form.elements.subcategories.checked,
                tags: form.elements.tags.value,
            }, IMPORT_TIMEOUT);
            const summary = await getString('importquestionsdone', 'block_spacedeck', {
                created: response.created,
                existing: response.existing,
                skipped: response.errors.length,
            });
            const note = response.remaining ?
                await getString('importquestionsremaining', 'block_spacedeck', response.remaining) : null;
            await showResult(result, response, summary, note);
            if (response.created) {
                listlink.hidden = false;
            }
        } catch (error) {
            result.replaceChildren();
            tell(form, error);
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
    prepare();
    registerDeleteConfirm(root);
    const form = root.querySelector('[data-region="import-form"]');
    if (form) {
        registerImport(form, courseid);
    }
    const qbank = root.querySelector('[data-region="qbank-form"]');
    if (qbank) {
        registerQuestionBank(qbank, courseid);
    }
};

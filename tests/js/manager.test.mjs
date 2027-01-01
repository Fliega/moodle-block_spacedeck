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
 * The import and the delete button on the deck page.
 *
 * @module     block_spacedeck/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, seen, send, server, settle, template, texts, type} from './kit/moodle.mjs';
import {show} from './site.mjs';

const IMPORT = 'block_spacedeck_import_cards';
const QUESTIONS = 'block_spacedeck_import_questions';

const open = async(tab) => {
    show(template('manage_deck', {courseid: 2, mode: 'Teacher cards only', tabs: [], actionurl: '/manage', sesskey: 'key', ...tab}));
    const {init} = await load('deck_manager');
    init(2);
    await settle();
};
const importing = () => open({
    isimport: true, maxcards: 500, maxsize: '2 MB', maxxmlsize: '6 MB', listurl: '/list', hasbanks: true,
    banks: [{name: 'Course', categories: [{id: 9, label: 'Dates (2)'}]}],
});
const form = (name) => document.querySelector(`[data-region="${name}"]`);
const submit = async(one, times = 1) => {
    for (let i = 0; i < times; i++) {
        one.querySelector('button[type="submit"]').click();
    }
    await settle();
};

/** Chooses a file with these bytes and waits until it was read. */
const choosefile = async(one, name, bytes) => {
    const file = {name, arrayBuffer: async() => Uint8Array.from(bytes).buffer};
    Object.defineProperty(one.elements.file, 'files', {configurable: true, value: [file]});
    send(one.elements.file, 'change');
    await settle();
};

test('files of a spreadsheet keep their umlauts in every character set', async() => {
    await importing();
    const one = form('import-form');
    const text = 'Größe?,5 µm';
    await choosefile(one, 'utf8.csv', new TextEncoder().encode(text));
    assert.equal(one.elements.content.value, text);
    await choosefile(one, 'excel.csv', [...text].map((sign) => sign.charCodeAt(0)));
    assert.equal(one.elements.content.value, text);
    const wide = [...text.replace(',', '\t')].flatMap((sign) => [sign.charCodeAt(0) & 255, sign.charCodeAt(0) >> 8]);
    await choosefile(one, 'unicode.txt', [0xFF, 0xFE, ...wide]);
    assert.equal(one.elements.content.value, text.replace(',', '\t'));
    assert.equal(one.elements.format.value, 'tsv');
});

test('an import runs once, names the refused rows as text and empties the field', async() => {
    await importing();
    const one = form('import-form');
    await submit(one);
    assert.equal(server.requests.length, 0, 'an empty field is not sent');
    server.answers({[IMPORT]: {created: 1, status: 'active', cardids: [4], errors: [{row: 2, message: '<img src=x onerror=alert(1)>'}]}});
    type(one.elements.content, 'p<0.05?,yes\nq,');
    await submit(one, 2);
    assert.equal(server.named(IMPORT).length, 1);
    const result = one.querySelector('[data-region="import-result"]');
    assert.match(result.textContent, /Cards added: 1\. Rows skipped: 1\./);
    assert.match(result.textContent, /<img src=x onerror=alert\(1\)>/);
    assert.equal(result.querySelectorAll('img').length, 0);
    assert.equal(one.elements.content.value, '');
    assert.equal(form('import-list').hidden, true, 'the link of the question bank stays hidden');
    assert.equal(one.querySelector('[data-region="import-list"]').hidden, false);
});

for (const [state, code] of [['refused', 'error_noconnection'], ['garbage', 'error_noconnection'], ['loggedout', 'error_sessionended']]) {
    test(`server ${state}: pasted cards stay, and the same button sends them again`, async() => {
        await importing();
        const one = form('import-form');
        type(one.elements.content, 'Pasted question,Pasted answer');
        server.state = state;
        await submit(one);
        assert.equal(one.elements.content.value, 'Pasted question,Pasted answer');
        assert.equal(one.querySelector('[data-region="request-error"]').textContent, texts[code]);
        server.state = 'ok';
        server.answers({[IMPORT]: {created: 1, status: 'active', cardids: [4], errors: []}});
        await submit(one);
        assert.equal(one.querySelector('[data-region="request-error"]'), null);
        assert.match(one.textContent, /Cards added: 1/);
    });
}

test('questions become cards with the chosen tags, and the rest is announced', async() => {
    await importing();
    const one = form('qbank-form');
    type(one.elements.tags, 'p<0.05');
    one.elements.subcategories.checked = true;
    server.answers({[QUESTIONS]: {created: 500, existing: 3, remaining: 12, cardids: [], errors: []}});
    await submit(one, 2);
    assert.deepEqual(server.named(QUESTIONS).map(({args}) => args), [{courseid: 2, categoryid: 9, subcategories: true, tags: 'p<0.05'}]);
    assert.match(one.textContent, /500/);
    assert.match(one.textContent, /12/);
});

test('a card is deleted only after the question was answered with yes', async() => {
    await open({
        iscards: true, hascards: true, filters: [], returnurl: '/back',
        cards: [{id: 7, front: 'A & B', back: 'x', tags: [], statustone: 'success', canhide: true}],
    });
    const button = document.querySelector('[data-confirm="delete"]');
    const sent = [];
    button.form.submit = () => sent.push([...button.form.elements].filter((field) => field.name === 'action' && field.type === 'hidden').map((field) => field.value));
    button.click();
    await settle();
    seen.questions[0].answer(false);
    await settle();
    assert.deepEqual(sent, []);
    button.click();
    await settle();
    seen.questions[1].answer(true);
    await settle();
    assert.deepEqual(sent, [['delete']]);
});

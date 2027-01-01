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
 * Studying in the block and in the focus session, and suggesting a card.
 *
 * @module     block_spacedeck/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, load, refusal, seen, server, settle, template, texts, type} from './kit/moodle.mjs';
import {show} from './site.mjs';

const QUEUE = 'block_spacedeck_get_queue';
const REVIEW = 'block_spacedeck_submit_review';
const IMPORT = 'block_spacedeck_import_cards';
const FLAG = 'block_spacedeck_flag_card';

const card = (id, front, more = {}) => ({
    id, courseid: 2, coursename: 'Statistics A & B', sectionid: 0, source: 'curated', fronthtml: front, fronthtmlformat: 1,
    backhtml: `Answer ${id}`, backhtmlformat: 1, tags: ['p<0.05'], isnew: true, state: 'new', nextdue: 0, reps: 0, lapses: 0, retrievability: 0,
    intervals: [[1, 60], [2, 90], [3, 259200], [4, 1382400]].map(([rating, seconds]) => ({rating, seconds})), ...more,
});
const queue = (...cards) => ({courseid: 2, frozen: false, duecount: 0, newcount: cards.length, cards});

/** The block of a learner on the course page. */
const open = async() => {
    show(template('block_widget', {
        rootid: 'deck', courseid: 2, canstudy: true, due: 0, new: 3, hascards: true, cansuggest: true, courses: [],
        player: {courseid: 2, limit: 5, keyboard: false, showcourse: false, idprefix: 'inline'},
        focus: {
            hasfilters: true, hassections: true, sections: [{id: 10, name: 'General'}, {id: 11, name: 'Tests'}],
            hastags: true, tags: [{value: 'p<0.05', name: 'p<0.05'}],
            player: {courseid: 2, limit: 20, keyboard: true, showcourse: false, idprefix: 'focus'},
        },
    }));
    const {init} = await load('deck_player');
    init('deck');
    await settle();
    return document.getElementById('deck');
};

const press = async(root, action, selector = '') => {
    root.querySelector(`[data-action="${action}"]${selector}`).click();
    await settle();
};
const region = (root, name) => root.querySelector(`[data-region="${name}"]`);
const notice = (root) => region(root, 'request-error')?.textContent ?? '';

/** The focus session, open and with its first cards. */
const focus = async(...cards) => {
    const block = await open();
    server.answers({[QUEUE]: queue(...cards)});
    await press(block, 'focus');
    assert.deepEqual(seen.exceptions, []);
    return [seen.modals[0].root, block];
};

test('a card is turned and rated with the keyboard, and the block counts along', async() => {
    const [dialogue, block] = await focus(card(1, 'Is p<0.05 enough?'), card(2, 'Second'));
    server.answers({[REVIEW]: {duecount: 0}});
    key(region(dialogue, 'card'), '3');
    await settle();
    assert.equal(server.named(REVIEW).length, 0, 'no rating before the answer was seen');
    key(region(dialogue, 'card'), ' ');
    key(region(dialogue, 'card'), '3');
    await settle();
    const {args} = server.named(REVIEW)[0];
    assert.deepEqual([args.cardid, args.rating, args.reps], [1, 3, 0]);
    assert.equal(region(dialogue, 'front').textContent, 'Second');
    assert.equal(region(block, 'count-new').textContent, '2');
});

test('two clicks at the same moment store one rating and skip no card', async() => {
    const [dialogue] = await focus(card(1, 'First'), card(2, 'Second'), card(3, 'Third'));
    server.answers({[REVIEW]: {duecount: 0}});
    await press(dialogue, 'flip');
    const good = dialogue.querySelector('[data-rating="3"]');
    good.click();
    good.click();
    await settle();
    assert.equal(server.named(REVIEW).length, 1);
    assert.equal(region(dialogue, 'front').textContent, 'Second');
});

test('two clicks on a button open one dialogue, and after closing it opens again', async() => {
    const block = await open();
    server.answers({[QUEUE]: queue(card(1, 'First'))});
    for (const action of ['focus', 'suggest']) {
        const before = seen.modals.length;
        const button = block.querySelector(`[data-action="${action}"]`);
        button.click();
        button.click();
        await settle();
        assert.equal(seen.modals.length, before + 1, action);
        seen.modals.at(-1).hide();
        await press(block, action);
        assert.equal(seen.modals.length, before + 2, action);
        seen.modals.at(-1).hide();
    }
});

test('the reply for the filter before does not replace the cards of the present one', async() => {
    const [dialogue] = await focus(card(1, 'All sections'));
    const waiting = {};
    server.answers({[QUEUE]: ({sectionid}) => new Promise((resolve) => {
        waiting[sectionid] = resolve;
    })});
    const filter = region(dialogue, 'section-filter');
    choose(filter, '10');
    choose(filter, '11');
    await settle();
    waiting[11](queue(card(11, 'Of section 11')));
    await settle();
    waiting[10](queue(card(10, 'Of section 10')));
    await settle();
    assert.equal(region(dialogue, 'front').textContent, 'Of section 11');
});

test('a filter that is changed while a rating is on its way skips no card', async() => {
    const [dialogue] = await focus(card(1, 'All sections'));
    let stored;
    server.answers({
        [REVIEW]: () => new Promise((resolve) => {
            stored = resolve;
        }),
        [QUEUE]: queue(card(11, 'First of section 11'), card(12, 'Second of section 11')),
    });
    await press(dialogue, 'flip');
    await press(dialogue, 'rate', '[data-rating="3"]');
    choose(region(dialogue, 'section-filter'), '11');
    await settle();
    stored({duecount: 0});
    await settle();
    assert.equal(region(dialogue, 'front').textContent, 'First of section 11');
});

test('a card that the teacher has removed meanwhile is left out, and the session goes on', async() => {
    const [dialogue] = await focus(card(1, 'Removed'), card(2, 'Still there'));
    server.answers({[REVIEW]: refusal('error_cardnotfound', texts.error_cardnotfound)});
    await press(dialogue, 'flip');
    await press(dialogue, 'rate', '[data-rating="3"]');
    assert.equal(region(dialogue, 'front').textContent, 'Still there');
    assert.deepEqual(seen.toasts.map(({message}) => message), [texts.error_cardnotfound]);
});

test('a deck that is paused during a session says so', async() => {
    const [dialogue] = await focus(card(1, 'First'), card(2, 'Second'));
    server.answers({[REVIEW]: refusal('error_deckpaused', texts.error_deckpaused), [QUEUE]: {...queue(), frozen: true}});
    await press(dialogue, 'flip');
    await press(dialogue, 'rate', '[data-rating="3"]');
    assert.equal(region(dialogue, 'error').hidden, false);
    assert.equal(region(dialogue, 'error').textContent, texts.frozennotice);
});

for (const [state, code] of [['refused', 'error_noconnection'], ['down', 'error_noconnection'], ['loggedout', 'error_sessionended']]) {
    test(`server ${state}: the card stays, says why, and can be rated again`, async() => {
        const [dialogue] = await focus(card(1, 'First'), card(2, 'Second'));
        server.answers({[REVIEW]: {duecount: 0}});
        await press(dialogue, 'flip');
        server.state = state;
        await press(dialogue, 'rate', '[data-rating="2"]');
        assert.equal(region(dialogue, 'front').textContent, 'First');
        assert.equal(notice(dialogue), texts[code]);
        server.state = 'ok';
        await press(dialogue, 'rate', '[data-rating="2"]');
        assert.equal(region(dialogue, 'front').textContent, 'Second');
        assert.equal(notice(dialogue), '');
        assert.deepEqual(seen.signin, []);
    });
}

test('cards that cannot be loaded say why, and Retry brings them', async() => {
    const block = await open();
    server.state = 'refused';
    await press(block, 'start-inline');
    const error = region(block, 'error');
    assert.match(error.textContent, new RegExp(texts.error_noconnection.slice(0, 30)));
    server.state = 'ok';
    server.answers({[QUEUE]: queue(card(1, 'There again'))});
    await press(error, 'reload');
    assert.equal(region(block, 'front').textContent, 'There again');
    assert.equal(error.hidden, true);
});

test('a report keeps its note when it cannot be sent', async() => {
    const [dialogue] = await focus(card(1, 'First'));
    await press(dialogue, 'flag');
    const form = region(dialogue, 'flag-form');
    type(form.elements.details, 'Is it p<0.05 or n<30?');
    server.state = 'loggedout';
    await press(form, 'none', ', button[type="submit"]');
    assert.equal(form.elements.details.value, 'Is it p<0.05 or n<30?');
    assert.equal(notice(form), texts.error_sessionended);
    server.state = 'ok';
    server.answers({[FLAG]: {flagid: 5, updated: false}});
    await press(form, 'none', ', button[type="submit"]');
    assert.equal(server.named(FLAG).at(-1).args.details, 'Is it p<0.05 or n<30?');
    assert.equal(form.hidden, true);
});

test('a suggestion is sent once as plain text, and stays when it is refused', async() => {
    const block = await open();
    await press(block, 'suggest');
    const modal = seen.modals[0];
    modal.root.querySelector('.modal-footer').innerHTML = '<button data-action="save">Suggest</button>';
    const form = modal.root.querySelector('form');
    modal.press('save');
    await settle();
    assert.equal(server.requests.length, 0, 'an empty card is not sent');
    assert.ok(form.elements.front.classList.contains('is-invalid'));
    type(form.elements.front, 'Is p<0.05\n<img src=x onerror=alert(1)>?');
    type(form.elements.back, 'Yes & no');
    server.answers({[IMPORT]: {created: 0, status: 'pending', cardids: [], errors: [{row: 1, message: texts.error_importrepeated}]}});
    modal.press('save');
    modal.press('save');
    await settle();
    assert.equal(server.named(IMPORT).length, 1);
    const sent = server.named(IMPORT)[0].args.cards[0];
    assert.equal(sent.fronthtml, 'Is p&lt;0.05<br>&lt;img src=x onerror=alert(1)&gt;?');
    assert.equal(sent.backhtml, 'Yes &amp; no');
    assert.equal(notice(form), texts.error_importrepeated);
    server.state = 'refused';
    modal.press('save');
    await settle();
    assert.equal(notice(form), texts.error_noconnection);
    assert.equal(form.elements.back.value, 'Yes & no');
    server.state = 'ok';
    server.answers({[IMPORT]: {created: 1, status: 'pending', cardids: [7], errors: []}});
    modal.press('save');
    await settle();
    assert.equal(modal.isdestroyed, true);
});

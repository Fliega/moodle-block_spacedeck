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
 * Voting for the cards that classmates have suggested.
 *
 * @module     block_spacedeck/tests
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, refusal, seen, server, settle, template, texts} from './kit/moodle.mjs';
import {show} from './site.mjs';

const LIST = 'block_spacedeck_get_suggestions';
const VOTE = 'block_spacedeck_vote_card';

const card = (id, front, more = {}) => ({
    id, fronthtml: front, fronthtmlformat: 1, backhtml: `Answer ${id}`, backhtmlformat: 1, tags: ['p<0.05', 'A & B'],
    votes: 1, voted: false, mine: false, ...more,
});
const reply = (cards, more = {}) => ({
    open: true, frozen: false, promotevotes: 3, waiting: cards.length,
    tovote: cards.filter(({voted, mine}) => !voted && !mine).length, cards, ...more,
});

/** The block of a learner, with this many cards to vote for. */
const open = async(tovote = 2, more = {}) => {
    show(template('block_widget', {rootid: 'deck', courseid: 2, canstudy: true, cansuggest: true, canvote: true, promotevotes: 3, tovote, ...more}));
    const {init} = await load('deck_player');
    init('deck');
    await settle();
    return document.getElementById('deck');
};
const region = (root, name) => root.querySelector(`[data-region="${name}"]`);

/** The window with the suggestions, after the server has answered. */
const suggestions = async(answer, tovote = 2) => {
    const block = await open(tovote);
    server.answers({[LIST]: answer});
    block.querySelector('[data-action="vote-list"]').click();
    await settle();
    assert.deepEqual(seen.exceptions, []);
    return [seen.modals[0].root, block];
};
const item = (root, id) => root.querySelector(`[data-cardid="${id}"]`);
const button = (root, id) => item(root, id).querySelector('[data-action="vote"]');
const press = async(target) => {
    target.click();
    await settle();
};
const badge = (block) => region(block, 'count-vote');

test('a learner votes, takes the vote back, and the block counts along', async() => {
    const [dialogue, block] = await suggestions(reply([card(1, 'Is p<0.05 enough?'), card(2, 'Second', {votes: 0})]));
    assert.equal(badge(block).textContent, '2');
    assert.match(item(dialogue, 1).textContent, /Is p<0\.05 enough\?/);
    assert.match(item(dialogue, 1).textContent, /Answer 1/);
    assert.equal(region(item(dialogue, 1), 'suggestion-votes').textContent, 'Votes: 1 of 3');
    server.answers({[VOTE]: ({cardid, vote}) => ({cardid, voted: vote, votes: vote ? 2 : 1, status: 'pending'})});

    await press(button(dialogue, 1));
    assert.deepEqual(server.named(VOTE)[0].args, {cardid: 1, vote: true});
    assert.equal(region(item(dialogue, 1), 'suggestion-votes').textContent, 'Votes: 2 of 3');
    assert.equal(button(dialogue, 1).textContent, texts.voteundo);
    assert.equal(badge(block).textContent, '1');

    await press(button(dialogue, 1));
    assert.deepEqual(server.named(VOTE)[1].args, {cardid: 1, vote: false});
    assert.equal(button(dialogue, 1).textContent, texts.vote);
    assert.equal(badge(block).textContent, '2');
});

test('a double click counts one vote and the focus stays on the button', async() => {
    const [dialogue] = await suggestions(reply([card(1, 'First')]));
    server.answers({[VOTE]: {cardid: 1, voted: true, votes: 2, status: 'pending'}});
    const target = button(dialogue, 1);
    target.focus();
    target.click();
    target.click();
    await settle();
    assert.equal(server.named(VOTE).length, 1);
    assert.equal(document.activeElement, target);
    assert.equal(target.disabled, false);
    assert.equal(dialogue.querySelector('[aria-live]').textContent, 'Votes: 2 of 3');
});

test('a card that got its last vote is announced and has no button any more', async() => {
    const [dialogue, block] = await suggestions(reply([card(1, 'First', {votes: 2}), card(2, 'Second')]));
    server.answers({[VOTE]: {cardid: 1, voted: true, votes: 3, status: 'active'}});
    button(dialogue, 1).focus();
    await press(button(dialogue, 1));
    assert.equal(region(item(dialogue, 1), 'suggestion-promoted').textContent, texts.votepromoted);
    assert.equal(button(dialogue, 1), null);
    assert.equal(document.activeElement, item(dialogue, 1));
    assert.equal(dialogue.querySelector('[aria-live]').textContent, texts.votepromoted);
    assert.equal(badge(block).textContent, '1');
});

test('taking a vote back from a card that is in the deck by now changes no count', async() => {
    const [dialogue, block] = await suggestions(reply([card(1, 'First', {voted: true}), card(2, 'Second')]), 1);
    server.answers({[VOTE]: {cardid: 1, voted: false, votes: 2, status: 'active'}});
    await press(button(dialogue, 1));
    assert.equal(button(dialogue, 1), null);
    assert.equal(badge(block).textContent, '1');
});

test('the own card is marked and cannot be voted for', async() => {
    const [dialogue, block] = await suggestions(reply([card(1, 'Mine', {mine: true})]));
    assert.equal(button(dialogue, 1), null);
    assert.match(item(dialogue, 1).textContent, new RegExp(texts.voteown));
    assert.equal(region(dialogue, 'suggestions-notice').textContent, texts.voteempty);
    assert.equal(badge(block).hidden, true);
});

test('an empty window gives the right reason', async() => {
    for (const [answer, text] of [
        [reply([]), texts.voteempty],
        [reply([], {frozen: true}), texts.frozennotice],
        [reply([], {open: false}), texts.error_nosuggestions],
        [reply([card(1, 'Hidden from votes')], {promotevotes: 0}), texts.voteteacher],
    ]) {
        const [dialogue] = await suggestions(answer);
        assert.equal(region(dialogue, 'suggestions-notice').textContent, text);
        assert.equal(dialogue.querySelector('[data-region="suggestion"]'), null);
    }
});

test('a card removed by the teacher loses its button, the others stay', async() => {
    const [dialogue, block] = await suggestions(reply([card(1, 'Removed'), card(2, 'Second')]));
    server.answers({[VOTE]: refusal('error_cardnotfound', texts.error_cardnotfound)});
    await press(button(dialogue, 1));
    assert.equal(region(item(dialogue, 1), 'request-error').textContent, texts.error_cardnotfound);
    assert.equal(button(dialogue, 1), null);
    assert.ok(button(dialogue, 2));
    assert.equal(badge(block).textContent, '1');
});

test('a deck paused in the meantime takes the cards away', async() => {
    const [dialogue] = await suggestions(reply([card(1, 'First')]));
    server.answers({[VOTE]: refusal('error_deckpaused', texts.error_deckpaused), [LIST]: reply([], {frozen: true})});
    await press(button(dialogue, 1));
    assert.equal(region(dialogue, 'suggestions-notice').textContent, texts.frozennotice);
    assert.equal(item(dialogue, 1), null);
});

test('a vote that did not arrive is explained at its card and can be repeated', async() => {
    const [dialogue, block] = await suggestions(reply([card(1, 'First'), card(2, 'Second')]));
    server.answers({[VOTE]: {cardid: 1, voted: true, votes: 2, status: 'pending'}});
    for (const [state, text] of [['refused', texts.error_noconnection], ['garbage', texts.error_noconnection], ['loggedout', texts.error_sessionended]]) {
        server.state = state;
        await press(button(dialogue, 1));
        assert.equal(region(item(dialogue, 1), 'request-error').textContent, text, state);
        assert.equal(button(dialogue, 1).textContent, texts.vote, state);
        assert.equal(badge(block).textContent, '2', state);
    }
    server.state = 'ok';
    await press(button(dialogue, 1));
    assert.equal(region(item(dialogue, 1), 'request-error'), null);
    assert.equal(button(dialogue, 1).textContent, texts.voteundo);
});

test('a hanging server blocks only the card that waits for it', async() => {
    const [dialogue] = await suggestions(reply([card(1, 'First'), card(2, 'Second')]));
    let answer;
    server.answers({[VOTE]: ({cardid}) => (cardid === 1 ? new Promise((resolve) => {
        answer = resolve;
    }) : {cardid, voted: true, votes: 2, status: 'pending'})});
    await press(button(dialogue, 1));
    await press(button(dialogue, 1));
    await press(button(dialogue, 2));
    assert.equal(server.named(VOTE).length, 2);
    assert.equal(button(dialogue, 2).textContent, texts.voteundo);
    answer({cardid: 1, voted: true, votes: 2, status: 'pending'});
    await settle();
    assert.equal(button(dialogue, 1).textContent, texts.voteundo);
});

test('a list that cannot be loaded gives the reason and is loaded on request', async() => {
    const block = await open();
    server.state = 'refused';
    await press(block.querySelector('[data-action="vote-list"]'));
    const dialogue = seen.modals[0].root;
    assert.equal(region(dialogue, 'request-error').textContent, texts.error_noconnection);
    server.state = 'ok';
    server.answers({[LIST]: reply([card(1, 'First')])});
    await press(dialogue.querySelector('[data-action="reload-suggestions"]'));
    assert.ok(button(dialogue, 1));
    assert.equal(region(dialogue, 'request-error'), null);
});

test('fifty cards of more are shown with a note, and formulas are passed to the filters', async() => {
    const cards = Array.from({length: 50}, (_, index) => card(index + 1, `Card ${index + 1}`));
    const [dialogue, block] = await suggestions(reply(cards, {waiting: 64, tovote: 64}));
    assert.equal(dialogue.querySelectorAll('[data-region="suggestion"]').length, 50);
    assert.match(dialogue.textContent, /50 of 64 waiting cards are shown/);
    assert.equal(badge(block).textContent, '64');
    assert.ok(seen.filtered.length > 0);
});

test('a double click opens one window, and closing it returns to the button', async() => {
    const block = await open();
    server.answers({[LIST]: reply([card(1, 'First')])});
    const opener = block.querySelector('[data-action="vote-list"]');
    opener.click();
    opener.click();
    await settle();
    assert.equal(seen.modals.length, 1);
    seen.modals[0].hide();
    assert.equal(document.activeElement, opener);
});

test('the form for a card names the votes only where votes count', async() => {
    for (const [promotevotes, text] of [[3, 'Votes needed: 3.'], [0, texts.suggesthelp]]) {
        const block = await open(0, {promotevotes, canvote: promotevotes > 0});
        await press(block.querySelector('[data-action="suggest"]'));
        assert.ok(seen.modals[0].root.textContent.includes(text), text);
        assert.equal(Boolean(block.querySelector('[data-action="vote-list"]')), promotevotes > 0);
    }
});

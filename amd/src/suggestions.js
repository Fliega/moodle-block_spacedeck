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
 * Window in which learners vote on the cards their classmates have suggested.
 *
 * @module     block_spacedeck/suggestions
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {clear, request, tell} from 'block_spacedeck/request';
import {notifyFilterContentUpdated} from 'core_filters/events';

/** @type {string[]} Refusals that stay the same however often the learner tries: nobody can vote for this card here. */
const FINAL = ['error_cardnotfound', 'error_ownvote'];

/**
 * The list of waiting suggestions inside of the window.
 */
class Suggestions {
    /**
     * List in an empty element.
     *
     * @param {HTMLElement} root Body of the window.
     * @param {HTMLElement} widget Block that shows how many cards wait for a vote.
     */
    constructor(root, widget) {
        this.root = root;
        this.widget = widget;
        this.courseid = parseInt(widget.dataset.courseid, 10) || 0;
        this.needed = 0;
        this.tovote = 0;
        this.list = document.createElement('div');
        // The screen reader hears the result of a vote. Without it only the label of the button would change.
        this.announce = document.createElement('div');
        this.announce.className = 'visually-hidden';
        this.announce.setAttribute('aria-live', 'polite');
        root.replaceChildren(this.list, this.announce);
        this.list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-action]');
            if (button?.dataset.action === 'vote') {
                this.vote(button);
            } else if (button?.dataset.action === 'reload-suggestions') {
                this.load();
            }
        });
    }

    /**
     * Show how many cards still wait for a vote of the learner next to the button in the block.
     *
     * @param {number} count
     */
    count(count) {
        this.tovote = Math.max(0, count);
        const badge = this.widget.querySelector('[data-region="count-vote"]');
        badge.textContent = String(this.tovote);
        badge.hidden = this.tovote === 0;
    }

    /**
     * Load the cards and show them, or the reason why there are none.
     *
     * @returns {Promise<void>}
     */
    async load() {
        const pending = new Pending('block_spacedeck/suggestions:load');
        try {
            this.render(await Templates.render('core/loading', {}));
            const reply = await request('block_spacedeck_get_suggestions', {courseid: this.courseid});
            this.needed = reply.promotevotes;
            this.count(reply.tovote);
            const notice = await this.notice(reply);
            const cards = reply.open && this.needed ? reply.cards : [];
            this.render(await Templates.render('block_spacedeck/suggestions', {
                notice,
                help: cards.length ? this.needed : 0,
                more: cards.length && reply.waiting > cards.length ? {shown: cards.length, waiting: reply.waiting} : null,
                cards: cards.map((card) => ({...card, needed: this.needed})),
            }));
            this.announce.textContent = notice;
            if (cards.length) {
                notifyFilterContentUpdated(this.list.querySelectorAll('.block-spacedeck-suggestion-side'));
            }
        } catch (error) {
            await this.failed(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Put content into the window.
     *
     * @param {string} html
     */
    render(html) {
        this.list.innerHTML = html;
    }

    /**
     * Text for a deck in which the learner cannot vote right now.
     *
     * @param {Object} reply Reply of the web service.
     * @returns {Promise<string>} Empty when cards of classmates are waiting.
     */
    async notice(reply) {
        if (!reply.open) {
            return getString('error_nosuggestions', 'block_spacedeck');
        }
        if (reply.frozen) {
            return getString('frozennotice', 'block_spacedeck');
        }
        if (!reply.promotevotes) {
            return getString('voteteacher', 'block_spacedeck');
        }
        return reply.cards.some((card) => !card.mine) ? '' : getString('voteempty', 'block_spacedeck');
    }

    /**
     * Say why the cards could not be loaded, with a button to try again.
     *
     * @param {Error} reason
     * @returns {Promise<void>}
     */
    async failed(reason) {
        this.list.replaceChildren();
        tell(this.list, reason);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-secondary btn-sm mt-3';
        button.dataset.action = 'reload-suggestions';
        button.textContent = await getString('retry', 'core');
        this.list.append(button);
    }

    /**
     * Vote for a card, or take the vote back.
     *
     * The button stays enabled for the browser while the request runs: a disabled one loses the focus of the keyboard.
     *
     * @param {HTMLButtonElement} button
     * @returns {Promise<void>}
     */
    async vote(button) {
        if (button.getAttribute('aria-disabled') === 'true') {
            return;
        }
        const item = button.closest('[data-region="suggestion"]');
        const vote = button.dataset.voted !== '1';
        const pending = new Pending('block_spacedeck/suggestions:vote');
        button.setAttribute('aria-disabled', 'true');
        clear(item);
        try {
            const result = await request('block_spacedeck_vote_card', {cardid: parseInt(item.dataset.cardid, 10), vote});
            const votes = await getString('votescount', 'block_spacedeck', {votes: result.votes, needed: this.needed});
            item.querySelector('[data-region="suggestion-votes"]').textContent = votes;
            if (vote || result.status === 'active') {
                this.count(this.tovote - (button.dataset.voted === '1' ? 0 : 1));
            } else {
                this.count(this.tovote + 1);
            }
            if (result.status === 'active') {
                await this.promoted(item, button);
            } else {
                button.dataset.voted = result.voted ? '1' : '0';
                button.textContent = await getString(result.voted ? 'voteundo' : 'vote', 'block_spacedeck');
                button.classList.toggle('btn-outline-primary', !result.voted);
                button.classList.toggle('btn-outline-secondary', result.voted);
                this.announce.textContent = votes;
            }
        } catch (error) {
            this.refused(item, button, error);
        } finally {
            button.removeAttribute('aria-disabled');
            pending.resolve();
        }
    }

    /**
     * A card that is in the deck now, by this vote or because a teacher approved it meanwhile. There is nothing left to vote on.
     *
     * @param {HTMLElement} item
     * @param {HTMLButtonElement} button
     * @returns {Promise<void>}
     */
    async promoted(item, button) {
        const text = document.createElement('div');
        text.className = 'alert alert-success small mt-2 mb-0';
        text.dataset.region = 'suggestion-promoted';
        text.textContent = await getString('votepromoted', 'block_spacedeck');
        item.append(text);
        this.announce.textContent = text.textContent;
        this.close(item, button);
    }

    /**
     * Explain a vote that was not counted.
     *
     * @param {HTMLElement} item
     * @param {HTMLButtonElement} button
     * @param {Error} error
     */
    refused(item, button, error) {
        if (error.errorcode === 'error_deckpaused') {
            this.load();
            return;
        }
        tell(item, error);
        if (FINAL.includes(error.errorcode)) {
            this.count(this.tovote - (button.dataset.voted === '1' ? 0 : 1));
            this.close(item, button);
        }
    }

    /**
     * Take the button away. The focus moves to the card, else the keyboard would start again at the top of the page.
     *
     * @param {HTMLElement} item
     * @param {HTMLButtonElement} button
     */
    close(item, button) {
        if (document.activeElement === button) {
            item.focus({preventScroll: true});
        }
        button.remove();
    }
}

/**
 * Open the waiting suggestions of the course of a block.
 *
 * @param {HTMLElement} widget Block.
 * @returns {Promise<void>}
 */
export const openSuggestions = async(widget) => {
    const modal = await Modal.create({
        title: getString('votecards', 'block_spacedeck'),
        body: Templates.render('core/loading', {}),
        large: true,
        removeOnClose: true,
    });
    modal.getRoot()[0].querySelector('.modal-dialog').classList.add('modal-fullscreen-md-down', 'block-spacedeck-modal');
    await modal.getBodyPromise();
    modal.getRoot().on(ModalEvents.hidden, () => widget.querySelector('[data-action="vote-list"]')?.focus());
    modal.show();
    await new Suggestions(modal.getBody()[0], widget).load();
};

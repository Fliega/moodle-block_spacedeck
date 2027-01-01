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
 * Flashcard player of the SpaceDeck block: inline review in the sidebar, focus session in a modal, card reports and
 * learner suggestions.
 *
 * @module     block_spacedeck/deck_player
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {add as addToast} from 'core/toast';
import {getString, getStrings} from 'core/str';
import {openSuggestions} from 'block_spacedeck/suggestions';
import {clear, prepare, request, tell} from 'block_spacedeck/request';
import {notifyFilterContentUpdated} from 'core_filters/events';

/** @type {string} Event fired on the widget root after each rating. */
const REVIEWED_EVENT = 'block_spacedeck:reviewed';

/** @type {string[]} Language strings used by the player. */
const STRING_KEYS = [
    'interval_now', 'interval_minutes', 'interval_hours', 'interval_days', 'interval_months', 'interval_years',
    'cardsleft', 'sessionsummary', 'flagsent', 'cardshown', 'answershown', 'frozennotice', 'checkagain',
    'continueinfocus', 'sessionempty', 'retry',
];

/** @type {boolean} Whether a dialogue is about to appear. */
let opening = false;

/**
 * Open a dialogue once. It takes a moment to appear, and a second click meanwhile must not open another one.
 *
 * @param {Function} open Opens the dialogue and returns a promise.
 * @returns {Promise<void>}
 */
const openOnce = async(open) => {
    if (opening) {
        return;
    }
    opening = true;
    try {
        await open();
    } catch (error) {
        Notification.exception(error);
    } finally {
        opening = false;
    }
};

/** @type {Promise<Object<string, string>>|null} Loaded strings, keyed like STRING_KEYS. */
let stringsPromise = null;

/**
 * Load the player strings once.
 *
 * @returns {Promise<Object<string, string>>}
 */
const loadStrings = () => {
    if (!stringsPromise) {
        stringsPromise = getStrings(STRING_KEYS.map((key) => ({key, component: key === 'retry' ? 'core' : 'block_spacedeck'})))
            .then((values) => Object.fromEntries(STRING_KEYS.map((key, index) => [key, values[index]])))
            .catch((error) => {
                stringsPromise = null;
                throw error;
            });
    }
    return stringsPromise;
};

/**
 * Replace {$a} or {$a->name} placeholders in a loaded string.
 *
 * @param {string} text String with placeholders.
 * @param {string|number|Object} value Value or values.
 * @returns {string}
 */
const fill = (text, value) => {
    if (typeof value === 'object') {
        return Object.entries(value).reduce((result, [name, item]) => result.split(`{$a->${name}}`).join(String(item)), text);
    }
    return text.split('{$a}').join(String(value));
};

/**
 * Short label for the time until a card comes back.
 *
 * @param {Object<string, string>} strings Loaded strings.
 * @param {number} seconds Seconds.
 * @returns {string}
 */
const formatInterval = (strings, seconds) => {
    const minute = 60;
    const hour = 60 * minute;
    const day = 24 * hour;
    if (seconds < minute) {
        return strings.interval_now;
    }
    if (seconds < hour) {
        return fill(strings.interval_minutes, Math.round(seconds / minute));
    }
    if (seconds < day) {
        return fill(strings.interval_hours, Math.round(seconds / hour));
    }
    if (seconds < 30 * day) {
        return fill(strings.interval_days, Math.round(seconds / day));
    }
    if (seconds < 365 * day) {
        return fill(strings.interval_months, Math.round(seconds / (30 * day)));
    }
    return fill(strings.interval_years, Math.round(seconds / (365 * day)) || 1);
};

/**
 * Whether a key press comes from a place where the learner types or presses a control.
 *
 * @param {KeyboardEvent} event Key event.
 * @returns {boolean}
 */
const isTypingTarget = (event) => {
    const target = event.target;
    return Boolean(target.closest && target.closest('input, textarea, select, [contenteditable="true"]'));
};

/**
 * One player bound to the player partial.
 */
class Player {
    /**
     * Player on an element rendered from block_spacedeck/player.
     *
     * @param {HTMLElement} root Player element.
     * @param {HTMLElement} widget Widget root that receives the review events.
     * @param {boolean} inline Whether the player sits in the sidebar.
     */
    constructor(root, widget, inline) {
        this.root = root;
        this.widget = widget;
        this.inline = inline;
        this.courseid = parseInt(root.dataset.courseid, 10) || 0;
        this.limit = parseInt(root.dataset.limit, 10) || 5;
        this.keyboard = root.dataset.keyboard === '1';
        this.showcourse = root.dataset.showcourse === '1';
        this.sectionid = 0;
        this.tag = '';
        this.cards = [];
        this.index = 0;
        this.reviewed = 0;
        this.again = 0;
        this.flipped = false;
        this.busy = false;
        // Number of the latest load. A reply that belongs to an earlier one, for example to the filter before, is ignored.
        this.turn = 0;
        this.shownat = 0;
        this.regions = {};
        ['loading', 'card-area', 'meta', 'progress', 'card', 'front', 'back', 'ratings', 'flag-form', 'done',
            'done-summary', 'error', 'announce'].forEach((name) => {
            this.regions[name] = root.querySelector(`[data-region="${name}"]`);
        });
        this.flipbutton = root.querySelector('[data-action="flip"]');
        this.registerEvents();
    }

    /**
     * Listen to clicks and form submits inside the player.
     */
    registerEvents() {
        this.root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-action]');
            if (!button || !this.root.contains(button)) {
                return;
            }
            const action = button.dataset.action;
            if (action === 'flip') {
                this.flip();
            } else if (action === 'rate') {
                this.rate(parseInt(button.dataset.rating, 10));
            } else if (action === 'flag') {
                this.toggleFlag(this.regions['flag-form'].hidden);
            } else if (action === 'flag-cancel') {
                this.toggleFlag(false);
            } else if (action === 'reload') {
                this.load();
            } else if (action === 'continue-focus') {
                openOnce(() => openFocus(this.widget));
            } else {
                return;
            }
            event.preventDefault();
        });
        this.regions['flag-form'].addEventListener('submit', (event) => {
            event.preventDefault();
            this.sendFlag();
        });
    }

    /**
     * Show one region of the player and hide the others.
     *
     * @param {string} name loading, card-area, done or error.
     */
    showOnly(name) {
        ['loading', 'card-area', 'done', 'error'].forEach((region) => {
            this.regions[region].hidden = region !== name;
        });
    }

    /**
     * Load the next cards from the server.
     *
     * @returns {Promise<void>}
     */
    async load() {
        const pending = new Pending('block_spacedeck/deck_player:load');
        const turn = ++this.turn;
        this.showOnly('loading');
        try {
            const [strings, response] = await Promise.all([
                loadStrings().then((texts) => {
                    this.strings = texts;
                    return texts;
                }),
                request('block_spacedeck_get_queue', {
                    courseid: this.courseid,
                    sectionid: this.sectionid,
                    limit: this.limit,
                    tag: this.tag,
                }),
            ]);
            if (turn !== this.turn) {
                return;
            }
            this.cards = response.cards;
            this.index = 0;
            this.remaining = response.duecount + response.newcount;
            if (response.frozen) {
                this.regions.error.textContent = strings.frozennotice;
                this.showOnly('error');
            } else if (this.cards.length) {
                this.show();
            } else {
                this.finish();
            }
        } catch (error) {
            if (turn === this.turn) {
                this.failed(error);
            }
        } finally {
            pending.resolve();
        }
    }

    /**
     * Say why the cards could not be loaded, with a button to try again.
     *
     * @param {Error} reason
     * @returns {void}
     */
    failed(reason) {
        const text = document.createElement('p');
        text.className = 'mb-2';
        text.textContent = reason.message || '';
        this.regions.error.replaceChildren(text);
        this.showOnly('error');
        // The reply can fail before the texts have arrived. The message may be replaced or gone by then.
        loadStrings().then((texts) => {
            if (text.isConnected) {
                this.regions.error.append(this.makeButton('reload', texts.retry));
            }
            return texts;
        }).catch(() => null);
    }

    /**
     * Show the current card, prompt side up.
     */
    show() {
        const card = this.cards[this.index];
        this.flipped = false;
        clear(this.regions['card-area']);
        this.regions.card.classList.remove('is-flipped');
        this.regions.front.innerHTML = card.fronthtml;
        this.regions.back.innerHTML = card.backhtml;
        this.regions.front.removeAttribute('aria-hidden');
        this.regions.back.setAttribute('aria-hidden', 'true');
        this.regions.back.inert = true;
        this.regions.ratings.hidden = true;
        this.flipbutton.hidden = false;
        this.toggleFlag(false);

        const meta = [];
        if (this.showcourse) {
            meta.push(card.coursename);
        }
        meta.push(...card.tags);
        this.regions.meta.textContent = meta.join(' · ');
        this.regions.progress.textContent = fill(this.strings.cardsleft, Math.max(1, this.remaining - this.reviewedInBatch()));

        this.root.querySelectorAll('[data-action="rate"]').forEach((button) => {
            const rating = parseInt(button.dataset.rating, 10);
            const outcome = card.intervals.find((item) => item.rating === rating);
            button.querySelector('[data-region="interval"]').textContent =
                outcome ? formatInterval(this.strings, outcome.seconds) : '';
            button.disabled = false;
        });

        this.showOnly('card-area');
        notifyFilterContentUpdated([this.regions.front, this.regions.back]);
        this.regions.announce.textContent = this.strings.cardshown;
        this.shownat = Date.now();
        if (!this.inline) {
            this.regions.card.focus({preventScroll: true});
        }
    }

    /**
     * Cards rated since the last load.
     *
     * @returns {number}
     */
    reviewedInBatch() {
        return this.index;
    }

    /**
     * Turn the card to the answer side.
     */
    flip() {
        if (this.flipped || !this.cards[this.index]) {
            return;
        }
        this.flipped = true;
        this.regions.card.classList.add('is-flipped');
        this.regions.back.inert = false;
        this.regions.back.removeAttribute('aria-hidden');
        this.regions.front.setAttribute('aria-hidden', 'true');
        this.flipbutton.hidden = true;
        this.regions.ratings.hidden = false;
        this.regions.announce.textContent = this.strings.answershown;
        const good = this.regions.ratings.querySelector('[data-rating="3"]');
        good.focus({preventScroll: true});
    }

    /**
     * Rate the current card and move on.
     *
     * @param {number} rating 1 Again to 4 Easy.
     * @returns {Promise<void>}
     */
    async rate(rating) {
        const card = this.cards[this.index];
        if (!this.flipped || this.busy || !card || rating < 1 || rating > 4) {
            return;
        }
        this.busy = true;
        const turn = this.turn;
        const pending = new Pending('block_spacedeck/deck_player:rate');
        const buttons = this.root.querySelectorAll('[data-action="rate"]');
        buttons.forEach((button) => {
            button.disabled = true;
        });
        try {
            const result = await request('block_spacedeck_submit_review', {
                cardid: card.id,
                rating,
                responsetimems: Math.max(0, Date.now() - this.shownat),
                reps: card.reps,
            });
            this.reviewed++;
            if (rating === 1) {
                this.again++;
            }
            this.widget.dispatchEvent(new CustomEvent(REVIEWED_EVENT, {
                detail: {cardid: card.id, isnew: card.isnew, duecount: result.duecount},
            }));
            // A new filter may have brought other cards in the meantime. None of them may be skipped.
            if (turn === this.turn) {
                this.next();
            }
        } catch (error) {
            buttons.forEach((button) => {
                button.disabled = false;
            });
            if (turn === this.turn) {
                this.rateFailed(error);
            }
        } finally {
            this.busy = false;
            pending.resolve();
        }
    }

    /**
     * Go on after a rating that was not stored.
     *
     * A card that the teacher has removed in the meantime can never be rated, so the session leaves it out. A deck that is
     * paused now says so. In every other case the card stays and can be rated again.
     *
     * @param {Error} error
     */
    rateFailed(error) {
        if (error.errorcode === 'error_cardnotfound') {
            addToast(error.message, {type: 'warning'});
            this.next();
        } else if (error.errorcode === 'error_deckpaused') {
            this.load();
        } else {
            tell(this.regions['card-area'], error);
        }
    }

    /**
     * Show the next card, fetch more, or end the session.
     */
    next() {
        this.index++;
        if (this.index < this.cards.length) {
            this.show();
        } else if (this.inline || this.cards.length < this.limit) {
            this.finish();
        } else {
            this.load();
        }
    }

    /**
     * Show the end of the session.
     */
    finish() {
        const strings = this.strings;
        const summary = this.regions['done-summary'];
        summary.textContent = this.reviewed ?
            fill(strings.sessionsummary, {reviewed: this.reviewed, again: this.again}) : strings.sessionempty;
        const actions = document.createElement('div');
        actions.className = 'd-flex flex-wrap justify-content-center gap-2 mt-2';
        actions.append(this.makeButton('reload', strings.checkagain));
        if (this.inline && this.cards.length >= this.limit) {
            actions.append(this.makeButton('continue-focus', strings.continueinfocus));
        }
        summary.append(actions);
        this.showOnly('done');
        this.regions.announce.textContent = summary.textContent;
    }

    /**
     * Small button with a data-action handled by the click listener.
     *
     * @param {string} action Action name.
     * @param {string} label Text.
     * @returns {HTMLButtonElement}
     */
    makeButton(action, label) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-secondary btn-sm';
        button.dataset.action = action;
        button.textContent = label;
        return button;
    }

    /**
     * Show or hide the report form.
     *
     * @param {boolean} visible Whether to show it.
     */
    toggleFlag(visible) {
        const form = this.regions['flag-form'];
        form.hidden = !visible;
        clear(form);
        if (visible) {
            form.querySelector('select').focus();
        } else {
            form.reset();
        }
    }

    /**
     * Send the report on the current card.
     *
     * @returns {Promise<void>}
     */
    async sendFlag() {
        const card = this.cards[this.index];
        if (!card) {
            return;
        }
        const form = this.regions['flag-form'];
        if (form.dataset.busy) {
            return;
        }
        form.dataset.busy = '1';
        const pending = new Pending('block_spacedeck/deck_player:flag');
        try {
            await request('block_spacedeck_flag_card', {
                cardid: card.id,
                reason: form.elements.reason.value,
                details: form.elements.details.value,
            });
            clear(form);
            if (card === this.cards[this.index]) {
                // On the next card the form may hold another report by now.
                this.toggleFlag(false);
            }
            addToast(this.strings.flagsent);
        } catch (error) {
            tell(form, error);
        } finally {
            delete form.dataset.busy;
            pending.resolve();
        }
    }

    /**
     * Keyboard shortcuts of the focus session.
     *
     * @param {KeyboardEvent} event Key event.
     */
    handleKey(event) {
        if (!this.keyboard || event.ctrlKey || event.metaKey || event.altKey || isTypingTarget(event)
                || this.regions['card-area'].hidden) {
            return;
        }
        const onbutton = Boolean(event.target.closest && event.target.closest('button, a, summary'));
        if ((event.key === ' ' || event.key === 'Enter') && !onbutton && !this.flipped) {
            event.preventDefault();
            this.flip();
        } else if (['1', '2', '3', '4'].includes(event.key) && this.flipped) {
            event.preventDefault();
            this.rate(parseInt(event.key, 10));
        } else if (event.key === 'e' || event.key === 'E') {
            event.preventDefault();
            this.toggleFlag(this.regions['flag-form'].hidden);
        }
    }
}

/**
 * Open the focus session of a widget in a modal.
 *
 * @param {HTMLElement} widget Widget root.
 * @returns {Promise<void>}
 */
const openFocus = async(widget) => {
    const template = widget.querySelector('[data-region="focus-template"]');
    if (!template) {
        return;
    }
    const pending = new Pending('block_spacedeck/deck_player:focus');
    try {
        const modal = await Modal.create({
            title: getString('focussession', 'block_spacedeck'),
            body: template.innerHTML,
            large: true,
            removeOnClose: true,
        });
        modal.getRoot()[0].querySelector('.modal-dialog').classList.add('modal-fullscreen-md-down', 'block-spacedeck-modal');
        await modal.getBodyPromise();
        const body = modal.getBody()[0];
        const player = new Player(body.querySelector('[data-region="player"]'), widget, false);
        const filter = body.querySelector('[data-region="section-filter"]');
        if (filter) {
            filter.addEventListener('change', () => {
                player.sectionid = parseInt(filter.value, 10) || 0;
                player.load();
            });
        }
        const tagfilter = body.querySelector('[data-region="tag-filter"]');
        if (tagfilter) {
            tagfilter.addEventListener('change', () => {
                player.tag = tagfilter.value;
                player.load();
            });
        }
        modal.getRoot()[0].addEventListener('keydown', (event) => player.handleKey(event));
        modal.getRoot().on(ModalEvents.hidden, () => widget.querySelector('[data-action="focus"]')?.focus());
        modal.show();
        player.load();
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Turn plain text into safe HTML with line breaks.
 *
 * @param {string} text Text typed by the learner.
 * @returns {string}
 */
const textToHtml = (text) => {
    const holder = document.createElement('div');
    holder.textContent = text.trim();
    return holder.innerHTML.replace(/\r?\n/g, '<br>');
};

/**
 * Let a learner suggest a card for the course deck.
 *
 * @param {number} courseid Course.
 * @param {number} promotevotes Votes that bring the card into the deck, or 0 when only teachers approve.
 * @returns {Promise<void>}
 */
const openSuggest = async(courseid, promotevotes) => {
    const modal = await ModalSaveCancel.create({
        title: getString('suggestcard', 'block_spacedeck'),
        body: Templates.render('block_spacedeck/suggest_form', {promotevotes}),
        buttons: {save: getString('suggestsend', 'block_spacedeck')},
        removeOnClose: true,
        show: true,
    });
    modal.getRoot().on(ModalEvents.save, async(event) => {
        event.preventDefault();
        const form = modal.getBody()[0].querySelector('form');
        if (!form) {
            return;
        }
        const front = form.elements.front;
        const back = form.elements.back;
        front.classList.toggle('is-invalid', front.value.trim() === '');
        back.classList.toggle('is-invalid', back.value.trim() === '');
        if (form.querySelector('.is-invalid')) {
            form.querySelector('.is-invalid').focus();
            return;
        }
        const save = modal.getRoot()[0].querySelector('[data-action="save"]');
        if (save.disabled) {
            return;
        }
        save.disabled = true;
        clear(form);
        const pending = new Pending('block_spacedeck/deck_player:suggest');
        try {
            const result = await request('block_spacedeck_import_cards', {
                courseid,
                cards: [{
                    fronthtml: textToHtml(front.value),
                    backhtml: textToHtml(back.value),
                    tags: form.elements.tags.value,
                    sectionid: 0,
                }],
            });
            if (result.errors.length) {
                tell(form, result.errors[0]);
                return;
            }
            modal.destroy();
            addToast(await getString('suggestsent', 'block_spacedeck'));
        } catch (error) {
            tell(form, error);
        } finally {
            save.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Lower a counter of the widget by one.
 *
 * @param {HTMLElement} widget Widget root.
 * @param {string} region count-due or count-new.
 */
const decrement = (widget, region) => {
    const counter = widget.querySelector(`[data-region="${region}"]`);
    if (counter) {
        counter.textContent = String(Math.max(0, (parseInt(counter.textContent, 10) || 0) - 1));
    }
};

/**
 * Set up a SpaceDeck widget.
 *
 * @param {string} rootid Id of the widget root.
 */
export const init = (rootid) => {
    const widget = document.getElementById(rootid);
    if (!widget || widget.dataset.initialised) {
        return;
    }
    widget.dataset.initialised = '1';
    const courseid = parseInt(widget.dataset.courseid, 10) || 0;
    let inline = null;
    prepare();

    widget.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) {
            return;
        }
        if (button.dataset.action === 'start-inline') {
            event.preventDefault();
            const region = widget.querySelector('[data-region="inline-player"]');
            region.hidden = false;
            button.hidden = true;
            if (!inline) {
                inline = new Player(region.querySelector('[data-region="player"]'), widget, true);
            }
            inline.load();
        } else if (button.dataset.action === 'focus') {
            event.preventDefault();
            openOnce(() => openFocus(widget));
        } else if (button.dataset.action === 'suggest') {
            event.preventDefault();
            openOnce(() => openSuggest(courseid, parseInt(widget.dataset.promotevotes, 10) || 0));
        } else if (button.dataset.action === 'vote-list') {
            event.preventDefault();
            openOnce(() => openSuggestions(widget));
        }
    });

    widget.addEventListener(REVIEWED_EVENT, (event) => {
        decrement(widget, event.detail.isnew ? 'count-new' : 'count-due');
    });
};

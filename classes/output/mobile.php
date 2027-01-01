<?php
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

declare(strict_types=1);

namespace block_spacedeck\output;

use block_spacedeck\local\deck;
use context_course;

/**
 * Moodle app support: the block shows a swipe deck of flashcards.
 *
 * Swipe left for Again and right for Good once the answer is shown; the four rating buttons stay available. The
 * template uses the app's own components, so it is built here rather than in a Mustache file, and Angular
 * placeholders are kept as they are.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /** @var int Cards loaded at a time in the app. */
    public const LIMIT = 20;

    /** @var string[] Language strings the app template uses. */
    public const STRINGS = [
        'blocktitle', 'counter_due', 'counter_new', 'frozennotice', 'mobile_suggestions', 'mobile_swipehint',
        'nothingdue', 'rating_again', 'rating_easy', 'rating_good', 'rating_hard', 'reviewhere',
        'sessiondone', 'showanswer', 'checkagain',
    ];

    /**
     * Block view in the app.
     *
     * @param array $args Arguments from the app: contextlevel, instanceid, userid and others.
     * @return array Templates, JavaScript and data for the app.
     */
    public static function mobile_block_view(array $args): array {
        global $USER;
        $courseid = ($args['contextlevel'] ?? '') === 'course' ? (int)($args['instanceid'] ?? 0) : 0;
        if ($courseid === SITEID) {
            $courseid = 0;
        }
        $userid = (int)$USER->id;
        $now = time();
        $state = self::course_state($courseid, $userid, $now);

        return [
            'templates' => [['id' => 'main', 'html' => self::template()]],
            'javascript' => self::javascript(),
            'otherdata' => [
                'courseid' => (string)$courseid,
                'limit' => (string)self::LIMIT,
                'available' => $state['available'] ? '1' : '0',
                'frozen' => $state['frozen'] ? '1' : '0',
                'due' => (string)$state['due'],
                'suggestions' => $state['suggestions'] ? '1' : '0',
            ],
        ];
    }

    /**
     * Whether the user can study here and how many cards are due.
     *
     * @param int $courseid Course, or 0 for every course.
     * @param int $userid Current user.
     * @param int $now Current time.
     * @return array{available: bool, frozen: bool, due: int, suggestions: bool}
     */
    private static function course_state(int $courseid, int $userid, int $now): array {
        $state = ['available' => false, 'frozen' => false, 'due' => 0, 'suggestions' => false];
        if (!get_config('block_spacedeck', 'enabled')) {
            return $state;
        }
        if ($courseid === 0) {
            $courseids = [];
            foreach (enrol_get_my_courses(['id']) as $course) {
                if (has_capability('block/spacedeck:study', context_course::instance((int)$course->id))) {
                    $courseids[] = (int)$course->id;
                }
            }
            $state['available'] = true;
            $state['due'] = array_sum(deck::due_by_course($userid, $courseids, $now));
            return $state;
        }
        $config = deck::course_config($courseid);
        if ($config === null || !has_capability('block/spacedeck:study', context_course::instance($courseid))) {
            return $state;
        }
        $state['available'] = true;
        $state['frozen'] = deck::is_frozen($config, $now);
        $state['due'] = deck::due_by_course($userid, [$courseid], $now)[$courseid] ?? 0;
        $state['suggestions'] = in_array(deck::SOURCE_STUDENT, deck::sources_for_mode($config->deckmode), true);
        return $state;
    }

    /**
     * Ionic template of the block.
     *
     * @return string
     */
    private static function template(): string {
        $str = fn(string $key): string => "{{ 'plugin.block_spacedeck.$key' | translate }}";
        $ratings = '';
        $buttons = [1 => ['again', 'danger'], 2 => ['hard', 'warning'], 3 => ['good', 'success'], 4 => ['easy', 'primary']];
        foreach ($buttons as $rating => [$name, $colour]) {
            $ratings .= '<ion-col size="3"><ion-button expand="block" fill="outline" color="' . $colour . '" ' .
                '(click)="sdRate(' . $rating . ')" [disabled]="sd.busy">' . $str('rating_' . $name) . '</ion-button></ion-col>';
        }
        return '<ion-card class="block-spacedeck-mobile" *ngIf="CONTENT_OTHERDATA.available == \'1\'">' .
            '<ion-card-header><ion-card-title>' . $str('blocktitle') . '</ion-card-title></ion-card-header>' .
            '<ion-card-content>' .
            '<p *ngIf="CONTENT_OTHERDATA.frozen == \'1\'">' . $str('frozennotice') . '</p>' .
            '<ng-container *ngIf="CONTENT_OTHERDATA.frozen != \'1\'">' .
            '<p *ngIf="!sd.started">' . $str('counter_due') . ': <strong>{{ CONTENT_OTHERDATA.due }}</strong></p>' .
            '<ion-button *ngIf="!sd.started" expand="block" (click)="sdLoad()">' . $str('reviewhere') . '</ion-button>' .
            '<ion-spinner *ngIf="sd.loading"></ion-spinner>' .
            '<div *ngIf="sd.started && !sd.loading && sd.card" (touchstart)="sdTouchStart($event)" ' .
            '(touchend)="sdTouchEnd($event)">' .
            '<p class="ion-text-end"><small>{{ sd.index + 1 }} / {{ sd.cards.length }}</small></p>' .
            '<ion-card><ion-card-content>' .
            '<core-format-text [text]="sd.card.fronthtml" component="block_spacedeck" [componentId]="sd.card.id" ' .
            'contextLevel="course" [contextInstanceId]="sd.card.courseid"></core-format-text>' .
            '<ng-container *ngIf="sd.flipped"><hr>' .
            '<core-format-text [text]="sd.card.backhtml" component="block_spacedeck" [componentId]="sd.card.id" ' .
            'contextLevel="course" [contextInstanceId]="sd.card.courseid"></core-format-text></ng-container>' .
            '</ion-card-content></ion-card>' .
            '<ion-button *ngIf="!sd.flipped" expand="block" (click)="sdFlip()">' . $str('showanswer') . '</ion-button>' .
            '<ion-grid *ngIf="sd.flipped"><ion-row>' . $ratings . '</ion-row></ion-grid>' .
            '<p><small>' . $str('mobile_swipehint') . '</small></p>' .
            '</div>' .
            '<div *ngIf="sd.started && !sd.loading && !sd.card">' .
            '<p>{{ sd.reviewed ? (\'plugin.block_spacedeck.sessiondone\' | translate) : ' .
            '(\'plugin.block_spacedeck.nothingdue\' | translate) }}</p>' .
            '<ion-button fill="outline" (click)="sdLoad()">' . $str('checkagain') . '</ion-button>' .
            '</div>' .
            '<p *ngIf="CONTENT_OTHERDATA.suggestions == \'1\'"><small>' . $str('mobile_suggestions') . '</small></p>' .
            '</ng-container>' .
            '</ion-card-content></ion-card>';
    }

    /**
     * JavaScript run by the app with the block component as this.
     *
     * @return string
     */
    private static function javascript(): string {
        return <<<'JS'
var that = this;
var courseId = parseInt(this.CONTENT_OTHERDATA.courseid, 10) || 0;
var limit = parseInt(this.CONTENT_OTHERDATA.limit, 10) || 20;
that.sd = {started: false, loading: false, busy: false, flipped: false, cards: [], index: 0, card: null, reviewed: 0,
    shownAt: 0, touchX: null};

var site = function() {
    return that.CoreSitesProvider.getCurrentSite();
};
var showError = function(error) {
    that.CoreDomUtilsProvider.showErrorModalDefault(error, '');
};
var show = function(index) {
    that.sd.index = index;
    that.sd.card = that.sd.cards[index] || null;
    that.sd.flipped = false;
    that.sd.shownAt = Date.now();
};

that.sdLoad = function() {
    that.sd.started = true;
    that.sd.loading = true;
    return site().read('block_spacedeck_get_queue', {courseid: courseId, sectionid: 0, limit: limit},
            {getFromCache: false, saveToCache: false}).then(function(response) {
        that.sd.cards = response.frozen ? [] : response.cards;
        show(0);
        that.sd.loading = false;
        return response;
    }).catch(function(error) {
        that.sd.loading = false;
        showError(error);
    });
};

that.sdFlip = function() {
    if (that.sd.card) {
        that.sd.flipped = true;
    }
};

that.sdRate = function(rating) {
    var card = that.sd.card;
    if (!card || !that.sd.flipped || that.sd.busy) {
        return;
    }
    that.sd.busy = true;
    site().write('block_spacedeck_submit_review', {cardid: card.id, rating: rating, reps: card.reps,
            responsetimems: Math.max(0, Date.now() - that.sd.shownAt)}).then(function() {
        that.sd.busy = false;
        that.sd.reviewed++;
        if (that.sd.index + 1 < that.sd.cards.length) {
            show(that.sd.index + 1);
            return null;
        }
        return that.sdLoad();
    }).catch(function(error) {
        that.sd.busy = false;
        showError(error);
        if (error && error.errorcode === 'error_cardnotfound') {
            // The teacher has removed the card. It can never be rated, so the session goes on without it.
            show(that.sd.index + 1);
        }
    });
};

that.sdTouchStart = function(event) {
    that.sd.touchX = event.changedTouches && event.changedTouches.length ? event.changedTouches[0].clientX : null;
};

that.sdTouchEnd = function(event) {
    if (that.sd.touchX === null || !event.changedTouches || !event.changedTouches.length) {
        return;
    }
    var distance = event.changedTouches[0].clientX - that.sd.touchX;
    that.sd.touchX = null;
    if (Math.abs(distance) < 80) {
        return;
    }
    if (!that.sd.flipped) {
        that.sdFlip();
        return;
    }
    that.sdRate(distance < 0 ? 1 : 3);
};
JS;
    }
}

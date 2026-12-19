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

/**
 * English strings for the SpaceDeck block.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['awaitingapproval'] = 'Learner cards waiting for your approval: {$a}';
$string['blocktitle'] = 'SpaceDeck Mastery';
$string['cachedef_courseconfig'] = 'Deck settings of each course';
$string['config_dashboardnote'] = 'On the Dashboard this block adds up the cards due in all your courses. Deck settings are made in each course.';
$string['config_deck'] = 'Deck';
$string['config_deckintro'] = 'Learners get a short daily review. These three settings are all most courses need; the rest has safe defaults.';
$string['config_deckmode'] = 'Where cards come from';
$string['config_deckmode_help'] = 'What this means:

* **Quiz mistakes and teacher cards**: each learner gets cards for the quiz questions they missed, plus the cards you write. Recommended for most courses.
* **Quiz mistakes only**: only cards built from missed quiz questions. Nothing to write; works best with a good question bank.
* **Teacher cards only**: only the cards you write, such as vocabulary, formulas or definitions.
* **Teacher and learner cards**: learners can suggest cards. You approve them before they join the shared deck.

What happens if I change this? Learners keep their progress on every card. Cards from a source you turn off are simply left out of the queue until you turn it back on.';
$string['config_examdate'] = 'Exam date';
$string['config_examdate_help'] = 'What this means: as the exam gets closer, reviews are brought forward so that every card should be at the target retention two days before the exam.

Leave it off for courses without a final exam.';
$string['config_freezeend'] = 'Pause ends';
$string['config_freezenow'] = 'Pause the deck';
$string['config_freezenow_help'] = 'What this means: learners cannot open cards from this course until you untick this. Use it just before a supervised exam.

Their progress is kept, and nothing counts as missed while the deck is paused.';
$string['config_freezenowlabel'] = 'Pause studying now';
$string['config_freezestart'] = 'Pause starts';
$string['config_freezestart_help'] = 'What this means: the deck pauses itself between these two times, for example for a midterm week, and starts again on its own afterwards.

Set both times, or neither.';
$string['config_lockdown'] = 'Exam lockdown';
$string['config_masterythreshold'] = 'Mastery threshold';
$string['config_masterythreshold_help'] = 'What this means: a quiz question becomes a card when the learner scored less than this share of its marks. At 80%, a question worth 1 mark becomes a card if the learner got less than 0.8.

Cards from a quiz only appear once the quiz review settings let the learner see the right answer.';
$string['config_newperday'] = 'New cards a day';
$string['config_newperday_help'] = 'What this means: the most cards a learner meets for the first time each day. Reviews of cards already seen are not limited.

Lower it if learners say the daily review takes too long.';
$string['config_targetretention'] = 'Target retention';
$string['config_targetretention_help'] = 'What this means: the chance a learner still remembers a card when it comes back. 90% suits most courses.

What happens if I change this? A higher target brings cards back sooner, so learners remember more but review more often. A lower target means fewer reviews and more forgetting.';
$string['config_tuning'] = 'Fine tuning';
$string['counter_due'] = 'Due today';
$string['counter_new'] = 'New today';
$string['dashboardmore'] = 'Other courses with cards due: {$a}';
$string['dashboardtotal'] = 'Cards due across your courses: {$a}';
$string['error_cardnotfound'] = 'This card is not available. It may have been removed or hidden by your teacher.';
$string['error_deckpaused'] = 'The deck is paused for an exam. Your progress is saved; try again when the pause ends.';
$string['error_disabled'] = 'SpaceDeck is turned off on this site.';
$string['error_freezeorder'] = 'The pause must end after it starts.';
$string['error_freezepair'] = 'Set both the start and the end of the pause, or neither.';
$string['error_importnoback'] = 'The answer side is empty.';
$string['error_importnofront'] = 'The prompt side is empty.';
$string['error_importsection'] = 'There is no such section in this course.';
$string['error_importtoolarge'] = 'The file is too large. The most you can import at once is {$a}.';
$string['error_importtoolong'] = 'A side of the card is longer than {$a} characters.';
$string['error_importtoomany'] = 'Too many cards at once. Send at most {$a}.';
$string['error_newperday'] = 'Enter a number from 0 to {$a}.';
$string['error_nodeck'] = 'This course has no SpaceDeck block, so it has no deck yet.';
$string['error_nosuggestions'] = 'This deck does not take cards from learners.';
$string['error_ownvote'] = 'You cannot vote for your own card.';
$string['eventcardcreated'] = 'Card created';
$string['eventcardflagged'] = 'Card reported';
$string['eventcardreviewed'] = 'Card reviewed';
$string['eventcardvoted'] = 'Card vote changed';
$string['examcountdown'] = 'Days until the exam: {$a}';
$string['flag_other'] = 'Something else';
$string['flag_unclear'] = 'Unclear';
$string['flag_wrong'] = 'Wrong answer';
$string['frozennotice'] = 'The deck is paused for an exam. Your progress is saved and nothing counts as missed.';
$string['frozenteacher'] = 'The deck is paused for learners';
$string['mode_auto'] = 'Quiz mistakes only';
$string['mode_collaborative'] = 'Teacher and learner cards';
$string['mode_curated'] = 'Teacher cards only';
$string['mode_hybrid'] = 'Quiz mistakes and teacher cards';
$string['modeinuse'] = 'Deck: {$a}';
$string['nothingdue'] = 'You are up to date. New cards appear here after quizzes and when your teacher adds them.';
$string['nothingduedashboard'] = 'Nothing to review today.';
$string['pluginname'] = 'SpaceDeck';
$string['privacy:metadata:block_spacedeck_cards'] = 'Flashcards. Cards built from quiz mistakes belong to one learner; learners can also suggest cards for the course deck.';
$string['privacy:metadata:block_spacedeck_cards:backhtml'] = 'The answer side of the card.';
$string['privacy:metadata:block_spacedeck_cards:courseid'] = 'The course the card belongs to.';
$string['privacy:metadata:block_spacedeck_cards:creatorid'] = 'The user who wrote or suggested the card.';
$string['privacy:metadata:block_spacedeck_cards:fronthtml'] = 'The prompt side of the card.';
$string['privacy:metadata:block_spacedeck_cards:ownerid'] = 'The learner a card built from a quiz mistake belongs to.';
$string['privacy:metadata:block_spacedeck_cards:source'] = 'Where the card came from: teacher, quiz mistake or learner suggestion.';
$string['privacy:metadata:block_spacedeck_cards:status'] = 'Whether the card is active, waiting or hidden.';
$string['privacy:metadata:block_spacedeck_cards:timecreated'] = 'When the card was created.';
$string['privacy:metadata:block_spacedeck_flags'] = 'Problems learners report on a card.';
$string['privacy:metadata:block_spacedeck_flags:cardid'] = 'The card reported.';
$string['privacy:metadata:block_spacedeck_flags:details'] = 'The note the learner added.';
$string['privacy:metadata:block_spacedeck_flags:reason'] = 'The kind of problem.';
$string['privacy:metadata:block_spacedeck_flags:timecreated'] = 'When the problem was reported.';
$string['privacy:metadata:block_spacedeck_flags:userid'] = 'The learner who reported the problem.';
$string['privacy:metadata:block_spacedeck_logs'] = 'One row for each rating a learner gives a card.';
$string['privacy:metadata:block_spacedeck_logs:cardid'] = 'The card.';
$string['privacy:metadata:block_spacedeck_logs:courseid'] = 'The course of the card.';
$string['privacy:metadata:block_spacedeck_logs:rating'] = 'The rating: Again, Hard, Good or Easy.';
$string['privacy:metadata:block_spacedeck_logs:responsetimems'] = 'How long the learner took to rate the card.';
$string['privacy:metadata:block_spacedeck_logs:timecreated'] = 'When the rating was given.';
$string['privacy:metadata:block_spacedeck_logs:userid'] = 'The learner.';
$string['privacy:metadata:block_spacedeck_state'] = 'How well each learner remembers each card, used to plan the next review.';
$string['privacy:metadata:block_spacedeck_state:cardid'] = 'The card.';
$string['privacy:metadata:block_spacedeck_state:difficulty'] = 'How hard the card is for the learner, from 1 to 10.';
$string['privacy:metadata:block_spacedeck_state:lapses'] = 'How many times the learner forgot the card after learning it.';
$string['privacy:metadata:block_spacedeck_state:lastreview'] = 'When the learner last rated the card.';
$string['privacy:metadata:block_spacedeck_state:nextdue'] = 'When the card comes back for review.';
$string['privacy:metadata:block_spacedeck_state:reps'] = 'How many times the learner rated the card.';
$string['privacy:metadata:block_spacedeck_state:retrievability'] = 'The estimated chance of recall at the last review.';
$string['privacy:metadata:block_spacedeck_state:stability'] = 'How many days the memory lasts before recall drops to 90%.';
$string['privacy:metadata:block_spacedeck_state:state'] = 'Whether the card is new, being learned, on review or being relearned.';
$string['privacy:metadata:block_spacedeck_state:userid'] = 'The learner.';
$string['privacy:metadata:block_spacedeck_votes'] = 'Upvotes learners give to suggested cards.';
$string['privacy:metadata:block_spacedeck_votes:cardid'] = 'The card voted for.';
$string['privacy:metadata:block_spacedeck_votes:timecreated'] = 'When the vote was given.';
$string['privacy:metadata:block_spacedeck_votes:userid'] = 'The learner who voted.';
$string['quizcard_noanswer'] = 'Open your quiz review to see the right answer.';
$string['settings_deckmode_desc'] = 'Deck mode for new blocks. Teachers can change it in each course.';
$string['settings_defaults'] = 'Defaults for new blocks';
$string['settings_defaults_desc'] = 'Teachers start from these values when they add the block to a course.';
$string['settings_enabled'] = 'Enable SpaceDeck';
$string['settings_enabled_desc'] = 'When off, the block shows nothing anywhere on the site. Cards and learner progress are kept.';
$string['settings_intro'] = 'SpaceDeck turns missed quiz questions and teacher cards into a short daily review, scheduled with the FSRS memory model.';
$string['settings_masterythreshold_desc'] = 'Questions scored below this share of their marks become review cards.';
$string['settings_newperday_desc'] = 'Most new cards a learner meets each day, from 0 to 100.';
$string['settings_promotevotes'] = 'Votes to add a learner card';
$string['settings_promotevotes_desc'] = 'In decks that take learner cards, a suggested card joins the course deck once this many classmates vote for it. Teachers can always approve cards themselves. Set to 0 so that only teachers approve.';
$string['settings_targetretention_desc'] = 'Chance a learner still remembers a card when it comes back. Higher means more frequent reviews.';
$string['spacedeck:addinstance'] = 'Add a SpaceDeck block';
$string['spacedeck:managecards'] = 'Manage the course deck';
$string['spacedeck:myaddinstance'] = 'Add a SpaceDeck block to the Dashboard';
$string['spacedeck:study'] = 'Study the course deck';
$string['spacedeck:submitcards'] = 'Suggest cards for the course deck';
$string['spacedeck:viewanalytics'] = 'View the class memory report';
$string['task_extractattempt'] = 'Build review cards from a quiz attempt';
$string['task_maintaindecks'] = 'Release quiz cards and move schedules past ended pauses';

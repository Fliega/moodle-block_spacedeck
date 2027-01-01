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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addcard'] = 'Add a card';
$string['allsections'] = 'All sections';
$string['alltags'] = 'All tags';
$string['answershown'] = 'Answer shown. Rate how well you remembered it.';
$string['approve'] = 'Approve';
$string['awaitingapproval'] = 'Learner cards waiting for your approval: {$a}';
$string['blocktitle'] = 'SpaceDeck Mastery';
$string['cachedef_courseconfig'] = 'Deck settings of each course';
$string['cardback'] = 'Answer side';
$string['cardfront'] = 'Prompt side';
$string['cardfront_help'] = 'What this means: the question, word or idea the learner sees first. Keep it short and ask for one thing only.

The answer side can hold the explanation. Maths written in TeX is shown when the MathJax filter is on.';
$string['cardsection'] = 'Course section';
$string['cardshown'] = 'New card shown.';
$string['cardsleft'] = 'Left: {$a}';
$string['cardstatus'] = 'Status';
$string['cardtags'] = 'Tags';
$string['cardtags_help'] = 'What this means: topics separated by commas, such as "Cells, Energy". The class memory report groups cards by tag, so use the same tags across related cards.';
$string['cardtopic'] = 'Topic';
$string['checkagain'] = 'Check for more cards';
$string['classmemory'] = 'Class memory';
$string['config_dashboardnote'] = 'On the Dashboard this block adds up the cards due in all your courses. Deck settings are made in each course.';
$string['config_deck'] = 'Deck';
$string['config_deckintro'] = 'Learners get a short daily review. These three settings are all most courses need; the rest has safe defaults.';
$string['config_deckmode'] = 'Where cards come from';
$string['config_deckmode_help'] = 'What this means:

* **Quiz mistakes and teacher cards**: each learner gets cards for the quiz questions they missed, plus the cards you write. Recommended for most courses.
* **Quiz mistakes only**: only cards built from missed quiz questions. Nothing to write; works best with a good question bank.
* **Teacher cards only**: only the cards you write, such as vocabulary, formulas or definitions.
* **Teacher and learner cards**: learners can suggest cards. They join the shared deck once you approve them or, if the site allows it, enough classmates vote for them.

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
$string['continueinfocus'] = 'Keep going in a focus session';
$string['counter_due'] = 'Due today';
$string['counter_new'] = 'New today';
$string['dashboardmore'] = 'Other courses with cards due: {$a}';
$string['dashboardtotal'] = 'Cards due across your courses: {$a}';
$string['deletecard'] = 'Delete card';
$string['deletecardconfirm'] = 'Delete this card for everyone? Learners lose their progress on it and its reports are removed. Hide the card instead to keep that.';
$string['done_add'] = 'Card added.';
$string['done_approve'] = 'Card approved. It is now part of the course deck.';
$string['done_delete'] = 'Card deleted.';
$string['done_edit'] = 'Card saved.';
$string['done_hide'] = 'Card hidden. Learners keep their progress if you show it again.';
$string['done_resolve'] = 'Reports closed.';
$string['done_show'] = 'Card shown again.';
$string['editcard'] = 'Edit card';
$string['error_cardnotfound'] = 'This card is not available. It may have been removed or hidden by your teacher.';
$string['error_deckpaused'] = 'The deck is paused for an exam. Your progress is saved; try again when the pause ends.';
$string['error_disabled'] = 'SpaceDeck is turned off on this site.';
$string['error_freezeorder'] = 'The pause must end after it starts.';
$string['error_freezepair'] = 'Set both the start and the end of the pause, or neither.';
$string['error_importnoback'] = 'The answer side is empty.';
$string['error_importnofront'] = 'The prompt side is empty.';
$string['error_importrepeated'] = 'You have added the same card within the last hour.';
$string['error_importsection'] = 'There is no such section in this course.';
$string['error_importtoolarge'] = 'The file is too large. The most you can import at once is {$a}.';
$string['error_importtoolong'] = 'A side of the card is longer than {$a} characters.';
$string['error_importtoomany'] = 'Too many cards at once. Send at most {$a}.';
$string['error_newperday'] = 'Enter a number from 0 to {$a}.';
$string['error_nocategory'] = 'This question category is not available to you in this course.';
$string['error_noconnection'] = 'The server could not be reached. Check your connection and try again. This page keeps what you have entered.';
$string['error_nodeck'] = 'This course has no SpaceDeck block, so it has no deck yet.';
$string['error_nosuggestions'] = 'This deck does not take cards from learners.';
$string['error_ownvote'] = 'You cannot vote for your own card.';
$string['error_questionnoanswer'] = '{$a}: this question has no right answer a card can show.';
$string['error_questiontype'] = '{$a->name}: questions of type {$a->type} cannot become cards.';
$string['error_sessionended'] = 'Your login has ended. Log in again in another tab, then try again here. This page keeps what you have entered.';
$string['error_timeout'] = 'The server did not answer in time. Try again in a moment. This page keeps what you have entered.';
$string['error_toomanywaiting'] = 'Too many of your cards are waiting for approval. At most {$a} can wait at a time, so try again once your teacher has looked at them.';
$string['error_unknownaction'] = 'Unknown action.';
$string['error_wrongstatus'] = 'This action does not apply to the card in its current state. Reload the page and try again.';
$string['error_xmlinvalid'] = 'This is not a Moodle XML question file. Export the questions from the question bank in Moodle XML format and try again.';
$string['eventcardcreated'] = 'Card created';
$string['eventcarddeleted'] = 'Card deleted';
$string['eventcardflagged'] = 'Card reported';
$string['eventcardreviewed'] = 'Card reviewed';
$string['eventcardupdated'] = 'Card updated';
$string['eventcardvoted'] = 'Card vote changed';
$string['examcountdown'] = 'Days until the exam: {$a}';
$string['filter_active'] = 'In the deck';
$string['filter_all'] = 'All';
$string['filter_hidden'] = 'Hidden';
$string['filter_pending'] = 'Waiting';
$string['filterstatus'] = 'Filter cards by status';
$string['flag_other'] = 'Something else';
$string['flag_unclear'] = 'Unclear';
$string['flag_wrong'] = 'Wrong answer';
$string['flagdetails'] = 'Note for your teacher (optional)';
$string['flagreason'] = 'What is wrong?';
$string['flagsend'] = 'Send report';
$string['flagsent'] = 'Thanks. Your teacher will see the report.';
$string['focussession'] = 'Focus session';
$string['format_csv'] = 'CSV (comma separated)';
$string['format_tsv'] = 'Anki or tab separated text';
$string['format_xml'] = 'Moodle XML questions';
$string['frozennotice'] = 'The deck is paused for an exam. Your progress is saved and nothing counts as missed.';
$string['frozenteacher'] = 'The deck is paused for learners';
$string['heat_0'] = 'Forgotten within a day';
$string['heat_1'] = 'Lasts under a week';
$string['heat_2'] = 'Lasts under three weeks';
$string['heat_3'] = 'Lasts under two months';
$string['heat_4'] = 'Lasts two months or more';
$string['importcards'] = 'Import cards';
$string['importdone'] = 'Cards added: {$a->created}. Rows skipped: {$a->skipped}.';
$string['importempty'] = 'Paste some cards or choose a file first.';
$string['importfile'] = 'File';
$string['importformat'] = 'Format';
$string['importfromtext'] = 'From a file or pasted text';
$string['importhelp'] = 'CSV and Anki text: one card per line with the prompt, the answer, then optional tags and section number; a heading row and Anki header lines are skipped. Moodle XML: one card per question, with its pictures. Up to {$a->max} cards and {$a->size} at a time ({$a->xmlsize} for Moodle XML).';
$string['importplaceholder'] = 'Mitochondria,Powerhouse of the cell,Biology,1';
$string['importquestions'] = 'From the question bank';
$string['importquestionsbutton'] = 'Turn questions into cards';
$string['importquestionsdone'] = 'Cards added: {$a->created}. Already in the deck: {$a->existing}. Skipped: {$a->skipped}.';
$string['importquestionshelp'] = 'What this does: each question becomes a card in the shared deck, with the question on the prompt side and the right answer and general feedback on the answer side. Questions already in the deck are skipped, so you can run it again after adding questions. Essay, description and drag and drop onto image questions are left out.';
$string['importquestionsremaining'] = '{$a} more questions are waiting. Run the import again to add them.';
$string['importrow'] = 'Row {$a}';
$string['importtags'] = 'Tags for the new cards';
$string['importtags_help'] = 'Optional. Comma separated tags added to every new card, besides the tags of each question. Learners can study one tag at a time in a focus session, and the class memory report groups cards by tag.';
$string['importtext'] = 'Cards';
$string['includesubcategories'] = 'Include subcategories';
$string['interval_days'] = '{$a}d';
$string['interval_hours'] = '{$a}h';
$string['interval_minutes'] = '{$a}m';
$string['interval_months'] = '{$a}mo';
$string['interval_now'] = '<1m';
$string['interval_years'] = '{$a}y';
$string['key_enter'] = 'Enter';
$string['key_space'] = 'Space';
$string['managedeck'] = 'Manage deck';
$string['memory_cards'] = 'Cards';
$string['memory_days'] = '{$a} days';
$string['memory_lapserate'] = 'Forgotten';
$string['memory_learners'] = 'Learners';
$string['memory_reviews'] = 'Reviews';
$string['memory_stability'] = 'Memory lasts';
$string['memoryhelp'] = 'Topics the class forgets fastest come first. "Memory lasts" is the mean number of days before recall drops to 90%; "Forgotten" is how often a learned card was forgotten, per review. Topics studied by fewer than {$a} learners are left out so nobody can be singled out.';
$string['mobile_suggestions'] = 'To suggest cards or vote for those of classmates, open the course in a browser.';
$string['mobile_swipehint'] = 'Swipe left for Again, right for Good.';
$string['mode_auto'] = 'Quiz mistakes only';
$string['mode_collaborative'] = 'Teacher and learner cards';
$string['mode_curated'] = 'Teacher cards only';
$string['mode_hybrid'] = 'Quiz mistakes and teacher cards';
$string['modeinuse'] = 'Deck: {$a}';
$string['nocards'] = 'No cards here yet.';
$string['nomemorydata'] = 'Not enough reviews yet. The report fills in once several learners have studied the deck.';
$string['noquestioncategories'] = 'There are no question categories with questions you can use in this course.';
$string['noreports'] = 'No open reports.';
$string['nosection'] = 'None';
$string['nothingdue'] = 'You are up to date. New cards appear here after quizzes and when your teacher adds them.';
$string['nothingduedashboard'] = 'Nothing to review today.';
$string['openreports'] = 'Open reports: {$a}';
$string['othergroup'] = 'A learner of another group';
$string['pendinghelp'] = 'Learner suggestions wait here until you approve them.';
$string['pendinghelpvotes'] = 'Learner suggestions wait here until you approve them, or until {$a} classmates vote for them.';
$string['personalcard'] = 'personal quiz card';
$string['personalcards'] = 'Personal cards built from learners\' quiz mistakes are not listed here: {$a}. They follow the quiz review settings.';
$string['pluginname'] = 'SpaceDeck';
$string['privacy:metadata:block_spacedeck_cards'] = 'Flashcards. Cards built from quiz mistakes belong to one learner; learners can also suggest cards for the course deck.';
$string['privacy:metadata:block_spacedeck_cards:backhtml'] = 'The answer side of the card.';
$string['privacy:metadata:block_spacedeck_cards:courseid'] = 'The course the card belongs to.';
$string['privacy:metadata:block_spacedeck_cards:creatorid'] = 'The user who wrote or suggested the card.';
$string['privacy:metadata:block_spacedeck_cards:fronthtml'] = 'The prompt side of the card.';
$string['privacy:metadata:block_spacedeck_cards:ownerid'] = 'The learner a card built from a quiz mistake belongs to.';
$string['privacy:metadata:block_spacedeck_cards:source'] = 'Where the card came from: teacher, quiz mistake or learner suggestion.';
$string['privacy:metadata:block_spacedeck_cards:status'] = 'Whether the card is active, waiting or hidden.';
$string['privacy:metadata:block_spacedeck_cards:tags'] = 'The tags of the card.';
$string['privacy:metadata:block_spacedeck_cards:timecreated'] = 'When the card was created.';
$string['privacy:metadata:block_spacedeck_flags'] = 'Problems learners report on a card.';
$string['privacy:metadata:block_spacedeck_flags:cardid'] = 'The card reported.';
$string['privacy:metadata:block_spacedeck_flags:details'] = 'The note the learner added.';
$string['privacy:metadata:block_spacedeck_flags:reason'] = 'The kind of problem.';
$string['privacy:metadata:block_spacedeck_flags:resolved'] = 'Whether a teacher has closed the report.';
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
$string['privacy:metadata:core_files'] = 'Pictures and other files shown on the cards.';
$string['questioncategory'] = 'Question category';
$string['questioncount'] = '{$a->name} ({$a->count})';
$string['quizcard_noanswer'] = 'Open your quiz review to see the right answer.';
$string['rate'] = 'How well did you remember it?';
$string['rating_again'] = 'Again';
$string['rating_easy'] = 'Easy';
$string['rating_good'] = 'Good';
$string['rating_hard'] = 'Hard';
$string['readiness'] = 'Exam readiness';
$string['readinesshelp'] = 'Chance you recall a card of this course today. Studied: {$a->studied} of {$a->cards}.';
$string['reportproblem'] = 'Report a problem';
$string['resolve'] = 'Close report';
$string['reviewhere'] = 'Review now';
$string['sessiondone'] = 'All done for now';
$string['sessionempty'] = 'Nothing left to review right now.';
$string['sessionsummary'] = 'Cards reviewed: {$a->reviewed}. To repeat soon: {$a->again}.';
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
$string['shortcut_flag'] = 'report a problem';
$string['shortcut_flip'] = 'show the answer';
$string['shortcut_rate'] = 'Again, Hard, Good, Easy';
$string['shortcuts'] = 'Keyboard shortcuts';
$string['showanswer'] = 'Show answer';
$string['source_curated'] = 'Teacher';
$string['source_quiz_auto'] = 'Quiz mistake';
$string['source_student'] = 'Learner';
$string['spacedeck:addinstance'] = 'Add a SpaceDeck block';
$string['spacedeck:managecards'] = 'Manage the course deck';
$string['spacedeck:myaddinstance'] = 'Add a SpaceDeck block to the Dashboard';
$string['spacedeck:study'] = 'Study the course deck';
$string['spacedeck:submitcards'] = 'Suggest cards for the course deck';
$string['spacedeck:viewanalytics'] = 'View the class memory report';
$string['status_active'] = 'In the deck';
$string['status_hidden'] = 'Hidden';
$string['status_pending'] = 'Waiting';
$string['streak'] = 'Study streak in days: {$a}';
$string['studyonly'] = 'Study only';
$string['studytag'] = 'Tag';
$string['suggestcard'] = 'Suggest a card';
$string['suggesthelp'] = 'Your card joins the course deck once your teacher approves it.';
$string['suggesthelpvotes'] = 'Your card joins the course deck once your teacher approves it or enough classmates vote for it. Votes needed: {$a}.';
$string['suggestsend'] = 'Suggest';
$string['suggestsent'] = 'Thanks. Your card is waiting for approval.';
$string['tab_cards'] = 'Cards';
$string['tab_import'] = 'Import';
$string['tab_memory'] = 'Class memory';
$string['tab_reports'] = 'Reports';
$string['task_extractattempt'] = 'Build review cards from a quiz attempt';
$string['task_maintaindecks'] = 'Release quiz cards and move schedules past ended pauses';
$string['topic_untagged'] = 'No tag';
$string['viewcards'] = 'View cards';
$string['vote'] = 'Vote for this card';
$string['votecards'] = 'Vote on suggestions';
$string['voteempty'] = 'No cards of classmates are waiting for votes.';
$string['votehelp'] = 'Classmates suggested these cards. A card joins the course deck once it has enough votes or your teacher approves it. Votes needed: {$a}. Names are not shown.';
$string['votemore'] = '{$a->shown} of {$a->waiting} waiting cards are shown. Open this window again after voting to see others.';
$string['voteown'] = 'Your card';
$string['votepromoted'] = 'This card is in the course deck now. It comes up in one of your next sessions.';
$string['votes'] = 'Votes: {$a}';
$string['votescount'] = 'Votes: {$a->votes} of {$a->needed}';
$string['voteteacher'] = 'Only teachers approve suggested cards on this site.';
$string['voteundo'] = 'Take my vote back';

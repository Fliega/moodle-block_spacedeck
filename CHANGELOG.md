# Changelog

All notable changes to SpaceDeck are listed here.

## 1.1.1

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.1.0

- Learners can vote for the cards of classmates. *Vote on suggestions* in the block opens the waiting cards with both sides and the
  votes so far; a vote can be taken back. The number beside it says how many cards still wait for their vote. Until now the
  setting, the guide and the help spoke of votes, but no page took them.
- The button is there only in decks that take learner cards, and only if the site counts votes. With *Votes to add a learner card*
  on 0, only teachers approve, and the form for a card says so.
- Cards the learner has not voted for come first, so that all are seen in a course with more than 50 waiting cards.
- A paused deck takes no votes. Before, the web service still counted them.
- The view for the Moodle App says that suggesting and voting need a browser.

## 1.0.4

- After a login in another tab, a session and *Manage deck* go on with the next click. Before, every click was refused until the
  page was loaded again. An ended login, a lost connection and a silent server are explained in plain words.
- A teacher whose login has ended while a card was being edited is back at the form of this card after the login. Before, an error
  about a missing course appeared.
- A card that the teacher has hidden or deleted is left out of a running session. It stopped there before.
- Changing the section or tag during a rating no longer skips a card, and a slow reply for an earlier choice no longer replaces
  the cards of the last one.
- A double click opens one form for a suggestion, not two. Notes of a report stay when they cannot be sent.
- Two ratings of the same new card from two devices at the same moment no longer end with a database error.
- Import files saved by Excel or older editors (UTF-16, Windows) keep their umlauts and accents.
- Tags, long cards in lists and names of questions keep everything after a "<", as in "p<0.05".
- Approving, hiding or deleting a card that a colleague has already approved, hidden or deleted is no error any more.
- The days until the exam are right when the clocks change before it.
- With separate groups, teachers no longer see who reported a card in a group that is not theirs.
- The privacy export includes the tags of suggested cards, and the privacy information names the state of a report.
- Cards from a damaged or edited backup are limited to values the plugin can show.

## 1.0.3

- Imported cards and questions keep texts such as "p<0.05". Everything after the "<" was cut, or the import ended with an
  error.
- A suggested or edited card stays in its form when it cannot be saved, for example after the session has ended. The page
  went to the login page and the text was lost.
- A rating counts once when it is sent again because the reply of the server was lost.
- Large imports have ten minutes to finish. Cards that the same person has added within the last hour are left out and named,
  so an import that is sent again adds nothing twice.
- A focus session that cannot load its cards says why and offers to try again.
- The streak in the insights no longer breaks on the day on which the clocks change.
- A focus session opens for courses with tags such as `<b>` in their name, on sites that keep them (*Remove HTML tags from
  all activity names* is off).
- On Moodle 4.5, the labels of the cards have their colour, distances, bold texts and select boxes look like on newer versions,
  and the heading *Actions* for screen readers is no longer visible in the list of cards.
- The list of cards no longer breaks words in the middle on phones.

## 1.0.2

- Teachers can edit a card again. The page ended with an error before.
- Questions left blank in a quiz become cards too, because the quiz counts them as zero marks.
- A note in a report about a card may contain text such as "x<y".
- Names of tags, topics and courses with characters such as `&` are shown correctly, and Arabic names no longer mix with the
  date in the list of reports.

## 1.0.1

Security and privacy fixes. Updating is recommended for every site.

- A quiz card in the deck no longer changes because of an attempt whose review is still closed. The miss waits and
  refreshes the card when the review shows the right answer. A card also never enters the deck with the answer of an
  attempt that is not released yet.
- Quiz cards show the general feedback of a question only when the quiz review shows it. Cards are written again when
  they are released, so they follow the review settings of that moment.
- During an exam pause, learners no longer get the list of suggested cards or the files on cards.
- The section filter of the focus session no longer lists sections that are hidden from the learner.
- At most 50 suggestions of one learner can wait for approval in a course.
- A suggestion that a teacher hides at the moment of the deciding vote stays hidden.

## 1.0.0

First stable release. Everything from the betas, plus:

- Behat feature for the Dashboard block: courses with cards due, one review across courses, and a focus session
  without course filters. New Behat generator entity `block_spacedeck > memory states`.
- Class memory colour scale: the in-between steps are mixed from the solid colours, so the scale reads the same in
  dark mode (the subtle border colours were almost invisible there).
- README screenshots retaken on Moodle 5.3 in light and dark mode, with the import tab and the tag filter.

## 0.7.0-beta

Tag filter in the focus session.

- The focus session offers a tag filter next to the section filter, listing the tags of the cards the learner can
  study in the course. Both filters combine; tags match whole tags, ignoring case.
- `block_spacedeck_get_queue` takes an optional `tag` parameter.

## 0.6.0-beta

Cards from the question bank and Moodle XML.

- Import tab: pick a question category and turn its questions into teacher cards. The latest ready version of each
  question is used; questions already in the deck are skipped, so the import can be run again after adding questions.
  Categories of the course, its quizzes and question banks, and the shared banks above it are offered.
- Moodle XML question files import from a file or pasted text: multiple choice, true or false, short answer,
  numerical, matching, gap select, drag and drop into text and embedded answer (Cloze) questions. Questions without
  one right answer to show (essay, description, drag and drop onto an image) are listed as skipped.
- Pictures on cards: question pictures are copied to the card, and the card editor now takes pictures and files.
  They come along in course backups, learner data exports and are deleted with the card.
- Cards from questions carry the question's tags plus an optional tag chosen at import.

## 0.5.0-beta

Tests, screenshots and the first beta.

- Behat features for the sidebar review, the focus session keyboard shortcuts and section filter, learner reports and
  suggestions, paused decks, and every tab of the deck page (approve, add, hide, delete, import).
- Behat data generators for decks and cards, and named deck pages for Behat steps.
- PHPUnit tests for the privacy provider: metadata, contexts, users, export and all three deletion paths.
- README screenshots of the sidebar, focus session, deck page and class memory report, and a Moodle App mockup.
- Maturity raised to beta.

## 0.4.0

Study player, deck page and Moodle App.

- Sidebar widget with due and new counters, exam readiness, study streak and exam countdown. Learners review up to
  five cards in the sidebar; cards load only when they start.
- Focus session in a full-screen modal with a section filter and keyboard shortcuts (Space or Enter, 1 to 4, E).
  Rating buttons show the next interval of each rating. Card text runs through the Moodle filters, so maths renders.
- Learners report a problem with a card from the player, and suggest cards from the sidebar in decks that take
  learner cards.
- Deck page for teachers: add and edit cards with the editor, approve, hide, show and delete cards, close learner
  reports, and import CSV or Anki text from a file or pasted text.
- Class memory report: topics ranked by mean memory stability and how often learned cards are forgotten, leaving out
  topics studied by fewer than three learners.
- Moodle App: a swipeable card deck in the block.
- Events for updated and deleted cards.

## 0.3.0

Web services and backup.

- Study queue web service for one course or every course on the Dashboard: due cards first, then new cards up to the
  daily limit, which now counts the cards already met today. Each card carries the next interval of every rating.
- Rating web service that checks the card belongs to the learner's deck before recording the rating.
- Card import from a list or from CSV and Anki tab separated text, with tags and section numbers, reporting the rows
  it skipped. Learners suggest up to 10 cards at a time in decks that take learner cards.
- Learners report problems with a card and vote on suggested cards. A new site setting, "Votes to add a learner card"
  (default 3), brings a suggestion into the deck without teacher approval.
- Events for reported cards and votes.
- Course backup, restore, import and duplicate keep the deck, and learner data when included. Links to sections,
  activities, questions and quiz attempts are mapped; the exam date and pause window move with the course start date.
- Due counts in the sidebar and on the Dashboard now only count cards from the sources of each course's deck mode.

## 0.2.0

Scheduler and quiz cards.

- FSRS-5 scheduler with the published default weights, one-minute learning and ten-minute relearning steps, and
  exam date compression: reviews that would leave a card below the target on exam day move to two days before it.
- Cards from missed quiz questions: one personal card per learner and question, refreshed and counted as a lapse when
  the question is missed again. Cards stay hidden until the quiz review shows the attempt and the right answer.
- Works with deferred quiz grading on Moodle 5.0 and later, regrades and manual grading.
- Turning the exam pause off, or the end of a pause window, moves learners' schedules past the pause.
- Scheduled task every 15 minutes releases quiz cards and applies ended pause windows.
- Events for created and reviewed cards. Privacy API export and deletion. Deleting a course or a user removes their
  deck data.

## 0.1.0

First development release.

- Database tables for cards, learner memory state, review logs, card votes and card flags.
- Capabilities to add the block, study, suggest cards, manage cards and view class analytics.
- Site defaults for deck mode, target retention, mastery threshold and new cards a day, plus a site-wide on/off switch.
- Course block settings: deck mode, target retention and exam date first; exam lockdown and fine tuning folded away.
- Course sidebar with cards due, new cards today, exam countdown and teacher notes. Dashboard list of cards due across
  courses.

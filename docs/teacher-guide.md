# SpaceDeck teacher guide

Studying, the deck page, import formats and stored data. Settings are described in the [reference](reference.md).

## Setting up a deck

Turn editing on, add the **SpaceDeck** block and open its settings. Deck mode, target retention and exam date are shown
first. Exam lockdown and fine tuning are collapsed and have default values.

| Deck mode | Cards |
| --- | --- |
| Quiz mistakes and teacher cards (default) | Personal cards from missed quiz questions and the cards teachers write |
| Quiz mistakes only | Personal cards from missed quiz questions |
| Teacher cards only | Cards teachers write or import |
| Teacher and learner cards | Cards of teachers and suggestions of learners, with approval |

For teachers, the block also shows the deck mode, whether the deck is paused, learner cards waiting for approval and
open problem reports.

## Cards from quiz mistakes

Each question a learner scores below the mastery threshold becomes a personal card. The card is held back until the quiz
review shows the right answer. General feedback is added when the review shows it too. If the learner misses the
question again, the card is refreshed once the review of that attempt is open.

## Studying

- **In the block:** learners turn over and rate up to five cards. Cards are loaded only when the learner starts.
- **Focus session:** a full-screen dialogue with section and tag filters. Space or Enter shows the answer, 1 to 4 rate
  the card, and E reports a problem.
- **Moodle App:** once the answer is shown, swiping left rates the card Again and swiping right rates it Good. The four
  rating buttons are available as well.

A card comes back when the estimated chance of remembering it drops to the target retention. With an exam date, reviews
are brought forward so that cards are at the target retention two days before the exam.

## Deck page

Teachers open **Manage deck** from the block. The page has four tabs:

- **Cards:** every shared card, with filters for cards in the deck, waiting suggestions and hidden cards. *Hide* keeps
  the progress of learners. *Delete* removes the card, its progress and its problem reports. Personal cards from quiz
  mistakes are not listed and follow the review settings of the quiz.
- **Reports:** problems reported by learners, with their notes. Close a report, edit the card or hide it.
- **Import:** turn a question bank category into cards, with an optional tag for all of them, or paste cards or choose a
  CSV, tab separated or Moodle XML file. Questions and rows that cannot be added are listed with the reason.
- **Class memory:** topics (tags, or sections for cards without tags) ranked by how fast the class forgets them, with
  the mean memory length, how often learned cards are forgotten, and a colour scale. Topics studied by fewer than three
  learners are left out. Teachers without editing rights see only this tab.

## Import

| Source | Content |
| --- | --- |
| Question bank | A category of the course, its quizzes and question banks, or the shared banks above it. The question, with the choices of multiple choice questions and blanks for gaps, is on the front; the right answer and general feedback are on the back. Pictures are included. Running the import again adds only new questions. |
| Moodle XML | Multiple choice, true or false, short answer, numerical, matching, gap select, drag and drop into text, and embedded answers |
| CSV, or tab separated text from Anki | Front, back, tags and section number |

One import holds up to 500 cards.

## Suggestions by learners

In the mode with teacher and learner cards, learners write cards with *Suggest a card* in the block. Learners suggest up to 10
cards at a time, and at most 50 of their suggestions can wait in a course.

A suggestion joins the deck when you approve it under *Manage deck > Cards > Waiting*, or when enough classmates vote for it. The
number of votes is a setting of the site, 3 by default.

With *Vote on suggestions* in the block, learners see the waiting cards with question, answer and votes so far. They can vote for
each card once and take the vote back while the card waits. They cannot vote for their own cards, and they do not see who wrote a
card. The number beside the button says how many cards still wait for their vote.

- You do not have to wait for votes, and a card you hide or delete cannot come back through votes.
- Votes say that classmates like a card, not that its answer is right. To read every card first, ask your administrator to set
  the votes to 0. Learners are then not asked for votes.
- A card voted into the deck is a normal card. You can edit, hide or delete it at any time.
- While the deck is paused, nobody sees the suggestions or can vote.
- In the Moodle App, learners can study but not suggest or vote. They open the course in a browser for that.

## Stored data

| Table | Contents |
| --- | --- |
| `block_spacedeck_cards` | Cards with their course, section, source and status |
| `block_spacedeck_state` | Memory state for each learner and card (difficulty, stability, next review) |
| `block_spacedeck_logs` | One row for each rating, used for streaks and the class report |
| `block_spacedeck_votes` | Votes of learners on suggested cards |
| `block_spacedeck_flags` | Problems learners report on a card |

Pictures on teacher cards are stored as course files of the block (file areas `front` and `back`, one item for each
card).

## Test data for Behat

The commands to run the tests are in [CONTRIBUTING.md](../CONTRIBUTING.md). Scenarios can create data with `the
following "block_spacedeck > decks" exist`, `the following "block_spacedeck > cards" exist` and `the following
"block_spacedeck > memory states" exist` (card front, user and `nextdue`, which takes dates such as `##yesterday##`).
They open the deck page with `I am on the "<course>" "block_spacedeck > Manage deck" page`, and also with `Reports`,
`Import` and `Class memory` as page names.

# SpaceDeck for Moodle (`block_spacedeck`)

[![Moodle Plugin CI](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3+](https://img.shields.io/badge/Moodle-4.5%20to%205.3%2B-f98012)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

SpaceDeck is a Moodle block that gives learners a short daily review of what they are about to forget. It builds
flashcards from the quiz questions each learner missed, adds the cards teachers write, and schedules every review with
the FSRS memory model so cards come back just before they would be forgotten.

> **Status: stable (1.0.1).** Covered by PHPUnit and Behat tests on Moodle 4.5 LTS to 5.3 and main, in light and
> dark mode. Report problems through the issue tracker.

![The SpaceDeck block on a course page, with due and new cards, exam readiness and the study streak](docs/screenshots/widget.png)

## Features

- **Four deck modes per course:** quiz mistakes and teacher cards (default), quiz mistakes only, teacher cards only, or
  teacher and learner cards with approval.
- **Cards from quiz mistakes:** each question a learner scores below the mastery threshold becomes a personal card,
  held back until the quiz review shows the right answer. General feedback is added when the review shows it too.
  Missing the question again refreshes the card once the review of that attempt is open.
- **FSRS-5 scheduling:** every card comes back when the chance of remembering it drops to the target retention. With
  an exam date, reviews are brought forward so cards are fresh two days before the exam.
- **Exam lockdown:** pause the deck with one switch or for a date window, so the deck can't be used during a supervised
  exam. Progress is kept.
- **Course sidebar:** cards due today and new cards for today, an exam readiness bar (the chance of recalling each
  card of the course today), a study streak and an exam countdown. Teachers also see the deck mode, the pause state,
  learner cards waiting for approval and open reports.
- **Review in the sidebar:** flip and rate up to five cards without leaving the course page. Rating buttons show when
  the card would come back (Again, Hard, Good, Easy). Cards load only when the learner starts, so course pages stay
  fast.
- **Focus session:** a full-screen modal with section and tag filters, maths and media through the usual Moodle
  filters, and keyboard shortcuts: Space or Enter shows the answer, 1 to 4 rate, E reports a problem.
- **Dashboard:** one list of cards due across every enrolled course, with the same player and focus session.
- **Deck page for teachers:** write and edit cards with pictures, approve or hide learner suggestions, close learner
  reports, delete cards, and import cards from the question bank, Moodle XML, CSV or Anki text.
- **Class memory report:** topics (card tags, or sections for untagged cards) ranked by how fast the class forgets
  them, with mean memory length, how often learned cards are forgotten, and a colour scale. Topics studied by fewer
  than three learners are left out.
- **Moodle App:** the block shows a card deck in the app; swipe left for Again and right for Good once the answer is
  shown.
- **Cards from the question bank:** pick a question category of the course, its quizzes and question banks, or the
  shared banks above it, and each question becomes a teacher card: the question (with the choices of multiple choice
  questions and blanks for gaps) on the front, the right answer and general feedback on the back, pictures included.
  Running it again adds only new questions.
- **Card import:** Moodle XML question files (multiple choice, true or false, short answer, numerical, matching, gap
  select, drag and drop into text and embedded answers), or CSV and Anki tab separated text with front, back, tags and
  section number, up to 500 cards at once.
- **Learner suggestions:** in the teacher and learner card mode, learners suggest cards from the sidebar and vote on
  each other's.
  A suggestion joins the deck when a teacher approves it or when it reaches the site's vote threshold.
- **Backup and restore:** the deck travels with course backups, imports and duplicates; learner progress comes along
  when user data is included.
- **Light and dark mode:** uses Bootstrap 5.3 colour tokens only, and follows the Moodle 5.3 colour mode.
- **Works offline:** no external services, CDNs or tracking.

## Screenshots

Every screen follows the Moodle colour mode. Light mode on the left, dark mode on the right.

| Light | Dark |
| --- | --- |
| ![The sidebar block with due and new cards, exam readiness, exam countdown and study streak](docs/screenshots/widget.png) | ![The sidebar block in dark mode](docs/screenshots/widget-dark.png) |
| ![A card with its answer shown in the sidebar and the four rating buttons with their next intervals](docs/screenshots/inline-review.png) | ![Reviewing a card in the sidebar in dark mode](docs/screenshots/inline-review-dark.png) |
| ![The focus session filtered to the Energy tag, with the answer side of a card and keyboard hints on the rating buttons](docs/screenshots/focus-session.png) | ![The focus session in dark mode](docs/screenshots/focus-session-dark.png) |
| ![The deck page listing cards with their topic, status and approve, edit, hide and delete buttons](docs/screenshots/deck-page.png) | ![The deck page in dark mode](docs/screenshots/deck-page-dark.png) |
| ![The import tab with a question bank category to turn into cards, and the file and pasted text import below](docs/screenshots/import.png) | ![The import tab in dark mode](docs/screenshots/import-dark.png) |
| ![The class memory report ranking topics by how fast the class forgets them](docs/screenshots/class-memory.png) | ![The class memory report in dark mode](docs/screenshots/class-memory-dark.png) |

<p align="center"><img src="docs/screenshots/moodle-app.svg" width="300" alt="Mockup of the block in the Moodle App: a card with swipe hints and the four rating buttons"></p>

## Requirements

- Moodle 4.5 LTS to 5.3, and Moodle main (6.0dev)
- PHP 8.1 or later

## Installation

1. Download the latest `block_spacedeck-v<version>.zip` from the
   [releases page](https://github.com/Fliega/moodle-block_spacedeck/releases).
2. In Moodle, go to **Site administration > Plugins > Install plugins** and upload the zip, or extract it to
   `blocks/spacedeck` (on Moodle 5.1 and later: `public/blocks/spacedeck`).
3. Visit **Site administration > Notifications** to finish the installation.

## Configuration

**Site defaults:** **Site administration > Plugins > Blocks > SpaceDeck**

| Setting | Default | What it does |
| --- | --- | --- |
| Enable SpaceDeck | On | When off, the block shows nothing. Cards and progress are kept. |
| Where cards come from | Quiz mistakes and teacher cards | Deck mode for new blocks. |
| Target retention | 90% | Chance a learner still remembers a card when it comes back. |
| Mastery threshold | 80% | Questions scored below this share of their marks become cards. |
| New cards a day | 10 | Most new cards a learner meets each day. |
| Votes to add a learner card | 3 | Votes that bring a suggested card into the deck. 0 means teachers approve every card. |

**In a course:** turn editing on, add the **SpaceDeck** block and open its settings. Deck mode, target retention and
exam date are shown first; exam lockdown and fine tuning are folded away with safe defaults.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `block/spacedeck:addinstance` | Editing teacher, Manager | Add the block to a course |
| `block/spacedeck:myaddinstance` | Authenticated user | Add the block to the Dashboard |
| `block/spacedeck:study` | Student, Teacher, Editing teacher, Manager | Study the course deck |
| `block/spacedeck:submitcards` | Student, Teacher, Editing teacher, Manager | Suggest cards in the learner card mode |
| `block/spacedeck:managecards` | Editing teacher, Manager | Open the deck page: write, import, approve, hide and delete cards, close reports |
| `block/spacedeck:viewanalytics` | Teacher, Editing teacher, Manager | See the class memory report |

## Web services

All functions are available to AJAX calls; those a learner uses are also in the Moodle App service.

| Function | Capability | Purpose |
| --- | --- | --- |
| `block_spacedeck_get_queue` | `study` | Next cards in one course or across all courses: due cards first, then new cards up to the daily limit, with the next interval for each rating; optional section and tag filters in one course |
| `block_spacedeck_submit_review` | `study` | Record a rating (1 Again to 4 Easy) and return when the card comes back |
| `block_spacedeck_import_cards` | `managecards` or `submitcards` | Add cards from a list, CSV / Anki text or Moodle XML; learners suggest up to 10 cards at a time for approval, and at most 50 of their cards can wait in a course |
| `block_spacedeck_import_questions` | `managecards` | Turn the questions of a question bank category into cards, skipping questions already in the deck |
| `block_spacedeck_flag_card` | `study` | Report a card as unclear, wrong or other, with an optional note |
| `block_spacedeck_vote_card` | `study` | Vote for a classmate's suggested card, or take the vote back |
| `block_spacedeck_get_suggestions` | `study` | Suggested cards waiting for votes or approval, most voted first; none while the deck is paused |

## Using the deck page

Teachers open **Manage deck** from the block. The page has four tabs:

- **Cards:** every shared card with filters for cards in the deck, waiting suggestions and hidden cards. Hide keeps
  learner progress; delete removes the card, its progress and its reports. Personal cards built from quiz mistakes are
  not listed and follow the quiz review settings.
- **Reports:** problems learners reported, with their note. Close a report, edit the card or hide it.
- **Import:** turn a question bank category into cards, with an optional tag for all of them, or paste cards or
  choose a CSV, tab separated or Moodle XML file. Questions and rows that cannot be added are listed with the reason.
- **Class memory:** the report above. Teachers without editing rights see only this tab.

## Data stored

| Table | Contents |
| --- | --- |
| `block_spacedeck_cards` | Cards with their course, section, source and status |
| `block_spacedeck_state` | Memory state per learner and card (difficulty, stability, next review) |
| `block_spacedeck_logs` | One row per rating, used for streaks and the class report |
| `block_spacedeck_votes` | Learner upvotes on suggested cards |
| `block_spacedeck_flags` | Problems learners report on a card |

Pictures on teacher cards are stored as course files of the block (`front` and `back` areas, one item per card).

Removing the block from a course, or deleting the course, deletes that course's cards and the progress learners made
on them. Deleting a user removes their progress and personal cards.

Course backups include teacher cards and learner cards already in the deck. With user data they also include personal
cards from quiz mistakes, waiting suggestions, memory states, reviews, votes and reports. The exam date and pause
window move with the course start date.

## Privacy

SpaceDeck implements the Privacy API. Data export includes a learner's cards, memory state, reviews, votes and flags
in each course. Deletion removes all of it; cards a teacher wrote stay in the course without an author.

## Roadmap

- Fit the FSRS weights to each course from its own review log
- Copy the pictures of personal quiz cards, so they survive a restore to another site
- A Report Builder source for card and review data

## Running the tests

SpaceDeck ships PHPUnit tests (`tests/`) and Behat features (`tests/behat/`) for the sidebar block, the Dashboard,
the focus session keyboard shortcuts and filters, learner reports and suggestions, and every tab of the deck page,
including the question bank and Moodle XML import. From the Moodle root:

```bash
vendor/bin/phpunit --testsuite block_spacedeck_testsuite
vendor/bin/behat --config <behat dataroot>/behatrun/behat/behat.yml --tags @block_spacedeck
```

Behat scenarios can create decks, cards and learner memory states with `the following "block_spacedeck > decks"
exist`, `the following "block_spacedeck > cards" exist` and `the following "block_spacedeck > memory states" exist`
(card front, user and `nextdue`, which takes `##yesterday##` style dates), and open the deck page with
`I am on the "<course>" "block_spacedeck > Manage deck" page` (also `Reports`, `Import` and `Class memory`).

## License

Copyright 2026 Fliega ([github.com/Fliega](https://github.com/Fliega)).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).

Use at your own risk.

# SpaceDeck for Moodle

A block that gives learners a short daily review of flashcards. Cards come from quiz questions a learner missed and from
teachers, and reviews are scheduled with the FSRS memory model.

[![CI](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-block_spacedeck?include_prereleases&label=release)](https://github.com/Fliega/moodle-block_spacedeck/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Teacher
guide](docs/teacher-guide.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![SpaceDeck block on a course page with due and new cards, exam readiness, exam countdown and study streak](docs/screenshots/widget.png)

## Overview

Quiz mistakes are usually reviewed once, right after the attempt, and then forgotten. SpaceDeck turns each question a
learner missed into a personal flashcard, adds the cards written by teachers, and brings every card back when the
estimated chance of remembering it drops to a target value.

The block works on course pages and on the Dashboard. It uses the question bank, the quiz review options, the File API,
backup and the Privacy API of Moodle. It needs no external services and loads no scripts from other servers.

## Features

### Studying

- Review of up to five cards in the block, without leaving the course page, with the ratings Again, Hard, Good and Easy
  and the next interval of each
- Focus session in a full-screen dialogue with filters for sections and tags, formulas and media, and keyboard shortcuts
- Exam readiness (the estimated chance of recalling each card of the course today), study streak and exam countdown
- On the Dashboard, one list of due cards across all enrolled courses
- Card view in the Moodle App; swiping left rates a card Again, swiping right rates it Good

### Cards

- Four deck modes for each course: quiz mistakes and teacher cards (default), quiz mistakes only, teacher cards only, or
  teacher and learner cards with approval
- Personal cards from quiz questions scored below the mastery threshold. A card is held back until the quiz review shows
  the right answer.
- Cards from question bank categories, including pictures. Running the import again adds only new questions.
- Import from Moodle XML, CSV and tab separated text exported from Anki, up to 500 cards at once
- Suggestions by learners, which join the deck when a teacher approves them or when enough classmates vote for them

### Scheduling and exams

- FSRS-5 scheduling with a target retention for each course
- With an exam date, reviews are brought forward to two days before the exam where a card would otherwise fall below the
  target retention
- Exam lockdown: the deck is paused with one switch or for a period, so that it cannot be used during a supervised exam.
  Progress is kept.

### Teaching

- Deck page to write, edit, approve, hide and delete cards and to close problem reports from learners
- Class memory report that ranks topics by how fast the class forgets them. Topics studied by fewer than three learners
  are left out.

## Screenshots

The block follows the colour mode of Moodle 5.3.

| Light | Dark |
| --- | --- |
| ![Card with its answer in the block and four rating buttons with their next intervals](docs/screenshots/inline-review.png) | ![Review of a card in the block in dark mode](docs/screenshots/inline-review-dark.png) |
| ![Focus session filtered by a tag, with the answer side of a card](docs/screenshots/focus-session.png) | ![Focus session in dark mode](docs/screenshots/focus-session-dark.png) |
| ![Deck page listing cards with their topic, status and actions](docs/screenshots/deck-page.png) | ![Deck page in dark mode](docs/screenshots/deck-page-dark.png) |
| ![Import tab with a question bank category and the import of files and pasted text](docs/screenshots/import.png) | ![Import tab in dark mode](docs/screenshots/import-dark.png) |
| ![Class memory report ranking topics by how fast the class forgets them](docs/screenshots/class-memory.png) | ![Class memory report in dark mode](docs/screenshots/class-memory-dark.png) |
| ![Block with due and new cards, exam readiness and study streak](docs/screenshots/widget.png) | ![Block in dark mode](docs/screenshots/widget-dark.png) |

**Moodle App** (drawing, not a screen capture)

<img src="docs/screenshots/moodle-app.svg" width="260" alt="Drawing of the block in the Moodle App: a card with swipe hints and the four rating buttons">

## Compatibility

| | |
| --- | --- |
| Component | `block_spacedeck` |
| Install path | `blocks/spacedeck` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.3 (stable) |
| Dependencies | None |

## Quality

| What | How much, version 1.0.3 |
| --- | --- |
| Unit tests | 86 tests with 471 checks, on Moodle 5.3 with PostgreSQL and MariaDB, on Moodle 4.5 with PostgreSQL |
| Browser tests | 21 scenarios with 325 steps in Chrome on Moodle 5.3 |
| Data | two decks with 600 and 100 cards, 23,928 ratings, backup and two restores |
| Time zones | learners in six time zones, from Pago Pago to Kiritimati |
| Roles | learner, two non-editing teachers with and without a group, teacher and a person outside of the course, also with ids of other people, a wrong session key and invalid ratings |
| Outages | cut connection, answers after 6 seconds and an ended session during a focus session |

Not tested: Safari, screen readers and the Moodle App. The figures do not replace a trial on your own site. The
[test plan](https://github.com/Fliega/moodle-block_spacedeck/blob/main/docs/TEST_PLAN.md) describes the cases, the test data and the
measured figures.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-block_spacedeck/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `blocks/spacedeck`
   (`public/blocks/spacedeck` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. In a course, turn editing on and add the block *SpaceDeck*.

## Configuration

*Site administration > Plugins > Blocks > SpaceDeck*

| Setting | Default | Purpose |
| --- | --- | --- |
| Enable SpaceDeck | On | If off, the block shows nothing. Cards and progress are kept. |
| Where cards come from | Quiz mistakes and teacher cards | Deck mode for new blocks |
| Target retention | 90% | Chance that a learner still remembers a card when it comes back |
| Mastery threshold | 80% | Questions scored below this share of their marks become cards |
| New cards a day | 10 | Most new cards a learner meets each day (0 to 100) |
| Votes to add a learner card | 3 | Votes that bring a suggested card into the deck. With 0, teachers approve every card. |

Teachers can change the deck mode, target retention, mastery threshold and new cards a day in the settings of the block,
and set the exam date and the exam lockdown there. The [teacher guide](docs/teacher-guide.md) describes the deck page
and the import formats.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `block/spacedeck:addinstance` | Editing teacher, manager | Add the block to a course |
| `block/spacedeck:myaddinstance` | Authenticated user | Add the block to the Dashboard |
| `block/spacedeck:study` | Student, teachers, manager | Study the deck of the course |
| `block/spacedeck:submitcards` | Student, teachers, manager | Suggest cards in the mode with learner cards |
| `block/spacedeck:managecards` | Editing teacher, manager | Write, import, approve, hide and delete cards, close reports |
| `block/spacedeck:viewanalytics` | Non-editing teacher, editing teacher, manager | View the class memory report |

## Web services

All functions are available to AJAX calls. Those marked with "App" are also part of the Moodle App service.

| Function | Capability | App | Purpose |
| --- | --- | --- | --- |
| `block_spacedeck_get_queue` | `study` | Yes | Next cards in one course or across all courses, with the next interval for each rating |
| `block_spacedeck_submit_review` | `study` | Yes | Record a rating (1 Again to 4 Easy) and return when the card comes back |
| `block_spacedeck_import_cards` | `managecards` or `submitcards` | No | Add cards from a list, CSV or Anki text, or Moodle XML; learners suggest cards |
| `block_spacedeck_import_questions` | `managecards` | No | Turn the questions of a question bank category into cards |
| `block_spacedeck_flag_card` | `study` | Yes | Report a card as unclear, wrong or other, with an optional note |
| `block_spacedeck_vote_card` | `study` | Yes | Vote for a suggested card, or take the vote back |
| `block_spacedeck_get_suggestions` | `study` | Yes | Suggested cards waiting for votes or approval; none while the deck is paused |

## Security and privacy

- The Privacy API is implemented. Exports include the cards, memory states, reviews, votes and problem reports of a
  learner in each course. Deletion removes all of it; cards written by a teacher stay in the course without an author.
- Cards from quiz mistakes follow the review options of the quiz. The right answer and the general feedback appear on a
  card only when the quiz review shows them.
- While a deck is paused, learners cannot open cards, suggestions or the files on cards.
- Learners can suggest up to 10 cards at a time, and at most 50 suggestions of one learner can wait for approval in a
  course.
- The block contacts no external services and contains no tracking.

**Deletion:** removing the block from a course, or deleting the course, deletes the cards of that course and the
progress of the learners. Deleting a user removes their progress and personal cards.

## Backup and restore

Course backups include teacher cards and learner cards that are already in the deck. With user data they also include
personal cards from quiz mistakes, waiting suggestions, memory states, reviews, votes and problem reports. The exam date
and the pause period move with the start date of the course.

## Known limitations

- Pictures on personal cards from quiz mistakes are not copied and do not survive a restore to another site.
- All courses use the default FSRS weights. They are not adjusted to the review history of a course.
- Questions and rows that cannot be converted are not imported. The import lists them with the reason.

## Roadmap

- FSRS weights for each course, fitted to its own review log
- Copies of the pictures on personal quiz cards, so that they survive a restore to another site
- A report builder source for card and review data

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.

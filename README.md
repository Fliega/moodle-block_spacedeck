# SpaceDeck for Moodle (`block_spacedeck`)

[![Moodle Plugin CI](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3+](https://img.shields.io/badge/Moodle-4.5%20to%205.3%2B-f98012)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

SpaceDeck is a Moodle block that gives learners a short daily review of what they are about to forget. It builds
flashcards from the quiz questions each learner missed, adds the cards teachers write, and schedules every review with
the FSRS memory model so cards come back just before they would be forgotten.

> **Status: early development (0.4.0, alpha).** This release adds the study player, the focus session, the teacher
> deck page with the class memory report, and Moodle App support. Automated browser tests and screenshots follow in
> the next release. Do not install it on a production site yet.

## Features

- **Four deck modes per course:** quiz mistakes and teacher cards (default), quiz mistakes only, teacher cards only, or
  teacher and learner cards with approval.
- **Cards from quiz mistakes:** each question a learner scores below the mastery threshold becomes a personal card,
  held back until the quiz review shows the right answer. Missing the question again refreshes the card.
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
- **Focus session:** a full-screen modal with a section filter, maths and media through the usual Moodle filters, and
  keyboard shortcuts: Space or Enter shows the answer, 1 to 4 rate, E reports a problem.
- **Dashboard:** one list of cards due across every enrolled course, with the same player and focus session.
- **Deck page for teachers:** write and edit cards, approve or hide learner suggestions, close learner reports,
  delete cards, and import CSV or Anki text by pasting or choosing a file.
- **Class memory report:** topics (card tags, or sections for untagged cards) ranked by how fast the class forgets
  them, with mean memory length, how often learned cards are forgotten, and a colour scale. Topics studied by fewer
  than three learners are left out.
- **Moodle App:** the block shows a card deck in the app; swipe left for Again and right for Good once the answer is
  shown.
- **Card import:** CSV or Anki tab separated text with front, back, tags and section number, up to 500 cards at once.
- **Learner suggestions:** in the teacher and learner card mode, learners suggest cards from the sidebar and vote on
  each other's.
  A suggestion joins the deck when a teacher approves it or when it reaches the site's vote threshold.
- **Backup and restore:** the deck travels with course backups, imports and duplicates; learner progress comes along
  when user data is included.
- **Light and dark mode:** uses Bootstrap 5.3 colour tokens only.
- **Works offline:** no external services, CDNs or tracking.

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
| `block_spacedeck_get_queue` | `study` | Next cards in one course or across all courses: due cards first, then new cards up to the daily limit, with the next interval for each rating |
| `block_spacedeck_submit_review` | `study` | Record a rating (1 Again to 4 Easy) and return when the card comes back |
| `block_spacedeck_import_cards` | `managecards` or `submitcards` | Add cards from a list or CSV / Anki text; learners suggest up to 10 cards for approval |
| `block_spacedeck_flag_card` | `study` | Report a card as unclear, wrong or other, with an optional note |
| `block_spacedeck_vote_card` | `study` | Vote for a classmate's suggested card, or take the vote back |
| `block_spacedeck_get_suggestions` | `study` | Suggested cards waiting for votes or approval, most voted first |

## Using the deck page

Teachers open **Manage deck** from the block. The page has four tabs:

- **Cards:** every shared card with filters for cards in the deck, waiting suggestions and hidden cards. Hide keeps
  learner progress; delete removes the card, its progress and its reports. Personal cards built from quiz mistakes are
  not listed and follow the quiz review settings.
- **Reports:** problems learners reported, with their note. Close a report, edit the card or hide it.
- **Import:** paste cards or choose a CSV or tab separated file. Rows that cannot be added are listed with the reason.
- **Class memory:** the report above. Teachers without editing rights see only this tab.

## Data stored

| Table | Contents |
| --- | --- |
| `block_spacedeck_cards` | Cards with their course, section, source and status |
| `block_spacedeck_state` | Memory state per learner and card (difficulty, stability, next review) |
| `block_spacedeck_logs` | One row per rating, used for streaks and the class report |
| `block_spacedeck_votes` | Learner upvotes on suggested cards |
| `block_spacedeck_flags` | Problems learners report on a card |

Removing the block from a course, or deleting the course, deletes that course's cards and the progress learners made
on them. Deleting a user removes their progress and personal cards.

Course backups include teacher cards and learner cards already in the deck. With user data they also include personal
cards from quiz mistakes, waiting suggestions, memory states, reviews, votes and reports. The exam date and pause
window move with the course start date.

## Privacy

SpaceDeck implements the Privacy API. Data export includes a learner's cards, memory state, reviews, votes and flags
in each course. Deletion removes all of it; cards a teacher wrote stay in the course without an author.

## Roadmap

- Turn question bank categories and Moodle XML files into teacher cards
- Tag filter in the focus session
- Behat tests and screenshots

## License

Copyright 2026 Fliega ([github.com/Fliega](https://github.com/Fliega)).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).

Use at your own risk.

# SpaceDeck for Moodle (`block_spacedeck`)

[![Moodle Plugin CI](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-block_spacedeck/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3+](https://img.shields.io/badge/Moodle-4.5%20to%205.3%2B-f98012)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

SpaceDeck is a Moodle block that gives learners a short daily review of what they are about to forget. It builds
flashcards from the quiz questions each learner missed, adds the cards teachers write, and schedules every review with
the FSRS memory model so cards come back just before they would be forgotten.

> **Status: early development (0.2.0, alpha).** This release adds the FSRS-5 scheduler, cards from missed quiz
> questions, events and the Privacy API. The study player, web services and the teacher deck editor follow in the next
> releases. Do not install it on a production site yet.

## Features

- **Four deck modes per course:** quiz mistakes and teacher cards (default), quiz mistakes only, teacher cards only, or
  teacher and learner cards with approval.
- **Cards from quiz mistakes:** each question a learner scores below the mastery threshold becomes a personal card,
  held back until the quiz review shows the right answer. Missing the question again refreshes the card.
- **FSRS-5 scheduling:** every card comes back when the chance of remembering it drops to the target retention. With
  an exam date, reviews are brought forward so cards are fresh two days before the exam.
- **Exam lockdown:** pause the deck with one switch or for a date window, so the deck can't be used during a supervised
  exam. Progress is kept.
- **Course sidebar:** cards due today and new cards for today, an exam countdown, and notes for teachers (deck mode,
  pause state, learner cards waiting for approval).
- **Dashboard:** one list of cards due across every enrolled course.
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

**In a course:** turn editing on, add the **SpaceDeck** block and open its settings. Deck mode, target retention and
exam date are shown first; exam lockdown and fine tuning are folded away with safe defaults.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `block/spacedeck:addinstance` | Editing teacher, Manager | Add the block to a course |
| `block/spacedeck:myaddinstance` | Authenticated user | Add the block to the Dashboard |
| `block/spacedeck:study` | Student, Teacher, Editing teacher, Manager | Study the course deck |
| `block/spacedeck:submitcards` | Student, Teacher, Editing teacher, Manager | Suggest cards in the learner card mode |
| `block/spacedeck:managecards` | Editing teacher, Manager | Write, approve and hide cards |
| `block/spacedeck:viewanalytics` | Teacher, Editing teacher, Manager | See the class memory report |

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

## Privacy

SpaceDeck implements the Privacy API. Data export includes a learner's cards, memory state, reviews, votes and flags
in each course. Deletion removes all of it; cards a teacher wrote stay in the course without an author.

## Roadmap

- Study player in the sidebar and a full-screen focus session with keyboard shortcuts
- Teacher deck editor with CSV, Anki and question bank import, and a class memory report
- Backup and restore, and Moodle App support

## License

Copyright 2026 Fliega ([github.com/Fliega](https://github.com/Fliega)).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).

Use at your own risk.

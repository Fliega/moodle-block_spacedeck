# SpaceDeck: reference

## Compatibility

| | |
| --- | --- |
| Component | `block_spacedeck` |
| Install path | `blocks/spacedeck` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.1.0 (stable) |
| Dependencies | None |

## Configuration

*Site administration > Plugins > Blocks > SpaceDeck*

| Setting | Default | Purpose |
| --- | --- | --- |
| Enable SpaceDeck | On | If off, the block shows nothing. Cards and progress are kept. |
| Where cards come from | Quiz mistakes and teacher cards | Deck mode for new blocks |
| Target retention | 90% | Chance that a learner still remembers a card when it comes back |
| Mastery threshold | 80% | Questions scored below this share of their marks become cards |
| New cards a day | 10 | Most new cards a learner meets each day (0 to 100) |
| Votes to add a learner card | 3 | Votes that bring a suggested card into the deck. With 0, teachers approve every card and learners are not asked for votes. |

Teachers can change the deck mode, target retention, mastery threshold and new cards a day in the settings of the block,
and set the exam date and the exam lockdown there. The [teacher guide](teacher-guide.md) describes the deck page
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
| `block_spacedeck_vote_card` | `study` | Yes | Vote for a suggested card, or take the vote back; refused while the deck is paused |
| `block_spacedeck_get_suggestions` | `study` | Yes | Up to 50 suggested cards waiting for votes or approval, those without a vote of the learner first; none while the deck is paused |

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

- Suggesting cards and voting are not possible in the Moodle App, only in a browser.
- The window for voting shows 50 cards at a time. Others follow when it is opened again after voting.
- Pictures on personal cards from quiz mistakes are not copied and do not survive a restore to another site.
- All courses use the default FSRS weights. They are not adjusted to the review history of a course.
- Questions and rows that cannot be converted are not imported. The import lists them with the reason.

## Roadmap

- FSRS weights for each course, fitted to its own review log
- Copies of the pictures on personal quiz cards, so that they survive a restore to another site
- A report builder source for card and review data

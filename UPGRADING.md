# Upgrading

Notes for developers and site administrators moving between versions of SpaceDeck.

## 0.3.0

- No database changes. The upgrade registers six web services (`block_spacedeck_get_queue`,
  `block_spacedeck_submit_review`, `block_spacedeck_import_cards`, `block_spacedeck_flag_card`,
  `block_spacedeck_vote_card`, `block_spacedeck_get_suggestions`) and asks for the new site setting
  "Votes to add a learner card" (`block_spacedeck/promotevotes`, default 3).
- `\block_spacedeck\local\deck::due_by_course()` now leaves out courses without a SpaceDeck block and cards whose
  source the course deck mode does not use.
- Personal quiz cards restored without their quiz attempt are hidden if they were still waiting for the quiz review.

## 0.2.0

- No database changes. The upgrade registers the event observers, the course settings cache and the
  `\block_spacedeck\task\maintain_decks` scheduled task (every 15 minutes).
- Quiz cards are only built for attempts finished after the upgrade.
- If a course deck was paused with the "Pause the deck" switch before the upgrade, schedules are not moved when the
  pause is turned off, because the start of that pause was not recorded.

## 0.1.0

First release. No upgrade steps.

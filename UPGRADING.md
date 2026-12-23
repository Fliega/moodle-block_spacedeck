# Upgrading

Notes for developers and site administrators moving between versions of SpaceDeck.

## 1.0.1

- No database changes.
- A learner can have two quiz cards of one question for a while: the one in the deck, and a pending one that waits for
  the review of a later attempt. Pending quiz cards wait while the course deck does not take cards from quizzes.
- `block_spacedeck_get_suggestions` returns no cards while the deck is paused, and `block_spacedeck_import_cards`
  refuses suggestions with the new error `error_toomanywaiting`.
- `\block_spacedeck\local\insights::section_names()` has a new optional argument that leaves out sections the current
  user cannot open. New `\block_spacedeck\local\deck::promote_suggestion()`.

## 1.0.0

- No database or API changes. Maturity is now stable.
- New Behat generator entity `block_spacedeck > memory states` (columns `card`, `user`, `nextdue`, optional
  `lastreview`).

## 0.7.0-beta

- No database changes.
- `block_spacedeck_get_queue` has a new optional parameter `tag` (default empty), ignored on the Dashboard.
  `\block_spacedeck\local\queue::build()` takes it as a sixth argument.
- New `\block_spacedeck\local\deck::study_tags()`, and the `block_spacedeck/focus_modal` template takes `tags`,
  `hastags` and `hasfilters`.

## 0.6.0-beta

- No database changes. The upgrade registers the web service `block_spacedeck_import_questions`.
- New `lib.php` with `block_spacedeck_pluginfile()`: card files live in the course context, component
  `block_spacedeck`, areas `front` and `back`, item id = card id. Card text stores them as `@@PLUGINFILE@@` links;
  `get_queue` and `get_suggestions` return them rewritten.
- `block_spacedeck_import_cards` accepts `format = xml` for Moodle XML question files, up to 6 MB.
- `\block_spacedeck\local\deck::delete_cards_where()` now deletes card files too.
- The card form fields are now `fronthtml_editor` and `backhtml_editor`.

## 0.5.0-beta

- No database or API changes. Maturity is now beta.
- New Behat generator entities `block_spacedeck > decks` and `block_spacedeck > cards`, and named pages
  `block_spacedeck > Manage deck`, `Reports`, `Import` and `Class memory` for use in other plugins' scenarios.

## 0.4.0

- No database changes. Purge caches after the upgrade so the new templates, JavaScript and styles load.
- New page `blocks/spacedeck/manage_deck.php`, opened from the block by users with `block/spacedeck:managecards` or
  `block/spacedeck:viewanalytics`.
- The block now renders `block_spacedeck/block_widget`. Themes that styled the old markup should target
  `.block-spacedeck` and its `data-region` attributes.
- New events `\block_spacedeck\event\card_updated` and `\block_spacedeck\event\card_deleted`.
- `db/mobile.php` registers the block with the Moodle App; sites using the app should purge the app cache.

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

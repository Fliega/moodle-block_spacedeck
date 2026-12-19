# Upgrading

Notes for developers and site administrators moving between versions of SpaceDeck.

## 0.2.0

- No database changes. The upgrade registers the event observers, the course settings cache and the
  `\block_spacedeck\task\maintain_decks` scheduled task (every 15 minutes).
- Quiz cards are only built for attempts finished after the upgrade.
- If a course deck was paused with the "Pause the deck" switch before the upgrade, schedules are not moved when the
  pause is turned off, because the start of that pause was not recorded.

## 0.1.0

First release. No upgrade steps.

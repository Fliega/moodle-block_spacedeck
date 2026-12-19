# Changelog

All notable changes to SpaceDeck are listed here.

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

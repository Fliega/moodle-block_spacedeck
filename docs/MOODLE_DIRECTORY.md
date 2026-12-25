# Listing for the Moodle plugins directory

## Name

SpaceDeck: spaced repetition flashcards from quizzes

## Short summary

Flashcard block for Moodle 4.5 to 5.3: missed quiz questions become personal revision cards, teachers add or import more from the question bank, CSV or Anki text, and the FSRS algorithm plans each review.

## Description

### After the quiz, the mistakes are forgotten

A student gets six of twenty quiz questions wrong, reads the correct answers once and moves on. In the final exam, the same six topics come up again. Few students go back to an old attempt on their own.

SpaceDeck collects these questions as flashcards in a block on the course page. Each card returns when the student is likely to be close to forgetting it. A short session has up to five cards and takes place in the block itself.

### Where the cards come from

You choose one of four modes for each course:

- Quiz mistakes and teacher cards, which is the default
- Quiz mistakes only
- Teacher cards only
- Teacher and learner cards, where students suggest cards that join the deck after approval by a teacher or enough votes from classmates

A quiz question becomes a personal card if the student scored less than 80 per cent of its marks. The threshold can be changed. The card waits until the review options of the quiz show the right answer, so the block does not reveal answers early.

Teachers can write cards, turn a category of the question bank into cards, or import Moodle XML, CSV files and tab separated text exported from Anki. One import takes up to 500 cards. A repeated import from the question bank adds only new questions.

### A study session

Students turn a card over and rate it with Again, Hard, Good or Easy. Each button shows when the card would come back. For longer sessions there is a full-screen view with filters for sections and tags. On the Dashboard, the block combines the due cards of all courses. The Moodle App has a card view that can be used by swiping.

The block also shows an estimate of how much of the course the student would remember today, a study streak and the days until the exam.

### Planning towards an exam

Enter an exam date in the block settings and reviews are brought forward where a card would otherwise fall below the target two days before the exam. During a supervised exam, the deck can be paused with a switch or for a set period. Students then cannot open cards, and their progress is kept.

### What teachers see

The Manage deck page lists shared cards, waiting suggestions and problems that students have reported. The Class memory report ranks topics by how quickly the class forgets them. Topics studied by fewer than three students are left out. Personal cards from quiz mistakes do not appear in the list of cards.

By default, editing teachers and managers add the block, manage cards and see the report. Non-editing teachers see the report only. Students can study and, in the mode for learner cards, make suggestions.

### Stored data and GDPR

For each student, the plugin stores personal cards, the memory state of each card, every rating, votes and problem reports. All of it stays in your Moodle database. The block contacts no external service and contains no tracking. Through the Moodle Privacy API, this data can be exported and deleted for one person. Cards written by a teacher remain in the course without the name of the author.

### Setting it up

1. Install the plugin and complete the upgrade.
2. Check the site defaults under Site administration > Plugins > Blocks > SpaceDeck, for example the ten new cards a day.
3. Turn editing on in a course and add the block SpaceDeck.
4. Open the block settings, choose the deck mode and enter the exam date if there is one.
5. Choose Manage deck in the block to write or import cards.

### Before you decide

- Removing the block from a course deletes its cards and the progress of the students in that course.
- All courses use the standard values of the FSRS memory model. They are not adjusted to your own students.
- Some question types cannot be turned into cards. The import lists every question it left out, with the reason.
- Pictures on personal cards from quiz mistakes are lost when a course is restored on another site.
- The plugin needs no other plugin. It is tested on PostgreSQL and MariaDB.

## Tags

flashcards, spaced repetition, quiz revision, FSRS, Anki import, question bank, exam preparation, retrieval practice

## Links

- Source code: https://github.com/Fliega/moodle-block_spacedeck
- Documentation: https://github.com/Fliega/moodle-block_spacedeck#readme
- Issue tracker: https://github.com/Fliega/moodle-block_spacedeck/issues

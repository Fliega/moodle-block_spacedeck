# Listing for the Moodle Marketplace

## Name

SpaceDeck: spaced repetition flashcards from quizzes

## Short summary

Flashcard block for Moodle courses: wrong quiz answers become personal revision cards that come back just before they are forgotten (FSRS). Teachers add cards from the question bank, CSV or Anki. For exam preparation, Moodle 4.5 to 5.3.

## Description

In week three, half the class mixed up mitosis and meiosis in a quiz. They saw the right answer, nodded and closed the page. In the exam in week twelve they mix them up again.

SpaceDeck is a block for the course page that brings such questions back. A question that a student got wrong becomes a flashcard, only for this student. A few cards are waiting whenever they open the course, and each card returns at about the time it would be forgotten.

**The life of one card**

Lena misses the meiosis question on Monday. As soon as the quiz review shows the right answer, the card is in her block. She turns it over and picks one of four buttons: Again, Hard, Good or Easy.

She picks Good. The card comes back after 3 days. Good again, and it is 11 days, then 35, then 101. By then she has seen it four times in seven weeks. If she forgets it on the way, she presses Again, sees it once more after ten minutes, and the gaps start small again.

Up to five cards fit into one round in the block. If she wants more, there is a full-screen session.

**Your part as a teacher**

There may be nothing to do. With the usual setting, every question answered with less than 80% of its marks becomes a card. You can change this number.

You can also give cards to everybody. Write them, take a category of the question bank, or import a CSV file, Moodle XML or text from Anki, up to 500 cards at a time. In another mode students suggest cards, and you or their classmates approve them.

A report shows which topics the class forgets fastest. It names topics, not people, and leaves out a topic that fewer than three students have studied. The cards from mistakes are not in your list of cards.

**What about the exam?**

Enter the date in the settings of the block. A card that would come back in the last two days before the exam is then moved to two days before it. While the exam is running you can pause the deck, so that nobody looks up an answer there. No progress is lost.

**Where do the 3 and 11 days come from?**

From FSRS-5, a model of memory that Anki users may know. SpaceDeck uses its published standard values and aims at a 90% chance that the student still knows the card. The values are not fitted to your course or to one person. Take the percentages in the block as an estimate.

**Good to know beforehand**

- If you remove the block from a course, its cards and all progress in that course are deleted. To stop for a while, pause the deck.
- Some question types cannot become cards. The import lists the ones it left out, with the reason.
- Pictures on cards from quiz mistakes are lost when the course is restored on another site.
- There is a view for the Moodle app, but I have not tried it in the app itself. Safari and screen readers are not tried either.

**Adding it to a course**

Install the plugin, turn editing on in a course and add the block SpaceDeck. That is enough for the cards from quizzes; no further plugin is needed. The defaults for the site are under Site administration > Plugins > Blocks > SpaceDeck, for example the ten new cards a day.

**What is stored about a student**

Their own cards, every rating, how well each card is remembered, votes and reports about faulty cards. This stays in your Moodle, can be exported and deleted through the Privacy API, and is sent to nobody.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. SpaceDeck. Almost forgotten. Time to see it again. The chance to remember a card falls to 90% and is lifted again by reviews on day 3, 14 and 49. Without a review it falls below 50%.
2. The block in a course: 4 cards due today, 3 new ones, exam readiness 65 percent, 24 days until the exam and a study streak of 6 days.
3. A review session with one card. The learner rates it as again, hard, good or easy, and each button shows when the card comes back.
4. The teacher's page with all cards of the course Cell Biology: question, answer, topic, status, and a learner's card that waits for approval.
5. Class memory: how many days the class remembers each topic and how often it was forgotten. Energy lasts 2.6 days, genetics 31.9 days.
6. The import page: turn a category of the question bank into cards, or load cards from a file or pasted text.

## Tags

flashcards, spaced repetition, quiz revision, FSRS, Anki import, question bank, exam preparation, retrieval practice

## Links

- Source code: https://github.com/Fliega/moodle-block_spacedeck
- Documentation: https://github.com/Fliega/moodle-block_spacedeck#readme
- Issue tracker: https://github.com/Fliega/moodle-block_spacedeck/issues

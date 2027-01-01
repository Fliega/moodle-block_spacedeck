<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="SpaceDeck. Almost forgotten. Time to see it again. The chance to remember a card falls to 90% and is lifted again by reviews on day 3, 14 and 49. Without a review it falls below 50%."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-block_spacedeck/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/teacher-guide.md"><img src="docs/images/button-guide.svg" width="150" alt="Teacher guide"></a>
</p>

**Monday.** A learner gets a question wrong in your quiz. When the quiz review shows the right answer, SpaceDeck makes a card of it,
only for this learner.

**Tuesday.** The card is waiting in a block on the course page. They turn it over and say how well they knew it. Up to five cards,
then back to the course.

**From then on** it returns shortly before it would be forgotten: after days, then weeks, then months.

**You** can add cards for everybody, take them from the question bank, or import them from Anki, CSV or Moodle XML. You see which
topics the class forgets fastest.

**Classmates** can suggest cards and vote for the ones they find good, if you allow it in the block. Enough votes, or your approval, bring
a card into the deck for everybody.

**Before the exam** cards come back earlier, so that they are fresh two days ahead. During the exam you pause the deck.

<p align="center"><img src="docs/screenshots/widget.png" width="300" alt="SpaceDeck block on a course page with due and new cards, exam readiness, exam countdown and study streak"></p>

<details>
<summary><b>How does it know when?</b> It uses FSRS-5, the memory model known from Anki, and an average memory.</summary>

<br>

The curve above is what the scheduler does with the standard settings, when a card is rated *Good* each time. You choose the target
for a course; 90% is the default. A higher target means more reviews.

The weights of the model are the published defaults for everybody. They are not adjusted to your course or to one person, so take
the percentages as an estimate.

</details>

<details>
<summary><b>Who can see what?</b> Cards from mistakes are only for the learner.</summary>

<br>

They are not in the list of cards that teachers manage, and they follow the review settings of the quiz. The report on the class ranks
topics, not people, and leaves out topics that fewer than three learners have studied. Nothing is sent to other servers.

</details>

> [!NOTE]
> Removing the block from a course deletes the cards and the progress of that course. To stop for a while, pause the deck.

**Install:** Moodle 4.5 to 5.3. Upload the [ZIP](https://github.com/Fliega/moodle-block_spacedeck/releases) under *Site
administration > Plugins > Install plugins*, then add the block *SpaceDeck* to a course.

## Quality

<details>
<summary>103 unit tests, 23,928 ratings, learners in six time zones. Not tried on Safari or in the Moodle App.</summary>

<br>

| What | How much (version 1.1.0; rows marked * are from 1.0.3) |
|---|---|
| Unit tests | 103 tests with 544 checks, on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 29 scenarios with 462 steps in Chrome on Moodle 4.5 and 5.3 |
| JavaScript tests | 42 tests in Node.js 22, among them lost connections, late answers, removed cards and double clicks |
| Data * | two decks with 600 and 100 cards, 23,928 ratings, backup and two restores |
| Time zones * | learners in six time zones, from Pago Pago to Kiritimati |
| Roles * | learner, two non-editing teachers with and without a group, teacher and a person outside of the course, also with ids of other people, a wrong session key and invalid ratings |
| Outages * | cut connection, answers after 6 seconds and an ended session during a focus session |

Not tested: Safari, screen readers and the Moodle App, although there is a view for the app. Try it on your own site first; the
[test plan](https://github.com/Fliega/moodle-block_spacedeck/blob/main/docs/TEST_PLAN.md) has the cases.

</details>

---

[Settings and reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty

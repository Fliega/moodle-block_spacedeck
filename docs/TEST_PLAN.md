# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3 with PHP 8.1 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `blocks/spacedeck` (from Moodle 5.1 on `public/blocks/spacedeck`), installed under *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php blocks/spacedeck/tests/real/seed.php --students=120 --cards=600 --password=choose-one
```

The script takes about half a minute. Delete the two courses and the people `sd_...` afterwards.

## Test data

| Data | Content |
|---|---|
| Course DECK, "Cell biology A & B" | cards from quiz mistakes and the teacher, 20 new cards a day, exam in 30 days, 600 cards in five sections |
| Course DECK2 | cards of the teacher only, 100 cards |
| Cards | "Is result 1 with p<0.05 & n<30 significant?" with an answer in German, Chinese and English |
| Ratings | up to 200 cards and ten weeks for each learner, about 24,000 in total |
| Suggestions and reports | 40 waiting cards, 40 reports with "Is it n<30 or n>30?" |
| `sd_teacher`, `sd_tutor` | teachers with and without editing rights |
| `sd_s1` to `sd_s120` | learners in six time zones, from Kiritimati (UTC+14) to Pago Pago (UTC-11) |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite block_spacedeck_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_less_than_sign_without_space` | no failures |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the plugin, Node 22.15 or later | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@block_spacedeck` | all scenarios pass |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 blocks/spacedeck` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit or browser test.

## Short round

- [ ] TP-01 Open DECK as `sd_s5`. The block shows cards due and new cards for today.
- [ ] TP-02 Start *Focus session*. Space shows the answer, the keys 1 to 4 rate it. (automatic)
- [ ] TP-03 The card shows "p<0.05 & n<30" on the front and "(n<30)" on the back, nothing is cut.
- [ ] TP-04 Rate a card with Again. It comes back in the same session.
- [ ] TP-05 Close the session and open it again. It goes on with the next card, the number of due cards is lower.
- [ ] TP-06 Report a card as wrong with the note "n<30". The teacher sees the note in full under *Reports*.
- [ ] TP-07 As `sd_teacher`, open *Manage deck*. The four tabs open without an error. (automatic)
- [ ] TP-08 Add the card "x<y & z" and edit it. The text is the same after each step. (automatic)
- [ ] TP-09 Import two lines of CSV, one with "p<0.05". Both cards are complete. (automatic)
- [ ] TP-10 Put the block on the Dashboard. It lists both courses and starts one session for them. (automatic)
- [ ] TP-11 Open *Manage deck* and a session with 390 pixels width and in dark mode. Words are whole, buttons can be reached.
- [ ] TP-12 The same on Moodle 4.5, with the block, the four tabs and a session. *In the deck* is green, *Waiting* yellow, the numbers of
  the block are large and bold, and the last column of the list has no visible heading.

## Studying, as a learner

- [ ] TP-20 Limit a session to one section, then to one tag. Only those cards come. (automatic)
- [ ] TP-21 Study all new cards of the day. The next new ones come tomorrow, and the block says so.
- [ ] TP-22 Compare `sd_s1` (Kiritimati) and `sd_s2` (Pago Pago). The day, and with it the number of new cards, changes at
  midnight of the own time zone.
- [ ] TP-23 Study on the days before and after the clocks change. The streak in *Class memory* does not break. (automatic)
- [ ] TP-24 In a course with learner cards, suggest a card. Three classmates open *Vote on suggestions* and vote for it. The third
  one reads that it is in the deck now, and finds it among the new cards after loading the page again. (automatic)
- [ ] TP-26 Open *Vote on suggestions*. Vote, take the vote back and vote again. The votes of the card and the number in the block
  follow. The own card says *Your card* and has no button. No name of an author appears. (automatic)
- [ ] TP-27 Set DECK to *Teacher and learner cards*. `sd_s5` sees up to 50 of the waiting cards, others than the own ones first,
  each with "p<0.05" in full. Check at 390 pixels and in dark mode: no text is cut, every button can be reached.
- [ ] TP-28 Suggest a card with a word of 200 characters, one with a formula between `$$` and one with 2000 characters of text. All
  can be read in the window without moving the whole page sideways. A teacher's picture in such a card stays inside of it.
- [ ] TP-29 Use *Vote on suggestions* with the keyboard only: Tab to a card, Enter, Escape. The focus stays on the button after a
  vote and is back in the block at the end. A screen reader says the new number of votes. (automatic, without screen reader)
- [ ] TP-25 Fail a quiz question in DECK. The card appears after the review of the quiz shows the right answer, not before.
  (automatic)

## Keeping the deck, as teacher

- [ ] TP-30 Filter by *Waiting*, approve one suggestion, hide one and delete one. The numbers follow. (automatic)
- [ ] TP-31 Import 501 lines at once. The message says that 500 is the limit, no card is added.
- [ ] TP-32 Import lines with an empty answer. The rows are named, the others are added.
- [ ] TP-33 Turn a category of the question bank into cards twice. The second run adds none. (automatic)
- [ ] TP-34 Import a Moodle XML file with "p<0.05" in a question. (automatic)
- [ ] TP-35 Switch on the exam lockdown. Learners see that their progress is safe and get no cards. (automatic)
- [ ] TP-37 Save a list with "Zellwände; größer" in Excel as "Unicode text" and as "CSV", import both. The umlauts are right.
  (automatic)
- [ ] TP-38 Open *Waiting* in two windows. Approve a card in the first, then approve it in the second. The second says it is done,
  without an error. Repeat with deleting. (automatic)
- [ ] TP-39 Course with separate groups: a learner of group A reports a card. A teacher of group B who may not see all groups reads
  the report, but not the name. (automatic)
- [ ] TP-44 Set *Votes to add a learner card* to 0. The block has no *Vote on suggestions*, and the form for a card names only the
  teacher. Set it to 3 again: both are back. (automatic)
- [ ] TP-36 `sd_tutor` sees *Class memory*, but no buttons to change cards.

## Refused access

- [ ] TP-40 As a learner, open `manage_deck.php?courseid=...`. It refuses.
- [ ] TP-41 As a person outside of the course, call `block_spacedeck_get_queue` and `block_spacedeck_submit_review`. Both refuse.
  (automatic)
- [ ] TP-42 Call `submit_review` with the rating 9, with the card 99999999 and with a waiting card. All refuse.
- [ ] TP-43 Call `import_cards` as `sd_tutor`, and `vote_card` with a wrong session key. Both refuse.

## Failures

- [ ] TP-50 Fill in *Suggest a card*, end the session in a second tab, then send. The text stays in the form with a message.
  (automatic)
- [ ] TP-51 Switch the network off in a session and rate a card. The card stays. After the network is back the same card can
  be rated, and one rating is counted.
- [ ] TP-55 End the session in a second tab, then open *Focus session*. The reason and *Retry* appear. (automatic)
- [ ] TP-52 Slow the network down to 8 seconds per request and press 3 several times. One rating is stored.
- [ ] TP-56 Rate a card and cut the network before the reply arrives. After the network is back, rate it again: the log has one
  rating. (automatic)
- [ ] TP-57 Import the same 500 lines twice within an hour. The second run adds none and names the rows. (automatic)
- [ ] TP-53 Hide a card while a learner has it open. Rating it says that the card is not available, the session goes on.
- [ ] TP-54 Remove the block from a copy of DECK and add it again. Moodle asks first. The deck is empty, because cards, ratings and
  reports belong to the block.
- [ ] TP-58 Open a session as `sd_s5` and log out in a second tab. Rate a card: the page says that the login has ended and the card
  stays. Log in again as `sd_s5` in the second tab, come back and rate it: it counts. (automatic)
- [ ] TP-59 The same, but log in as `sd_s6` in the second tab. Nothing is rated, neither for `sd_s5` nor for `sd_s6`. (automatic)
- [ ] TP-70 Slow the network down. Choose the section "Week 2" and directly after it "Week 3". Only cards of "Week 3" come.
  (automatic)
- [ ] TP-71 Open the same new card on a phone and a computer as `sd_s7`, press Good on both at the same moment. No error, one rating.

- [ ] TP-72 Open *Vote on suggestions*. Hide one card and delete another as teacher, then vote for both. Each says that it is not
  available, the other cards still work. (automatic)
- [ ] TP-73 The same, but approve the card. The vote says that it is in the deck now.
- [ ] TP-74 Cut the network in *Vote on suggestions* and vote, then end the session in a second tab and vote. The reason stands at
  the card, and the vote can be repeated afterwards. (automatic)
- [ ] TP-75 Slow the network down and press *Vote for this card* twice. One vote is counted. (automatic)
- [ ] TP-76 Pause the deck while a learner has *Vote on suggestions* open. The next vote is refused and the cards are gone.
  (automatic)

## Copies and deletion

- [ ] TP-60 Back up DECK with user data and restore it twice as new courses. Each copy has 640 cards and all memory states and
  ratings. (automatic)
- [ ] TP-61 Export the personal data of `sd_s5`: suggested cards, memory, ratings and reports.
- [ ] TP-62 Delete the personal data of `sd_s5`. Cards of the teacher stay. (automatic)
- [ ] TP-63 Run the task "maintain decks" twice. The second run changes nothing.

## Real test

Use the data of the script with 120 learners.

1. Let `sd_s1` to `sd_s6` study at the same time for ten minutes, one from each time zone. Goal: every request below one second.
2. Meanwhile approve, hide and edit cards as `sd_teacher`. No learner gets a hidden card after that.
3. Import 500 cards during step 1.
4. End a session and cut the network once. No rating may be lost or counted twice.

Figures from version 1.0.3, Moodle 5.3 with PostgreSQL, Chrome 156, on a laptop:

| What | Measured | Limit |
|---|---|---|
| Next cards of one course, 600 cards and 24,000 ratings on the site | 0.1 to 0.2 s | 1 s |
| Storing a rating | 0.1 s | 1 s |
| *Manage deck*, any tab | 1.0 to 1.4 s until the page is ready | 5 s |
| Backup and restore with 640 cards and 24,000 ratings | 11.9 s and 9.9 s | 60 s |

## Tracing a problem

- No cards: look at the exam lockdown, the number of new cards a day and the time zone in the profile.
- A quiz mistake is missing: compare the threshold with the marks and look at the review options of the quiz. The task
  "maintain decks" writes waiting ones.
- The Dashboard shows no block: another plugin may replace the Dashboard page. Study Hub does so.
- Tables: `block_spacedeck_cards` holds the cards, `block_spacedeck_state` the memory of each learner, `block_spacedeck_logs`
  the ratings.
- A report needs the versions of Moodle, plugin and browser, the theme, the mode of the deck, the time zone and the browser
  console.

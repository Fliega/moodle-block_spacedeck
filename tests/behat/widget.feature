@block @block_spacedeck @javascript
Feature: Review cards from the SpaceDeck sidebar block
  In order to keep what I learned
  As a learner
  I need to review the cards that are due straight from the course page

  Background:
    Given the following "courses" exist:
      | fullname | shortname | format |
      | Biology  | BIO1      | topics |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO1   | editingteacher |
      | student1 | BIO1   | student        |
    And the following "block_spacedeck > decks" exist:
      | course | deckmode |
      | BIO1   | curated  |
    And the following "block_spacedeck > cards" exist:
      | course | fronthtml                  | backhtml                 | creator  |
      | BIO1   | Powerhouse of the cell?    | The mitochondrion        | teacher1 |
      | BIO1   | Where does photosynthesis? | In the chloroplast       | teacher1 |

  Scenario: A learner reviews the new cards inline and the counters follow
    Given I am on the "BIO1" "Course" page logged in as "student1"
    Then I should see "2" in the "[data-region='count-new']" "css_element"
    And I should see "Review now" in the "SpaceDeck Mastery" "block"
    When I click on "Review now" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Powerhouse of the cell?" in the "SpaceDeck Mastery" "block"
    And "Good" "button" in the "SpaceDeck Mastery" "block" should not be visible
    When I click on "Show answer" "button" in the "SpaceDeck Mastery" "block"
    Then "Good" "button" in the "SpaceDeck Mastery" "block" should be visible
    And I should see "The mitochondrion" in the "SpaceDeck Mastery" "block"
    When I click on "Good" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Where does photosynthesis?" in the "SpaceDeck Mastery" "block"
    And I should see "1" in the "[data-region='count-new']" "css_element"
    When I click on "Show answer" "button" in the "SpaceDeck Mastery" "block"
    And I click on "Again" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "All done for now" in the "SpaceDeck Mastery" "block"
    And I should see "Cards reviewed: 2. To repeat soon: 1." in the "SpaceDeck Mastery" "block"
    And I should see "0" in the "[data-region='count-new']" "css_element"

  Scenario: A learner reports a problem with a card from the sidebar
    Given I am on the "BIO1" "Course" page logged in as "student1"
    And I click on "Review now" "button" in the "SpaceDeck Mastery" "block"
    When I click on "Report a problem" "button" in the "SpaceDeck Mastery" "block"
    And I set the field "What is wrong?" to "Wrong answer"
    And I set the field "Note for your teacher (optional)" to "It is the nucleus, surely?"
    And I click on "Send report" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Thanks. Your teacher will see the report."
    And I log out
    And I am on the "BIO1" "Course" page logged in as "teacher1"
    And I should see "Open reports: 1" in the "SpaceDeck Mastery" "block"
    And I am on the "BIO1" "block_spacedeck > Reports" page
    And I should see "Powerhouse of the cell?"
    And I should see "It is the nucleus, surely?"
    When I click on "Close report" "button"
    Then I should see "Reports closed."
    And I should see "No open reports."

  Scenario: Teachers see the deck mode and the link to the deck page
    When I am on the "BIO1" "Course" page logged in as "teacher1"
    Then I should see "Deck: Teacher cards only" in the "SpaceDeck Mastery" "block"
    And I click on "Manage deck" "link" in the "SpaceDeck Mastery" "block"
    And I should see "Powerhouse of the cell?"
    And I should see "Where does photosynthesis?"

  Scenario: A paused deck tells learners their progress is safe
    Given the following "courses" exist:
      | fullname | shortname |
      | Chemistry | CHEM1    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CHEM1  | editingteacher |
      | student1 | CHEM1  | student        |
    And the following "block_spacedeck > decks" exist:
      | course | deckmode | freezenow |
      | CHEM1  | curated  | 1         |
    And the following "block_spacedeck > cards" exist:
      | course | fronthtml   | backhtml | creator  |
      | CHEM1  | Symbol of gold? | Au   | teacher1 |
    When I am on the "CHEM1" "Course" page logged in as "student1"
    Then I should see "The deck is paused for an exam." in the "SpaceDeck Mastery" "block"
    And "Review now" "button" should not exist in the "SpaceDeck Mastery" "block"
    And I am on the "CHEM1" "Course" page logged in as "teacher1"
    And I should see "The deck is paused for learners" in the "SpaceDeck Mastery" "block"

  Scenario: Learners without cards are told they are up to date
    Given the following "courses" exist:
      | fullname | shortname |
      | Empty    | EMPTY1    |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | EMPTY1 | student |
    And the following "block_spacedeck > decks" exist:
      | course |
      | EMPTY1 |
    When I am on the "EMPTY1" "Course" page logged in as "student1"
    Then I should see "You are up to date." in the "SpaceDeck Mastery" "block"
    And "Review now" "button" should not exist in the "SpaceDeck Mastery" "block"

@block @block_spacedeck @javascript
Feature: Review cards from every course on the Dashboard
  In order to keep up with all my courses in one place
  As a learner
  I need the SpaceDeck block on my Dashboard to gather the cards due in each course

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO1      |
      | History  | HIS1      |
      | Spanish  | ES1       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO1   | editingteacher |
      | student1 | BIO1   | student        |
      | student1 | HIS1   | student        |
    And the following "block_spacedeck > decks" exist:
      | course | deckmode |
      | BIO1   | curated  |
      | HIS1   | curated  |
      | ES1    | curated  |
    And the following "block_spacedeck > cards" exist:
      | course | fronthtml               | backhtml          | creator  |
      | BIO1   | Powerhouse of the cell? | The mitochondrion | teacher1 |
      | BIO1   | Unit of heredity?       | The gene          | teacher1 |
      | HIS1   | Battle of Hastings?     | 1066              | teacher1 |
      | ES1    | el perro                | the dog           | teacher1 |
    And the following "block_spacedeck > memory states" exist:
      | card                    | user     | nextdue       |
      | Powerhouse of the cell? | student1 | ##yesterday## |
      | Unit of heredity?       | student1 | ##yesterday## |
      | Battle of Hastings?     | student1 | ##yesterday## |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | spacedeck | System       | 1         | my-index        | side-pre      |

  Scenario: The Dashboard lists the courses with cards due and reviews them in one session
    Given I log in as "student1"
    When I follow "Dashboard"
    Then I should see "Cards due across your courses: 3" in the "SpaceDeck Mastery" "block"
    And I should see "2" in the "Biology" "list_item"
    And I should see "1" in the "History" "list_item"
    And I should not see "Spanish" in the "SpaceDeck Mastery" "block"
    When I click on "Review now" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Powerhouse of the cell?" in the "SpaceDeck Mastery" "block"
    And I should see "Biology" in the "[data-region='player']" "css_element"
    And I click on "Show answer" "button" in the "SpaceDeck Mastery" "block"
    And I click on "Good" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Unit of heredity?" in the "SpaceDeck Mastery" "block"
    And I click on "Show answer" "button" in the "SpaceDeck Mastery" "block"
    And I click on "Good" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Battle of Hastings?" in the "SpaceDeck Mastery" "block"
    And I should see "History" in the "[data-region='player']" "css_element"
    And I click on "Show answer" "button" in the "SpaceDeck Mastery" "block"
    And I click on "Good" "button" in the "SpaceDeck Mastery" "block"
    And I should see "All done for now" in the "SpaceDeck Mastery" "block"
    And I reload the page
    And I should see "Nothing to review today." in the "SpaceDeck Mastery" "block"

  Scenario: The Dashboard focus session has no section or tag filter
    Given I log in as "student1"
    And I follow "Dashboard"
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Powerhouse of the cell?" in the "Focus session" "dialogue"
    And "Study only" "field" should not exist in the "Focus session" "dialogue"
    And "Tag" "field" should not exist in the "Focus session" "dialogue"

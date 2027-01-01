@block @block_spacedeck @javascript
Feature: Vote on the cards classmates have suggested
  In order to get the good cards of my classmates into the course deck
  As a learner
  I need to see the waiting suggestions and vote for them

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | History  | HIS1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | Teacher  |
      | student1 | Sam       | Student  |
      | student2 | Ann       | Author   |
      | student3 | Vera      | Voter    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | HIS1   | editingteacher |
      | student1 | HIS1   | student        |
      | student2 | HIS1   | student        |
      | student3 | HIS1   | student        |
    And the following "block_spacedeck > decks" exist:
      | course | deckmode      |
      | HIS1   | collaborative |
    And the following "block_spacedeck > cards" exist:
      | course | fronthtml                | backhtml        | tags | creator  | source  | status  |
      | HIS1   | Fall of the Berlin Wall? | 1989            | Cold War | student2 | student | pending |
      | HIS1   | First emperor of Rome?   | Augustus        | Rome | student1 | student | pending |
    And the following config values are set as admin:
      | promotevotes | 2 | block_spacedeck |

  @accessibility
  Scenario: Two classmates bring a card into the deck
    Given I am on the "HIS1" "Course" page logged in as "student1"
    When I click on "Vote on suggestions" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Votes needed: 2." in the "Vote on suggestions" "dialogue"
    And I should see "1989" in the "Vote on suggestions" "dialogue"
    And I should not see "Ann" in the "Vote on suggestions" "dialogue"
    And I should see "Your card" in the "First emperor of Rome?" "block_spacedeck > Suggestion"
    And "Vote for this card" "button" should not exist in the "First emperor of Rome?" "block_spacedeck > Suggestion"
    And the page should meet accessibility standards
    When I click on "Vote for this card" "button" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    Then I should see "Votes: 1 of 2" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I click on "Take my vote back" "button" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I should see "Votes: 0 of 2" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I click on "Vote for this card" "button" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I should see "Votes: 1 of 2" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I log out
    And I am on the "HIS1" "Course" page logged in as "student3"
    And I click on "Vote on suggestions" "button" in the "SpaceDeck Mastery" "block"
    When I click on "Vote for this card" "button" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    Then I should see "This card is in the course deck now." in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And "button" "css_element" should not exist in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I am on the "HIS1" "Course" page
    And I click on "Review now" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Fall of the Berlin Wall?" in the "SpaceDeck Mastery" "block"

  Scenario: A learner votes with the keyboard
    Given I am on the "HIS1" "Course" page logged in as "student3"
    And I click on "Vote on suggestions" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Fall of the Berlin Wall?" in the "Vote on suggestions" "dialogue"
    When I focus the vote button of the suggestion "Fall of the Berlin Wall?"
    And I press the enter key
    Then I should see "Votes: 1 of 2" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And the vote button of the suggestion "Fall of the Berlin Wall?" should have the focus
    And I press the escape key
    And "Vote on suggestions" "dialogue" should not exist

  Scenario: The teacher hides one card and deletes another while a learner looks at them
    Given I am on the "HIS1" "Course" page logged in as "student3"
    And I click on "Vote on suggestions" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Fall of the Berlin Wall?" in the "Vote on suggestions" "dialogue"
    And another teacher uses "hide" on the card "Fall of the Berlin Wall?" of the SpaceDeck deck
    And another teacher uses "delete" on the card "First emperor of Rome?" of the SpaceDeck deck
    When I click on "Vote for this card" "button" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I click on "Vote for this card" "button" in the "First emperor of Rome?" "block_spacedeck > Suggestion"
    Then I should see "This card is not available." in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And I should see "This card is not available." in the "First emperor of Rome?" "block_spacedeck > Suggestion"
    And I am on the "HIS1" "Course" page
    And I click on "Vote on suggestions" "button" in the "SpaceDeck Mastery" "block"
    And I should see "No cards of classmates are waiting for votes." in the "Vote on suggestions" "dialogue"

  Scenario: A learner whose login has ended is told so at the card
    Given I am on the "HIS1" "Course" page logged in as "student3"
    And I click on "Vote on suggestions" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Fall of the Berlin Wall?" in the "Vote on suggestions" "dialogue"
    And the session of "student3" ends beside the SpaceDeck block
    When I click on "Vote for this card" "button" in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    Then I should see "Your login has ended." in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"
    And "Vote for this card" "button" should exist in the "Fall of the Berlin Wall?" "block_spacedeck > Suggestion"

  Scenario: Where only teachers approve cards, learners are not asked for votes
    Given the following config values are set as admin:
      | promotevotes | 0 | block_spacedeck |
    When I am on the "HIS1" "Course" page logged in as "student3"
    Then "Vote on suggestions" "button" should not exist
    And I click on "Suggest a card" "button" in the "SpaceDeck Mastery" "block"
    And I should see "Your card joins the course deck once your teacher approves it." in the "Suggest a card" "dialogue"
    And I should not see "classmates" in the "Suggest a card" "dialogue"

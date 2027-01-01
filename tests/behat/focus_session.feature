@block @block_spacedeck @javascript
Feature: Study in a SpaceDeck focus session with the keyboard
  In order to review without distraction
  As a learner
  I need a focus session I can drive with the keyboard

  Background:
    Given the following "courses" exist:
      | fullname | shortname | format | numsections |
      | Spanish  | ES1       | topics | 2           |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | ES1    | editingteacher |
      | student1 | ES1    | student        |
    And the following "block_spacedeck > decks" exist:
      | course | deckmode |
      | ES1    | curated  |
    And the following "block_spacedeck > cards" exist:
      | course | fronthtml | backhtml  | creator  | section | sectionname | tags          |
      | ES1    | el perro  | the dog   | teacher1 | 1       | Animals     | Nouns,Pets    |
      | ES1    | el gato   | the cat   | teacher1 | 1       | Animals     | Nouns,Pets    |
      | ES1    | la casa   | the house | teacher1 | 2       | Places      | Nouns,Home    |

  Scenario: Space flips the card, number keys rate it
    Given I am on the "ES1" "Course" page logged in as "student1"
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "el perro" in the "Focus session" "dialogue"
    And "Good" "button" in the "Focus session" "dialogue" should not be visible
    When I type " "
    Then "Good" "button" in the "Focus session" "dialogue" should be visible
    And I should see "the dog" in the "Focus session" "dialogue"
    When I type "3"
    Then I should see "el gato" in the "Focus session" "dialogue"
    When I press the enter key
    Then I should see "the cat" in the "Focus session" "dialogue"
    When I type "4"
    Then I should see "la casa" in the "Focus session" "dialogue"
    And I type " "
    And I type "1"
    And I should see "All done for now" in the "Focus session" "dialogue"
    And I should see "Cards reviewed: 3. To repeat soon: 1." in the "Focus session" "dialogue"

  Scenario: Number keys do nothing until the answer is shown
    Given I am on the "ES1" "Course" page logged in as "student1"
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    And I should see "el perro" in the "Focus session" "dialogue"
    And I type "3"
    Then I should see "el perro" in the "Focus session" "dialogue"
    And I should see "Left: 3" in the "Focus session" "dialogue"
    And "Good" "button" in the "Focus session" "dialogue" should not be visible

  Scenario: E opens the report form and typing in it does not rate the card
    Given I am on the "ES1" "Course" page logged in as "student1"
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    And I should see "el perro" in the "Focus session" "dialogue"
    And I type "e"
    Then "What is wrong?" "field" in the "Focus session" "dialogue" should be visible
    And I set the field "Note for your teacher (optional)" in the "Focus session" "dialogue" to "Typo 1 2 3"
    And I should see "el perro" in the "Focus session" "dialogue"
    And I click on "Send report" "button" in the "Focus session" "dialogue"
    And I should see "Thanks. Your teacher will see the report."
    And "What is wrong?" "field" in the "Focus session" "dialogue" should not be visible

  Scenario: The section filter limits the session to one section
    Given I am on the "ES1" "Course" page logged in as "student1"
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    And I should see "el perro" in the "Focus session" "dialogue"
    And I set the field "Study only" to "Places"
    Then I should see "la casa" in the "Focus session" "dialogue"
    And I type " "
    And I type "3"
    And I should see "All done for now" in the "Focus session" "dialogue"
    And I should see "Cards reviewed: 1. To repeat soon: 0." in the "Focus session" "dialogue"

  Scenario: The tag filter limits the session to one tag
    Given I am on the "ES1" "Course" page logged in as "student1"
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    And I should see "el perro" in the "Focus session" "dialogue"
    And I set the field "Tag" to "Home"
    Then I should see "la casa" in the "Focus session" "dialogue"
    And I type " "
    And I type "3"
    And I should see "All done for now" in the "Focus session" "dialogue"
    And I set the field "Tag" to "Pets"
    And I should see "el perro" in the "Focus session" "dialogue"
    And I set the field "Study only" to "Places"
    And I should see "All done for now" in the "Focus session" "dialogue"

  Scenario: The session says why no cards come and offers to try again
    Given I am on the "ES1" "Course" page logged in as "student1"
    And the session of "student1" ends beside the SpaceDeck block
    When I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    Then I should see "Your login has ended." in the "Focus session" "dialogue"
    And I should see "Retry" in the "Focus session" "dialogue"

  Scenario: A card that the teacher removes during the session is left out, and the session goes on
    Given I am on the "ES1" "Course" page logged in as "student1"
    And I click on "Focus session" "button" in the "SpaceDeck Mastery" "block"
    And I should see "el perro" in the "Focus session" "dialogue"
    When another teacher uses "delete" on the card "el perro" of the SpaceDeck deck
    And I type " "
    And I type "3"
    Then I should see "el gato" in the "Focus session" "dialogue"
    And I should not see "el perro" in the "Focus session" "dialogue"
    And I type " "
    And I type "3"
    And I should see "la casa" in the "Focus session" "dialogue"
    And I type " "
    And I type "3"
    And I should see "Cards reviewed: 2." in the "Focus session" "dialogue"

@block @block_spacedeck @javascript
Feature: Manage the SpaceDeck course deck
  In order to keep the deck useful
  As a teacher
  I need to add, approve, hide, delete and import cards and read the class memory report

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | History  | HIS1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | HIS1   | editingteacher |
      | student1 | HIS1   | student        |
    And the following "block_spacedeck > decks" exist:
      | course | deckmode      |
      | HIS1   | collaborative |
    And the following "block_spacedeck > cards" exist:
      | course | fronthtml               | backhtml       | creator  | source  | status  |
      | HIS1   | Battle of Hastings?     | 1066           | teacher1 | curated | active  |
      | HIS1   | Fall of the Berlin Wall? | 1989          | student1 | student | pending |

  Scenario: The deck page tabs show cards, reports, import and class memory
    When I am on the "HIS1" "block_spacedeck > Manage deck" page logged in as "teacher1"
    Then I should see "Deck: Teacher and learner cards"
    And I should see "Battle of Hastings?"
    And I should see "Fall of the Berlin Wall?"
    And I click on "Reports" "link" in the "[data-region='spacedeck-manage'] .nav-tabs" "css_element"
    And I should see "No open reports."
    And I click on "Import" "link" in the "[data-region='spacedeck-manage'] .nav-tabs" "css_element"
    And I should see "one card per line"
    And I should see "From the question bank"
    And I click on "Class memory" "link" in the "[data-region='spacedeck-manage'] .nav-tabs" "css_element"
    And I should see "Not enough reviews yet."

  Scenario: A teacher approves a learner suggestion and filters by status
    Given I am on the "HIS1" "block_spacedeck > Manage deck" page logged in as "teacher1"
    When I click on "Waiting" "link" in the "[aria-label='Filter cards by status']" "css_element"
    Then I should see "Fall of the Berlin Wall?"
    And I should not see "Battle of Hastings?"
    When I click on "Approve" "button" in the "Fall of the Berlin Wall?" "table_row"
    Then I should see "Card approved. It is now part of the course deck."
    And I should see "No cards here yet."
    And I click on "In the deck" "link" in the "[aria-label='Filter cards by status']" "css_element"
    And I should see "Fall of the Berlin Wall?"

  Scenario: A teacher adds, hides and deletes a card
    Given I am on the "HIS1" "block_spacedeck > Manage deck" page logged in as "teacher1"
    When I click on "Add a card" "link"
    And I set the following fields to these values:
      | Prompt side | Signing of Magna Carta? |
      | Answer side | 1215                    |
      | Tags        | Medieval                |
    And I press "Add a card"
    Then I should see "Card added."
    And I should see "Signing of Magna Carta?"
    When I click on "Hide" "button" in the "Signing of Magna Carta?" "table_row"
    Then I should see "Card hidden."
    When I click on "Delete" "button" in the "Battle of Hastings?" "table_row"
    And I click on "Delete" "button" in the "Delete card" "dialogue"
    Then I should see "Card deleted."
    And I should not see "Battle of Hastings?"

  Scenario: A teacher imports cards from pasted CSV
    Given I am on the "HIS1" "block_spacedeck > Import" page logged in as "teacher1"
    When I set the field "Cards" to multiline:
      """
      front,back,tags
      Start of the French Revolution?,1789,Modern
      Moon landing?,1969,Modern
      """
    And I press "Import cards"
    Then I should see "Cards added: 2. Rows skipped: 0."
    And I click on "View cards" "link" in the "[data-region='import-form']" "css_element"
    And I should see "Start of the French Revolution?"
    And I should see "Moon landing?"

  Scenario: A teacher turns question bank questions into cards
    Given the following "activities" exist:
      | activity | name       | course | idnumber |
      | quiz     | Dates quiz | HIS1   | quiz1    |
    And the following "question categories" exist:
      | contextlevel    | reference | name        |
      | Activity module | quiz1     | Dates bank  |
    And the following "questions" exist:
      | questioncategory | qtype     | name          | questiontext                     |
      | Dates bank       | truefalse | Armistice     | The First World War ended in 1918. |
      | Dates bank       | essay     | Essay on Rome | Why did Rome fall?               |
    And I am on the "HIS1" "block_spacedeck > Import" page logged in as "teacher1"
    When I set the field "Question category" to "Dates bank (2)"
    And I set the field "Tags for the new cards" to "Dates"
    And I press "Turn questions into cards"
    Then I should see "Cards added: 1. Already in the deck: 0. Skipped: 1."
    And I should see "Essay on Rome"
    And I press "Turn questions into cards"
    And I should see "Cards added: 0. Already in the deck: 1. Skipped: 1."
    And I click on "View cards" "link" in the "[data-region='qbank-form']" "css_element"
    And I should see "The First World War ended in 1918." in the "The First World War ended in 1918." "table_row"
    And I should see "Dates" in the "The First World War ended in 1918." "table_row"

  Scenario: A teacher imports a pasted Moodle XML question file
    Given I am on the "HIS1" "block_spacedeck > Import" page logged in as "teacher1"
    When I set the field "Format" to "Moodle XML questions"
    And I set the field "Cards" to multiline:
      """
      <?xml version="1.0" encoding="UTF-8"?>
      <quiz>
        <question type="shortanswer">
          <name><text>Rome</text></name>
          <questiontext format="html"><text>Founding year of Rome?</text></questiontext>
          <answer fraction="100"><text>753 BC</text></answer>
        </question>
      </quiz>
      """
    And I press "Import cards"
    Then I should see "Cards added: 1. Rows skipped: 0."
    And I click on "View cards" "link" in the "[data-region='import-form']" "css_element"
    And I should see "753 BC" in the "Founding year of Rome?" "table_row"

  Scenario: A learner suggests a card that waits for the teacher
    Given I am on the "HIS1" "Course" page logged in as "student1"
    And "Manage deck" "link" should not exist
    When I click on "Suggest a card" "button" in the "SpaceDeck Mastery" "block"
    And I set the following fields in the "Suggest a card" "dialogue" to these values:
      | Prompt side | Year of the Treaty of Westphalia? |
      | Answer side | 1648                              |
    And I click on "Suggest" "button" in the "Suggest a card" "dialogue"
    Then I should see "Thanks. Your card is waiting for approval."
    And I log out
    And I am on the "HIS1" "block_spacedeck > Manage deck" page logged in as "teacher1"
    And I click on "Waiting" "link" in the "[aria-label='Filter cards by status']" "css_element"
    And I should see "Year of the Treaty of Westphalia?"

  @javascript
  Scenario: A suggestion stays in the form when the session has ended
    Given I am on the "HIS1" "Course" page logged in as "student1"
    And I click on "Suggest a card" "button" in the "SpaceDeck Mastery" "block"
    And I set the following fields in the "Suggest a card" "dialogue" to these values:
      | Prompt side | A long question |
      | Answer side | A long answer   |
    And the session of "student1" ends beside the SpaceDeck block
    When I click on "Suggest" "button" in the "Suggest a card" "dialogue"
    Then I should see "Your login has ended." in the "Suggest a card" "dialogue"
    And the field "Prompt side" in the "Suggest a card" "dialogue" matches value "A long question"

  Scenario: After a long break a teacher logs in and is back at the form of the same card
    Given the following "users" exist:
      | username          | password          | firstname | lastname  |
      | marybrindlewood   | marybrindlewood   | Mary      | Brindle   |
    And the following "course enrolments" exist:
      | user            | course | role           |
      | marybrindlewood | HIS1   | editingteacher |
    And I am on the "HIS1" "block_spacedeck > Manage deck" page logged in as "marybrindlewood"
    And I click on "Edit" "link" in the "Battle of Hastings?" "table_row"
    And I set the field "Tags" to "Too late"
    When the session of "marybrindlewood" ends beside the SpaceDeck block
    And I press "Save changes"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    Then the field "Answer side" matches value "1066"
    And the field "Tags" matches value ""
    And I set the field "Tags" to "p<0.05, A & B"
    And I press "Save changes"
    And I should see "p<0.05" in the "Battle of Hastings?" "table_row"
    And I should see "A & B" in the "Battle of Hastings?" "table_row"

  Scenario: Approving a card that another teacher has just approved is no error
    Given I am on the "HIS1" "block_spacedeck > Manage deck" page logged in as "teacher1"
    When another teacher uses "approve" on the card "Fall of the Berlin Wall?" of the SpaceDeck deck
    And I click on "Approve" "button" in the "Fall of the Berlin Wall?" "table_row"
    Then I should see "Card approved. It is now part of the course deck."

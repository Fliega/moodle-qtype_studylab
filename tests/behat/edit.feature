@qtype @qtype_studylab @javascript
Feature: Create a study design question
  In order to ask students to plan a study
  As a teacher
  I need to choose a template, change details and check how the question behaves

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Terry     | Teacher  |
    And the following "courses" exist:
      | fullname | shortname |
      | Methods  | M1        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | M1     | editingteacher |
    And the following "activities" exist:
      | activity | name | course | idnumber |
      | quiz     | Quiz | M1     | quiz     |
    And the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | quiz      | Tests |

  Scenario: The first template can be saved without changing anything
    Given I am on the "Quiz" "mod_quiz > question bank" page logged in as "teacher"
    When I press "Create a new question ..."
    And I set the field "Design a study" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    Then the field "Question name" matches value "Blood pressure tablet"
    And I press "id_submitbutton"
    And I should see "Blood pressure tablet"

  Scenario: The weights of the parts stay when a question is edited again
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template      |
      | Tests            | studylab | Study | bloodpressure |
    And I am on the "Study" "core_question > edit" page logged in as "teacher"
    And I expand all fieldsets
    And I set the field "Question name" to "Edited study"
    And I set the field "weights[fair]" to "60"
    And I set the field "weights[weak]" to "0"
    And I press "id_submitbutton"
    When I am on the "Edited study" "core_question > edit" page
    Then the field "weights[fair]" matches value "60"
    And the field "weights[weak]" matches value "0"
    And the field "weights[people]" matches value "15"

  Scenario: An own question text is not replaced by a template without asking
    Given I am on the "Quiz" "mod_quiz > question bank" page logged in as "teacher"
    And I press "Create a new question ..."
    And I set the field "Design a study" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    When I set the field "Template" to "New web page"
    Then the field "Question name" matches value "New web page"
    And I set the field "Question name" to "My own study"
    And I set the field "Template" to "Coffee and concentration"
    And I click on "Cancel" "button" in the "Template" "dialogue"
    And the field "Question name" matches value "My own study"
    And the field "Template" matches value "New web page"

  Scenario: A teacher takes another template, checks it and changes the effect
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template      |
      | Tests            | studylab | Study | bloodpressure |
    And I am on the "Study" "core_question > edit" page logged in as "teacher"
    When I set the field "Template" to "New web page"
    And I click on "Use this template" "button" in the "Template" "dialogue"
    Then the field "Question name" matches value "New web page"
    And I click on "Check this study" "button"
    And I should see "Best plan within the budget"
    And I click on "Change details" "text"
    And I set the field "Smallest difference that matters" to "0"
    And I click on "Check this study" "button"
    And I should see "The smallest difference that matters must be above 0."
    And I press "id_submitbutton"
    And I should see "The smallest difference that matters must be above 0." in the "#fitem_id_definition" "css_element"
    And I set the field "Smallest difference that matters" to "9"
    And I press "id_submitbutton"
    And I am on the "New web page" "core_question > preview" page
    And I should see "Start planning"

  Scenario: A weight with a comma gets a message, and the study is not replaced without asking afterwards
    Given I am on the "Quiz" "mod_quiz > question bank" page logged in as "teacher"
    And I press "Create a new question ..."
    And I set the field "Design a study" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I click on "Change details" "text"
    And I set the field "Smallest difference that matters" to "7"
    And I expand all fieldsets
    And I set the field "weights[people]" to "1,5"
    When I press "id_submitbutton"
    Then I should see "Weights are whole numbers from 0 to 100"
    And the field "weights[people]" matches value "1,5"
    And I set the field "Template" to "Coffee and concentration"
    And I click on "Cancel" "button" in the "Template" "dialogue"
    And I click on "Change details" "text"
    And the field "Smallest difference that matters" matches value "7"
    And I set the field "weights[people]" to "20"
    And I press "id_submitbutton"
    And I am on the "Blood pressure tablet" "core_question > edit" page
    And the field "weights[people]" matches value "20"

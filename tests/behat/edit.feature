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

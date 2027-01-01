@qtype @qtype_studylab @javascript
Feature: Plan a study, run it and draw a conclusion
  In order to learn how studies work
  As a student
  I need to plan a study step by step and see what comes out

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student  | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Methods  | M1        |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | M1     | student |
    And the following "activities" exist:
      | activity | name | course | idnumber | preferredbehaviour |
      | quiz     | Quiz | M1     | quiz     | deferredfeedback   |
    And the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | quiz      | Tests |

  @accessibility
  Scenario: A student runs a study, submits it and sees the truth in the review
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template      |
      | Tests            | studylab | Study | bloodpressure |
    And quiz "Quiz" contains the following questions:
      | question | page |
      | Study    | 1    |
    And I am on the "Quiz" "mod_quiz > View" page logged in as "student"
    When I press "Attempt quiz"
    Then I should see "Does a new tablet lower blood pressure?"
    And the ".qtstl-workspace" "css_element" should meet accessibility standards
    And I press "Start planning"
    And I should see "Choice 1 of"
    # Going on without a choice explains what is missing.
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I should see "Choose one to go on"
    And I click on "Chance decides" "button"
    And I should see "A draw decides which people get the tablet."
    And the ".qtstl-workspace" "css_element" should meet accessibility standards
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Something that seems the same" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Nobody knows until the end" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Draw names from the town register" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Blood pressure a year ago" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I should see "How many people take part?"
    And I should see "coins left"
    # A click in the middle of the slider asks for more people than the budget allows.
    And I click on ".qtstl-slider" "css_element"
    And I should see "coins too many" in the "[data-qtstl-budget]" "css_element"
    And I click on "My plan is ready" "button"
    And I should see "coins too many" in the ".qtstl-message" "css_element"
    And I click on ".qtstl-slider" "css_element"
    And I press the home key
    And I should see "10" in the ".qtstl-number" "css_element"
    And I should see "coins left"
    And I click on "My plan is ready" "button"
    And I click on "Run my study" "button"
    And I should see "Here is what happened"
    And I click on "Compare the two groups" "button"
    And I should see "Difference:"
    And I click on "Compare, keeping something equal" "button"
    And I click on "Blood pressure a year ago" "button" in the ".qtstl-equals" "css_element"
    And I should see "Difference:"
    And the ".qtstl-workspace" "css_element" should meet accessibility standards
    And I click on "Draw my conclusion" "button"
    And I click on "The best estimate is" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I should see "What does your study show?"
    And the ".qtstl-workspace" "css_element" should meet accessibility standards
    And I click on "There is a difference, and it is large enough to matter" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "The difference comes from the tablet" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "To the whole population" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Too few people" "button"
    And I click on "None of these" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I should see "You are done"
    # The work is still there after leaving the page.
    And I press "Finish attempt ..."
    And I should see "Answer saved"
    And I press "Return to attempt"
    And I should see "Your result"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "In truth, the tablet changes the outcome by"
    And I should see "Comparisons looked at"
    And I should see "None of these" in the ".qtstl-review" "css_element"
    And the ".qtstl-truth" "css_element" should meet accessibility standards

  Scenario: Impossible choices give a reason, and a second study can be run
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Tests            | studylab | Study | smoking  |
    And quiz "Quiz" contains the following questions:
      | question | page |
      | Study    | 1    |
    And I am on the "Quiz" "mod_quiz > View" page logged in as "student"
    When I press "Attempt quiz"
    And I press "Start planning"
    And I click on "Chance decides" "button"
    Then I should see "Not possible:" in the ".qtstl-message" "css_element"
    And I click on "You do not decide it" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I should see "Choose one to go on"
    And I click on ".qtstl-card" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "My plan is ready" "button"
    And I click on "Run my study" "button"
    And I should see "Here is what happened"
    And I click on "Draw my conclusion" "button"
    And I should see "Choose one to go on"
    And I click on "Compare, keeping something equal" "button"
    And I should see "You recorded nothing you could keep equal."
    And I click on "Plan another study" "button"
    And I should see "Choice 1 of"

  Scenario: A page beside the one where another study was run says that it is outdated
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Tests            | studylab | Study | smoking  |
    And quiz "Quiz" contains the following questions:
      | question | page |
      | Study    | 1    |
    And I am on the "Quiz" "mod_quiz > View" page logged in as "student"
    And I press "Attempt quiz"
    And I press "Start planning"
    And I click on "You do not decide it" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on ".qtstl-card" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "My plan is ready" "button"
    And I click on "Run my study" "button"
    And I click on ".qtstl-card" "css_element"
    And I click on "Draw my conclusion" "button"
    # The first choice asks the server whether this is still the latest study.
    And I click on ".qtstl-card" "css_element"
    And I should not see "Another study was run for this question"
    When I open the study design question in a window beside this one
    And I click on "Plan another study" "button"
    And I click on "You do not decide it" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on ".qtstl-card" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "My plan is ready" "button"
    And I click on "Run my study" "button"
    And I should see "Here is what happened"
    And I go back to the first window with the study design question
    And I click on ".qtstl-card + .qtstl-card" "css_element"
    Then I should see "Another study was run for this question"

  Scenario: A comparison that is chosen only half is still there after leaving the page
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template  |
      | Tests            | studylab | Study | announced |
    And quiz "Quiz" contains the following questions:
      | question | page |
      | Study    | 1    |
    And I am on the "Quiz" "mod_quiz > View" page logged in as "student"
    And I press "Attempt quiz"
    And I press "Start planning"
    And I click on "Chance decides" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Something that seems the same" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Nobody knows until the end" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Draw names from the town register" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Blood pressure a year ago" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on ".qtstl-slider" "css_element"
    And I press the home key
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I should see "How will you compare later?"
    When I click on "Compare, keeping something equal" "button"
    And I press "Finish attempt ..."
    And I press "Return to attempt"
    Then I should see "How will you compare later?"
    And I should see "What should be kept equal?"
    And I click on "Blood pressure a year ago" "button" in the ".qtstl-equals" "css_element"
    And I click on "My plan is ready" "button"
    And I click on "Run my study" "button"
    # The same after the study was run, first without and then with a conclusion.
    And I click on "Compare, keeping something equal" "button"
    And I press "Finish attempt ..."
    And I press "Return to attempt"
    And I should see "What should be kept equal?"
    And I click on "Compare the two groups" "button"
    And I should see "Difference:"
    And I click on "Draw my conclusion" "button"
    And I click on "The best estimate is" "button"
    And I click on "Back" "button" in the ".qtstl-nav" "css_element"
    And I click on "Compare, keeping something equal" "button"
    And I press "Finish attempt ..."
    And I press "Return to attempt"
    And I should see "What should be kept equal?"
    And I click on "Blood pressure a year ago" "button" in the ".qtstl-equals" "css_element"
    And I should see "Difference:"
    And I click on "Draw my conclusion" "button"
    And "button[aria-pressed='true']" "css_element" should exist in the ".qtstl-box" "css_element"

  Scenario: After a new login in another window the plan can still be run and handed in
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Tests            | studylab | Study | smoking  |
    And quiz "Quiz" contains the following questions:
      | question | page |
      | Study    | 1    |
    And I am on the "Quiz" "mod_quiz > View" page logged in as "student"
    And I press "Attempt quiz"
    And I press "Start planning"
    And I click on "You do not decide it" "button"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on ".qtstl-card" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "Next" "button" in the ".qtstl-nav" "css_element"
    And I click on "My plan is ready" "button"
    And I open the study design question in a window beside this one
    And I log out
    And I go back to the first window with the study design question
    When I click on "Run my study" "button"
    Then I should see "Your session has ended" in the ".qtstl-message" "css_element"
    And I go on in the window beside this one
    And I log in as "student"
    And I go back to the first window with the study design question
    And I click on "Run my study" "button"
    And I should see "Here is what happened"
    And I press "Finish attempt ..."
    And I should see "Incomplete answer"

@qtype @qtype_timeline
Feature: Authoring tools on the timeline question form
  In order to build timeline questions quickly
  As a teacher
  I need samples, a table import, label presets, bulk changes and a way to try the question before saving it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher  | Tia       | Teacher  | teacher@example.com  |
      | student  | Sam       | Student  | student@example.com  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
      | student | C1     | student        |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |

  Scenario: Start from a sample and add cards from a table
    Given I log in as "teacher"
    And I start a new timeline question in the "Test questions" question category
    When I set the field "id_starter" to "History: events on a timeline"
    And I press "Fill the form"
    Then I should see "The form now holds the sample"
    And the field "Question name" matches value "Age of revolutions"
    And the field "id_nodetitle_3" matches value "Battle of Waterloo"
    And I set the field "id_importtable" to multiline:
      """
      Title;Position;Tolerance
      Treaty of Paris;1783;1
      Year of revolutions;18480;1
      """
    And I press "Check rows"
    And I should see "Nothing was added"
    And I should see "The target must lie between the axis start and the axis end."
    And I set the field "id_importtable" to multiline:
      """
      Title;Position;Tolerance
      Treaty of Paris;1783;1
      Year of revolutions;1848;1
      """
    And I press "Add cards"
    And I should see "2 cards added below"
    And the field "id_nodetitle_5" matches value "Treaty of Paris"
    And the field "id_nodetarget_6" matches value "1848"
    And I press "id_submitbutton"
    And I should see "Age of revolutions"

  Scenario: A pasted table that was not added stops the form from saving
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Test questions   | timeline | Scale | scale    |
    And I am on the "Scale" "core_question > edit" page logged in as "teacher"
    When I set the field "id_importtable" to "Treaty of Paris;1783"
    And I press "id_submitbutton"
    Then I should see "This table has not been added yet."

  Scenario: Change several cards at once, sort them and use a label preset
    Given the following "questions" exist:
      | questioncategory | qtype    | name   | template |
      | Test questions   | timeline | Scale  | scale    |
      | Test questions   | timeline | Causal | causal   |
    And I am on the "Scale" "core_question > edit" page logged in as "teacher"
    When I set the field "id_bulkcards" to "Card 1 (Declaration of Independence), Card 3 (Congress of Vienna)"
    And I set the field "id_bulktolerance" to "3"
    And I press "Apply to selected cards"
    Then I should see "2 cards changed"
    And the field "id_nodetolerance_0" matches value "3"
    And the field "id_nodetolerance_1" matches value "1"
    And the field "id_nodetolerance_2" matches value "3"
    And I set the field "id_nodetarget_0" to "1800"
    And I press "Sort cards by position"
    And the field "id_nodetitle_0" matches value "Storming of the Bastille"
    And the field "id_nodetitle_1" matches value "Declaration of Independence"
    And I press "id_submitbutton"
    And I am on the "Causal" "core_question > edit" page
    And I set the field "id_labelpreset" to "Biology"
    And I press "Use these labels"
    And the field "Relationship labels" matches multiline:
      """
      Activates (+)
      Inhibits (-)
      Produces
      Requires
      """
    And I press "id_submitbutton"
    And I should see "Causal"

  @javascript
  Scenario: Try the question on the form and see the checks
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Test questions   | timeline | Scale | scale    |
    And I am on the "Scale" "core_question > edit" page logged in as "teacher"
    And "[data-region='problems']" "css_element" should not be visible
    And I set the following fields to these values:
      | id_nodetolerance_0 | 1 |
      | id_nodetolerance_1 | 1 |
      | id_nodetolerance_2 | 2 |
    When I set the field "id_nodetarget_2" to "1790"
    Then I should see "Worth a look:"
    And I should see "overlaps with that of Card 3 (Congress of Vienna)"
    And I set the field "id_nodetarget_2" to "1815"
    And I wait until "Worth a look:" "text" does not exist
    And I press "Try it as a student"
    And the timeline card "Declaration of Independence" should be described as "not placed"
    And I press "enter,left*11,right*4,shift+left*4" on the timeline card "Declaration of Independence"
    And I press "Check answer"
    And I should see "Score: 33%" in the "[data-region='tryresult']" "css_element"
    And the timeline card "Declaration of Independence" should be described as "Within tolerance"
    And I press "Change the answer"
    And the timeline card "Declaration of Independence" should be described as "at 1776"
    And I press "Edit the answer"
    And the timeline card "Declaration of Independence" should be described as "at 1776"
    And the field "id_nodetarget_0" matches value "1776"

  @javascript
  Scenario: Titles and labels with a "less than" sign arrive complete at the student
    Given the following "questions" exist:
      | questioncategory | qtype    | name     | template |
      | Test questions   | timeline | Outbreak | hybrid   |
    And the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Outbreak | 1    |
    And I am on the "Outbreak" "core_question > edit" page logged in as "teacher"
    And I set the following fields to these values:
      | id_nodetitle_0   | R<1 & falling |
      | id_lanelabel_0   | Age<18        |
      | id_lanelabel_1   | Age 18+       |
      | id_nodelane_0    | 1             |
      | id_relationtypes | p<0.05        |
      | id_edgelabel_0   | p<0.05        |
      | id_edgelabel_1   | p<0.05        |
      | id_edgelabel_2   | p<0.05        |
    When I press "id_submitbutton"
    And I am on the "Quiz 1" "quiz activity" page logged in as "student"
    And I press "Attempt quiz"
    And I press "enter" on the timeline card "R<1 & falling"
    And I press "enter,left" on the timeline card "Market closure"
    Then the timeline card "R<1 & falling" should be described as "Age<18"
    And I press "c" on the timeline card "R<1 & falling"
    And I press "enter" on the timeline card "Market closure"
    And I should see "R<1 & falling → Market closure" in the "[data-region='edgelist']" "css_element"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "R<1 & falling → Market closure (p<0.05)"

  @javascript
  Scenario: The form stays open when the session has ended
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Test questions   | timeline | Scale | scale    |
    And I am on the "Scale" "core_question > edit" page logged in as "teacher"
    And I set the field "Question name" to "Three events"
    When the session behind the timeline form ends
    And I set the field "id_nodetarget_2" to "1790"
    Then I should see "The session has been logged out or has expired."
    And the field "Question name" matches value "Three events"

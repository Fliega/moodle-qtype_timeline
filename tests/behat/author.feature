@qtype @qtype_timeline @javascript
Feature: Create timeline questions
  In order to test chronological understanding
  As a teacher
  I need to create and edit timeline questions in the form or on the canvas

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

  Scenario: Create a question and set targets on the canvas
    Given I am on the "Course 1" "core_question > course question bank" page logged in as "teacher"
    When I add a "Timeline" question filling the form with:
      | Question name          | Revolutions                 |
      | Question text          | Place each event.           |
      | id_nodetitle_0         | Declaration of Independence |
      | id_nodetarget_0        | 1776                        |
      | id_nodetitle_1         | Storming of the Bastille    |
      | id_nodetarget_1        | 1789                        |
    Then I should see "Revolutions"
    And I am on the "Revolutions" "core_question > edit" page
    And the timeline card "Declaration of Independence" should be described as "at 1776"
    And I press "right,+*2" on the timeline card "Declaration of Independence"
    And the field "id_nodetarget_0" matches value "1796"
    And the field "id_nodetolerance_0" matches value "2"
    And I set the field "id_nodetarget_1" to "1850"
    And the timeline card "Storming of the Bastille" should be described as "at 1850"
    And I press "id_submitbutton"
    And I choose "Edit question" action for "Revolutions" in the question bank
    And the field "id_nodetarget_0" matches value "1796"
    And the field "id_nodetolerance_0" matches value "2"
    And the field "id_nodetarget_1" matches value "1850"

  Scenario: Arrows drawn on the canvas fill the arrow rows
    Given the following "questions" exist:
      | questioncategory | qtype    | name   | template |
      | Test questions   | timeline | Causal | causal   |
    And I am on the "Causal" "core_question > edit" page logged in as "teacher"
    And I expand all fieldsets
    And I should see "Card 5" in the "Event cards" "fieldset"
    When I press "Remove the arrow Insulin release → Glucagon release"
    Then the field "id_edgefrom_2" matches value "Choose a card"
    And I press "c" on the timeline card "Glucagon release"
    And I press "enter" on the timeline card "Glucose uptake by cells"
    And the field "id_edgefrom_2" matches value "Card 4"
    And the field "id_edgeto_2" matches value "Card 3"
    And I press "id_submitbutton"
    And I choose "Edit question" action for "Causal" in the question bank
    And I should see "Glucagon release → Glucose uptake by cells"

  Scenario: The axis can stand upright
    Given the following "questions" exist:
      | questioncategory | qtype    | name  | template |
      | Test questions   | timeline | Scale | scale    |
    And I am on the "Scale" "core_question > edit" page logged in as "teacher"
    And ".qtype_timeline-vertical" "css_element" should not exist
    When I set the field "Axis direction" to "Vertical"
    Then ".qtype_timeline-vertical" "css_element" should exist
    And I press "id_submitbutton"
    And I choose "Edit question" action for "Scale" in the question bank
    And the field "Axis direction" matches value "Vertical"

@qtype @qtype_timeline @javascript
Feature: Answer timeline questions on a phone or a vertical axis
  In order to work on any screen
  As a student
  I need to place cards by tapping, follow a vertical axis and undo my steps

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher  | Tia       | Teacher  | teacher@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype    | name     | template | orientation |
      | Test questions   | timeline | Narrow   | scale    | auto        |
      | Test questions   | timeline | Upright  | scale    | vertical    |

  Scenario: On a phone a card is placed by tapping it and then the canvas
    Given I change viewport size to "375x812"
    And I am on the "Narrow" "core_question > preview" page logged in as "teacher"
    And ".qtype_timeline-vertical" "css_element" should exist
    And ".qtype_timeline-sheet" "css_element" should exist
    When I click on "Storming of the Bastille" "text" in the "[data-region='bank']" "css_element"
    And I tap the timeline canvas
    Then I should not see "Storming of the Bastille" in the "[data-region='bank']" "css_element"
    And the timeline card "Storming of the Bastille" should be described as "at 1"
    And I press "Undo"
    And I should see "Storming of the Bastille" in the "[data-region='bank']" "css_element"
    And the timeline card "Storming of the Bastille" should be described as "not placed"
    And I press "Redo"
    And I should not see "Storming of the Bastille" in the "[data-region='bank']" "css_element"

  Scenario: Arrow keys follow a vertical axis and Ctrl+Z steps back
    Given I am on the "Upright" "core_question > preview" page logged in as "teacher"
    And ".qtype_timeline-vertical" "css_element" should exist
    When I press "enter,up*11,down*4,shift+up*4" on the timeline card "Declaration of Independence"
    Then the timeline card "Declaration of Independence" should be described as "at 1776"
    And I press "ctrl+z" on the timeline card "Declaration of Independence"
    And the timeline card "Declaration of Independence" should be described as "at 1777"
    And I press "ctrl+shift+z" on the timeline card "Declaration of Independence"
    And the timeline card "Declaration of Independence" should be described as "at 1776"
    And I press "Save"
    And the timeline card "Declaration of Independence" should be described as "at 1776"

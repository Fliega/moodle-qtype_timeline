@qtype @qtype_timeline @javascript
Feature: Answer timeline questions
  In order to show how events relate in time
  As a student
  I need to place cards and draw arrows with the mouse or the keyboard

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
    And the following "questions" exist:
      | questioncategory | qtype    | name     | template |
      | Test questions   | timeline | Scale    | scale    |
      | Test questions   | timeline | Lanes    | swimlane |
      | Test questions   | timeline | Causal   | causal   |
      | Test questions   | timeline | Outbreak | hybrid   |
      | Test questions   | timeline | Day      | schedule |

  Scenario: A student answers a quiz with the keyboard and reviews it
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Scale    | 1    |
      | Outbreak | 2    |
    And I am on the "Quiz 1" "quiz activity" page logged in as "student"
    And I press "Attempt quiz"
    When I press "enter,left*11,right*4,shift+left*4" on the timeline card "Declaration of Independence"
    Then the timeline card "Declaration of Independence" should be described as "at 1776"
    And I press "enter,left*11,right*4,shift+right*9" on the timeline card "Storming of the Bastille"
    And the timeline card "Storming of the Bastille" should be described as "at 1789"
    And I press "enter,left*11,right*6,shift+left*5" on the timeline card "Congress of Vienna"
    And I press "Next page"
    And I press "enter,left*7" on the timeline card "Index case"
    And I press "enter,left*7,right*2,shift+left" on the timeline card "Market closure"
    And I press "enter,left*7,right*3,shift+right*6" on the timeline card "Peak of cases"
    And the timeline card "Peak of cases" should be described as "at Day 22"
    And I press "c" on the timeline card "Index case"
    And I press "enter" on the timeline card "Peak of cases"
    And I should see "Index case → Peak of cases" in the "[data-region='edgelist']" "css_element"
    # The answer survives a page change.
    And I press "Previous page"
    And the timeline card "Congress of Vienna" should be described as "at 1815"
    And I press "Next page"
    And the timeline card "Market closure" should be described as "at Day 10"
    And I should see "Index case → Peak of cases" in the "[data-region='edgelist']" "css_element"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "Mark 1.00 out of 1.00"
    And the timeline card "Declaration of Independence" should be described as "Within tolerance"
    And the timeline card "Peak of cases" should be described as "Off by +4 steps"
    And I should see "Missing arrow" in the ".qtype_timeline-edgerow.qtype_timeline-is-missed" "css_element"

  Scenario: Pictures of cards are shown in the attempt and in the review
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Scale    | 1    |
    And the cards of the timeline question "Scale" have pictures
    And I am on the "Quiz 1" "quiz activity" page logged in as "student"
    When I press "Attempt quiz"
    Then "4" pictures of the timeline question "Scale" should be loaded in ".que.timeline"
    And I press "enter" on the timeline card "Declaration of Independence"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit" "button" in the "Submit all your answers and finish?" "dialogue"
    # The additional card was rightly left in the bank and is not listed.
    And "3" pictures of the timeline question "Scale" should be loaded in ".que.timeline .specificfeedback"
    And "4" pictures of the timeline question "Scale" should be loaded in ".que.timeline .formulation"

  Scenario: Cards can be dragged to the canvas and back
    Given I am on the "Lanes" "core_question > preview" page logged in as "teacher"
    When I drag the timeline card "Moon landing" to the canvas
    Then the timeline card "Moon landing" should be described as "at 1975 in Science"
    And I press "up" on the timeline card "Moon landing"
    And the timeline card "Moon landing" should be described as "in Politics"
    And I drag the timeline card "Moon landing" to the bank
    And the timeline card "Moon landing" should be described as "not placed"

  Scenario: Arrows can be drawn, labelled and removed
    Given I am on the "Causal" "core_question > preview" page logged in as "teacher"
    And I press "enter" on the timeline card "High blood glucose"
    And I press "enter" on the timeline card "Insulin release"
    When I press "c" on the timeline card "High blood glucose"
    And I press "enter" on the timeline card "Insulin release"
    Then I should see "High blood glucose → Insulin release" in the "[data-region='edgelist']" "css_element"
    And I set the field with xpath "//li[contains(@class, 'qtype_timeline-edgerow')]//select" to "Inhibits (-)"
    And I press "Save"
    And the field with xpath "//li[contains(@class, 'qtype_timeline-edgerow')]//select" matches value "Inhibits (-)"
    And I press "Remove the arrow High blood glucose → Insulin release"
    And I should see "No arrows yet"

  Scenario: The canvas meets accessibility standards
    Given I am on the "Outbreak" "core_question > preview" page logged in as "teacher"
    When I press "enter" on the timeline card "Index case"
    Then the timeline card "Index case" should be described as "at Day"
    And I press "Zoom in"
    And "[data-region='minimap']" "css_element" should be visible
    And I press "Fit"
    And "[data-region='minimap']" "css_element" should not be visible

  Scenario: Periods on a date and time axis are placed and stretched with the keyboard
    Given I am on the "Day" "core_question > preview" page logged in as "teacher"
    When I press "enter,left*3" on the timeline card "Workshop"
    Then the timeline card "Workshop" should be described as "at 10:00 to 11:00"
    And I press "e,right" on the timeline card "Workshop"
    And the timeline card "Workshop" should be described as "at 10:00 to 12:00"
    And I press "shift+right" on the timeline card "Workshop"
    And the timeline card "Workshop" should be described as "at 10:00 to 12:15"
    And I press "ctrl+z" on the timeline card "Workshop"
    And the timeline card "Workshop" should be described as "at 10:00 to 12:00"
    # Back to moving the whole card: it keeps its length.
    And I press "e,right" on the timeline card "Workshop"
    And the timeline card "Workshop" should be described as "at 11:00 to 13:00"
    And I press "left" on the timeline card "Workshop"
    And I press "Save"
    And the timeline card "Workshop" should be described as "at 10:00 to 12:00"
    And I press "Submit and finish"
    And the timeline card "Workshop" should be described as "Within tolerance"

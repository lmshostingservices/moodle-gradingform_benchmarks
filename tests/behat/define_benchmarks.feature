@gradingform @gradingform_benchmarks
Feature: Assignment Benchmarks as an advanced grading method
  In order to grade assignments against benchmarks
  As a teacher
  I need to be able to choose Assignment Benchmarks and be told how to unlock its editor

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name         | course | idnumber | advancedgradingmethod_submissions |
      | assign   | Assignment 1 | C1     | assign1  | benchmarks                        |

  Scenario: The benchmarks editor explains that the plugin must be unlocked first
    Given I am on the "Assignment 1" "assign activity" page logged in as "teacher1"
    And I navigate to "Advanced grading" in current page administration
    When I follow "Define new grading form from scratch"
    Then I should see "Assignment Benchmarks"
    And I should see "This plugin requires 1000 AI credits to unlock"

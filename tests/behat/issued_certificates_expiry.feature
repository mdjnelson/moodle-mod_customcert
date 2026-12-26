@mod @mod_customcert
Feature: Viewing and exporting the expiry of issued certificates
  In order to know when issued certificates expire
  As a teacher
  I need the expiry in the issued certificates report and its export to match each issued certificate

  Background:
    Given the following config values are set as admin:
      | timezone | UTC |
    And the following "courses" exist:
      | fullname | shortname | category | enablecompletion |
      | Course 1 | C1        | 0        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                | timezone |
      | teacher1 | Teacher   | 1        | teacher1@example.com | UTC      |
      | student1 | Student   | 1        | student1@example.com | UTC      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity   | name                 | intro                      | course | idnumber    |
      | customcert | Custom certificate 1 | Custom certificate 1 intro | C1     | customcert1 |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I navigate to "Edit certificate" in current page administration

  Scenario: The expiry is blank when it cannot be calculated
    Given I add the element "Expiry" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Date item                | Expiry date (1 year) |
      | Date format              | 2                    |
      | Start date               | Completion date      |
      | Font                     | Helvetica            |
      | Size                     | 20                   |
      | Colour                   | #045ECD              |
      | Width                    | 20                   |
      | Reference point location | Top left             |
    And I press "Save changes"
    # The student has been awarded the certificate, but has not completed the course.
    And the following "mod_customcert > issues" exist:
      | activity    | user     | code    | timecreated |
      | customcert1 | student1 | NOEXPIR | 1579089600  |
    When I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    # Core table steps match substrings, so an empty cell is checked with XPath.
    Then "//tr[td='NOEXPIR']/td[count(ancestor::table//th[.='Expires on']/preceding-sibling::th) + 1][normalize-space()='']" "xpath_element" should exist
    And I visit the issued certificates report for "Custom certificate 1" with the parameters "download=csv"
    And the "NOEXPIR" row "Expires on" column of the exported report should be ""

  Scenario: Each issued certificate has its own expiry
    Given I add the element "Expiry" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Date item                | Expiry date (1 year) |
      | Date format              | 2                    |
      | Start date               | Certificate awarded  |
      | Font                     | Helvetica            |
      | Size                     | 20                   |
      | Colour                   | #045ECD              |
      | Width                    | 20                   |
      | Reference point location | Top left             |
    And I press "Save changes"
    # Issued on 2020-01-15 12:00 and 2021-01-15 12:30 UTC.
    And the following "mod_customcert > issues" exist:
      | activity    | user     | code    | timecreated |
      | customcert1 | student1 | FIRST01 | 1579089600  |
      | customcert1 | student1 | SECOND2 | 1610713800  |
    When I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    Then "FIRST01" row "Expires on" column of "generaltable" table should contain "January 15th, 2021"
    And "SECOND2" row "Expires on" column of "generaltable" table should contain "January 15th, 2022"
    And I visit the issued certificates report for "Custom certificate 1" with the parameters "download=csv"
    And the "FIRST01" row "Expires on" column of the exported report should be "2021-01-15 12:00"
    And the "SECOND2" row "Expires on" column of the exported report should be "2022-01-15 12:30"

  Scenario: The expiry can start from a course or grade date and is blank until that date is available
    Given the following "activities" exist:
      | activity | name         | course | idnumber |
      | assign   | Assignment 1 | C1     | assign1  |
    And I add the element "Expiry" to page "1" of the "Custom certificate 1" certificate template
    Then the "Start date" select box should contain "Course grade date"
    And the "Start date" select box should contain "Course end date"
    And the "Start date" select box should contain "Enrolment start date"
    And the "Start date" select box should contain "Activity : Assignment 1"
    And the "Start date" select box should not contain "Current date"
    And I set the following fields to these values:
      | Element name             | My expiry            |
      | Date item                | Expiry date (1 year) |
      | Date format              | 2                    |
      | Start date               | Course grade date    |
      | Font                     | Helvetica            |
      | Size                     | 20                   |
      | Colour                   | #045ECD              |
      | Width                    | 20                   |
      | Reference point location | Top left             |
    And I press "Save changes"
    And I click on ".edit-icon" "css_element" in the "My expiry" "table_row"
    And the field "Start date" matches value "Course grade date"
    And I press "Save changes"
    # The student has been awarded the certificate, but has no course grade, so it does not start from the award date.
    And the following "mod_customcert > issues" exist:
      | activity    | user     | code    | timecreated |
      | customcert1 | student1 | NOGRADE | 1579089600  |
    When I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    Then "//tr[td='NOGRADE']/td[count(ancestor::table//th[.='Expires on']/preceding-sibling::th) + 1][normalize-space()='']" "xpath_element" should exist

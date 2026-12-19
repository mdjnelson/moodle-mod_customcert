@mod @mod_customcert
Feature: Certificates with duplicate issues show consistent issue details
  In order to trust the certificate details shown
  As a user
  I need each page to show the issue whose certificate is downloaded

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
      | student2 | Student   | 2        | student2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity   | name                 | intro                      | course | idnumber    |
      | customcert | Custom certificate 1 | Custom certificate 1 intro | C1     | customcert1 |
    And the following "mod_customcert > issues" exist:
      | activity    | user     | code       | timecreated | emailed |
      | customcert1 | student1 | FIRSTCODE1 | 1579089600  | 0       |
      | customcert1 | student1 | SECONDCODE | 1624190400  | 1       |
      | customcert1 | student2 | OTHERCODE1 | 1579089600  | 0       |
    And "student1" should have "2" issues of "Custom certificate 1"

  Scenario: The activity page shows the date of the issue whose certificate the student downloads
    When I am on the "Custom certificate 1" "customcert activity" page logged in as "student1"
    Then I should see "20 June 2021"
    And I should not see "15 January 2020"

  Scenario: The report lists each duplicate issue
    When I am on the "Custom certificate 1" "customcert activity" page logged in as "teacher1"
    Then I should see "Issued certificates: 3"
    And I should see "FIRSTCODE1"
    And I should see "SECONDCODE"
    And I should see "OTHERCODE1"

  Scenario: A report download only accepts an issue of the requested recipient
    Given I log in as "teacher1"
    When I attempt to download the issue with code "SECONDCODE" for "student1" in "Custom certificate 1"
    Then I should not see "Invalid request"
    And the download of the issue with code "OTHERCODE1" for "student1" in "Custom certificate 1" should be refused

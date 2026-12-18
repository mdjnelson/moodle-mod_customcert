@mod @mod_customcert
Feature: Being able to view the certificates that have been issued
  In order to ensure that a user can view the certificates that have been issued
  As a teacher
  I need to view the certificates that have been issued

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
    And the following config values are set as admin:
      | showuseridentity | username,email |

  Scenario: View the issued certificates
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I log in as "student2"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I should see "Student 1"
    And I should see "Student 2"
    And I should see "Email address"
    And I should see "Username"
    And "Student 1" row "Email address" column of "generaltable" table should contain "student1@example.com"
    And "Student 1" row "Username" column of "generaltable" table should contain "student1"
    And "Student 2" row "Email address" column of "generaltable" table should contain "student2@example.com"
    And "Student 2" row "Username" column of "generaltable" table should contain "student2"

  Scenario: Delete an issued certificate
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I log in as "student2"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I should see "Student 1"
    And I should see "Student 2"
    And I click on ".delete-icon" "css_element" in the "Student 2" "table_row"
    And I press "Cancel"
    And I should see "Student 1"
    And I should see "Student 2"
    And I click on ".delete-icon" "css_element" in the "Student 2" "table_row"
    And I press "Continue"
    And I should see "Student 1"
    And I should not see "Student 2"

  Scenario: Search the issued certificates
    Given I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I log in as "student2"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    When I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I set the field "Search recipients" to "STUDENT 2"
    And I press "Search recipients"
    Then I should see "Issued certificates: 1"
    And I should see "Student 2" in the "generaltable" "table"
    And I should not see "Student 1" in the "generaltable" "table"
    # The search is kept when sorting and does not restrict the bulk download.
    And I click on "Last name" "link" in the "generaltable" "table"
    And I should see "Student 2" in the "generaltable" "table"
    And I should not see "Student 1" in the "generaltable" "table"
    And I should see "Download all issued certificates"
    # Identity fields the viewer can see are searched.
    And I set the field "Search recipients" to "student1@example.com"
    And I press "Search recipients"
    And I should see "Student 1" in the "generaltable" "table"
    And I should not see "Student 2" in the "generaltable" "table"
    # No matches shows a message, but keeps the search and the bulk download available.
    And I set the field "Search recipients" to "nobody"
    And I press "Search recipients"
    And I should see "No recipients match your search."
    And I should see "Download all issued certificates"
    And I follow "Clear"
    And I should see "Issued certificates: 2"
    And I should see "Student 1" in the "generaltable" "table"
    And I should see "Student 2" in the "generaltable" "table"

  Scenario: Hidden identity fields are not searched
    Given I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And the following config values are set as admin:
      | showuseridentity | username |
    When I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I set the field "Search recipients" to "student1@example.com"
    And I press "Search recipients"
    Then I should see "No recipients match your search."
    And I set the field "Search recipients" to "student1"
    And I press "Search recipients"
    And I should see "Student 1" in the "generaltable" "table"

  Scenario: Deleting an issued certificate keeps the search
    Given the following "mod_customcert > issues" exist:
      | activity    | user     |
      | customcert1 | student1 |
      | customcert1 | student2 |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I set the field "Search recipients" to "Student 2"
    And I press "Search recipients"
    When I click on ".delete-icon" "css_element" in the "Student 2" "table_row"
    And I press "Cancel"
    Then the field "Search recipients" matches value "Student 2"
    And I should not see "Student 1" in the "generaltable" "table"
    And I click on ".delete-icon" "css_element" in the "Student 2" "table_row"
    And I press "Continue"
    And the field "Search recipients" matches value "Student 2"
    And I should see "No recipients match your search."
    And I follow "Clear"
    And I should see "Student 1" in the "generaltable" "table"
    And I should not see "Student 2" in the "generaltable" "table"

  Scenario: The bulk download is not restricted by the search
    Given the following "mod_customcert > issues" exist:
      | activity    | user     |
      | customcert1 | student1 |
      | customcert1 | student2 |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I set the field "Search recipients" to "Student 2"
    And I press "Search recipients"
    When I press "Download all issued certificates"
    Then the queued issued certificates download should be for the users "student1,student2"

  Scenario: Exporting the report only includes matching recipients
    Given the following "mod_customcert > issues" exist:
      | activity    | user     |
      | customcert1 | student1 |
      | customcert1 | student2 |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I set the field "Search recipients" to "Student 2"
    And I press "Search recipients"
    And "//form//input[@type='hidden'][@name='search'][@value='Student 2']" "xpath_element" should exist
    When I visit the issued certificates report for "Custom certificate 1" with the parameters "search=Student 2&download=csv"
    Then the response should contain "Student 2"
    And the response should not contain "Student 1"

  Scenario: Exporting a searched report does not reveal recipients outside the viewer's group
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher2 | Teacher   | 2        | teacher2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher2 | C1     | teacher |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | G1       |
      | Group 2 | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | teacher2 | G1    |
      | student1 | G1    |
      | student2 | G2    |
    And the following "activities" exist:
      | activity   | name                 | intro | course | idnumber    | groupmode |
      | customcert | Custom certificate 2 | Intro | C1     | customcert2 | 1         |
    And the following "mod_customcert > issues" exist:
      | activity    | user     |
      | customcert2 | student1 |
      | customcert2 | student2 |
    And I log in as "teacher2"
    When I visit the issued certificates report for "Custom certificate 2" with the parameters "search=Student&download=csv"
    Then the response should contain "Student 1"
    And the response should not contain "Student 2"
    And I visit the issued certificates report for "Custom certificate 2" with the parameters "search=Student 2&download=csv"
    And the response should not contain "Student 2"

  Scenario: Search results are paginated and the search is kept when changing pages
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | match1   | Match     | One      | match1@example.com   |
      | match2   | Match     | Two      | match2@example.com   |
      | match3   | Match     | Three    | match3@example.com   |
      | match4   | Match     | Four     | match4@example.com   |
      | match5   | Match     | Five     | match5@example.com   |
      | other1   | Other     | Person   | other1@example.com   |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | match1 | C1     | student |
      | match2 | C1     | student |
      | match3 | C1     | student |
      | match4 | C1     | student |
      | match5 | C1     | student |
      | other1 | C1     | student |
    And the following "mod_customcert > issues" exist:
      | activity    | user   |
      | customcert1 | match1 |
      | customcert1 | match2 |
      | customcert1 | match3 |
      | customcert1 | match4 |
      | customcert1 | match5 |
      | customcert1 | other1 |
    And I log in as "teacher1"
    When I visit the issued certificates report for "Custom certificate 1" with the parameters "perpage=2&search=match"
    Then I should see "Issued certificates: 5"
    And I should see "Match Five" in the "generaltable" "table"
    And I should not see "Match One" in the "generaltable" "table"
    And I click on "2" "link" in the ".pagination" "css_element"
    And I should see "Match One" in the "generaltable" "table"
    And I should not see "Match Five" in the "generaltable" "table"
    And I should not see "Other Person" in the "generaltable" "table"
    # A new search starts again from the first page.
    And I set the field "Search recipients" to "Match T"
    And I press "Search recipients"
    And I should see "Issued certificates: 2"
    And I should see "Match Three" in the "generaltable" "table"
    And I should see "Match Two" in the "generaltable" "table"
    And I follow "Clear"
    And I should see "Issued certificates: 6"
    And I should see "Match Five" in the "generaltable" "table"

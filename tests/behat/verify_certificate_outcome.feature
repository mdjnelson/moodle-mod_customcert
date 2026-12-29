@mod @mod_customcert
Feature: Verifying a certificate does not confirm that it is current when its expiry date is unavailable
  In order to know whether to rely on a certificate
  As a visitor
  I need the verification page to separate a certificate being issued from it being confirmed as current

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category | enablecompletion |
      | Course 1 | C1        | 0        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity   | name                 | intro                      | course | idnumber    | verifyany |
      | customcert | Custom certificate 1 | Custom certificate 1 intro | C1     | customcert1 | 1         |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I navigate to "Edit certificate" in current page administration
    And I add the element "Expiry" to page "1" of the "Custom certificate 1" certificate template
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
    And I log out

  Scenario: A visitor is not told that a certificate with an unavailable expiry date is current
    When I visit the QR code url for the "Custom certificate 1" certificate of the user "student1"
    Then I should see "Verified, but not confirmed as current"
    And I should see "Expiry date unavailable"
    And I should see "cannot confirm that it is still current"
    And I should not see "Not expired"
    And I should not see "Not verified"

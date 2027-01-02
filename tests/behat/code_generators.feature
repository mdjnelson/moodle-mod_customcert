@mod @mod_customcert
Feature: Choosing how the codes of certificates are generated
  In order to give certificates codes in the format I need
  As an admin and a teacher
  I need to choose from the installed code generators for the site and for each activity

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity   | name                 | intro                      | course | idnumber    |
      | customcert | Custom certificate 1 | Custom certificate 1 intro | C1     | customcert1 |

  Scenario: The site default lists the installed code generators
    Given I log in as "admin"
    And I navigate to "Plugins" in site administration
    When I click on "Settings" "link" in the "Custom certificate" "table_row"
    Then the "Code generation method" select box should contain "6aOdbLEuoC (Upper/lower/digits random string)"
    And the "Code generation method" select box should contain "0123-4567-8901 (Digits with hyphens)"
    And the "Code generation method" select box should contain "Prefix, random characters and suffix"
    And I set the field "Code generation method" to "Prefix, random characters and suffix"
    And I press "Save changes"
    And the field "Code generation method" matches value "Prefix, random characters and suffix"

  @javascript
  Scenario: A new activity starts with the site default generator and its settings
    Given the following config values are set as admin:
      | codegenerator | prefixsuffix | customcert                |
      | prefix        | SITE-        | customcertcode_prefixsuffix |
      | length        | 12           | customcertcode_prefixsuffix |
    And I log in as "teacher1"
    When I am on "Course 1" course homepage with editing mode on
    And I add a customcert activity to course "Course 1" section "1"
    Then the field "Code generation method" matches value "Prefix, random characters and suffix"
    And the field "Prefix" matches value "SITE-"
    And the field "Random characters" matches value "12"

  @javascript
  Scenario: The settings of the generator are shown only while it is selected
    Given I log in as "teacher1"
    When I am on the "Custom certificate 1" "customcert activity editing" page
    And I expand all fieldsets
    Then the field "Code generation method" matches value "6aOdbLEuoC (Upper/lower/digits random string)"
    And I should not see "Random characters"
    And I set the field "Code generation method" to "Prefix, random characters and suffix"
    And I should see "Random characters"
    And I set the field "Code generation method" to "0123-4567-8901 (Digits with hyphens)"
    And I should not see "Random characters"

  @javascript
  Scenario: Choose the prefix and suffix generator for an activity and issue a certificate with it
    Given I log in as "teacher1"
    And I am on the "Custom certificate 1" "customcert activity editing" page
    When I set the following fields to these values:
      | Code generation method | Prefix, random characters and suffix |
      | Prefix                 | CERT-                                |
      | Suffix                 | -2027                                |
      | Random characters      | 8                                    |
    And I press "Save and display"
    And I am on the "Custom certificate 1" "customcert activity editing" page
    Then the field "Code generation method" matches value "Prefix, random characters and suffix"
    And the field "Prefix" matches value "CERT-"
    And the field "Suffix" matches value "-2027"
    And the field "Random characters" matches value "8"
    And I log out
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And the code of "Custom certificate 1" issued to "student1" should match "^CERT-[A-Za-z0-9]{8}-2027$"
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I navigate to "Verify certificate" in current page administration
    And I verify the "Custom certificate 1" certificate for the user "student1"

  @javascript
  Scenario: The settings of the generator are validated
    Given I log in as "teacher1"
    And I am on the "Custom certificate 1" "customcert activity editing" page
    When I set the following fields to these values:
      | Code generation method | Prefix, random characters and suffix |
      | Prefix                 | not valid!                           |
      | Random characters      | 3                                    |
    And I press "Save and display"
    Then I should see "Only letters A-Z and a-z, digits, underscores and hyphens can be used."
    And I should see "There must be at least 6 random characters."
    And I set the following fields to these values:
      | Prefix            | VALID |
      | Random characters | 6     |
    And I press "Save and display"
    And I should see "Custom certificate 1"

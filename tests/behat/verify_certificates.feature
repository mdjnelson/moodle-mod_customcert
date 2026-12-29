@mod @mod_customcert
Feature: Being able to verify that a certificate is valid or not
  In order to ensure that a user can verify a certificate is valid
  As a teacher and non-user
  I need to be able to verify a certificate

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
      | activity   | name                 | intro                      | course | idnumber    | verifyany |
      | customcert | Custom certificate 1 | Custom certificate 1 intro | C1     | customcert1 | 0         |
      | customcert | Custom certificate 2 | Custom certificate 2 intro | C1     | customcert2 | 1         |

  Scenario: Verify a certificate as a teacher
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I navigate to "Verify certificate" in current page administration
    And I set the field "Certificate code" to "NOTAVALIDCODE"
    And I press "Verify"
    And I should see "Not verified"
    And I verify the "Custom certificate 1" certificate for the user "student1"

  Scenario: Verify a certificate after the code generation method of the activity changes
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I log out
    And I am on the "Custom certificate 1" "customcert activity editing" page logged in as admin
    And I set the field "codegenerationmethod" to "0123-4567-8901 (Digits with hyphens)"
    And I press "Save and display"
    And I log out
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I navigate to "Verify certificate" in current page administration
    And I verify the "Custom certificate 1" certificate for the user "student1"

  Scenario: Attempt to verify a certificate as a non-user
    And I visit the verification url for the "Custom certificate 1" certificate
    # User should get redirected to log in as we do not allow non-users to verify.
    And I am on homepage
    And I should see "Forgot password?"

  Scenario: Verify a certificate as a non-user
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 2"
    And I press "View certificate"
    And I log out
    And I visit the verification url for the "Custom certificate 2" certificate
    And I set the field "Certificate code" to "NOTAVALIDCODE"
    And I press "Verify"
    And I should see "Not verified"
    And I verify the "Custom certificate 2" certificate for the user "student1"

  Scenario: Attempt to verify a certificate as a non-user using the site-wide URL
    And the following config values are set as admin:
      | verifyallcertificates | 0 | customcert |
    And I visit the verification url for the site
    # User should see an error message as we do not allow non-users to verify all certificates on the site.
    And I should see "Verify certificate" in the "region-main" "region"
    And I should see "You do not have the permission to verify all certificates on the site"
    And "Certificate code" "field" should not exist
    And I should not see "Not verified"

  Scenario: Attempt to verify a certificate as a teacher using the site-wide URL
    And the following config values are set as admin:
      | verifyallcertificates | 0 | customcert |
    And I log in as "teacher1"
    And I visit the verification url for the site
    # User should see an error message as we do not allow teachers to verify all certificates on the site.
    And I should see "You do not have the permission to verify all certificates on the site"

  Scenario: Verify a certificate as an admin using the site-wide URL
    And the following config values are set as admin:
      | verifyallcertificates | 0 | customcert |
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 2"
    And I press "View certificate"
    And I log out
    And I log in as "admin"
    # The admin (or anyone with the capability 'mod/customcert:verifyallcertificates') can visit the URL regardless of the setting.
    And I visit the verification url for the site
    And I set the field "Certificate code" to "NOTAVALIDCODE"
    And I press "Verify"
    And I should see "Not verified"
    # The admin (or anyone with the capability 'mod/customcert:verifyallcertificates') can verify any certificate regardless of the 'verifyany' setting.
    And I verify the "Custom certificate 1" certificate for the user "student1"
    And I verify the "Custom certificate 2" certificate for the user "student1"

  Scenario: Verify a certificate as a non-user using the site-wide URL
    And the following config values are set as admin:
      | verifyallcertificates | 1 | customcert |
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I press "View certificate"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 2"
    And I press "View certificate"
    And I log out
    And I visit the verification url for the site
    And I set the field "Certificate code" to "NOTAVALIDCODE"
    And I press "Verify"
    And I should see "Not verified"
    And I can not verify the "Custom certificate 1" certificate for the user "student1"
    And I verify the "Custom certificate 2" certificate for the user "student1"

  Scenario: A certificate that is not verified shows guidance
    And I visit the verification url for the "Custom certificate 2" certificate
    And I should see "Verify certificate" in the "region-main" "region"
    And I set the field "Certificate code" to "NOTAVALIDCODE"
    And I press "Verify"
    Then I should see "Not verified"
    And I should see "We could not find a certificate with this code."
    And I should see "Check that the code matches the one shown on the certificate exactly, then try again."

  Scenario: A QR code visit shows the result without the form
    Given I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 2"
    And I press "View certificate"
    And I log out
    When I visit the QR code url for the "Custom certificate 2" certificate of the user "student1"
    Then I should see "Verified"
    And I should see "Custom certificate 2"
    And I should see "Student 1"
    And I should not see "Not verified"
    And "Certificate code" "field" should not exist
    And I visit the QR code url for the "Custom certificate 2" certificate with the code "NOTAVALIDCODE"
    And I should see "Not verified"
    And "Certificate code" "field" should not exist
    And I click on "Enter a code manually" "link"
    And "Certificate code" "field" should exist

  Scenario: A QR code visit without a code shows guidance instead of a failed verification
    When I visit the QR code url for the "Custom certificate 2" certificate without a code
    Then I should see "No certificate code found"
    And I should see "did not include a certificate code, so no certificate has been checked"
    And I should not see "Not verified"
    And "Certificate code" "field" should not exist
    And I click on "Enter a code manually" "link"
    And "Certificate code" "field" should exist

  Scenario: A certificate is not looked up when no code is entered
    Given I visit the verification url for the "Custom certificate 2" certificate
    And I should not see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    When I press "Verify"
    Then I should see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    And I should not see "Not verified"
    And I set the field "Certificate code" to "!!!"
    And I press "Verify"
    And I should see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    And I should not see "Not verified"
    And I set the field "Certificate code" to "NOTAVALIDCODE"
    And I press "Verify"
    And I should not see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    And I should see "Not verified"

  Scenario: A code is not looked up across the site when no code is entered
    Given I log in as "admin"
    And I visit the verification url for the site
    And I should not see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    When I press "Verify"
    Then I should see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    And I should not see "Not verified"
    And I set the field "Certificate code" to "!!!"
    And I press "Verify"
    And I should see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    And I should not see "Not verified"

  Scenario: A verified certificate shows the code that was issued
    Given the following "mod_customcert > issues" exist:
      | activity    | user     | code     | timecreated |
      | customcert2 | student1 | ABCD1234 | 1579089600  |
    When I visit the QR code url for the "Custom certificate 2" certificate with the code "ABCD1234"
    Then I should see "Verified"
    And I should see "ABCD1234" in the ".mod_customcert-verify-card" "css_element"

  Scenario: A code of 0 is looked up like any other code
    Given I visit the verification url for the "Custom certificate 2" certificate
    When I set the field "Certificate code" to "0"
    And I press "Verify"
    Then I should see "Not verified"
    And I should not see "Enter a certificate code using only letters, numbers, hyphens and underscores."
    And I visit the QR code url for the "Custom certificate 2" certificate with the code "0"
    And I should see "Not verified"
    And I should not see "No certificate code found"

  Scenario: A certificate with a code of 0 is verified
    Given the following "mod_customcert > issues" exist:
      | activity    | user     | code | timecreated |
      | customcert2 | student1 | 0    | 1579089600  |
    When I visit the QR code url for the "Custom certificate 2" certificate with the code "0"
    Then I should see "Verified"
    And I should see "0" in the ".mod_customcert-verify-code bdi" "css_element"
    And I should not see "Not verified"

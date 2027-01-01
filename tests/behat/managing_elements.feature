@mod @mod_customcert
Feature: Being able to manage elements in a certificate template
  In order to ensure managing elements in a certificate template works as expected
  As a teacher
  I need to manage elements in a certificate template

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | teacher2 | Teacher   | 2        | teacher2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | editingteacher |
    And the following "activities" exist:
      | activity   | name                 | intro                      | course | idnumber    |
      | assign     | Assignment 1         | Assignment 1 intro         | C1     | assign1     |
      | assign     | Assignment 2         | Assignment 2 intro         | C1     | assign2     |
      | customcert | Custom certificate 1 | Custom certificate 1 intro | C1     | customcert1 |
    And the following "core_badges > Badges" exist:
      | name    | course | type | image                        |
      | Level 1 | C1     | 2    | badges/tests/behat/badge.png |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Custom certificate 1"
    And I navigate to "Edit certificate" in current page administration

  Scenario: Add and edit elements in a certificate template
    # Background image.
    And I add the element "Background image" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name | My background image |
    And I press "Save changes"
    And I should see "My background image" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My background image" "table_row"
    And the following fields match these values:
      | Element name | My background image |
    And I press "Save changes"
    # Border.
    And I add the element "Border" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name | My border   |
      | Width        | 2           |
      | Colour       | #045ECD     |
    And I press "Save changes"
    And I should see "My border" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My border" "table_row"
    And the following fields match these values:
      | Element name | My border   |
      | Width        | 2           |
      | Colour       | #045ECD     |
    And I press "Save changes"
    # Category name.
    And I add the element "Category name" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My category name |
      | Font                     | Helvetica        |
      | Size                     | 20               |
      | Colour                   | #045ECD          |
      | Width                    | 20               |
      | Reference point location | Top left         |
    And I press "Save changes"
    And I should see "My category name" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My category name" "table_row"
    And the following fields match these values:
      | Element name             | My category name |
      | Font                     | Helvetica        |
      | Size                     | 20               |
      | Colour                   | #045ECD          |
      | Width                    | 20               |
      | Reference point location | Top left         |
    And I press "Save changes"
    # Code.
    And I add the element "Code" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My code   |
      | Font                     | Helvetica |
      | Size                     | 20        |
      | Colour                   | #045ECD   |
      | Width                    | 20        |
      | Reference point location | Top left  |
    And I press "Save changes"
    And I should see "My code" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My code" "table_row"
    And the following fields match these values:
      | Element name             | My code   |
      | Font                     | Helvetica |
      | Size                     | 20        |
      | Colour                   | #045ECD   |
      | Width                    | 20        |
      | Reference point location | Top left  |
    And I press "Save changes"
    # Course field.
    And I add the element "Course field" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My course field |
      | Font                     | Helvetica       |
      | Size                     | 20              |
      | Colour                   | #045ECD         |
      | Width                    | 20              |
      | Reference point location | Top left        |
    And I press "Save changes"
    And I should see "My course field" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My course field" "table_row"
    And the following fields match these values:
      | Element name             | My course field |
      | Font                     | Helvetica       |
      | Size                     | 20              |
      | Colour                   | #045ECD         |
      | Width                    | 20              |
      | Reference point location | Top left        |
    And I press "Save changes"
    # Course name.
    And I add the element "Course name" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My course name |
      | Font                     | Helvetica      |
      | Type                     | Short name     |
      | Size                     | 20             |
      | Colour                   | #045ECD        |
      | Width                    | 20             |
      | Reference point location | Top left       |
    And I press "Save changes"
    And I should see "My course name" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My course name" "table_row"
    And the following fields match these values:
      | Element name             | My course name |
      | Font                     | Helvetica      |
      | Type                     | Short name     |
      | Size                     | 20             |
      | Colour                   | #045ECD        |
      | Width                    | 20             |
      | Reference point location | Top left       |
    And I press "Save changes"
    # Date.
    And I add the element "Date" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My date           |
      | Date item                | Course start date |
      | Date format              | 2                 |
      | Font                     | Helvetica         |
      | Size                     | 20                |
      | Colour                   | #045ECD           |
      | Width                    | 20                |
      | Reference point location | Top left          |
    And I press "Save changes"
    And I should see "My date" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My date" "table_row"
    And the following fields match these values:
      | Element name             | My date           |
      | Date item                | Course start date |
      | Date format              | 2                 |
      | Font                     | Helvetica         |
      | Size                     | 20                |
      | Colour                   | #045ECD           |
      | Width                    | 20                |
      | Reference point location | Top left          |
    And I press "Save changes"
    # Expiry.
    And I add the element "Expiry" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My expiry            |
      | Date item                | Expiry date (1 year) |
      | Date format              | 2                    |
      | Start date               | award                |
      | Font                     | Helvetica            |
      | Size                     | 20                   |
      | Colour                   | #045ECD              |
      | Width                    | 20                   |
      | Reference point location | Top left             |
    And I press "Save changes"
    And I should see "My expiry" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My expiry" "table_row"
    And the following fields match these values:
      | Element name             | My expiry            |
      | Date item                | Expiry date (1 year) |
      | Date format              | 2                    |
      | Start date               | award                |
      | Font                     | Helvetica            |
      | Size                     | 20                   |
      | Colour                   | #045ECD              |
      | Width                    | 20                   |
      | Reference point location | Top left             |
    And I press "Save changes"
    # Digital signature.
    And I add the element "Digital signature" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name           | My digital signature       |
      | Signature name         | This is the signature name |
      | Signature password     | Some awesome password      |
      | Signature location     | Mordor                     |
      | Signature reason       | Meh, felt like it.         |
      | Signature contact info | Sauron                     |
      | Width                  | 25                         |
      | Height                 | 15                         |
    And I press "Save changes"
    And I should see "My digital signature" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My digital signature" "table_row"
    And the following fields match these values:
      | Element name           | My digital signature       |
      | Signature name         | This is the signature name |
      | Signature password     |                            |
      | Signature location     | Mordor                     |
      | Signature reason       | Meh, felt like it.         |
      | Signature contact info | Sauron                     |
      | Width                  | 25                         |
      | Height                 | 15                         |
    And I press "Save changes"
    # Grade.
    And I add the element "Grade" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My grade                |
      | Grade item               | Activity : Assignment 1 |
      | Grade format             | Percentage              |
      | Font                     | Helvetica               |
      | Size                     | 20                      |
      | Colour                   | #045ECD                 |
      | Width                    | 20                      |
      | Reference point location | Top left                |
    And I press "Save changes"
    And I should see "My grade" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My grade" "table_row"
    And the following fields match these values:
      | Element name             | My grade                |
      | Grade item               | Activity : Assignment 1 |
      | Grade format             | Percentage              |
      | Font                     | Helvetica               |
      | Size                     | 20                      |
      | Colour                   | #045ECD                 |
      | Width                    | 20                      |
      | Reference point location | Top left                |
    And I press "Save changes"
    # Grade item name.
    And I add the element "Grade item name" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My grade item name      |
      | Grade item               | Activity : Assignment 2 |
      | Font                     | Helvetica               |
      | Size                     | 20                      |
      | Colour                   | #045ECD                 |
      | Width                    | 20                      |
      | Reference point location | Top left                |
    And I press "Save changes"
    And I should see "My grade item name" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My grade item name" "table_row"
    And the following fields match these values:
      | Element name             | My grade item name      |
      | Grade item               | Activity : Assignment 2 |
      | Font                     | Helvetica               |
      | Size                     | 20                      |
      | Colour                   | #045ECD                 |
      | Width                    | 20                      |
      | Reference point location | Top left                |
    And I press "Save changes"
    # Group name.
    And I add the element "Group name" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My group name |
      | Font                     | Helvetica     |
      | Size                     | 20            |
      | Colour                   | #045ECD       |
      | Width                    | 20            |
      | Reference point location | Top left      |
    And I press "Save changes"
    And I should see "My group name" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My group name" "table_row"
    And the following fields match these values:
      | Element name             | My group name |
      | Font                     | Helvetica     |
      | Size                     | 20            |
      | Colour                   | #045ECD       |
      | Width                    | 20            |
      | Reference point location | Top left      |
    And I press "Save changes"
    # Badge.
    And I add the element "Badge" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name | My badge |
      | Badge        | Level 1  |
      | Width        | 20       |
      | Height       | 20       |
    And I press "Save changes"
    And I should see "My badge" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My badge" "table_row"
    And the following fields match these values:
      | Element name | My badge |
      | Badge        | Level 1  |
      | Width        | 20       |
      | Height       | 20       |
    And I press "Save changes"
    # Image.
    And I add the element "Image" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name  | My image |
      | Width         | 25       |
      | Height        | 15       |
      | Alpha channel | 0.7      |
    And I press "Save changes"
    And I should see "My image" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My image" "table_row"
    And the following fields match these values:
      | Element name  | My image |
      | Width         | 25       |
      | Height        | 15       |
      | Alpha channel | 0.7      |
    And I press "Save changes"
    # Student name.
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My student name |
      | Font                     | Helvetica       |
      | Size                     | 20              |
      | Colour                   | #045ECD         |
      | Width                    | 20              |
      | Reference point location | Top left        |
    And I press "Save changes"
    And I should see "My student name" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My student name" "table_row"
    And the following fields match these values:
      | Element name             | My student name |
      | Font                     | Helvetica       |
      | Size                     | 20              |
      | Colour                   | #045ECD         |
      | Width                    | 20              |
      | Reference point location | Top left        |
    And I press "Save changes"
    # Teacher name.
    And I add the element "Teacher name" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My teacher name |
      | Teacher                  | Teacher 2       |
      | Font                     | Helvetica       |
      | Size                     | 20              |
      | Colour                   | #045ECD         |
      | Width                    | 20              |
      | Reference point location | Top left        |
    And I press "Save changes"
    And I should see "My teacher name" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My teacher name" "table_row"
    And the following fields match these values:
      | Element name             | My teacher name |
      | Teacher                  | Teacher 2       |
      | Font                     | Helvetica       |
      | Size                     | 20              |
      | Colour                   | #045ECD         |
      | Width                    | 20              |
      | Reference point location | Top left        |
    And I press "Save changes"
    # Text.
    And I add the element "Text" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My text   |
      | Text                     | Test this |
      | Font                     | Helvetica |
      | Size                     | 20        |
      | Colour                   | #045ECD   |
      | Width                    | 20        |
      | Reference point location | Top left  |
    And I press "Save changes"
    And I should see "My text" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My text" "table_row"
    And the following fields match these values:
      | Element name             | My text   |
      | Text                     | Test this |
      | Font                     | Helvetica |
      | Size                     | 20        |
      | Colour                   | #045ECD   |
      | Width                    | 20        |
      | Reference point location | Top left  |
    And I press "Save changes"
    # User field.
    And I add the element "User field" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name             | My user field |
      | User field               | Country       |
      | Font                     | Helvetica     |
      | Size                     | 20            |
      | Colour                   | #045ECD       |
      | Width                    | 20            |
      | Reference point location | Top left      |
    And I press "Save changes"
    And I should see "My user field" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My user field" "table_row"
    And the following fields match these values:
      | Element name             | My user field |
      | User field               | Country       |
      | Font                     | Helvetica     |
      | Size                     | 20            |
      | Colour                   | #045ECD       |
      | Width                    | 20            |
      | Reference point location | Top left      |
    And I press "Save changes"
    # User picture.
    And I add the element "User picture" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name | My user picture |
      | Width        | 10              |
      | Height       | 10              |
    And I press "Save changes"
    And I should see "My user picture" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My user picture" "table_row"
    And the following fields match these values:
      | Element name | My user picture |
      | Width        | 10              |
      | Height       | 10              |
    And I press "Save changes"
    # QR Code.
    And I add the element "QR code" to page "1" of the "Custom certificate 1" certificate template
    And I set the following fields to these values:
      | Element name | My QR code |
      | Width        | 25         |
      | Height       | 15         |
    And I press "Save changes"
    And I should see "My QR code" in the "elementstable" "table"
    And I click on ".edit-icon" "css_element" in the "My QR code" "table_row"
    And the following fields match these values:
      | Element name | My QR code |
      | Width        | 25         |
      | Height       | 15         |
    And I press "Save changes"

  Scenario: Delete an element from a certificate template
    And I add the element "Background image" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I should see "Background image" in the "elementstable" "table"
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I should see "Student name" in the "elementstable" "table"
    And I click on ".delete-icon" "css_element" in the "Student name" "table_row"
    And I press "Cancel"
    And I should see "Background image" in the "elementstable" "table"
    And I should see "Student name" in the "elementstable" "table"
    And I click on ".delete-icon" "css_element" in the "Student name" "table_row"
    And I press "Continue"
    And I should see "Background image" in the "elementstable" "table"
    And I should not see "Student name" in the "elementstable" "table"

  @javascript @_file_upload
  Scenario: Test save and continue button when upload images.
    Given I add the element "Background image" to page "1" of the "Custom certificate 1" certificate template
    And "Save and continue" "button" should be visible
    And I upload "mod/customcert/tests/fixtures/test1.jpg" file to "Upload image" filemanager
    When I press "Save and continue"
    Then I should see "Course image: test1.jpg" in the "#id_fileid" "css_element"
    And I select "Course image: test1.jpg" from the "Image" singleselect
    And I press "Save changes"
    And I add the element "Image" to page "1" of the "Custom certificate 1" certificate template
    And "Save and continue" "button" should be visible
    And I upload "mod/customcert/tests/fixtures/test2.png" file to "Upload image" filemanager
    And I press "Save and continue"
    And I should see "Course image: test2.png" in the "#id_fileid" "css_element"
    And I select "Course image: test2.png" from the "Image" singleselect
    And I press "Save changes"
    And I add the element "Digital signature" to page "1" of the "Custom certificate 1" certificate template
    And "Save and continue" "button" should be visible
    And I upload "mod/customcert/tests/fixtures/test.crt" file to "Upload digital signature" filemanager
    And I press "Save and continue"
    And I should see "test.crt" in the "#id_signaturefileid" "css_element"
    And I select "Course image: test1.jpg" from the "Image" singleselect
    And I select "test.crt" from the "Digital signature" singleselect
    And I press "Save changes"
    And I add the element "QR code" to page "1" of the "Custom certificate 1" certificate template
    And "Save and continue" "button" should not be visible
    And I press "Cancel"
    And I add the element "User picture" to page "1" of the "Custom certificate 1" certificate template
    And "Save and continue" "button" should not be visible

  @javascript
  Scenario: Reposition elements using the React rearranger
    Given I add the element "Background image" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I should see "Background image" in the "elementstable" "table"
    When I follow "Reposition elements"
    And "Save and close" "button" should be visible
    And I press "Save and close"
    Then I should see "Background image" in the "elementstable" "table"

  @javascript @_file_upload
  Scenario: Save and continue in the reposition editor keeps the editor open and offers the uploaded image
    Given I add the element "Image" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "Image" "button" in the ".rearrange-elements-list" "css_element"
    And I press "Edit element"
    And I upload "mod/customcert/tests/fixtures/test1.jpg" file to "Upload image" filemanager
    When I click on "Save and continue" "button" in the ".modal.show.d-block .modal-content" "css_element"
    Then I should see "Course image: test1.jpg" in the "#id_fileid" "css_element"
    And ".modal.show.d-block .modal-content" "css_element" should exist
    And I select "Course image: test1.jpg" from the "Image" singleselect
    And I click on "Save changes" "button" in the ".modal.show.d-block .modal-content" "css_element"
    And ".modal.show.d-block .modal-content" "css_element" should not exist
    And I press "Edit element"
    And the field "Image" matches value "Course image: test1.jpg"

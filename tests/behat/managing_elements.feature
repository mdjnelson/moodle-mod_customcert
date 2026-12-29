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
    # Just to test there are no exceptions being thrown.
    And I follow "Reposition elements"
    And I press "Save and close"
    And I press "Save changes and preview"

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

  @javascript @_file_upload
  Scenario: Save and continue in the reposition editor keeps the editor open and offers the uploaded image
    Given I add the element "Image" to page "1" of the "Custom certificate 1" certificate template
    And I upload "mod/customcert/tests/fixtures/test1.jpg" file to "Upload image" filemanager
    And I press "Save and continue"
    And I select "Course image: test1.jpg" from the "Image" singleselect
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I click on ".fp-btn-add a" "css_element" in the "Edit element" "dialogue"
    And "File picker" "dialogue" should be visible
    And I press the escape key
    And "File picker" "dialogue" should not exist
    And "Edit element" "dialogue" should be visible
    And I upload "mod/customcert/tests/fixtures/test2.png" file to "Upload image" filemanager
    When I click on "Save and continue" "button" in the "Edit element" "dialogue"
    Then I should see "Course image: test2.png" in the "#id_fileid" "css_element"
    And "Edit element" "dialogue" should be visible
    And the focused element is "Element name" "field" in the "Edit element" "dialogue"
    And I select "Course image: test2.png" from the "Image" singleselect
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And "Edit element" "dialogue" should not exist
    And I click on "#pdf .element" "css_element"
    And the field "Image" matches value "Course image: test2.png"
    And I click on "Cancel" "button" in the "Edit element" "dialogue"
    And "Edit element" "dialogue" should not exist
    And I press "Save and close"

  @javascript
  Scenario: Save changes in the reposition editor saves the element and closes the editor
    Given I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the field "Element name" to "Renamed element"
    When I click on "Save changes" "button" in the "Edit element" "dialogue"
    Then "Edit element" "dialogue" should not exist
    And I press "Save and close"
    And I should see "Renamed element" in the "elementstable" "table"

  @javascript
  Scenario: Cancel and Escape in the reposition editor close it without saving
    Given I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the field "Element name" to "Cancelled name"
    When I click on "Cancel" "button" in the "Edit element" "dialogue"
    Then "Edit element" "dialogue" should not exist
    And I click on "#pdf .element" "css_element"
    And the field "Element name" matches value "Student name"
    And I set the field "Element name" to "Dismissed name"
    And I press the escape key
    And "Edit element" "dialogue" should not exist
    And I press "Save and close"
    And I should see "Student name" in the "elementstable" "table"
    And I should not see "Cancelled name" in the "elementstable" "table"
    And I should not see "Dismissed name" in the "elementstable" "table"

  @javascript
  Scenario: Positions saved in the reposition editor are the positions saved by Save and close
    Given the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the following fields to these values:
      | Reference point location | Top right |
      | Position X               | 95        |
      | Position Y               | 40        |
    When I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And the field "Reference point location" matches value "Top right"
    And the field "Position X" matches value "95"
    And the field "Position Y" matches value "40"
    And I set the field "Reference point location" to "Center"
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And the field "Reference point location" matches value "Center"
    And the field "Position X" matches value "95"
    And the field "Position Y" matches value "40"

  @javascript
  Scenario Outline: Changing only the reference point in the reposition editor keeps the element where it is
    # The position is not in the form, so the element stays where it is shown and the position that keeps it there is saved.
    # The element has a fixed width of 20mm, so the saved position does not depend on fonts: an element that starts at 80
    # on its left edge has its reference point at 90 when it is Center and at 100 when it is Top right.
    Given the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the following fields to these values:
      | Reference point location | Top left |
      | Position X               | 80       |
      | Position Y               | 35       |
      | Width                    | 20       |
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And the following config values are set as admin:
      | showposxy | 0 | customcert |
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And "Position X" "field" should not exist
    And I set the field "Reference point location" to "<refpoint>"
    When I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    Then the field "Reference point location" matches value "<refpoint>"
    And the field "Position X" matches value "<positionx>"
    And the field "Position Y" matches value "35"

    Examples:
      | refpoint  | positionx |
      | Center    | 90        |
      | Top right | 100       |

  @javascript
  Scenario: A blank position in the reposition editor is saved as zero
    Given the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the following fields to these values:
      | Position X | 80 |
      | Position Y | 35 |
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I click on "#pdf .element" "css_element"
    And I set the following fields to these values:
      | Position X |    |
      | Position Y | 55 |
    When I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    Then the field "Position X" matches value "0"
    And the field "Position Y" matches value "55"

  @javascript
  Scenario: Saving only the name in the reposition editor keeps an element that has been moved
    Given the following config values are set as admin:
      | showposxy | 0 | customcert |
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I drag "#pdf .element" "css_element" and I drop it in "#pdf" "css_element"
    And I click on "#pdf .element" "css_element"
    And I set the field "Element name" to "Moved element"
    When I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    Then the field "Element name" matches value "Moved element"
    And the field "Position X" does not match value "0"
    And the field "Position Y" does not match value "0"

  @javascript
  Scenario Outline: Changing the width of an element in the reposition editor keeps its saved position
    # The width is fixed in mm, so the position does not depend on fonts. The saved position is where the reference point is.
    Given the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the following fields to these values:
      | Reference point location | <refpoint> |
      | Position X               | 80         |
      | Position Y               | 35         |
      | Width                    | 20         |
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    And I set the field "Width" to "<width>"
    When I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And I follow "Reposition elements"
    And I click on "#pdf .element" "css_element"
    Then the field "Width" matches value "<width>"
    And the field "Position X" matches value "<positionx>"
    And the field "Position Y" matches value "35"

    Examples:
      | refpoint  | width | positionx |
      | Center    | 40    | 80        |
      | Center    | 10    | 80        |
      | Top right | 40    | 80        |
      | Top right | 10    | 80        |

  @javascript @_file_upload
  Scenario: Saving an element in the reposition editor keeps another element that has been moved
    Given the following config values are set as admin:
      | showposxy | 1 | customcert |
    And I add the element "Student name" to page "1" of the "Custom certificate 1" certificate template
    And I press "Save changes"
    And I add the element "Image" to page "1" of the "Custom certificate 1" certificate template
    And I upload "mod/customcert/tests/fixtures/test1.jpg" file to "Upload image" filemanager
    And I press "Save and continue"
    And I select "Course image: test1.jpg" from the "Image" singleselect
    And I press "Save changes"
    And I follow "Reposition elements"
    # The image is on top of the name, as both start in the corner.
    And I click on "#pdf .element:nth-child(2)" "css_element"
    And I set the following fields to these values:
      | Position X | 30  |
      | Position Y | 200 |
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I click on "#pdf .element:nth-child(1)" "css_element"
    And I set the following fields to these values:
      | Position X | 20 |
      | Position Y | 20 |
      | Width      | 20 |
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I drag "#pdf .element:nth-child(1)" "css_element" and I drop it in "#pdf" "css_element"
    And I click on "#pdf .element:nth-child(2)" "css_element"
    # A blank position is saved as zero, which only the reloaded form shows.
    And I set the field "Position X" to ""
    When I click on "Save and continue" "button" in the "Edit element" "dialogue"
    Then the field "Position X" matches value "0"
    And I set the field "Position X" to "50"
    And I click on "Save changes" "button" in the "Edit element" "dialogue"
    And I press "Save and close"
    And I follow "Reposition elements"
    And I click on "#pdf .element:nth-child(2)" "css_element"
    And the field "Position X" matches value "50"
    And the field "Position Y" matches value "200"
    And I click on "Cancel" "button" in the "Edit element" "dialogue"
    And I click on "#pdf .element:nth-child(1)" "css_element"
    And the field "Position Y" does not match value "20"
    And the field "Position X" does not match value "20"

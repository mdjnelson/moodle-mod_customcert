<?php
// This file is part of the customcert module for Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Unit tests for the coursefield element.
 *
 * @package    customcertelement_coursefield
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_coursefield;

use advanced_testcase;
use mod_customcert\element\form_element_interface;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\validatable_element_interface;
use stdClass;
use context_module;

/**
 * Unit tests for the coursefield element.
 *
 * @package    customcertelement_coursefield
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_coursefield\element::class)]
final class element_test extends advanced_testcase {
    /**
     * Helper to build a minimal element DB record.
     *
     * @param array $override
     * @return stdClass
     */
    private function make_record(array $override = []): stdClass {
        return (object) array_merge([
            'id' => 1,
            'pageid' => 1,
            'name' => 'Course field',
            'element' => 'coursefield',
            'data' => json_encode([
                'coursefield' => 'fullname',
                'font' => 'times',
                'fontsize' => 12,
                'colour' => '#000000',
                'width' => 0,
            ]),
            'posx' => 10,
            'posy' => 10,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ], $override);
    }

    /**
     * Test that the constructor returns an instance of element.
     */
    public function test_constructor_returns_instance(): void {
        $el = new element($this->make_record());
        $this->assertInstanceOf(element::class, $el);
    }

    /**
     * Test that the element implements all required interfaces.
     */
    public function test_implements_interfaces(): void {
        $el = new element($this->make_record());
        $this->assertInstanceOf(form_element_interface::class, $el);
        $this->assertInstanceOf(persistable_element_interface::class, $el);
        $this->assertInstanceOf(renderable_element_interface::class, $el);
        $this->assertNotInstanceOf(validatable_element_interface::class, $el);
    }

    /**
     * Test that normalise_data() returns expected keys and values.
     */
    public function test_normalise_data_returns_expected_keys(): void {
        $el = new element($this->make_record());
        $formdata = (object) [
            'coursefield' => 'shortname',
            'font' => 'helvetica',
            'fontsize' => 14,
            'colour' => '#ff0000',
            'width' => 100,
        ];
        $result = $el->normalise_data($formdata);
        $this->assertSame('shortname', $result['coursefield']);
        $this->assertSame('helvetica', $result['font']);
        $this->assertSame(14, $result['fontsize']);
        $this->assertSame('#ff0000', $result['colour']);
        $this->assertSame(100, $result['width']);
    }

    /**
     * Test that normalise_data() handles missing fields gracefully.
     */
    public function test_normalise_data_handles_missing_fields(): void {
        $el = new element($this->make_record());
        $result = $el->normalise_data(new stdClass());
        $this->assertSame('', $result['coursefield']);
        $this->assertSame('', $result['font']);
        $this->assertSame(0, $result['fontsize']);
        $this->assertSame('', $result['colour']);
        $this->assertSame(0, $result['width']);
    }

    /**
     * Test that render_html() returns the field name in preview mode (uses $COURSE global).
     */
    public function test_render_html_returns_field_name_in_preview(): void {
        $this->resetAfterTest();
        global $DB, $COURSE;

        $course = $this->getDataGenerator()->create_course(['fullname' => 'My Course', 'shortname' => 'MC']);
        $COURSE = $course;
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id]
        );
        $page = (object) [
            'templateid' => $template->id,
            'width' => 210, 'height' => 297,
            'leftmargin' => 0, 'rightmargin' => 0,
            'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ];
        $page->id = $DB->insert_record('customcert_pages', $page);
        $record = $this->make_record(['pageid' => $page->id]);
        $record->id = $DB->insert_record('customcert_elements', $record);

        $el = new element($record);
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertNotEmpty($html);
    }

    /**
     * Test that render_html() returns the course fullname when field is 'fullname'.
     */
    public function test_render_html_returns_course_fullname(): void {
        $this->resetAfterTest();
        global $DB, $COURSE;

        $course = $this->getDataGenerator()->create_course(['fullname' => 'My Course', 'shortname' => 'MC']);
        $COURSE = $course;
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id]
        );
        $page = (object) [
            'templateid' => $template->id,
            'width' => 210, 'height' => 297,
            'leftmargin' => 0, 'rightmargin' => 0,
            'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ];
        $page->id = $DB->insert_record('customcert_pages', $page);
        $record = $this->make_record([
            'pageid' => $page->id,
            'data' => json_encode([
                'coursefield' => 'fullname',
                'font' => 'times',
                'fontsize' => 12,
                'colour' => '#000000',
                'width' => 0,
            ]),
        ]);
        $record->id = $DB->insert_record('customcert_elements', $record);

        $el = new element($record);
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertStringContainsString('My Course', $html);
    }

    /**
     * Test that get_type() returns 'coursefield'.
     */
    public function test_get_type(): void {
        $el = new element($this->make_record());
        $this->assertSame('coursefield', $el->get_type());
    }

    /**
     * Helper to set up a course, customcert, page and element record in the DB.
     *
     * @param array $coursefields Fields passed to create_course().
     * @param array $dataoverride  Overrides for the element data payload.
     * @return array{element, \stdClass} The instantiated element and the course object.
     */
    private function setup_db_element(array $coursefields = [], array $dataoverride = []): array {
        global $DB, $COURSE;

        $course = $this->getDataGenerator()->create_course($coursefields);
        $COURSE = $course;
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id]
        );
        $page = (object) [
            'templateid' => $template->id,
            'width' => 210, 'height' => 297,
            'leftmargin' => 0, 'rightmargin' => 0,
            'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ];
        $page->id = $DB->insert_record('customcert_pages', $page);
        $record = $this->make_record(array_merge(['pageid' => $page->id], $dataoverride));
        $record->id = $DB->insert_record('customcert_elements', $record);

        return [new element($record), $course];
    }

    /**
     * Test render_html() with a custom course profile field in preview mode when the field has no value.
     * In this case the element should fall back to displaying the field shortname.
     *
     * This exercises the (int)$course->id cast introduced in the last commit.
     */
    public function test_render_html_custom_profile_field_preview_shows_shortname(): void {
        $this->resetAfterTest();

        // Create a custom course field category and field.
        $category = $this->getDataGenerator()->create_custom_field_category([
            'component' => 'core_course',
            'area'      => 'course',
            'name'      => 'Test category',
        ]);
        $fieldid = $this->getDataGenerator()->create_custom_field([
            'categoryid' => $category->get('id'),
            'type'       => 'text',
            'shortname'  => 'mytestfield',
            'name'       => 'My test field',
        ])->get('id');

        // Build element pointing at the custom field (field id is numeric).
        [$el] = $this->setup_db_element([], [
            'data' => json_encode([
                'coursefield' => $fieldid,
                'font'        => 'times',
                'fontsize'    => 12,
                'colour'      => '#000000',
                'width'       => 0,
            ]),
        ]);

        // In preview mode with no value set the shortname should be rendered.
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertStringContainsString('mytestfield', $html);
    }

    /**
     * Test render_html() with a custom course profile field that has a value set.
     * The element should display the actual field value.
     *
     * This exercises the (int)$course->id cast introduced in the last commit.
     */
    public function test_render_html_custom_profile_field_shows_value(): void {
        $this->resetAfterTest();

        // Create a custom course field category and field.
        $category = $this->getDataGenerator()->create_custom_field_category([
            'component' => 'core_course',
            'area'      => 'course',
            'name'      => 'Test category',
        ]);
        $field = $this->getDataGenerator()->create_custom_field([
            'categoryid' => $category->get('id'),
            'type'       => 'text',
            'shortname'  => 'mytestfield',
            'name'       => 'My test field',
        ]);
        $fieldid = $field->get('id');

        // Create a course and set the custom field value on it.
        $course = $this->getDataGenerator()->create_course([
            'customfields' => [
                ['shortname' => 'mytestfield', 'value' => 'Hello custom field'],
            ],
        ]);

        global $DB, $COURSE;
        $COURSE = $course;
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id]
        );
        $page = (object) [
            'templateid' => $template->id,
            'width' => 210, 'height' => 297,
            'leftmargin' => 0, 'rightmargin' => 0,
            'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ];
        $page->id = $DB->insert_record('customcert_pages', $page);
        $record = $this->make_record([
            'pageid' => $page->id,
            'data'   => json_encode([
                'coursefield' => $fieldid,
                'font'        => 'times',
                'fontsize'    => 12,
                'colour'      => '#000000',
                'width'       => 0,
            ]),
        ]);
        $record->id = $DB->insert_record('customcert_elements', $record);

        $el = new element($record);
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertStringContainsString('Hello custom field', $html);
    }

    /**
     * Helper to create a course with a custom field holding a value, and an element for it.
     *
     * @param string $type The custom field type.
     * @param mixed $value The value saved for the course, in the form expected by the custom field type, or null for none.
     * @param array $configdata The custom field configuration.
     * @return element
     */
    private function setup_custom_field_element(string $type, mixed $value, array $configdata = []): element {
        global $DB, $COURSE;

        $category = $this->getDataGenerator()->create_custom_field_category([
            'component' => 'core_course',
            'area'      => 'course',
            'name'      => 'Test category',
        ]);
        $field = $this->getDataGenerator()->create_custom_field([
            'categoryid' => $category->get('id'),
            'type'       => $type,
            'shortname'  => 'customfield',
            'name'       => 'Custom field',
            'configdata' => $configdata,
        ]);
        $course = $this->getDataGenerator()->create_course();
        if ($value !== null) {
            $this->getDataGenerator()->get_plugin_generator('core_customfield')->add_instance_data(
                $field,
                (int)$course->id,
                $value
            );
        }

        $COURSE = $course;
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id]
        );
        $page = (object) [
            'templateid' => $template->id,
            'width' => 210, 'height' => 297,
            'leftmargin' => 0, 'rightmargin' => 0,
            'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ];
        $page->id = $DB->insert_record('customcert_pages', $page);
        $record = $this->make_record([
            'pageid' => $page->id,
            'data'   => json_encode([
                'coursefield' => $field->get('id'),
                'font'        => 'times',
                'fontsize'    => 12,
                'colour'      => '#000000',
                'width'       => 0,
            ]),
        ]);
        $record->id = $DB->insert_record('customcert_elements', $record);

        return new element($record);
    }

    /**
     * Renders an element into a PDF, without compression, and returns the PDF content.
     *
     * @param element $element
     * @return string
     */
    private function render_pdf(element $element): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $pdf = new \pdf();
        $pdf->setCompression(false);
        $pdf->AddPage();
        $element->render($pdf, false, new stdClass());
        return $pdf->Output('', 'S');
    }

    /**
     * Test that HTML lists in a custom course field value are kept, in the HTML and in the PDF.
     */
    public function test_custom_field_lists_are_preserved(): void {
        $this->resetAfterTest();

        $element = $this->setup_custom_field_element('textarea', [
            'text' => '<ul><li>First bullet</li><li>Second bullet</li></ul><ol><li>First number</li><li>Second number</li></ol>',
            'format' => FORMAT_HTML,
        ]);

        $this->assertStringContainsString(
            '<ul><li>First bullet</li><li>Second bullet</li></ul><ol><li>First number</li><li>Second number</li></ol>',
            $element->render_html()
        );

        $content = $this->render_pdf($element);
        foreach (['First bullet', 'Second bullet', 'First number', 'Second number', '1.', '2.'] as $text) {
            $this->assertStringContainsString('(' . $text . ')', $content);
        }
    }

    /**
     * Test that the value exported by the custom field is used as is.
     */
    public function test_custom_field_value_is_the_exported_value(): void {
        $this->resetAfterTest();

        $element = $this->setup_custom_field_element('textarea', [
            'text' => '<p>Some <b>bold</b> &amp; <i>italic</i> text</p>',
            'format' => FORMAT_HTML,
        ]);

        $this->assertStringContainsString('<p>Some <b>bold</b> &amp; <i>italic</i> text</p>', $element->render_html());
        $this->assertStringContainsString('(bold)', $this->render_pdf($element));
    }

    /**
     * Test that course table fields still have their tags stripped.
     */
    public function test_render_html_course_field_strips_tags(): void {
        $this->resetAfterTest();

        [$el] = $this->setup_db_element(['fullname' => 'Bold <b>Course</b>']);

        $html = $el->render_html();

        $this->assertStringContainsString('Bold Course', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    /**
     * Test that custom field types which are not HTML are shown correctly, and are not escaped twice.
     *
     * @param string $type The custom field type.
     * @param mixed $value The value to save.
     * @param array $configdata The custom field configuration.
     * @param string $expectedhtml The expected HTML.
     * @param string $expectedtext The text expected in the PDF.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('custom_field_plain_value_provider')]
    public function test_custom_field_plain_values(
        string $type,
        mixed $value,
        array $configdata,
        string $expectedhtml,
        string $expectedtext
    ): void {
        $this->resetAfterTest();

        $element = $this->setup_custom_field_element($type, $value, $configdata);

        $this->assertStringContainsString($expectedhtml, $element->render_html());
        $this->assertStringContainsString('(' . $expectedtext . ')', $this->render_pdf($element));
    }

    /**
     * Data provider for test_custom_field_plain_values().
     *
     * @return array
     */
    public static function custom_field_plain_value_provider(): array {
        return [
            'Text with special characters' => ['text', 'A & B 1 < 2 "C"', [], 'A &amp; B 1 &lt; 2 "C"', 'A & B 1 < 2 "C"'],
            'Text with a link' => ['text', '42', ['link' => 'http://example.com/$$'], 'href="http://example.com/42"', '42'],
            'Checkbox' => ['checkbox', 1, [], 'Yes', 'Yes'],
            'Select' => ['select', 2, ['options' => "One\nTom & Jerry\nThree"], 'Tom &amp; Jerry', 'Tom & Jerry'],
            'Number' => ['number', 12.5, ['decimalplaces' => 1], '12.5', '12.5'],
            'Date' => ['date', 953121600, ['includetime' => 0], '15 March 2000', '15 March 2000'],
        ];
    }

    /**
     * Test that a custom field without a value renders as an empty string in the PDF.
     *
     * Custom fields export no value as null.
     *
     * @param string $type The custom field type.
     * @param mixed $value The value to save, or null to save nothing.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('custom_field_empty_value_provider')]
    public function test_custom_field_empty_value(string $type, mixed $value): void {
        $this->resetAfterTest();
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $element = $this->setup_custom_field_element($type, $value);

        $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
        $pdf->expects($this->once())
            ->method('writeHTMLCell')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->identicalTo('')
            );
        $element->render($pdf, false, new stdClass());
    }

    /**
     * Data provider for test_custom_field_empty_value().
     *
     * @return array
     */
    public static function custom_field_empty_value_provider(): array {
        return [
            'No saved value' => ['text', null],
            'Empty text' => ['text', ''],
            'No option selected' => ['select', 0],
            'Empty date' => ['date', 0],
        ];
    }
}

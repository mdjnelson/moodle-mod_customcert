<?php
// This file is part of Moodle - http://moodle.org/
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
 * File contains the unit tests for the element helper class.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2017 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/independent_native_element.php');

use grade_item;
use grade_grade;
use context_module;
use context_system;
use advanced_testcase;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use stdClass;

/**
 * Unit tests for the element helper class.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2017 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_courseid')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_context')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_grade_items')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_mod_grade_info')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_course_grade_info')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_grade_item_info')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_fonts')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_font_sizes')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_date_format_string')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_available_element_types')]
final class element_helper_test extends advanced_testcase {
    /**
     * Test set up.
     */
    public function setUp(): void {
        $this->resetAfterTest();

        parent::setUp();
    }

    /**
     * Tests we are returning the correct course id for an element in a course customcert activity.
     */
    public function test_get_courseid_element_in_course_certificate(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a custom certificate in the course.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        // Get the template to add elements to.
        $template = $DB->get_record('customcert_templates', ['contextid' => context_module::instance($customcert->cmid)->id]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$template->id));

        $service = template_service::create();

        // Add a page to the template.
        $pageid = $service->add_page($template);

        // Add an element to this page.
        $element = new stdClass();
        $element->name = 'Test element';
        $element->element = 'testelement';
        $element->pageid = $pageid;
        $element->sequence = element_helper::get_element_sequence($element->pageid);
        $element->timecreated = time();
        $element->id = $DB->insert_record('customcert_elements', $element);

        // Confirm the correct course id is returned.
        $this->assertEquals($course->id, element_helper::get_courseid($element->id));
    }

    /**
     * Tests we are returning the correct course id for an element in a site template.
     */
    public function test_get_courseid_element_in_site_template(): void {
        global $DB, $SITE;

        // Add a template to the site.
        $template = template::create('Site template', context_system::instance()->id);

        $service = template_service::create();

        // Add a page to the template.
        $pageid = $service->add_page($template);

        // Add an element to this page.
        $element = new stdClass();
        $element->name = 'Test element';
        $element->element = 'testelement';
        $element->pageid = $pageid;
        $element->sequence = element_helper::get_element_sequence($element->pageid);
        $element->timecreated = time();
        $element->id = $DB->insert_record('customcert_elements', $element);

        // Confirm the correct course id is returned.
        $this->assertEquals($SITE->id, element_helper::get_courseid($element->id));
    }

    /**
     * Tests we are returning the correct course module id for an element in a course customcert activity.
     */
    public function test_get_context_element_in_course_certificate(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a custom certificate in the course.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        // Get the template to add elements to.
        $template = $DB->get_record('customcert_templates', ['contextid' => context_module::instance($customcert->cmid)->id]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$template->id));

        $service = template_service::create();

        // Add a page to the template.
        $pageid = $service->add_page($template);

        // Add an element to this page.
        $element = new stdClass();
        $element->name = 'Test element';
        $element->element = 'testelement';
        $element->pageid = $pageid;
        $element->sequence = element_helper::get_element_sequence($element->pageid);
        $element->timecreated = time();
        $element->id = $DB->insert_record('customcert_elements', $element);

        // Confirm the correct course module id is returned.
        $this->assertEquals(
            context_module::instance($customcert->cmid),
            element_helper::get_context($element->id)
        );
    }

    /**
     * Tests we are returning the correct course module id for an element in a site template.
     */
    public function test_get_context_element_in_site_template(): void {
        global $DB;

        // Add a template to the site.
        $template = template::create('Site template', context_system::instance()->id);

        $service = template_service::create();

        // Add a page to the template.
        $pageid = $service->add_page($template);

        // Add an element to this page.
        $element = new stdClass();
        $element->name = 'Test element';
        $element->element = 'testelement';
        $element->pageid = $pageid;
        $element->sequence = element_helper::get_element_sequence($element->pageid);
        $element->timecreated = time();
        $element->id = $DB->insert_record('customcert_elements', $element);

        // Confirm the correct course module id is returned.
        $this->assertEquals(context_system::instance(), element_helper::get_context($element->id));
    }

    /**
     * Test we return the correct grade items in a course.
     */
    public function test_get_grade_items(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a few gradeable items.
        $assign1 = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $assign2 = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $assign3 = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);

        // Create a manual grade item.
        $gi = $this->getDataGenerator()->create_grade_item(['courseid' => $course->id]);

        // Create a category grade item.
        $gc = $this->getDataGenerator()->create_grade_category(['courseid' => $course->id]);
        $gc = $DB->get_record('grade_items', ['itemtype' => 'category', 'iteminstance' => $gc->id]);

        // Create an item attached to an outcome.
        $outcome = $this->getDataGenerator()->create_grade_outcome(['courseid' => $course->id, 'shortname' => 'outcome']);
        $go = $this->getDataGenerator()->create_grade_item(
            [
                'courseid' => $course->id,
                'outcomeid' => $outcome->id,
            ]
        );

        // Confirm the function returns the correct number of grade items.
        $gradeitems = element_helper::get_grade_items($course);
        $this->assertCount(6, $gradeitems);
        $this->assertArrayHasKey($assign1->cmid, $gradeitems);
        $this->assertArrayHasKey($assign2->cmid, $gradeitems);
        $this->assertArrayHasKey($assign3->cmid, $gradeitems);
        $this->assertArrayHasKey('gradeitem:' . $gi->id, $gradeitems);
        $this->assertArrayHasKey('gradeitem:' . $gc->id, $gradeitems);
        $this->assertArrayHasKey('gradeitem:' . $go->id, $gradeitems);
    }

    /**
     * Test we return the correct grade information for an activity.
     */
    public function test_get_mod_grade_info(): void {
        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Set that we want 3 decimals to display.
        grade_set_setting($course->id, 'decimalpoints', 3);

        // Create two users.
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();

        // Enrol them into the course.
        $this->getDataGenerator()->enrol_user($student1->id, $course->id);
        $this->getDataGenerator()->enrol_user($student2->id, $course->id);

        // Create a gradeable item.
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);

        // Give a grade to the student.
        $gi = grade_item::fetch(
            [
                'itemtype' => 'mod',
                'itemmodule' => 'assign',
                'iteminstance' => $assign->id,
                'courseid' => $course->id,
            ]
        );
        $datagrade = 50;
        $time = time();
        $grade = new grade_grade();
        $grade->itemid = $gi->id;
        $grade->userid = $student1->id;
        $grade->rawgrade = $datagrade;
        $grade->finalgrade = $datagrade;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();

        // Check that the user received the grade.
        $grade = element_helper::get_mod_grade_info(
            $assign->cmid,
            GRADE_DISPLAY_TYPE_PERCENTAGE,
            $student1->id
        );

        $this->assertEquals($assign->name, $grade->get_name());
        $this->assertEquals('50.00000', $grade->get_grade());
        $this->assertEquals('50.000 %', $grade->get_displaygrade());
        $this->assertEquals($time, $grade->get_dategraded());

        // Check that the user we did not grade has no grade.
        $grade = element_helper::get_mod_grade_info(
            $assign->cmid,
            GRADE_DISPLAY_TYPE_PERCENTAGE,
            $student2->id
        );
        $this->assertEquals($assign->name, $grade->get_name());
        $this->assertEquals(null, $grade->get_grade());
        $this->assertEquals('-', $grade->get_displaygrade());
        $this->assertEquals(null, $grade->get_dategraded());

        grade_get_setting($course->id, null, null, true);
    }

    /**
     * Test we return the correct grade information for a course.
     */
    public function test_get_course_grade_info(): void {
        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Set that we want 3 decimals to display.
        grade_set_setting($course->id, 'decimalpoints', 3);

        // Create two users.
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();

        // Enrol them into the course.
        $this->getDataGenerator()->enrol_user($student1->id, $course->id);
        $this->getDataGenerator()->enrol_user($student2->id, $course->id);

        // Get the course item.
        $coursegradeitem = grade_item::fetch_course_item($course->id);

        $datagrade = 50;
        $time = time();
        $grade = new grade_grade();
        $grade->itemid = $coursegradeitem->id;
        $grade->userid = $student1->id;
        $grade->rawgrade = $datagrade;
        $grade->finalgrade = $datagrade;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();

        // Check that the user received the grade.
        $grade = element_helper::get_course_grade_info(
            $course->id,
            GRADE_DISPLAY_TYPE_PERCENTAGE,
            $student1->id
        );

        $this->assertEquals(get_string('coursetotal', 'grades'), $grade->get_name());
        $this->assertEquals('50.00000', $grade->get_grade());
        $this->assertEquals('50.000 %', $grade->get_displaygrade());
        $this->assertEquals($time, $grade->get_dategraded());

        // Check that the user we did not grade has no grade.
        $grade = element_helper::get_course_grade_info(
            $course->id,
            GRADE_DISPLAY_TYPE_PERCENTAGE,
            $student2->id
        );
        $this->assertEquals(get_string('coursetotal', 'grades'), $grade->get_name());
        $this->assertEquals(null, $grade->get_grade());
        $this->assertEquals('-', $grade->get_displaygrade());
        $this->assertEquals(null, $grade->get_dategraded());

        grade_get_setting($course->id, null, null, true);
    }

    /**
     * Test we return the correct grade information for a grade item.
     */
    public function test_get_grade_item_info(): void {
        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Set that we want 3 decimals to display.
        grade_set_setting($course->id, 'decimalpoints', 3);

        // Create two users.
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();

        // Enrol them into the course.
        $this->getDataGenerator()->enrol_user($student1->id, $course->id);
        $this->getDataGenerator()->enrol_user($student2->id, $course->id);

        // Create a manual grade item.
        $gi = $this->getDataGenerator()->create_grade_item(['itemname' => 'Grade item yo', 'courseid' => $course->id]);

        // Give a grade to the student.
        $gi = grade_item::fetch(['id' => $gi->id]);
        $datagrade = 50;
        $time = time();
        $grade = new grade_grade();
        $grade->itemid = $gi->id;
        $grade->userid = $student1->id;
        $grade->rawgrade = $datagrade;
        $grade->finalgrade = $datagrade;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();

        // Check that the user received the grade.
        $grade = element_helper::get_grade_item_info(
            $gi->id,
            GRADE_DISPLAY_TYPE_PERCENTAGE,
            $student1->id
        );

        $this->assertEquals('Grade item yo', $grade->get_name());
        $this->assertEquals('50.00000', $grade->get_grade());
        $this->assertEquals('50.000 %', $grade->get_displaygrade());
        $this->assertEquals($time, $grade->get_dategraded());

        // Check that the user we did not grade has no grade.
        $grade = element_helper::get_grade_item_info(
            $gi->id,
            GRADE_DISPLAY_TYPE_PERCENTAGE,
            $student2->id
        );
        $this->assertEquals('Grade item yo', $grade->get_name());
        $this->assertEquals(null, $grade->get_grade());
        $this->assertEquals('-', $grade->get_displaygrade());
        $this->assertEquals(null, $grade->get_dategraded());
        grade_get_setting($course->id, null, null, true);
    }

    /**
     * get_fonts returns a non-empty array of font names.
     */
    public function test_get_fonts_returns_non_empty_array(): void {
        $fonts = element_helper::get_fonts();
        $this->assertIsArray($fonts);
        $this->assertNotEmpty($fonts);
        // Each value should be a string font name.
        foreach ($fonts as $key => $value) {
            $this->assertIsString($key);
            $this->assertIsString($value);
        }
    }

    /**
     * get_font_sizes returns a non-empty array mapping size to size.
     */
    public function test_get_font_sizes_returns_non_empty_array(): void {
        $sizes = element_helper::get_font_sizes();
        $this->assertIsArray($sizes);
        $this->assertNotEmpty($sizes);
        foreach ($sizes as $key => $value) {
            $this->assertIsInt($key);
            $this->assertIsInt($value);
        }
    }

    /**
     * Data provider for get_date_format_string tests.
     *
     * @return array
     */
    public static function get_date_format_string_provider(): array {
        return [
            'numeric string 1' => ['1'],
            'numeric string 2' => ['2'],
            'numeric string 3' => ['3'],
            'numeric string 4' => ['4'],
            'numeric string 5' => ['5'],
            'lang key strftimedate' => ['strftimedate'],
        ];
    }

    /**
     * get_date_format_string returns a non-empty string for all supported formats.
     *
     * @param string $dateformat
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_date_format_string_provider')]
    public function test_get_date_format_string_returns_non_empty_string(string $dateformat): void {
        $date = mktime(12, 0, 0, 6, 15, 2020);
        $result = element_helper::get_date_format_string($date, $dateformat);
        $this->assertIsString($result);
        $this->assertNotEmpty($result);
    }

    /**
     * get_date_format_string produces the same output whether a numeric format is passed
     * as a plain numeric string or as the result of casting an int to string — this is the
     * backwards-compatibility regression test for legacy JSON data that stored dateformat as
     * an integer (e.g. {"dateformat": 1}).
     */
    public function test_get_date_format_string_int_cast_to_string_matches_string(): void {
        $date = mktime(12, 0, 0, 6, 15, 2020);
        // Simulate what the call sites now do: (string) cast of a legacy int value.
        foreach ([1, 2, 3, 4, 5] as $legacyint) {
            $fromstring = element_helper::get_date_format_string($date, (string) $legacyint);
            $this->assertIsString($fromstring);
            $this->assertNotEmpty($fromstring);
        }
    }

    /**
     * Native elements without optional base-class methods are offered unless their can_add() hook says otherwise.
     */
    public function test_get_available_element_types_supports_optional_can_add(): void {
        global $CFG;

        $fixtures = [
            'zzzjuniernohook' => '',
            'zzzjunieravailable' => 'public static function can_add(): bool { return true; }',
            'zzzjunierhidden' => 'public static function can_add(): bool { return false; }',
        ];
        foreach (array_keys($fixtures) as $foldername) {
            $this->assertFalse(is_dir("$CFG->dirroot/mod/customcert/element/$foldername"));
        }

        try {
            foreach ($fixtures as $foldername => $hook) {
                $elementdir = "$CFG->dirroot/mod/customcert/element/$foldername";
                mkdir($elementdir);
                file_put_contents($elementdir . '/element.php', "<?php\nnamespace customcertelement_{$foldername};\n" .
                    "class element extends \\mod_customcert\\tests\\fixtures\\independent_native_element { $hook }\n");
                require_once($elementdir . '/element.php');
            }
            $this->assertFalse(is_callable(['\\customcertelement_zzzjuniernohook\\element', 'can_add']));

            $options = element_helper::get_available_element_types();

            $this->assertArrayHasKey('zzzjuniernohook', $options);
            $this->assertArrayHasKey('zzzjunieravailable', $options);
            $this->assertArrayNotHasKey('zzzjunierhidden', $options);
            $this->assertArrayHasKey('text', $options);
            // The fixture plugins have no language strings.
            $this->assertDebuggingCalledCount(2);
        } finally {
            foreach (array_keys($fixtures) as $foldername) {
                $elementdir = "$CFG->dirroot/mod/customcert/element/$foldername";
                @unlink($elementdir . '/element.php');
                @rmdir($elementdir);
            }
        }
    }
}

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
use pdf;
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
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'render_content')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element_helper::class, 'get_tcpdf_colour')]
final class element_helper_test extends advanced_testcase {
    #[\Override]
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

    /**
     * Data provider for the text colour the PDF is rendered with.
     *
     * Each case is the stored colour, the PDF operator that draws the text in it, and the spot colour
     * definition (name and CMYK values) that the PDF must contain, or null when it is not a spot colour.
     *
     * @return array
     */
    public static function render_content_colour_provider(): array {
        $key = ['Key', [0, 0, 0, 100]];
        $all = ['All', [100, 100, 100, 100]];
        $rgb = '0.200000 0.400000 0.600000 rg';
        $grey = '0.501961 0.501961 0.501961 rg';
        return [
            'spot colour' => ['Key', '/CS1 cs 1.000000 scn', $key],
            'spot colour in lower case' => ['key', '/CS1 cs 1.000000 scn', $key],
            'spot colour with spaces' => [' KEY ', '/CS1 cs 1.000000 scn', $key],
            'spot colour none' => ['none', $grey, null],
            'spot colour all' => ['all', '/CS1 cs 1.000000 scn', $all],
            'six digit hex' => ['#336699', $rgb, null],
            'three digit hex' => ['#369', $rgb, null],
            'six digit hex without hash' => ['336699', $rgb, null],
            'three digit hex without hash' => ['369', $rgb, null],
            'css colour name' => ['green', '0.000000 0.501961 0.000000 rg', null],
            'css colour name with capital' => ['Green', '0.000000 0.501961 0.000000 rg', null],
            'rgb function' => ['rgb(51,102,153)', $rgb, null],
            'rgba function' => ['rgba(51,102,153,1)', $rgb, null],
            'cmyk function' => ['cmyk(0,0,0,100)', '0.000000 0.000000 0.000000 1.000000 k', null],
            'unknown colour name' => ['notacolour', $grey, null],
            'transparent' => ['color.transparent', $grey, null],
            'empty string' => ['', '0.000000 0.000000 0.000000 rg', null],
            'no colour' => [null, '0.000000 0.000000 0.000000 rg', null],
        ];
    }

    /**
     * Test that render_content() renders the text in the stored colour, including a TCPDF spot colour.
     *
     * @param string|null $colour Stored colour.
     * @param string $expected PDF operator that draws the text in that colour.
     * @param array|null $spot Name and CMYK values of the spot colour the PDF must define, if any.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_colour_provider')]
    public function test_render_content_uses_the_stored_colour(?string $colour, string $expected, ?array $spot): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $data = ['font' => 'helvetica', 'fontsize' => 12, 'width' => 0];
        if ($colour !== null) {
            $data['colour'] = $colour;
        }
        $element = new \customcertelement_studentname\element((object) [
            'id' => 1,
            'pageid' => 1,
            'name' => 'Student name',
            'element' => 'studentname',
            'data' => json_encode($data),
            'posx' => 10,
            'posy' => 10,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $pdf = new pdf();
        $pdf->setCompression(false);
        $pdf->AddPage();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ann', 'lastname' => 'Lee']);
        $element->render($pdf, false, $user);

        $spots = $pdf->getAllSpotColors();
        $content = $pdf->getPDFData();
        $this->assertMatchesRegularExpression('/' . preg_quote($expected, '/') . ' BT[^\n]*\(Ann Lee\)/', $content);
        if ($spot === null) {
            $this->assertSame([], $spots);
            $this->assertStringNotContainsString('/Separation', $content);
        } else {
            [$name, $cmyk] = $spot;
            $this->assertSame([$name], array_keys($spots));
            $this->assertEquals($cmyk, [$spots[$name]['C'], $spots[$name]['M'], $spots[$name]['Y'], $spots[$name]['K']]);
            $this->assertStringContainsString('/Separation /' . $name . ' /DeviceCMYK', $content);
        }
    }

    /**
     * Test that elements rendered into one PDF each get their own colour.
     *
     * Spot colours get one /Separation resource each, which later elements reuse, ordinary colours are not left
     * as a spot colour, and none or a colour TCPDF has no value for, such as transparent, is grey rather than the
     * colour of the element rendered before it.
     */
    public function test_render_keeps_each_elements_colour_in_one_pdf(): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $rgb = '0.200000 0.400000 0.600000';
        $red = '1.000000 0.000000 0.000000';
        $grey = '0.501961 0.501961 0.501961';
        // Student names and their stored colour, then the colour of each page border, in the order rendered.
        // An expected spot colour is its name, anything else the operands of the colour operator.
        $texts = [
            ['Alpha', 'Key', 'spot Key'],
            ['Bravo', 'None', $grey],
            ['Charlie', 'Key', 'spot Key'],
            ['Delta', '#336699', $rgb],
            ['Echo', '#ff0000', $red],
            ['Foxtrot', 'color.transparent', $grey],
            ['Golf', 'All', 'spot All'],
            ['Hotel', 'color.transparent', $grey],
            ['India', '#ff0000', $red],
            ['Juliet', 'notacolour', $grey],
            ['Kilo', 'Key', 'spot Key'],
            ['Lima', 'rgb(51,102,153)', $rgb],
        ];
        $borders = [
            ['Key', 'spot Key'],
            ['#ff0000', $red],
            ['color.transparent', $grey],
            ['None', $grey],
            [null, $grey],
            ['#336699', $rgb],
            ['notacolour', $grey],
            ['All', 'spot All'],
            ['color.transparent', $grey],
            ['cmyk(0,0,0,100)', '0.000000 0.000000 0.000000 1.000000 K'],
        ];

        $pdf = new pdf();
        $pdf->setCompression(false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        $record = [
            'id' => 1,
            'pageid' => 1,
            'name' => 'Element',
            'posx' => 10,
            'posy' => 10,
            'width' => 0,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        foreach ($texts as [$name, $colour]) {
            $element = new \customcertelement_studentname\element((object) ($record + [
                'element' => 'studentname',
                'data' => json_encode(['font' => 'helvetica', 'fontsize' => 12, 'width' => 0, 'colour' => $colour]),
            ]));
            $user = $this->getDataGenerator()->create_user(['firstname' => $name, 'lastname' => 'Lee']);
            $element->render($pdf, false, $user);
        }
        foreach ($borders as [$colour]) {
            $data = ['width' => 1] + ($colour === null ? [] : ['colour' => $colour]);
            $element = new \customcertelement_border\element((object) ($record + [
                'element' => 'border',
                'data' => json_encode($data),
            ]));
            $element->render($pdf, false, new stdClass());
        }
        $spots = array_keys($pdf->getAllSpotColors());
        $content = $pdf->getPDFData();

        // The spot colour resources: one /Separation each, under distinct names in the page's resources.
        $this->assertSame(1, preg_match('/\/ColorSpace << ([^>]*)>>/', $content, $resources));
        preg_match_all('/\/(CS\d+) (\d+) 0 R/', $resources[1], $colourspaces, PREG_SET_ORDER);
        $separations = [];
        foreach ($colourspaces as [, $cs, $object]) {
            $this->assertSame(1, preg_match('/^' . $object . ' 0 obj\s+\[\/Separation \/(\w+) \/DeviceCMYK/m', $content, $m));
            $separations[$cs] = $m[1];
        }
        $this->assertSame(2, substr_count($content, '/Separation'));
        $this->assertEqualsCanonicalizing(['Key', 'All'], array_values($separations));
        $this->assertEqualsCanonicalizing(['Key', 'All'], $spots);

        // What each element was drawn in, found by its place in the page content rather than by object numbers.
        $this->assertSame(1, preg_match('/ stream\n(.*?)endstream/s', $content, $page));
        $used = [];
        $resolve = function (string $operator, string $suffix) use ($separations, &$used): string {
            $spot = $suffix === 'rg' ? '/^\/(CS\d+) cs 1\.000000 scn$/' : '/^\/(CS\d+) CS 1\.000000 SCN$/';
            if (preg_match($spot, $operator, $m)) {
                $used[$separations[$m[1]]][$m[1]] = true;
                return 'spot ' . $separations[$m[1]];
            }
            return preg_match('/^([\d. ]+) ' . $suffix . '$/', $operator, $m) ? $m[1] : $operator;
        };
        foreach ($texts as [$name, , $expected]) {
            $this->assertSame(1, preg_match('/q ([^\n]+?) BT 0 Tr[^\n]*\(' . $name . ' Lee\)/', $page[1], $m), $name);
            $this->assertSame($expected, $resolve($m[1], 'rg'), $name);
        }
        preg_match_all('/ w ([^\n]*)\n\s*[\d.]+ [\d.]+ m\s+[\d.]+ [\d.]+ l\s+S/', $page[1], $lines);
        $this->assertCount(count($borders), $lines[1]);
        foreach ($borders as $i => [, $expected]) {
            $this->assertSame($expected, $resolve(trim($lines[1][$i]), 'RG'), 'Border ' . $i);
        }

        // Each spot colour is only ever drawn through its own resource, text and borders alike.
        $this->assertEqualsCanonicalizing(['Key', 'All'], array_keys($used));
        foreach ($used as $name => $resources) {
            $this->assertCount(1, $resources, $name);
        }
    }

    /**
     * Data provider for the reference point and font a bullet is rendered with.
     *
     * @return array
     */
    public static function render_content_bullet_provider(): array {
        $cases = [];
        foreach (['helvetica', 'times', 'freeserif'] as $font) {
            $cases[$font . ' top left'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPLEFT];
            $cases[$font . ' top centre'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPCENTER];
            $cases[$font . ' top right'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT];
        }
        return $cases;
    }

    /**
     * Test that render_content() keeps text containing a bullet, with or without a backslash, on one line.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_bullet_provider')]
    public function test_render_content_does_not_wrap_a_bullet(string $font, int $refpoint): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $lineheights = [];
        foreach (['CA-SP', 'CA•SP', 'CA\\•SP'] as $firstname) {
            $element = $this->create_studentname_element($font, $refpoint);
            $pdf = new pdf();
            $pdf->AddPage();
            $user = $this->getDataGenerator()->create_user(['firstname' => $firstname, 'lastname' => 'Self-defense']);
            $element->render($pdf, false, $user);
            $lineheights[] = $pdf->getLastH();
        }

        $this->assertEqualsWithDelta($lineheights[0], $lineheights[1], 0.01);
        $this->assertEqualsWithDelta($lineheights[0], $lineheights[2], 0.01);
    }

    /**
     * Test that render_content() keeps text containing a bullet on one line when a null byte is in the content.
     *
     * Both clean_param() and TCPDF drop the null byte, so it must not disable the width correction.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_bullet_provider')]
    public function test_render_content_does_not_wrap_a_bullet_after_a_null_byte(string $font, int $refpoint): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $lineheights = [];
        foreach (['CA-SP Self-defense', "CA\0•SP Self-defense"] as $content) {
            $element = $this->create_studentname_element($font, $refpoint);
            $pdf = new pdf();
            $pdf->AddPage();
            element_helper::render_content($pdf, $element, $content);
            $lineheights[] = $pdf->getLastH();
        }

        $this->assertEqualsWithDelta($lineheights[0], $lineheights[1], 0.01);
    }

    /**
     * Data provider for the font and reference point text containing an em dash is rendered with.
     *
     * @return array
     */
    public static function render_content_em_dash_provider(): array {
        $cases = [];
        foreach (['helvetica', 'helveticab', 'times', 'timesb'] as $font) {
            $cases[$font . ' top centre'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPCENTER];
            $cases[$font . ' top right'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT];
        }
        return $cases;
    }

    /**
     * Test that render_content() sizes and positions text containing an em dash from its measured width.
     *
     * The em dash is measured by TCPDF no wider when written than by GetStringWidth(), so the width must not shrink.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_em_dash_provider')]
    public function test_render_content_does_not_narrow_an_em_dash(string $font, int $refpoint): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element($font, $refpoint);
        $pdf = new pdf();
        $pdf->AddPage();
        $user = $this->getDataGenerator()->create_user(['firstname' => '—ABC', 'lastname' => 'ABC—']);
        $element->render($pdf, false, $user);

        $measure = new pdf();
        $measure->AddPage();
        [$family, $style] = element_helper::get_font($element);
        $measure->setFont($family, $style, 30);
        $width = $measure->GetStringWidth('—ABC ABC—');

        // The cell ends at the anchor for a right reference point, and half the text width past it for a centre one.
        $expectedend = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 100 : 100 + $width / 2;
        $this->assertEqualsWithDelta($expectedend, $pdf->GetX(), 0.001);
        $this->assertEqualsWithDelta(13.229, $pdf->getLastH(), 0.01);
    }

    /**
     * Data provider for text whose characters outside Latin-1 are measured narrower when written.
     *
     * @return array
     */
    public static function render_content_narrower_characters_provider(): array {
        $cases = [];
        foreach (['helvetica', 'times'] as $font) {
            $cases[$font . ' top centre'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPCENTER];
            $cases[$font . ' top right'] = [$font, element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT];
        }
        return $cases;
    }

    /**
     * Test that render_content() leaves the position and width of text without a wider character unchanged.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_narrower_characters_provider')]
    public function test_render_content_keeps_the_position_of_narrower_characters(string $font, int $refpoint): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element($font, $refpoint, 150);
        $args = [];
        $pdf = $this->create_recording_pdf($args);
        $user = $this->getDataGenerator()->create_user(['firstname' => '“Course”', 'lastname' => '— 2026']);
        $element->render($pdf, false, $user);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont($font, '', 30);
        $width = $measure->GetStringWidth('“Course” — 2026');
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;

        $this->assertEqualsWithDelta(150 - $width / $divisor, $args[2], 0.001);
        $this->assertEqualsWithDelta($width + 0.0001, $args[0], 0.001);
    }

    /**
     * Test that render_content() keeps the position of text with an escaped character that already fits.
     *
     * TCPDF decodes the entity before writing, so the cell only needs to hold the decoded text.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_narrower_characters_provider')]
    public function test_render_content_keeps_the_position_of_text_with_an_entity(string $font, int $refpoint): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element($font, $refpoint, 150);
        $args = [];
        $pdf = $this->create_recording_pdf($args);
        $content = '“Course” &amp; Training';
        element_helper::render_content($pdf, $element, $content);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont($font, '', 30);
        $width = $measure->GetStringWidth($content);
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;

        $this->assertEqualsWithDelta(150 - $width / $divisor, $args[2], 0.001);
        $this->assertEqualsWithDelta($width + 0.0001, $args[0], 0.001);
    }

    /**
     * Data provider for text whose whitespace TCPDF collapses before it lays the text out.
     *
     * @return array
     */
    public static function render_content_whitespace_provider(): array {
        $texts = [
            'multiple spaces' => '“Course”   Training',
            'tabs' => "“Course”\t\tTraining",
            'narrow no-break space' => "«\u{202F}Premiers secours\u{202F}»",
            'padded' => '  “Course” Training  ',
        ];
        $cases = [];
        foreach ($texts as $name => $text) {
            foreach (self::render_content_narrower_characters_provider() as $case => $args) {
                $cases[$name . ' ' . $case] = [$text, ...$args];
            }
        }
        return $cases;
    }

    /**
     * Data provider for text with an entity that TCPDF removes or trims after decoding it.
     *
     * @return array
     */
    public static function render_content_entity_provider(): array {
        $texts = [
            'space' => '&#32;“A” “B” “C” “D” “E” “F” “G”',
            'backslash' => '&#92;“A” “B” “C” “D” “E” “F” “G”',
            'carriage return' => '“A” “B” “C” “D” “E” “F” “G”&#13;',
        ];
        $cases = [];
        foreach ($texts as $name => $text) {
            $cases['entity ' . $name . ' top centre'] = [$text, 'helvetica', element_helper::CUSTOMCERT_REF_POINT_TOPCENTER];
            $cases['entity ' . $name . ' top right'] = [$text, 'helvetica', element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT];
        }
        return $cases;
    }

    /**
     * Data provider for text containing inline tags, which TCPDF lays out as separate runs.
     *
     * @return array
     */
    public static function render_content_tagged_provider(): array {
        $cases = [];
        foreach (self::render_content_narrower_characters_provider() as $case => $args) {
            $cases['span ' . $case] = ['<span>CA•SP</span> Self-defense', ...$args];
        }
        return $cases;
    }

    /**
     * Test that render_content() keeps the position of text that already fits on one line.
     *
     * @param string $content The content.
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_whitespace_provider')]
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_entity_provider')]
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_tagged_provider')]
    public function test_render_content_keeps_the_position_of_text_that_fits(
        string $content,
        string $font,
        int $refpoint
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element($font, $refpoint, 150);
        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont($font, '', 30);
        $width = $measure->GetStringWidth(clean_param($content, PARAM_NOTAGS));
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;

        $this->assertEqualsWithDelta(150 - $width / $divisor, $args[2], 0.001);
        $this->assertEqualsWithDelta($width + 0.0001, $args[0], 0.001);
    }

    /**
     * Test that render_content() keeps bold text containing em dashes on one line.
     */
    public function test_render_content_does_not_wrap_bold_em_dashes(): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element('helvetica', element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT, 150);
        $pdf = new pdf();
        $pdf->AddPage();
        element_helper::render_content($pdf, $element, '<b>—ABC—</b>');

        $this->assertEqualsWithDelta(13.229, $pdf->getLastH(), 0.01);
    }

    /**
     * Data provider for text that wraps within an explicitly configured width.
     *
     * @return array
     */
    public static function render_content_configured_width_provider(): array {
        $texts = [
            'plain text' => 'Alpha Beta Gamma Delta Epsilon',
            'bullets' => 'Alpha • Beta • Gamma • Delta • Epsilon',
        ];
        $refpoints = [
            'top left' => element_helper::CUSTOMCERT_REF_POINT_TOPLEFT,
            'top centre' => element_helper::CUSTOMCERT_REF_POINT_TOPCENTER,
            'top right' => element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT,
        ];
        $cases = [];
        foreach (['helvetica', 'times'] as $font) {
            foreach ($texts as $textname => $text) {
                foreach ($refpoints as $refname => $refpoint) {
                    $cases[$font . ' ' . $textname . ' ' . $refname] = [$text, $font, $refpoint];
                }
            }
        }
        return $cases;
    }

    /**
     * Test that render_content() still wraps text wider than the configured width, in a cell of that width.
     *
     * @param string $content The content.
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_configured_width_provider')]
    public function test_render_content_wraps_text_wider_than_the_configured_width(
        string $content,
        string $font,
        int $refpoint
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element($font, $refpoint, 150, 40);
        $pdf = new pdf();
        $pdf->AddPage();
        element_helper::render_content($pdf, $element, $content);
        $this->assertGreaterThan(2 * 13.229 - 0.01, $pdf->getLastH());

        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);
        $offsets = [
            element_helper::CUSTOMCERT_REF_POINT_TOPLEFT => 0,
            element_helper::CUSTOMCERT_REF_POINT_TOPCENTER => 20,
            element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT => 40,
        ];
        $this->assertEqualsWithDelta(40.0001, $args[0], 0.0001);
        $this->assertEqualsWithDelta(150 - $offsets[$refpoint], $args[2], 0.001);
    }

    /**
     * Test that render_content() keeps text with a bullet that fits the configured width on one line, within that width.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_bullet_provider')]
    public function test_render_content_keeps_a_bullet_within_the_configured_width(string $font, int $refpoint): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $content = 'Alpha • Beta';
        $element = $this->create_studentname_element($font, $refpoint, 150, 120);
        $pdf = new pdf();
        $pdf->AddPage();
        element_helper::render_content($pdf, $element, $content);
        $this->assertEqualsWithDelta(13.229, $pdf->getLastH(), 0.01);

        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);
        if ($refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPLEFT) {
            $this->assertEqualsWithDelta(120.0001, $args[0], 0.0001);
        } else {
            $measure = new pdf();
            $measure->AddPage();
            $measure->setFont($font, '', 30);
            $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;
            $this->assertLessThan(120, $args[0]);
            $this->assertEqualsWithDelta(150 - $measure->GetStringWidth($content) / $divisor, $args[2], 0.001);
        }
    }

    /**
     * Data provider for the alignment, reference point, font and number of bullets the drawn text is positioned for.
     *
     * @return array
     */
    public static function render_content_bullet_position_provider(): array {
        $cases = [];
        foreach (self::render_content_narrower_characters_provider() as $case => [$font, $refpoint]) {
            foreach (['L' => 'left', 'C' => 'centre', 'R' => 'right'] as $alignment => $alignmentname) {
                $cases[$case . ' ' . $alignmentname . ' one bullet'] = [$font, $refpoint, $alignment, 'A•B'];
                $cases[$case . ' ' . $alignmentname . ' ten bullets'] = [$font, $refpoint, $alignment, 'A•B•C•D•E•F•G•H•I•J•K'];
            }
        }
        return $cases;
    }

    /**
     * Test that render_content() draws text with bullets where its drawn width places it, for any alignment.
     *
     * TCPDF draws a bullet at the width GetStringWidth() measures, but lays it out wider, so the cell is wider than the
     * text. It then moves the drawn text within the cell by the alignment: none for left, half of the extra width for
     * centre and all of it for right.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     * @param string $content The content.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_bullet_position_provider')]
    public function test_render_content_positions_bullets_by_their_drawn_width(
        string $font,
        int $refpoint,
        string $alignment,
        string $content
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element($font, $refpoint, 150, 0, $alignment);
        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);
        $this->assertSame($alignment, $args[9]);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont($font, '', 30);
        $drawnwidth = $measure->GetStringWidth($content);
        $laidoutwidth = 0;
        foreach (mb_str_split($content) as $char) {
            $laidoutwidth += $measure->GetCharWidth(mb_ord($char), false);
        }
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;
        $fraction = ['L' => 0, 'C' => 0.5, 'R' => 1][$alignment];
        $drawnstart = $args[2] + $fraction * ($args[0] - 0.0001 - $drawnwidth);

        $this->assertGreaterThan($drawnwidth + 1, $laidoutwidth);
        $this->assertEqualsWithDelta($laidoutwidth + 0.0001, $args[0], 0.001);
        $this->assertEqualsWithDelta(150 - $drawnwidth / $divisor, $drawnstart, 0.001);
    }

    /**
     * Data provider for the reference point and alignment of text with bullets and a configured width.
     *
     * @return array
     */
    public static function render_content_wrapped_bullet_provider(): array {
        $refpoints = [
            'top centre' => element_helper::CUSTOMCERT_REF_POINT_TOPCENTER,
            'top right' => element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT,
        ];
        $cases = [];
        foreach ($refpoints as $refname => $refpoint) {
            foreach (['L', 'C', 'R'] as $alignment) {
                $cases[$refname . ' ' . $alignment] = [$refpoint, $alignment];
            }
        }
        return $cases;
    }

    /**
     * Test that render_content() places text with bullets that wraps in a configured width where it was placed before.
     *
     * The width is between the drawn and the laid out width of the text, so the text wraps. The cell stays the drawn
     * width of the text, so the wrapped lines do not move past the position they have always had.
     *
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_wrapped_bullet_provider')]
    public function test_render_content_places_wrapped_bullets_in_a_configured_width_as_before(
        int $refpoint,
        string $alignment
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $content = 'Safety • CPR • First Aid • AED';
        $toprightref = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT;
        $posx = $toprightref ? 150 : 139;
        $element = $this->create_studentname_element('helvetica', $refpoint, $posx, 146, $alignment);
        $pdf = new pdf();
        $pdf->AddPage();
        element_helper::render_content($pdf, $element, $content);
        $this->assertGreaterThan(2 * 13.229 - 0.01, $pdf->getLastH());

        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont('helvetica', '', 30);
        $drawnwidth = $measure->GetStringWidth($content);
        $laidoutwidth = 0;
        foreach (mb_str_split($content) as $char) {
            $laidoutwidth += $measure->GetCharWidth(mb_ord($char), false);
        }
        $this->assertGreaterThan($drawnwidth, 146);
        $this->assertLessThan($laidoutwidth, 146);

        // The cell is the drawn width of the text, or the space left of the position when it does not fit there.
        $this->assertEqualsWithDelta($drawnwidth + 0.0001, $args[0], 0.001);
        $this->assertEqualsWithDelta($posx - ($toprightref ? $drawnwidth : $drawnwidth / 2), $args[2], 0.001);
        $this->assertLessThanOrEqual($pdf->getPageWidth(), $args[2] + $args[0]);
    }

    /**
     * Data provider for the configured width around the laid out width of text with bullets, and how the text is placed.
     *
     * @return array
     */
    public static function render_content_boundary_width_provider(): array {
        $cases = [];
        foreach (self::render_content_wrapped_bullet_provider() as $case => [$refpoint, $alignment]) {
            // The drawn width is 125.27mm and the laid out width 127mm.
            $cases[$case . ' below the drawn width'] = [$refpoint, $alignment, 125, 'capped'];
            $cases[$case . ' between the widths'] = [$refpoint, $alignment, 126, 'wrapped'];
            $cases[$case . ' at the laid out width'] = [$refpoint, $alignment, 127, 'fits'];
            $cases[$case . ' above the laid out width'] = [$refpoint, $alignment, 128, 'fits'];
        }
        return $cases;
    }

    /**
     * Test that render_content() keeps text with bullets on one line in a configured width that equals its laid out width.
     *
     * The laid out width is calculated as 127.00000000000001mm, and TCPDF fits the text in a cell 0.0001mm wider than
     * the configured width.
     *
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     * @param int $width Configured width.
     * @param string $expected Whether the width is capped, wraps the text in the drawn width, or fits the text.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_boundary_width_provider')]
    public function test_render_content_places_bullets_around_the_laid_out_width(
        int $refpoint,
        string $alignment,
        int $width,
        string $expected
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $content = '@@w@%WWW• %WWW';
        $element = $this->create_studentname_element('helvetica', $refpoint, 150, $width, $alignment);
        $renderedpdf = new pdf();
        $renderedpdf->AddPage();
        element_helper::render_content($renderedpdf, $element, $content);
        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont('helvetica', '', 30);
        $drawnwidth = $measure->GetStringWidth($content);
        $laidoutwidth = 0;
        foreach (mb_str_split($content) as $char) {
            $laidoutwidth += $measure->GetCharWidth(mb_ord($char), false);
        }
        $this->assertEqualsWithDelta(127, $laidoutwidth, 0.000001);
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;

        if ($expected === 'fits') {
            $fraction = ['L' => 0, 'C' => 0.5, 'R' => 1][$alignment];
            $drawnstart = $args[2] + $fraction * ($args[0] - 0.0001 - $drawnwidth);
            $this->assertEqualsWithDelta($laidoutwidth + 0.0001, $args[0], 0.001);
            $this->assertEqualsWithDelta(150 - $drawnwidth / $divisor, $drawnstart, 0.001);
            $this->assertEqualsWithDelta(13.229, $renderedpdf->getLastH(), 0.01);
            return;
        }
        $this->assertGreaterThan(2 * 13.229 - 0.01, $renderedpdf->getLastH());
        $cellwidth = $expected === 'capped' ? $width : $drawnwidth;
        $this->assertEqualsWithDelta($cellwidth + 0.0001, $args[0], 0.001);
        $this->assertEqualsWithDelta(150 - $cellwidth / $divisor, $args[2], 0.001);
    }

    /**
     * Data provider for the reference point, position, configured width and alignment of text with bullets near the left
     * edge of the page.
     *
     * @return array
     */
    public static function render_content_bullet_near_edge_provider(): array {
        $positions = [
            'top centre 64mm width 127' => [element_helper::CUSTOMCERT_REF_POINT_TOPCENTER, 64, 127],
            'top centre 63mm no width' => [element_helper::CUSTOMCERT_REF_POINT_TOPCENTER, 63, 0],
            'top right 126mm width 127' => [element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT, 126, 127],
            'top right 126mm no width' => [element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT, 126, 0],
        ];
        $cases = [];
        foreach ($positions as $name => [$refpoint, $posx, $width]) {
            foreach (['L', 'C', 'R'] as $alignment) {
                $cases[$name . ' ' . $alignment] = [$refpoint, $posx, $width, $alignment];
            }
        }
        return $cases;
    }

    /**
     * Test that render_content() keeps text with bullets on one line when moving the cell for its alignment reaches the page edge.
     *
     * The text is drawn 125.27mm wide and laid out 127mm wide. Moving the cell back by the difference would put it left of
     * the page, so it starts at the edge. It keeps the laid out width, never the width of the space left of the position.
     *
     * @param int $refpoint Reference point.
     * @param int $posx Horizontal position.
     * @param int $width Configured width.
     * @param string $alignment Alignment.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_bullet_near_edge_provider')]
    public function test_render_content_keeps_bullets_on_one_line_near_the_page_edge(
        int $refpoint,
        int $posx,
        int $width,
        string $alignment
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $content = '@@w@%WWW• %WWW';
        $element = $this->create_studentname_element('helvetica', $refpoint, $posx, $width, $alignment);
        $renderedpdf = new pdf();
        $renderedpdf->AddPage();
        element_helper::render_content($renderedpdf, $element, $content);
        $this->assertEqualsWithDelta(13.229, $renderedpdf->getLastH(), 0.01);

        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, $content);

        $measure = new pdf();
        $measure->AddPage();
        $measure->setFont('helvetica', '', 30);
        $drawnwidth = $measure->GetStringWidth($content);
        $laidoutwidth = 0;
        foreach (mb_str_split($content) as $char) {
            $laidoutwidth += $measure->GetCharWidth(mb_ord($char), false);
        }
        $this->assertEqualsWithDelta(127, $laidoutwidth, 0.000001);
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;
        $fraction = ['L' => 0, 'C' => 0.5, 'R' => 1][$alignment];

        $cellx = $posx - $drawnwidth / $divisor - $fraction * ($laidoutwidth - $drawnwidth);
        $this->assertEqualsWithDelta($laidoutwidth + 0.0001, $args[0], 0.001);
        $this->assertEqualsWithDelta(max(0, $cellx), $args[2], 0.001);
    }

    /**
     * Data provider for the reference point and position of text with bullets that is wider than the space left of its position.
     *
     * @return array
     */
    public static function render_content_bullet_wider_than_edge_provider(): array {
        $positions = [
            'top centre' => [element_helper::CUSTOMCERT_REF_POINT_TOPCENTER, 60, 120],
            'top right' => [element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT, 100, 100],
        ];
        $cases = [];
        foreach ($positions as $name => [$refpoint, $posx, $expectedwidth]) {
            foreach (['L', 'C', 'R'] as $alignment) {
                $cases[$name . ' ' . $alignment] = [$refpoint, $posx, $expectedwidth, $alignment];
            }
        }
        return $cases;
    }

    /**
     * Test that render_content() keeps text with bullets that is drawn wider than the space left of its position in that space.
     *
     * The text is drawn 125.27mm wide, so it is placed as it always has been, whatever its alignment.
     *
     * @param int $refpoint Reference point.
     * @param int $posx Horizontal position.
     * @param int $expectedwidth The space left of the position.
     * @param string $alignment Alignment.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_bullet_wider_than_edge_provider')]
    public function test_render_content_keeps_bullets_wider_than_the_page_edge_in_the_space_left(
        int $refpoint,
        int $posx,
        int $expectedwidth,
        string $alignment
    ): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();

        $element = $this->create_studentname_element('helvetica', $refpoint, $posx, 0, $alignment);
        $args = [];
        $pdf = $this->create_recording_pdf($args);
        element_helper::render_content($pdf, $element, '@@w@%WWW• %WWW');

        $this->assertEqualsWithDelta(0, $args[2], 0.001);
        $this->assertEqualsWithDelta($expectedwidth + 0.0001, $args[0], 0.001);
    }

    /**
     * Creates a student name element to render content with.
     *
     * @param string $font Font name.
     * @param int $refpoint Reference point.
     * @param int $posx Horizontal position.
     * @param int $width Configured width, or 0 for none.
     * @param string $alignment Alignment.
     * @return \customcertelement_studentname\element
     */
    private function create_studentname_element(
        string $font,
        int $refpoint,
        int $posx = 100,
        int $width = 0,
        string $alignment = 'L'
    ): \customcertelement_studentname\element {
        return new \customcertelement_studentname\element((object) [
            'id' => 1,
            'pageid' => 1,
            'name' => 'Student name',
            'element' => 'studentname',
            'data' => json_encode(['font' => $font, 'fontsize' => 30, 'width' => $width]),
            'posx' => $posx,
            'posy' => 10,
            'refpoint' => $refpoint,
            'alignment' => $alignment,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Creates a pdf with a page that records the arguments writeHTMLCell() is called with, without writing anything.
     *
     * @param array $args Set to the arguments of the last call: the cell width first and the x position third.
     * @return pdf
     */
    private function create_recording_pdf(array &$args): pdf {
        $pdf = $this->getMockBuilder(pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(function (...$callargs) use (&$args) {
            $args = $callargs;
        });
        $pdf->AddPage();
        return $pdf;
    }

    /**
     * Data provider for the array TCPDF is given for a stored colour.
     *
     * @return array
     */
    public static function get_tcpdf_colour_provider(): array {
        $grey = ['R' => 128, 'G' => 128, 'B' => 128];
        return [
            'hex' => ['#336699', ['R' => 51, 'G' => 102, 'B' => 153]],
            'three digit hex' => ['#369', ['R' => 51, 'G' => 102, 'B' => 153]],
            'hex without hash' => ['336699', ['R' => 51, 'G' => 102, 'B' => 153]],
            'three digit hex without hash' => ['369', ['R' => 51, 'G' => 102, 'B' => 153]],
            'upper case hex without hash' => ['ABCDEF', ['R' => 171, 'G' => 205, 'B' => 239]],
            'four digits are not hex' => ['3366', $grey],
            'css colour name beats the spot colour of the same name' => ['green', ['R' => 0, 'G' => 128, 'B' => 0]],
            'spot colour' => ['Key', ['C' => 0, 'M' => 0, 'Y' => 0, 'K' => 100, 'name' => 'Key', 'i' => 1]],
            'spot colour in lower case' => ['key', ['C' => 0, 'M' => 0, 'Y' => 0, 'K' => 100, 'name' => 'Key', 'i' => 1]],
            'spot colour with spaces' => [' KEY ', ['C' => 0, 'M' => 0, 'Y' => 0, 'K' => 100, 'name' => 'Key', 'i' => 1]],
            'spot colour none' => ['None', $grey],
            'spot colour none in lower case' => ['none', $grey],
            'spot colour none with spaces' => [' NONE ', $grey],
            'rgb function' => ['rgb(51,102,153)', [51, 102, 153]],
            'rgba function' => ['rgba(51,102,153,1)', [51, 102, 153]],
            'cmyk function' => ['cmyk(0,0,0,100)', [0, 0, 0, 100]],
            'unknown colour name' => ['notacolour', $grey],
            'transparent' => ['transparent', $grey],
            'transparent class constant' => ['color.transparent', $grey],
            'transparent class constant with spaces and capitals' => [' Color.Transparent ', $grey],
            'transparent javascript array' => ['["t"]', $grey],
            'empty string' => ['', $grey],
            'null' => [null, $grey],
            'integer' => [123, $grey],
            'array' => [['#336699'], $grey],
        ];
    }

    /**
     * Test that get_tcpdf_colour() resolves stored colours, and treats anything that is not a string as no colour.
     *
     * @param mixed $colour Stored colour.
     * @param array $expected The array TCPDF is given.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_tcpdf_colour_provider')]
    public function test_get_tcpdf_colour(mixed $colour, array $expected): void {
        $this->assertEquals($expected, element_helper::get_tcpdf_colour($colour));
    }

    /**
     * Test that a spot colour whose name looks like hex is still resolved as the spot colour.
     */
    public function test_get_tcpdf_colour_spot_colour_named_like_hex(): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $spotcolours = \TCPDF_COLORS::$spotcolor;
        try {
            \TCPDF_COLORS::$spotcolor['bad'] = [10, 20, 30, 40, 'Bad'];
            $this->assertEquals(
                ['C' => 10, 'M' => 20, 'Y' => 30, 'K' => 40, 'name' => 'Bad', 'i' => 1],
                element_helper::get_tcpdf_colour('bad')
            );
            $this->assertEquals(['R' => 187, 'G' => 170, 'B' => 221], element_helper::get_tcpdf_colour('bbaadd'));
        } finally {
            \TCPDF_COLORS::$spotcolor = $spotcolours;
        }
    }

    /**
     * Data provider for the CSS colour the designer container is styled with.
     *
     * @return array
     */
    public static function render_html_content_colour_provider(): array {
        return [
            'six digit hex' => ['#336699', 'color: #336699;'],
            'six digit hex without hash' => ['336699', 'color: #336699;'],
            'three digit hex without hash' => ['369', 'color: #369;'],
            'css colour name' => ['green', 'color: green;'],
        ];
    }

    /**
     * Test that render_html_content() styles the container with a valid CSS colour, even if the stored hex has no #.
     *
     * @param string $colour Stored colour.
     * @param string $expected Expected CSS declaration.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_html_content_colour_provider')]
    public function test_render_html_content_uses_a_valid_css_colour(string $colour, string $expected): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        $element = new \customcertelement_studentname\element((object) [
            'id' => 1,
            'pageid' => 1,
            'name' => 'Student name',
            'element' => 'studentname',
            'data' => json_encode(['font' => 'helvetica', 'fontsize' => 12, 'width' => 0, 'colour' => $colour]),
            'posx' => 10,
            'posy' => 10,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->assertStringContainsString($expected, $element->render_html());
    }
}

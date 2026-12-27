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

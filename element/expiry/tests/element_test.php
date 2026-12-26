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
 * Unit tests for the expiry element.
 *
 * @package    customcertelement_expiry
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_expiry;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;
use context_module;
use mod_customcert\edit_element_form;
use mod_customcert\element\form_element_interface;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\validatable_element_interface;
use mod_customcert\element_helper;
use mod_customcert\export\datatypes\format_error;
use mod_customcert\export\template_appendix_manager_interface;
use mod_customcert\export\template_import_logger_interface;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use mod_customcert\template;
use MoodleQuickForm;
use DateTimeImmutable;
use DateTimeZone;
use grade_grade;
use grade_item;
use grade_outcome;
use mod_customcert\service\date_source_resolver;
use pdf;
use stdClass;

global $CFG;

require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Unit tests for the expiry element.
 *
 * @package    customcertelement_expiry
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_expiry\exporter::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'calculate_expiry_time')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'normalise_data')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'validate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'build_form')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'prepare_form')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'render_html')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'render')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'get_expiry_date')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'get_expiry_html')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'has_expiry')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'validate_interval')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\export\element::class, 'import')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\export\template::class, 'import')]
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_expiry\element::class)]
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
            'name' => 'Expiry',
            'element' => 'expiry',
            'data' => json_encode([
                'dateitem' => '-8',
                'dateformat' => 'strftimedate',
                'startfrom' => '-1',
                'font' => 'times',
                'fontsize' => 12,
                'colour' => '#000000',
                'width' => 0,
            ]),
            'font' => null,
            'fontsize' => null,
            'colour' => null,
            'posx' => 10,
            'posy' => 10,
            'width' => 0,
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
    public function test_instantiation(): void {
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
        $this->assertInstanceOf(validatable_element_interface::class, $el);
    }

    /**
     * Test that normalise_data() returns expected keys and values.
     */
    public function test_normalise_data_returns_expected_keys(): void {
        $el = new element($this->make_record());
        $formdata = (object) [
            'dateitem' => '-9',
            'dateformat' => 'strftimemonthyear',
            'startfrom' => '-1',
            'font' => 'helvetica',
            'fontsize' => 14,
            'colour' => '#ff0000',
            'width' => 100,
        ];
        $result = $el->normalise_data($formdata);
        $this->assertSame('-9', $result['dateitem']);
        $this->assertSame('strftimemonthyear', $result['dateformat']);
        $this->assertSame('-1', $result['startfrom']);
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
        $this->assertSame('', $result['dateitem']);
        $this->assertSame('', $result['dateformat']);
        $this->assertSame('', $result['startfrom']);
        $this->assertSame('', $result['font']);
        $this->assertSame(0, $result['fontsize']);
        $this->assertSame('', $result['colour']);
        $this->assertSame(0, $result['width']);
    }

    /**
     * Test that render_html() returns empty string when no data is set.
     */
    public function test_render_html_empty_when_no_data(): void {
        $el = new element($this->make_record(['data' => null]));
        $this->assertSame('', $el->render_html());
    }

    /**
     * Test that render_html() returns a non-empty string for a date-based expiry.
     */
    public function test_render_html_returns_date_string(): void {
        $el = new element($this->make_record());
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertNotEmpty($html);
    }

    /**
     * Test that render_html() returns a 'valid for' string when dateformat is 'validfor'.
     */
    public function test_render_html_returns_validfor_string(): void {
        $el = new element($this->make_record([
            'data' => json_encode([
                'dateitem' => '-8',
                'dateformat' => 'validfor',
                'startfrom' => '-1',
                'font' => 'times',
                'fontsize' => 12,
                'colour' => '#000000',
                'width' => 0,
            ]),
        ]));
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertNotEmpty($html);
    }

    /**
     * Helper to create a full customcert setup and return [elementid, customcertid].
     *
     * @param array $payload The element payload.
     * @param stdClass|null $course The course to create the certificate in.
     * @return array{int, int}
     */
    private function create_customcert_setup(
        array $payload = ['dateitem' => '-8', 'dateformat' => 'strftimedate', 'startfrom' => '-1'],
        ?stdClass $course = null
    ): array {
        global $DB;

        $course ??= $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id]
        );

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$template->id));
        $service = template_service::create();
        $pageid = $service->add_page($template);

        $rec = new stdClass();
        $rec->name = 'Expiry';
        $rec->element = 'expiry';
        $rec->pageid = $pageid;
        $rec->data = json_encode($payload);
        $rec->sequence = element_helper::get_element_sequence($pageid);
        $rec->timecreated = time();
        $rec->id = $DB->insert_record('customcert_elements', $rec);

        return [(int)$rec->id, (int)$customcert->id];
    }

    /**
     * Test render_html() does not throw a TypeError when dateformat is stored as a legacy integer.
     *
     * Prior to the fix in cfd41a98, passing an integer dateformat to get_date_format_string()
     * caused a fatal TypeError under PHP 8.3. This test stores dateformat as an integer in the
     * JSON payload and exercises the full render_html() code path to prove the fix holds.
     */
    public function test_render_html_with_legacy_integer_dateformat(): void {
        $el = new element($this->make_record([
            'data' => json_encode([
                'dateitem' => '-8',
                'dateformat' => 1,
                'startfrom' => '-1',
                'font' => 'times',
                'fontsize' => 12,
                'colour' => '#000000',
                'width' => 0,
            ]),
        ]));

        $html = $el->render_html();

        $this->assertIsString($html);
        $this->assertNotEmpty($html);
    }

    /**
     * Test render() does not throw a TypeError when dateformat is stored as a legacy integer.
     *
     * Prior to the fix in cfd41a98, passing an integer dateformat to get_date_format_string()
     * caused a fatal TypeError under PHP 8.3. This test stores dateformat as an integer in the
     * JSON payload and exercises the full render() code path to prove the fix holds.
     */
    public function test_render_with_legacy_integer_dateformat(): void {
        global $DB;

        $this->resetAfterTest();

        [$elementid, $customcertid] = $this->create_customcert_setup();

        // Overwrite with an integer dateformat to simulate legacy JSON data.
        $DB->set_field(
            'customcert_elements',
            'data',
            json_encode(['dateitem' => '-8', 'dateformat' => 1, 'startfrom' => '-1']),
            ['id' => $elementid]
        );

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $DB->get_field('customcert', 'course', ['id' => $customcertid]));
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        $rec = $DB->get_record('customcert_elements', ['id' => $elementid]);
        $el = new element($rec);
        $user = $DB->get_record('user', ['id' => $student->id]);

        $pdf = new pdf();
        $pdf->AddPage();
        $el->render($pdf, false, $user);

        $this->assertTrue(true);
    }

    /**
     * Data provider for the original 1-5 year options.
     *
     * @return array
     */
    public static function legacy_interval_provider(): array {
        return [
            'one year' => ['-8', '+1 year'],
            'two years' => ['-9', '+2 years'],
            'three years' => ['-10', '+3 years'],
            'four years' => ['-11', '+4 years'],
            'five years' => ['-12', '+5 years'],
        ];
    }

    /**
     * Test the original 1-5 year options keep their strtotime() based results.
     *
     * @param string $dateitem
     * @param string $relative
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('legacy_interval_provider')]
    public function test_calculate_expiry_time_legacy_options(string $dateitem, string $relative): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        $start = mktime(10, 30, 0, 2, 29, 2024);
        $this->assertSame(
            strtotime($relative, $start),
            element::calculate_expiry_time($start, ['dateitem' => $dateitem])
        );
    }

    /**
     * Data provider for custom interval calculations.
     *
     * @return array
     */
    public static function custom_interval_provider(): array {
        return [
            'days' => [[10, 'days'], '2025-01-01 08:00:00', '2025-01-11 08:00:00'],
            'days across leap day' => [[2, 'days'], '2024-02-28 08:00:00', '2024-03-01 08:00:00'],
            'months' => [[3, 'months'], '2025-01-15 08:00:00', '2025-04-15 08:00:00'],
            'six months' => [[6, 'months'], '2025-03-10 08:00:00', '2025-09-10 08:00:00'],
            'six months over year end' => [[6, 'months'], '2025-09-10 08:00:00', '2026-03-10 08:00:00'],
            'years' => [[2, 'years'], '2025-05-05 08:00:00', '2027-05-05 08:00:00'],
            'end of month clamped' => [[1, 'months'], '2025-01-31 08:00:00', '2025-02-28 08:00:00'],
            'end of month clamped in leap year' => [[1, 'months'], '2024-01-31 08:00:00', '2024-02-29 08:00:00'],
            'six months from 31 August' => [[6, 'months'], '2025-08-31 08:00:00', '2026-02-28 08:00:00'],
            'thirty one day month' => [[1, 'months'], '2025-03-31 08:00:00', '2025-04-30 08:00:00'],
            'leap day plus one year' => [[1, 'years'], '2024-02-29 08:00:00', '2025-02-28 08:00:00'],
            'leap day plus four years' => [[4, 'years'], '2024-02-29 08:00:00', '2028-02-29 08:00:00'],
            'twelve months' => [[12, 'months'], '2025-06-30 08:00:00', '2026-06-30 08:00:00'],
        ];
    }

    /**
     * Test custom interval calculations.
     *
     * @param array $interval Value and unit
     * @param string $start
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('custom_interval_provider')]
    public function test_calculate_expiry_time_custom(array $interval, string $start, string $expected): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        $payload = [
            'dateitem' => element::EXPIRY_CUSTOM,
            'intervalvalue' => $interval[0],
            'intervalunit' => $interval[1],
        ];
        $result = element::calculate_expiry_time(strtotime($start . ' UTC'), $payload);
        $this->assertSame($expected, gmdate('Y-m-d H:i:s', $result));
    }

    /**
     * Data provider for invalid configurations.
     *
     * @return array
     */
    public static function invalid_payload_provider(): array {
        $custom = element::EXPIRY_CUSTOM;
        return [
            'missing dateitem' => [[]],
            'unknown dateitem' => [['dateitem' => '-99']],
            'missing value and unit' => [['dateitem' => $custom]],
            'missing unit' => [['dateitem' => $custom, 'intervalvalue' => 3]],
            'missing value' => [['dateitem' => $custom, 'intervalunit' => 'days']],
            'zero value' => [['dateitem' => $custom, 'intervalvalue' => 0, 'intervalunit' => 'days']],
            'negative value' => [['dateitem' => $custom, 'intervalvalue' => -5, 'intervalunit' => 'days']],
            'non numeric value' => [['dateitem' => $custom, 'intervalvalue' => 'abc', 'intervalunit' => 'days']],
            'fractional value' => [['dateitem' => $custom, 'intervalvalue' => 1.5, 'intervalunit' => 'days']],
            'too large value' => [['dateitem' => $custom, 'intervalvalue' => 101, 'intervalunit' => 'years']],
            'invalid unit' => [['dateitem' => $custom, 'intervalvalue' => 3, 'intervalunit' => 'weeks']],
        ];
    }

    /**
     * Test invalid configurations are handled safely.
     *
     * @param array $payload
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_payload_provider')]
    public function test_calculate_expiry_time_invalid_payload(array $payload): void {
        $this->assertSame(0, element::calculate_expiry_time(time(), $payload));
    }

    /**
     * Test normalise_data() only stores interval settings for custom intervals.
     */
    public function test_normalise_data_custom_interval(): void {
        $el = new element($this->make_record());

        $result = $el->normalise_data((object) [
            'dateitem' => element::EXPIRY_CUSTOM,
            'dateformat' => 'validfor',
            'startfrom' => 'award',
            'intervalvalue' => '6',
            'intervalunit' => 'months',
        ]);
        $this->assertSame('-13', $result['dateitem']);
        $this->assertSame(6, $result['intervalvalue']);
        $this->assertSame('months', $result['intervalunit']);

        $legacy = $el->normalise_data((object) [
            'dateitem' => '-8',
            'dateformat' => 'strftimedate',
            'startfrom' => 'award',
            'intervalvalue' => '6',
            'intervalunit' => 'months',
        ]);
        $this->assertArrayNotHasKey('intervalvalue', $legacy);
        $this->assertArrayNotHasKey('intervalunit', $legacy);
    }

    /**
     * Test validate().
     */
    public function test_validate(): void {
        $el = new element($this->make_record());

        $this->assertSame([], $el->validate(['dateitem' => '-8']));
        $this->assertSame([], $el->validate(['dateitem' => '-8', 'intervalvalue' => 0, 'intervalunit' => 'bogus']));
        $this->assertSame([], $el->validate(['dateitem' => '-13', 'intervalvalue' => 6, 'intervalunit' => 'months']));
        $this->assertSame([], $el->validate(['dateitem' => '-13', 'intervalvalue' => '6', 'intervalunit' => 'days']));

        $invalidvalues = [0, -1, 'x', null, 101];
        foreach ($invalidvalues as $value) {
            $data = ['dateitem' => '-13', 'intervalvalue' => $value, 'intervalunit' => 'years'];
            $this->assertArrayHasKey('intervalvalue', $el->validate($data), var_export($value, true));
        }

        $data = ['dateitem' => '-13', 'intervalvalue' => 3, 'intervalunit' => 'weeks'];
        $this->assertArrayHasKey('intervalunit', $el->validate($data));
        $this->assertArrayHasKey('intervalunit', $el->validate(['dateitem' => '-13', 'intervalvalue' => 3]));
    }

    /**
     * Test the form offers the custom option and is populated from saved data.
     */
    public function test_form_for_custom_interval(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        require_once($CFG->dirroot . '/mod/customcert/includes/colourpicker.php');
        MoodleQuickForm::registerElementType(
            'customcert_colourpicker',
            $CFG->dirroot . '/mod/customcert/includes/colourpicker.php',
            'MoodleQuickForm_customcert_colourpicker'
        );

        $payload = ['dateitem' => '-13', 'dateformat' => 'validfor', 'startfrom' => 'award',
            'intervalvalue' => 6, 'intervalunit' => 'months'];
        $el = new element($this->make_record(['data' => json_encode($payload)]));

        $mform = new MoodleQuickForm('expirytest', 'post', '');
        $el->build_form($mform);
        $el->prepare_form($mform);

        $this->assertEquals(6, $mform->getElement('intervalvalue')->getValue());
        $this->assertSame(['months'], $mform->getElement('intervalunit')->getValue());
        $this->assertSame(['-13'], $mform->getElement('dateitem')->getValue());
    }

    /**
     * Test the "Valid for" text shown in the designer preview for custom intervals.
     */
    public function test_render_html_custom_validfor(): void {
        $this->resetAfterTest();

        $base = ['dateitem' => '-13', 'dateformat' => 'validfor', 'startfrom' => 'award'];
        $cases = [
            [1, 'days', 'Valid for 1 day'],
            [10, 'days', 'Valid for 10 days'],
            [1, 'months', 'Valid for 1 month'],
            [6, 'months', 'Valid for 6 months'],
            [1, 'years', 'Valid for 1 year'],
            [3, 'years', 'Valid for 3 years'],
        ];
        foreach ($cases as [$value, $unit, $expected]) {
            $payload = $base + ['intervalvalue' => $value, 'intervalunit' => $unit];
            $el = new element($this->make_record(['data' => json_encode($payload)]));
            $this->assertStringContainsString($expected, $el->render_html());
        }
    }

    /**
     * Test the designer preview for a custom interval shown as a date, and invalid configuration.
     */
    public function test_render_html_custom_date_and_invalid(): void {
        $this->resetAfterTest();

        $payload = ['dateitem' => '-13', 'dateformat' => 'strftimedate', 'startfrom' => 'award',
            'intervalvalue' => 6, 'intervalunit' => 'months'];
        $el = new element($this->make_record(['data' => json_encode($payload)]));
        $this->assertNotEmpty($el->render_html());

        $payload['intervalunit'] = 'weeks';
        $el = new element($this->make_record(['data' => json_encode($payload)]));
        $this->assertSame('', $el->render_html());

        $payload['dateformat'] = 'validfor';
        $el = new element($this->make_record(['data' => json_encode($payload)]));
        $this->assertSame('', $el->render_html());
    }

    /**
     * Test PDF rendering, preview rendering and reporting for a custom interval from the award date.
     */
    public function test_custom_interval_from_award_date(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$elementid, $customcertid] = $this->create_customcert_setup([
            'dateitem' => '-13',
            'dateformat' => 'strftimedate',
            'startfrom' => 'award',
            'intervalvalue' => 6,
            'intervalunit' => 'months',
        ]);
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        $issuetime = strtotime('2025-08-31 12:00:00 UTC');
        $DB->set_field('customcert_issues', 'timecreated', $issuetime, ['customcertid' => $customcertid]);

        $this->assertTrue(element::has_expiry($customcertid));
        $expected = strtotime('2026-02-28 12:00:00 UTC');
        $this->assertSame($expected, element::get_expiry_date($customcertid, (int)$student->id));
        $this->assertStringContainsString(
            userdate($expected, get_string('strftimedate', 'langconfig')),
            element::get_expiry_html($customcertid, (int)$student->id)
        );

        $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
        $user = $DB->get_record('user', ['id' => $student->id]);

        $pdf = new pdf();
        $pdf->AddPage();
        $el->render($pdf, false, $user);
        $el->render($pdf, true, $user);

        $this->assertNotEmpty($el->render_html());
    }

    /**
     * Test a custom interval relative to course completion, including a missing completion date.
     */
    public function test_custom_interval_from_course_completion(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$elementid, $customcertid] = $this->create_customcert_setup([
            'dateitem' => '-13',
            'dateformat' => 'strftimedate',
            'startfrom' => 'coursecomplete',
            'intervalvalue' => 30,
            'intervalunit' => 'days',
        ]);
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
        $user = $DB->get_record('user', ['id' => $student->id]);

        // No completion date: no expiry and rendering does not fail.
        $this->assertSame(0, element::get_expiry_date($customcertid, (int)$student->id));
        $this->assertSame('', element::get_expiry_html($customcertid, (int)$student->id));
        $pdf = new pdf();
        $pdf->AddPage();
        $el->render($pdf, false, $user);

        $completed = strtotime('2025-01-15 09:00:00 UTC');
        $DB->insert_record('course_completions', (object)[
            'userid' => $student->id,
            'course' => $courseid,
            'timeenrolled' => $completed - DAYSECS,
            'timestarted' => $completed - DAYSECS,
            'timecompleted' => $completed,
        ]);

        $this->assertSame($completed + (30 * DAYSECS), element::get_expiry_date($customcertid, (int)$student->id));
        $el->render($pdf, false, $user);
    }

    /**
     * A certificate without an expiry element reports no expiry date.
     */
    public function test_get_expiry_date_without_expiry_element(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$student->id);

        $this->assertFalse(element::has_expiry($customcert->id));
        $this->assertSame(0, element::get_expiry_date((int)$customcert->id, (int)$student->id));
        $this->assertSame(0, element::get_expiry_date((int)$customcert->id, (int)$student->id, $issueid));
        $this->assertSame('', element::get_expiry_html((int)$customcert->id, (int)$student->id, $issueid));
    }

    /**
     * Test legacy 1-5 year configurations still report the same expiry date.
     */
    public function test_legacy_option_reporting(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [, $customcertid] = $this->create_customcert_setup(
            ['dateitem' => '-10', 'dateformat' => 'strftimedate', 'startfrom' => 'award']
        );
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        $issuetime = strtotime('2024-03-10 12:00:00 UTC');
        $DB->set_field('customcert_issues', 'timecreated', $issuetime, ['customcertid' => $customcertid]);

        $this->assertSame(
            strtotime('+3 years', $issuetime),
            element::get_expiry_date($customcertid, (int)$student->id)
        );
    }

    /**
     * Issue a certificate awarded at a fixed time and return the user ID and expected expiry timestamp.
     *
     * @param int $customcertid
     * @return array [user id, issue time]
     */
    private function issue_for_reporting(int $customcertid): array {
        global $DB;

        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $issuetime = strtotime('2024-03-10 12:00:00 UTC');
        $DB->set_field('customcert_issues', 'timecreated', $issuetime, ['customcertid' => $customcertid]);

        return [(int)$student->id, $issuetime];
    }

    /**
     * Test reporting HTML uses each certificate's own date format, and falls back for validfor and bad formats.
     */
    public function test_get_expiry_html_uses_element_date_format(): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        $cases = [
            'ISO' => [5, '2025-03-10'],
            'lang string' => ['strftimedatefullshort', null],
            'validfor' => ['validfor', false],
            'empty' => ['', false],
            'unsupported' => ['notarealformat', false],
            'unsupported number' => ['9', false],
            'unrelated langconfig string' => ['thisdirection', false],
            'legacy 3' => [3, '10 March 2025'],
            'legacy 4' => [4, 'March 2025'],
        ];
        foreach ($cases as $name => [$format, $expectedformat]) {
            [, $customcertid] = $this->create_customcert_setup(
                ['dateitem' => '-8', 'dateformat' => $format, 'startfrom' => 'award']
            );
            [$userid, $issuetime] = $this->issue_for_reporting($customcertid);
            $expiry = strtotime('+1 year', $issuetime);
            $html = element::get_expiry_html($customcertid, $userid);

            if ($expectedformat === false) {
                $expected = userdate($expiry);
            } else if ($expectedformat === null) {
                $expected = userdate($expiry, get_string('strftimedatefullshort', 'langconfig'));
            } else {
                $expected = $expectedformat;
            }
            $this->assertStringContainsString($expected, $html, $name);
        }
    }

    /**
     * Test the date and its format come from the same element when a certificate has several expiry elements.
     */
    public function test_get_expiry_html_with_multiple_expiry_elements(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$firstid, $customcertid] = $this->create_customcert_setup(
            ['dateitem' => '-8', 'dateformat' => 5, 'startfrom' => 'award']
        );
        $pageid = (int)$DB->get_field('customcert_elements', 'pageid', ['id' => $firstid]);
        // Lower ID would not matter: this element has a later sequence than the first.
        $DB->insert_record('customcert_elements', (object)[
            'name' => 'Expiry 2',
            'element' => 'expiry',
            'pageid' => $pageid,
            'data' => json_encode(['dateitem' => '-9', 'dateformat' => 1, 'startfrom' => 'award']),
            'sequence' => 99,
            'timecreated' => time(),
        ]);
        [$userid, $issuetime] = $this->issue_for_reporting($customcertid);

        $this->assertSame(strtotime('+1 year', $issuetime), element::get_expiry_date($customcertid, $userid));
        $this->assertStringContainsString('2025-03-10', element::get_expiry_html($customcertid, $userid));

        // Moving the second element first switches both the date and the format.
        $DB->set_field('customcert_elements', 'sequence', 0, ['id' => $firstid]);
        $DB->set_field('customcert_elements', 'sequence', -1, ['name' => 'Expiry 2']);
        $this->assertSame(strtotime('+2 years', $issuetime), element::get_expiry_date($customcertid, $userid));
        $this->assertStringContainsString('March 10, 2026', element::get_expiry_html($customcertid, $userid));
    }

    /**
     * Test the reporting element is the first by page sequence, then by element sequence and ID.
     */
    public function test_get_expiry_html_multiple_pages_and_ties(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$firstid, $customcertid] = $this->create_customcert_setup(
            ['dateitem' => '-8', 'dateformat' => 5, 'startfrom' => 'award']
        );
        $firstpageid = (int)$DB->get_field('customcert_elements', 'pageid', ['id' => $firstid]);
        $templateid = (int)$DB->get_field('customcert_pages', 'templateid', ['id' => $firstpageid]);
        $secondpageid = template_service::create()->add_page(
            template::from_record((new template_repository())->get_by_id_or_fail($templateid))
        );
        $DB->set_field('customcert_pages', 'sequence', 1, ['id' => $firstpageid]);
        $DB->set_field('customcert_pages', 'sequence', 2, ['id' => $secondpageid]);
        $secondid = $DB->insert_record('customcert_elements', (object)[
            'name' => 'Expiry 2',
            'element' => 'expiry',
            'pageid' => $secondpageid,
            'data' => json_encode(['dateitem' => '-9', 'dateformat' => 1, 'startfrom' => 'award']),
            'sequence' => 0,
            'timecreated' => time(),
        ]);
        [$userid, $issuetime] = $this->issue_for_reporting($customcertid);

        // The earlier page wins even though its element has the higher sequence.
        $DB->set_field('customcert_elements', 'sequence', 9, ['id' => $firstid]);
        $this->assertSame(strtotime('+1 year', $issuetime), element::get_expiry_date($customcertid, $userid));
        $this->assertStringContainsString('2025-03-10', element::get_expiry_html($customcertid, $userid));

        // Swapping the pages swaps the element used.
        $DB->set_field('customcert_pages', 'sequence', 2, ['id' => $firstpageid]);
        $DB->set_field('customcert_pages', 'sequence', 1, ['id' => $secondpageid]);
        $this->assertStringContainsString('March 10, 2026', element::get_expiry_html($customcertid, $userid));

        // Identical page and element sequences fall back to the lowest element ID.
        $DB->set_field('customcert_pages', 'sequence', 1, ['id' => $firstpageid]);
        $DB->set_field('customcert_pages', 'sequence', 1, ['id' => $secondpageid]);
        $DB->set_field('customcert_elements', 'sequence', 3, ['id' => $firstid]);
        $DB->set_field('customcert_elements', 'sequence', 3, ['id' => $secondid]);
        $this->assertLessThan($secondid, $firstid);
        $DB->set_field('customcert_elements', 'pageid', $firstpageid, ['id' => $secondid]);
        $this->assertStringContainsString('2025-03-10', element::get_expiry_html($customcertid, $userid));
    }

    /**
     * Test page ID breaks a tie between pages with identical sequences, whatever the element IDs or sequences.
     */
    public function test_get_expiry_html_page_id_tie_break(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$firstid, $customcertid] = $this->create_customcert_setup(
            ['dateitem' => '-8', 'dateformat' => 5, 'startfrom' => 'award']
        );
        $pagea = (int)$DB->get_field('customcert_elements', 'pageid', ['id' => $firstid]);
        $templateid = (int)$DB->get_field('customcert_pages', 'templateid', ['id' => $pagea]);
        $pageb = template_service::create()->add_page(
            template::from_record((new template_repository())->get_by_id_or_fail($templateid))
        );
        $this->assertLessThan($pageb, $pagea);
        $DB->set_field('customcert_pages', 'sequence', 1, ['id' => $pagea]);
        $DB->set_field('customcert_pages', 'sequence', 1, ['id' => $pageb]);

        // The later page gets the lower element ID and sequence, so only the page ID can pick page A.
        $DB->insert_record('customcert_elements', (object)[
            'name' => 'Expiry B',
            'element' => 'expiry',
            'pageid' => $pageb,
            'data' => json_encode(['dateitem' => '-9', 'dateformat' => 1, 'startfrom' => 'award']),
            'sequence' => 0,
            'timecreated' => time(),
        ]);
        $DB->delete_records('customcert_elements', ['id' => $firstid]);
        $DB->insert_record('customcert_elements', (object)[
            'name' => 'Expiry A',
            'element' => 'expiry',
            'pageid' => $pagea,
            'data' => json_encode(['dateitem' => '-8', 'dateformat' => 3, 'startfrom' => 'award']),
            'sequence' => 9,
            'timecreated' => time(),
        ]);
        [$userid, $issuetime] = $this->issue_for_reporting($customcertid);

        $this->assertSame(strtotime('+1 year', $issuetime), element::get_expiry_date($customcertid, $userid));
        $this->assertStringContainsString('10 March 2025', element::get_expiry_html($customcertid, $userid));
    }

    /**
     * Build an exporter for the import/export tests.
     *
     * @return exporter
     */
    private function make_exporter(): exporter {
        return new exporter(
            'expiry',
            $this->createMock(template_import_logger_interface::class),
            $this->createMock(template_appendix_manager_interface::class)
        );
    }

    /**
     * Test a custom interval survives a template export and import.
     */
    public function test_export_import_custom_interval(): void {
        $exporter = $this->make_exporter();
        $data = json_encode(['dateitem' => '-13', 'dateformat' => 'validfor', 'startfrom' => 'award',
            'intervalvalue' => 6, 'intervalunit' => 'months', 'font' => 'times', 'fontsize' => 12,
            'colour' => '#000000', 'width' => 0]);

        $exported = $exporter->export($data);
        $this->assertSame(6, $exported['intervalvalue']['value']);
        $this->assertSame('months', $exported['intervalunit']['value']);

        $imported = json_decode($exporter->convert_for_import($exported), true);
        $this->assertSame('-13', $imported['dateitem']);
        $this->assertSame(6, $imported['intervalvalue']);
        $this->assertSame('months', $imported['intervalunit']);
    }

    /**
     * Test legacy configurations, and exports created before custom intervals, still import unchanged.
     */
    public function test_export_import_legacy_interval(): void {
        $exporter = $this->make_exporter();
        $data = json_encode(['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => 'award',
            'font' => 'times', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0]);

        $exported = $exporter->export($data);
        $this->assertArrayNotHasKey('intervalvalue', $exported);
        $this->assertArrayNotHasKey('intervalunit', $exported);

        $imported = json_decode($exporter->convert_for_import($exported), true);
        $this->assertSame('-9', $imported['dateitem']);
        $this->assertArrayNotHasKey('intervalvalue', $imported);
        $this->assertArrayNotHasKey('intervalunit', $imported);
    }

    /**
     * Custom payload helper.
     *
     * @param mixed $value
     * @param mixed $unit
     * @return array
     */
    private static function custom_payload(mixed $value, mixed $unit): array {
        return ['dateitem' => element::EXPIRY_CUSTOM, 'intervalvalue' => $value, 'intervalunit' => $unit];
    }

    /**
     * Expiry timestamps use the server timezone and never the viewing user's timezone.
     */
    public function test_calculate_expiry_time_ignores_viewing_user_timezone(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');

        // 23:30 UTC on 31 January is already 1 February in Auckland, but still 31 January in London.
        $start = strtotime('2025-01-31 23:30:00 UTC');
        $payloads = [
            self::custom_payload(1, 'months'),
            self::custom_payload(1, 'years'),
            self::custom_payload(1, 'days'),
            ['dateitem' => '-8'],
        ];

        $results = [];
        foreach (['Pacific/Auckland', 'America/Los_Angeles', 'UTC', 'Europe/London'] as $timezone) {
            $this->setUser($this->getDataGenerator()->create_user(['timezone' => $timezone]));
            foreach ($payloads as $key => $payload) {
                $results[$key][] = element::calculate_expiry_time($start, $payload);
            }
        }
        $this->setUser(null);
        foreach ($payloads as $key => $payload) {
            $results[$key][] = element::calculate_expiry_time($start, $payload);
            $this->assertCount(1, array_unique($results[$key]), 'Payload ' . $key);
        }

        $this->assertSame(strtotime('2025-02-28 23:30:00 UTC'), $results[0][0]);
    }

    /**
     * The site's server timezone decides which calendar day the start time falls on.
     */
    public function test_calculate_expiry_time_uses_server_timezone(): void {
        $this->resetAfterTest();

        // 23:30 UTC on 31 January is 12:30 on 1 February in Auckland (NZDT).
        $start = strtotime('2025-01-31 23:30:00 UTC');
        $payload = self::custom_payload(1, 'months');

        $this->setTimezone('Pacific/Auckland', 'Pacific/Auckland');
        $this->assertSame(strtotime('2025-03-01 12:30:00 NZDT'), element::calculate_expiry_time($start, $payload));

        $this->setTimezone('UTC', 'Pacific/Auckland');
        $this->assertSame(strtotime('2025-02-28 23:30:00 UTC'), element::calculate_expiry_time($start, $payload));
    }

    /**
     * Data provider for Europe/London calculations, as local start, interval and local expected expiry.
     *
     * @return array
     */
    public static function london_interval_provider(): array {
        return [
            'day across spring forward' => [[1, 'days'], '2025-03-29 12:00:00', '2025-03-30 12:00:00'],
            'day across autumn back' => [[1, 'days'], '2025-10-25 12:00:00', '2025-10-26 12:00:00'],
            'month across spring forward' => [[1, 'months'], '2025-03-15 09:00:00', '2025-04-15 09:00:00'],
            'six months across autumn back' => [[6, 'months'], '2025-05-31 18:00:00', '2025-11-30 18:00:00'],
            'year across both' => [[1, 'years'], '2025-03-30 12:00:00', '2026-03-30 12:00:00'],
            'summer start into winter month end' => [[4, 'months'], '2025-06-30 23:30:00', '2025-10-30 23:30:00'],
            'summer 31 August plus six months' => [[6, 'months'], '2025-08-31 23:30:00', '2026-02-28 23:30:00'],
            'leap day plus one year' => [[1, 'years'], '2024-02-29 23:30:00', '2025-02-28 23:30:00'],
            'leap day plus four years' => [[4, 'years'], '2024-02-29 00:30:00', '2028-02-29 00:30:00'],
            'january 31 plus one month in leap year' => [[1, 'months'], '2024-01-31 00:30:00', '2024-02-29 00:30:00'],
            'day count across spring forward' => [[30, 'days'], '2025-03-15 12:00:00', '2025-04-14 12:00:00'],
        ];
    }

    /**
     * Custom intervals keep the local time of day across daylight saving changes and calendar boundaries.
     *
     * @param array $interval Value and unit
     * @param string $start Local start time
     * @param string $expected Local expected expiry time
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('london_interval_provider')]
    public function test_calculate_expiry_time_europe_london(array $interval, string $start, string $expected): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $london = new DateTimeZone('Europe/London');

        $startts = (new DateTimeImmutable($start, $london))->getTimestamp();
        $result = element::calculate_expiry_time($startts, self::custom_payload($interval[0], $interval[1]));

        $this->assertSame($expected, (new DateTimeImmutable('@' . $result))->setTimezone($london)->format('Y-m-d H:i:s'));
    }

    /**
     * Data provider for the accepted and rejected interval boundaries.
     *
     * @return array
     */
    public static function interval_boundary_provider(): array {
        return [
            'days minimum' => [1, 'days', true],
            'days maximum' => [36500, 'days', true],
            'days below minimum' => [0, 'days', false],
            'days above maximum' => [36501, 'days', false],
            'months minimum' => [1, 'months', true],
            'months maximum' => [1200, 'months', true],
            'months below minimum' => [0, 'months', false],
            'months above maximum' => [1201, 'months', false],
            'years minimum' => [1, 'years', true],
            'years maximum' => [100, 'years', true],
            'years below minimum' => [0, 'years', false],
            'years above maximum' => [101, 'years', false],
            'negative' => [-1, 'days', false],
            'string digits' => ['12', 'months', true],
            'integral float' => [12.0, 'months', true],
            'fraction' => ['1.5', 'days', false],
            'float fraction' => [1.5, 'days', false],
            'exponent' => ['1e1', 'days', false],
            'text' => ['abc', 'days', false],
            'empty' => ['', 'days', false],
            'null' => [null, 'days', false],
            'boolean' => [true, 'days', false],
            'array' => [[1], 'days', false],
            'invalid unit' => [1, 'weeks', false],
            'missing unit' => [1, null, false],
        ];
    }

    /**
     * Form validation, import validation and calculation all apply the same interval rules.
     *
     * @param mixed $value
     * @param mixed $unit
     * @param bool $valid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('interval_boundary_provider')]
    public function test_interval_rules_are_shared(mixed $value, mixed $unit, bool $valid): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        $this->assertSame($valid, element::validate_interval($value, $unit) === []);

        $el = new element($this->make_record());
        $data = ['dateitem' => element::EXPIRY_CUSTOM, 'intervalvalue' => $value, 'intervalunit' => $unit];
        $this->assertSame($valid, $el->validate($data) === []);

        $this->assertSame($valid, element::calculate_expiry_time(time(), self::custom_payload($value, $unit)) > 0);

        $import = [
            'dateitem' => ['value' => element::EXPIRY_CUSTOM],
            'dateformat' => ['value' => 'validfor'],
            'startfrom' => ['value' => 'award'],
            'font' => ['value' => 'times'],
            'fontsize' => ['value' => 12],
            'colour' => ['value' => '#000000'],
            'width' => ['value' => 0],
            'intervalvalue' => ['value' => $value],
            'intervalunit' => ['value' => $unit],
        ];
        if ($valid) {
            $imported = json_decode($this->make_exporter()->convert_for_import($import), true);
            $this->assertSame((int)$value, $imported['intervalvalue']);
            $this->assertSame($unit, $imported['intervalunit']);
        } else {
            $this->expectException(format_error::class);
            $this->make_exporter()->convert_for_import($import);
        }
    }

    /**
     * Validation errors are reported against the matching field and are localised.
     */
    public function test_interval_errors_per_field(): void {
        $errors = element::validate_interval(101, 'years');
        $this->assertSame(['intervalvalue'], array_keys($errors));
        $this->assertSame(get_string('errorinvalidinterval', 'customcertelement_expiry', 100), $errors['intervalvalue']);

        $errors = element::validate_interval(1, 'weeks');
        $this->assertSame(['intervalunit'], array_keys($errors));
        $this->assertSame(get_string('errorinvalidunit', 'customcertelement_expiry'), $errors['intervalunit']);
    }

    /**
     * Submit the real edit element form with a custom interval.
     *
     * @param mixed $value Submitted interval length
     * @param string $unit Submitted interval unit
     * @return edit_element_form
     */
    private function submit_interval_form(mixed $value, string $unit = 'months'): edit_element_form {
        $this->setAdminUser();

        edit_element_form::mock_submit([
            'name' => 'Expiry',
            'dateitem' => element::EXPIRY_CUSTOM,
            'intervalvalue' => $value,
            'intervalunit' => $unit,
            'dateformat' => 'validfor',
            'startfrom' => 'award',
            'font' => 'times',
            'fontsize' => 12,
            'colour' => '#000000',
            'posx' => 10,
            'posy' => 10,
            'width' => 0,
            'refpoint' => 0,
            'alignment' => 'L',
        ]);

        return new edit_element_form(null, ['element' => $this->make_record()]);
    }

    /**
     * Fractional and non-numeric input fails the real form submission rather than being truncated.
     */
    public function test_form_submission_rejects_invalid_intervals(): void {
        $this->resetAfterTest();

        foreach (['1.5', '0.9', 'abc', '0', '-1', '1e1', '101', ''] as $value) {
            $form = $this->submit_interval_form($value, 'years');
            $this->assertFalse($form->is_validated(), var_export($value, true));
            $this->assertNull($form->get_data(), var_export($value, true));
        }
    }

    /**
     * A valid interval passes the real form submission and is stored as an integer.
     */
    public function test_form_submission_accepts_valid_interval(): void {
        $this->resetAfterTest();

        $form = $this->submit_interval_form('100', 'years');
        $this->assertTrue($form->is_validated());

        $payload = (new element($this->make_record()))->normalise_data($form->get_data());
        $this->assertSame(100, $payload['intervalvalue']);
        $this->assertSame('years', $payload['intervalunit']);
    }

    /**
     * Imports of custom intervals that are missing or malformed skip the element, never defaulting.
     */
    public function test_import_custom_interval_missing_fields(): void {
        $base = [
            'dateitem' => ['value' => element::EXPIRY_CUSTOM],
            'dateformat' => ['value' => 'validfor'],
            'startfrom' => ['value' => 'award'],
            'font' => ['value' => 'times'],
            'fontsize' => ['value' => 12],
            'colour' => ['value' => '#000000'],
            'width' => ['value' => 0],
        ];
        $cases = [
            'both missing' => [],
            'unit missing' => ['intervalvalue' => ['value' => 3]],
            'value missing' => ['intervalunit' => ['value' => 'days']],
            'value not wrapped' => ['intervalvalue' => 3, 'intervalunit' => ['value' => 'days']],
            'value over unit maximum' => ['intervalvalue' => ['value' => 101], 'intervalunit' => ['value' => 'years']],
            'months over unit maximum' => ['intervalvalue' => ['value' => 1201], 'intervalunit' => ['value' => 'months']],
        ];

        foreach ($cases as $name => $extra) {
            try {
                $this->make_exporter()->convert_for_import($extra + $base);
                $this->fail($name . ' should not import');
            } catch (format_error $e) {
                $this->assertNotSame('', $e->getMessage(), $name);
            }
        }
    }

    /**
     * Stray interval fields on legacy options are ignored and never stored.
     */
    public function test_import_legacy_ignores_stray_interval_fields(): void {
        $data = [
            'dateitem' => ['value' => '-12'],
            'dateformat' => ['value' => 'strftimedate'],
            'startfrom' => ['value' => 'award'],
            'font' => ['value' => 'times'],
            'fontsize' => ['value' => 12],
            'colour' => ['value' => '#000000'],
            'width' => ['value' => 0],
            'intervalvalue' => ['value' => 'junk'],
            'intervalunit' => ['value' => 'junk'],
        ];

        $imported = json_decode($this->make_exporter()->convert_for_import($data), true);
        $this->assertSame('-12', $imported['dateitem']);
        $this->assertArrayNotHasKey('intervalvalue', $imported);
        $this->assertArrayNotHasKey('intervalunit', $imported);
    }

    /**
     * The generated PDF text, the HTML preview and reporting agree for a custom interval.
     */
    public function test_pdf_html_and_reporting_are_consistent(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');

        $issuetime = (new DateTimeImmutable('2025-08-31 12:00:00', new DateTimeZone('Europe/London')))->getTimestamp();
        $expected = (new DateTimeImmutable('2026-02-28 12:00:00', new DateTimeZone('Europe/London')))->getTimestamp();
        $format = 'strftimedate';

        [$dateid, $customcertid] = $this->create_customcert_setup([
            'dateitem' => '-13', 'dateformat' => $format, 'startfrom' => 'award',
            'intervalvalue' => 6, 'intervalunit' => 'months',
        ]);
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $DB->set_field('customcert_issues', 'timecreated', $issuetime, ['customcertid' => $customcertid]);
        $user = $DB->get_record('user', ['id' => $student->id]);

        $captured = fn(int $elementid): string => $this->capture_pdf_content(
            new element($DB->get_record('customcert_elements', ['id' => $elementid])),
            false,
            $user
        );

        // Reporting and the PDF agree for the same start timestamp.
        $this->assertSame($expected, element::get_expiry_date($customcertid, (int)$student->id));
        $this->assertSame(element_helper::get_date_format_string($expected, $format), $captured($dateid));

        // Valid for text matches between the PDF and the HTML preview.
        $DB->set_field('customcert_elements', 'data', json_encode([
            'dateitem' => '-13', 'dateformat' => 'validfor', 'startfrom' => 'award',
            'intervalvalue' => 6, 'intervalunit' => 'months',
        ]), ['id' => $dateid]);
        $validfor = get_string('validforcustommonths', 'customcertelement_expiry', 6);
        $this->assertSame($validfor, $captured($dateid));
        $this->assertStringContainsString(
            $validfor,
            (new element($DB->get_record('customcert_elements', ['id' => $dateid])))->render_html()
        );
    }

    /**
     * Render an element to a mocked PDF and return the content it passed to the renderer.
     *
     * @param \mod_customcert\element $el
     * @param bool $preview
     * @param stdClass $user
     * @return string
     */
    private function capture_pdf_content(\mod_customcert\element $el, bool $preview, stdClass $user): string {
        $content = null;
        $pdf = $this->getMockBuilder(pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(
            function ($w, $h, $x, $y, $html) use (&$content) {
                $content = $html;
                return 0;
            }
        );
        $pdf->AddPage();
        $el->render($pdf, $preview, $user);

        return (string)$content;
    }

    /**
     * The PDF preview and the HTML preview show the same expiry date, calculated from the current time.
     */
    public function test_pdf_preview_matches_html_preview(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');

        $payload = ['dateitem' => '-13', 'dateformat' => 'strftimedate', 'startfrom' => 'award',
            'intervalvalue' => 90, 'intervalunit' => 'days', 'font' => 'times', 'fontsize' => 12,
            'colour' => '#000000', 'width' => 0];
        $el = new element($this->make_record(['data' => json_encode($payload)]));
        $user = $this->getDataGenerator()->create_user();

        // Both previews start from time(), so allow for the clock passing midnight between the calls.
        $before = element_helper::get_date_format_string(
            element::calculate_expiry_time(time(), $payload),
            'strftimedate'
        );
        $pdfcontent = $this->capture_pdf_content($el, true, $user);
        $htmlcontent = $el->render_html();
        $after = element_helper::get_date_format_string(
            element::calculate_expiry_time(time(), $payload),
            'strftimedate'
        );

        $this->assertNotSame('', $pdfcontent);
        $this->assertContains($pdfcontent, [$before, $after]);
        $this->assertTrue(
            str_contains($htmlcontent, $pdfcontent),
            'HTML preview "' . $htmlcontent . '" does not contain PDF preview "' . $pdfcontent . '"'
        );
    }

    /**
     * Data provider for the fixed 1-5 year "Valid for" options.
     *
     * @return array
     */
    public static function fixed_validfor_provider(): array {
        return [
            'one year' => ['-8', 'validfor1year'],
            'two years' => ['-9', 'validfor2years'],
            'three years' => ['-10', 'validfor3years'],
            'four years' => ['-11', 'validfor4years'],
            'five years' => ['-12', 'validfor5years'],
        ];
    }

    /**
     * The fixed 1-5 year "Valid for" text in the PDF comes from the language strings.
     *
     * @param string $dateitem
     * @param string $stringid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fixed_validfor_provider')]
    public function test_fixed_validfor_pdf_uses_lang_strings(string $dateitem, string $stringid): void {
        $this->resetAfterTest();

        $payload = ['dateitem' => $dateitem, 'dateformat' => 'validfor', 'startfrom' => 'award',
            'font' => 'times', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0];
        $el = new element($this->make_record(['data' => json_encode($payload)]));
        $user = $this->getDataGenerator()->create_user();

        $this->assertSame(
            get_string($stringid, 'customcertelement_expiry'),
            $this->capture_pdf_content($el, true, $user)
        );
    }

    /**
     * Data provider for local times that do not exist or occur twice, in Europe/London.
     *
     * @return array
     */
    public static function london_dst_edge_provider(): array {
        return [
            'days into skipped hour' => [[1, 'days'], '2025-03-29 01:30:00', '2025-03-30 01:30:00 UTC'],
            'months into skipped hour' => [[2, 'months'], '2025-01-30 01:30:00', '2025-03-30 01:30:00 UTC'],
            'years into skipped hour' => [[1, 'years'], '2024-03-30 01:30:00', '2025-03-30 01:30:00 UTC'],
            'days into repeated hour' => [[1, 'days'], '2025-10-25 01:30:00', '2025-10-26 00:30:00 UTC'],
            'months into repeated hour from summer time' => [[2, 'months'], '2025-08-26 01:30:00', '2025-10-26 00:30:00 UTC'],
            'months into repeated hour from winter time' => [[9, 'months'], '2025-01-26 01:30:00', '2025-10-26 01:30:00 UTC'],
        ];
    }

    /**
     * Local times skipped or repeated by a clock change follow PHP's normalisation, deterministically.
     *
     * A skipped time moves forward by the gap. A repeated time resolves to the occurrence that matches
     * the UTC offset of the start time.
     *
     * @param array $interval Value and unit
     * @param string $start Local start time
     * @param string $expected Expected expiry, with an explicit UTC offset
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('london_dst_edge_provider')]
    public function test_calculate_expiry_time_dst_edges(array $interval, string $start, string $expected): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');

        $startts = (new DateTimeImmutable($start, new DateTimeZone('Europe/London')))->getTimestamp();
        $payload = self::custom_payload($interval[0], $interval[1]);
        $result = element::calculate_expiry_time($startts, $payload);

        $this->assertSame(strtotime($expected), $result);
        $this->assertSame($result, element::calculate_expiry_time($startts, $payload));
    }

    /**
     * Test the shifted result for the skipped hour is always later than the requested local time.
     */
    public function test_calculate_expiry_time_skipped_hour_moves_forward(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $london = new DateTimeZone('Europe/London');

        $start = (new DateTimeImmutable('2025-03-29 01:30:00', $london))->getTimestamp();
        $result = element::calculate_expiry_time($start, self::custom_payload(1, 'days'));

        $this->assertSame('2025-03-30 02:30', (new DateTimeImmutable('@' . $result))->setTimezone($london)->format('Y-m-d H:i'));
    }

    /**
     * Data provider for integer inputs that PHP's integer filter treats in a particular way.
     *
     * @return array
     */
    public static function integer_input_provider(): array {
        return [
            'plain string' => ['12', true],
            'plus sign' => ['+12', true],
            'surrounding spaces' => [' 12 ', true],
            'integral float' => [12.0, true],
            'leading zero' => ['012', false],
            'decimal string' => ['12.0', false],
            'exponent' => ['1e1', false],
            'hexadecimal' => ['0x0C', false],
            'comma separated' => ['1,2', false],
            'inner space' => ['1 2', false],
            'boolean true' => [true, false],
            'boolean false' => [false, false],
            'empty array' => [[], false],
            'array with value' => [['12'], false],
            'object' => [new stdClass(), false],
        ];
    }

    /**
     * Document how awkward integer inputs are treated.
     *
     * Surrounding spaces and a plus sign are accepted, like PARAM_INT. Leading zeros, decimals and
     * exponents are rejected rather than truncated or reinterpreted.
     *
     * @param mixed $value
     * @param bool $valid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('integer_input_provider')]
    public function test_interval_integer_edge_cases(mixed $value, bool $valid): void {
        $this->assertSame($valid, element::validate_interval($value, 'months') === []);
    }

    /**
     * Accepted interval strings are stored as the integer they represent.
     */
    public function test_accepted_interval_strings_are_stored_as_integers(): void {
        $el = new element($this->make_record());

        foreach (['12', '+12', ' 12 '] as $value) {
            $payload = $el->normalise_data((object)[
                'dateitem' => element::EXPIRY_CUSTOM, 'intervalvalue' => $value, 'intervalunit' => 'months',
            ]);
            $this->assertSame(12, $payload['intervalvalue'], var_export($value, true));
        }
    }

    /**
     * The expiry timestamp is the same for every viewer, while its displayed date follows the viewer's timezone.
     *
     * This is the existing Moodle convention: dates are formatted with userdate().
     */
    public function test_expiry_display_follows_viewer_timezone_not_timestamp(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [, $customcertid] = $this->create_customcert_setup([
            'dateitem' => '-13', 'dateformat' => 'strftimedate', 'startfrom' => 'award',
            'intervalvalue' => 1, 'intervalunit' => 'months',
        ]);
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        // Expires 2025-02-28 23:30 UTC, which is already 1 March in Auckland.
        $DB->set_field('customcert_issues', 'timecreated', strtotime('2025-01-31 23:30:00 UTC'), ['customcertid' => $customcertid]);

        $timestamps = [];
        $days = [];
        foreach (['UTC', 'Pacific/Auckland'] as $timezone) {
            $this->setUser($this->getDataGenerator()->create_user(['timezone' => $timezone]));
            $timestamp = element::get_expiry_date($customcertid, (int)$student->id);
            $timestamps[] = $timestamp;
            $days[] = userdate($timestamp, '%Y-%m-%d', 99, false);
            $this->assertStringContainsString(
                userdate($timestamp, get_string('strftimedate', 'langconfig')),
                element::get_expiry_html($customcertid, (int)$student->id)
            );
        }

        $this->assertCount(1, array_unique($timestamps));
        $this->assertSame(['2025-02-28', '2025-03-01'], $days);
    }

    /**
     * Importing a template whose custom interval is invalid skips only that element, with a warning.
     */
    public function test_template_import_skips_invalid_expiry_element(): void {
        global $DB;

        $this->resetAfterTest();
        $this->preventResetByRollback();

        $warnings = [];
        $logger = $this->createMock(template_import_logger_interface::class);
        $logger->method('warning')->willReturnCallback(function (string $message) use (&$warnings) {
            $warnings[] = $message;
        });
        $clock = $this->createMock(\core\clock::class);
        $clock->method('time')->willReturn(1000000);
        $importer = new \mod_customcert\export\template(
            $clock,
            new \mod_customcert\export\page(
                $clock,
                new \mod_customcert\export\element(
                    $clock,
                    $logger,
                    $this->createMock(template_appendix_manager_interface::class)
                )
            )
        );

        $layout = ['posx' => 10, 'posy' => 10, 'refpoint' => 0, 'alignment' => 'L', 'sequence' => 1];
        $base = [
            'dateformat' => ['value' => 'validfor'], 'startfrom' => ['value' => 'award'],
            'font' => ['value' => 'times'], 'fontsize' => ['value' => 12],
            'colour' => ['value' => '#000000'], 'width' => ['value' => 0],
        ];
        $valid = $base + [
            'dateitem' => ['value' => element::EXPIRY_CUSTOM],
            'intervalvalue' => ['value' => 6], 'intervalunit' => ['value' => 'months'],
        ];
        $invalid = $base + [
            'dateitem' => ['value' => element::EXPIRY_CUSTOM],
            'intervalvalue' => ['value' => 101], 'intervalunit' => ['value' => 'years'],
        ];
        $legacy = $base + ['dateitem' => ['value' => '-9']];
        // Exports made before custom intervals existed have no interval fields at all.
        $this->assertArrayNotHasKey('intervalvalue', $legacy);

        $importer->import(1, [
            'name' => 'Imported expiry template',
            'pages' => [[
                'width' => 210, 'height' => 297, 'leftmargin' => 10, 'rightmargin' => 10, 'sequence' => 1,
                'elements' => [
                    ['name' => 'Valid custom', 'element' => 'expiry', 'data' => $valid] + $layout,
                    ['name' => 'Invalid custom', 'element' => 'expiry', 'data' => $invalid] + $layout,
                    ['name' => 'Legacy', 'element' => 'expiry', 'data' => $legacy] + $layout,
                ],
            ]],
        ]);

        $names = $DB->get_fieldset_select('customcert_elements', 'name', '1 = 1 ORDER BY name');
        $this->assertSame(['Legacy', 'Valid custom'], $names);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString(
            get_string('errorinvalidinterval', 'customcertelement_expiry', 100),
            $warnings[0]
        );
        $this->assertStringContainsString(
            strip_tags(get_string('errorimportinterval', 'customcertelement_expiry', '')),
            $warnings[0]
        );

        $stored = json_decode($DB->get_field('customcert_elements', 'data', ['name' => 'Valid custom']), true);
        $this->assertSame(6, $stored['intervalvalue']);
        $this->assertSame('months', $stored['intervalunit']);
        $legacystored = json_decode($DB->get_field('customcert_elements', 'data', ['name' => 'Legacy']), true);
        $this->assertArrayNotHasKey('intervalvalue', $legacystored);
    }

    /**
     * Legacy 1-5 year options keep their historical strtotime() results in the server timezone.
     */
    public function test_legacy_options_use_server_timezone_like_strtotime(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'Pacific/Auckland']));

        $start = strtotime('2024-02-29 23:30:00 UTC');
        $this->assertSame(strtotime('+1 year', $start), element::calculate_expiry_time($start, ['dateitem' => '-8']));
        $this->assertSame(strtotime('+5 years', $start), element::calculate_expiry_time($start, ['dateitem' => '-12']));
        // Legacy options overflow from 29 February to 1 March, unlike custom intervals which clamp.
        $this->assertSame(
            strtotime('2025-03-01 23:30:00 UTC'),
            element::calculate_expiry_time($start, ['dateitem' => '-8'])
        );
        $this->assertSame(
            strtotime('2025-02-28 23:30:00 UTC'),
            element::calculate_expiry_time($start, self::custom_payload(1, 'years'))
        );
    }

    /**
     * Test that get_type() returns 'expiry'.
     */
    public function test_get_type(): void {
        $el = new element($this->make_record());
        $this->assertSame('expiry', $el->get_type());
    }

    /** @var int The date of the start date source in the date source tests. */
    private const int SOURCE_TIME = 1741599000;

    /**
     * Create a student with a start date source, and a certificate they have been awarded.
     *
     * @param string $kind One of the kinds in date_sources()
     * @param bool $available False to leave the student without a date for the source.
     * @return array{courseid: int, customcertid: int, student: stdClass, source: string, start: int}
     */
    private function create_date_source_fixture(string $kind, bool $available = true): array {
        global $CFG;

        $CFG->enableoutcomes = 1;
        $this->setTimezone('UTC', 'UTC');

        $course = $this->getDataGenerator()->create_course([
            'enablecompletion' => 1,
            'startdate' => $kind === 'coursestart' ? self::SOURCE_TIME : strtotime('2020-01-01 UTC'),
            'enddate' => ($kind === 'courseend' && $available) ? self::SOURCE_TIME : 0,
        ]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user(
            $student->id,
            $course->id,
            null,
            'manual',
            $kind === 'enrolstart' ? self::SOURCE_TIME : 0,
            ($kind === 'enrolend' && $available) ? self::SOURCE_TIME : 0
        );

        $sources = [
            'coursegrade' => date_source_resolver::COURSE_GRADE,
            'completion' => date_source_resolver::COMPLETION,
            'enrolstart' => date_source_resolver::ENROLMENT_START,
            'enrolend' => date_source_resolver::ENROLMENT_END,
            'coursestart' => date_source_resolver::COURSE_START,
            'courseend' => date_source_resolver::COURSE_END,
        ];
        $source = $sources[$kind] ?? '';
        $gradeitem = null;

        if ($kind === 'coursegrade') {
            $gradeitem = grade_item::fetch_course_item($course->id);
        } else if ($kind === 'activity') {
            $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
            $source = (string)$assign->cmid;
            $gradeitem = grade_item::fetch([
                'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $course->id,
            ]);
        } else if ($kind === 'manual') {
            $gradeitem = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $course->id])->id]);
            $source = 'gradeitem:' . $gradeitem->id;
        } else if ($kind === 'outcome') {
            $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
            $scale = $this->getDataGenerator()->create_scale(['scale' => 'Not yet,Competent']);
            $outcome = new grade_outcome([
                'courseid' => $course->id, 'shortname' => 'out1', 'fullname' => 'Outcome 1', 'scaleid' => $scale->id,
            ]);
            $outcome->insert();
            $gradeitem = new grade_item([
                'courseid' => $course->id, 'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id,
                'itemnumber' => 1, 'itemname' => 'Outcome 1', 'outcomeid' => $outcome->id,
                'gradetype' => GRADE_TYPE_SCALE, 'scaleid' => $scale->id,
            ]);
            $gradeitem->insert();
            $source = 'gradeitem:' . $gradeitem->id;
        }

        if ($gradeitem && $available) {
            $grade = new grade_grade();
            $grade->itemid = $gradeitem->id;
            $grade->userid = $student->id;
            $grade->rawgrade = 2;
            $grade->finalgrade = 2;
            $grade->rawgrademax = 100;
            $grade->rawgrademin = 0;
            $grade->timecreated = self::SOURCE_TIME;
            $grade->timemodified = self::SOURCE_TIME;
            if ($kind === 'coursegrade') {
                // Otherwise the course grade is calculated from the grades of its items, which are not graded.
                $grade->overridden = self::SOURCE_TIME;
            }
            $grade->insert();
        }

        if ($kind === 'completion' && $available) {
            $this->insert_completion((int)$course->id, (int)$student->id, self::SOURCE_TIME);
        }

        [, $customcertid] = $this->create_customcert_setup(
            ['dateitem' => '-9', 'dateformat' => 'strftimedatetimeshort', 'startfrom' => 'award'],
            $course
        );
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        return [
            'courseid' => (int)$course->id,
            'customcertid' => $customcertid,
            'student' => $student,
            'source' => $source,
            'start' => self::SOURCE_TIME,
        ];
    }

    /**
     * Mark a course as completed.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $time
     */
    private function insert_completion(int $courseid, int $userid, int $time): void {
        global $DB;

        $DB->insert_record('course_completions', (object)[
            'userid' => $userid,
            'course' => $courseid,
            'timeenrolled' => 0,
            'timestarted' => 0,
            'timecompleted' => $time,
        ]);
    }

    /**
     * Set the expiry element on a certificate to start from a source, and add a Date element showing that source.
     *
     * @param array $fixture From create_date_source_fixture()
     * @param array $payload The expiry payload, without the start date.
     * @return array{element, element|\customcertelement_date\element} The expiry and date elements.
     */
    private function configure_expiry_and_date(array $fixture, array $payload): array {
        global $DB;

        $expiry = $DB->get_record_sql(
            "SELECT e.*
               FROM {customcert_elements} e
               JOIN {customcert_pages} p ON p.id = e.pageid
               JOIN {customcert} c ON c.templateid = p.templateid
              WHERE c.id = :customcertid AND e.element = 'expiry'",
            ['customcertid' => $fixture['customcertid']]
        );
        $expiry->data = json_encode($payload + ['startfrom' => $fixture['source']]);
        $DB->update_record('customcert_elements', $expiry);

        $date = clone $expiry;
        unset($date->id);
        $date->name = 'Date';
        $date->element = 'date';
        $date->data = json_encode(['dateitem' => $fixture['source'], 'dateformat' => $payload['dateformat']]);
        $date->id = $DB->insert_record('customcert_elements', $date);

        return [
            new element($DB->get_record('customcert_elements', ['id' => $expiry->id])),
            new \customcertelement_date\element($DB->get_record('customcert_elements', ['id' => $date->id])),
        ];
    }

    /**
     * Data provider for the start date sources, which are all available to the student.
     *
     * @return array<string, array{string}>
     */
    public static function date_sources(): array {
        return [
            'course grade' => ['coursegrade'],
            'activity grade' => ['activity'],
            'manual grade item' => ['manual'],
            'grade outcome' => ['outcome'],
            'course completion' => ['completion'],
            'enrolment start' => ['enrolstart'],
            'enrolment end' => ['enrolend'],
            'course start' => ['coursestart'],
            'course end' => ['courseend'],
        ];
    }

    /**
     * Data provider for the start date sources where the student can have no date.
     *
     * @return array<string, array{string}>
     */
    public static function unavailable_date_sources(): array {
        return array_diff_key(self::date_sources(), array_flip(['enrolment start', 'course start']));
    }

    /**
     * The expiry starts from the selected source, for fixed and custom intervals, in the PDF, preview and
     * report, and the Date element shows the same date for that source.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('date_sources')]
    public function test_expiry_starts_from_date_source(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind);
        $user = $DB->get_record('user', ['id' => $fixture['student']->id]);
        $format = 'strftimedatetimeshort';
        $award = (int)$DB->get_field('customcert_issues', 'timecreated', ['customcertid' => $fixture['customcertid']]);

        $payloads = [
            'fixed' => ['dateitem' => '-9', 'dateformat' => $format],
            'custom' => [
                'dateitem' => '-13', 'dateformat' => $format, 'intervalvalue' => 6, 'intervalunit' => 'months',
            ],
        ];
        foreach ($payloads as $name => $payload) {
            [$expiry, $date] = $this->configure_expiry_and_date($fixture, $payload);
            $expected = element::calculate_expiry_time($fixture['start'], $expiry->get_payload());
            $this->assertNotSame(element::calculate_expiry_time($award, $expiry->get_payload()), $expected, $name);

            $this->assertSame(
                $expected,
                element::get_expiry_date($fixture['customcertid'], (int)$fixture['student']->id),
                $name
            );
            $this->assertSame(
                element_helper::get_date_format_string($expected, $format),
                $this->capture_pdf_content($expiry, false, $user),
                $name
            );
            $this->assertStringContainsString(
                element_helper::get_date_format_string($expected, $format),
                element::get_expiry_html($fixture['customcertid'], (int)$fixture['student']->id),
                $name
            );

            // The Date element configured with the same source shows the date the expiry starts from.
            $this->assertSame(
                element_helper::get_date_format_string($fixture['start'], $format),
                $this->capture_pdf_content($date, false, $user),
                $name
            );

            $DB->delete_records('customcert_elements', ['element' => 'date']);
        }
    }

    /**
     * The expiry is blank when the source has no date for the student, and is not calculated from the award date.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unavailable_date_sources')]
    public function test_unavailable_date_source_has_no_expiry(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind, false);
        $user = $DB->get_record('user', ['id' => $fixture['student']->id]);
        $format = 'strftimedatetimeshort';

        foreach (['-9', '-13'] as $dateitem) {
            $payload = ['dateitem' => $dateitem, 'dateformat' => $format, 'intervalvalue' => 6, 'intervalunit' => 'months'];
            [$expiry, $date] = $this->configure_expiry_and_date($fixture, $payload);

            $this->assertSame(0, element::get_expiry_date($fixture['customcertid'], (int)$fixture['student']->id));
            $this->assertSame('', element::get_expiry_html($fixture['customcertid'], (int)$fixture['student']->id));
            $this->assertSame('', $this->capture_pdf_content($expiry, false, $user));
            $this->assertSame('', $this->capture_pdf_content($date, false, $user));

            $DB->delete_records('customcert_elements', ['element' => 'date']);
        }
    }

    /**
     * Grades dated by an override or earlier than the award keep the expiry on the grade date.
     */
    public function test_expiry_uses_grade_date_not_award_date(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('activity');
        $DB->set_field('customcert_issues', 'timecreated', $fixture['start'] + (10 * DAYSECS));

        $payload = ['dateitem' => '-13', 'dateformat' => 'strftimedate', 'intervalvalue' => 30, 'intervalunit' => 'days'];
        $this->configure_expiry_and_date($fixture, $payload);

        $this->assertSame(
            $fixture['start'] + (30 * DAYSECS),
            element::get_expiry_date($fixture['customcertid'], (int)$fixture['student']->id)
        );
    }

    /**
     * Start dates that are unsupported, or no longer exist, give no expiry rather than the award date.
     *
     * @param string $startfrom
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unsupported_start_dates')]
    public function test_unsupported_start_date_has_no_expiry(string $startfrom): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$elementid, $customcertid] = $this->create_customcert_setup(
            ['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => $startfrom]
        );
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        $this->assertSame(0, element::get_expiry_date($customcertid, (int)$student->id));
        $this->assertSame('', element::get_expiry_html($customcertid, (int)$student->id));
        $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
        $this->assertSame('', $this->capture_pdf_content($el, false, $DB->get_record('user', ['id' => $student->id])));
    }

    /**
     * Data provider for unsupported start dates.
     *
     * @return array<string, array{string}>
     */
    public static function unsupported_start_dates(): array {
        return [
            'current date' => [date_source_resolver::CURRENT_DATE],
            'relative expiry constant' => ['-8'],
            'unknown text' => ['timecreated'],
            'activity that does not exist' => ['999999'],
            'grade item that does not exist' => ['gradeitem:999999'],
            'start date made unavailable by a restore' => ['gradeitem:0'],
        ];
    }

    /**
     * An activity or grade item from another course gives no expiry, even if the student has a grade in it.
     */
    public function test_start_date_from_another_course_has_no_expiry(): void {
        $this->resetAfterTest();

        $fixture = $this->create_date_source_fixture('activity');
        $other = $this->create_date_source_fixture('manual');
        $student = $fixture['student'];
        $this->getDataGenerator()->enrol_user($student->id, $other['courseid']);
        // Grade the first student in the other course too.
        $item = grade_item::fetch(['courseid' => $other['courseid'], 'itemtype' => 'manual']);
        $grade = new grade_grade(['itemid' => $item->id, 'userid' => $student->id], false);
        $grade->rawgrade = 1;
        $grade->finalgrade = 1;
        $grade->timemodified = self::SOURCE_TIME;
        $grade->insert();

        $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedate'];
        $this->configure_expiry_and_date($fixture, $payload);
        $this->assertGreaterThan(0, element::get_expiry_date($fixture['customcertid'], (int)$student->id));

        $this->configure_expiry_and_date(['source' => $other['source']] + $fixture, $payload);
        $this->assertSame(0, element::get_expiry_date($fixture['customcertid'], (int)$student->id));
    }

    /**
     * A missing start date is the award date, and the Date element identifiers for the award and completion
     * dates are accepted as the same sources.
     */
    public function test_award_and_completion_start_dates(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$elementid, $customcertid] = $this->create_customcert_setup();
        $courseid = (int)$DB->get_field('customcert', 'course', ['id' => $customcertid]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $award = strtotime('2025-08-31 12:00:00 UTC');
        $DB->set_field('customcert_issues', 'timecreated', $award, ['customcertid' => $customcertid]);
        $completed = strtotime('2025-01-15 09:00:00 UTC');
        $this->insert_completion($courseid, (int)$student->id, $completed);

        $fromaward = strtotime('+1 year', $award);
        $fromcompletion = strtotime('+1 year', $completed);
        $payload = ['dateitem' => '-8', 'dateformat' => 'strftimedate'];
        $expectations = [
            'award' => $fromaward,
            '' => $fromaward,
            '-1' => $fromaward,
            'coursecomplete' => $fromcompletion,
            '-2' => $fromcompletion,
        ];
        foreach ($expectations as $startfrom => $expected) {
            $data = json_encode($payload + ['startfrom' => $startfrom]);
            $DB->set_field('customcert_elements', 'data', $data, ['id' => $elementid]);
            $this->assertSame($expected, element::get_expiry_date($customcertid, (int)$student->id), "'$startfrom'");
        }

        // Payloads saved before the start date was stored.
        $DB->set_field('customcert_elements', 'data', json_encode($payload), ['id' => $elementid]);
        $this->assertSame($fromaward, element::get_expiry_date($customcertid, (int)$student->id));
    }

    /**
     * Previews calculate from the current time whatever the start date is.
     */
    public function test_preview_ignores_start_date(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('completion', false);
        $user = $DB->get_record('user', ['id' => $fixture['student']->id]);
        $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedate'];
        [$expiry] = $this->configure_expiry_and_date($fixture, $payload);

        $this->assertSame(
            element_helper::get_date_format_string(strtotime('+2 years'), 'strftimedate'),
            $this->capture_pdf_content($expiry, true, $user)
        );
    }

    /**
     * Get the start date options from an expiry form.
     *
     * @param stdClass $course
     * @param array $payload The saved payload, if the form is for an existing element.
     * @return MoodleQuickForm
     */
    private function build_form_for_course(stdClass $course, array $payload = []): MoodleQuickForm {
        global $CFG, $COURSE;

        require_once($CFG->dirroot . '/mod/customcert/includes/colourpicker.php');
        MoodleQuickForm::registerElementType(
            'customcert_colourpicker',
            $CFG->dirroot . '/mod/customcert/includes/colourpicker.php',
            'MoodleQuickForm_customcert_colourpicker'
        );

        $el = new element($this->make_record(['data' => $payload ? json_encode($payload) : null]));
        $mform = new MoodleQuickForm('expirystartfrom', 'post', '');
        // Creating the form sets up the page, which resets the course.
        $COURSE = $course;
        $el->build_form($mform);
        $el->prepare_form($mform);

        return $mform;
    }

    /**
     * The form offers the date sources of the Date element except the current date, and the course's grades.
     */
    public function test_form_offers_start_date_sources(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;
        $CFG->enableoutcomes = 1;

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $manual = $this->getDataGenerator()->create_grade_item(['courseid' => $course->id, 'itemname' => 'Manual item']);

        $mform = $this->build_form_for_course($course, ['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => '-3']);
        $options = [];
        foreach ($mform->getElement('startfrom')->_options as $option) {
            $options[(string)$option['attr']['value']] = $option['text'];
        }

        $this->assertSame(
            ['award', 'coursecomplete', '-6', '-7', '-3', '-4', '0', (string)$assign->cmid, 'gradeitem:' . $manual->id],
            array_map('strval', array_keys($options))
        );
        $this->assertArrayNotHasKey(date_source_resolver::CURRENT_DATE, $options);
        $this->assertSame(get_string('awarddate', 'customcertelement_expiry'), $options['award']);
        $this->assertSame(get_string('coursestartdate', 'customcertelement_expiry'), $options['-3']);
        $this->assertSame(['-3'], $mform->getElement('startfrom')->getValue());

        // Completion is only offered when it is enabled in the course.
        $nocompletion = $this->getDataGenerator()->create_course(['enablecompletion' => 0]);
        $mform = $this->build_form_for_course($nocompletion);
        $values = array_column(array_column($mform->getElement('startfrom')->_options, 'attr'), 'value');
        $this->assertNotContains('coursecomplete', $values);
        $this->assertContains('award', $values);
    }

    /**
     * The grade options of the form include grade outcomes, which are stored by grade item id.
     */
    public function test_form_offers_grade_outcomes(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableoutcomes = 1;

        $fixture = $this->create_date_source_fixture('outcome');
        $course = get_course($fixture['courseid']);
        $mform = $this->build_form_for_course($course);

        $values = array_column(array_column($mform->getElement('startfrom')->_options, 'attr'), 'value');
        $this->assertContains($fixture['source'], $values);
    }

    /**
     * A start date whose activity or grade item has been deleted stays selected when the element is edited, so saving
     * does not change it to the award date.
     */
    public function test_form_keeps_unavailable_start_date_selected(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        foreach (['999999', 'gradeitem:999999'] as $startfrom) {
            $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => $startfrom];
            $mform = $this->build_form_for_course($course, $payload);
            $select = $mform->getElement('startfrom');

            $this->assertSame([$startfrom], $select->getValue());
            $texts = array_column($select->_options, 'text');
            $this->assertContains(get_string('startfromunavailable', 'customcertelement_expiry'), $texts);
            $this->assertSame('award', (string)$select->_options[0]['attr']['value']);
        }

        // Start dates that are not tied to an activity or grade item add nothing.
        $mform = $this->build_form_for_course($course, ['dateitem' => '-9', 'startfrom' => 'award']);
        $texts = array_column($mform->getElement('startfrom')->_options, 'text');
        $this->assertNotContains(get_string('startfromunavailable', 'customcertelement_expiry'), $texts);
    }

    /**
     * The Date element identifiers for the award and completion dates are exported as the equivalent start dates,
     * so they are imported as the same source.
     */
    public function test_export_import_start_date_aliases(): void {
        $exporter = $this->make_exporter();
        $base = ['dateitem' => '-9', 'dateformat' => 'strftimedate',
            'font' => 'times', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0];

        foreach (['-1' => 'award', '-2' => 'coursecomplete'] as $stored => $expected) {
            $exported = $exporter->export(json_encode($base + ['startfrom' => (string)$stored]));
            $this->assertSame($expected, $exported['startfrom']['value']);
            $this->assertSame($expected, json_decode($exporter->convert_for_import($exported), true)['startfrom']);
        }
    }

    /**
     * The Date and Expiry elements show the same date whichever is rendered first, including when the course has a
     * regrade pending that changes the stored grade.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('grade_date_sources')]
    public function test_pdf_dates_match_with_a_pending_regrade_in_either_order(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedatetimeshort'];
        $results = [];
        foreach (['expiry first', 'date first'] as $order) {
            $fixture = $this->create_date_source_fixture($kind);
            [$expiry, $date] = $this->configure_expiry_and_date($fixture, $payload);
            $user = $DB->get_record('user', ['id' => $fixture['student']->id]);

            // The grade is stored, but a regrade is pending that recalculates the course and its items.
            $DB->set_field('grade_items', 'needsupdate', 1, ['courseid' => $fixture['courseid']]);
            $this->assertNotEmpty(grade_needs_regrade_final_grades($fixture['courseid']));

            $elements = $order === 'expiry first' ? [$expiry, $date] : [$date, $expiry];
            $content = [];
            foreach ($elements as $el) {
                $content[$el->get_name()] = $this->capture_pdf_content($el, false, $user);
            }
            $this->assertEmpty(grade_needs_regrade_final_grades($fixture['courseid']));
            ksort($content);
            $results[$order] = $content;
        }

        $this->assertSame($results['expiry first'], $results['date first']);
        $this->assertNotSame('', $results['expiry first']['Date']);
        $this->assertNotSame('', $results['expiry first']['Expiry']);
    }

    /**
     * Data provider for the start date sources that are grades.
     *
     * @return array<string, array{string}>
     */
    public static function grade_date_sources(): array {
        $grades = ['course grade', 'activity grade', 'manual grade item', 'grade outcome'];

        return array_intersect_key(self::date_sources(), array_flip($grades));
    }

    /**
     * The expiry reads stored grades, so viewing a report or the verification page never regrades the course.
     */
    public function test_expiry_does_not_regrade_the_course(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('activity');
        $userid = (int)$fixture['student']->id;
        [$expiry] = $this->configure_expiry_and_date($fixture, ['dateitem' => '-9', 'dateformat' => 'strftimedate']);
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);
        $user = $DB->get_record('user', ['id' => $userid]);

        grade_item::fetch_course_item($fixture['courseid'])->force_regrading();

        $this->assertNotSame(0, element::get_expiry_date($fixture['customcertid'], $userid, $issueid));
        $this->assertNotSame('', element::get_expiry_html($fixture['customcertid'], $userid, $issueid));
        $this->assertSame('', element::get_expiry_html($fixture['customcertid'], $userid, $issueid, true));
        $this->assertNotEmpty(grade_needs_regrade_final_grades($fixture['courseid']));

        // Generating the PDF regrades, as that is where grades are expected to be brought up to date.
        $this->assertNotSame('', $this->capture_pdf_content($expiry, false, $user));
        $this->assertEmpty(grade_needs_regrade_final_grades($fixture['courseid']));
    }

    /**
     * Where anyone can view the expiry, one that starts from a grade or enrolment is not shown, as it could reveal
     * what the recipient cannot see in the gradebook or what is private to them. It is still shown in the PDF and in
     * reports.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('non_public_date_sources')]
    public function test_private_expiry_is_not_shown_publicly(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind);
        $userid = (int)$fixture['student']->id;
        $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedate'];
        [$expiry] = $this->configure_expiry_and_date($fixture, $payload);
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);
        $user = $DB->get_record('user', ['id' => $userid]);

        foreach ([$issueid, null] as $issue) {
            $this->assertSame('', element::get_expiry_html($fixture['customcertid'], $userid, $issue, true));
            $this->assertNotSame('', element::get_expiry_html($fixture['customcertid'], $userid, $issue));
        }
        $this->assertNotSame(0, element::get_expiry_date($fixture['customcertid'], $userid, $issueid));
        $this->assertNotSame('', $this->capture_pdf_content($expiry, false, $user));
    }

    /**
     * Data provider for the start date sources that pages anyone can view do not show an expiry from.
     *
     * @return array<string, array{string}>
     */
    public static function non_public_date_sources(): array {
        return array_diff_key(self::date_sources(), self::public_date_sources());
    }

    /**
     * Where anyone can verify a certificate, those who cannot see the recipient's grades and enrolments are only told
     * whether an expiry that starts from one has passed, and those who can see the expiry date.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('non_public_date_sources')]
    public function test_verification_shows_only_the_status_of_a_private_expiry(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind);
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        // The start date is in 2025, so a long interval is still valid and a short one has expired.
        $intervals = [
            'Valid' => ['dateitem' => element::EXPIRY_CUSTOM, 'intervalvalue' => 100, 'intervalunit' => 'years'],
            'Expired' => ['dateitem' => element::EXPIRY_CUSTOM, 'intervalvalue' => 1, 'intervalunit' => 'days'],
        ];
        foreach ($intervals as $status => $interval) {
            $payload = $interval + ['dateformat' => 'strftimedate', 'startfrom' => $fixture['source']];
            $DB->set_field('customcert_elements', 'data', json_encode($payload), ['element' => 'expiry']);

            $public = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, false);
            $this->assertSame('', $public['expiry']);
            $this->assertStringContainsString(">$status</span>", $public['expirystatus']);
            $this->assertStringNotContainsString('20', strip_tags($public['expirystatus']));

            $authorised = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, true);
            $this->assertNotSame('', $authorised['expiry']);
            $this->assertStringNotContainsString($status, strip_tags($authorised['expiry']));
            $this->assertSame('', $authorised['expirystatus']);
        }
    }

    /**
     * Where anyone can verify a certificate, an expiry that starts from the award date, course completion or the
     * course dates is shown as a date to everyone.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('public_date_sources')]
    public function test_verification_shows_the_date_of_other_expiry_to_everyone(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind);
        $this->configure_expiry_and_date($fixture, ['dateitem' => '-9', 'dateformat' => 'strftimedate']);
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        foreach ([false, true] as $canviewprivate) {
            $shown = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, $canviewprivate);
            $this->assertNotSame('', $shown['expiry']);
            $this->assertSame('', $shown['expirystatus']);
        }
    }

    /**
     * Where anyone can verify a certificate, an expiry that cannot be calculated is shown as unavailable to everyone,
     * whatever its start date, instead of being blank like a certificate that never expires. It is not styled as valid
     * or expired, and it is never calculated from the award date.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unavailable_date_sources')]
    public function test_verification_shows_unavailable_for_an_unavailable_start_date(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind, false);
        $this->configure_expiry_and_date($fixture, ['dateitem' => '-9', 'dateformat' => 'strftimedate']);
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        foreach ([false, true] as $canviewprivate) {
            $shown = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, $canviewprivate);

            $this->assert_unavailable_status($shown);
        }
    }

    /**
     * Where the start date is available the expiry is shown, as unavailable is only for an expiry that cannot be
     * calculated.
     */
    public function test_verification_does_not_show_unavailable_for_an_available_start_date(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('completion');
        $this->configure_expiry_and_date($fixture, ['dateitem' => '-9', 'dateformat' => 'strftimedate']);
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        foreach ([false, true] as $canviewprivate) {
            $shown = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, $canviewprivate);
            $this->assertNotSame('', $shown['expiry']);
            $this->assertSame('', $shown['expirystatus']);
        }
    }

    /**
     * Assert that the verification result is an unavailable status and nothing else.
     *
     * @param string[] $shown The 'expiry' and 'expirystatus' HTML.
     */
    private function assert_unavailable_status(array $shown): void {
        $this->assertSame('', $shown['expiry']);
        $label = get_string('expirystatusunavailable', 'customcertelement_expiry');
        $this->assertStringContainsString(">$label</span>", $shown['expirystatus']);
        $this->assertStringContainsString('customcertelement-expiry unavailable', $shown['expirystatus']);
        $this->assertDoesNotMatchRegularExpression(
            '/customcertelement-expiry[^"]*\b(ok|expired|expire-soon)\b/',
            $shown['expirystatus']
        );
    }

    /**
     * A start date is read as it is now, so unenrolling the user, which removes their enrolments and, if it was their
     * last in the course, their grades, makes the expiry unavailable. It is shown as unavailable on the verification
     * page, to everyone, and stays blank in the PDF and reports.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unenrolment_date_sources')]
    public function test_verification_shows_unavailable_after_unenrolment(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind);
        [$expiry, $date] = $this->configure_expiry_and_date(
            $fixture,
            ['dateitem' => '-9', 'dateformat' => 'strftimedate']
        );
        $userid = (int)$fixture['student']->id;
        $user = $DB->get_record('user', ['id' => $userid]);
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        // The expiry is shown to those who may see it, and only whether it has passed to everyone else.
        $before = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, true);
        $this->assertNotSame('', $before['expiry']);
        $this->assertNotSame('', $this->capture_pdf_content($expiry, false, $user));

        $instance = $DB->get_record('enrol', ['courseid' => $fixture['courseid'], 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $userid);
        $this->assertFalse($DB->record_exists('user_enrolments', ['userid' => $userid]));

        foreach ([false, true] as $canviewprivate) {
            $shown = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, $canviewprivate);

            $this->assert_unavailable_status($shown);
        }

        // The PDF and reports stay blank, and the Date element has nothing to show either.
        $this->assertSame(0, element::get_expiry_date($fixture['customcertid'], $userid, $issueid));
        $this->assertSame('', element::get_expiry_html($fixture['customcertid'], $userid, $issueid));
        $this->assertSame('', $this->capture_pdf_content($expiry, false, $user));
        $this->assertSame('', $this->capture_pdf_content($date, false, $user));
    }

    /**
     * Data provider for the start dates that are lost when the user is unenrolled, which are the enrolment dates and
     * the grades, as the grades of a user are removed with their last enrolment.
     *
     * @return array<string, array{string}>
     */
    public static function unenrolment_date_sources(): array {
        return array_intersect_key(
            self::date_sources(),
            array_flip(['course grade', 'activity grade', 'manual grade item', 'grade outcome', 'enrolment start', 'enrolment end'])
        );
    }

    /**
     * An expiry that starts from the award date is not lost when the user is unenrolled.
     */
    public function test_verification_award_expiry_survives_unenrolment(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('coursestart');
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        $instance = $DB->get_record('enrol', ['courseid' => $fixture['courseid'], 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $userid);

        foreach ([false, true] as $canviewprivate) {
            $shown = element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, $canviewprivate);
            $this->assertNotSame('', $shown['expiry']);
            $this->assertSame('', $shown['expirystatus']);
        }
    }

    /**
     * Nothing is shown about the expiry of a certificate that has no Expiry element, which is not unavailable.
     */
    public function test_verification_shows_nothing_without_an_expiry_element(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('activity', false);
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);
        $DB->delete_records('customcert_elements', ['element' => 'expiry']);

        $this->assertFalse(element::has_expiry($fixture['customcertid']));
        foreach ([false, true] as $canviewprivate) {
            $this->assertSame(
                ['expiry' => '', 'expirystatus' => ''],
                element::get_verification_expiry($fixture['customcertid'], $userid, $issueid, $canviewprivate)
            );
        }
    }

    /**
     * Where anyone can view the expiry, one that starts from the award date, course completion or the course dates
     * is shown.
     *
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('public_date_sources')]
    public function test_other_expiry_is_shown_publicly(string $kind): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture($kind);
        $this->configure_expiry_and_date($fixture, ['dateitem' => '-9', 'dateformat' => 'strftimedate']);
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        $this->assertNotSame(
            '',
            element::get_expiry_html($fixture['customcertid'], (int)$fixture['student']->id, $issueid, true)
        );
    }

    /**
     * The award date, including where it is not stored, is shown where anyone can view the expiry.
     */
    public function test_award_expiry_is_shown_publicly(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_date_source_fixture('coursestart');
        $userid = (int)$fixture['student']->id;
        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['customcertid' => $fixture['customcertid']]);

        foreach (['award', '', '-1'] as $startfrom) {
            $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => $startfrom];
            $DB->set_field('customcert_elements', 'data', json_encode($payload), ['element' => 'expiry']);
            $this->assertNotSame(
                '',
                element::get_expiry_html($fixture['customcertid'], $userid, $issueid, true),
                "'$startfrom'"
            );
        }
    }

    /**
     * Data provider for the start date sources that pages anyone can view show an expiry from.
     *
     * @return array<string, array{string}>
     */
    public static function public_date_sources(): array {
        return array_intersect_key(self::date_sources(), array_flip(['course completion', 'course start', 'course end']));
    }

    /**
     * The Date element identifiers for the award and completion dates select the matching option when editing.
     */
    public function test_form_selects_option_for_start_date_aliases(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        foreach (['-1' => 'award', '-2' => 'coursecomplete'] as $stored => $option) {
            $payload = ['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => (string)$stored];
            $mform = $this->build_form_for_course($course, $payload);
            $this->assertSame([$option], $mform->getElement('startfrom')->getValue(), (string)$stored);
        }
    }

    /**
     * Every start date is stored as submitted and populates the form again.
     *
     * @param string $startfrom
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('stored_start_dates')]
    public function test_start_date_is_stored(string $startfrom): void {
        $el = new element($this->make_record());
        $data = $el->normalise_data((object)['dateitem' => '-9', 'dateformat' => 'strftimedate', 'startfrom' => $startfrom]);
        $this->assertSame($startfrom, $data['startfrom']);
        $this->assertArrayNotHasKey('intervalvalue', $data);
    }

    /**
     * Data provider for the stored start dates.
     *
     * @return array<string, array{string}>
     */
    public static function stored_start_dates(): array {
        return [
            'award' => ['award'],
            'completion' => ['coursecomplete'],
            'course grade' => ['0'],
            'course start' => ['-3'],
            'enrolment end' => ['-7'],
            'activity' => ['25'],
            'grade item' => ['gradeitem:31'],
        ];
    }

    /**
     * Start dates that can be exported are imported unchanged, and any that refer to a course's activities or grade
     * items are imported as unavailable with a warning, never as the award date or an item of another course.
     */
    public function test_export_import_start_dates(): void {
        $warnings = [];
        $logger = $this->createMock(template_import_logger_interface::class);
        $logger->method('warning')->willReturnCallback(function (string $message) use (&$warnings) {
            $warnings[] = $message;
        });
        $exporter = new exporter('expiry', $logger, $this->createMock(template_appendix_manager_interface::class));
        $base = ['dateitem' => '-9', 'dateformat' => 'strftimedate',
            'font' => 'times', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0];

        foreach (['award', 'coursecomplete', '0', '-3', '-4', '-6', '-7'] as $startfrom) {
            $exported = $exporter->export(json_encode($base + ['startfrom' => $startfrom]));
            $this->assertSame($startfrom, $exported['startfrom']['value']);
            $imported = json_decode($exporter->convert_for_import($exported), true);
            $this->assertSame($startfrom, $imported['startfrom']);
        }
        $this->assertSame([], $warnings);

        foreach (['25', 'gradeitem:31', element::START_UNAVAILABLE] as $startfrom) {
            $warnings = [];
            $exported = $exporter->export(json_encode(['startfrom' => $startfrom, 'dateitem' => '-10'] + $base));
            $imported = json_decode($exporter->convert_for_import($exported), true);

            $this->assertSame(element::START_UNAVAILABLE, $imported['startfrom'], $startfrom);
            $this->assertSame('-10', $imported['dateitem']);
            $this->assertSame([get_string('warningimportstartfrom', 'customcertelement_expiry')], $warnings);
        }
    }

    /**
     * The custom interval of an element with an unavailable start date is imported, and an invalid one still is not.
     */
    public function test_import_unavailable_start_date_keeps_the_custom_interval(): void {
        $exporter = $this->make_exporter();
        $base = ['dateitem' => element::EXPIRY_CUSTOM, 'dateformat' => 'validfor', 'startfrom' => '25',
            'intervalvalue' => 18, 'intervalunit' => 'months',
            'font' => 'times', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0];

        $imported = json_decode($exporter->convert_for_import($exporter->export(json_encode($base))), true);
        $this->assertSame(element::START_UNAVAILABLE, $imported['startfrom']);
        $this->assertSame(18, $imported['intervalvalue']);
        $this->assertSame('months', $imported['intervalunit']);

        $this->expectException(format_error::class);
        $exporter->convert_for_import($exporter->export(json_encode(['intervalvalue' => 0] + $base)));
    }

    /**
     * An import keeps an expiry element that starts from an activity or grade item, with its position, style and
     * format, but with no start date, and warns about it. The element can then be given a start date.
     */
    public function test_template_import_keeps_expiry_element_with_course_specific_start_date(): void {
        global $DB;

        $this->resetAfterTest();
        $this->preventResetByRollback();

        $warnings = [];
        $logger = $this->createMock(template_import_logger_interface::class);
        $logger->method('warning')->willReturnCallback(function (string $message) use (&$warnings) {
            $warnings[] = $message;
        });
        $clock = $this->createMock(\core\clock::class);
        $clock->method('time')->willReturn(1000000);
        $importer = new \mod_customcert\export\template(
            $clock,
            new \mod_customcert\export\page(
                $clock,
                new \mod_customcert\export\element(
                    $clock,
                    $logger,
                    $this->createMock(template_appendix_manager_interface::class)
                )
            )
        );

        $data = fn(string $startfrom): array => [
            'dateitem' => ['value' => element::EXPIRY_CUSTOM], 'dateformat' => ['value' => 'validfor'],
            'startfrom' => ['value' => $startfrom],
            'intervalvalue' => ['value' => 6], 'intervalunit' => ['value' => 'months'],
            'font' => ['value' => 'times'], 'fontsize' => ['value' => 14],
            'colour' => ['value' => '#336699'], 'width' => ['value' => 80],
        ];
        $layout = fn(int $posx): array => [
            'posx' => $posx, 'posy' => 55, 'refpoint' => 2, 'alignment' => 'C', 'sequence' => 1,
        ];

        $importer->import(1, [
            'name' => 'Imported expiry template',
            'pages' => [[
                'width' => 210, 'height' => 297, 'leftmargin' => 10, 'rightmargin' => 10, 'sequence' => 1,
                'elements' => [
                    ['name' => 'Course grade', 'element' => 'expiry', 'data' => $data('0')] + $layout(10),
                    ['name' => 'Activity', 'element' => 'expiry', 'data' => $data('25')] + $layout(20),
                    ['name' => 'Grade item', 'element' => 'expiry', 'data' => $data('gradeitem:31')] + $layout(30),
                ],
            ]],
        ]);

        $this->assertEquals(
            ['Course grade' => 10, 'Activity' => 20, 'Grade item' => 30],
            $DB->get_records_menu('customcert_elements', null, 'posx', 'name, posx')
        );
        $expected = ['Course grade' => '0', 'Activity' => element::START_UNAVAILABLE, 'Grade item' => element::START_UNAVAILABLE];
        foreach ($expected as $name => $startfrom) {
            $record = $DB->get_record('customcert_elements', ['name' => $name], '*', MUST_EXIST);
            $payload = json_decode($record->data, true);
            $this->assertSame($startfrom, $payload['startfrom'], $name);
            $this->assertSame([14, '#336699', 80, 55, 2, 'C'], [
                $payload['fontsize'], $payload['colour'], $payload['width'], (int)$record->posy, (int)$record->refpoint,
                $record->alignment,
            ], $name);
            $this->assertSame([element::EXPIRY_CUSTOM, 'validfor', 6, 'months'], [
                $payload['dateitem'], $payload['dateformat'], $payload['intervalvalue'], $payload['intervalunit'],
            ], $name);
        }
        $this->assertSame(
            array_fill(0, 2, get_string('warningimportstartfrom', 'customcertelement_expiry')),
            $warnings
        );

        // The form keeps it selected as unavailable, so it does not become the award date when saved, and offers
        // other start dates to replace it with.
        $this->setAdminUser();
        $record = $DB->get_record('customcert_elements', ['name' => 'Activity'], '*', MUST_EXIST);
        $mform = $this->build_form_for_course(
            $this->getDataGenerator()->create_course(),
            json_decode($record->data, true)
        );
        $select = $mform->getElement('startfrom');
        $this->assertSame([element::START_UNAVAILABLE], $select->getValue());
        $this->assertContains(
            get_string('startfromunavailable', 'customcertelement_expiry'),
            array_column($select->_options, 'text')
        );
        $this->assertEqualsCanonicalizing(
            ['award', '-3', '-4', '-6', '-7', '0', element::START_UNAVAILABLE],
            array_column(array_column($select->_options, 'attr'), 'value')
        );
    }
}

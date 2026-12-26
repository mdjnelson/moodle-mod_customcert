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
 * Unit tests for the date element.
 *
 * @package    customcertelement_date
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_date;

use advanced_testcase;
use context_module;
use grade_grade;
use grade_item;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\element\form_element_interface;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\validatable_element_interface;
use mod_customcert\element_helper;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use mod_customcert\template;
use pdf;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * Unit tests for the date element.
 *
 * @package    customcertelement_date
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_date\element::class)]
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
            'name' => 'Date',
            'element' => 'date',
            'data' => json_encode([
                'dateitem' => element::DATE_CURRENT_DATE,
                'dateformat' => 'strftimedate',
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
     * Test the date type constants are defined.
     */
    public function test_constants_defined(): void {
        $this->assertSame('0', element::DATE_COURSE_GRADE);
        $this->assertSame('-1', element::DATE_ISSUE);
        $this->assertSame('-2', element::DATE_COMPLETION);
        $this->assertSame('-3', element::DATE_COURSE_START);
        $this->assertSame('-4', element::DATE_COURSE_END);
        $this->assertSame('-5', element::DATE_CURRENT_DATE);
        $this->assertSame('-6', element::DATE_ENROLMENT_START);
        $this->assertSame('-7', element::DATE_ENROLMENT_END);
    }

    /**
     * Test that normalise_data() returns expected keys and values.
     */
    public function test_normalise_data_returns_expected_keys(): void {
        $el = new element($this->make_record());
        $formdata = (object) [
            'dateitem' => element::DATE_ISSUE,
            'dateformat' => 'strftimemonthyear',
            'font' => 'helvetica',
            'fontsize' => 14,
            'colour' => '#ff0000',
            'width' => 100,
        ];
        $result = $el->normalise_data($formdata);
        $this->assertSame(element::DATE_ISSUE, $result['dateitem']);
        $this->assertSame('strftimemonthyear', $result['dateformat']);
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
     * Test that render_html() returns a non-empty string for current date.
     */
    public function test_render_html_returns_current_date(): void {
        $el = new element($this->make_record());
        $html = $el->render_html();
        $this->assertIsString($html);
        $this->assertNotEmpty($html);
    }

    /**
     * Test that get_type() returns 'date'.
     */
    public function test_get_type(): void {
        $el = new element($this->make_record());
        $this->assertSame('date', $el->get_type());
    }

    /**
     * Helper to create a full customcert setup and return [elementid, customcertid, courseid].
     *
     * @param string $dateitem
     * @param \stdClass|null $course Course to create the certificate in.
     * @return array{int, int, int}
     */
    private function create_customcert_setup(string $dateitem, ?\stdClass $course = null): array {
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
        $rec->name = 'Date';
        $rec->element = 'date';
        $rec->pageid = $pageid;
        $rec->data = json_encode(['dateitem' => $dateitem, 'dateformat' => 'strftimedate']);
        $rec->sequence = element_helper::get_element_sequence($pageid);
        $rec->timecreated = time();
        $rec->id = $DB->insert_record('customcert_elements', $rec);
        return [(int)$rec->id, (int)$customcert->id, (int)$course->id];
    }

    /**
     * Test render() uses mod grade date when dateitem is a cmid (get_mod_grade_info path).
     */
    public function test_render_mod_grade_date(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $gi = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $assign->id, 'courseid' => $course->id,
        ]);

        $time = time();
        $grade = new grade_grade();
        $grade->itemid = $gi->id;
        $grade->userid = $student->id;
        $grade->rawgrade = 75;
        $grade->finalgrade = 75;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();

        // Use cmid as dateitem (the mod-grade path).
        [$elementid, $customcertid] = $this->create_customcert_setup((string)$assign->cmid, $course);
        $DB->set_field(
            'customcert_elements',
            'data',
            json_encode(['dateitem' => (string)$assign->cmid, 'dateformat' => 'strftimedate']),
            ['id' => $elementid]
        );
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
     * Test render() uses course grade date when dateitem is DATE_COURSE_GRADE.
     */
    public function test_render_course_grade_date(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $coursegradeitem = grade_item::fetch_course_item($course->id);

        $time = time();
        $grade = new grade_grade();
        $grade->itemid = $coursegradeitem->id;
        $grade->userid = $student->id;
        $grade->rawgrade = 80;
        $grade->finalgrade = 80;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();

        [$elementid, $customcertid] = $this->create_customcert_setup(element::DATE_COURSE_GRADE, $course);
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
     * Test render() does not throw a TypeError when dateformat is stored as a legacy integer.
     *
     * Prior to the fix in cfd41a98, passing an integer dateformat to get_date_format_string()
     * caused a fatal TypeError under PHP 8.3. This test stores dateformat as an integer in the
     * JSON payload and exercises the full render() code path to prove the fix holds.
     */
    public function test_render_with_legacy_integer_dateformat(): void {
        global $DB;

        $this->resetAfterTest();

        [$elementid, $customcertid] = $this->create_customcert_setup(element::DATE_ISSUE);

        // Overwrite with an integer dateformat to simulate legacy JSON data.
        $DB->set_field(
            'customcert_elements',
            'data',
            json_encode(['dateitem' => element::DATE_ISSUE, 'dateformat' => 1]),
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
     * Test render_html() does not throw a TypeError when dateformat is stored as a legacy integer.
     *
     * Prior to the fix in cfd41a98, passing an integer dateformat to get_date_format_string()
     * caused a fatal TypeError under PHP 8.3. This test stores dateformat as an integer in the
     * JSON payload and exercises the full render_html() code path to prove the fix holds.
     */
    public function test_render_html_with_legacy_integer_dateformat(): void {
        $el = new element($this->make_record([
            'data' => json_encode([
                'dateitem' => element::DATE_CURRENT_DATE,
                'dateformat' => 1,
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
     * Test render() uses grade item date when dateitem is gradeitem:N.
     */
    public function test_render_gradeitem_date(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $gi = $this->getDataGenerator()->create_grade_item(['itemname' => 'Manual item', 'courseid' => $course->id]);
        $gi = grade_item::fetch(['id' => $gi->id]);

        $time = time();
        $grade = new grade_grade();
        $grade->itemid = $gi->id;
        $grade->userid = $student->id;
        $grade->rawgrade = 60;
        $grade->finalgrade = 60;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();

        $dateitem = 'gradeitem:' . $gi->id;
        [$elementid, $customcertid] = $this->create_customcert_setup($dateitem, $course);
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
     * Renders the enrolment start date element for a student whose enrolment has the given times.
     *
     * @param int $timestart The user_enrolments timestart value.
     * @param int $timecreated The user_enrolments timecreated value.
     * @return string|null The rendered content, or null if nothing was rendered.
     */
    private function render_enrolment_start(int $timestart, int $timecreated): ?string {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $DB->set_field('user_enrolments', 'timestart', $timestart, ['userid' => $student->id]);
        $DB->set_field('user_enrolments', 'timecreated', $timecreated, ['userid' => $student->id]);

        [$elementid, $customcertid] = $this->create_customcert_setup(element::DATE_ENROLMENT_START, $course);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);

        $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
        $user = $DB->get_record('user', ['id' => $student->id]);

        $content = null;
        $pdf = $this->getMockBuilder(pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(function (...$args) use (&$content) {
            $content = $args[4];
            return 0;
        });
        $pdf->AddPage();
        $el->render($pdf, false, $user);

        return $content;
    }

    /**
     * Test render() uses the explicit enrolment start time when one is set.
     */
    public function test_render_enrolment_start_uses_timestart(): void {
        $this->resetAfterTest();

        $timestart = 1600000000;
        $timecreated = 1500000000;
        $content = $this->render_enrolment_start($timestart, $timecreated);

        $this->assertSame(element_helper::get_date_format_string($timestart, 'strftimedate'), $content);
        $this->assertNotSame(element_helper::get_date_format_string($timecreated, 'strftimedate'), $content);
    }

    /**
     * Test render() falls back to the enrolment creation time when timestart is 0.
     */
    public function test_render_enrolment_start_falls_back_to_timecreated(): void {
        $this->resetAfterTest();

        $timecreated = 1500000000;
        $content = $this->render_enrolment_start(0, $timecreated);

        $this->assertSame(element_helper::get_date_format_string($timecreated, 'strftimedate'), $content);
    }

    /**
     * Render the element to a mocked PDF and return the content it passed to the renderer.
     *
     * @param element $el
     * @param bool $preview
     * @param stdClass $user
     * @return string
     */
    private function capture_pdf_content(element $el, bool $preview, stdClass $user): string {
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
     * Grade a user on a grade item at a known time.
     *
     * @param grade_item $item
     * @param int $userid
     * @param int $time
     * @param bool $overridden Whether the grade is overridden, so that a regrade keeps it.
     */
    private function grade_user(grade_item $item, int $userid, int $time, bool $overridden = false): void {
        $grade = new grade_grade();
        $grade->itemid = $item->id;
        $grade->userid = $userid;
        $grade->rawgrade = 50;
        $grade->finalgrade = 50;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        if ($overridden) {
            // Otherwise a regrade calculates the course grade from its items, and sets when it was graded to now.
            $grade->overridden = $time;
        }
        $grade->insert();
    }

    /**
     * With several enrolments the Date element shows the earliest start and the latest end, whatever their status.
     */
    public function test_render_enrolment_dates_use_all_enrolments(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        [$elementid, $customcertid, $courseid] = $this->create_customcert_setup(element::DATE_ENROLMENT_START);
        $student = $this->getDataGenerator()->create_user();
        $rows = [
            ['timestart' => 1600000000, 'timeend' => 1700000000, 'timecreated' => 1400000000, 'status' => ENROL_USER_ACTIVE],
            ['timestart' => 0, 'timeend' => 0, 'timecreated' => 1500000000, 'status' => ENROL_USER_ACTIVE],
            ['timestart' => 1550000000, 'timeend' => 1800000000, 'timecreated' => 1450000000, 'status' => ENROL_USER_SUSPENDED],
        ];
        foreach ($rows as $order => $row) {
            $instanceid = $DB->insert_record('enrol', (object)[
                'enrol' => 'self', 'courseid' => $courseid, 'status' => ENROL_INSTANCE_ENABLED,
                'sortorder' => 100 + $order, 'timecreated' => 1, 'timemodified' => 1,
            ]);
            $DB->insert_record('user_enrolments', (object)($row + [
                'enrolid' => $instanceid, 'userid' => $student->id, 'timemodified' => 1,
            ]));
        }
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $user = $DB->get_record('user', ['id' => $student->id]);

        // The enrolment without a start time was created first, and the last enrolment to end is suspended.
        $expected = [element::DATE_ENROLMENT_START => 1500000000, element::DATE_ENROLMENT_END => 1800000000];
        foreach ($expected as $dateitem => $time) {
            $DB->set_field(
                'customcert_elements',
                'data',
                json_encode(['dateitem' => $dateitem, 'dateformat' => 'strftimedate']),
                ['id' => $elementid]
            );
            $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
            $this->assertSame(
                element_helper::get_date_format_string($time, 'strftimedate'),
                $this->capture_pdf_content($el, false, $user),
                "Date item $dateitem"
            );
        }
    }

    /**
     * Each date source shows its own date, in the selected format.
     */
    public function test_render_shows_the_date_of_each_source(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');

        $course = $this->getDataGenerator()->create_course([
            'enablecompletion' => 1, 'startdate' => 1500000000, 'enddate' => 1600000000,
        ]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, null, 'manual', 1510000000, 1590000000);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $assignitem = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $course->id,
        ]);
        $manual = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $course->id])->id]);
        $this->grade_user(grade_item::fetch_course_item($course->id), (int)$student->id, 1520000000, true);
        $this->grade_user($assignitem, (int)$student->id, 1530000000);
        $this->grade_user($manual, (int)$student->id, 1540000000);
        $DB->insert_record('course_completions', (object)[
            'userid' => $student->id, 'course' => $course->id, 'timeenrolled' => 0, 'timestarted' => 0,
            'timecompleted' => 1550000000,
        ]);

        [$elementid, $customcertid] = $this->create_customcert_setup(element::DATE_ISSUE, $course);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $DB->set_field('customcert_issues', 'timecreated', 1560000000, ['customcertid' => $customcertid]);
        $user = $DB->get_record('user', ['id' => $student->id]);
        grade_item::fetch_course_item($course->id)->force_regrading();

        $expected = [
            element::DATE_ISSUE => 1560000000,
            element::DATE_COMPLETION => 1550000000,
            element::DATE_ENROLMENT_START => 1510000000,
            element::DATE_ENROLMENT_END => 1590000000,
            element::DATE_COURSE_START => 1500000000,
            element::DATE_COURSE_END => 1600000000,
            element::DATE_COURSE_GRADE => 1520000000,
            (string)$assign->cmid => 1530000000,
            'gradeitem:' . $manual->id => 1540000000,
        ];
        $format = 'strftimedatetimeshort';
        foreach ($expected as $dateitem => $time) {
            $DB->set_field(
                'customcert_elements',
                'data',
                json_encode(['dateitem' => (string)$dateitem, 'dateformat' => $format]),
                ['id' => $elementid]
            );
            $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
            $this->assertSame(
                element_helper::get_date_format_string($time, $format),
                $this->capture_pdf_content($el, false, $user),
                "Date item $dateitem"
            );
        }
    }

    /**
     * The current date is the time of rendering, and a preview shows the current time whatever the date item is.
     */
    public function test_render_current_date_and_preview(): void {
        global $DB;

        $this->resetAfterTest();

        [$elementid, $customcertid, $courseid] = $this->create_customcert_setup(element::DATE_CURRENT_DATE);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $user = $DB->get_record('user', ['id' => $student->id]);
        $format = 'strftimedate';

        $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
        $this->assertSame(
            element_helper::get_date_format_string(time(), $format),
            $this->capture_pdf_content($el, false, $user)
        );

        $DB->set_field(
            'customcert_elements',
            'data',
            json_encode(['dateitem' => element::DATE_COURSE_END, 'dateformat' => $format]),
            ['id' => $elementid]
        );
        $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
        $this->assertSame('', $this->capture_pdf_content($el, false, $user));
        $this->assertSame(
            element_helper::get_date_format_string(time(), $format),
            $this->capture_pdf_content($el, true, $user)
        );
    }

    /**
     * A grade date is regraded first if the course needs it when the PDF is generated, but not in a preview or for
     * other dates.
     */
    public function test_render_regrades_the_course_for_a_grade(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $item = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $course->id,
        ]);
        $this->grade_user($item, (int)$student->id, 1700000000);
        [$elementid, $customcertid] = $this->create_customcert_setup((string)$assign->cmid, $course);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $user = $DB->get_record('user', ['id' => $student->id]);
        $courseitem = grade_item::fetch_course_item($course->id);

        $render = function (string $dateitem, bool $preview) use ($DB, $elementid, $user): string {
            $DB->set_field(
                'customcert_elements',
                'data',
                json_encode(['dateitem' => $dateitem, 'dateformat' => 'strftimedate']),
                ['id' => $elementid]
            );
            $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
            return $this->capture_pdf_content($el, $preview, $user);
        };

        $unrefreshed = [[(string)$assign->cmid, true], [element::DATE_ISSUE, false]];
        foreach ($unrefreshed as [$dateitem, $preview]) {
            $courseitem->force_regrading();
            $render($dateitem, $preview);
            $this->assertNotEmpty(grade_needs_regrade_final_grades($course->id), $dateitem . ($preview ? ' preview' : ''));
        }

        foreach ([(string)$assign->cmid, element::DATE_COURSE_GRADE] as $dateitem) {
            $courseitem->force_regrading();
            $render($dateitem, false);
            $this->assertEmpty(grade_needs_regrade_final_grades($course->id), $dateitem);
        }
    }

    /**
     * Nothing is shown when the source has no date for the user.
     */
    public function test_render_shows_nothing_without_a_date(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['enddate' => 0]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $manual = $this->getDataGenerator()->create_grade_item(['courseid' => $course->id]);

        [$elementid, $customcertid] = $this->create_customcert_setup(element::DATE_ISSUE, $course);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $user = $DB->get_record('user', ['id' => $student->id]);

        $dateitems = [
            element::DATE_COMPLETION, element::DATE_ENROLMENT_END, element::DATE_COURSE_END, element::DATE_COURSE_GRADE,
            (string)$assign->cmid, 'gradeitem:' . $manual->id, 'gradeitem:999999', '999999',
        ];
        foreach ($dateitems as $dateitem) {
            $DB->set_field(
                'customcert_elements',
                'data',
                json_encode(['dateitem' => $dateitem, 'dateformat' => 'strftimedate']),
                ['id' => $elementid]
            );
            $el = new element($DB->get_record('customcert_elements', ['id' => $elementid]));
            $this->assertSame('', $this->capture_pdf_content($el, false, $user), "Date item $dateitem");
        }
    }
}

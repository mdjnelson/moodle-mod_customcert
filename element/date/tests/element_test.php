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
use MoodleQuickForm;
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
     * Test a saved course module id that is now only offered as a grade item stays selectable, and a new element
     * is not given an unavailable option.
     */
    public function test_form_keeps_saved_date_item_that_is_no_longer_offered(): void {
        global $CFG, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();

        require_once($CFG->dirroot . '/mod/customcert/includes/colourpicker.php');
        MoodleQuickForm::registerElementType(
            'customcert_colourpicker',
            $CFG->dirroot . '/mod/customcert/includes/colourpicker.php',
            'MoodleQuickForm_customcert_colourpicker'
        );

        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id, 'grade_forum' => 100]);
        $forumgradeitem = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'forum', 'iteminstance' => $forum->id, 'itemnumber' => 1,
        ]);
        $this->assertNotEmpty($forumgradeitem);
        $PAGE->set_course($course);
        $unavailable = get_string('dateitemunavailable', 'customcertelement_date');

        $build = function (stdClass $record): MoodleQuickForm {
            $mform = new MoodleQuickForm('datetest', 'post', '');
            $el = new element($record);
            $el->build_form($mform);
            $el->prepare_form($mform);
            return $mform;
        };
        $options = function (MoodleQuickForm $mform): array {
            $options = [];
            foreach ($mform->getElement('dateitem')->_options as $option) {
                $options[(string)$option['attr']['value']] = $option['text'];
            }
            return $options;
        };

        $saved = (string)$forum->cmid;
        $mform = $build($this->make_record(['data' => json_encode(['dateitem' => $saved, 'dateformat' => 'strftimedate'])]));
        $this->assertSame([$saved], $mform->getElement('dateitem')->getValue());
        $this->assertSame($unavailable, $options($mform)[$saved]);
        $this->assertArrayHasKey('gradeitem:' . $forumgradeitem->id, $options($mform));

        // A saved value that is offered, and a new element, get no unavailable option.
        $mform = $build($this->make_record(['data' => json_encode(['dateitem' => '-1', 'dateformat' => 'strftimedate'])]));
        $this->assertNotContains($unavailable, $options($mform));
        $mform = $build($this->make_record(['data' => null]));
        $this->assertNotContains($unavailable, $options($mform));
    }

    /**
     * Test activities with several grade items get distinct options and a saved course module id keeps the first item.
     */
    public function test_activity_with_several_grade_items(): void {
        global $CFG, $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();

        require_once($CFG->dirroot . '/mod/customcert/includes/colourpicker.php');
        MoodleQuickForm::registerElementType(
            'customcert_colourpicker',
            $CFG->dirroot . '/mod/customcert/includes/colourpicker.php',
            'MoodleQuickForm_customcert_colourpicker'
        );

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $workshop = $this->getDataGenerator()->create_module('workshop', ['course' => $course->id]);
        $submission = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'workshop', 'iteminstance' => $workshop->id, 'itemnumber' => 0,
        ]);
        $assessment = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'workshop', 'iteminstance' => $workshop->id, 'itemnumber' => 1,
        ]);
        $this->assertNotEmpty($submission);
        $this->assertNotEmpty($assessment);

        $dates = [
            (int)$submission->id => strtotime('2025-03-10 09:00:00 UTC'),
            (int)$assessment->id => strtotime('2025-04-20 09:00:00 UTC'),
        ];
        foreach ($dates as $itemid => $time) {
            $grade = new grade_grade();
            $grade->itemid = $itemid;
            $grade->userid = $student->id;
            $grade->rawgrade = 75;
            $grade->finalgrade = 75;
            $grade->rawgrademax = 100;
            $grade->rawgrademin = 0;
            $grade->timecreated = $time;
            $grade->timemodified = $time;
            $grade->insert();
        }

        // The course module id identifies the first grade item, so the second has its own option.
        $PAGE->set_course($course);
        $mform = new MoodleQuickForm('datetest', 'post', '');
        (new element($this->make_record()))->build_form($mform);
        $options = [];
        foreach ($mform->getElement('dateitem')->_options as $option) {
            $options[(string)$option['attr']['value']] = $option['text'];
        }
        $this->assertArrayHasKey((string)$workshop->cmid, $options);
        $this->assertArrayHasKey('gradeitem:' . $assessment->id, $options);
        $this->assertStringContainsString($submission->get_name(), $options[(string)$workshop->cmid]);
        $this->assertStringContainsString($assessment->get_name(), $options['gradeitem:' . $assessment->id]);
        $this->assertNotSame($options[(string)$workshop->cmid], $options['gradeitem:' . $assessment->id]);

        // A previously saved course module id still renders the first grade item's date.
        [$elementid, $customcertid] = $this->create_customcert_setup((string)$workshop->cmid, $course);
        certificate_issue_service::create()->issue_certificate($customcertid, (int)$student->id);
        $user = $DB->get_record('user', ['id' => $student->id]);
        $expected = [
            (string)$workshop->cmid => $dates[(int)$submission->id],
            'gradeitem:' . $assessment->id => $dates[(int)$assessment->id],
        ];
        foreach ($expected as $dateitem => $time) {
            $dateitem = (string)$dateitem;
            $DB->set_field(
                'customcert_elements',
                'data',
                json_encode(['dateitem' => $dateitem, 'dateformat' => 'strftimedate']),
                ['id' => $elementid]
            );
            $content = null;
            $pdf = $this->getMockBuilder(pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
            $pdf->method('writeHTMLCell')->willReturnCallback(function (...$args) use (&$content) {
                $content = $args[4];
                return 0;
            });
            $pdf->AddPage();
            (new element($DB->get_record('customcert_elements', ['id' => $elementid])))->render($pdf, false, $user);

            $this->assertSame(element_helper::get_date_format_string($time, 'strftimedate'), $content, $dateitem);
        }
    }
}

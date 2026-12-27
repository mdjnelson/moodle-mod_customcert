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
 * This file contains the customcert element date's core interaction API.
 *
 * @package    customcertelement_date
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_date;

use mod_customcert\element as base_element;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\preparable_form_interface;
use mod_customcert\element_helper;
use mod_customcert\service\certificate_repository;
use MoodleQuickForm;
use pdf;
use restore_customcert_activity_task;
use stdClass;
use mod_customcert\service\element_renderer;
use mod_customcert\element\restorable_element_interface;
use mod_customcert\element\renderable_element_interface;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/lib/grade/constants.php');

/**
 * The customcert element date's core interaction API.
 *
 * @package    customcertelement_date
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends base_element implements
    persistable_element_interface,
    preparable_form_interface,
    renderable_element_interface,
    restorable_element_interface
{
    /** @var string Course grade date identifier. */
    public const string DATE_COURSE_GRADE = '0';

    /** @var string Issue date identifier. */
    public const string DATE_ISSUE = '-1';

    /** @var string Completion date identifier. */
    public const string DATE_COMPLETION = '-2';

    /** @var string Course start date identifier. */
    public const string DATE_COURSE_START = '-3';

    /** @var string Course end date identifier. */
    public const string DATE_COURSE_END = '-4';

    /** @var string Current date identifier. */
    public const string DATE_CURRENT_DATE = '-5';

    /** @var string Enrolment start date identifier. */
    public const string DATE_ENROLMENT_START = '-6';

    /** @var string Enrolment end date identifier. */
    public const string DATE_ENROLMENT_END = '-7';

    #[\Override]
    public function build_form(MoodleQuickForm $mform): void {
        global $CFG, $COURSE;

        $dateoptions = [];
        $dateoptions[self::DATE_ISSUE] = get_string('issueddate', 'customcertelement_date');
        $dateoptions[self::DATE_CURRENT_DATE] = get_string('currentdate', 'customcertelement_date');
        $completionenabled = $CFG->enablecompletion && ($COURSE->id == SITEID || $COURSE->enablecompletion);
        if ($completionenabled) {
            $dateoptions[self::DATE_COMPLETION] = get_string('completiondate', 'customcertelement_date');
        }
        $dateoptions[self::DATE_ENROLMENT_START] = get_string('enrolmentstartdate', 'customcertelement_date');
        $dateoptions[self::DATE_ENROLMENT_END] = get_string('enrolmentenddate', 'customcertelement_date');
        $dateoptions[self::DATE_COURSE_START] = get_string('coursestartdate', 'customcertelement_date');
        $dateoptions[self::DATE_COURSE_END] = get_string('courseenddate', 'customcertelement_date');
        $dateoptions[self::DATE_COURSE_GRADE] = get_string('coursegradedate', 'customcertelement_date');
        $dateoptions = $dateoptions + element_helper::get_grade_items($COURSE, true);

        // Keep a saved date item that is no longer offered, such as an activity now listed by grade item, so
        // saving does not silently switch it to the issued date.
        $saved = (string)($this->get_payload()['dateitem'] ?? '');
        if ($saved !== '' && !isset($dateoptions[$saved])) {
            $dateoptions[$saved] = get_string('dateitemunavailable', 'customcertelement_date');
        }

        $mform->addElement('select', 'dateitem', get_string('dateitem', 'customcertelement_date'), $dateoptions);
        $mform->addHelpButton('dateitem', 'dateitem', 'customcertelement_date');

        $mform->addElement(
            'select',
            'dateformat',
            get_string('dateformat', 'customcertelement_date'),
            element_helper::get_date_formats()
        );
        $mform->addHelpButton('dateformat', 'dateformat', 'customcertelement_date');

        element_helper::render_common_form_elements($mform, $this->showposxy);
    }

    #[\Override]
    public function normalise_data(stdClass $formdata): array {
        return [
            'dateitem' => $formdata->dateitem ?? '',
            'dateformat' => $formdata->dateformat ?? '',
            'font' => (string)($formdata->font ?? ''),
            'fontsize' => (int)($formdata->fontsize ?? 0),
            'colour' => (string)($formdata->colour ?? ''),
            'width' => (int)($formdata->width ?? 0),
        ];
    }


    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user, ?element_renderer $renderer = null): void {
        if (empty($this->get_data())) {
            return;
        }

        $courseid = element_helper::get_courseid($this->id);

        $dateinfo = json_decode($this->get_data());
        $dateitem = $dateinfo->dateitem;
        $dateformat = $dateinfo->dateformat;

        if ($preview) {
            $date = time();
        } else {
            $customcert = (new certificate_repository())->get_by_page_id_or_fail($this->get_pageid());
            $issue = element_helper::get_issue_for_rendering((int)$customcert->id, (int)$user->id);
            $date = self::get_date_for_item(
                (string)$dateitem,
                $courseid,
                (int)$user->id,
                (int)($issue->timecreated ?? 0)
            );
        }

        if (!empty($date)) {
            $content = element_helper::get_date_format_string((int)$date, (string)$dateformat);
            if ($renderer) {
                $renderer->render_content($this, $content);
            } else {
                element_helper::render_content($pdf, $this, $content);
            }
        }
    }

    /**
     * Returns the timestamp a date item resolves to for a user in a course.
     *
     * Shared by the Date element and the Expiry element's start date options.
     *
     * @param string $dateitem A DATE_* constant, a course module id or 'gradeitem:<id>'.
     * @param int $courseid The course.
     * @param int $userid The user the certificate was issued to.
     * @param int $issuetime When the certificate was issued, used by DATE_ISSUE.
     * @param bool $readonly True to only read stored data: grades are never recalculated or created.
     * @return int Unix timestamp, or 0 if the date is not available.
     */
    public static function get_date_for_item(
        string $dateitem,
        int $courseid,
        int $userid,
        int $issuetime,
        bool $readonly = false
    ): int {
        global $DB;

        $date = 0;
        if ($dateitem == self::DATE_ISSUE) {
            $date = $issuetime;
        } else if ($dateitem == self::DATE_CURRENT_DATE) {
            $date = time();
        } else if ($dateitem == self::DATE_COMPLETION) {
            $sql = "SELECT MAX(c.timecompleted) as timecompleted
                      FROM {course_completions} c
                     WHERE c.userid = :userid
                       AND c.course = :courseid";
            if ($timecompleted = $DB->get_record_sql($sql, ['userid' => $userid, 'courseid' => $courseid])) {
                $date = $timecompleted->timecompleted;
            }
        } else if ($dateitem == self::DATE_ENROLMENT_START) {
            $sql = "SELECT ue.timestart, ue.timecreated FROM {enrol} e JOIN {user_enrolments} ue ON ue.enrolid = e.id
                     WHERE e.courseid = :courseid
                       AND ue.userid = :userid";
            // With several enrolments, use the earliest start.
            $sql .= " ORDER BY CASE WHEN ue.timestart <> 0 THEN ue.timestart ELSE ue.timecreated END, ue.id";
            if ($timestart = $DB->get_record_sql($sql, ['userid' => $userid, 'courseid' => $courseid], IGNORE_MULTIPLE)) {
                $date = !empty($timestart->timestart) ? $timestart->timestart : $timestart->timecreated;
            }
        } else if ($dateitem == self::DATE_ENROLMENT_END) {
            $sql = "SELECT ue.timeend FROM {enrol} e JOIN {user_enrolments} ue ON ue.enrolid = e.id
                     WHERE e.courseid = :courseid
                       AND ue.userid = :userid";
            if ($timeend = $DB->get_record_sql($sql, ['userid' => $userid, 'courseid' => $courseid])) {
                $date = $timeend->timeend;
            }
        } else if ($dateitem == self::DATE_COURSE_START) {
            $date = $DB->get_field('course', 'startdate', ['id' => $courseid]);
        } else if ($dateitem == self::DATE_COURSE_END) {
            $date = $DB->get_field('course', 'enddate', ['id' => $courseid]);
        } else {
            if ($dateitem == self::DATE_COURSE_GRADE && $readonly) {
                // Unlike get_course_grade_info(), this does not create a missing course grade item.
                $gradeitemid = $DB->get_field('grade_items', 'id', ['courseid' => $courseid, 'itemtype' => 'course']);
                $grade = $gradeitemid
                    ? element_helper::get_grade_item_info((int)$gradeitemid, GRADE_DISPLAY_TYPE_DEFAULT, $userid, $courseid)
                    : false;
            } else if ($dateitem == self::DATE_COURSE_GRADE) {
                $grade = element_helper::get_course_grade_info($courseid, GRADE_DISPLAY_TYPE_DEFAULT, $userid);
            } else if (strpos($dateitem, 'gradeitem:') === 0) {
                $grade = element_helper::get_grade_item_info(
                    (int)substr($dateitem, 10),
                    GRADE_DISPLAY_TYPE_DEFAULT,
                    $userid,
                    $courseid
                );
            } else if ($readonly) {
                // Unlike get_mod_grade_info(), this never triggers a gradebook regrade.
                $sql = "SELECT gi.id
                          FROM {grade_items} gi
                          JOIN {modules} m ON m.name = gi.itemmodule
                          JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = gi.iteminstance
                         WHERE cm.id = :cmid AND cm.course = :courseid AND gi.courseid = cm.course
                               AND gi.itemtype = 'mod' AND gi.itemnumber = 0";
                $gradeitemid = $DB->get_field_sql($sql, ['cmid' => (int)$dateitem, 'courseid' => $courseid]);
                $grade = $gradeitemid
                    ? element_helper::get_grade_item_info((int)$gradeitemid, GRADE_DISPLAY_TYPE_DEFAULT, $userid, $courseid)
                    : false;
            } else {
                $grade = element_helper::get_mod_grade_info((int)$dateitem, GRADE_DISPLAY_TYPE_DEFAULT, $userid, $courseid);
            }

            if ($grade) {
                $date = $grade->get_dategraded();
            }
        }

        return (int)$date;
    }

    #[\Override]
    public function render_html(?element_renderer $renderer = null): string {
        if (empty($this->get_data())) {
            return '';
        }

        $payload = $this->get_payload();
        $dateformat = $payload['dateformat'] ?? '';

        $content = element_helper::get_date_format_string(time(), (string)$dateformat);
        if ($renderer) {
            return (string) $renderer->render_content($this, $content);
        }

        return element_helper::render_html_content($this, $content);
    }

    #[\Override]
    public function prepare_form(MoodleQuickForm $mform): void {
        if (!empty($this->get_data())) {
            $payload = $this->get_payload();

            if (isset($payload['dateitem'])) {
                $mform->getElement('dateitem')->setValue($payload['dateitem']);
            }

            if (isset($payload['dateformat'])) {
                $mform->getElement('dateformat')->setValue($payload['dateformat']);
            }
        }
    }

    /**
     * Remaps the stored date item to the restored course module or grade item.
     *
     * A 'gradeitem:<id>' value is mapped as a grade item and any other value as a course module id.
     * Values with no mapping, such as the negative date constants, are left unchanged.
     *
     * @param restore_customcert_activity_task $restore
     */
    #[\Override]
    public function after_restore_from_backup(restore_customcert_activity_task $restore): void {
        global $DB;

        $data = $this->get_payload();
        if (empty($data) || empty($data['dateitem'])) {
            return;
        }

        $isgradeitem = false;
        $oldid = $data['dateitem'];
        if (str_starts_with($data['dateitem'], 'gradeitem:')) {
            $isgradeitem = true;
            $oldid = str_replace('gradeitem:', '', $data['dateitem']);
        }

        $itemname = $isgradeitem ? 'grade_item' : 'course_module';
        // Use the restore task mapping API instead of restore_dbops to allow unit testing without temp tables.
        $newid = $restore->get_mappingid($itemname, (int)$oldid);
        if ($newid) {
            $data['dateitem'] = ($isgradeitem ? 'gradeitem:' : '') . $newid;
            $DB->set_field('customcert_elements', 'data', json_encode($data), ['id' => $this->get_id()]);
        }
    }

    /**
     * Helper function to return all the date formats.
     *
     * @return array the list of date formats
     */
    public static function get_date_formats() {
        debugging("The method customcertelement_date::get_date_formats is deprecated, " .
            "please use element_helper::get_date_formats() instead", DEBUG_DEVELOPER);
        return element_helper::get_date_formats();
    }
}

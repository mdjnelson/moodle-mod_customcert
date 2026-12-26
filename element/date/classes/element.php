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
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\stylable_payload;
use mod_customcert\element_helper;
use mod_customcert\service\certificate_repository;
use mod_customcert\service\date_source_resolver;
use MoodleQuickForm;
use pdf;
use restore_customcert_activity_task;
use stdClass;
use mod_customcert\element\restorable_element_interface;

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
    public const string DATE_COURSE_GRADE = date_source_resolver::COURSE_GRADE;

    /** @var string Issue date identifier. */
    public const string DATE_ISSUE = date_source_resolver::ISSUE;

    /** @var string Completion date identifier. */
    public const string DATE_COMPLETION = date_source_resolver::COMPLETION;

    /** @var string Course start date identifier. */
    public const string DATE_COURSE_START = date_source_resolver::COURSE_START;

    /** @var string Course end date identifier. */
    public const string DATE_COURSE_END = date_source_resolver::COURSE_END;

    /** @var string Current date identifier. */
    public const string DATE_CURRENT_DATE = date_source_resolver::CURRENT_DATE;

    /** @var string Enrolment start date identifier. */
    public const string DATE_ENROLMENT_START = date_source_resolver::ENROLMENT_START;

    /** @var string Enrolment end date identifier. */
    public const string DATE_ENROLMENT_END = date_source_resolver::ENROLMENT_END;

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
        $dateoptions = $dateoptions + element_helper::get_grade_items($COURSE);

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
        return array_merge(
            [
                'dateitem' => (string)($formdata->dateitem ?? ''),
                'dateformat' => (string)($formdata->dateformat ?? ''),
            ],
            stylable_payload::from_form($formdata)->to_array(),
        );
    }

    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user): void {
        if (empty($this->get_data())) {
            return;
        }

        $dateinfo = json_decode($this->get_data());
        $dateformat = $dateinfo->dateformat;

        // If we are previewing this certificate then just show a demonstration date.
        if ($preview) {
            $date = time();
        } else {
            $customcert = (new certificate_repository())->get_by_page_id_or_fail($this->get_pageid());
            $issue = element_helper::get_issue_for_rendering((int)$customcert->id, (int)$user->id);
            $courseid = element_helper::get_courseid($this->id);
            // Grades are brought up to date before they are read, as the Expiry element does, so that the two show the
            // same date whichever is rendered first.
            date_source_resolver::refresh_grades((string)$dateinfo->dateitem, $courseid);
            $date = date_source_resolver::resolve((string)$dateinfo->dateitem, $courseid, (int)$user->id, $issue);
        }

        if (!empty($date)) {
            $content = element_helper::get_date_format_string((int)$date, (string)$dateformat);
            element_helper::render_content($pdf, $this, $content);
        }
    }

    #[\Override]
    public function render_html(): string {
        if (empty($this->get_data())) {
            return '';
        }

        $payload = $this->get_payload();
        $dateformat = $payload['dateformat'] ?? '';

        $content = element_helper::get_date_format_string(time(), (string)$dateformat);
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

        $newitem = date_source_resolver::map_restored_source((string)$data['dateitem'], $restore);
        if ($newitem !== null && $newitem !== (string)$data['dateitem']) {
            $data['dateitem'] = $newitem;
            $DB->set_field('customcert_elements', 'data', json_encode($data), ['id' => $this->get_id()]);
        }
    }
}

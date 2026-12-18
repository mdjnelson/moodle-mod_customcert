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

namespace mod_customcert;

use advanced_testcase;
use context_module;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use moodle_url;
use stdClass;

/**
 * Tests for the recipients report table.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\report_table::class)]
final class report_table_test extends advanced_testcase {
    /**
     * Sorting by the expiry column must not break the recipients query.
     *
     * The expiry date is calculated per user in PHP, so it is not a database column and cannot be sorted on.
     */
    public function test_sorting_by_expiry_column_is_ignored(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id, false, MUST_EXIST);

        $template = $DB->get_record('customcert_templates', ['contextid' => context_module::instance($cm->id)->id]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$template->id));
        $pageid = template_service::create()->add_page($template);

        $element = new stdClass();
        $element->name = 'Expiry';
        $element->element = 'expiry';
        $element->pageid = $pageid;
        $element->data = json_encode(['dateitem' => '-8', 'dateformat' => 'strftimedate', 'startfrom' => '-1']);
        $element->sequence = 1;
        $element->timecreated = time();
        $DB->insert_record('customcert_elements', $element);

        foreach (['alpha', 'bravo'] as $firstname) {
            $student = $this->getDataGenerator()->create_user(['firstname' => $firstname]);
            $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
            $DB->insert_record('customcert_issues', (object) [
                'userid' => $student->id,
                'customcertid' => $customcert->id,
                'code' => 'CODE' . $firstname,
                'emailed' => 0,
                'timecreated' => time(),
            ]);
        }

        $_GET['tsort'] = 'timeexpires';

        $table = new report_table($customcert->id, $cm);
        $table->define_baseurl(new moodle_url('/mod/customcert/view.php', ['id' => $cm->id]));
        $table->setup();
        $table->query_db(10, false);

        $this->assertCount(2, $table->rawdata);
    }

    /**
     * The search filters both the rows and the total, including when exporting.
     */
    public function test_search_filters_rows_and_total(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id, false, MUST_EXIST);

        foreach (['Alpha', 'Alphabet', 'Bravo'] as $firstname) {
            $student = $this->getDataGenerator()->create_user(['firstname' => $firstname]);
            $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
            $DB->insert_record('customcert_issues', (object) [
                'userid' => $student->id,
                'customcertid' => $customcert->id,
                'code' => 'CODE' . $firstname,
                'emailed' => 0,
                'timecreated' => time(),
            ]);
        }

        $url = new moodle_url('/mod/customcert/view.php', ['id' => $cm->id, 'search' => 'alpha']);

        // Page size of one: the total must reflect the filter, and the page must hold a matching row.
        $table = new report_table($customcert->id, $cm, null, ' alpha ');
        $table->define_baseurl($url);
        $table->setup();
        $table->query_db(1, false);
        $this->assertSame(2, $table->totalrows);
        $this->assertCount(1, $table->rawdata);

        // The export uses the same filter.
        ob_start();
        $export = new report_table($customcert->id, $cm, 'csv', 'alpha');
        $export->define_baseurl($url);
        $export->setup();
        $export->query_db(10, false);
        ob_end_clean();
        $this->assertSame(2, $export->totalrows);
        $this->assertCount(2, $export->rawdata);

        // Without a search, nothing is filtered.
        $unfiltered = new report_table($customcert->id, $cm);
        $unfiltered->define_baseurl(new moodle_url('/mod/customcert/view.php', ['id' => $cm->id]));
        $unfiltered->setup();
        $unfiltered->query_db(10, false);
        $this->assertSame(3, $unfiltered->totalrows);
    }

    /**
     * Duplicate issues are each listed exactly once across the pages of the report, in a stable order.
     */
    public function test_duplicate_issues_across_pages(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id, false, MUST_EXIST);

        $users = [];
        foreach (['Alpha', 'Bravo', 'Charlie'] as $firstname) {
            $users[$firstname] = $this->getDataGenerator()->create_user(['firstname' => $firstname, 'lastname' => 'User']);
            $this->getDataGenerator()->enrol_user($users[$firstname]->id, $course->id, 'student');
        }

        // Created out of name order, so the listing is not simply in creation order. All share a creation time.
        $issueids = [];
        foreach (['Bravo', 'Alpha', 'Charlie', 'Alpha', 'Bravo'] as $index => $firstname) {
            $issueids[$firstname][] = (int)$DB->insert_record('customcert_issues', (object) [
                'userid' => $users[$firstname]->id,
                'customcertid' => $customcert->id,
                'code' => 'CODE' . $index,
                'emailed' => 0,
                'timecreated' => 1579089600,
            ]);
        }
        // Sorted by name, then by issue.
        $expected = array_merge($issueids['Alpha'], $issueids['Bravo'], $issueids['Charlie']);

        $url = new moodle_url('/mod/customcert/view.php', ['id' => $cm->id]);
        foreach ([1, 2, 3] as $pagesize) {
            $listed = [];
            for ($page = 1; $page <= (int)ceil(count($expected) / $pagesize); $page++) {
                $table = new report_table($customcert->id, $cm);
                $table->define_baseurl($url);
                $table->setup();
                $table->set_page_number($page);
                $table->query_db($pagesize, false);

                $this->assertSame(count($expected), $table->totalrows);
                foreach ($table->rawdata as $issueid => $row) {
                    $this->assertSame($issueid, (int)$row->issueid);
                    $this->assertContains($issueid, $issueids[$row->firstname]);
                    $listed[] = $issueid;
                }
            }

            $this->assertSame($expected, $listed, "Page size $pagesize");
        }
    }
}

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
 * File contains the unit tests for the email certificate task.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2017 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert;

use completion_info;
use core\cron;
use context_course;
use context_module;
use stdClass;
use advanced_testcase;
use mod_customcert\service\certificate_email_service;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\certificate_issuer_service;
use mod_customcert\service\certificate_repository;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use mod_customcert\task\email_certificate_task;
use mod_customcert\task\issue_certificates_task;

/**
 * Unit tests for the email certificate task.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2017 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\service\certificate_issuer_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\service\certificate_email_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\task\issue_certificates_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\task\email_certificate_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\completion\custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\issue_repository::class, 'list_emailed_users')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\certificate_issue_service::class, 'issue_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\certificate_repository::class, 'list_for_issuance_run')]
final class email_certificate_task_test extends advanced_testcase {
    #[\Override]
    public function setUp(): void {
        $this->resetAfterTest();

        parent::setUp();
    }

    /**
     * Tests the issuer service end-to-end for a single student.
     */
    public function test_certificate_issuer_service_processes_run(): void {
        global $CFG, $DB;

        set_config('useadhoc', 0, 'customcert');

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student and enrol them.
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Build a minimal template with one element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        // Run the issuer service directly.
        $sink = $this->redirectEmails();
        $issuer = certificate_issuer_service::create();
        $issuer->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm the issue was created and emailed.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(1, $issues);
        $issue = reset($issues);
        $this->assertEquals(1, (int)$issue->emailed);
        $this->assertEquals($student->id, (int)$issue->userid);

        // Confirm one email to the student.
        $this->assertCount(1, $emails);
        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from);
        $this->assertEquals($student->email, $emails[0]->to);
    }

    /**
     * Ensure reusable issuer APIs expose candidates and issue creation without duplication.
     */
    public function test_certificate_issuer_helpers_list_candidates_and_issue_if_needed(): void {
        global $DB;

        // Create a course and enrol two students.
        $course = $this->getDataGenerator()->create_course();
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id);
        $this->getDataGenerator()->enrol_user($student2->id, $course->id);

        // Create a custom certificate with emailing enabled.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Make the template valid.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $issuer = certificate_issuer_service::create();

        // Pre-issue to one student and mark them as fully handled: since emailstudents is
        // enabled here, that means both emailed and studentemailed.
        $issuedid = $this->issue_certificate((int)$customcert->id, (int)$student1->id);
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $issuedid]);
        $DB->set_field('customcert_issues', 'studentemailed', 1, ['id' => $issuedid]);

        $candidates = $issuer->list_email_candidates((int)$customcert->id);
        $this->assertArrayHasKey($student2->id, $candidates);
        $this->assertArrayNotHasKey($student1->id, $candidates);

        // Existing issue returns same id and emailed flag.
        $existing = $issuer->issue_if_needed((int)$customcert->id, (int)$student1->id);
        $this->assertNotNull($existing);
        $this->assertEquals($issuedid, $existing->id);
        $this->assertEquals(1, $existing->emailed);

        // New issue is created for the other student.
        $newissue = $issuer->issue_if_needed((int)$customcert->id, (int)$student2->id);
        $this->assertNotNull($newissue);
        $this->assertNotEquals($issuedid, $newissue->id);
        $this->assertEquals(0, $newissue->emailed);

        // Subsequent calls keep returning the same issue id.
        $repeat = $issuer->issue_if_needed((int)$customcert->id, (int)$student2->id);
        $this->assertEquals($newissue->id, $repeat->id);
    }

    /**
     * list_email_candidates should ignore certificates without elements.
     */
    public function test_list_email_candidates_requires_elements(): void {
        // Create a course and enrol a student.
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate with emailing enabled but no elements/pages added.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        $this->assertArrayNotHasKey($student->id, $candidates);
        $this->assertEmpty($candidates);
    }

    /**
     * list_email_candidates should enforce required time before listing users.
     */
    public function test_list_email_candidates_respects_required_time(): void {
        global $DB;

        // Create a course and enrol a student.
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate requiring 5 minutes in the course and enable emailing.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'requiredtime' => 5,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();

        // With no course time logged, the student should not be listed.
        $candidates = $issuer->list_email_candidates((int)$customcert->id);
        $this->assertArrayNotHasKey($student->id, $candidates);

        // If required time is removed, the user becomes eligible.
        $DB->set_field('customcert', 'requiredtime', 0, ['id' => $customcert->id]);
        $candidates = $issuer->list_email_candidates((int)$customcert->id);
        $this->assertArrayHasKey($student->id, $candidates);
    }

    /**
     * list_email_candidates must not require a user to have already met the completion conditions
     * configured on the certificate activity itself (e.g. View), since that would create a circular
     * dependency where the certificate can never be issued automatically (#1020).
     */
    public function test_list_email_candidates_ignores_own_view_completion_condition(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;

        // Create a course with completion enabled and enrol a student.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate that requires viewing the activity to complete it.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        // The student has not viewed the certificate yet, but should still be eligible.
        $this->assertArrayHasKey($student->id, $candidates);
    }

    /**
     * list_email_candidates must not require a user to have already met a "Mark as done" completion
     * condition configured on the certificate activity itself (#1020).
     */
    public function test_list_email_candidates_ignores_own_manual_completion_condition(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;

        // Create a course with completion enabled and enrol a student.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate that requires manual "Mark as done" completion.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        // The student has not marked the activity as done yet, but should still be eligible.
        $this->assertArrayHasKey($student->id, $candidates);
    }

    /**
     * list_email_candidates should not include suspended users.
     */
    public function test_list_email_candidates_skips_suspended_users(): void {
        global $DB;

        // Create a course and enrol two students.
        $course = $this->getDataGenerator()->create_course();
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id);
        $this->getDataGenerator()->enrol_user($student2->id, $course->id);

        // Suspend student2.
        $DB->set_field('user', 'suspended', '1', ['id' => $student2->id]);

        // Create a certificate with emailing enabled.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        // Active student should be a candidate; suspended student should not.
        $this->assertArrayHasKey($student1->id, $candidates);
        $this->assertArrayNotHasKey($student2->id, $candidates);
    }

    /**
     * list_email_candidates should skip hidden courses when configuration excludes them.
     */
    public function test_list_email_candidates_skips_hidden_course(): void {
        global $DB;

        set_config('includeinnotvisiblecourses', 0, 'customcert');

        // Create a hidden course and enrol a student.
        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate in that course.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        $this->assertEmpty($candidates);
    }

    /**
     * list_email_candidates should skip hidden activities even when the course is visible.
     */
    public function test_list_email_candidates_skips_hidden_activity(): void {
        global $DB;

        // Create a course and enrol a student.
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate and then hide the activity.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);
        set_coursemodule_visible($customcert->cmid, 0);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        $this->assertEmpty($candidates);
    }

    /**
     * list_email_candidates should skip hidden activities even when "Issue certificates automatically" is
     * enabled; that setting must never override the activity's hidden status (#1020).
     */
    public function test_list_email_candidates_skips_hidden_activity_with_issueautomatically_enabled(): void {
        global $DB;

        // Create a course and enrol a student.
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate with automatic issuance enabled, then hide the activity.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'issueautomatically' => 1,
        ]);
        set_coursemodule_visible($customcert->cmid, 0);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        $this->assertEmpty($candidates);
    }

    /**
     * Reproduces the scenario reported in #1020: a restrict access condition requiring a quiz pass,
     * combined with an unmet "View" completion condition configured on the certificate itself. The
     * student should be eligible once the restrict access condition is met, regardless of the
     * certificate's own unmet completion condition.
     */
    public function test_list_email_candidates_quiz_restriction_with_unmet_own_completion(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;

        // Create a course with completion enabled and enrol a student.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a quiz and mark it as complete for the student.
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $quizmodule = $DB->get_record('course_modules', ['id' => $quiz->cmid]);
        $quizmodule->completion = COMPLETION_TRACKING_AUTOMATIC;
        $quizmodule->completionview = 1;
        $DB->update_record('course_modules', $quizmodule);
        $completion = new completion_info($course);
        $completion->update_state($quizmodule, COMPLETION_COMPLETE, $student->id);

        // Create a certificate restricted to users who have passed the quiz, with its own "View"
        // completion condition unmet.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
            'availability' => json_encode([
                'op' => '&',
                'c' => [
                    [
                        'type' => 'completion',
                        'cm' => $quiz->cmid,
                        'e' => COMPLETION_COMPLETE,
                    ],
                ],
                'showc' => [false],
            ]),
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        // The student has passed the quiz but never viewed the certificate; it should still be issued.
        $this->assertArrayHasKey($student->id, $candidates);
    }

    /**
     * list_email_candidates should respect hidden category visibility when includeinnotvisiblecourses is disabled.
     */
    public function test_list_email_candidates_skips_hidden_category_when_excluded(): void {
        global $DB;

        set_config('includeinnotvisiblecourses', 0, 'customcert');

        // Create a hidden category and a course within it.
        $category = $this->getDataGenerator()->create_category(['visible' => 0]);
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);

        // Create and enrol a student.
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate in that course.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        $this->assertEmpty($candidates);
    }

    /**
     * list_email_candidates should include hidden courses when configuration allows them.
     */
    public function test_list_email_candidates_allows_hidden_course_when_configured(): void {
        global $DB;

        set_config('includeinnotvisiblecourses', 1, 'customcert');

        // Create a hidden course and enrol a student.
        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate in that course.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issuer = certificate_issuer_service::create();
        $candidates = $issuer->list_email_candidates((int)$customcert->id);

        $this->assertArrayHasKey($student->id, $candidates);
    }

    /**
     * process_email_issuance_run should process certificates in courses whose end date is in the past.
     */
    public function test_process_run_includes_course_with_past_end_date(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course([
            'startdate' => time() - (3 * YEARSECS),
            'enddate' => time() - (2 * YEARSECS),
        ]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->create_valid_email_certificate((int)$course->id);
        $this->assertEmpty($DB->get_records('customcert_issues'));

        $sink = $this->redirectEmails();
        certificate_issuer_service::create()->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertTrue($DB->record_exists('customcert_issues', ['customcertid' => $customcert->id, 'userid' => $student->id]));
        $this->assertCount(1, $emails);
        $this->assertEquals($student->email, $emails[0]->to);
    }

    /**
     * list_for_issuance_run should not exclude certificates based on course end date or issue history.
     */
    public function test_list_for_issuance_run_ignores_end_date_and_issue_history(): void {
        global $DB;

        $pastcourse = $this->getDataGenerator()->create_course([
            'startdate' => time() - (3 * YEARSECS),
            'enddate' => time() - (2 * YEARSECS),
        ]);
        $evergreencourse = $this->getDataGenerator()->create_course(['enddate' => 0]);
        $unissuedcourse = $this->getDataGenerator()->create_course(['enddate' => 0]);

        $pastcert = $this->create_valid_email_certificate((int)$pastcourse->id);
        $evergreencert = $this->create_valid_email_certificate((int)$evergreencourse->id);
        $unissuedcert = $this->create_valid_email_certificate((int)$unissuedcourse->id);

        // Several old issues on the evergreen certificate must not duplicate it in the list.
        foreach ([1, 2] as $i) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($user->id, $evergreencourse->id);
            $issueid = $this->issue_certificate((int)$evergreencert->id, (int)$user->id);
            $DB->set_field('customcert_issues', 'timecreated', time() - ($i + 1) * YEARSECS, ['id' => $issueid]);
        }

        $list = (new certificate_repository())->list_for_issuance_run(0, 0, false);

        $this->assertEqualsCanonicalizing(
            [(int)$pastcert->id, (int)$evergreencert->id, (int)$unissuedcert->id],
            array_map('intval', array_keys($list))
        );
    }

    /**
     * process_email_issuance_run should process certificates in courses without an end date whose issues are all old.
     */
    public function test_process_run_includes_evergreen_course_with_old_issues(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course(['enddate' => 0]);
        $oldstudent = $this->getDataGenerator()->create_user();
        $newstudent = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($oldstudent->id, $course->id);
        $this->getDataGenerator()->enrol_user($newstudent->id, $course->id);
        $customcert = $this->create_valid_email_certificate((int)$course->id);

        // An old issue that has already been emailed.
        $oldissueid = $this->issue_certificate((int)$customcert->id, (int)$oldstudent->id);
        $DB->update_record('customcert_issues', (object)[
            'id' => $oldissueid,
            'timecreated' => time() - (2 * YEARSECS),
            'emailed' => 1,
            'studentemailed' => 1,
        ]);

        $sink = $this->redirectEmails();
        certificate_issuer_service::create()->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertTrue($DB->record_exists('customcert_issues', [
            'customcertid' => $customcert->id,
            'userid' => $newstudent->id,
        ]));
        $this->assertEquals(2, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertCount(1, $emails);
        $this->assertEquals($newstudent->email, $emails[0]->to);
    }

    /**
     * queue_or_send_email should queue an adhoc task when configured.
     */
    public function test_queue_or_send_email_queues_adhoc_task(): void {
        global $DB;

        set_config('useadhoc', 1, 'customcert');

        // Create a course and enrol a student.
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Create an issue and queue email.
        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $issuer = certificate_issuer_service::create();
        $issuer->queue_or_send_email((int)$customcert->id, (int)$issueid);

        // Confirm an adhoc task exists with the expected data.
        $tasks = $DB->get_records('task_adhoc', ['classname' => '\mod_customcert\\task\\email_certificate_task']);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $customdata = json_decode($task->customdata ?? '{}');
        $this->assertEquals($issueid, $customdata->issueid ?? null);
        $this->assertEquals($customcert->id, $customdata->customcertid ?? null);
    }

    /**
     * queue_or_send_email should send immediately and flag emailed when adhoc is disabled.
     */
    public function test_queue_or_send_email_sends_inline_when_adhoc_disabled(): void {
        global $CFG, $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $sink = $this->redirectEmails();
        $issuer = certificate_issuer_service::create();
        $issuer->queue_or_send_email((int)$customcert->id, (int)$issueid);
        $emails = $sink->get_messages();
        $sink->close();

        $issue = $DB->get_record('customcert_issues', ['id' => $issueid], '*', MUST_EXIST);
        $this->assertEquals(1, (int)$issue->emailed);

        $this->assertCount(1, $emails);
        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from);
        $this->assertEquals($student->email, $emails[0]->to);
    }

    /**
     * process_email_issuance_run should skip hidden courses when config excludes them.
     */
    public function test_process_run_skips_hidden_course_when_config_disabled(): void {
        global $DB;

        set_config('includeinnotvisiblecourses', 0, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $sink = $this->redirectEmails();
        $issuer = certificate_issuer_service::create();
        $issuer->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertEmpty($DB->get_records('customcert_issues'));
        $this->assertCount(0, $emails);
    }

    /**
     * process_email_issuance_run should process hidden courses when config allows them and the user can view them.
     */
    public function test_process_run_allows_hidden_course_when_config_enabled(): void {
        global $CFG, $DB;

        set_config('includeinnotvisiblecourses', 1, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $student = $this->getDataGenerator()->create_user();
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($student->id, $course->id, $roleids['student']);

        // Allow the enrolled user to view the hidden course.
        role_change_permission(
            $roleids['student'],
            context_course::instance($course->id),
            'moodle/course:viewhiddencourses',
            CAP_ALLOW
        );

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $sink = $this->redirectEmails();
        $issuer = certificate_issuer_service::create();
        $issuer->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(1, $issues);
        $issue = reset($issues);
        $this->assertEquals(1, (int)$issue->emailed);
        $this->assertEquals($student->id, (int)$issue->userid);

        $this->assertCount(1, $emails);
        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from);
        $this->assertEquals($student->email, $emails[0]->to);
    }

    /**
     * process_email_issuance_run should skip courses in hidden categories when config excludes them.
     */
    public function test_process_run_skips_hidden_category_when_config_disabled(): void {
        global $DB;

        set_config('includeinnotvisiblecourses', 0, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        $category = $this->getDataGenerator()->create_category(['visible' => 0]);
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $sink = $this->redirectEmails();
        $issuer = certificate_issuer_service::create();
        $issuer->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertEmpty($DB->get_records('customcert_issues'));
        $this->assertCount(0, $emails);
    }

    /**
     * process_email_issuance_run should skip hidden activities.
     */
    public function test_process_run_skips_hidden_activity(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        set_coursemodule_visible($customcert->cmid, 0);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $sink = $this->redirectEmails();
        $issuer = certificate_issuer_service::create();
        $issuer->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertEmpty($DB->get_records('customcert_issues'));
        $this->assertCount(0, $emails);
    }

    /**
     * Create an emailstudents certificate in a course, optionally with an element.
     *
     * @param int $courseid
     * @param array $options Extra module options.
     * @param bool $withelement Whether to add an element to the certificate.
     * @return stdClass
     */
    private function create_paginated_certificate(int $courseid, array $options = [], bool $withelement = true): stdClass {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', $options + [
            'course' => $courseid,
            'emailstudents' => 1,
        ]);
        if ($withelement) {
            $pageid = $DB->insert_record('customcert_pages', (object)[
                'templateid' => $customcert->templateid, 'width' => 210, 'height' => 297, 'leftmargin' => 0,
                'rightmargin' => 0, 'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
            ]);
            $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);
        }

        return $customcert;
    }

    /**
     * Create a course with an enrolled student and the given number of eligible certificates. An ineligible
     * certificate is created before each eligible one so the eligible ids are not contiguous.
     *
     * @param int $count
     * @return int[] The eligible certificate ids in ascending order.
     */
    private function create_paginated_certificates(int $count): array {
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'student');

        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $this->create_paginated_certificate((int)$course->id, ['emailstudents' => 0]);
            $ids[] = (int)$this->create_paginated_certificate((int)$course->id)->id;
        }

        return $ids;
    }

    /**
     * Execute the scheduled task once.
     *
     * @return int[] Ids of the certificates that issued a certificate during the run, in ascending order.
     */
    private function run_paginated_task(): array {
        global $DB;

        $before = $DB->get_fieldset_select('customcert_issues', 'id', '1 = 1');
        $sink = $this->redirectEmails();
        (new issue_certificates_task())->execute();
        $sink->close();

        $issued = array_map('intval', array_values(array_unique(array_diff_key(
            $DB->get_records_menu('customcert_issues', null, '', 'id, customcertid'),
            array_flip($before)
        ))));
        sort($issued);

        return $issued;
    }

    /**
     * Batches are processed in ascending id order and the cursor stores the last processed id.
     */
    public function test_process_run_paginates_by_id(): void {
        global $DB;

        set_config('certificatesperrun', 2, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        [$a, $b, $c, $d, $e] = $this->create_paginated_certificates(5);

        $this->assertSame([$a, $b], $this->run_paginated_task());
        $this->assertEquals($b, get_config('customcert', 'certificate_lastid'));

        $this->assertSame([$c, $d], $this->run_paginated_task());
        $this->assertEquals($d, get_config('customcert', 'certificate_lastid'));

        // A partial final batch completes the cycle.
        $this->assertSame([$e], $this->run_paginated_task());
        $this->assertEquals(0, get_config('customcert', 'certificate_lastid'));

        // The next cycle starts from the beginning.
        $DB->delete_records('customcert_issues');
        $this->assertSame([$a, $b], $this->run_paginated_task());
        $this->assertEquals($b, get_config('customcert', 'certificate_lastid'));
    }

    /**
     * When the eligible certificates are an exact multiple of the batch size, the last full batch resets the cursor.
     */
    public function test_process_run_wraps_after_exact_multiple(): void {
        global $DB;

        set_config('certificatesperrun', 2, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        [$a, $b, $c, $d] = $this->create_paginated_certificates(4);

        $this->assertSame([$a, $b], $this->run_paginated_task());
        $this->assertEquals($b, get_config('customcert', 'certificate_lastid'));

        // No empty run is needed to wrap around.
        $this->assertSame([$c, $d], $this->run_paginated_task());
        $this->assertEquals(0, get_config('customcert', 'certificate_lastid'));

        $DB->delete_records('customcert_issues');
        $this->assertSame([$a, $b], $this->run_paginated_task());
    }

    /**
     * Changes to eligibility between runs do not cause certificates to be skipped.
     */
    public function test_process_run_handles_changing_eligibility(): void {
        global $DB;

        set_config('certificatesperrun', 2, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        [$a, $b, $c, $d, $e] = $this->create_paginated_certificates(5);
        // The ineligible certificate created before $b sits behind the cursor after the first run.
        $behind = $b - 1;

        $this->assertSame([$a, $b], $this->run_paginated_task());

        // Disabling a certificate already passed does not cause later certificates to be skipped.
        $DB->set_field('customcert', 'emailstudents', 0, ['id' => $a]);
        $this->assertSame([$c, $d], $this->run_paginated_task());

        // A certificate made eligible behind the cursor waits for the next cycle.
        $DB->set_field('customcert', 'emailstudents', 1, ['id' => $behind]);

        // A certificate added ahead of the cursor is processed in this cycle.
        $course = $DB->get_field('customcert', 'course', ['id' => $e]);
        $f = (int)$this->create_paginated_certificate((int)$course)->id;
        $this->assertSame([$e, $f], $this->run_paginated_task());
        $this->assertEquals(0, get_config('customcert', 'certificate_lastid'));

        // The certificate made eligible behind the cursor is reconsidered in the next cycle.
        $this->assertSame([$behind], $this->run_paginated_task());
    }

    /**
     * Unlimited runs ignore the cursor, process everything and leave the cursor at zero.
     */
    public function test_process_run_unlimited_ignores_cursor(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        [$a, $b, $c] = $this->create_paginated_certificates(3);

        set_config('certificate_lastid', $b, 'customcert');
        set_config('certificatesperrun', 0, 'customcert');
        $this->assertSame([$a, $b, $c], $this->run_paginated_task());
        $this->assertEquals(0, get_config('customcert', 'certificate_lastid'));

        // Limited processing resumes from the beginning.
        $DB->delete_records('customcert_issues');
        set_config('certificatesperrun', 2, 'customcert');
        $this->assertSame([$a, $b], $this->run_paginated_task());
        $this->assertEquals($b, get_config('customcert', 'certificate_lastid'));
        $this->assertSame([$c], $this->run_paginated_task());
    }

    /**
     * A legacy offset without the new cursor starts a fresh cycle.
     */
    public function test_process_run_ignores_legacy_offset(): void {
        set_config('certificatesperrun', 2, 'customcert');
        set_config('certificate_offset', 2, 'customcert');
        set_config('useadhoc', 0, 'customcert');
        unset_config('certificate_lastid', 'customcert');

        [$a, $b] = $this->create_paginated_certificates(3);

        $this->assertSame([$a, $b], $this->run_paginated_task());
        $this->assertEquals($b, get_config('customcert', 'certificate_lastid'));
    }

    /**
     * A certificate that keeps failing is logged without failing the task, does not stop the rest of its
     * batch or block later batches, and reprocessing does not issue or email twice.
     */
    public function test_process_run_failing_certificate_does_not_block(): void {
        global $DB;

        set_config('certificatesperrun', 2, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        [$a, $b, $c] = $this->create_paginated_certificates(3);

        // Break the first certificate so it fails on every run.
        $cm = get_coursemodule_from_instance('customcert', $a);
        $DB->delete_records('course_modules', ['id' => $cm->id]);
        rebuild_course_cache((int)$cm->course, true);

        // The failure is logged rather than thrown, so the scheduled task does not enter failure backoff.
        $this->expectOutputRegex("/^(Failed to process certificate {$a}: \\S+: [^\\n]+\\n" .
            "Certificate issuance completed with 1 failure\\(s\\) in a batch of 2 certificate\\(s\\)[^\\n]*\\n){2}$/");

        $sink = $this->redirectEmails();
        for ($cycle = 0; $cycle < 2; $cycle++) {
            // The rest of the batch is processed and the cursor still advances.
            (new issue_certificates_task())->execute();
            $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $b]));
            $this->assertEquals($b, get_config('customcert', 'certificate_lastid'));

            (new issue_certificates_task())->execute();
            $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $c]));
            $this->assertEquals(0, get_config('customcert', 'certificate_lastid'));
        }
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertCount(2, $emails);
        $this->assertEquals(0, $DB->count_records('customcert_issues', ['customcertid' => $a]));
    }

    /**
     * Reprocessing a certificate whose email task has not run yet does not queue a duplicate email task.
     */
    public function test_process_run_does_not_queue_duplicate_email_tasks(): void {
        global $DB;

        set_config('certificatesperrun', 2, 'customcert');
        set_config('useadhoc', 1, 'customcert');

        [$a] = $this->create_paginated_certificates(1);

        (new issue_certificates_task())->execute();
        (new issue_certificates_task())->execute();

        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $a]));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(email_certificate_task::class));
    }

    /**
     * Hidden activities and certificates without elements still advance the cursor.
     */
    public function test_process_run_skipped_certificates_advance_cursor(): void {
        set_config('certificatesperrun', 2, 'customcert');
        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'student');
        $hidden = $this->create_paginated_certificate((int)$course->id);
        set_coursemodule_visible($hidden->cmid, 0);
        $noelements = (int)$this->create_paginated_certificate((int)$course->id, [], false)->id;
        $a = (int)$this->create_paginated_certificate((int)$course->id)->id;

        $this->assertSame([], $this->run_paginated_task());
        $this->assertEquals($noelements, get_config('customcert', 'certificate_lastid'));

        $this->assertSame([$a], $this->run_paginated_task());
        $this->assertEquals(0, get_config('customcert', 'certificate_lastid'));
    }

    /**
     * Tests the email certificate task when there are no elements.
     */
    public function test_email_certificates_no_elements(): void {
        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a user.
        $user1 = $this->getDataGenerator()->create_user();

        // Create a custom certificate with no elements.
        $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        // Enrol the user as a student.
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm that we did not send any emails because the certificate has no elements.
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task for users without a capability to receive a certificate.
     */
    public function test_email_certificates_no_cap(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create some users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        // Enrol two of them in the course as students but revoke their right to receive a certificate issue.
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        unassign_capability('mod/customcert:receiveissue', $roleids['student']);

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm that we did not send any emails.
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task for students.
     */
    public function test_email_certificates_students(): void {
        global $CFG, $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create some users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);

        // Enrol two of them in the course as students.
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Enrol one of the users as a teacher.
        $this->getDataGenerator()->enrol_user($user3->id, $course->id, $roleids['editingteacher']);

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id,
            'emailstudents' => 1]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Ok, now issue this to one user.
        $this->issue_certificate((int)$customcert->id, (int)$user1->id);

        // Confirm there is only one entry in this table.
        $this->assertEquals(1, $DB->count_records('customcert_issues'));

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Get the issues from the issues table now.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(2, $issues);

        // Confirm that it was marked as emailed and was not issued to the teacher.
        foreach ($issues as $issue) {
            $this->assertEquals(1, $issue->emailed);
            $this->assertNotEquals($user3->id, $issue->userid);
        }

        // Confirm that we sent out emails to the two users.
        $this->assertCount(2, $emails);
        $expectedemails = [$user1->email, $user2->email];

        foreach ($emails as $email) {
            $this->assertEquals($CFG->noreplyaddress, $email->from);
            $this->assertContains($email->to, $expectedemails);
            $expectedemails = array_diff($expectedemails, [$email->to]);
        }

        // Now, run the task again and ensure we did not issue any more certificates.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        $issues = $DB->get_records('customcert_issues');

        $this->assertCount(2, $issues);
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task for instance on the site home course.
     */
    public function test_email_certificates_sitehome(): void {
        global $CFG, $DB, $SITE;

        // Create some users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $SITE->id,
            'emailstudents' => 1]);

        $role = $DB->get_record('role', ['archetype' => 'user']);
        role_change_permission($role->id, context_module::instance($customcert->cmid), 'mod/customcert:view', CAP_ALLOW);
        role_change_permission($role->id, context_module::instance($customcert->cmid), 'mod/customcert:receiveissue', CAP_ALLOW);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Ok, now issue this to one user.
        $this->issue_certificate((int)$customcert->id, (int)$user1->id);

        // Confirm there is only one entry in this table.
        $this->assertEquals(1, $DB->count_records('customcert_issues'));

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Get the issues from the issues table now.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(3, $issues);

        // Confirm that it was marked as emailed and was not issued to the teacher.
        foreach ($issues as $issue) {
            $this->assertEquals(1, $issue->emailed);
        }

        // Confirm that we sent out emails to the users. This includes the site admin.
        $this->assertCount(3, $emails);
        $expectedemails = [get_admin()->email, $user1->email, $user2->email];

        foreach ($emails as $email) {
            $this->assertEquals($CFG->noreplyaddress, $email->from);
            $this->assertContains($email->to, $expectedemails);
            $expectedemails = array_diff($expectedemails, [$email->to]);
        }

        // Now, run the task again and ensure we did not issue any more certificates.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        $issues = $DB->get_records('customcert_issues');

        $this->assertCount(3, $issues);
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task for teachers.
     */
    public function test_email_certificates_teachers(): void {
        global $CFG, $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create some users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);

        // Enrol two of them in the course as students.
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Enrol one of the users as a teacher.
        $this->getDataGenerator()->enrol_user($user3->id, $course->id, $roleids['editingteacher']);

        // Create a custom certificate. Note emailstudents is not set, so certificates must not be
        // manufactured on the students' behalf -- only students who trigger issuance themselves
        // (e.g. by obtaining their own certificate) should be notified about.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id,
            'emailteachers' => 1]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Both students obtain their own certificate before the task runs.
        $this->issue_certificate((int)$customcert->id, (int)$user1->id);
        $this->issue_certificate((int)$customcert->id, (int)$user2->id);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm that we only sent out 2 emails, both emails to the teacher for the two students.
        $this->assertCount(2, $emails);

        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from);
        $this->assertEquals($user3->email, $emails[0]->to);

        $this->assertEquals($CFG->noreplyaddress, $emails[1]->from);
        $this->assertEquals($user3->email, $emails[1]->to);
    }

    /**
     * Tests that the email certificate task does not manufacture certificates for students who
     * have never triggered issuance themselves, merely because emailteachers is enabled.
     */
    public function test_email_certificates_teachers_does_not_bulk_issue_to_students(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create and enrol two students; neither will view/issue their own certificate.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Create a certificate that only notifies teachers, not students, with no restrictions.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Neither student has obtained their own certificate, so none should have been issued.
        $this->assertCount(0, $DB->get_records('customcert_issues'));
        $this->assertCount(0, $emails);
    }

    /**
     * Enabling this certificate's "Issue certificates automatically" setting restores the #904
     * workflow for emailteachers without emailstudents, without making it the default behaviour
     * (#672 is still protected for certificates that leave the setting off).
     */
    public function test_email_certificates_teachers_auto_issues_when_setting_enabled(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create and enrol two students, plus a teacher; neither student will self-issue.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, $roleids['editingteacher']);

        // Certificate only notifies teachers, not students, with no restrictions, but opts in to
        // automatic issuance.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
            'issueautomatically' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // With the setting enabled, both students' certificates are issued automatically.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(2, $issues);
        $issueuserids = array_column($issues, 'userid');
        $this->assertContains($user1->id, $issueuserids);
        $this->assertContains($user2->id, $issueuserids);

        // Both notifications go to the teacher; the students are never emailed directly.
        $this->assertCount(2, $emails);
        $tos = array_map(fn($email) => $email->to, $emails);
        $this->assertSame([$teacher->email, $teacher->email], $tos);
    }

    /**
     * Completion conditions configured on the certificate itself must not gate issuance when
     * "Issue certificates automatically" is enabled, otherwise a "View" completion condition would
     * create a circular dependency: a student could never view a certificate they are never issued
     * (#1020).
     */
    public function test_email_certificates_teachers_ignores_completion_with_auto_issue_enabled(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;

        // Create a course with completion enabled.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        // Create and enrol two students, plus a teacher.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, $roleids['editingteacher']);

        // Certificate requires viewing the activity to complete it, with automatic issuance enabled.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
            'issueautomatically' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Only user1 has viewed it; user2 has not.
        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completion = new completion_info($course);
        $completion->set_module_viewed($cm, $user1->id);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Both certificates should exist; the unmet "View" completion condition must not block
        // automatic issuance for user2.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(2, $issues);
        $issueuserids = array_column($issues, 'userid');
        $this->assertContains($user1->id, $issueuserids);
        $this->assertContains($user2->id, $issueuserids);

        // Both notifications go to the teacher.
        $this->assertCount(2, $emails);
        $tos = array_map(fn($email) => $email->to, $emails);
        $this->assertSame([$teacher->email, $teacher->email], $tos);
    }

    /**
     * "Issue certificates automatically" is stored per certificate, not read from a global
     * configuration value: two certificates in the same course with different values behave
     * independently within the same task run.
     */
    public function test_issueautomatically_is_per_certificate_not_global(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create and enrol two students; neither will self-issue.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Two unrestricted certificates in the same course, differing only in issueautomatically.
        $certoff = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
            'issueautomatically' => 0,
        ]);
        $certon = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
            'issueautomatically' => 1,
        ]);

        foreach ([$certoff, $certon] as $customcert) {
            $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
            $templateservice = template_service::create();
            $pageid = $templateservice->add_page($template);
            $this->assertDebuggingNotCalled();
            $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);
        }

        // Run the task once; it processes every qualifying certificate in the run.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $sink->close();

        // The certificate with automatic issuance off must still have no issues (#672); the one
        // with it on must have issued both students' certificates (#904).
        $this->assertCount(0, $DB->get_records('customcert_issues', ['customcertid' => $certoff->id]));
        $this->assertCount(2, $DB->get_records('customcert_issues', ['customcertid' => $certon->id]));
    }

    /**
     * Tests that the email certificate task only notifies teachers about certificates that were
     * actually issued (e.g. by a student obtaining their certificate), and not about students who
     * were merely eligible but never triggered issuance themselves.
     */
    public function test_email_certificates_teachers_only_notified_for_self_issued_certificates(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create and enrol two students, plus a teacher.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, $roleids['editingteacher']);

        // Create a certificate that only notifies teachers, not students, with no restrictions.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Only user1 obtains their own certificate; user2 never does.
        $this->issue_certificate((int)$customcert->id, (int)$user1->id);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Only user1's certificate should exist; the task must not have manufactured one for user2.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(1, $issues);
        $issue = reset($issues);
        $this->assertEquals($user1->id, (int)$issue->userid);

        // Only one email, to the teacher, about user1's certificate.
        $this->assertCount(1, $emails);
        $this->assertEquals($teacher->email, $emails[0]->to);
    }

    /**
     * Tests the email certificate task for others.
     */
    public function test_email_certificates_others(): void {
        global $CFG, $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create some users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        // Enrol two of them in the course as students.
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Create a custom certificate. Note emailstudents is not set, so certificates must not be
        // manufactured on the students' behalf -- only students who trigger issuance themselves
        // (e.g. by obtaining their own certificate) should be notified about.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id,
            'emailothers' => 'testcustomcert@example.com, doo@dah']);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Both students obtain their own certificate before the task runs.
        $this->issue_certificate((int)$customcert->id, (int)$user1->id);
        $this->issue_certificate((int)$customcert->id, (int)$user2->id);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm that we only sent out 2 emails, both emails to the other address that was valid for the two students.
        $this->assertCount(2, $emails);

        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from);
        $this->assertEquals('testcustomcert@example.com', $emails[0]->to);

        $this->assertEquals($CFG->noreplyaddress, $emails[1]->from);
        $this->assertEquals('testcustomcert@example.com', $emails[1]->to);
    }

    /**
     * Tests that the email certificate task does not manufacture certificates for students who
     * have never triggered issuance themselves, merely because emailothers is enabled.
     */
    public function test_email_certificates_others_does_not_bulk_issue_to_students(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create and enrol two students; neither will view/issue their own certificate.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Create a certificate that only notifies an external address, not students, with no restrictions.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailothers' => 'testcustomcert@example.com',
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Neither student has obtained their own certificate, so none should have been issued.
        $this->assertCount(0, $DB->get_records('customcert_issues'));
        $this->assertCount(0, $emails);
    }

    /**
     * Enabling this certificate's "Issue certificates automatically" setting restores the #904
     * workflow for emailothers without emailstudents, without making it the default behaviour
     * (#672 is still protected for certificates that leave the setting off).
     */
    public function test_email_certificates_others_auto_issues_when_setting_enabled(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create and enrol two students; neither will view/issue their own certificate.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Certificate only notifies an external address, not students, with no restrictions, but
        // opts in to automatic issuance.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailothers' => 'testcustomcert@example.com',
            'issueautomatically' => 1,
        ]);

        // Put the certificate in a valid state by adding a page + element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // With the setting enabled, both students' certificates are issued automatically.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(2, $issues);
        $issueuserids = array_column($issues, 'userid');
        $this->assertContains($user1->id, $issueuserids);
        $this->assertContains($user2->id, $issueuserids);

        // Both notifications go to the configured "others" address; the students are never
        // emailed directly.
        $this->assertCount(2, $emails);
        $tos = array_map(fn($email) => $email->to, $emails);
        $this->assertSame(['testcustomcert@example.com', 'testcustomcert@example.com'], $tos);
    }

    /**
     * Tests the email certificate task when the certificate is not visible.
     */
    public function test_email_certificates_students_not_visible(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a user.
        $user1 = $this->getDataGenerator()->create_user();

        // Enrol them in the course.
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Remove the permission for the user to view the certificate.
        assign_capability('mod/customcert:view', CAP_PROHIBIT, $roleids['student'], context_course::instance($course->id));

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm there are no issues as the user did not have permissions to view it.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(0, $issues);

        // Confirm no emails were sent.
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task when the student has not met the required time for the course.
     */
    public function test_email_certificates_students_havent_met_required_time(): void {
        global $DB;

        // Intentionally avoid enabling the logstore here. get_course_time()
        // returns 0 when no stores are enabled, so the user still fails the
        // required time check without causing teardown DB-write warnings.

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a user.
        $user1 = $this->getDataGenerator()->create_user();

        // Enrol them in the course.
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1,
            'requiredtime' => '60']);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm there are no issues as the user did not meet the required time.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(0, $issues);

        // Confirm no emails were sent.
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task when the student has not met the completion criteria.
     */
    public function test_email_certificates_students_havent_met_required_criteria(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;

        // Create a course.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        // Create a user.
        $user1 = $this->getDataGenerator()->create_user();

        // Enrol them in the course.
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);

        // Create a quiz.
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);

        $quizmodule = $DB->get_record('course_modules', ['id' => $quiz->cmid]);

        // Set completion criteria for the quiz.
        $quizmodule->completion = COMPLETION_TRACKING_AUTOMATIC;
        $quizmodule->completionview = 1; // Require view to complete.
        $quizmodule->completionexpected = 0;
        $DB->update_record('course_modules', $quizmodule);

        // Set restrict access to the customcert activity based on the completion of the quiz.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'availability' => json_encode(
                [
                    'op' => '&',
                    'c' => [
                        [
                            'type' => 'completion',
                            'cm' => $quiz->cmid,
                            'e' => COMPLETION_COMPLETE, // Ensure the quiz is marked as complete.
                        ],
                    ],
                    'showc' => [
                        false,
                    ],
                ],
            ),
        ]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm there are no issues as the user can not view the certificate.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(0, $issues);

        // Confirm no emails were sent.
        $this->assertCount(0, $emails);
    }

    /**
     * Tests the email certificate task when the student has met the completion criteria.
     */
    public function test_email_certificates_students_have_met_required_criteria(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;

        // Create a course.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        // Create a user.
        $user1 = $this->getDataGenerator()->create_user();

        // Enrol them in the course.
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);

        // Create a quiz.
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);

        $quizmodule = $DB->get_record('course_modules', ['id' => $quiz->cmid]);

        // Set completion criteria for the quiz.
        $quizmodule->completion = COMPLETION_TRACKING_AUTOMATIC;
        $quizmodule->completionview = 1; // Require view to complete.
        $quizmodule->completionexpected = 0;
        $DB->update_record('course_modules', $quizmodule);

        // Mark the quiz as complete for the user.
        $completion = new completion_info($course);
        $completion->update_state($quizmodule, COMPLETION_COMPLETE, $user1->id);

        // Set restrict access to the customcert activity based on the completion of the quiz.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'availability' => json_encode(
                [
                    'op' => '&',
                    'c' => [
                        [
                            'type' => 'completion',
                            'cm' => $quiz->cmid,
                            'e' => COMPLETION_COMPLETE, // Ensure the quiz is marked as complete.
                        ],
                    ],
                    'showc' => [
                        false,
                    ],
                ],
            ),
        ]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Confirm there is an issue as the user can view the certificate.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(1, $issues);

        // Confirm an email was sent.
        $this->assertCount(1, $emails);
    }

    /**
     * Tests the email certificate task running adhoc.
     */
    public function test_email_certificates_adhoc(): void {
        global $CFG, $DB;

        set_config('useadhoc', 1, 'customcert');

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create some users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);

        // Enrol two of them in the course as students.
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($user1->id, $course->id);
        $this->getDataGenerator()->enrol_user($user2->id, $course->id);

        // Enrol one of the users as a teacher.
        $this->getDataGenerator()->enrol_user($user3->id, $course->id, $roleids['editingteacher']);

        // Create a custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id,
            'emailstudents' => 1]);

        // Create template object.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page to this template.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        // Add an element to the page.
        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Image';
        $DB->insert_record('customcert_elements', $element);

        // Ok, now issue this to one user.
        $this->issue_certificate((int)$customcert->id, (int)$user1->id);

        // Confirm there is only one entry in this table.
        $this->assertEquals(1, $DB->count_records('customcert_issues'));

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Get the issues from the issues table now.
        $issues = $DB->get_records('customcert_issues', null, 'id ASC');
        $this->assertCount(2, $issues);

        // Confirm that it wasn't marked as emailed and was not issued to the teacher.
        foreach ($issues as $issue) {
            $this->assertEquals(0, $issue->emailed);
            $this->assertNotEquals($user3->id, $issue->userid);
        }

        // Now we send emails to the two users using the adhoc method.
        $sink = $this->redirectEmails();
        $this->assertCount(0, $emails);
        $issues = array_values($issues);
        $task = new email_certificate_task();
        $task->set_custom_data((object)['issueid' => $issues[0]->id, 'customcertid' => $customcert->id]);
        $task->execute();
        $task->set_custom_data((object)['issueid' => $issues[1]->id, 'customcertid' => $customcert->id]);
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Get the issues from the issues table now.
        $issues = $DB->get_records('customcert_issues');
        // Confirm that it wasn't marked as emailed and was not issued to the teacher.
        foreach ($issues as $issue) {
            $this->assertEquals(1, $issue->emailed);
            $this->assertNotEquals($user3->id, $issue->userid);
        }

        // Confirm that we sent out emails to the two users.
        $this->assertCount(2, $emails);

        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from);
        $this->assertEquals($user1->email, $emails[0]->to);

        $this->assertEquals($CFG->noreplyaddress, $emails[1]->from);
        $this->assertEquals($user2->email, $emails[1]->to);

        // Now, run the task again and ensure we did not issue any more certificates.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        $issues = $DB->get_records('customcert_issues');

        $this->assertCount(2, $issues);
        $this->assertCount(0, $emails);
    }

    /**
     * Tests that a certificate with no previous issues is processed by the task.
     */
    public function test_issue_certificates_task_creates_issue_when_none_exist(): void {
        global $CFG, $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create a student user.
        $student = $this->getDataGenerator()->create_user();

        // Enrol the student in the course.
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Create a custom certificate module with emailing enabled for students.
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id,
            'emailstudents' => 1]);

        // Set up a basic certificate template.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        // Add a page and an element to put the certificate in a valid state.
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Test Element';
        $DB->insert_record('customcert_elements', $element);

        // Verify that no certificate issues exist before task execution.
        $this->assertEmpty(
            $DB->get_records('customcert_issues'),
            'No certificate issues should exist before executing the task.'
        );

        // Redirect emails to a sink so we can capture any outgoing messages.
        $sink = $this->redirectEmails();

        // Execute the issue certificates task.
        $task = new issue_certificates_task();
        $task->execute();

        // After executing the task, verify that a certificate issue record was created.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(
            1,
            $issues,
            'A certificate issue record should have been created by the task.'
        );
        $issue = reset($issues);
        $this->assertEquals(
            1,
            $issue->emailed,
            'The certificate issue should be marked as emailed.'
        );

        $emails = $sink->get_messages();
        $sink->close();

        // Verify that an email was sent to the student.
        $this->assertCount(1, $emails, 'An email should have been sent to the student.');
        $this->assertEquals($CFG->noreplyaddress, $emails[0]->from, 'Email sender is incorrect.');
        $this->assertEquals($student->email, $emails[0]->to, 'Email recipient is incorrect.');
    }

    /**
     * The email_certificate_task should no-op (not fatal) when custom data is missing.
     */
    public function test_email_adhoc_task_ignores_missing_customdata(): void {
        // No setup; call the adhoc task with no custom data.
        $sink = $this->redirectEmails();

        $task = new email_certificate_task();
        // Intentionally DO NOT call set_custom_data().
        $task->execute();

        // Should not throw; should not send any email.
        $emails = $sink->get_messages();
        $this->assertCount(0, $emails);
        $sink->close();
    }

    /**
     * The email_certificate_task should no-op when customcert id is invalid.
     */
    public function test_email_adhoc_task_invalid_customcertid(): void {
        $sink = $this->redirectEmails();

        $task = new email_certificate_task();

        // Point to bogus ids; both should be integers but not exist.
        $task->set_custom_data((object)['issueid' => 999999, 'customcertid' => 999998]);
        $task->execute();

        $emails = $sink->get_messages();
        $this->assertCount(0, $emails);
        $sink->close();
    }

    /**
     * The email_certificate_task should no-op when issue id is invalid (even if customcert exists).
     */
    public function test_email_adhoc_task_invalid_issueid_with_valid_customcert(): void {
        global $DB;

        // Minimal valid customcert (with one element) so the customcert lookup succeeds.
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        // Make the template valid.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $sink = $this->redirectEmails();

        $task = new email_certificate_task();

        // Valid customcertid, but bogus issueid.
        $task->set_custom_data((object)['issueid' => 123456789, 'customcertid' => $customcert->id]);
        $task->execute();

        $emails = $sink->get_messages();
        $this->assertCount(0, $emails);
        $sink->close();
    }

    /**
     * Tests that a user with ONLY a teacher/manager role does NOT receive a certificate.
     *
     * This confirms that the patch allowing teachers enrolled as students to receive
     * certificates does not incorrectly allow teachers/managers who are *not* students.
     */
    public function test_manager_only_does_not_receive_certificate(): void {
        global $DB;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Create users: one student and one manager-only.
        $student = $this->getDataGenerator()->create_user();
        $manager = $this->getDataGenerator()->create_user(['firstname' => 'Manager', 'lastname' => 'Only']);

        // Enrol student normally.
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Enrol manager as editingteacher (manage capability), but NOT as student.
        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $this->getDataGenerator()->enrol_user($manager->id, $course->id, $roleids['editingteacher']);

        // Create custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1, // Only students should receive.
            'emailteachers' => 1, // Teachers get notified *about* students, but should not receive their own cert.
        ]);

        // Create valid template.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();

        $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'name' => 'ElementX',
        ]);

        // Run the task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Fetch issues.
        $issues = $DB->get_records('customcert_issues');

        // Exactly 1 issue should exist: for the student only.
        $this->assertCount(1, $issues);
        $issueuserids = array_column($issues, 'userid');
        $this->assertContains($student->id, $issueuserids);
        $this->assertNotContains($manager->id, $issueuserids);

        // Email count:
        // - One email to the student (their certificate)
        // - If emailteachers = 1, teacher receives notifications *about students*,
        // but NOT their own certificate. So total emails = 2.
        $this->assertCount(2, $emails);

        // Email recipients.
        $tos = array_map(fn ($e) => $e->to, $emails);
        $this->assertContains($student->email, $tos);
        $this->assertContains($manager->email, $tos); // Manager receives notifications, not a certificate.

        // Confirm manager did NOT get issued their own certificate.
        foreach ($issues as $issue) {
            $this->assertNotEquals($manager->id, $issue->userid);
        }
    }

    /**
     * Tests that certificate issuing and emailing are controlled solely
     * by the mod/customcert:receiveissue capability.
     *
     * Users who have receiveissue + view should receive a certificate and email.
     * Users who lack receiveissue should NOT receive a certificate or email,
     * even if they have the manage capability.
     */
    public function test_receiveissue_capability_based_issuing(): void {
        global $DB, $CFG;

        // Create a course.
        $course = $this->getDataGenerator()->create_course();

        // Users -
        // student: normal student, has mod/customcert:receiveissue.
        // teacherstudent: teacher but also student, so still has mod/customcert:receiveissue.
        // manager: has manage but no student role, so NO mod/customcert:receiveissue.
        $student = $this->getDataGenerator()->create_user();
        $teacherstudent = $this->getDataGenerator()->create_user(['firstname' => 'Teacher', 'lastname' => 'Student']);
        $manager = $this->getDataGenerator()->create_user(['firstname' => 'Manager', 'lastname' => 'Only']);

        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');

        // Enrolments.
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // The teacherstudent gets BOTH roles → receives mod/customcert:receiveissue via student role.
        $this->getDataGenerator()->enrol_user($teacherstudent->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacherstudent->id, $course->id, $roleids['editingteacher']);

        // The manager gets ONLY editingteacher → has manage but NO mod/customcert:receiveissue.
        $this->getDataGenerator()->enrol_user($manager->id, $course->id, $roleids['editingteacher']);

        // Create custom certificate.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        // Create valid template (one element).
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();

        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'name' => 'ElementX',
        ]);

        // Run issuing task.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Issues table assertions.
        $issues = $DB->get_records('customcert_issues');
        $this->assertCount(2, $issues);

        $uids = array_column($issues, 'userid');

        // Expected.
        $this->assertContains($student->id, $uids);
        $this->assertContains($teacherstudent->id, $uids);
        $this->assertNotContains($manager->id, $uids);

        // Email assertions.
        // Two eligible (student + teacherstudent) so we get two emails.
        $this->assertCount(2, $emails);

        $expected = [$student->email, $teacherstudent->email];

        foreach ($emails as $email) {
            $this->assertEquals($CFG->noreplyaddress, $email->from);
            $this->assertContains($email->to, $expected);
            $expected = array_diff($expected, [$email->to]);
        }
    }

    /**
     * Tests that sending the certificate email to a student marks the completionemailed rule
     * complete for them once emailstudents is enabled for the instance.
     */
    public function test_send_issue_completes_activity_for_emailed_student(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Note: completionview is deliberately not set here. If it were the only other
        // available rule, and completionemailed were required before a student is even
        // considered a candidate for auto-issuance, no one could ever satisfy it -- but that
        // candidacy gating is certificate_issuer_service's concern, not send_issue()'s, so this
        // test calls send_issue() directly rather than going through the issuance cron.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        // Build a minimal template with one element.
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        // Not emailed yet, so the activity must not be complete.
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);

        // Issue and email the certificate to the student.
        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $sink = $this->redirectEmails();
        $emailservice = certificate_email_service::create();
        $emailservice->send_issue((int)$customcert->id, $issueid);
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
        $this->assertCount(1, $emails);
        $this->assertEquals($student->email, $emails[0]->to);

        // Now that the student has been emailed, the activity must be complete.
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);
    }

    /**
     * Tests that the completionemailed rule does not report complete for a student who was
     * never emailed, even if the issue was processed because only teachers were emailed and the
     * completionemailed flag is set directly on the instance record.
     */
    public function test_send_issue_does_not_complete_activity_when_student_is_not_emailed(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, $roleids['editingteacher']);

        // Only emailteachers is enabled, but completionemailed is set on the instance too -- this
        // combination shouldn't be reachable via the form, but the completion rule must still not
        // treat "the issue was processed" as "the student was emailed" if it occurs regardless.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        // The student triggers issuance themselves by obtaining their own certificate.
        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        $sink = $this->redirectEmails();
        $emailservice = certificate_email_service::create();
        $emailservice->send_issue((int)$customcert->id, $issueid);
        $emails = $sink->get_messages();
        $sink->close();

        // The issue was processed (only the teacher was emailed about it) ...
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
        $this->assertCount(1, $emails);
        $this->assertEquals($teacher->email, $emails[0]->to);

        // ... but the student themselves never received anything, so they must not be complete.
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);
    }

    /**
     * A teacher-only issue must not retroactively satisfy completionemailed just because
     * emailstudents is enabled for the instance afterwards -- studentemailed is a historical
     * fact recorded at send time, not derived from the instance's current configuration.
     */
    public function test_completion_stays_incomplete_after_emailstudents_enabled_later(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, $roleids['editingteacher']);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailteachers' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        $sink = $this->redirectEmails();
        $emailservice = certificate_email_service::create();
        $emailservice->send_issue((int)$customcert->id, $issueid);
        $sink->close();

        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
        $this->assertEquals(0, (int)$DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));

        // The admin retroactively enables emailstudents, then something (e.g. a later cron run)
        // forces a fresh completion recompute for this student.
        $DB->set_field('customcert', 'emailstudents', 1, ['id' => $customcert->id]);
        $completioninfo->update_state($cm, COMPLETION_UNKNOWN, (int)$student->id);

        // The historical fact must not change just because the current configuration did.
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);
    }

    /**
     * Once a student really has been emailed, completion must not regress just because
     * emailstudents is later disabled for the instance.
     */
    public function test_completion_stays_complete_after_emailstudents_disabled_later(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        $sink = $this->redirectEmails();
        $emailservice = certificate_email_service::create();
        $emailservice->send_issue((int)$customcert->id, $issueid);
        $sink->close();

        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);

        // The admin disables emailstudents, then something forces a fresh completion recompute.
        $DB->set_field('customcert', 'emailstudents', 0, ['id' => $customcert->id]);
        $completioninfo->update_state($cm, COMPLETION_UNKNOWN, (int)$student->id);

        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);
    }

    /**
     * If email_to_user() reports failure for the student, completion must not be granted even
     * though the issue was still processed (marked emailed).
     */
    public function test_send_issue_does_not_complete_when_email_to_user_fails(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Force email_to_user() to fail deterministically for this student.
        $DB->set_field('user', 'email', '', ['id' => $student->id]);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        $sink = $this->redirectEmails();
        $emailservice = certificate_email_service::create();
        $emailservice->send_issue((int)$customcert->id, $issueid);
        $emails = $sink->get_messages();
        $sink->close();
        $this->assertDebuggingCalled();

        $this->assertCount(0, $emails);
        // The generic 'emailed' flag is still set (the issue was processed) ...
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
        // ... but studentemailed must not be, since email_to_user() reported failure.
        $this->assertEquals(0, (int)$DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));

        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);
    }

    /**
     * send_issue() must not treat NULL studentemailed on an already-processed issue as
     * retryable, even when called directly rather than through candidate selection.
     */
    public function test_send_issue_does_not_reemail_processed_issue_with_null_studentemailed(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        // A processed historical issue: emailed, but studentemailed predates this field.
        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $issueid]);
        $DB->set_field('customcert_issues', 'studentemailed', null, ['id' => $issueid]);

        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertCount(0, $emails);
        $this->assertNull($DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
    }

    /**
     * studentemailed = 1 must block a student send even if emailed is inconsistently still 0.
     */
    public function test_send_issue_does_not_resend_when_studentemailed_already_one(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);
        $DB->set_field('customcert_issues', 'emailed', 0, ['id' => $issueid]);
        $DB->set_field('customcert_issues', 'studentemailed', 1, ['id' => $issueid]);

        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertCount(0, $emails);
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));
    }

    /**
     * End-to-end regression test for a circular dependency between completionemailed and
     * automatic issuance: get_email_candidates_for_customcert() used to require the certificate's
     * own *aggregate* completion state to already be complete before considering a user a
     * candidate for auto-issuance/emailing -- but that aggregate includes completionemailed
     * itself, so a student who had never visited the certificate (completionview not required
     * here, reproducing #645's reported case) could never become a candidate, could therefore
     * never be emailed, and so completionemailed could never become complete either.
     */
    public function test_issue_certificates_task_completes_activity_for_student_who_never_visited(): void {
        global $CFG, $DB;

        set_config('useadhoc', 0, 'customcert');

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        // Note: completionview is deliberately not set here -- see the docblock above.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        // Nothing has happened yet: no issue, and the activity is incomplete.
        $this->assertFalse(
            $DB->record_exists('customcert_issues', ['customcertid' => $customcert->id, 'userid' => $student->id])
        );
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);

        // Run the actual issuance cron -- not send_issue() directly -- so this exercises the
        // candidate-selection filtering that caused the circularity.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        $issue = $DB->get_record(
            'customcert_issues',
            ['customcertid' => $customcert->id, 'userid' => $student->id],
            '*',
            MUST_EXIST
        );
        $this->assertEquals(1, (int)$issue->emailed);
        $this->assertEquals(1, (int)$issue->studentemailed);
        $this->assertCount(1, $emails);
        $this->assertEquals($student->email, $emails[0]->to);

        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);
    }

    /**
     * Regression test for #1020: the certificate's own "Mark as done" completion condition must
     * not prevent automatic issuance, since that would create a circular dependency (the activity
     * could require the student to already hold the certificate before it can be issued to them).
     */
    public function test_issue_certificates_task_ignores_manual_completion(): void {
        global $CFG, $DB;

        set_config('useadhoc', 0, 'customcert');

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        // The student has not manually marked the activity complete.
        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        $issue = $DB->get_record(
            'customcert_issues',
            ['customcertid' => $customcert->id, 'userid' => $student->id],
            '*',
            MUST_EXIST
        );
        $this->assertEquals(1, (int)$issue->emailed);
        $this->assertCount(1, $emails);
        $this->assertEquals($student->email, $emails[0]->to);
    }

    /**
     * A student whose send failed must be reconsidered by a later issuance run (they must not be
     * excluded from candidacy just because their issue was processed), the retry must satisfy
     * completionemailed once it succeeds, and the retry must not re-email the teacher, who was
     * already successfully notified on the first run.
     */
    public function test_issue_certificates_task_retries_student_after_failed_send(): void {
        global $CFG, $DB;

        set_config('useadhoc', 0, 'customcert');

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $roleids = $DB->get_records_menu('role', null, '', 'shortname, id');
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, $roleids['editingteacher']);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'emailteachers' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        // Force the student's send to fail deterministically on the first run.
        $DB->set_field('user', 'email', '', ['id' => $student->id]);

        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();
        $this->assertDebuggingCalled();

        $issue = $DB->get_record(
            'customcert_issues',
            ['customcertid' => $customcert->id, 'userid' => $student->id],
            '*',
            MUST_EXIST
        );
        $this->assertEquals(1, (int)$issue->emailed);
        $this->assertEquals(0, (int)$issue->studentemailed);
        $this->assertCount(1, $emails);
        $this->assertEquals($teacher->email, $emails[0]->to);

        // Failed send: completionemailed must not be satisfied.
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);

        // Fix the student's email address, then let the cron run again.
        $DB->set_field('user', 'email', 'student-fixed@example.com', ['id' => $student->id]);

        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        // Only the student is emailed this time -- the teacher was already successfully notified
        // on the first run and must not be emailed again.
        $this->assertCount(1, $emails);
        $this->assertEquals('student-fixed@example.com', $emails[0]->to);
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'studentemailed', ['id' => $issue->id]));

        // Still only one issue for this student -- the retry must not have manufactured a duplicate.
        $this->assertEquals(
            1,
            $DB->count_records('customcert_issues', ['customcertid' => $customcert->id, 'userid' => $student->id])
        );

        // Successful retry: completionemailed must now be satisfied.
        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);
    }

    /**
     * A historical issue with emailed = 1 and studentemailed = NULL must not be automatically
     * re-emailed by the issuance cron.
     */
    public function test_issue_certificates_task_does_not_reemail_historical_null_studentemailed(): void {
        global $CFG, $DB;

        set_config('useadhoc', 0, 'customcert');

        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        $issueid = $this->issue_certificate((int)$customcert->id, (int)$student->id);
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $issueid]);
        $DB->set_field('customcert_issues', 'studentemailed', null, ['id' => $issueid]);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);

        $sink = $this->redirectEmails();
        $task = new issue_certificates_task();
        $task->execute();
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertCount(0, $emails);
        $this->assertNull($DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));

        $data = $completioninfo->get_data($cm, false, $student->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $data->completionstate);
    }

    /**
     * Issues created by a CLI issuance run are attributed to the cron user, never to a previously emailed student.
     */
    public function test_cli_issuance_run_does_not_attribute_issues_to_students(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $students = [];
        for ($i = 0; $i < 3; $i++) {
            $students[$i] = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($students[$i]->id, $course->id);
        }
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = template_service::create()->add_page($template);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        cron::setup_user();
        $admin = get_admin();

        $emailsink = $this->redirectEmails();
        $eventsink = $this->redirectEvents();
        certificate_issuer_service::create()->process_email_issuance_run();
        $events = array_filter(
            $eventsink->get_events(),
            static fn($event) => $event instanceof \mod_customcert\event\issue_created
        );
        $eventsink->close();
        $this->assertCount(3, $emailsink->get_messages());
        $emailsink->close();

        $this->assertCount(3, $events);
        foreach ($events as $event) {
            $this->assertEquals($admin->id, $event->userid);
        }
        $this->assertEquals($admin->id, $GLOBALS['USER']->id);
        $this->assertSame('', $GLOBALS['USER']->lang);
    }

    /**
     * Sending an issue restores the previously active user.
     *
     * @param string $usertype
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('initial_user_provider')]
    public function test_send_issue_restores_current_user(string $usertype): void {
        global $USER;

        [$customcert, $issueid] = $this->create_emailable_issue();
        $initial = $this->set_initial_user($usertype);

        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $this->assertCount(1, $sink->get_messages());
        $sink->close();

        $this->assertEquals($initial->id, $USER->id);
        $this->assertSame($initial->lang, $USER->lang);
    }

    /**
     * An exception after switching to the recipient still restores the previously active user.
     *
     * @param string $usertype
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('initial_user_provider')]
    public function test_send_issue_restores_current_user_on_exception(string $usertype): void {
        global $DB, $USER;

        [$customcert, $issueid, $pageid] = $this->create_emailable_issue();
        // The element is only rendered after the recipient has become the current user.
        $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'name' => 'Category',
            'element' => 'categoryname',
        ]);
        $DB->set_field('course', 'category', 999999, ['id' => $customcert->course]);
        $initial = $this->set_initial_user($usertype);

        $sink = $this->redirectEmails();
        try {
            certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
            $this->fail('Expected exception was not thrown');
        } catch (\dml_missing_record_exception $e) {
            $this->assertEquals($initial->id, $USER->id);
            $this->assertSame($initial->lang, $USER->lang);
        }
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Initial user types for the context restoration tests.
     *
     * @return array
     */
    public static function initial_user_provider(): array {
        return [
            'admin' => ['admin'],
            'regular user' => ['regular'],
            'cron user' => ['cron'],
        ];
    }

    /**
     * Web issuance keeps attributing the issue event to the logged-in user.
     */
    public function test_web_issuance_attributes_event_to_current_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $this->setUser($student);
        $sink = $this->redirectEvents();
        $this->issue_certificate((int)$customcert->id, (int)$student->id);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $this->assertEquals($student->id, $events[0]->userid);
        $this->assertEquals($student->id, $events[0]->relateduserid);
    }

    /**
     * Create a certificate with an issue for a student, ready to be emailed.
     *
     * @return array [customcert record, issue id, page id]
     */
    private function create_emailable_issue(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
        ]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = template_service::create()->add_page($template);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'ElementX']);

        return [$customcert, $this->issue_certificate((int)$customcert->id, (int)$student->id), $pageid];
    }

    /**
     * Make the given type of user the current user, as the caller of a certificate email.
     *
     * @param string $usertype admin, regular or cron.
     * @return stdClass The current user.
     */
    private function set_initial_user(string $usertype): stdClass {
        global $USER;

        switch ($usertype) {
            case 'admin':
                $this->setAdminUser();
                break;
            case 'cron':
                cron::setup_user();
                break;
            default:
                $this->setUser($this->getDataGenerator()->create_user(['lang' => 'en']));
        }

        return $USER;
    }

    /**
     * Issue a certificate via the service for test setup.
     *
     * @param int $customcertid
     * @param int $userid
     * @return int
     */
    private function issue_certificate(int $customcertid, int $userid): int {
        $service = certificate_issue_service::create();

        return $service->issue_certificate($customcertid, $userid);
    }

    /**
     * Create a certificate that emails students and is in a valid state for issuing.
     *
     * @param int $courseid
     * @return stdClass
     */
    private function create_valid_email_certificate(int $courseid): stdClass {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $courseid,
            'emailstudents' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = template_service::create()->add_page($template);
        $this->assertDebuggingNotCalled();
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        return $customcert;
    }

    /**
     * Create a certificate with a date restriction (met or unmet) and notifications enabled.
     *
     * @param stdClass $course
     * @param bool $met Whether the availability restriction is satisfied.
     * @return stdClass
     */
    private function create_restricted_certificate(stdClass $course, bool $met): stdClass {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudents' => 1,
            'emailteachers' => 1,
            'emailothers' => 'others@example.com',
            'availability' => json_encode([
                'op' => '&',
                'c' => [
                    [
                        'type' => 'date',
                        'd' => '>=',
                        't' => $met ? time() - DAYSECS : time() + DAYSECS,
                    ],
                ],
                'showc' => [false],
            ]),
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = template_service::create()->add_page($template);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        return $customcert;
    }

    /**
     * Run the issuance process and return the emails sent.
     *
     * @return array
     */
    private function run_issuance(): array {
        $sink = $this->redirectEmails();
        certificate_issuer_service::create()->process_email_issuance_run();
        $emails = $sink->get_messages();
        $sink->close();

        return $emails;
    }

    /**
     * Admins and managers who can ignore availability restrictions must not be issued or emailed
     * certificates while the restriction is unmet (#1039).
     */
    public function test_process_run_skips_admin_and_manager_with_unmet_restriction(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($manager->id, $course->id, 'student');
        $managerroleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerroleid, $manager->id, context_course::instance($course->id)->id);
        $admin = get_admin();
        $this->getDataGenerator()->enrol_user($admin->id, $course->id, 'student');
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $customcert = $this->create_restricted_certificate($course, false);
        $cmcontext = context_module::instance($customcert->cmid);

        // Both bypass the restriction, which is what made uservisible true.
        $this->assertTrue(has_capability('mod/customcert:receiveissue', $cmcontext, $admin));
        $this->assertTrue(has_capability('moodle/course:ignoreavailabilityrestrictions', $cmcontext, $manager));
        foreach ([$admin, $manager] as $user) {
            $usercm = get_fast_modinfo($course, $user->id)->get_cm($customcert->cmid);
            $this->assertTrue($usercm->uservisible);
            $this->assertFalse($usercm->available);
        }

        $emails = $this->run_issuance();

        $this->assertEmpty($DB->get_records('customcert_issues'));
        $this->assertCount(0, $emails);
    }

    /**
     * Users who satisfy the restriction are issued once, even when they could ignore it, and only
     * users who are enrolled, not suspended and hold the capability are eligible.
     */
    public function test_process_run_issues_eligible_users_once_with_met_restriction(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($manager->id, $course->id, 'student');
        $managerroleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerroleid, $manager->id, context_course::instance($course->id)->id);
        $admin = get_admin();
        $this->getDataGenerator()->enrol_user($admin->id, $course->id, 'student');

        // Users who must remain ineligible.
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        $this->getDataGenerator()->enrol_user($suspended->id, $course->id, 'student');
        $nocapability = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($nocapability->id, $course->id, 'teacher');
        $unenrolled = $this->getDataGenerator()->create_user();

        $this->create_restricted_certificate($course, true);

        $this->run_issuance();
        $issuedusers = $DB->get_fieldset_select('customcert_issues', 'userid', '1=1');
        $this->assertEqualsCanonicalizing([$student->id, $manager->id, $admin->id], $issuedusers);
        $this->assertNotContains($unenrolled->id, $issuedusers);

        // A second run creates no duplicate issues.
        $this->run_issuance();
        $this->assertCount(3, $DB->get_records('customcert_issues'));
    }

    /**
     * A normal student is not issued a certificate while the restriction is unmet.
     */
    public function test_process_run_skips_student_with_unmet_restriction(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->create_restricted_certificate($course, false);

        $this->assertCount(0, $this->run_issuance());
        $this->assertEmpty($DB->get_records('customcert_issues'));
    }

    /**
     * Site home certificates are not issued to an admin or student while the restriction is unmet.
     */
    public function test_process_run_site_home_skips_unmet_restriction(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $sitecontext = context_course::instance(SITEID);
        $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $student = $this->getDataGenerator()->create_user();
        role_assign($studentroleid, $student->id, $sitecontext->id);
        $admin = get_admin();
        role_assign($studentroleid, $admin->id, $sitecontext->id);

        $this->create_restricted_certificate(get_course(SITEID), false);
        $this->assertCount(0, $this->run_issuance());
        $this->assertEmpty($DB->get_records('customcert_issues'));
    }

    /**
     * Site home certificates are issued to eligible users, including an admin, when the restriction is met.
     */
    public function test_process_run_site_home_issues_with_met_restriction(): void {
        global $DB;

        set_config('useadhoc', 0, 'customcert');

        $sitecontext = context_course::instance(SITEID);
        $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $student = $this->getDataGenerator()->create_user();
        role_assign($studentroleid, $student->id, $sitecontext->id);
        $admin = get_admin();
        role_assign($studentroleid, $admin->id, $sitecontext->id);

        $this->create_restricted_certificate(get_course(SITEID), true);
        $this->run_issuance();
        $this->assertEqualsCanonicalizing(
            [$student->id, $admin->id],
            $DB->get_fieldset_select('customcert_issues', 'userid', '1=1')
        );
    }
}

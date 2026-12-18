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
use mod_customcert\service\certificate_repository;
use mod_customcert\service\issue_email_repository;
use mod_customcert\service\issue_repository;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use dml_missing_record_exception;
use moodle_exception;
use stdClass;

/**
 * Unit tests for customcert repositories.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'get_issues')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'get_number_of_issues')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'get_search_sql')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'create')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'mark_emailed')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'list_emailed_users')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'mark_student_emailed')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'mark_student_email_failed')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'get_by_id_or_fail')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'find_by_id_for_user_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'delete')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'list_by_user_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'exists_for_user')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'list_by_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'delete_by_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'delete_by_course')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'delete_for_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'get_conditional_issues_sql')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'get_for_processing')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'has_elements')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'get_by_template_id_or_fail')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'get_by_page_id_or_fail')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'get_number_of_certificates_for_user')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'get_certificates_for_user')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_email_repository::class, 'get_customcert_for_email')]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_email_repository::class, 'get_user_for_issue')]
#[\PHPUnit\Framework\Attributes\CoversMethod(template_repository::class, 'get_by_id')]
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_customcert_upgrade')]
final class repository_test extends advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Ensures issues can be created, marked emailed, and listed.
     */
    public function test_issue_repository_marks_and_lists_emailed(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'X']);

        $issues = new issue_repository();
        $issueid = $issues->create($customcert->id, $student->id);

        $issue = $DB->get_record('customcert_issues', ['id' => $issueid], '*', MUST_EXIST);
        $this->assertEquals(0, (int)$issue->emailed);

        $issues->mark_emailed($issueid);
        $issuedusers = $issues->list_emailed_users($customcert->id, false);

        $this->assertArrayHasKey($student->id, $issuedusers);
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
    }

    /**
     * With emailstudents enabled, list_emailed_users() must treat studentemailed = 0 as still a
     * candidate, and both 1 and NULL (legacy/unknown) as handled.
     */
    public function test_list_emailed_users_requires_studentemailed_when_emailstudents_enabled(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        $issues = new issue_repository();
        $issueid = $issues->create($customcert->id, $student->id);
        $issues->mark_emailed($issueid);

        // Value studentemailed = 0: still a candidate.
        $this->assertArrayNotHasKey($student->id, $issues->list_emailed_users($customcert->id, true));

        // Value studentemailed = NULL (legacy/unknown): handled, not retried.
        $DB->set_field('customcert_issues', 'studentemailed', null, ['id' => $issueid]);
        $this->assertArrayHasKey($student->id, $issues->list_emailed_users($customcert->id, true));

        // Value studentemailed = 1: handled.
        $issues->mark_student_emailed($issueid);
        $this->assertArrayHasKey($student->id, $issues->list_emailed_users($customcert->id, true));
    }

    /**
     * mark_student_email_failed() moves studentemailed from NULL to the explicit, retryable 0
     * state.
     */
    public function test_mark_student_email_failed_sets_explicit_zero(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $issues = new issue_repository();
        $issueid = $issues->create($customcert->id, $student->id);

        // Simulate a legacy/unknown issue by nulling out studentemailed directly.
        $DB->set_field('customcert_issues', 'studentemailed', null, ['id' => $issueid]);
        $this->assertNull($DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));

        $issues->mark_student_email_failed($issueid);
        $this->assertEquals(0, (int)$DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));
    }

    /**
     * Verifies certificate retrieval and element presence checks.
     */
    public function test_certificate_repository_gets_and_checks_elements(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        $templateservice = template_service::create();
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = $templateservice->add_page($template);

        $repository = new certificate_repository();
        $record = $repository->get_for_processing((int)$customcert->id);
        $this->assertNotNull($record);
        $this->assertEquals($customcert->id, (int)$record->id);
        $this->assertEquals(0, $repository->has_elements((int)$record->contextid));

        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'Y']);
        $this->assertEquals(1, $repository->has_elements((int)$record->contextid));
    }

    /**
     * Ensures get_by_template_id_or_fail() returns the record when it exists.
     */
    public function test_get_by_template_id_or_fail_returns_record(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repository = new certificate_repository();
        $record = $repository->get_by_template_id_or_fail((int)$customcert->templateid);
        $this->assertEquals($customcert->id, (int)$record->id);
    }

    /**
     * Ensures get_by_template_id_or_fail() throws when no record exists.
     */
    public function test_get_by_template_id_or_fail_throws_when_missing(): void {
        $repository = new certificate_repository();
        $this->expectException(dml_missing_record_exception::class);
        $repository->get_by_template_id_or_fail(999999);
    }

    /**
     * Ensures get_by_page_id_or_fail() returns the page's certificate with its template's context id.
     */
    public function test_get_by_page_id_or_fail_returns_certificate_and_context(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $templaterecord = (new template_repository())->get_by_id_or_fail((int)$customcert->templateid);
        $pageid = template_service::create()->add_page(template::from_record($templaterecord));

        $record = (new certificate_repository())->get_by_page_id_or_fail($pageid);

        $this->assertEquals($customcert->id, (int)$record->id);
        $this->assertEquals($customcert->templateid, (int)$record->templateid);
        $this->assertEquals($customcert->verifyany, $record->verifyany);
        $this->assertEquals($templaterecord->contextid, (int)$record->contextid);
    }

    /**
     * Ensures get_by_page_id_or_fail() throws when the page does not exist.
     */
    public function test_get_by_page_id_or_fail_throws_for_missing_page(): void {
        $this->expectException(dml_missing_record_exception::class);
        (new certificate_repository())->get_by_page_id_or_fail(999999);
    }

    /**
     * Ensures get_by_page_id_or_fail() throws when the page's template has no certificate, e.g. a site template.
     */
    public function test_get_by_page_id_or_fail_throws_for_template_without_certificate(): void {
        $templateid = (new template_repository())->create((object)[
            'name' => 'Site template',
            'contextid' => \context_system::instance()->id,
        ]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail($templateid));
        $pageid = template_service::create()->add_page($template);

        $this->expectException(dml_missing_record_exception::class);
        (new certificate_repository())->get_by_page_id_or_fail($pageid);
    }

    /**
     * Ensures email repository can load certificate and issued user records.
     */
    public function test_issue_email_repository_loads_customcert_and_user(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);

        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);

        $templateservice = template_service::create();
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = $templateservice->add_page($template);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'Z']);

        $issuerepo = new issue_repository();
        $issueid = $issuerepo->create($customcert->id, $student->id);

        $emailrepo = new issue_email_repository();

        $loadedcert = $emailrepo->get_customcert_for_email($customcert->id);
        $this->assertNotNull($loadedcert);
        $this->assertEquals($customcert->id, (int)$loadedcert->id);
        $this->assertEquals($customcert->templateid, (int)$loadedcert->templateid);
        $this->assertEquals($course->id, (int)$loadedcert->courseid);

        $loadeduser = $emailrepo->get_user_for_issue($customcert->id, $issueid);
        $this->assertNotNull($loadeduser);
        $this->assertEquals($student->id, (int)$loadeduser->id);
        $this->assertEquals($issueid, (int)$loadeduser->issueid);
    }

    /**
     * Ensures get_by_id_or_fail throws when issue does not exist.
     */
    public function test_issue_repository_get_by_id_or_fail_throws_when_missing(): void {
        $this->expectException(dml_missing_record_exception::class);
        (new issue_repository())->get_by_id_or_fail(999999);
    }

    /**
     * Ensures get_by_id_or_fail returns the record when it exists.
     */
    public function test_issue_repository_get_by_id_or_fail_returns_record(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $issueid = $repo->create($customcert->id, $student->id);
        $record = $repo->get_by_id_or_fail($issueid);
        $this->assertEquals($issueid, (int)$record->id);
        $this->assertEquals($student->id, (int)$record->userid);
    }

    /**
     * Ensures find_by_id_for_user_certificate() only returns the issue for its own certificate and user.
     */
    public function test_issue_repository_find_by_id_for_user_certificate(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $otheruser = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->getDataGenerator()->enrol_user($otheruser->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $othercert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $issueid = $repo->create($customcert->id, $student->id);
        $repo->create($othercert->id, $student->id);
        $repo->create($customcert->id, $otheruser->id);

        $record = $repo->find_by_id_for_user_certificate($issueid, (int)$customcert->id, (int)$student->id);
        $this->assertNotNull($record);
        $this->assertEquals($issueid, (int)$record->id);

        $this->assertNull($repo->find_by_id_for_user_certificate($issueid, (int)$othercert->id, (int)$student->id));
        $this->assertNull($repo->find_by_id_for_user_certificate($issueid, (int)$customcert->id, (int)$otheruser->id));
        $this->assertNull($repo->find_by_id_for_user_certificate(999999, (int)$customcert->id, (int)$student->id));
    }

    /**
     * Ensures delete removes the issue record.
     */
    public function test_issue_repository_delete_removes_record(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $issueid = $repo->create($customcert->id, $student->id);
        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
        $repo->delete($issueid);
        $this->assertFalse($DB->record_exists('customcert_issues', ['id' => $issueid]));
    }

    /**
     * Ensures list_by_user_certificate returns all issues for a user/certificate pair.
     */
    public function test_issue_repository_list_by_user_certificate(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $issueid = $repo->create($customcert->id, $student->id);
        $list = $repo->list_by_user_certificate($customcert->id, $student->id);
        $this->assertCount(1, $list);
        $this->assertArrayHasKey($issueid, $list);
    }

    /**
     * Ensures exists_for_user returns correct boolean.
     */
    public function test_issue_repository_exists_for_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $this->assertFalse($repo->exists_for_user($customcert->id, $student->id));
        $repo->create($customcert->id, $student->id);
        $this->assertTrue($repo->exists_for_user($customcert->id, $student->id));
    }

    /**
     * Ensures list_by_certificate returns all issues for a certificate.
     */
    public function test_issue_repository_list_by_certificate(): void {
        $course = $this->getDataGenerator()->create_course();
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id);
        $this->getDataGenerator()->enrol_user($student2->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $repo->create($customcert->id, $student1->id);
        $repo->create($customcert->id, $student2->id);
        $list = $repo->list_by_certificate($customcert->id);
        $this->assertCount(2, $list);
    }

    /**
     * Ensures delete_by_certificate removes all issues for a certificate.
     */
    public function test_issue_repository_delete_by_certificate(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $repo->create($customcert->id, $student->id);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $repo->delete_by_certificate($customcert->id);
        $this->assertEquals(0, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * Ensures delete_by_course removes all issues for all certificates in a course.
     */
    public function test_issue_repository_delete_by_course(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $cert1 = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cert2 = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $repo = new issue_repository();
        $repo->create($cert1->id, $student->id);
        $repo->create($cert2->id, $student->id);
        $this->assertEquals(2, $DB->count_records('customcert_issues'));
        $repo->delete_by_course($course->id);
        $this->assertEquals(0, $DB->count_records('customcert_issues'));
    }

    /**
     * Ensures template_repository::get_by_id returns null when not found and the record when found.
     */
    public function test_template_repository_get_by_id(): void {
        $repo = new template_repository();
        $this->assertNull($repo->get_by_id(999999));
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $record = $repo->get_by_id((int)$customcert->templateid);
        $this->assertNotNull($record);
        $this->assertEquals($customcert->templateid, (int)$record->id);
    }

    /**
     * Email repository should return null for missing records.
     */
    public function test_issue_email_repository_handles_missing_records(): void {
        $emailrepo = new issue_email_repository();
        $this->assertNull($emailrepo->get_customcert_for_email(123456));
        $this->assertNull($emailrepo->get_user_for_issue(123456, 789));
    }

    /**
     * delete_for_certificate deletes the issue when it belongs to the certificate.
     */
    public function test_delete_for_certificate_deletes_matching_issue(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $repo = new issue_repository();
        $issueid = $repo->create((int)$customcert->id, (int)$user->id);
        $repo->delete_for_certificate($issueid, (int)$customcert->id);
        $this->assertFalse($DB->record_exists('customcert_issues', ['id' => $issueid]));
    }

    /**
     * delete_for_certificate throws an exception when the issue does not belong to the certificate.
     */
    public function test_delete_for_certificate_throws_for_wrong_certificate(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $other = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $repo = new issue_repository();
        $issueid = $repo->create((int)$customcert->id, (int)$user->id);
        $this->expectException(moodle_exception::class);
        $repo->delete_for_certificate($issueid, (int)$other->id);
    }

    /**
     * get_issues returns issued users for a certificate.
     */
    public function test_get_issues_returns_issued_users(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id);
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $repo = new issue_repository();
        $repo->create((int)$customcert->id, (int)$user1->id);
        $repo->create((int)$customcert->id, (int)$user2->id);
        $issues = $repo->get_issues((int)$customcert->id, $cm, 0, 0);
        $this->assertCount(2, $issues);
    }

    /**
     * get_number_of_issues returns the correct count.
     */
    public function test_get_number_of_issues_returns_correct_count(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id);
        $user = $this->getDataGenerator()->create_user();
        $repo = new issue_repository();
        $this->assertSame(0, $repo->get_number_of_issues((int)$customcert->id, $cm));
        $repo->create((int)$customcert->id, (int)$user->id);
        $this->assertSame(1, $repo->get_number_of_issues((int)$customcert->id, $cm));
    }

    /**
     * Create a certificate with an issue for each given user name.
     *
     * @param array $names list of [firstname, lastname, extra user fields]
     * @param array $courseoptions extra course options
     * @return array [course, cm, users]
     */
    private function create_searchable_issues(array $names, array $courseoptions = []): array {
        $course = $this->getDataGenerator()->create_course($courseoptions);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id);
        $repo = new issue_repository();
        $users = [];
        foreach ($names as $name) {
            $user = $this->getDataGenerator()->create_user([
                'firstname' => $name[0],
                'lastname' => $name[1],
            ] + ($name[2] ?? []));
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            $repo->create((int) $customcert->id, (int) $user->id);
            $users[$name[0] . ' ' . $name[1]] = $user;
        }
        return [$course, $cm, $users];
    }

    /**
     * Run a search and check that the listing and the count agree.
     *
     * @param issue_repository $repo
     * @param stdClass $cm
     * @param string $search
     * @return string[] the matching full names, sorted
     */
    private function search_names(issue_repository $repo, stdClass $cm, string $search): array {
        $issues = $repo->get_issues((int) $cm->instance, $cm, 0, 0, '', null, $search);
        $this->assertSame(count($issues), $repo->get_number_of_issues((int) $cm->instance, $cm, $search));
        $names = array_map(static fn($user) => $user->firstname . ' ' . $user->lastname, $issues);
        sort($names);
        return array_values($names);
    }

    /**
     * Searching matches first, last and full names, partially and case-insensitively.
     */
    public function test_search_matches_names(): void {
        $this->setAdminUser();
        [, $cm] = $this->create_searchable_issues([['Alice', 'Smith'], ['Bob', 'Jones'], ['Carol', 'Smithers']]);
        $repo = new issue_repository();

        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, 'alice'));
        $this->assertSame(['Alice Smith', 'Carol Smithers'], $this->search_names($repo, $cm, 'SMITH'));
        $this->assertSame(['Bob Jones'], $this->search_names($repo, $cm, 'ob jon'));
        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, 'Alice Smith'));
        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, 'Smith Alice'));
        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, '  alice  '));
        $this->assertSame([], $this->search_names($repo, $cm, 'nomatch'));
    }

    /**
     * Blank search terms behave like no search.
     */
    public function test_blank_search_returns_everything(): void {
        $this->setAdminUser();
        [, $cm] = $this->create_searchable_issues([['Alice', 'Smith'], ['Bob', 'Jones']]);
        $repo = new issue_repository();

        $all = $this->search_names($repo, $cm, '');
        $this->assertCount(2, $all);
        $this->assertSame($all, $this->search_names($repo, $cm, "  \t "));
        $this->assertSame(2, $repo->get_number_of_issues((int) $cm->instance, $cm));
    }

    /**
     * Apostrophes, hyphens and non-ASCII characters are matched, and LIKE wildcards are literal.
     */
    public function test_search_special_characters(): void {
        $this->setAdminUser();
        [, $cm] = $this->create_searchable_issues([
            ['Sean', "O'Brien"],
            ['Anne', 'Smith-Jones'],
            ['Zoë', 'Müller'],
            ['Pat', '100%_Done'],
            ['Other', 'Person'],
        ]);
        $repo = new issue_repository();

        $this->assertSame(["Sean O'Brien"], $this->search_names($repo, $cm, "o'bri"));
        $this->assertSame(['Anne Smith-Jones'], $this->search_names($repo, $cm, 'smith-j'));
        $this->assertSame(['Zoë Müller'], $this->search_names($repo, $cm, 'zoë'));
        $this->assertSame(['Zoë Müller'], $this->search_names($repo, $cm, 'MÜLLER'));
        $this->assertSame(['Pat 100%_Done'], $this->search_names($repo, $cm, '%'));
        $this->assertSame(['Pat 100%_Done'], $this->search_names($repo, $cm, '0%_D'));
        $this->assertSame(['Pat 100%_Done'], $this->search_names($repo, $cm, '_'));
        $this->assertSame([], $this->search_names($repo, $cm, '\\'));
        $this->assertSame([], $this->search_names($repo, $cm, "' OR '1'='1"));
    }

    /**
     * The search is applied before pagination and works together with sorting.
     */
    public function test_search_with_pagination_and_sorting(): void {
        $this->setAdminUser();
        [, $cm] = $this->create_searchable_issues([
            ['Anna', 'Match'], ['Ben', 'Match'], ['Cara', 'Match'], ['Dan', 'Other'],
        ]);
        $repo = new issue_repository();

        $this->assertSame(3, $repo->get_number_of_issues((int) $cm->instance, $cm, 'match'));

        $page1 = $repo->get_issues((int) $cm->instance, $cm, 0, 2, 'u.firstname DESC', null, 'match');
        $page2 = $repo->get_issues((int) $cm->instance, $cm, 2, 2, 'u.firstname DESC', null, 'match');
        $this->assertSame(['Cara', 'Ben'], array_values(array_map(static fn($u) => $u->firstname, $page1)));
        $this->assertSame(['Anna'], array_values(array_map(static fn($u) => $u->firstname, $page2)));
    }

    /**
     * Identity fields are only searched when the viewer is allowed to see them.
     */
    public function test_search_identity_fields_respect_visibility(): void {
        global $DB;

        set_config('showuseridentity', 'email,idnumber');
        [$course, $cm] = $this->create_searchable_issues([
            ['Alice', 'Smith', ['email' => 'alice.hidden@example.com', 'idnumber' => 'ID-4242']],
            ['Bob', 'Jones', ['email' => 'bob@example.com', 'idnumber' => 'ID-1']],
        ]);
        $repo = new issue_repository();

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, 'alice.hidden'));
        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, 'ID-4242'));

        // Remove the right to see identity fields: the same searches must no longer match.
        $teacherrole = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability(
            'moodle/site:viewuseridentity',
            CAP_PROHIBIT,
            $teacherrole,
            \context_module::instance($cm->id)->id,
            true
        );
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertSame([], $this->search_names($repo, $cm, 'alice.hidden'));
        $this->assertSame([], $this->search_names($repo, $cm, 'ID-4242'));
        $this->assertSame(['Alice Smith'], $this->search_names($repo, $cm, 'Alice'));
    }

    /**
     * Searching never reveals recipients outside the viewer's separate group.
     */
    public function test_search_respects_separate_groups(): void {
        [$course, $cm, $users] = $this->create_searchable_issues(
            [['Alice', 'Insider'], ['Bob', 'Outsider']],
            ['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]
        );
        $group1 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $group2 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group1->id, 'userid' => $users['Alice Insider']->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group2->id, 'userid' => $users['Bob Outsider']->id]);

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $group1->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);
        groups_get_activity_group($cm, true);

        $repo = new issue_repository();
        $this->assertSame(['Alice Insider'], $this->search_names($repo, $cm, 'alice'));
        $this->assertSame([], $this->search_names($repo, $cm, 'outsider'));
        $this->assertSame(['Alice Insider'], $this->search_names($repo, $cm, 'i'));
    }

    /**
     * get_number_of_certificates_for_user returns the correct count.
     */
    public function test_get_number_of_certificates_for_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $issuerepo = new issue_repository();
        $certrepo = new certificate_repository();
        $this->assertSame(0, $certrepo->get_number_of_certificates_for_user((int)$user->id));
        $issuerepo->create((int)$customcert->id, (int)$user->id);
        $this->assertSame(1, $certrepo->get_number_of_certificates_for_user((int)$user->id));
    }

    /**
     * In separate groups mode, a viewer without accessallgroups and no selected current group
     * sees no issues, and get_conditional_issues_sql() reflects the same restriction.
     */
    public function test_group_restrictions_hide_issues_without_accessallgroups(): void {
        $course = $this->getDataGenerator()->create_course([
            'groupmode' => SEPARATEGROUPS,
            'groupmodeforce' => 1,
        ]);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id);

        $student = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');

        $repo = new issue_repository();
        $repo->create((int) $customcert->id, (int) $student->id);
        $repo->create((int) $customcert->id, (int) $other->id);

        $this->setUser($student);

        $this->assertSame(0, $repo->get_number_of_issues((int) $customcert->id, $cm));
        $this->assertCount(0, $repo->get_issues((int) $customcert->id, $cm, 0, 0));

        // No current group selected and no accessallgroups: restriction collapses to empty.
        [$sql, $params] = $repo->get_conditional_issues_sql($cm);
        $this->assertSame('', $sql);
        $this->assertSame([], $params);
    }

    /**
     * A viewer who can access all groups (e.g. an admin) sees every issue regardless of the
     * course's separate-groups configuration.
     */
    public function test_group_restrictions_do_not_apply_with_accessallgroups(): void {
        $course = $this->getDataGenerator()->create_course([
            'groupmode' => SEPARATEGROUPS,
            'groupmodeforce' => 1,
        ]);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id);

        $student = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');

        $repo = new issue_repository();
        $repo->create((int) $customcert->id, (int) $student->id);
        $repo->create((int) $customcert->id, (int) $other->id);

        $this->setAdminUser();

        $this->assertSame(2, $repo->get_number_of_issues((int) $customcert->id, $cm));
    }

    /**
     * get_certificates_for_user returns the certificates issued to a user.
     */
    public function test_get_certificates_for_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $issuerepo = new issue_repository();
        $certrepo = new certificate_repository();
        $issuerepo->create((int)$customcert->id, (int)$user->id);
        $certs = $certrepo->get_certificates_for_user((int)$user->id, 0, 0);
        $this->assertCount(1, $certs);
        $cert = reset($certs);
        $this->assertEquals($customcert->id, $cert->id);
        $this->assertEquals($course->fullname, $cert->coursename);
    }

    /**
     * The upgrade step that introduced studentemailed must leave pre-existing issues NULL
     * (legacy/unknown), never 0. Drops the column to simulate a site upgrading from before it
     * existed, then re-runs the upgrade step against a table that already has data.
     */
    public function test_upgrade_leaves_historical_issues_studentemailed_null(): void {
        global $DB, $CFG;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $issueid = (new issue_repository())->create($customcert->id, $student->id);
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $issueid]);

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('customcert_issues');
        $field = new \xmldb_field('studentemailed');
        $dbman->drop_field($table, $field);

        // Upgrade_mod_savepoint() refuses to "advance" to a version that isn't strictly greater
        // than what's on record, so roll the stored plugin version back to simulate a site that
        // is genuinely upgrading from before this field existed.
        set_config('version', 2026060501, 'mod_customcert');

        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/customcert/db/upgrade.php');
        xmldb_customcert_upgrade(2026060501);

        $this->assertTrue($dbman->field_exists($table, new \xmldb_field('studentemailed')));
        $this->assertNull($DB->get_field('customcert_issues', 'studentemailed', ['id' => $issueid]));
        // The pre-existing 'emailed' processing marker is untouched by this upgrade step.
        $this->assertEquals(1, (int)$DB->get_field('customcert_issues', 'emailed', ['id' => $issueid]));
    }

    /**
     * The upgrade step that introduced issueautomatically must default existing certificates to
     * 0 (disabled), preserving the #672 behaviour for sites that have not opted in.
     */
    public function test_upgrade_defaults_issueautomatically_to_disabled(): void {
        global $DB, $CFG;

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('customcert');
        $field = new \xmldb_field('issueautomatically');
        $dbman->drop_field($table, $field);

        // Upgrade_mod_savepoint() refuses to "advance" to a version that isn't strictly greater
        // than what's on record, so roll the stored plugin version back to simulate a site that
        // is genuinely upgrading from before this field existed.
        set_config('version', 2026060502, 'mod_customcert');

        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/customcert/db/upgrade.php');
        xmldb_customcert_upgrade(2026060502);

        $this->assertTrue($dbman->field_exists($table, new \xmldb_field('issueautomatically')));
        $this->assertEquals(0, (int)$DB->get_field('customcert', 'issueautomatically', ['id' => $customcert->id]));
    }
}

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

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use core\task\manager;
use mod_customcert\service\certificate_issuer_service;
use mod_customcert\service\certificate_repository;
use mod_customcert\task\email_certificate_task;
use mod_customcert\task\issue_certificates_task;
use stdClass;

/**
 * Tests that the scheduled task issues certificates automatically when no email recipients are configured (#1192).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_repository::class, 'list_for_issuance_run')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issuer_service::class, 'process_email_issuance_run')]
final class automatic_issuance_without_email_test extends advanced_testcase {
    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();

        set_config('certificateexecutionperiod', 0, 'customcert');
        set_config('certificatesperrun', 100, 'customcert');
        set_config('certificate_offset', 0, 'customcert');
        set_config('useadhoc', 0, 'customcert');
    }

    /**
     * Create a certificate with one element and one enrolled student.
     *
     * @param array $options Module options.
     * @return array [customcert, student]
     */
    private function create_certificate(array $options): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id] + $options);
        $pageid = $DB->insert_record('customcert_pages', (object)[
            'templateid' => $customcert->templateid,
            'width' => 210,
            'height' => 297,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        return [$customcert, $student];
    }

    /**
     * Run the task, returning the emails and certificate notifications sent.
     *
     * @param int $runs Number of consecutive runs.
     * @return array [emails, notifications]
     */
    private function run_task(int $runs = 1): array {
        $emailsink = $this->redirectEmails();
        $messagesink = $this->redirectMessages();
        for ($i = 0; $i < $runs; $i++) {
            set_config('certificate_offset', 0, 'customcert');
            (new issue_certificates_task())->execute();
        }
        $emails = $emailsink->get_messages();
        $notifications = array_values(array_filter(
            $messagesink->get_messages(),
            static fn(stdClass $m): bool => $m->eventtype === 'certificateissued'
        ));
        $emailsink->close();
        $messagesink->close();

        return [$emails, $notifications];
    }

    /**
     * Automatic issuance with no email recipients and no notifications issues once and does nothing else.
     */
    public function test_auto_issue_without_emails_or_notifications(): void {
        global $DB;

        set_config('useadhoc', 1, 'customcert');
        [$customcert, $student] = $this->create_certificate(['issueautomatically' => 1]);

        [$emails, $notifications] = $this->run_task(2);

        $issues = $DB->get_records('customcert_issues', ['customcertid' => $customcert->id]);
        $this->assertCount(1, $issues);
        $issue = reset($issues);
        $this->assertEquals($student->id, $issue->userid);
        $this->assertCount(0, $emails);
        $this->assertCount(0, $notifications);
        $this->assertCount(0, manager::get_adhoc_tasks(email_certificate_task::class));
        // Email state is untouched, so it stays retryable.
        $this->assertEquals(0, $issue->emailed);
        $this->assertEquals(0, $issue->studentemailed);
    }

    /**
     * Automatic issuance with notifications but no email recipients issues and notifies exactly once.
     */
    public function test_auto_issue_with_notification_without_email_recipients(): void {
        global $DB;

        set_config('useadhoc', 1, 'customcert');
        [$customcert, $student] = $this->create_certificate(['issueautomatically' => 1, 'notifystudents' => 1]);

        [$emails, $notifications] = $this->run_task(3);

        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertCount(1, $notifications);
        $this->assertEquals($student->id, $notifications[0]->useridto);
        $this->assertCount(0, $emails);
        $this->assertCount(0, manager::get_adhoc_tasks(email_certificate_task::class));
    }

    /**
     * Notifications alone do not trigger automatic issuance.
     */
    public function test_notification_setting_alone_does_not_issue(): void {
        global $DB;

        [$customcert] = $this->create_certificate(['notifystudents' => 1]);

        [$emails, $notifications] = $this->run_task();

        $this->assertEquals(0, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertCount(0, $notifications);
        $this->assertCount(0, $emails);
    }

    /**
     * Enabling email after issue-only issuance still emails the student, without notifying again.
     */
    public function test_enabling_email_later_emails_existing_issue(): void {
        global $DB;

        [$customcert, $student] = $this->create_certificate(['issueautomatically' => 1, 'notifystudents' => 1]);
        $this->run_task();
        $DB->set_field('customcert', 'emailstudents', 1, ['id' => $customcert->id]);

        [$emails, $notifications] = $this->run_task();

        $this->assertCount(1, $emails);
        $this->assertEquals($student->email, reset($emails)->to);
        $this->assertCount(0, $notifications);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $issue = $DB->get_record('customcert_issues', ['customcertid' => $customcert->id], '*', MUST_EXIST);
        $this->assertEquals(1, $issue->studentemailed);
    }

    /**
     * Enabling teacher and external recipients after issue-only issuance emails the existing issue once,
     * without creating another issue or notifying the student again.
     */
    public function test_enabling_teacher_and_other_recipients_later_emails_existing_issue(): void {
        global $DB;

        [$customcert, $student] = $this->create_certificate(['issueautomatically' => 1, 'notifystudents' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol(
            get_course($customcert->course),
            'editingteacher'
        );
        $this->run_task();
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));

        $DB->set_field('customcert', 'emailteachers', 1, ['id' => $customcert->id]);
        $DB->set_field('customcert', 'emailothers', 'other@example.com', ['id' => $customcert->id]);

        [$emails, $notifications] = $this->run_task(2);

        $recipients = array_map(static fn(stdClass $m): string => $m->to, $emails);
        sort($recipients);
        $this->assertEquals(['other@example.com', $teacher->email], $recipients);
        $this->assertCount(0, $notifications);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $issue = $DB->get_record('customcert_issues', ['customcertid' => $customcert->id], '*', MUST_EXIST);
        $this->assertEquals($student->id, $issue->userid);
        $this->assertEquals(1, $issue->emailed);
    }

    /**
     * Email-driven issuance is unaffected: students are issued and emailed, and notified once if enabled.
     */
    public function test_email_driven_issuance_unaffected(): void {
        global $DB;

        [$customcert, $student] = $this->create_certificate(['emailstudents' => 1, 'notifystudents' => 1]);

        [$emails, $notifications] = $this->run_task(2);

        $this->assertCount(1, $emails);
        $this->assertCount(1, $notifications);
        $issue = $DB->get_record('customcert_issues', ['customcertid' => $customcert->id], '*', MUST_EXIST);
        $this->assertEquals($student->id, $issue->userid);
        $this->assertEquals(1, $issue->emailed);
        $this->assertEquals(1, $issue->studentemailed);
    }

    /**
     * Hidden activities are still skipped for issue-only automatic issuance.
     */
    public function test_hidden_activity_still_skipped(): void {
        global $DB;

        [$customcert] = $this->create_certificate(['issueautomatically' => 1]);
        set_coursemodule_visible($customcert->cmid, 0);

        $this->run_task();

        $this->assertEquals(0, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
    }
}

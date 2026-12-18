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
use completion_info;
use core\task\manager;
use mod_customcert\service\certificate_email_service;
use mod_customcert\task\email_certificate_task;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Tests that certificate PDFs are only generated for emails when a recipient still needs delivery (#1242).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_email_service::class, 'send_issue')]
final class certificate_email_generation_test extends advanced_testcase {
    #[\Override]
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
    }

    /**
     * Create a certificate with one element in a new course.
     *
     * @param array $options Module options.
     * @return array [customcert, course]
     */
    private function create_certificate(array $options): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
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

        return [$customcert, $course];
    }

    /**
     * Insert an issue directly, as an earlier run or another process would have.
     *
     * @param int $customcertid
     * @param int $userid
     * @param int $emailed
     * @param int|null $studentemailed
     * @return int
     */
    private static function insert_issue(int $customcertid, int $userid, int $emailed, ?int $studentemailed): int {
        global $DB;

        return (int)$DB->insert_record('customcert_issues', (object)[
            'customcertid' => $customcertid,
            'userid' => $userid,
            'code' => random_string(10),
            'emailed' => $emailed,
            'studentemailed' => $studentemailed,
            'timecreated' => time(),
        ]);
    }

    /**
     * Send an issue directly or through an ad hoc task, returning the recipients emailed.
     *
     * @param int $customcertid
     * @param int $issueid
     * @param bool $useadhoc
     * @return string[]
     */
    private function send(int $customcertid, int $issueid, bool $useadhoc): array {
        $sink = $this->redirectEmails();
        if ($useadhoc) {
            $task = new email_certificate_task();
            $task->set_custom_data((object)['issueid' => $issueid, 'customcertid' => $customcertid]);
            manager::queue_adhoc_task($task);
            $this->runAdhocTasks(email_certificate_task::class);
        } else {
            certificate_email_service::create()->send_issue($customcertid, $issueid);
        }
        $recipients = array_map(fn($email) => $email->to, $sink->get_messages());
        $sink->close();
        sort($recipients);

        return $recipients;
    }

    /**
     * Count the temporary email attachments written.
     *
     * @return int
     */
    private function count_attachments(): int {
        global $CFG;

        return count(glob($CFG->tempdir . '/certificate/attachment/*.pdf') ?: []);
    }

    /**
     * Count the stored certificate PDFs.
     *
     * @return int
     */
    private function count_stored_files(): int {
        global $DB;

        return $DB->count_records('files', [
            'component' => 'mod_customcert',
            'filearea' => 'issues',
            'filename' => 'certificate.pdf',
        ]);
    }

    /**
     * Get a field of an issue.
     *
     * @param int $issueid
     * @param string $field
     * @return mixed
     */
    private function get_issue_field(int $issueid, string $field) {
        global $DB;

        $value = $DB->get_field('customcert_issues', $field, ['id' => $issueid], MUST_EXIST);

        return $value === null ? null : (int)$value;
    }

    /**
     * Email states of an issue and a duplicate of it, with the recipient groups still needing delivery.
     *
     * @return array
     */
    public static function email_state_provider(): array {
        $cases = [
            // No recipient group needs delivery.
            'Processed issue' => [[1, 1], null, false, false],
            'Processed legacy issue' => [[1, null], null, false, false],
            'Processed issue, student email failed, student emailed duplicate' => [[1, 0], [1, 1], false, false],
            'Unprocessed issue, processed duplicate' => [[0, 0], [1, 1], false, false],
            'Unprocessed issue, processed legacy duplicate' => [[0, null], [1, null], false, false],
            // Some recipient groups need delivery.
            'Unprocessed issue' => [[0, 0], null, true, true],
            'Unprocessed issue, student email failed duplicate' => [[0, 0], [1, 0], true, false],
            'Unprocessed issue, unprocessed student emailed duplicate' => [[0, 0], [0, 1], false, true],
            'Student email retry' => [[1, 0], null, true, false],
        ];

        $data = [];
        foreach ($cases as $name => $case) {
            foreach ([false, true] as $keeplocalcopy) {
                foreach ([false, true] as $useadhoc) {
                    $suffix = ($keeplocalcopy ? 'kept copy' : 'no kept copy') . ', ' . ($useadhoc ? 'ad hoc' : 'direct');
                    $data["$name, $suffix"] = array_merge($case, [$keeplocalcopy, $useadhoc]);
                }
            }
        }

        return $data;
    }

    /**
     * The PDF is only generated, and kept, when a recipient group still needs the certificate emailed.
     *
     * @param array $issuestate [emailed, studentemailed] of the issue sent
     * @param array|null $duplicatestate [emailed, studentemailed] of a duplicate issue, or null for none
     * @param bool $emailstudent Whether the student is emailed
     * @param bool $emailothers Whether teachers and other recipients are emailed
     * @param bool $keeplocalcopy Whether the activity keeps copies of generated certificates
     * @param bool $useadhoc Whether the email is sent by an ad hoc task
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('email_state_provider')]
    public function test_pdf_only_generated_when_delivery_needed(
        array $issuestate,
        ?array $duplicatestate,
        bool $emailstudent,
        bool $emailothers,
        bool $keeplocalcopy,
        bool $useadhoc
    ): void {
        [$customcert, $course] = $this->create_certificate([
            'emailstudents' => 1,
            'emailteachers' => 1,
            'emailothers' => 'other@example.com',
            'keeplocalcopy' => (int)$keeplocalcopy,
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id, ...$issuestate);
        if ($duplicatestate) {
            self::insert_issue((int)$customcert->id, (int)$student->id, ...$duplicatestate);
        }
        $attachments = $this->count_attachments();

        $recipients = $this->send((int)$customcert->id, $issueid, $useadhoc);

        $expected = array_merge(
            $emailstudent ? [$student->email] : [],
            $emailothers ? [$teacher->email, 'other@example.com'] : []
        );
        sort($expected);
        $this->assertEquals($expected, $recipients);
        $delivered = $emailstudent || $emailothers;
        $this->assertEquals($delivered ? 1 : 0, $this->count_attachments() - $attachments);
        $this->assertEquals($delivered && $keeplocalcopy ? 1 : 0, $this->count_stored_files());
        $this->assertSame(1, $this->get_issue_field($issueid, 'emailed'));
        $this->assertSame($emailstudent ? 1 : $issuestate[1], $this->get_issue_field($issueid, 'studentemailed'));
    }

    /**
     * A failed student email is retried with a generated attachment, and is marked failed again when it fails.
     */
    public function test_failed_student_email_retry_still_generates_pdf(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'keeplocalcopy' => 1]);
        // A student without an email address cannot be emailed.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', ['email' => '']);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id, 1, 0);
        $attachments = $this->count_attachments();

        $this->assertEquals([], $this->send((int)$customcert->id, $issueid, false));
        $this->assertDebuggingCalled();

        $this->assertEquals(1, $this->count_attachments() - $attachments);
        $this->assertEquals(1, $this->count_stored_files());
        $this->assertSame(0, $this->get_issue_field($issueid, 'studentemailed'));
    }

    /**
     * Skipping generation leaves an existing stored copy untouched.
     */
    public function test_existing_stored_copy_is_kept_when_no_delivery_needed(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'keeplocalcopy' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id, 0, 0);

        $this->assertEquals([$student->email], $this->send((int)$customcert->id, $issueid, false));
        $files = get_file_storage()->get_area_files(
            \context_module::instance($customcert->cmid)->id,
            'mod_customcert',
            'issues',
            $issueid,
            'id',
            false
        );
        $this->assertCount(1, $files);
        $stored = reset($files);
        $attachments = $this->count_attachments();

        $this->assertEquals([], $this->send((int)$customcert->id, $issueid, true));

        $this->assertEquals(0, $this->count_attachments() - $attachments);
        $this->assertEquals(1, $this->count_stored_files());
        $this->assertTrue(get_file_storage()->get_file_by_id($stored->get_id())->compare_to_string($stored->get_content()));
    }

    /**
     * Completion is still reevaluated when no recipient group needs delivery.
     */
    public function test_completion_reevaluated_when_no_delivery_needed(): void {
        global $CFG, $DB, $USER;

        $CFG->enablecompletion = true;
        [$customcert, $course] = $this->create_certificate([
            'emailstudents' => 1,
            'completionemailed' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id, 0, 0);

        $cm = $DB->get_record('course_modules', ['id' => $customcert->cmid]);
        $completioninfo = new completion_info($course);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completioninfo->get_data($cm, false, $student->id)->completionstate);

        // Another process emailed the student for a duplicate issue without updating completion.
        self::insert_issue((int)$customcert->id, (int)$student->id, 1, 1);
        $attachments = $this->count_attachments();

        $this->setAdminUser();
        $eventsink = $this->redirectEvents();
        $this->assertEquals([], $this->send((int)$customcert->id, $issueid, false));
        $events = array_values(array_filter(
            $eventsink->get_events(),
            fn($event) => $event instanceof \core\event\course_module_completion_updated
        ));
        $eventsink->close();

        $this->assertEquals(0, $this->count_attachments() - $attachments);
        $this->assertSame(1, $this->get_issue_field($issueid, 'emailed'));
        $this->assertEquals(COMPLETION_COMPLETE, $completioninfo->get_data($cm, false, $student->id)->completionstate);
        // The completion change is attributed to the recipient, as when they are emailed.
        $this->assertCount(1, $events);
        $this->assertEquals($student->id, $events[0]->userid);
        $this->assertEquals($student->id, $events[0]->relateduserid);
        $this->assertEquals(get_admin()->id, $USER->id);
    }
}

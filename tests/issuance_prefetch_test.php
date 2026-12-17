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
use mod_customcert\event\issue_created;
use mod_customcert\service\certificate_email_service;
use mod_customcert\service\certificate_issuer_service;
use mod_customcert\service\certificate_storage_service;
use mod_customcert\service\issue_repository;
use mod_customcert\task\email_certificate_task;
use mod_customcert\task\issue_certificates_task;
use stdClass;

/**
 * Tests for prefetching existing issues during scheduled certificate issuance (#1193).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(certificate_issuer_service::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'list_by_certificate_and_users')]
final class issuance_prefetch_test extends advanced_testcase {
    /** @var int[] Users another process issues and emails when the first issue of a run is created. */
    private static array $otherprocessusers = [];

    /** @var int Certificate the other process works on. */
    private static int $otherprocesscertid = 0;

    /** @var int Issue another process emails when the first issue of a run is created. */
    private static int $otherprocessissueid = 0;

    #[\Override]
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();

        set_config('certificateexecutionperiod', 0, 'customcert');
        set_config('certificatesperrun', 100, 'customcert');
        set_config('certificate_lastid', 0, 'customcert');
        set_config('useadhoc', 0, 'customcert');
        self::$otherprocessusers = [];
        self::$otherprocesscertid = 0;
        self::$otherprocessissueid = 0;
    }

    /**
     * Create a certificate with one element in a new course.
     *
     * @param array $options Module options.
     * @return array [customcert, course]
     */
    private function create_certificate(array $options): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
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
     * Create and enrol a student, named so students are processed in creation order.
     *
     * @param stdClass $course
     * @return stdClass
     */
    private function create_student(stdClass $course): stdClass {
        static $sequence = 0;
        $sequence++;
        $name = 'Student' . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);

        return $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => $name, 'lastname' => $name]);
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
    private static function insert_issue(int $customcertid, int $userid, int $emailed = 0, ?int $studentemailed = 0): int {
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
     * Run the scheduled task, returning the emails sent.
     *
     * @param int $runs Number of consecutive runs.
     * @return array
     */
    private function run_task(int $runs = 1): array {
        $sink = $this->redirectEmails();
        for ($i = 0; $i < $runs; $i++) {
            set_config('certificate_lastid', 0, 'customcert');
            (new issue_certificates_task())->execute();
        }
        $emails = $sink->get_messages();
        $sink->close();

        return $emails;
    }

    /**
     * Get the issues of a certificate keyed by user id, failing on duplicates.
     *
     * @param int $customcertid
     * @return array
     */
    private function get_issues_by_user(int $customcertid): array {
        global $DB;

        $issues = [];
        foreach ($DB->get_records('customcert_issues', ['customcertid' => $customcertid], 'id') as $issue) {
            $this->assertArrayNotHasKey($issue->userid, $issues, "Duplicate issue for user {$issue->userid}");
            $issues[$issue->userid] = $issue;
        }

        return $issues;
    }

    /**
     * Get the recipients of the emails sent.
     *
     * @param array $emails
     * @return string[]
     */
    private function get_recipients(array $emails): array {
        $recipients = array_map(fn($email) => $email->to, $emails);
        sort($recipients);

        return $recipients;
    }

    /**
     * Simulate another process creating and emailing issues while the task is processing a certificate.
     *
     * Registered as an issue_created observer, so it runs after the task has prefetched the issues and created
     * the first one.
     *
     * @param issue_created $event
     * @return void
     */
    public static function simulate_other_process(issue_created $event): void {
        global $DB;

        $userids = self::$otherprocessusers;
        self::$otherprocessusers = [];
        foreach ($userids as $userid) {
            if ($userid === (int)$event->relateduserid) {
                continue;
            }
            $params = ['customcertid' => self::$otherprocesscertid, 'userid' => $userid];
            if ($DB->record_exists('customcert_issues', $params)) {
                $DB->set_field('customcert_issues', 'emailed', 1, $params);
                $DB->set_field('customcert_issues', 'studentemailed', 1, $params);
            } else {
                self::insert_issue(self::$otherprocesscertid, $userid, 1, 1);
            }
        }
    }

    /**
     * Simulate another process emailing one particular issue while the task is processing a certificate.
     *
     * @param issue_created $event
     * @return void
     */
    public static function simulate_other_process_emailing_issue(issue_created $event): void {
        global $DB;

        if (self::$otherprocessissueid) {
            $DB->update_record('customcert_issues', (object)['id' => self::$otherprocessissueid, 'emailed' => 1,
                'studentemailed' => 1]);
            self::$otherprocessissueid = 0;
        }
    }

    /**
     * Make simulate_other_process() run for the given users on the next issue created.
     *
     * @param int $customcertid
     * @param int[] $userids
     * @return void
     */
    private function other_process_on_next_issue(int $customcertid, array $userids): void {
        self::$otherprocesscertid = $customcertid;
        self::$otherprocessusers = $userids;
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\\' . issue_created::class,
            'callback' => [self::class, 'simulate_other_process'],
        ]]);
    }

    /**
     * Call a private method of the issuer service.
     *
     * @param string $method
     * @param mixed ...$args
     * @return mixed
     */
    private function call_service(string $method, ...$args) {
        $service = certificate_issuer_service::create();
        $reflection = new \ReflectionMethod($service, $method);

        return $reflection->invoke($service, ...$args);
    }

    /**
     * A mixture of existing and new issues is processed once, and repeated runs change nothing.
     */
    public function test_mixture_of_existing_and_new_issues(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1]);
        $existing = [];
        for ($i = 0; $i < 3; $i++) {
            $user = $this->create_student($course);
            $existing[$user->id] = self::insert_issue((int)$customcert->id, (int)$user->id);
        }
        $new = [];
        for ($i = 0; $i < 3; $i++) {
            $new[] = $this->create_student($course);
        }

        $emails = $this->run_task();

        $issues = $this->get_issues_by_user((int)$customcert->id);
        $this->assertCount(6, $issues);
        foreach ($existing as $userid => $issueid) {
            $this->assertEquals($issueid, $issues[$userid]->id);
        }
        foreach ($issues as $issue) {
            $this->assertEquals(1, $issue->emailed);
            $this->assertEquals(1, $issue->studentemailed);
        }
        $this->assertCount(6, $emails);

        $this->assertCount(0, $this->run_task(2));
        $this->assertCount(6, $this->get_issues_by_user((int)$customcert->id));
    }

    /**
     * A user prefetched without an issue, then issued and emailed by another process, is not issued or emailed again.
     */
    public function test_stale_prefetch_miss_does_not_duplicate_issue_or_email(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $first = $this->create_student($course);
        $second = $this->create_student($course);

        // Whichever user is issued first, the other is then issued and emailed elsewhere.
        $this->other_process_on_next_issue((int)$customcert->id, [(int)$first->id, (int)$second->id]);

        $emails = $this->run_task();

        $issues = $this->get_issues_by_user((int)$customcert->id);
        $this->assertCount(2, $issues);
        // Only the user issued by the task is emailed: once to the student, once to the teacher.
        $this->assertCount(2, $emails);
        $this->assertEmpty(self::$otherprocessusers);

        $this->assertCount(0, $this->run_task());
        $this->assertCount(2, $this->get_issues_by_user((int)$customcert->id));
    }

    /**
     * A prefetched issue that another process emails before the task reaches it is not emailed again.
     */
    public function test_stale_prefetched_email_flags_do_not_resend(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $first = $this->create_student($course);
        $second = $this->create_student($course);
        $secondissueid = self::insert_issue((int)$customcert->id, (int)$second->id);

        // Issuing the first user marks the second user's prefetched, unemailed issue as emailed elsewhere.
        $this->other_process_on_next_issue((int)$customcert->id, [(int)$second->id]);

        $emails = $this->run_task();

        $this->assertEmpty(self::$otherprocessusers);
        $issues = $this->get_issues_by_user((int)$customcert->id);
        $this->assertCount(2, $issues);
        $this->assertEquals($secondissueid, $issues[$second->id]->id);
        // Only the first user's certificate is emailed, to the student and the teacher.
        $this->assertCount(2, $emails);
        $this->assertContains($first->email, $this->get_recipients($emails));
        $this->assertNotContains($second->email, $this->get_recipients($emails));
    }

    /**
     * A queued email task for an issue emailed elsewhere in the meantime sends nothing.
     */
    public function test_stale_email_flags_with_adhoc_tasks(): void {
        global $DB;

        set_config('useadhoc', 1, 'customcert');
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->create_student($course);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id);

        $this->run_task();
        $this->assertCount(1, manager::get_adhoc_tasks(email_certificate_task::class));

        $DB->update_record('customcert_issues', (object)['id' => $issueid, 'emailed' => 1, 'studentemailed' => 1]);
        $sink = $this->redirectEmails();
        $this->runAdhocTasks(email_certificate_task::class);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Users missing from the prefetched issues, or prefetched without an issue, are checked before creating one.
     */
    public function test_incomplete_and_stale_prefetch_map(): void {
        global $DB;

        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1]);
        $customcertid = (int)$customcert->id;
        $missing = $this->create_student($course);
        $stale = $this->create_student($course);
        $none = $this->create_student($course);

        $map = $this->call_service('prefetch_existing_issues', $customcertid, [(int)$stale->id, (int)$none->id]);
        $this->assertSame([(int)$stale->id => null, (int)$none->id => null], $map);

        $missingissueid = self::insert_issue($customcertid, (int)$missing->id, 1, 0);
        $staleissueid = self::insert_issue($customcertid, (int)$stale->id, 1, 1);

        // A user missing from the map is looked up, whether or not issues are created automatically.
        foreach ([false, true] as $autoissue) {
            $issue = $this->call_service('resolve_issue', $customcertid, (int)$missing->id, $autoissue, $map);
            $this->assertEquals((object)['id' => $missingissueid, 'emailed' => 1, 'studentemailed' => 0], $issue);
        }

        // A stale miss is rechecked before creating an issue, so the existing one is used.
        $issue = $this->call_service('resolve_issue', $customcertid, (int)$stale->id, true, $map);
        $this->assertEquals((object)['id' => $staleissueid, 'emailed' => 1, 'studentemailed' => 1], $issue);

        // Without automatic issuance, a stale miss is also rechecked, so the issue is processed in this run.
        $issue = $this->call_service('resolve_issue', $customcertid, (int)$stale->id, false, $map);
        $this->assertEquals((object)['id' => $staleissueid, 'emailed' => 1, 'studentemailed' => 1], $issue);

        // A genuine miss creates one issue.
        $issue = $this->call_service('resolve_issue', $customcertid, (int)$none->id, true, $map);
        $this->assertEquals(0, $issue->emailed);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcertid, 'userid' => $none->id]));
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcertid, 'userid' => $stale->id]));
    }

    /**
     * Existing duplicate issues are kept, processed once and without debugging notices.
     */
    public function test_duplicate_issue_rows(): void {
        global $DB;

        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $customcertid = (int)$customcert->id;

        // Unprocessed duplicates: the earliest issue is emailed.
        $unprocessed = $this->create_student($course);
        $firstid = self::insert_issue($customcertid, (int)$unprocessed->id);
        $secondid = self::insert_issue($customcertid, (int)$unprocessed->id);

        // A processed duplicate with a failed student email: only the student email is retried.
        $retry = $this->create_student($course);
        $pendingid = self::insert_issue($customcertid, (int)$retry->id);
        $processedid = self::insert_issue($customcertid, (int)$retry->id, 1, 0);

        $this->assertEquals(
            (object)['id' => $processedid, 'emailed' => 1, 'studentemailed' => 0],
            $this->call_service('issue_if_needed', $customcertid, (int)$retry->id)
        );

        $emails = $this->run_task(2);
        $this->assertDebuggingNotCalled();

        $this->assertEquals(4, $DB->count_records('customcert_issues', ['customcertid' => $customcertid]));
        $this->assertEquals(1, $DB->get_field('customcert_issues', 'emailed', ['id' => $firstid]));
        $this->assertEquals(0, $DB->get_field('customcert_issues', 'emailed', ['id' => $secondid]));
        $this->assertEquals(1, $DB->get_field('customcert_issues', 'studentemailed', ['id' => $processedid]));
        $this->assertEquals(0, $DB->get_field('customcert_issues', 'emailed', ['id' => $pendingid]));
        // The unprocessed issue is emailed to the student and the teacher; the retry only to the student.
        $expected = [$teacher->email, $unprocessed->email, $retry->email];
        sort($expected);
        $this->assertEquals($expected, $this->get_recipients($emails));
    }

    /**
     * Duplicate issues already emailed are skipped without debugging notices or further emails.
     */
    public function test_duplicate_emailed_issue_rows(): void {
        global $DB;

        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->create_student($course);
        self::insert_issue((int)$customcert->id, (int)$student->id, 1, 1);
        self::insert_issue((int)$customcert->id, (int)$student->id, 1, null);
        $before = $DB->get_records('customcert_issues', ['customcertid' => $customcert->id]);

        $this->assertCount(0, $this->run_task(2));
        $this->assertDebuggingNotCalled();
        $this->assertEquals($before, $DB->get_records('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * Issue-only certificates issue new users without touching existing issues or their email state.
     */
    public function test_automatic_issuance_without_email_recipients(): void {
        [$customcert, $course] = $this->create_certificate(['issueautomatically' => 1]);
        $existing = $this->create_student($course);
        $existingissueid = self::insert_issue((int)$customcert->id, (int)$existing->id, 0, null);
        $new = $this->create_student($course);

        $this->assertCount(0, $this->run_task(2));

        $issues = $this->get_issues_by_user((int)$customcert->id);
        $this->assertCount(2, $issues);
        $this->assertEquals($existingissueid, $issues[$existing->id]->id);
        $this->assertNull($issues[$existing->id]->studentemailed);
        $this->assertEquals(0, $issues[$new->id]->emailed);
        $this->assertEquals(0, $issues[$new->id]->studentemailed);
        $this->assertCount(0, manager::get_adhoc_tasks(email_certificate_task::class));
    }

    /**
     * Without automatic issuance, only existing issues are emailed and no issues are created.
     */
    public function test_existing_issue_only_processing(): void {
        [$customcert, $course] = $this->create_certificate(['emailteachers' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $existing = $this->create_student($course);
        self::insert_issue((int)$customcert->id, (int)$existing->id);
        $this->create_student($course);

        $emails = $this->run_task(2);

        $issues = $this->get_issues_by_user((int)$customcert->id);
        $this->assertCount(1, $issues);
        $this->assertEquals(1, $issues[$existing->id]->emailed);
        $this->assertCount(1, $emails);
        $this->assertEquals($teacher->email, $emails[0]->to);
    }

    /**
     * Failed student emails (0) are retried without emailing teachers again; legacy NULL is not retried.
     */
    public function test_student_email_retry(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $retry = $this->create_student($course);
        $retryissueid = self::insert_issue((int)$customcert->id, (int)$retry->id, 1, 0);
        $legacy = $this->create_student($course);
        self::insert_issue((int)$customcert->id, (int)$legacy->id, 1, null);

        $emails = $this->run_task(2);

        $this->assertCount(1, $emails);
        $this->assertEquals($retry->email, $emails[0]->to);
        $issues = $this->get_issues_by_user((int)$customcert->id);
        $this->assertEquals($retryissueid, $issues[$retry->id]->id);
        $this->assertEquals(1, $issues[$retry->id]->studentemailed);
        $this->assertNull($issues[$legacy->id]->studentemailed);
    }

    /**
     * A prefetched issue is not emailed when another process has meanwhile emailed a duplicate issue of it.
     */
    public function test_duplicate_emailed_elsewhere_is_not_resent(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $first = $this->create_student($course);
        $second = $this->create_student($course);
        $selectedid = self::insert_issue((int)$customcert->id, (int)$second->id);
        self::$otherprocessissueid = self::insert_issue((int)$customcert->id, (int)$second->id);

        // Issuing the first user emails the duplicate issue that was not selected for the second user.
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\\' . issue_created::class,
            'callback' => [self::class, 'simulate_other_process_emailing_issue'],
        ]]);

        $emails = $this->run_task();

        $this->assertSame(0, self::$otherprocessissueid);
        // Only the first user's certificate is emailed, to the student and the teacher.
        $this->assertCount(2, $emails);
        $this->assertNotContains($second->email, $this->get_recipients($emails));
        $this->assertCount(0, $this->run_task());
        $this->assertEquals(1, $this->get_issue_field($selectedid, 'emailed'));
    }

    /**
     * A queued email for an issue whose duplicate was emailed in the meantime sends nothing.
     */
    public function test_duplicate_emailed_elsewhere_with_adhoc_tasks(): void {
        global $DB;

        set_config('useadhoc', 1, 'customcert');
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->create_student($course);
        self::insert_issue((int)$customcert->id, (int)$student->id);
        $duplicateid = self::insert_issue((int)$customcert->id, (int)$student->id);

        $this->run_task();
        $this->assertCount(1, manager::get_adhoc_tasks(email_certificate_task::class));

        $DB->update_record('customcert_issues', (object)['id' => $duplicateid, 'emailed' => 1, 'studentemailed' => 1]);
        $sink = $this->redirectEmails();
        $this->runAdhocTasks(email_certificate_task::class);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Each recipient group is skipped only when a duplicate issue shows that group was emailed.
     */
    public function test_duplicate_emailed_elsewhere_per_recipient_group(): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->create_student($course);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id);
        // Teachers were emailed for the duplicate, but its student email failed.
        self::insert_issue((int)$customcert->id, (int)$student->id, 1, 0);

        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $emails = $sink->get_messages();
        $sink->close();

        $this->assertEquals([$student->email], $this->get_recipients($emails));
        $this->assertEquals(1, $this->get_issue_field($issueid, 'emailed'));
        $this->assertEquals(1, $this->get_issue_field($issueid, 'studentemailed'));
    }

    /**
     * Email states of an issue and a duplicate of it, with the recipient groups emailed for the issue.
     *
     * A processed issue with a NULL studentemailed is a legacy issue whose student is treated as emailed, as in
     * list_emailed_users().
     *
     * @return array
     */
    public static function duplicate_email_state_provider(): array {
        $cases = [
            'Unprocessed legacy issue, no duplicate' => [[0, null], null, true, true],
            'Unprocessed issue, legacy processed duplicate' => [[0, null], [1, null], false, false],
            'Unprocessed issue, student emailed duplicate' => [[0, 0], [1, 1], false, false],
            'Unprocessed issue, student email failed duplicate' => [[0, null], [1, 0], true, false],
            'Unprocessed issue, unprocessed legacy duplicate' => [[0, null], [0, null], true, true],
            'Student email retry, no duplicate' => [[1, 0], null, true, false],
            'Student email retry, student email failed duplicate' => [[1, 0], [1, 0], true, false],
            'Student email retry, legacy processed duplicate' => [[1, 0], [1, null], false, false],
            'Legacy processed issue, unprocessed duplicate' => [[1, null], [0, 0], false, false],
        ];

        $data = [];
        foreach ($cases as $name => $case) {
            $data["$name, direct"] = array_merge($case, [false]);
            $data["$name, ad hoc"] = array_merge($case, [true]);
        }

        return $data;
    }

    /**
     * Sending an issue applies the same legacy studentemailed semantics to duplicate issues as to the issue itself.
     *
     * @param array $issuestate [emailed, studentemailed] of the issue sent
     * @param array|null $duplicatestate [emailed, studentemailed] of a duplicate issue, or null for none
     * @param bool $emailstudent Whether the student is emailed
     * @param bool $emailteacher Whether the teacher is emailed
     * @param bool $useadhoc Whether the email is sent by an ad hoc task
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('duplicate_email_state_provider')]
    public function test_duplicate_email_states(
        array $issuestate,
        ?array $duplicatestate,
        bool $emailstudent,
        bool $emailteacher,
        bool $useadhoc
    ): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->create_student($course);
        $issueid = self::insert_issue((int)$customcert->id, (int)$student->id, ...$issuestate);
        if ($duplicatestate) {
            self::insert_issue((int)$customcert->id, (int)$student->id, ...$duplicatestate);
        }

        $sink = $this->redirectEmails();
        if ($useadhoc) {
            $task = new email_certificate_task();
            $task->set_custom_data((object)['issueid' => $issueid, 'customcertid' => (int)$customcert->id]);
            manager::queue_adhoc_task($task);
            $this->runAdhocTasks(email_certificate_task::class);
        } else {
            certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        }
        $emails = $sink->get_messages();
        $sink->close();

        $expected = array_merge($emailstudent ? [$student->email] : [], $emailteacher ? [$teacher->email] : []);
        sort($expected);
        $this->assertEquals($expected, $this->get_recipients($emails));
        $this->assertEquals(1, $this->get_issue_field($issueid, 'emailed'));
        $this->assertEquals($emailstudent ? 1 : $issuestate[1], $this->get_issue_field($issueid, 'studentemailed'));
    }

    /**
     * Duplicate issues of a certificate with stored copies are emailed without debugging notices.
     */
    public function test_duplicate_issue_rows_with_stored_copies(): void {
        set_config('keeplocalcopy', 1, 'customcert');
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'keeplocalcopy' => 1]);
        $student = $this->create_student($course);
        $pendingid = self::insert_issue((int)$customcert->id, (int)$student->id);
        $processedid = self::insert_issue((int)$customcert->id, (int)$student->id, 1, 0);

        $emails = $this->run_task();
        $this->assertDebuggingNotCalled();

        $this->assertEquals([$student->email], $this->get_recipients($emails));
        $storage = certificate_storage_service::create();
        $contextid = $storage->get_context_id((int)$customcert->id);
        // The copy is stored for the issue emailed, the earliest processed one.
        $this->assertNotNull($storage->get_pdf($contextid, $processedid));
        $this->assertNull($storage->get_pdf($contextid, $pendingid));
    }

    /**
     * Issues are listed in chunks, so every issue of the requested users is returned once across chunks.
     */
    public function test_list_by_certificate_and_users_across_chunks(): void {
        global $DB;

        $customcertid = 1000;
        $userids = range(1001, 3500);
        $records = [];
        $expected = [];
        foreach ($userids as $userid) {
            // Some users have no issue; users either side of the first chunk boundary have duplicates.
            if ($userid % 7 === 0) {
                continue;
            }
            $copies = in_array($userid, [1003, 2000, 2001, 3499]) ? 2 : 1;
            for ($i = 0; $i < $copies; $i++) {
                $records[] = ['customcertid' => $customcertid, 'userid' => $userid, 'code' => "c{$userid}-{$i}",
                    'emailed' => 0, 'studentemailed' => 0, 'timecreated' => 0];
                $expected[] = $userid;
            }
        }
        // Issues of another certificate and of users not requested are excluded.
        $records[] = ['customcertid' => $customcertid + 1, 'userid' => 1001, 'code' => 'other', 'emailed' => 0,
            'studentemailed' => 0, 'timecreated' => 0];
        $records[] = ['customcertid' => $customcertid, 'userid' => 4000, 'code' => 'unrequested', 'emailed' => 0,
            'studentemailed' => 0, 'timecreated' => 0];
        $DB->insert_records('customcert_issues', $records);

        $issues = (new issue_repository())->list_by_certificate_and_users($customcertid, $userids);

        $dbids = $DB->get_fieldset_select('customcert_issues', 'id', 'customcertid = ? AND userid <= 3500', [$customcertid]);
        sort($dbids);
        $this->assertEquals($dbids, array_keys($issues));
        $listed = array_map(fn($issue) => (int)$issue->userid, array_values($issues));
        sort($listed);
        sort($expected);
        $this->assertSame($expected, $listed);
        $counts = array_count_values($listed);
        foreach ([1003, 2000, 2001, 3499] as $userid) {
            $this->assertSame(2, $counts[$userid]);
        }
        $this->assertArrayNotHasKey(1008, $counts);
    }

    /**
     * Existing issues are fetched in one query per certificate; only misses are looked up individually.
     */
    public function test_issue_reads_for_hits_and_misses(): void {
        global $DB;

        [$customcert, $course] = $this->create_certificate(['issueautomatically' => 1]);
        $hits = 20;
        $misses = 10;
        for ($i = 0; $i < $hits; $i++) {
            $user = $this->create_student($course);
            self::insert_issue((int)$customcert->id, (int)$user->id);
        }
        for ($i = 0; $i < $misses; $i++) {
            $this->create_student($course);
        }

        // Each run reads the issues table once to list certificates, once to list emailed users and once to
        // prefetch. Each miss is rechecked before creating the issue, which also checks its code is unique.
        $this->assertEquals(3 + 2 * $misses, $this->count_issue_reads());
        $this->assertEquals($hits + $misses, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));

        // Every user now has an issue, so the repeated run needs no per-user reads.
        $this->assertEquals(3, $this->count_issue_reads());
    }

    /**
     * Without automatic issuance, existing issues are prefetched and only users without one are looked up.
     */
    public function test_issue_reads_for_existing_issue_only_processing(): void {
        set_config('useadhoc', 1, 'customcert');
        [$customcert, $course] = $this->create_certificate(['emailteachers' => 1]);
        $hits = 20;
        $misses = 10;
        for ($i = 0; $i < $hits; $i++) {
            $user = $this->create_student($course);
            self::insert_issue((int)$customcert->id, (int)$user->id);
        }
        for ($i = 0; $i < $misses; $i++) {
            $this->create_student($course);
        }

        // One read each to list certificates, list emailed users and prefetch, then one recheck per miss.
        $this->assertEquals(3 + $misses, $this->count_issue_reads());
        $this->assertCount($hits, manager::get_adhoc_tasks(email_certificate_task::class));
        $this->assertCount($hits, $this->get_issues_by_user((int)$customcert->id));
    }

    /**
     * Emailing directly reads each issue once, together with its duplicates' email flags.
     */
    public function test_issue_reads_when_emailing(): void {
        $students = 10;
        $this->create_issues_to_email($students);

        // Three reads for the run, then one per issue emailed to the student and teacher.
        $this->assertEquals(3 + $students, $this->count_issue_reads());
        $this->assertCount(0, $this->run_task());
    }

    /**
     * Queued emails each read their issue once, together with its duplicates' email flags.
     */
    public function test_issue_reads_when_emailing_with_adhoc_tasks(): void {
        set_config('useadhoc', 1, 'customcert');
        $students = 10;
        $this->create_issues_to_email($students);

        $this->assertEquals(3, $this->count_issue_reads());
        $this->assertCount($students, manager::get_adhoc_tasks(email_certificate_task::class));

        $this->assertEquals($students, $this->count_issue_reads(function () {
            $this->runAdhocTasks(email_certificate_task::class);
        }));
        $this->assertCount(0, manager::get_adhoc_tasks(email_certificate_task::class));
        $this->assertCount(0, $this->run_task());
    }

    /**
     * Create a certificate emailed to students and a teacher, with an unemailed issue for each student.
     *
     * @param int $students
     * @return void
     */
    private function create_issues_to_email(int $students): void {
        [$customcert, $course] = $this->create_certificate(['emailstudents' => 1, 'emailteachers' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        for ($i = 0; $i < $students; $i++) {
            $user = $this->create_student($course);
            self::insert_issue((int)$customcert->id, (int)$user->id);
        }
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

        return $DB->get_field('customcert_issues', $field, ['id' => $issueid]);
    }

    /**
     * Run the scheduled task once, or the given callback, and count the database reads of the issues table.
     *
     * @param callable|null $callback
     * @return int
     */
    private function count_issue_reads(?callable $callback = null): int {
        global $DB, $CFG;

        set_config('certificate_lastid', 0, 'customcert');
        $callback ??= fn() => (new issue_certificates_task())->execute();
        $sink = $this->redirectMessages();
        $emailsink = $this->redirectEmails();
        ob_start();
        $DB->set_debug(true);
        try {
            $callback();
        } finally {
            $DB->set_debug(false);
            $output = ob_get_clean();
            $emailsink->close();
            $sink->close();
        }

        $table = preg_quote($CFG->prefix . 'customcert_issues', '/');
        $queries = preg_split('/^-{32}$/m', $output);

        return count(preg_grep('/^\s*SELECT\b.*\b' . $table . '\b/is', $queries));
    }
}

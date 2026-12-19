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
use mod_customcert\event\issue_created;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\certificate_issuer_service;
use mod_customcert\service\issue_repository;
use mod_customcert\tests\fixtures\recording_lock_factory;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/recording_lock_factory.php');

/**
 * Tests that normal certificate issuance is idempotent and concurrency-safe (#1259).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issue_service::class, 'issue_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issuer_service::class, 'issue_if_needed')]
final class certificate_issue_idempotency_test extends advanced_testcase {
    #[\Override]
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
    }

    /**
     * Create a certificate, with student notifications enabled, and a student.
     *
     * @return array [customcert, user, course]
     */
    private function create_certificate_and_student(): array {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'notifystudents' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');

        return [$customcert, $user, $course];
    }

    /**
     * Insert an issue directly, as an earlier release, a restore or another request would have.
     *
     * @param int $customcertid
     * @param int $userid
     * @param int $emailed
     * @param int|null $studentemailed
     * @return int
     */
    private function insert_issue(int $customcertid, int $userid, int $emailed = 0, ?int $studentemailed = 0): int {
        global $DB;

        return (int)$DB->insert_record('customcert_issues', (object)[
            'customcertid' => $customcertid,
            'userid' => $userid,
            'code' => random_string(10),
            'emailed' => $emailed,
            'studentemailed' => $studentemailed,
            'timecreated' => 1000,
        ]);
    }

    /**
     * Issue a certificate, returning the issue id with the issue_created events and notifications it caused.
     *
     * @param certificate_issue_service $service
     * @param int $customcertid
     * @param int $userid
     * @return array [issue id, issue_created events, messages]
     */
    private function issue(certificate_issue_service $service, int $customcertid, int $userid): array {
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        try {
            $issueid = $service->issue_certificate($customcertid, $userid);
        } finally {
            $created = array_filter($events->get_events(), fn($event): bool => $event instanceof issue_created);
            $events->close();
            $sent = $messages->get_messages();
            $messages->close();
        }

        return [$issueid, $created, $sent];
    }

    /**
     * Repeated issuance returns the same issue without changing it or repeating its side effects.
     */
    public function test_repeated_issuance_returns_same_issue(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $locks = new recording_lock_factory();
        $service = new certificate_issue_service($DB, null, $locks);

        [$issueid, $events, $messages] = $this->issue($service, (int)$customcert->id, (int)$user->id);
        $this->assertCount(1, $events);
        $this->assertCount(1, $messages);
        $issue = $DB->get_record('customcert_issues', ['id' => $issueid], '*', MUST_EXIST);

        [$repeatid, $events, $messages] = $this->issue($service, (int)$customcert->id, (int)$user->id);
        $this->assertSame($issueid, $repeatid);
        $this->assertCount(0, $events);
        $this->assertCount(0, $messages);
        $this->assertEquals([$issue], array_values($DB->get_records('customcert_issues', ['customcertid' => $customcert->id])));

        $resource = $customcert->id . '_' . $user->id;
        $this->assertSame([$resource, $resource], $locks->acquired);
        $this->assertSame([], $locks->held);
    }

    /**
     * With historical duplicates, the preferred issue is returned and no issue is created.
     */
    public function test_duplicates_return_preferred_issue(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $other = $this->getDataGenerator()->create_user();
        $service = new certificate_issue_service($DB, null, new recording_lock_factory());

        // Unprocessed duplicates: the earliest issue.
        $first = $this->insert_issue((int)$customcert->id, (int)$user->id);
        $this->insert_issue((int)$customcert->id, (int)$user->id);
        [$issueid, $events, $messages] = $this->issue($service, (int)$customcert->id, (int)$user->id);
        $this->assertSame($first, $issueid);
        $this->assertCount(0, $events);
        $this->assertCount(0, $messages);

        // A processed duplicate is preferred over an earlier unprocessed one.
        $this->insert_issue((int)$customcert->id, (int)$other->id);
        $processed = $this->insert_issue((int)$customcert->id, (int)$other->id, 1, 0);
        $this->insert_issue((int)$customcert->id, (int)$other->id, 1, 1);
        [$issueid] = $this->issue($service, (int)$customcert->id, (int)$other->id);
        $this->assertSame($processed, $issueid);

        $this->assertEquals(5, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * Different users and certificates are issued independently.
     */
    public function test_different_users_and_certificates_are_independent(): void {
        global $DB;

        [$customcert, $user, $course] = $this->create_certificate_and_student();
        $othercert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $otheruser = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $service = certificate_issue_service::create();

        $ids = [
            $service->issue_certificate((int)$customcert->id, (int)$user->id),
            $service->issue_certificate((int)$customcert->id, (int)$otheruser->id),
            $service->issue_certificate((int)$othercert->id, (int)$user->id),
            $service->issue_certificate((int)$othercert->id, (int)$otheruser->id),
        ];

        $this->assertCount(4, array_unique($ids));
        $this->assertEquals(4, $DB->count_records('customcert_issues'));
    }

    /**
     * An issue created by another request while waiting for the lock is returned rather than duplicated.
     */
    public function test_issue_created_while_waiting_for_lock_is_returned(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $locks = new recording_lock_factory();
        $otherid = 0;
        $locks->afteracquire = function () use (&$otherid, $customcert, $user): void {
            $otherid = $this->insert_issue((int)$customcert->id, (int)$user->id);
        };
        $service = new certificate_issue_service($DB, null, $locks);

        [$issueid, $events, $messages] = $this->issue($service, (int)$customcert->id, (int)$user->id);

        $this->assertSame($otherid, $issueid);
        $this->assertCount(0, $events);
        $this->assertCount(0, $messages);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertSame([], $locks->held);
    }

    /**
     * The locked lookup reads the primary, so an issue a read replica does not have yet is not duplicated.
     */
    public function test_locked_lookup_reads_primary(): void {
        [$customcert, $user] = $this->create_certificate_and_student();
        $db = new class extends \core\dml\database_proxy {
            /** @var string[] Calls made, in order. */
            public array $calls = [];

            #[\Override]
            public function mark_tables_for_primary(string ...$tables): void {
                $this->calls[] = 'mark:' . implode(',', $tables);
                parent::mark_tables_for_primary(...$tables);
            }

            #[\Override]
            public function get_records(
                $table,
                ?array $conditions = null,
                $sort = '',
                $fields = '*',
                $limitfrom = 0,
                $limitnum = 0
            ) {
                $this->calls[] = 'get_records:' . $table;
                return parent::get_records($table, $conditions, $sort, $fields, $limitfrom, $limitnum);
            }
        };
        $service = new certificate_issue_service($db, null, new recording_lock_factory());

        $issueid = $service->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertSame(['mark:customcert_issues', 'get_records:customcert_issues'], array_slice($db->calls, 0, 2));

        $db->calls = [];
        $this->assertSame($issueid, $service->issue_certificate((int)$customcert->id, (int)$user->id));
        $this->assertSame(['mark:customcert_issues', 'get_records:customcert_issues'], $db->calls);
    }

    /**
     * When the lock cannot be acquired in time, nothing is created and a clear exception is thrown.
     */
    public function test_lock_timeout_throws_without_creating_issue(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $locks = new recording_lock_factory();
        $locks->timeout = true;
        $service = new certificate_issue_service($DB, null, $locks);

        try {
            $this->issue($service, (int)$customcert->id, (int)$user->id);
            $this->fail('Expected exception');
        } catch (moodle_exception $e) {
            $this->assertSame('errorlockingissue', $e->errorcode);
        }

        $this->assertFalse($DB->record_exists('customcert_issues', ['customcertid' => $customcert->id]));

        // A retry once the lock is available creates the issue.
        $locks->timeout = false;
        [$issueid, $events] = $this->issue($service, (int)$customcert->id, (int)$user->id);
        $this->assertCount(1, $events);
        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
    }

    /**
     * The lock is released when creating the issue fails.
     */
    public function test_lock_released_on_failure(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $locks = new recording_lock_factory();
        $service = new certificate_issue_service($DB, static fn(): int => throw new \RuntimeException('Failed'), $locks);

        try {
            $service->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->fail('Expected exception');
        } catch (\RuntimeException $e) {
            $this->assertSame('Failed', $e->getMessage());
        }

        $this->assertSame([$customcert->id . '_' . $user->id], $locks->released);
        $this->assertSame([], $locks->held);
        $this->assertFalse($DB->record_exists('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * Deleting the last issue permits a new issue to be created.
     */
    public function test_reissue_after_deleting_last_issue(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $service = certificate_issue_service::create();

        [$issueid] = $this->issue($service, (int)$customcert->id, (int)$user->id);
        (new issue_repository())->delete($issueid);

        [$newid, $events, $messages] = $this->issue($service, (int)$customcert->id, (int)$user->id);
        $this->assertNotEquals($issueid, $newid);
        $this->assertCount(1, $events);
        $this->assertCount(1, $messages);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * The scheduled issuer uses the actual state of an issue created or processed by another request since its
     * bulk lookup, rather than treating it as a new, unprocessed issue.
     *
     * @param int $emailed
     * @param int|null $studentemailed
     */
    #[\PHPUnit\Framework\Attributes\TestWith([1, 1])]
    #[\PHPUnit\Framework\Attributes\TestWith([1, 0])]
    #[\PHPUnit\Framework\Attributes\TestWith([1, null])]
    #[\PHPUnit\Framework\Attributes\TestWith([0, 0])]
    public function test_issuer_uses_state_of_issue_created_elsewhere(int $emailed, ?int $studentemailed): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_student();
        $issuer = certificate_issuer_service::create();

        // The bulk lookup finds no issue, then another request creates (and possibly processes) one.
        $resolve = new \ReflectionMethod($issuer, 'resolve_issue');
        $prefetched = [(int)$user->id => null];
        $issueid = $this->insert_issue((int)$customcert->id, (int)$user->id, $emailed, $studentemailed);

        $sink = $this->redirectEvents();
        $issue = $resolve->invoke($issuer, (int)$customcert->id, (int)$user->id, true, $prefetched);
        $this->assertEmpty(array_filter($sink->get_events(), fn($event): bool => $event instanceof issue_created));
        $sink->close();

        $this->assertEquals((object)['id' => $issueid, 'emailed' => $emailed, 'studentemailed' => $studentemailed], $issue);
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * A genuinely new issue is returned by the scheduled issuer as unprocessed and retryable.
     */
    public function test_issuer_returns_new_issue_as_unprocessed(): void {
        [$customcert, $user] = $this->create_certificate_and_student();

        $issue = certificate_issuer_service::create()->issue_if_needed((int)$customcert->id, (int)$user->id);

        $this->assertInstanceOf(stdClass::class, $issue);
        $this->assertSame(0, $issue->emailed);
        $this->assertSame(0, $issue->studentemailed);
    }
}

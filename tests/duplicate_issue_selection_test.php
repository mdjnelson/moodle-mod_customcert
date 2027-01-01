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
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\certificate_issuer_service;
use mod_customcert\service\issue_repository;
use mod_customcert\task\email_certificate_task;
use mod_customcert\task\issue_certificates_task;
use mod_customcert\tests\fixtures\recording_lock_factory;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/recording_lock_factory.php');

/**
 * Tests that the public lookup, issuance and scheduled processing select the same issue when a user has duplicates (#1343).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(issue_repository::class, 'find_by_user_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issue_service::class, 'issue_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issuer_service::class, 'select_issue')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issuer_service::class, 'prefetch_existing_issues')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_issuer_service::class, 'find_existing_issue')]
final class duplicate_issue_selection_test extends advanced_testcase {
    #[\Override]
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();

        set_config('certificatesperrun', 100, 'customcert');
        set_config('certificate_lastid', 0, 'customcert');
        set_config('useadhoc', 1, 'customcert');
    }

    /**
     * Duplicate issues in ascending id order, as [emailed, studentemailed], and the index of the one to select.
     *
     * Each student email state is included as a historical NULL as well as 0 and 1.
     *
     * @return array
     */
    public static function duplicate_issues_provider(): array {
        return [
            'No emailed records, lowest id' => [[[0, 0], [0, 0], [0, 0]], 0],
            'No emailed records, historical null' => [[[0, null], [0, 0], [0, null]], 0],
            'No emailed records, later null' => [[[0, 0], [0, null]], 0],
            'Mixed, emailed after unprocessed' => [[[0, 0], [1, 1], [0, 0]], 1],
            'Mixed, emailed last' => [[[0, 0], [0, null], [1, 0]], 2],
            'Mixed, emailed with historical null' => [[[0, 0], [0, 0], [1, null]], 2],
            'Multiple emailed, lowest emailed id' => [[[0, 0], [1, 0], [1, 1], [1, null]], 1],
            'Multiple emailed, first is lowest' => [[[1, 1], [1, 0], [0, 0]], 0],
            'Multiple emailed, historical null lowest' => [[[0, 0], [1, null], [1, 1], [1, 0]], 1],
            'Multiple emailed, later null' => [[[1, 0], [1, null], [0, 0]], 0],
            'Single unprocessed' => [[[0, 0]], 0],
            'Single emailed with historical null' => [[[1, null]], 0],
        ];
    }

    /**
     * Create a certificate, with notifications enabled, and two students with the same duplicate issues.
     *
     * The students' issues are inserted alternately, so their ids interleave.
     *
     * @param int[][]|null[][] $rows [emailed, studentemailed] of each duplicate issue, in ascending id order
     * @return array [customcert, users, issue ids by user id in ascending order]
     */
    private function create_fixture(array $rows): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module(
            'customcert',
            ['course' => $course->id, 'notifystudents' => 1, 'emailstudents' => 1, 'emailteachers' => 1]
        );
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

        $users = [
            $this->getDataGenerator()->create_and_enrol($course, 'student'),
            $this->getDataGenerator()->create_and_enrol($course, 'student'),
        ];
        $issueids = [];
        foreach ($rows as [$emailed, $studentemailed]) {
            foreach ($users as $user) {
                $issueids[$user->id][] = (int)$DB->insert_record('customcert_issues', (object)[
                    'customcertid' => $customcert->id,
                    'userid' => $user->id,
                    'code' => random_string(10),
                    'emailed' => $emailed,
                    'studentemailed' => $studentemailed,
                    'timecreated' => 1000,
                ]);
            }
        }

        return [$customcert, $users, $issueids];
    }

    /**
     * Call a private method of the issuer service.
     *
     * @param string $method
     * @param mixed ...$args
     * @return mixed
     */
    private function call_issuer(string $method, ...$args) {
        $issuer = certificate_issuer_service::create();

        return (new \ReflectionMethod($issuer, $method))->invoke($issuer, ...$args);
    }

    /**
     * Get the state of the issues of a certificate, to check that nothing is created, changed or deleted.
     *
     * @param int $customcertid
     * @return stdClass[]
     */
    private function get_issues(int $customcertid): array {
        global $DB;

        return $DB->get_records('customcert_issues', ['customcertid' => $customcertid], 'id ASC');
    }

    /**
     * The public lookup returns the preferred issue of each user, unchanged.
     *
     * @param array $rows
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('duplicate_issues_provider')]
    public function test_public_lookup(array $rows, int $expected): void {
        [$customcert, $users, $issueids] = $this->create_fixture($rows);
        $issues = new issue_repository();

        foreach ($users as $user) {
            $issue = $issues->find_by_user_certificate((int)$customcert->id, (int)$user->id);

            $this->assertSame($issueids[$user->id][$expected], (int)$issue->id);
            $this->assertEquals($rows[$expected][0], $issue->emailed);
            $this->assertSame($rows[$expected][1], $issue->studentemailed === null ? null : (int)$issue->studentemailed);
        }
    }

    /**
     * Issuance returns the preferred issue of each user, and reusing it has no side effects.
     *
     * @param array $rows
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('duplicate_issues_provider')]
    public function test_issuance_reuses_selected_issue(array $rows, int $expected): void {
        [$customcert, $users, $issueids] = $this->create_fixture($rows);
        $before = $this->get_issues((int)$customcert->id);

        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        $service = certificate_issue_service::create();
        foreach ($users as $user) {
            $this->assertSame($issueids[$user->id][$expected], $service->issue_certificate((int)$customcert->id, (int)$user->id));
        }
        $created = array_filter($events->get_events(), fn($event): bool => $event instanceof issue_created);
        $events->close();
        $sent = $messages->get_messages();
        $messages->close();

        $this->assertCount(0, $created);
        $this->assertCount(0, $sent);
        $this->assertEquals($before, $this->get_issues((int)$customcert->id));
    }

    /**
     * Scheduled processing selects the preferred issue with both the individual and bulk lookups.
     *
     * @param array $rows
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('duplicate_issues_provider')]
    public function test_scheduled_lookups(array $rows, int $expected): void {
        [$customcert, $users, $issueids] = $this->create_fixture($rows);
        $customcertid = (int)$customcert->id;
        $noissueuser = $this->getDataGenerator()->create_user();

        $bulk = $this->call_issuer('prefetch_existing_issues', $customcertid, [...array_column($users, 'id'), $noissueuser->id]);
        $this->assertEqualsCanonicalizing(array_column($users, 'id'), array_keys(array_filter($bulk)));
        $this->assertNull($bulk[$noissueuser->id]);

        foreach ($users as $user) {
            $expectedissue = (object)[
                'id' => $issueids[$user->id][$expected],
                'emailed' => $rows[$expected][0],
                'studentemailed' => $rows[$expected][1],
            ];

            // The preferred issue keeps a historical NULL rather than collapsing it into 0.
            $this->assertSame(
                (array)$expectedissue,
                (array)$this->call_issuer('find_existing_issue', $customcertid, (int)$user->id)
            );
            $this->assertSame((array)$expectedissue, (array)$bulk[$user->id]);
        }
    }

    /**
     * The selection does not depend on the order the issues are given in.
     *
     * @param array $rows
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('duplicate_issues_provider')]
    public function test_scheduled_selection_ignores_input_order(array $rows, int $expected): void {
        [$customcert, $users, $issueids] = $this->create_fixture($rows);
        $user = reset($users);
        $issues = (new issue_repository())->list_by_certificate_and_users((int)$customcert->id, [(int)$user->id]);
        $this->assertCount(count($rows), $issues);

        $orders = [
            'ascending' => $issues,
            'descending' => array_reverse($issues, true),
            'rotated' => array_slice($issues, 1, null, true) + array_slice($issues, 0, 1, true),
        ];
        foreach ($orders as $order => $given) {
            $selected = $this->call_issuer('select_issue', $given);

            $this->assertSame($issueids[$user->id][$expected], $selected->id, $order);
            $this->assertSame($rows[$expected][0], $selected->emailed, $order);
            $this->assertSame($rows[$expected][1], $selected->studentemailed, $order);
        }
    }

    /**
     * Scheduled issuance returns the preferred issue, and reusing it has no side effects.
     *
     * @param array $rows
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('duplicate_issues_provider')]
    public function test_issue_if_needed_reuses_selected_issue(array $rows, int $expected): void {
        [$customcert, $users, $issueids] = $this->create_fixture($rows);
        $before = $this->get_issues((int)$customcert->id);

        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        foreach ($users as $user) {
            $issue = certificate_issuer_service::create()->issue_if_needed((int)$customcert->id, (int)$user->id);

            $this->assertSame($issueids[$user->id][$expected], $issue->id);
            $this->assertSame($rows[$expected][1], $issue->studentemailed);
        }
        $created = array_filter($events->get_events(), fn($event): bool => $event instanceof issue_created);
        $events->close();
        $sent = $messages->get_messages();
        $messages->close();

        $this->assertCount(0, $created);
        $this->assertCount(0, $sent);
        $this->assertEquals($before, $this->get_issues((int)$customcert->id));
    }

    /**
     * The scheduled task processes the preferred issue, and issues or notifies nothing more.
     *
     * Queued email tasks are inspected rather than run, as the selection is what is being tested. Users with an
     * issue that is emailed and needs no retry never reach the selection, as the candidate filter skips them.
     *
     * @param array $rows
     * @param int $queued Index of the issue the task queues an email for
     */
    #[\PHPUnit\Framework\Attributes\TestWith([[[0, 0], [0, 0], [0, 0]], 0])]
    #[\PHPUnit\Framework\Attributes\TestWith([[[0, null], [0, 0]], 0])]
    #[\PHPUnit\Framework\Attributes\TestWith([[[0, 0], [1, 0], [0, 0]], 1])]
    #[\PHPUnit\Framework\Attributes\TestWith([[[0, 0], [1, 0], [1, 0]], 1])]
    public function test_scheduled_task_processes_selected_issue(array $rows, int $queued): void {
        [$customcert, $users, $issueids] = $this->create_fixture($rows);
        $before = $this->get_issues((int)$customcert->id);

        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        (new issue_certificates_task())->execute();
        $created = array_filter($events->get_events(), fn($event): bool => $event instanceof issue_created);
        $events->close();
        $sent = $messages->get_messages();
        $messages->close();

        $this->assertCount(0, $created);
        $this->assertCount(0, $sent);
        $this->assertEquals($before, $this->get_issues((int)$customcert->id));

        $tasks = manager::get_adhoc_tasks(email_certificate_task::class);
        $expected = array_map(fn($user): int => $issueids[$user->id][$queued], $users);
        $actual = array_map(fn($task): int => (int)$task->get_custom_data()->issueid, $tasks);
        $this->assertEqualsCanonicalizing($expected, $actual);
    }

    /**
     * Get a database that records the sort and limit of its get_records() calls, and otherwise uses the real database.
     *
     * @return \core\dml\database_proxy
     */
    private function create_recording_database(): \core\dml\database_proxy {
        global $DB;

        return new class ($DB) extends \core\dml\database_proxy {
            /** @var array[] The sort, limit start and limit count of each call. */
            public array $lookups = [];

            /** @var \moodle_database The real database. */
            private \moodle_database $real;

            /**
             * Constructor.
             *
             * @param \moodle_database $real
             */
            public function __construct(\moodle_database $real) {
                $this->real = $real;
            }

            #[\Override]
            protected function get_database(): \moodle_database {
                return $this->real;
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
                $this->lookups[$table][] = [preg_replace('/\s+/', ' ', strtolower(trim($sort))), $limitfrom, $limitnum];
                return parent::get_records($table, $conditions, $sort, $fields, $limitfrom, $limitnum);
            }
        };
    }

    /**
     * The public lookup asks the database for the preferred issue, ordered and limited to one row.
     *
     * Row order in the database is not guaranteed, so the tie-break has to be part of the query.
     */
    public function test_public_lookup_sql_orders_by_preference_and_limits(): void {
        global $DB;

        [$customcert, $users, $issueids] = $this->create_fixture([[0, 0], [1, null], [1, 1]]);
        $user = reset($users);

        $real = $DB;
        $DB = $this->create_recording_database();
        try {
            $issue = (new issue_repository())->find_by_user_certificate((int)$customcert->id, (int)$user->id);
            $lookups = $DB->lookups;
        } finally {
            $DB = $real;
        }

        $this->assertSame($issueids[$user->id][1], (int)$issue->id);
        $this->assertSame(['customcert_issues' => [['emailed desc, id asc', 0, 1]]], $lookups);
    }

    /**
     * The locked issuance lookup asks the database for the preferred issue, ordered and limited to one row.
     */
    public function test_issuance_lookup_sql_orders_by_preference_and_limits(): void {
        [$customcert, $users, $issueids] = $this->create_fixture([[0, 0], [1, null], [1, 1]]);
        $user = reset($users);
        $db = $this->create_recording_database();

        $issueid = (new certificate_issue_service($db, null, new recording_lock_factory()))
            ->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame($issueids[$user->id][1], $issueid);
        $this->assertSame(['customcert_issues' => [['emailed desc, id asc', 0, 1]]], $db->lookups);
    }

    /**
     * Asking for an issue by id is not affected by the preference: a duplicate that is not preferred is returned as is.
     */
    public function test_explicit_issue_id_is_not_affected(): void {
        [$customcert, $users, $issueids] = $this->create_fixture([[0, 0], [1, 1], [0, null]]);
        $user = reset($users);
        $other = end($users);
        $issues = new issue_repository();

        $this->assertSame(
            $issueids[$user->id][1],
            (int)$issues->find_by_user_certificate((int)$customcert->id, (int)$user->id)->id
        );
        foreach ($issueids[$user->id] as $issueid) {
            $issue = $issues->find_by_id_for_user_certificate($issueid, (int)$customcert->id, (int)$user->id);
            $this->assertSame($issueid, (int)$issue->id);
        }
        $this->assertNull(
            $issues->find_by_id_for_user_certificate($issueids[$other->id][0], (int)$customcert->id, (int)$user->id)
        );
    }
}

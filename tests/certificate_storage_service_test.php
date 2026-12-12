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
use context_module;
use mod_customcert\service\certificate_storage_service;
use mod_customcert\tests\fixtures\recording_lock_factory;
use mod_customcert\tests\fixtures\stored_certificate_helpers;
use moodle_exception;
use RuntimeException;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/recording_lock_factory.php');
require_once(__DIR__ . '/fixtures/stored_certificate_helpers.php');

/**
 * Tests for the certificate_storage_service.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\service\certificate_storage_service::class)]
final class certificate_storage_service_test extends advanced_testcase {
    use stored_certificate_helpers;

    /**
     * Files are stored by issue id in the module context, owned by the issue's recipient, and never replaced.
     */
    public function test_store_and_get_pdf(): void {
        $this->resetAfterTest();

        $customcert = $this->create_certificate();
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $service = new certificate_storage_service(new recording_lock_factory());
        $contextid = context_module::instance($customcert->cmid)->id;
        $issue = (object)['id' => $issueid, 'userid' => $user->id];

        $this->assertNull($service->get_pdf($contextid, $issueid));

        $file = $service->store_pdf($contextid, $issue, 'first');
        $this->assertSame('first', $service->get_pdf($contextid, $issueid)->get_content());
        $this->assertSame((int)$user->id, (int)$file->get_userid());
        $this->assertSame($issueid, (int)$file->get_itemid());

        // The first version wins.
        $again = $service->store_pdf($contextid, $issue, 'second');
        $this->assertSame('first', $again->get_content());
        $this->assertSame('first', $service->get_pdf($contextid, $issueid)->get_content());
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * Empty content is refused rather than reported as an archived certificate.
     */
    public function test_store_pdf_rejects_empty_content(): void {
        $this->resetAfterTest();

        $customcert = $this->create_certificate();
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $service = new certificate_storage_service(new recording_lock_factory());

        try {
            $service->store_pdf(
                context_module::instance($customcert->cmid)->id,
                (object)['id' => $issueid, 'userid' => $user->id],
                ''
            );
            $this->fail('Expected an exception');
        } catch (moodle_exception $e) {
            $this->assertSame('errorstoringcertificate', $e->errorcode);
        }
        $this->assertSame(0, $this->count_stored_files());
    }

    /**
     * Deleting removes only the given issue's file.
     */
    public function test_delete_pdf_only_removes_that_issue(): void {
        $this->resetAfterTest();

        $customcert = $this->create_certificate();
        [$user1, $issue1] = $this->issue_to_new_user($customcert);
        [$user2, $issue2] = $this->issue_to_new_user($customcert);
        $service = new certificate_storage_service(new recording_lock_factory());
        $contextid = context_module::instance($customcert->cmid)->id;
        $service->store_pdf($contextid, (object)['id' => $issue1, 'userid' => $user1->id], 'one');
        $service->store_pdf($contextid, (object)['id' => $issue2, 'userid' => $user2->id], 'two');

        $service->delete_pdf($contextid, $issue1);

        $this->assertNull($service->get_pdf($contextid, $issue1));
        $this->assertSame('two', $service->get_pdf($contextid, $issue2)->get_content());
    }

    /**
     * The lock is released after the callback, including when it fails, and timing out is reported.
     */
    public function test_with_issue_lock(): void {
        $locks = new recording_lock_factory();
        $service = new certificate_storage_service($locks);

        $this->assertSame('result', $service->with_issue_lock(5, static fn(): string => 'result'));
        $this->assertSame(['issue_5'], $locks->released);

        try {
            $service->with_issue_lock(6, static function (): void {
                throw new RuntimeException('boom');
            });
            $this->fail('Expected the exception to propagate');
        } catch (RuntimeException) {
            $this->assertSame(['issue_5', 'issue_6'], $locks->released);
        }

        $locks->timeout = true;
        $called = false;
        try {
            $service->with_issue_lock(7, static function () use (&$called): void {
                $called = true;
            });
            $this->fail('Expected a timeout');
        } catch (moodle_exception $e) {
            $this->assertSame('errorlockingcertificate', $e->errorcode);
        }
        $this->assertFalse($called);
    }

    /**
     * The default lock factory can be used and its lock is released.
     */
    public function test_with_issue_lock_works_with_the_default_lock_factory(): void {
        $service = certificate_storage_service::create();

        // An unreleased lock would be reported as a coding error when it is destroyed.
        $this->assertSame('done', $service->with_issue_lock(42, static fn(): string => 'done'));
    }
}

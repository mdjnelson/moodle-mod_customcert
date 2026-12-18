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
use mod_customcert\event\issue_deleted;
use mod_customcert\service\certificate_storage_service;
use mod_customcert\service\issue_repository;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\tests\fixtures\recording_lock_factory;
use mod_customcert\tests\fixtures\stored_certificate_helpers;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/recording_lock_factory.php');
require_once(__DIR__ . '/fixtures/stored_certificate_helpers.php');
require_once(__DIR__ . '/../lib.php');

/**
 * Tests that stored certificates are removed with the issues they belong to.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\service\issue_repository::class)]
final class certificate_storage_lifecycle_test extends advanced_testcase {
    use stored_certificate_helpers;

    /**
     * Issue a certificate to a new user and store its PDF.
     *
     * @param \stdClass $customcert
     * @return array{0: \stdClass, 1: int} The user and the issue id.
     */
    private function issue_and_store(\stdClass $customcert): array {
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        pdf_generation_service::create()->generate_pdf($this->get_template($customcert), false, (int)$user->id, true);
        $this->assertNotNull($this->get_stored_file($issueid));

        return [$user, $issueid];
    }

    /**
     * Deleting an issue deletes its PDF and leaves the others.
     */
    public function test_deleting_an_issue_deletes_its_pdf(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [, $issue1] = $this->issue_and_store($customcert);
        [, $issue2] = $this->issue_and_store($customcert);

        (new issue_repository())->delete($issue1);

        $this->assertFalse($DB->record_exists('customcert_issues', ['id' => $issue1]));
        $this->assertNull($this->get_stored_file($issue1));
        $this->assertNotNull($this->get_stored_file($issue2));
    }

    /**
     * Copies are removed with their issue even when the setting has since been disabled.
     */
    public function test_deleting_an_issue_deletes_its_pdf_when_the_setting_is_off(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [, $issueid] = $this->issue_and_store($customcert);
        $DB->set_field('customcert', 'keeplocalcopy', 0, ['id' => $customcert->id]);

        (new issue_repository())->delete_for_certificate($issueid, (int)$customcert->id);

        $this->assertNull($this->get_stored_file($issueid));
    }

    /**
     * Deleting through the web service also removes the PDF and still triggers the event.
     */
    public function test_delete_issue_web_service(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [$user, $issueid] = $this->issue_and_store($customcert);
        $sink = $this->redirectEvents();

        $this->assertTrue(external::delete_issue((int)$customcert->id, $issueid));

        $events = array_filter($sink->get_events(), static fn($event) => $event instanceof issue_deleted);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($user->id, reset($events)->relateduserid);
        $this->assertNull($this->get_stored_file($issueid));
    }

    /**
     * Deleting the issues of a certificate or of some users removes the PDFs of those issues only.
     */
    public function test_bulk_deletes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        $other = $this->create_certificate();
        [$user1, $issue1] = $this->issue_and_store($customcert);
        [, $issue2] = $this->issue_and_store($customcert);
        [, $issue3] = $this->issue_and_store($other);
        $repository = new issue_repository();

        $repository->delete_by_certificate_and_users((int)$customcert->id, [(int)$user1->id]);
        $this->assertNull($this->get_stored_file($issue1));
        $this->assertNotNull($this->get_stored_file($issue2));

        $repository->delete_by_certificate((int)$customcert->id);
        $this->assertNull($this->get_stored_file($issue2));
        $this->assertNotNull($this->get_stored_file($issue3));
    }

    /**
     * A course reset deletes the PDFs of the issues it deletes.
     */
    public function test_course_reset_deletes_pdfs(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->create_certificate(true, $course);
        $othercourse = $this->getDataGenerator()->create_course();
        $othercustomcert = $this->create_certificate(true, $othercourse);
        [, $issueid] = $this->issue_and_store($customcert);
        [, $otherissueid] = $this->issue_and_store($othercustomcert);

        customcert_reset_userdata((object)['reset_customcert' => 1, 'courseid' => $course->id]);

        $this->assertSame(0, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertNull($this->get_stored_file($issueid));
        $this->assertNotNull($this->get_stored_file($otherissueid));
    }

    /**
     * Deleting the activity deletes the PDFs of its issues.
     */
    public function test_deleting_the_activity_deletes_pdfs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        $other = $this->create_certificate();
        [, $issueid] = $this->issue_and_store($customcert);
        [, $otherissueid] = $this->issue_and_store($other);

        \core_courseformat\formatactions::cm($customcert->course)->delete($customcert->cmid);

        $this->assertNull($this->get_stored_file($issueid));
        $this->assertNotNull($this->get_stored_file($otherissueid));
    }

    /**
     * Each issue is deleted under its lock when the activity uses stored copies.
     */
    public function test_deleting_takes_the_issue_lock_when_storage_is_in_use(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [, $issue1] = $this->issue_and_store($customcert);
        [, $issue2] = $this->issue_and_store($customcert);
        $locks = new recording_lock_factory();

        (new issue_repository(new certificate_storage_service($locks)))->delete_by_certificate((int)$customcert->id);

        $this->assertEqualsCanonicalizing(['issue_' . $issue1, 'issue_' . $issue2], $locks->acquired);
        $this->assertEqualsCanonicalizing($locks->acquired, $locks->released);
    }

    /**
     * Issues are deleted under their lock even when the setting is off and nothing is stored yet, because a
     * request that read the setting while it was on may be generating the PDF.
     */
    public function test_deleting_takes_the_issue_lock_even_when_storage_is_unused(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate(false);
        [, $issue1] = $this->issue_to_new_user($customcert);
        [, $issue2] = $this->issue_to_new_user($customcert);
        $locks = new recording_lock_factory();

        (new issue_repository(new certificate_storage_service($locks)))->delete_by_certificate((int)$customcert->id);

        $this->assertEqualsCanonicalizing(['issue_' . $issue1, 'issue_' . $issue2], $locks->acquired);
        $this->assertSame([], $locks->held);
        $this->assertSame(0, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
    }

    /**
     * A request generating the PDF while the setting is on, then the setting being turned off, then the issue
     * being deleted, cannot leave an orphaned PDF: the deletion waits for the generation to finish.
     */
    public function test_disabling_the_setting_mid_generation_cannot_orphan_the_pdf(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $locks = new recording_lock_factory();
        $storage = new certificate_storage_service($locks);
        $waited = false;

        // The request has read the setting and holds the lock when the setting is disabled and the issue is deleted.
        $locks->afteracquire = function (string $resource) use ($DB, $customcert, $storage, $locks, $issueid, &$waited): void {
            if ($resource !== 'issue_' . $issueid) {
                return;
            }
            $DB->set_field('customcert', 'keeplocalcopy', 0, ['id' => $customcert->id]);
            $locks->failifheld = true;
            try {
                (new issue_repository($storage))->delete($issueid);
            } catch (\LogicException) {
                $waited = true;
            } finally {
                $locks->failifheld = false;
                $locks->afteracquire = null;
            }
        };
        $service = new pdf_generation_service(
            new \mod_customcert\service\page_repository(),
            new \mod_customcert\service\certificate_repository(),
            new issue_repository($storage),
            $storage
        );
        $service->generate_pdf($this->get_template($customcert), false, (int)$user->id, true);

        // The deletion had to wait for the lock, so the issue and its PDF still exist together...
        $this->assertTrue($waited);
        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
        $this->assertNotNull($this->get_stored_file($issueid));

        // ...and once the lock is free the deletion removes both.
        (new issue_repository($storage))->delete($issueid);
        $this->assertFalse($DB->record_exists('customcert_issues', ['id' => $issueid]));
        $this->assertNull($this->get_stored_file($issueid));
    }

    /**
     * The stored PDF and the issue are deleted in one transaction, so a failure cannot leave a PDF without its
     * issue: undoing the deletion restores both.
     */
    public function test_pdf_and_issue_are_deleted_atomically(): void {
        global $DB;

        // Some databases run each test in a transaction, which would swallow the rollback below.
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [, $issueid] = $this->issue_and_store($customcert);

        $transaction = $DB->start_delegated_transaction();
        (new issue_repository())->delete($issueid);
        $this->assertFalse($DB->record_exists('customcert_issues', ['id' => $issueid]));
        $this->assertNull($this->get_stored_file($issueid));
        $this->expectException(\RuntimeException::class);
        try {
            $transaction->rollback(new \RuntimeException('Simulated failure'));
        } finally {
            $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
            $this->assertNotNull($this->get_stored_file($issueid));
        }
    }

    /**
     * A PDF being generated for an issue is stored before the issue is deleted, never after.
     */
    public function test_deleting_an_issue_while_its_pdf_is_generated_leaves_no_file(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $template = $this->get_template($customcert);

        // The generation request holds the lock; the deletion happens once it has finished.
        $storage = certificate_storage_service::create();
        $generated = $storage->with_issue_lock($issueid, function () use ($template, $user): string {
            return pdf_generation_service::create()->generate_pdf($template, false, (int)$user->id, true);
        });
        $this->assertNotSame('', $generated);
        $this->assertNotNull($this->get_stored_file($issueid));

        (new issue_repository())->delete($issueid);

        $this->assertNull($this->get_stored_file($issueid));
        $this->assertSame(0, $this->count_stored_files());
    }
}

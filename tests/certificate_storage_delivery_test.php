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
use core_external\external_api;
use mod_customcert\service\certificate_download_service;
use mod_customcert\service\certificate_email_service;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\service\template_repository;
use mod_customcert\tests\fixtures\stored_certificate_helpers;
use ZipArchive;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/stored_certificate_helpers.php');

/**
 * Tests that the delivery mechanisms that return certificate content use the stored copy.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class certificate_storage_delivery_test extends advanced_testcase {
    use stored_certificate_helpers;

    /**
     * Read the single PDF in a zip archive.
     *
     * @param string $path
     * @return string[] PDF content keyed by path in the archive.
     */
    private function read_zip(string $path): array {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $contents = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $contents[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $contents;
    }

    /**
     * Assert that an email carries the given PDF as an attachment.
     *
     * @param string $pdf
     * @param \stdClass $message A message captured by the email sink.
     */
    private function assert_attached(string $pdf, \stdClass $message): void {
        $body = preg_replace('/\s+/', '', $message->body);
        $this->assertStringContainsString(base64_encode($pdf), $body);
    }

    /**
     * The activity bulk download stores each certificate and zips the stored bytes.
     *
     * @covers \mod_customcert\service\certificate_download_service::generate_issues_zip
     */
    public function test_activity_zip_uses_stored_certificates(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [$user1, $issue1] = $this->issue_to_new_user($customcert);
        [$user2, $issue2] = $this->issue_to_new_user($customcert);
        $template = $this->get_template($customcert);
        $service = certificate_download_service::create();

        $first = array_values($this->read_zip($service->generate_issues_zip($template, [$user1, $user2])['path']));

        $this->assertSame($first[0], $this->get_stored_file($issue1)->get_content());
        $this->assertSame($first[1], $this->get_stored_file($issue2)->get_content());

        // A second download contains exactly the same certificates, without rendering them again.
        $DB->delete_records('customcert_pages', ['templateid' => $template->get_id()]);
        $second = array_values($this->read_zip($service->generate_issues_zip($template, [$user1, $user2])['path']));
        $this->assertSame($first, $second);
    }

    /**
     * Without the setting, bulk downloads generate certificates dynamically and store nothing.
     *
     * @covers \mod_customcert\service\certificate_download_service::generate_issues_zip
     */
    public function test_activity_zip_does_not_store_when_disabled(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate(false);
        [$user] = $this->issue_to_new_user($customcert);

        certificate_download_service::create()->generate_issues_zip($this->get_template($customcert), [$user]);

        $this->assertSame(0, $this->count_stored_files());
    }

    /**
     * The site-wide download stores and reuses certificates of activities that keep copies, and
     * leaves the others dynamic.
     *
     * @covers \mod_customcert\service\certificate_download_service::generate_all_for_site_zip
     */
    public function test_site_zip_uses_stored_certificates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $keeping = $this->create_certificate();
        $dynamic = $this->create_certificate(false);
        [, $keptissue] = $this->issue_to_new_user($keeping);
        $this->issue_to_new_user($dynamic);

        $zip = certificate_download_service::create()->generate_all_for_site_zip();

        $contents = array_values($this->read_zip($zip['path']));
        $this->assertCount(2, $contents);
        $this->assertSame(1, $this->count_stored_files());
        $this->assertContains($this->get_stored_file($keptissue)->get_content(), $contents);
    }

    /**
     * An emailed certificate is stored, and later emails attach the stored copy.
     *
     * @covers \mod_customcert\service\certificate_email_service::send_issue
     */
    public function test_email_attachment_is_the_stored_certificate(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        $DB->set_field('customcert', 'emailstudents', 1, ['id' => $customcert->id]);
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $service = certificate_email_service::create();

        $sink = $this->redirectEmails();
        $service->send_issue((int)$customcert->id, $issueid);
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(1, $messages);
        $stored = $this->get_stored_file($issueid);
        $this->assertNotNull($stored);
        $this->assertSame((int)$user->id, (int)$stored->get_userid());
        $this->assert_attached($stored->get_content(), $messages[0]);

        // Retrying a failed student email attaches the same certificate.
        $DB->set_field('customcert_issues', 'studentemailed', 0, ['id' => $issueid]);
        $sink = $this->redirectEmails();
        $service->send_issue((int)$customcert->id, $issueid);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assert_attached($stored->get_content(), $messages[0]);
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * The web service returns the stored certificate.
     *
     * @covers \mod_customcert\external::list_issues
     */
    public function test_web_service_returns_the_stored_certificate(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [, $issueid] = $this->issue_to_new_user($customcert);

        $first = external_api::clean_returnvalue(
            external::list_issues_returns(),
            external::list_issues(null, null, (int)$customcert->id, true)
        );
        $second = external_api::clean_returnvalue(
            external::list_issues_returns(),
            external::list_issues(null, null, (int)$customcert->id, true)
        );

        $this->assertTrue($first[0]['pdf']['haspdf']);
        $this->assertSame(base64_encode($this->get_stored_file($issueid)->get_content()), $first[0]['pdf']['content']);
        $this->assertSame($first[0]['pdf']['content'], $second[0]['pdf']['content']);
    }

    /**
     * The deprecated template method delegates to the service, so it stores certificates too.
     *
     * @covers \mod_customcert\template::generate_pdf
     */
    public function test_deprecated_template_method_uses_stored_certificates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customcert = $this->create_certificate();
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));

        $pdf = $template->generate_pdf(false, (int)$user->id, true);
        $this->assertDebuggingCalled();

        $this->assertSame($pdf, $this->get_stored_file($issueid)->get_content());
        $this->assertSame($pdf, pdf_generation_service::create()->generate_pdf($template, false, (int)$user->id, true));
    }
}

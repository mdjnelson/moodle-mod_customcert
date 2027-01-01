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
use customcertelement_expiry\element as expiry_element;
use mod_customcert\output\mobile;
use mod_customcert\service\certificate_email_service;
use mod_customcert\service\certificate_storage_service;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\task\email_certificate_task;
use moodle_url;
use mod_customcert\tests\fixtures\recording_lock_factory;
use mod_customcert\tests\fixtures\stored_certificate_helpers;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/fixtures/recording_lock_factory.php');
require_once(__DIR__ . '/fixtures/stored_certificate_helpers.php');

/**
 * Tests that a certificate PDF shows one consistent issue when a user has duplicate issues.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\service\pdf_generation_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\element_helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\report_table::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\output\mobile::class)]
final class duplicate_issue_pdf_test extends advanced_testcase {
    use stored_certificate_helpers;

    /** @var int Creation time of the first issue. */
    private const int FIRST_TIME = 1579089600;

    /** @var int Creation time of the second issue. */
    private const int SECOND_TIME = 1624190400;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a certificate whose page shows the code, issue date, expiry date and QR code.
     *
     * @param bool $keeplocalcopy
     * @param array $options Other module options.
     * @return stdClass The activity record.
     */
    private function create_certificate_with_issue_elements(bool $keeplocalcopy, array $options = []): stdClass {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'keeplocalcopy' => (int)$keeplocalcopy,
        ] + $options);

        $pageid = $DB->insert_record('customcert_pages', (object)[
            'templateid' => $customcert->templateid,
            'width' => 297,
            'height' => 210,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $style = ['font' => 'helvetica', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0];
        $elements = [
            'code' => $style,
            'date' => ['dateitem' => '-1', 'dateformat' => '5'] + $style,
            'expiry' => ['dateitem' => '-8', 'dateformat' => '5', 'startfrom' => 'award'] + $style,
            'qrcode' => ['width' => 30, 'height' => 30],
        ];
        $sequence = 0;
        foreach ($elements as $type => $data) {
            $sequence++;
            $DB->insert_record('customcert_elements', (object)[
                'pageid' => $pageid,
                'element' => $type,
                'name' => $type,
                'data' => json_encode($data),
                'posx' => 10,
                'posy' => 20 * $sequence,
                'refpoint' => 0,
                'alignment' => 'L',
                'sequence' => $sequence,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        return $customcert;
    }

    /**
     * Create a student with two issues of a certificate, which have distinct codes and dates.
     *
     * @param stdClass $customcert
     * @param array $first Email flags of the first issue.
     * @param array $second Email flags of the second issue.
     * @return array{0: stdClass, 1: stdClass, 2: stdClass} The user and both issues.
     */
    private function create_duplicate_issues(stdClass $customcert, array $first, array $second): array {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course, 'student');

        $issues = [];
        foreach ([[$first, 'FIRSTCODE1', self::FIRST_TIME], [$second, 'SECONDCODE', self::SECOND_TIME]] as [$flags, $code, $time]) {
            $issue = (object)($flags + [
                'customcertid' => $customcert->id,
                'userid' => $user->id,
                'code' => $code,
                'timecreated' => $time,
            ]);
            $issue->id = $DB->insert_record('customcert_issues', $issue);
            $issues[] = $issue;
        }

        return [$user, $issues[0], $issues[1]];
    }

    /**
     * Get the text drawn on the pages of a PDF.
     *
     * @param string $pdf
     * @return string
     */
    private function get_pdf_text(string $pdf): string {
        preg_match_all('/stream\r?\n(.*?)\nendstream/s', $pdf, $matches);

        $text = '';
        foreach ($matches[1] as $stream) {
            $content = @gzuncompress($stream);
            $text .= $content === false ? $stream : $content;
        }

        return $text;
    }

    /**
     * Assert that a PDF shows the details of one issue and none of another's.
     *
     * @param stdClass $expected
     * @param stdClass $other
     * @param string $pdf
     */
    private function assert_pdf_shows_issue(stdClass $expected, stdClass $other, string $pdf): void {
        $text = $this->get_pdf_text($pdf);
        $this->assertNotSame('', $pdf);

        foreach ([$expected, $other] as $issue) {
            $time = (int)$issue->timecreated;
            $details = [
                $issue->code,
                element_helper::get_date_format_string($time, '5'),
                element_helper::get_date_format_string(expiry_element::calculate_expiry_time($time, ['dateitem' => '-8']), '5'),
            ];
            foreach ($details as $detail) {
                if ($issue === $expected) {
                    $this->assertStringContainsString($detail, $text);
                } else {
                    $this->assertStringNotContainsString($detail, $text);
                }
            }
        }
    }

    /**
     * Generate the PDF of a user's certificate.
     *
     * @param stdClass $customcert
     * @param stdClass $user
     * @return string
     */
    private function generate(stdClass $customcert, stdClass $user): string {
        return pdf_generation_service::create()->generate_pdf($this->get_template($customcert), false, (int)$user->id, true);
    }

    /**
     * Get the PDFs attached to the emails sent.
     *
     * @param array $messages Messages from an email sink.
     * @return string[]
     */
    private function get_attachments(array $messages): array {
        $attachments = [];
        foreach ($messages as $message) {
            $parts = preg_split('/\r?\n--[^\r\n]+\r?\n/', $message->body);
            foreach ($parts as $part) {
                if (str_contains($part, 'application/pdf') || str_contains($part, '.pdf"')) {
                    [, $content] = preg_split('/\r?\n\r?\n/', $part, 2);
                    $attachments[] = base64_decode(preg_replace('/\s+/', '', $content));
                }
            }
        }

        return $attachments;
    }

    /**
     * A certificate with a single issue shows that issue, and previews still render.
     */
    public function test_single_issue_and_preview(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $issueid] = $this->issue_to_new_user($customcert);
        $issue = $DB->get_record('customcert_issues', ['id' => $issueid]);

        $pdf = $this->generate($customcert, $user);
        $this->assertStringContainsString($issue->code, $this->get_pdf_text($pdf));
        $this->assertSame($pdf, $this->get_stored_file($issueid)->get_content());

        $preview = pdf_generation_service::create()->generate_pdf($this->get_template($customcert), true, (int)$user->id, true);
        $this->assertStringStartsWith('%PDF', $preview);
        $this->assertStringNotContainsString($issue->code, $this->get_pdf_text($preview));
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * Without stored copies, every element shows the preferred issue: the earliest processed one, else the earliest.
     */
    public function test_dynamic_pdf_shows_the_preferred_issue(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(false);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );

        $this->assert_pdf_shows_issue($second, $first, $this->generate($customcert, $user));

        $DB->set_field('customcert_issues', 'emailed', 0, ['id' => $second->id]);
        $this->assert_pdf_shows_issue($first, $second, $this->generate($customcert, $user));
        $this->assertSame(0, $this->count_stored_files());
    }

    /**
     * The stored copy shows the details of the issue it is stored for.
     */
    public function test_stored_copy_shows_its_issue(): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );

        $pdf = $this->generate($customcert, $user);

        $this->assert_pdf_shows_issue($second, $first, $pdf);
        $this->assertSame($pdf, $this->get_stored_file((int)$second->id)->get_content());
        $this->assertNull($this->get_stored_file((int)$first->id));
    }

    /**
     * An issue's stored copy keeps being served after the email flags change the preferred issue.
     */
    public function test_stored_copy_is_kept_when_flags_change(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $stored = $this->generate($customcert, $user);

        // Both issues are now processed, so the first would otherwise be preferred.
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $first->id]);

        $this->assertSame($stored, $this->generate($customcert, $user));
        $this->assertSame(1, $this->count_stored_files());
        $this->assertNull($this->get_stored_file((int)$first->id));
    }

    /**
     * A copy already stored for an issue other than the preferred one is served rather than replaced.
     */
    public function test_existing_stored_copy_of_another_issue_is_served(): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 1, 'studentemailed' => 1],
            ['emailed' => 0, 'studentemailed' => 0]
        );
        $storage = certificate_storage_service::create();
        $storage->store_pdf((int)$storage->get_context_id((int)$customcert->id), $second, '%PDF existing copy');

        $this->assertSame('%PDF existing copy', $this->generate($customcert, $user));
        $this->assertNull($this->get_stored_file((int)$first->id));
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * With a custom filename, the stored copy is sent with its own issue's date.
     */
    public function test_stored_copy_filename_uses_its_issue(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true, [
            'usecustomfilename' => 1,
            'customfilenamepattern' => 'cert-{ISSUE_DATE}',
        ]);
        [$user, $first] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $this->generate($customcert, $user);
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $first->id]);

        $sent = [];
        $service = new pdf_generation_service(
            new service\page_repository(),
            new service\certificate_repository(),
            new service\issue_repository(),
            null,
            static function ($file, string $filename) use (&$sent): void {
                $sent[] = $filename;
            }
        );
        $service->generate_pdf($this->get_template($customcert), false, (int)$user->id);

        $this->assertSame(['cert-' . date('Y-m-d', self::SECOND_TIME) . '.pdf'], $sent);
    }

    /**
     * Provides whether certificates are emailed directly or by ad hoc tasks.
     *
     * @return array
     */
    public static function email_mode_provider(): array {
        return [
            'direct' => [false],
            'ad hoc' => [true],
        ];
    }

    /**
     * Emailing an unprocessed duplicate attaches and stores the same issue's PDF that is served afterwards.
     *
     * @param bool $useadhoc
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('email_mode_provider')]
    public function test_email_attachment_matches_stored_copy(bool $useadhoc): void {
        global $DB;

        set_config('useadhoc', (int)$useadhoc, 'customcert');
        $customcert = $this->create_certificate_with_issue_elements(true, ['emailstudents' => 1]);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 0, 'studentemailed' => 0]
        );

        $sink = $this->redirectEmails();
        if ($useadhoc) {
            $task = new email_certificate_task();
            $task->set_custom_data((object)['issueid' => $first->id, 'customcertid' => $customcert->id]);
            \core\task\manager::queue_adhoc_task($task);
            $this->runAdhocTasks(email_certificate_task::class);
        } else {
            certificate_email_service::create()->send_issue((int)$customcert->id, (int)$first->id);
        }
        $attachments = $this->get_attachments($sink->get_messages());
        $sink->close();

        $this->assertCount(1, $attachments);
        $this->assert_pdf_shows_issue($first, $second, $attachments[0]);
        $this->assertSame($attachments[0], $this->get_stored_file((int)$first->id)->get_content());

        // Processing the other issue later does not change the copy that is served.
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $second->id]);
        $this->assertSame($attachments[0], $this->generate($customcert, $user));
        $this->assertNull($this->get_stored_file((int)$second->id));
    }

    /**
     * A queued email suppressed by a processed duplicate stores nothing; the copy stored later keeps being served.
     *
     * @param bool $useadhoc
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('email_mode_provider')]
    public function test_suppressed_email_keeps_one_stored_copy(bool $useadhoc): void {
        global $DB;

        set_config('useadhoc', (int)$useadhoc, 'customcert');
        $customcert = $this->create_certificate_with_issue_elements(true, ['emailstudents' => 1, 'emailteachers' => 1]);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );

        $sink = $this->redirectEmails();
        if ($useadhoc) {
            $task = new email_certificate_task();
            $task->set_custom_data((object)['issueid' => $first->id, 'customcertid' => $customcert->id]);
            \core\task\manager::queue_adhoc_task($task);
            $this->runAdhocTasks(email_certificate_task::class);
        } else {
            certificate_email_service::create()->send_issue((int)$customcert->id, (int)$first->id);
        }
        $this->assertSame(0, $sink->count());
        $sink->close();

        // Nothing was sent, so no PDF was generated or stored, but the first issue is now processed too.
        $this->assertEquals(1, $DB->get_field('customcert_issues', 'emailed', ['id' => $first->id]));
        $this->assertSame(0, $this->count_stored_files());

        // The first generation stores one copy, of the issue now preferred, showing that issue.
        $pdf = $this->generate($customcert, $user);
        $this->assert_pdf_shows_issue($first, $second, $pdf);
        $this->assertSame($pdf, $this->get_stored_file((int)$first->id)->get_content());
        $this->assertSame(1, $this->count_stored_files());

        // The same copy keeps being served after the flags make the other issue preferred.
        $DB->set_field('customcert_issues', 'emailed', 0, ['id' => $first->id]);
        $this->assertSame($pdf, $this->generate($customcert, $user));
        $this->assertNull($this->get_stored_file((int)$second->id));
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * Copies stored for several duplicates by earlier versions are served as before: the preferred issue's copy.
     */
    public function test_legacy_stored_copies_serve_the_preferred_issue(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $storage = certificate_storage_service::create();
        $contextid = (int)$storage->get_context_id((int)$customcert->id);
        $storage->store_pdf($contextid, $first, '%PDF first');
        $storage->store_pdf($contextid, $second, '%PDF second');

        // The second issue is preferred, so its copy is served, as it was before the upgrade.
        $this->assertSame('%PDF second', $this->generate($customcert, $user));

        // Processing the lower issue makes it preferred, and its copy served, as before.
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $first->id]);
        $this->assertSame('%PDF first', $this->generate($customcert, $user));
        $this->assertSame(2, $this->count_stored_files());
    }

    /**
     * Without stored copies, a PDF reads the user's issues at most once, whatever the number of elements.
     */
    public function test_dynamic_pdf_looks_up_the_issue_once(): void {
        global $DB, $CFG;

        $customcert = $this->create_certificate_with_issue_elements(false, [
            'usecustomfilename' => 1,
            'customfilenamepattern' => 'cert-{ISSUE_DATE}',
        ]);
        [$user] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $template = $this->get_template($customcert);
        $service = pdf_generation_service::create();

        ob_start();
        $DB->set_debug(true);
        try {
            $service->generate_pdf($template, false, (int)$user->id, true);
        } finally {
            $DB->set_debug(false);
            $output = ob_get_clean();
        }

        $table = preg_quote($CFG->prefix . 'customcert_issues', '/');
        $queries = preg_grep('/^\s*SELECT\b.*\b' . $table . '\b/is', preg_split('/^-{32}$/m', $output));
        $this->assertCount(1, $queries);
    }

    /**
     * Provides whether the activity keeps stored copies.
     *
     * @return array
     */
    public static function keeplocalcopy_provider(): array {
        return [
            'dynamic' => [false],
            'stored' => [true],
        ];
    }

    /**
     * A requested issue is rendered as that issue, but only stored when it is the issue whose copy is served.
     *
     * @param bool $keeplocalcopy
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('keeplocalcopy_provider')]
    public function test_requested_issue_is_rendered(bool $keeplocalcopy): void {
        $customcert = $this->create_certificate_with_issue_elements($keeplocalcopy);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $template = $this->get_template($customcert);
        $service = pdf_generation_service::create();

        $pdf = $service->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$first->id);
        $this->assert_pdf_shows_issue($first, $second, $pdf);
        $this->assertSame(0, $this->count_stored_files());

        $other = $service->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$second->id);
        $this->assert_pdf_shows_issue($second, $first, $other);

        if ($keeplocalcopy) {
            // Only the preferred issue is stored, and its copy is what the user is served.
            $this->assertSame($other, $this->get_stored_file((int)$second->id)->get_content());
            $this->assertSame($other, $this->generate($customcert, $user));
            $this->assertSame($other, $service->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$second->id));
            $this->assert_pdf_shows_issue(
                $first,
                $second,
                $service->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$first->id)
            );
            $this->assertNull($this->get_stored_file((int)$first->id));
            $this->assertSame(1, $this->count_stored_files());
        } else {
            $this->assertSame(0, $this->count_stored_files());
        }
    }

    /**
     * A requested issue must belong to the user and the certificate.
     */
    public function test_requested_issue_must_belong_to_the_user_and_certificate(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first] = $this->create_duplicate_issues($customcert, [], []);
        [$otheruser, $otherissue] = $this->create_duplicate_issues($customcert, [], []);
        $othercert = $this->create_certificate_with_issue_elements(true);
        // The user's own issue of another certificate.
        $othercertissueid = $DB->insert_record('customcert_issues', (object)[
            'customcertid' => $othercert->id,
            'userid' => $user->id,
            'code' => 'OTHERCERT1',
            'emailed' => 0,
            'timecreated' => self::FIRST_TIME,
        ]);
        $template = $this->get_template($customcert);
        $service = pdf_generation_service::create();

        foreach ([$otherissue->id, $othercertissueid, $first->id + 1000] as $issueid) {
            try {
                $service->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$issueid);
                $this->fail('Expected an exception for issue ' . $issueid);
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidrequest', $e->errorcode);
            }
        }
        $this->assertSame(0, $this->count_stored_files());

        // The issue of another user is accepted for that user.
        $pdf = $service->generate_pdf($template, false, (int)$otheruser->id, true, issueid: (int)$otherissue->id);
        $this->assertStringContainsString($otherissue->code, $this->get_pdf_text($pdf));
    }

    /**
     * The site download contains each duplicate issue's own certificate.
     */
    public function test_site_zip_contains_each_issue(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(false);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );

        $zip = service\certificate_download_service::create()->generate_all_for_site_zip();
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip['path']));
        $contents = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = $archive->getNameIndex($i);
            $contents[$name] = $archive->getFromIndex($i);
        }
        $archive->close();

        $this->assertCount(2, $contents);
        foreach ([[$first, $second], [$second, $first]] as [$issue, $other]) {
            $names = array_filter(array_keys($contents), fn($name) => str_ends_with($name, '_certificate_' . $issue->id . '.pdf'));
            $this->assertCount(1, $names);
            $this->assert_pdf_shows_issue($issue, $other, $contents[reset($names)]);
        }
    }

    /**
     * The web service returns each duplicate issue's own certificate.
     */
    public function test_web_service_returns_each_issue(): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );

        $result = \core_external\external_api::clean_returnvalue(
            external::list_issues_returns(),
            external::list_issues(null, (int)$user->id, (int)$customcert->id, true)
        );

        $this->assertCount(2, $result);
        $issues = [(int)$first->id => [$first, $second], (int)$second->id => [$second, $first]];
        foreach ($result as $row) {
            [$issue, $other] = $issues[$row['issue']['id']];
            $this->assertTrue($row['pdf']['haspdf']);
            $this->assert_pdf_shows_issue($issue, $other, base64_decode($row['pdf']['content']));
        }
    }

    /**
     * Outside PDF generation, elements look up the preferred issue rather than an arbitrary one.
     */
    public function test_get_issue_for_rendering(): void {
        $customcert = $this->create_certificate_with_issue_elements(false);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $customcertid = (int)$customcert->id;
        $userid = (int)$user->id;

        $this->assertEquals($second->id, element_helper::get_issue_for_rendering($customcertid, $userid)->id);

        $render = function () use ($customcertid, $userid): int {
            $this->assertNull(element_helper::get_issue_for_rendering($customcertid, $userid + 1));
            return (int)element_helper::get_issue_for_rendering($customcertid, $userid)->id;
        };
        $this->assertEquals($first->id, element_helper::with_rendering_issue($customcertid, $userid, $first, $render));

        // Without a given issue, the preferred issue is looked up once and kept while flags change.
        $render = function () use ($customcertid, $userid): array {
            global $DB;

            $before = (int)element_helper::get_issue_for_rendering($customcertid, $userid)->id;
            $DB->set_field('customcert_issues', 'emailed', 1, ['userid' => $userid]);
            return [$before, (int)element_helper::get_issue_for_rendering($customcertid, $userid)->id];
        };
        $result = element_helper::with_rendering_issue($customcertid, $userid, null, $render);
        $this->assertEquals([$second->id, $second->id], $result);

        // Outside rendering, the preferred issue now reflects the changed flags.
        $this->assertEquals($first->id, element_helper::get_issue_for_rendering($customcertid, $userid)->id);
    }

    /**
     * Provides the email mode, whether copies are kept, and which duplicate issue is processed.
     *
     * @return array
     */
    public static function email_processed_issue_provider(): array {
        $cases = [];
        foreach (['direct' => false, 'ad hoc' => true] as $mode => $useadhoc) {
            foreach (['dynamic' => false, 'stored' => true] as $storage => $keeplocalcopy) {
                // The unprocessed first issue takes precedence over the processed second once it is processed.
                $cases["$mode, $storage, unprocessed lower issue"] = [$useadhoc, $keeplocalcopy, true];
                // The processed first issue takes precedence over the unprocessed second.
                $cases["$mode, $storage, unprocessed higher issue"] = [$useadhoc, $keeplocalcopy, false];
            }
        }

        return $cases;
    }

    /**
     * Send the email of an issue and get the PDFs attached.
     *
     * @param stdClass $customcert
     * @param stdClass $issue
     * @param bool $useadhoc
     * @return string[]
     */
    private function send_and_get_attachments(stdClass $customcert, stdClass $issue, bool $useadhoc): array {
        $sink = $this->redirectEmails();
        if ($useadhoc) {
            $task = new email_certificate_task();
            $task->set_custom_data((object)['issueid' => $issue->id, 'customcertid' => $customcert->id]);
            \core\task\manager::queue_adhoc_task($task);
            $this->runAdhocTasks(email_certificate_task::class);
        } else {
            certificate_email_service::create()->send_issue((int)$customcert->id, (int)$issue->id);
        }
        $attachments = $this->get_attachments($sink->get_messages());
        $sink->close();

        return $attachments;
    }

    /**
     * Emailing an unprocessed duplicate attaches the certificate the recipient is served afterwards, also on retry.
     *
     * @param bool $useadhoc
     * @param bool $keeplocalcopy
     * @param bool $processfirst Whether the unprocessed issue is the first one, otherwise the second is.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('email_processed_issue_provider')]
    public function test_email_attachment_when_a_duplicate_is_processed(
        bool $useadhoc,
        bool $keeplocalcopy,
        bool $processfirst
    ): void {
        global $DB;

        set_config('useadhoc', (int)$useadhoc, 'customcert');
        $customcert = $this->create_certificate_with_issue_elements($keeplocalcopy, ['emailstudents' => 1]);
        $unprocessed = ['emailed' => 0, 'studentemailed' => 0];
        $processed = ['emailed' => 1, 'studentemailed' => 0];
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            $processfirst ? $unprocessed : $processed,
            $processfirst ? $processed : $unprocessed
        );
        $emailed = $processfirst ? $first : $second;

        $attachments = $this->send_and_get_attachments($customcert, $emailed, $useadhoc);

        // Either way the first issue is attached: it is the earliest processed issue once the email is sent.
        $this->assertCount(1, $attachments);
        $this->assert_pdf_shows_issue($first, $second, $attachments[0]);
        $this->assertEquals(1, $DB->get_field('customcert_issues', 'emailed', ['id' => $emailed->id]));
        $this->assertEquals(1, $DB->get_field('customcert_issues', 'studentemailed', ['id' => $emailed->id]));
        $download = $this->generate($customcert, $user);
        $this->assert_pdf_shows_issue($first, $second, $download);
        if ($keeplocalcopy) {
            $this->assertSame($attachments[0], $download);
            $this->assertSame($attachments[0], $this->get_stored_file((int)$first->id)->get_content());
            $this->assertSame(1, $this->count_stored_files());
        } else {
            $this->assertSame(0, $this->count_stored_files());
        }

        // A retry after a failed student email attaches the same certificate.
        $DB->set_field('customcert_issues', 'studentemailed', 0, ['id' => $emailed->id]);
        $retry = $this->send_and_get_attachments($customcert, $emailed, $useadhoc);
        $this->assertCount(1, $retry);
        $this->assert_pdf_shows_issue($first, $second, $retry[0]);
        if ($keeplocalcopy) {
            $this->assertSame($attachments[0], $retry[0]);
            $this->assertSame(1, $this->count_stored_files());
        }
    }

    /**
     * Verification shows the expiry of the issue verified, whichever duplicate is preferred.
     */
    public function test_expiry_of_the_verified_issue(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(false);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        // The first issue is current, while the preferred second one has expired.
        $first->timecreated = time();
        $DB->set_field('customcert_issues', 'timecreated', $first->timecreated, ['id' => $first->id]);
        $customcertid = (int)$customcert->id;
        $userid = (int)$user->id;

        foreach ([[$first, 'ok'], [$second, 'expired']] as [$issue, $status]) {
            $expected = expiry_element::calculate_expiry_time((int)$issue->timecreated, ['dateitem' => '-8']);
            $this->assertSame($expected, expiry_element::get_expiry_date($customcertid, $userid, (int)$issue->id));
            $html = expiry_element::get_expiry_html($customcertid, $userid, (int)$issue->id);
            $this->assertStringContainsString(userdate($expected, '%Y-%m-%d', 99, false, false), $html);
            $this->assertStringContainsString($status, $html);
        }

        // Without an issue, the preferred issue is used as before.
        $expected = expiry_element::calculate_expiry_time(self::SECOND_TIME, ['dateitem' => '-8']);
        $this->assertSame($expected, expiry_element::get_expiry_date($customcertid, $userid));

        // The issue must be the user's issue of the certificate.
        [$otheruser, $otherissue] = $this->create_duplicate_issues($customcert, [], []);
        $othercert = $this->create_certificate_with_issue_elements(false);
        $othercertissueid = $DB->insert_record('customcert_issues', (object)[
            'customcertid' => $othercert->id,
            'userid' => $user->id,
            'code' => 'OTHERCERT1',
            'emailed' => 0,
            'timecreated' => time(),
        ]);
        $this->assertSame(0, expiry_element::get_expiry_date($customcertid, $userid, (int)$otherissue->id));
        $this->assertSame(0, expiry_element::get_expiry_date($customcertid, $userid, $othercertissueid));
        $this->assertSame('', expiry_element::get_expiry_html($customcertid, $userid, $othercertissueid));
        $this->assertNotSame(0, expiry_element::get_expiry_date($customcertid, (int)$otheruser->id, (int)$otherissue->id));
    }

    /**
     * Get the image data of a PNG, without metadata such as its creation time.
     *
     * @param string $png
     * @return string
     */
    private function get_png_image_data(string $png): string {
        $data = '';
        for ($offset = 8; $offset < strlen($png); $offset += 12 + $length) {
            $length = unpack('N', substr($png, $offset, 4))[1];
            if (substr($png, $offset + 4, 4) === 'IDAT') {
                $data .= substr($png, $offset + 8, $length);
            }
        }
        $this->assertNotSame('', $data);

        return $data;
    }

    /**
     * The QR code rendered for a certificate encodes the verification code of the issue being rendered.
     */
    public function test_qr_code_encodes_the_rendered_issue_code(): void {
        global $CFG, $DB;

        require_once($CFG->libdir . '/pdflib.php');
        require_once($CFG->libdir . '/tcpdf/tcpdf_barcodes_2d.php');

        $customcert = $this->create_certificate_with_issue_elements(false);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $pageid = (int)$DB->get_field_sql(
            "SELECT p.id
               FROM {customcert_pages} p
               JOIN {customcert_elements} e ON e.pageid = p.id
              WHERE p.templateid = :templateid AND e.element = 'qrcode'",
            ['templateid' => $customcert->templateid]
        );
        $elements = (new service\element_repository(service\element_factory::build_with_defaults()))->load_by_page_id($pageid);
        $elements = array_filter($elements, fn($element) => $element instanceof \customcertelement_qrcode\element);
        $this->assertCount(1, $elements);
        $element = reset($elements);
        $qrcode = function (stdClass $issue): string {
            $url = new \moodle_url('/mod/customcert/verify_certificate.php', ['code' => $issue->code, 'qrcode' => 1]);
            mt_srand(1);
            try {
                $barcode = new \TCPDF2DBarcode($url->out(false), \customcertelement_qrcode\element::BARCODETYPE);

                return $this->get_png_image_data($barcode->getBarcodePngData(30, 30));
            } finally {
                mt_srand();
            }
        };

        // Without a given issue the preferred one is rendered, otherwise the given one.
        foreach ([[null, $second, $first], [$first, $first, $second]] as [$issue, $expected, $other]) {
            // Render the QR code as a certificate PDF renders it, recording the images drawn.
            $pdf = new class extends \pdf {
                /** @var string[] The content of the images drawn. */
                public array $drawnimages = [];

                // phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod
                /**
                 * Record an image, then draw it.
                 *
                 * @param string $file
                 * @param mixed ...$args
                 * @return mixed
                 */
                public function Image($file, ...$args) {
                    $this->drawnimages[] = file_get_contents($file);
                    return parent::Image($file, ...$args);
                }
                // phpcs:enable
            };
            $pdf->AddPage();
            $render = function () use ($element, $pdf, $user): void {
                // TCPDF picks QR code masks at random, so seed it as for the expected QR codes.
                mt_srand(1);
                try {
                    $element->render($pdf, false, $user);
                } finally {
                    mt_srand();
                }
            };
            element_helper::with_rendering_issue((int)$customcert->id, (int)$user->id, $issue, $render);

            // TCPDF draws a PNG with transparency as further images, after the QR code itself.
            $this->assertNotEmpty($pdf->drawnimages);
            $drawn = $this->get_png_image_data($pdf->drawnimages[0]);
            $this->assertSame($qrcode($expected), $drawn);
            $this->assertNotSame($qrcode($other), $drawn);
        }
    }

    /**
     * Exports of each issue before the recipient's first download only store the copy the recipient is served.
     */
    public function test_exports_before_first_download_keep_the_served_copy(): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );

        $zip = service\certificate_download_service::create()->generate_all_for_site_zip();
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip['path']));
        $contents = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = $archive->getNameIndex($i);
            $contents[substr($name, strrpos($name, '_') + 1)] = $archive->getFromIndex($i);
        }
        $archive->close();

        \core_external\external_api::clean_returnvalue(
            external::list_issues_returns(),
            external::list_issues(null, (int)$user->id, (int)$customcert->id, true)
        );

        // Only the preferred issue was stored, and the recipient's first download serves that copy.
        $this->assertNull($this->get_stored_file((int)$first->id));
        $stored = $this->get_stored_file((int)$second->id)->get_content();
        $this->assertSame($stored, $contents[$second->id . '.pdf']);
        $this->assert_pdf_shows_issue($first, $second, $contents[$first->id . '.pdf']);
        $this->assertSame($stored, $this->generate($customcert, $user));
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * Build a PDF generation service that deletes an issue when its lock is acquired, as if deleted meanwhile.
     *
     * @param stdClass $issue
     * @return pdf_generation_service
     */
    private function service_deleting_issue_on_lock(stdClass $issue): pdf_generation_service {
        $locks = new recording_lock_factory();
        $locks->afteracquire = function (string $resource) use ($issue): void {
            global $DB;

            if ($resource === 'issue_' . $issue->id) {
                $DB->delete_records('customcert_issues', ['id' => $issue->id]);
            }
        };
        $storage = new certificate_storage_service($locks);

        return new pdf_generation_service(
            new service\page_repository(),
            new service\certificate_repository(),
            new service\issue_repository($storage),
            $storage
        );
    }

    /**
     * A requested issue deleted before its lock is acquired is not rendered from stale data.
     *
     * @param bool $keeplocalcopy
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('keeplocalcopy_provider')]
    public function test_requested_issue_deleted_meanwhile_fails(bool $keeplocalcopy): void {
        $customcert = $this->create_certificate_with_issue_elements($keeplocalcopy);
        [$user, , $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $service = $this->service_deleting_issue_on_lock($second);

        try {
            $service->generate_pdf($this->get_template($customcert), false, (int)$user->id, true, issueid: (int)$second->id);
            $this->fail('Expected an exception for the deleted issue');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
        }
        $this->assertSame(0, $this->count_stored_files());
    }

    /**
     * When the issue chosen is deleted before its copy is stored, the issue is chosen again from those remaining.
     */
    public function test_chosen_issue_deleted_meanwhile_is_chosen_again(): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $service = $this->service_deleting_issue_on_lock($second);

        $pdf = $service->generate_pdf($this->get_template($customcert), false, (int)$user->id, true);

        $this->assert_pdf_shows_issue($first, $second, $pdf);
        $this->assertSame($pdf, $this->get_stored_file((int)$first->id)->get_content());
        $this->assertSame(1, $this->count_stored_files());
    }

    /**
     * Provides the kind of request that races another storing a copy for a duplicate issue.
     *
     * @return array
     */
    public static function competing_request_provider(): array {
        return [
            'download' => ['download'],
            'email' => ['email'],
            'export' => ['export'],
        ];
    }

    /**
     * A copy another request stores for a duplicate issue while this one waits for the lock is served, not competed with.
     *
     * @param string $request
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('competing_request_provider')]
    public function test_copy_stored_by_a_competing_request_is_served(string $request): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        // The download and export choose the preferred second issue, the email of the first issue the first.
        $competing = $request === 'email' ? $second : $first;
        $storage = certificate_storage_service::create();
        $contextid = (int)$storage->get_context_id((int)$customcert->id);
        $locks = new recording_lock_factory();
        $locks->afteracquire = function (string $resource) use ($customcert, $user, $storage, $contextid, $competing): void {
            if ($resource === 'user_' . $customcert->id . '_' . $user->id) {
                $storage->store_pdf($contextid, $competing, '%PDF competing');
            }
        };
        $lockedstorage = new certificate_storage_service($locks);
        $service = new pdf_generation_service(
            new service\page_repository(),
            new service\certificate_repository(),
            new service\issue_repository($lockedstorage),
            $lockedstorage
        );
        $template = $this->get_template($customcert);

        if ($request === 'download') {
            $this->assertSame('%PDF competing', $service->generate_pdf($template, false, (int)$user->id, true));
        } else if ($request === 'email') {
            $this->assertSame('%PDF competing', $service->generate_email_attachment($template, (int)$user->id, (int)$first->id));
        } else {
            // The exported issue is rendered, but no longer stored, as the competing copy is the one served.
            $pdf = $service->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$second->id);
            $this->assert_pdf_shows_issue($second, $first, $pdf);
        }

        $this->assertContains('user_' . $customcert->id . '_' . $user->id, $locks->acquired);
        $this->assertSame(1, $this->count_stored_files());
        $this->assertSame('%PDF competing', $this->generate($customcert, $user));
    }

    /**
     * A requested issue is rejected for a template that does not belong to a certificate.
     */
    public function test_requested_issue_requires_a_certificate(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(false);
        [$user, $first] = $this->create_duplicate_issues($customcert, [], []);
        $templateid = $DB->insert_record('customcert_templates', (object)[
            'name' => 'Site template',
            'contextid' => \context_system::instance()->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $template = template::from_record((new service\template_repository())->get_by_id_or_fail((int)$templateid));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidrequest', 'error'));
        pdf_generation_service::create()->generate_pdf($template, false, (int)$user->id, true, issueid: (int)$first->id);
    }

    /**
     * Provides the request generating the first copy of a single issue while a duplicate is issued and stored.
     *
     * @return array
     */
    public static function first_generation_request_provider(): array {
        return [
            'download' => [false],
            'email' => [true],
        ];
    }

    /**
     * A duplicate issued and stored during the first generation for a single issue is served, not competed with.
     *
     * @param bool $email
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('first_generation_request_provider')]
    public function test_duplicate_stored_during_first_generation_is_served(bool $email): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course, 'student');
        $issue = (object)[
            'customcertid' => $customcert->id,
            'userid' => $user->id,
            'code' => 'FIRSTCODE1',
            'emailed' => 0,
            'studentemailed' => 0,
            'timecreated' => self::FIRST_TIME,
        ];
        $issue->id = $DB->insert_record('customcert_issues', $issue);

        // Another request, such as the scheduled task, issues a duplicate and stores its copy meanwhile.
        $storage = certificate_storage_service::create();
        $contextid = (int)$storage->get_context_id((int)$customcert->id);
        $locks = new recording_lock_factory();
        $locks->afteracquire = function (string $resource) use ($DB, $customcert, $user, $storage, $contextid): void {
            if ($resource !== 'user_' . $customcert->id . '_' . $user->id) {
                return;
            }
            $duplicate = (object)[
                'customcertid' => $customcert->id,
                'userid' => $user->id,
                'code' => 'SECONDCODE',
                'emailed' => 1,
                'studentemailed' => 1,
                'timecreated' => self::SECOND_TIME,
            ];
            $duplicate->id = $DB->insert_record('customcert_issues', $duplicate);
            $storage->store_pdf($contextid, $duplicate, '%PDF competing');
        };
        $lockedstorage = new certificate_storage_service($locks);
        $service = new pdf_generation_service(
            new service\page_repository(),
            new service\certificate_repository(),
            new service\issue_repository($lockedstorage),
            $lockedstorage
        );
        $template = $this->get_template($customcert);

        $pdf = $email
            ? $service->generate_email_attachment($template, (int)$user->id, (int)$issue->id)
            : $service->generate_pdf($template, false, (int)$user->id, true);

        $this->assertSame('%PDF competing', $pdf);
        $this->assertNull($this->get_stored_file((int)$issue->id));
        $this->assertSame(1, $this->count_stored_files());
        $this->assertSame('%PDF competing', $this->generate($customcert, $user));
    }

    /**
     * The issue shown for a user is the one whose certificate they are served, as the email flags change.
     *
     * @param bool $keeplocalcopy
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('keeplocalcopy_provider')]
    public function test_issue_for_user_is_the_served_issue(bool $keeplocalcopy): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements($keeplocalcopy);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $service = pdf_generation_service::create();

        $this->assertEquals($second->id, $service->get_issue_for_user($customcert, (int)$user->id)->id);
        $this->assert_pdf_shows_issue($second, $first, $this->generate($customcert, $user));

        // The first issue is now preferred, but a copy stored for the second keeps being served.
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $first->id]);
        $expected = $keeplocalcopy ? $second : $first;
        $other = $keeplocalcopy ? $first : $second;
        $this->assertEquals($expected->id, $service->get_issue_for_user($customcert, (int)$user->id)->id);
        $this->assert_pdf_shows_issue($expected, $other, $this->generate($customcert, $user));
        $this->assertSame((int)$keeplocalcopy, $this->count_stored_files());

        // A certificate with a single issue, and a user without one.
        [$single, $singleissueid] = $this->issue_to_new_user($customcert);
        $this->assertEquals($singleissueid, $service->get_issue_for_user($customcert, (int)$single->id)->id);
        $this->assertNull($service->get_issue_for_user($customcert, (int)$this->getDataGenerator()->create_user()->id));
    }

    /**
     * An existing stored copy of an issue other than the preferred one decides the issue shown, and nothing is stored.
     */
    public function test_issue_for_user_with_existing_copy_of_another_issue(): void {
        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 1, 'studentemailed' => 1],
            ['emailed' => 0, 'studentemailed' => 0]
        );
        $service = pdf_generation_service::create();

        // Without a stored copy the preferred issue is shown, and looking it up stores nothing.
        $this->assertEquals($first->id, $service->get_issue_for_user($customcert, (int)$user->id)->id);
        $this->assertSame(0, $this->count_stored_files());

        $storage = certificate_storage_service::create();
        $storage->store_pdf((int)$storage->get_context_id((int)$customcert->id), $second, '%PDF existing copy');

        $this->assertEquals($second->id, $service->get_issue_for_user($customcert, (int)$user->id)->id);
        $this->assertSame('%PDF existing copy', $this->generate($customcert, $user));
    }

    /**
     * Each report row shows the expiry of its own issue and downloads that issue's certificate.
     *
     * @param bool $keeplocalcopy
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('keeplocalcopy_provider')]
    public function test_report_row_uses_its_issue(bool $keeplocalcopy): void {
        $customcert = $this->create_certificate_with_issue_elements($keeplocalcopy);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, 0, false, MUST_EXIST);
        // Serve, and if copies are kept store, the second issue's certificate first.
        $this->assert_pdf_shows_issue($second, $first, $this->generate($customcert, $user));

        $baseurl = new moodle_url('/mod/customcert/view.php', ['id' => $cm->id]);
        $table = new report_table($customcert->id, $cm);
        $table->define_baseurl($baseurl);
        $table->setup();
        $table->query_db(10, false);
        // The export starts its output when created.
        ob_start();
        $export = new report_table($customcert->id, $cm, 'csv');
        $export->define_baseurl($baseurl);
        $export->setup();
        $export->query_db(10, false);
        ob_end_clean();

        // Each duplicate issue has its own row, in the web report and in the export.
        $this->assertSame(2, $table->totalrows);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($table->rawdata));
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($export->rawdata));

        foreach ([[$first, $second], [$second, $first]] as [$issue, $other]) {
            $row = $table->rawdata[$issue->id];
            $this->assertEquals($user->id, $row->id);
            $this->assertSame($issue->code, $row->code);
            $this->assertEquals($issue->timecreated, $row->timecreated);
            $expiry = expiry_element::calculate_expiry_time((int)$issue->timecreated, ['dateitem' => '-8']);
            $otherexpiry = expiry_element::calculate_expiry_time((int)$other->timecreated, ['dateitem' => '-8']);

            $html = $table->col_timeexpires($row);
            $this->assertStringContainsString(userdate($expiry, '%Y-%m-%d', 99, false, false), $html);
            $this->assertStringNotContainsString(userdate($otherexpiry, '%Y-%m-%d', 99, false, false), $html);
            $this->assertSame(userdate($expiry, '%Y-%m-%d %H:%M'), $export->col_timeexpires($row));

            // The download link identifies the row's issue, and the certificate downloaded for it is that issue's.
            $this->assertSame(1, preg_match('/href="([^"]+)"/', $table->col_download($row), $matches));
            $url = new moodle_url(html_entity_decode($matches[1]));
            $this->assertEquals($user->id, $url->get_param('downloadissue'));
            $this->assertEquals($issue->id, $url->get_param('issueid'));
            $pdf = pdf_generation_service::create()->generate_pdf(
                $this->get_template($customcert),
                false,
                (int)$url->get_param('downloadissue'),
                true,
                issueid: (int)$url->get_param('issueid')
            );
            $this->assert_pdf_shows_issue($issue, $other, $pdf);
        }

        // The expiry of an issue that is not the row's user's issue of the certificate is never shown.
        [$otheruser, $otherissue] = $this->create_duplicate_issues($customcert, [], []);
        $row = (object)((array)$user + ['issueid' => $otherissue->id]);
        $this->assertSame('', $table->col_timeexpires($row));
        $this->assertSame(0, expiry_element::get_expiry_date((int)$customcert->id, (int)$otheruser->id, (int)$first->id));
    }

    /**
     * The mobile activity shows the issue whose certificate is served, and recipients download their row's issue.
     */
    public function test_mobile_activity_shows_the_served_issue(): void {
        global $DB;

        $customcert = $this->create_certificate_with_issue_elements(true);
        [$user, $first, $second] = $this->create_duplicate_issues(
            $customcert,
            ['emailed' => 0, 'studentemailed' => 0],
            ['emailed' => 1, 'studentemailed' => 1]
        );
        $this->generate($customcert, $user);
        // The most recent issue is no longer preferred, but its stored copy is still served.
        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $first->id]);
        $DB->set_field('customcert_issues', 'timecreated', self::SECOND_TIME + 1, ['id' => $first->id]);
        $first->timecreated = self::SECOND_TIME + 1;

        $args = ['cmid' => $customcert->cmid, 'appversioncode' => 44000];
        $this->setUser($user);
        $html = mobile::mobile_view_activity($args)['templates'][0]['html'];
        $this->assertStringContainsString('{{ ' . $second->timecreated . ' * 1000', $html);
        $this->assertStringNotContainsString('{{ ' . $first->timecreated . ' * 1000', $html);

        // A teacher's list of recipients has a row for each issue, which downloads that issue.
        [, $singleissueid] = $this->issue_to_new_user($customcert);
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $customcert->course, 'editingteacher');
        $this->setUser($teacher);
        $html = html_entity_decode(mobile::mobile_view_activity($args)['templates'][0]['html']);
        $this->assertStringContainsString("plugin.mod_customcert.listofissuedcertificates' | translate: { \$a: 3 }", $html);
        foreach ([$first->id, $second->id, $singleissueid] as $issueid) {
            $this->assertStringContainsString('issueid=' . $issueid . "'", $html);
        }
        foreach ([$first, $second] as $issue) {
            $this->assertStringContainsString('{{ ' . $issue->timecreated . ' * 1000', $html);
        }
    }
}

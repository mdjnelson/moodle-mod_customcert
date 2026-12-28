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
use mod_customcert\service\certificate_email_service;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\task\email_certificate_task;
use mod_customcert\tests\fixtures\fake_language_packs;
use mod_customcert\tests\fixtures\throwing_string_manager;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/fake_language_packs.php');

/**
 * Tests the language certificate emails are sent in (#1313).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\issue_email_repository::class, 'get_user_for_issue')]
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_email_service::class, 'send_issue')]
final class certificate_email_language_test extends advanced_testcase {
    use fake_language_packs;

    /** @var string[] Language codes of the fake packs, each marking the strings it translates with its own code. */
    private const LANGUAGES = ['es', 'fr', 'de'];

    /** @var string|null The site's language list before a test restricted it, or null when it was not set. */
    private ?string $originallanglist = null;

    /** @var string|null The custom string manager class before a test replaced it, or null when it was not set. */
    private ?string $originalstringmanager = null;

    /** @var string[] Local customisation files created for the fake packs, which are the only ones removed. */
    private array $createdfiles = [];

    /** @var string[] Local customisation directories created for the fake packs, which are the only ones removed. */
    private array $createddirs = [];

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/customcert/tests/fixtures/throwing_string_manager.php');
        parent::setUpBeforeClass();
    }

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->originallanglist = $CFG->langlist ?? null;
        $this->originalstringmanager = $CFG->config_php_settings['customstringmanager'] ?? null;

        // The strings are local customisations, so that any installed language pack is left untouched.
        foreach (self::LANGUAGES as $code) {
            if (file_exists($CFG->dataroot . '/lang/' . $code . '_local/customcert.php')) {
                $this->markTestSkipped("The $code language already has local customisations of the certificate strings");
            }
        }
        $this->install_fake_languages(self::LANGUAGES);
        $names = '{$a->courseshortname} {$a->coursefullname} {$a->certificatename}';
        foreach (self::LANGUAGES as $code) {
            $strings = [
                'emailstudentsubject' => "[$code] student subject {\$a->coursefullname}: {\$a->certificatename}",
                'emailstudentgreeting' => "[$code] student greeting",
                'emailstudentbody' => "[$code] student html body $names",
                'emailstudentbodyplaintext' => "[$code] student body $names",
                'emailstudentfooter' => "[$code] student footer",
                'emailnonstudentsubject' => "[$code] other subject {\$a->coursefullname}: {\$a->certificatename}",
                'emailnonstudentgreeting' => "[$code] other greeting",
                'emailnonstudentbody' => "[$code] other html body $names",
                'emailnonstudentbodyplaintext' => "[$code] other body $names",
                'emailnonstudentfooter' => "[$code] other footer",
            ];
            $contents = "<?php\n";
            foreach ($strings as $identifier => $string) {
                $contents .= "\$string['$identifier'] = '$string';\n";
            }
            $dir = $CFG->dataroot . '/lang/' . $code . '_local';
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
                $this->createddirs[] = $dir;
            }
            file_put_contents($dir . '/customcert.php', $contents);
            $this->createdfiles[] = $dir . '/customcert.php';
        }
        get_string_manager()->reset_caches(true);
    }

    #[\Override]
    protected function tearDown(): void {
        global $CFG;

        foreach ($this->createdfiles as $file) {
            @unlink($file);
        }
        foreach ($this->createddirs as $dir) {
            @rmdir($dir);
        }
        $this->createdfiles = [];
        $this->createddirs = [];
        // The string manager is a singleton, so it must not keep a restricted list of languages for later tests.
        if ($this->originallanglist === null) {
            unset($CFG->langlist);
        } else {
            $CFG->langlist = $this->originallanglist;
        }
        if ($this->originalstringmanager === null) {
            unset($CFG->config_php_settings['customstringmanager']);
        } else {
            $CFG->config_php_settings['customstringmanager'] = $this->originalstringmanager;
        }
        get_string_manager(true);
        $this->remove_fake_language_packs();
        parent::tearDown();
    }

    /**
     * Restrict the languages the site offers, which excludes the site language.
     *
     * @param string[] $offered The language codes to offer.
     */
    private function restrict_languages(array $offered = self::LANGUAGES): void {
        global $CFG;

        $CFG->langlist = implode(',', $offered);
        get_string_manager(true);
        $this->assertArrayNotHasKey($CFG->lang, get_string_manager()->get_list_of_translations());
    }

    /**
     * Create a certificate with one element in a new course, and a student in it.
     *
     * @param array $courseoptions Course options.
     * @param array $certoptions Certificate options.
     * @param string $studentlang The student's preferred language.
     * @return array [customcert, course, student]
     */
    private function create_certificate(array $courseoptions, array $certoptions, string $studentlang): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course($courseoptions);
        $customcert = $this->getDataGenerator()->create_module(
            'customcert',
            $certoptions + ['course' => $course->id, 'emailstudents' => 1]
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
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lang' => $studentlang]);

        return [$customcert, $course, $student];
    }

    /**
     * Issue the certificate to the student and send the emails, directly or through an ad hoc task.
     *
     * @param stdClass $customcert
     * @param stdClass $student
     * @param bool $useadhoc
     * @return stdClass[] The emails sent, keyed by recipient address.
     */
    private function issue_and_send(stdClass $customcert, stdClass $student, bool $useadhoc = false): array {
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$student->id);

        $sink = $this->redirectEmails();
        if ($useadhoc) {
            $task = new email_certificate_task();
            $task->set_custom_data((object)['issueid' => $issueid, 'customcertid' => (int)$customcert->id]);
            manager::queue_adhoc_task($task);
            $this->runAdhocTasks(email_certificate_task::class);
        } else {
            certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        }
        $emails = [];
        foreach ($sink->get_messages() as $message) {
            $emails[$message->to] = $message;
        }
        $sink->close();

        return $emails;
    }

    /**
     * Get the decoded HTML part of an email from the mail sink.
     *
     * @param stdClass $email
     * @return string|null The HTML, or null when the email is plain text only.
     */
    private function get_html_part(stdClass $email): ?string {
        if (!preg_match('/Content-Type: text\/html[^\r\n]*\R(?:[^\r\n]+\R)*\R(.*?)\R--/s', $email->body, $matches)) {
            return null;
        }

        return quoted_printable_decode($matches[1]);
    }

    /**
     * Assert that the email was sent in the language, or in the site language for null, for the subject and message.
     *
     * @param string|null $expected The language code expected, or null for the site language.
     * @param stdClass $email
     * @param string $kind The kind of email, student or other.
     */
    private function assert_email_language(?string $expected, stdClass $email, string $kind): void {
        $html = $this->get_html_part($email);
        if ($html === null) {
            // Only the external addresses have no mail format, so they are sent plain text only.
            $this->assertSame('other@example.com', $email->to);
        }
        foreach (self::LANGUAGES as $code) {
            $present = $code === $expected;
            $subject = "[$code] $kind subject";
            $greeting = "[$code] $kind greeting";
            $body = "[$code] $kind body";
            $this->assertSame($present, str_starts_with($email->subject, $subject), "Subject language $code: $email->subject");
            $this->assertSame($present, str_contains($email->body, $greeting), "Greeting language $code");
            $this->assertSame($present, str_contains($email->body, $body), "Body language $code");
            if ($html !== null) {
                $this->assertSame($present, str_contains($html, $greeting), "HTML greeting language $code");
                $this->assertSame($present, str_contains($html, "[$code] $kind html body"), "HTML body language $code");
                $this->assertSame($present, str_contains($html, "[$code] $kind footer"), "HTML footer language $code");
            }
        }
        if ($expected === null) {
            $this->assertStringContainsString('Attached is', $html ?? $email->body);
        }
    }

    /**
     * Languages of the activity, course and student, and the language the student's email is sent in.
     *
     * @return array
     */
    public static function student_language_provider(): array {
        return [
            'Neither forced, student preference used' => ['', '', 'es', 'es'],
            'Neither forced, another student preference used' => ['', '', 'fr', 'fr'],
            'Activity language forced over course and student' => ['fr', 'de', 'es', 'fr'],
            'Activity language forced over student' => ['fr', '', 'es', 'fr'],
            'Course language forced over student' => ['', 'de', 'es', 'de'],
            'No preference falls back to the site language' => ['', '', '', null],
        ];
    }

    /**
     * The student email subject and message are in the language resolved for the student.
     *
     * @param string $certlang The activity language.
     * @param string $courselang The course language.
     * @param string $studentlang The student's preferred language.
     * @param string|null $expected The language code expected, or null for the site language.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('student_language_provider')]
    public function test_student_email_language(
        string $certlang,
        string $courselang,
        string $studentlang,
        ?string $expected
    ): void {
        [$customcert, , $student] = $this->create_certificate(['lang' => $courselang], ['language' => $certlang], $studentlang);
        $originallang = current_language();

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertSame([$student->email], array_keys($emails));
        $this->assert_email_language($expected, $emails[$student->email], 'student');
        $this->assertSame($originallang, current_language());
    }

    /**
     * The student email is in the student's preferred language when sent by the ad hoc task.
     */
    public function test_student_email_language_when_sent_by_adhoc_task(): void {
        [$customcert, , $student] = $this->create_certificate([], [], 'es');

        $emails = $this->issue_and_send($customcert, $student, true);

        $this->assertSame([$student->email], array_keys($emails));
        $this->assert_email_language('es', $emails[$student->email], 'student');
    }

    /**
     * Other recipients keep their own language, the attachment is still generated and the issue is still processed.
     */
    public function test_other_recipients_and_processing_preserved(): void {
        global $CFG, $DB;

        [$customcert, $course, $student] = $this->create_certificate(
            [],
            ['emailteachers' => 1, 'emailothers' => 'other@example.com'],
            'es'
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'fr']);
        $attachments = count(glob($CFG->tempdir . '/certificate/attachment/*.pdf') ?: []);

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing([$student->email, $teacher->email, 'other@example.com'], array_keys($emails));
        $this->assert_email_language('es', $emails[$student->email], 'student');
        // Teachers use their own preference and other addresses, with no preference, use the site language.
        $this->assert_email_language('fr', $emails[$teacher->email], 'other');
        $this->assert_email_language(null, $emails['other@example.com'], 'other');
        // One attachment is generated and shared by all recipients.
        $this->assertCount($attachments + 1, glob($CFG->tempdir . '/certificate/attachment/*.pdf') ?: []);
        $issue = $DB->get_record('customcert_issues', ['customcertid' => $customcert->id, 'userid' => $student->id]);
        $this->assertEquals(1, $issue->emailed);
        $this->assertEquals(1, $issue->studentemailed);
    }

    /**
     * Other addresses are emailed in the original language, even when no student or teacher is emailed first.
     */
    public function test_other_only_email_not_in_student_language(): void {
        [$customcert, , $student] = $this->create_certificate(
            [],
            ['emailstudents' => 0, 'emailothers' => 'other@example.com'],
            'es'
        );
        $originallang = current_language();

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertSame(['other@example.com'], array_keys($emails));
        $this->assert_email_language(null, $emails['other@example.com'], 'other');
        $this->assertSame($originallang, current_language());
    }

    /**
     * Get a multilingual value with the language code in each translation.
     *
     * @param string $base The text before the language code.
     * @return string
     */
    private function multilang_value(string $base): string {
        $value = '';
        foreach (['en', ...self::LANGUAGES] as $code) {
            $value .= '<span lang="' . $code . '" class="multilang">' . $base . ' ' . $code . '</span>';
        }

        return $value;
    }

    /**
     * Create a certificate with multilingual course and certificate names, and a student in it.
     *
     * @param array $courseoptions Course options.
     * @param array $certoptions Certificate options.
     * @param string $studentlang The student's preferred language.
     * @return array [customcert, course, student]
     */
    private function create_multilang_certificate(array $courseoptions, array $certoptions, string $studentlang): array {
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', 1);

        return $this->create_certificate(
            $courseoptions + [
                'shortname' => $this->multilang_value('Short'),
                'fullname' => $this->multilang_value('Full'),
            ],
            $certoptions + ['name' => $this->multilang_value('Cert')],
            $studentlang
        );
    }

    /**
     * Assert that the names in the subject and in the HTML and plain text messages are in the language.
     *
     * @param string $code The language code of the names expected, and not of the others.
     * @param stdClass $email
     * @param string $kind The kind of email, student or other.
     */
    private function assert_names_language(string $code, stdClass $email, string $kind): void {
        $html = $this->get_html_part($email);
        // External addresses are sent plain text only, with no HTML part.
        if ($email->to === 'other@example.com') {
            $this->assertNull($html, 'The external address email has no HTML part');
        } else {
            $this->assertNotNull($html, 'The email has an HTML part');
        }
        $this->assertSame(
            1,
            preg_match('/Content-Type: text\/plain[^\r\n]*\R(?:[^\r\n]+\R)*\R(.*?)\R--/s', $email->body, $matches),
            'The email has a plain text part'
        );
        $text = quoted_printable_decode($matches[1]);
        $parts = ['subject' => $email->subject, 'text' => $text] + ($html === null ? [] : ['html' => $html]);
        foreach ($parts as $part => $content) {
            $content = preg_replace('/\s+/', ' ', $content);
            // The English strings do not include the course short name.
            $bases = $code === 'en' ? ['Cert', 'Full'] : ['Cert', 'Short', 'Full'];
            foreach ($part === 'subject' ? ['Cert', 'Full'] : $bases as $base) {
                foreach (['en', ...self::LANGUAGES] as $other) {
                    $this->assertSame(
                        $other === $code,
                        str_contains($content, "$base $other"),
                        "The $part has the $base name in $other: $content"
                    );
                }
            }
        }
        if ($code !== 'en') {
            $this->assertStringContainsString("[$code] $kind", $email->subject);
        }
    }

    /**
     * The names in the student email are in the language resolved for the student.
     *
     * @param string $certlang The activity language.
     * @param string $courselang The course language.
     * @param string $studentlang The student's preferred language.
     * @param string|null $expected The language code expected, or null for the site language.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('student_language_provider')]
    public function test_student_email_names_in_resolved_language(
        string $certlang,
        string $courselang,
        string $studentlang,
        ?string $expected
    ): void {
        [$customcert, , $student] = $this->create_multilang_certificate(
            ['lang' => $courselang],
            ['language' => $certlang],
            $studentlang
        );

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertSame([$student->email], array_keys($emails));
        $this->assert_names_language($expected ?? 'en', $emails[$student->email], 'student');
    }

    /**
     * Each recipient gets the names in their own language, and the language is restored between recipients.
     */
    public function test_names_in_each_recipients_language(): void {
        global $SESSION;

        [$customcert, $course, $student] = $this->create_multilang_certificate(
            [],
            ['emailteachers' => 1, 'emailothers' => 'other@example.com'],
            'es'
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'fr']);
        $otherteacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'de']);

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing(
            [$student->email, $teacher->email, $otherteacher->email, 'other@example.com'],
            array_keys($emails)
        );
        $this->assert_names_language('es', $emails[$student->email], 'student');
        $this->assert_names_language('fr', $emails[$teacher->email], 'other');
        $this->assert_names_language('de', $emails[$otherteacher->email], 'other');
        // The external address has no language, so it keeps the one in effect after the others are restored.
        $this->assert_names_language('en', $emails['other@example.com'], 'other');
        $this->assertSame('en', current_language());
        $this->assertEmpty($SESSION->forcelang ?? '');
    }

    /**
     * A forced activity or course language applies to the names for a teacher, over their own language.
     *
     * @param string $certlang The activity language.
     * @param string $courselang The course language.
     * @param string $expected The language code expected.
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['fr', 'de', 'fr'], 'Activity language')]
    #[\PHPUnit\Framework\Attributes\TestWith(['', 'de', 'de'], 'Course language')]
    public function test_teacher_names_in_forced_language(string $certlang, string $courselang, string $expected): void {
        [$customcert, $course, $student] = $this->create_multilang_certificate(
            ['lang' => $courselang],
            ['language' => $certlang, 'emailstudents' => 0, 'emailteachers' => 1],
            'es'
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'es']);

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertSame([$teacher->email], array_keys($emails));
        $this->assert_names_language($expected, $emails[$teacher->email], 'other');
    }

    /**
     * An external address keeps the language in effect, including one forced before sending.
     */
    public function test_external_address_names_in_effective_language(): void {
        [$customcert, , $student] = $this->create_multilang_certificate(
            [],
            ['emailstudents' => 0, 'emailothers' => 'other@example.com'],
            'es'
        );
        $this->setUser($student);
        force_current_language('de');

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertSame(['other@example.com'], array_keys($emails));
        $this->assert_names_language('de', $emails['other@example.com'], 'other');
    }

    /**
     * The attachment filename keeps the names in the original language, not each recipient's.
     *
     * @param string $forcedlang The language forced before sending, or an empty string for none.
     * @param string $expected The language code of the names expected in the filename.
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['', 'en'], 'No forced language')]
    #[\PHPUnit\Framework\Attributes\TestWith(['de', 'de'], 'Forced language')]
    public function test_attachment_filename_in_original_language(string $forcedlang, string $expected): void {
        [$customcert, $course, $student] = $this->create_multilang_certificate(
            [],
            ['emailteachers' => 1, 'emailothers' => 'other@example.com'],
            'es'
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'fr']);
        if ($forcedlang !== '') {
            $this->setUser($student);
            force_current_language($forcedlang);
        }

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing([$student->email, $teacher->email, 'other@example.com'], array_keys($emails));
        foreach ($emails as $email) {
            $this->assertStringContainsString("Short {$expected}_Cert {$expected}.pdf", $email->body);
        }
    }

    /**
     * Other addresses are emailed in the site language when it is not among the languages the site offers.
     */
    public function test_other_only_email_in_site_language_when_not_offered(): void {
        $this->restrict_languages();
        $name = '<span lang="en" class="multilang">English name</span><span lang="es" class="multilang">Nombre</span>';
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', 1);
        [$customcert, , $student] = $this->create_certificate(
            [],
            ['name' => $name, 'emailstudents' => 0, 'emailothers' => 'other@example.com'],
            'es'
        );

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertSame(['other@example.com'], array_keys($emails));
        $this->assert_email_language(null, $emails['other@example.com'], 'other');
        $this->assertStringContainsString('English name', $emails['other@example.com']->subject);
        $this->assertStringContainsString('_English name.pdf', $emails['other@example.com']->body);
    }

    /**
     * Other addresses are emailed in the site language after the student, whose language is restored.
     */
    public function test_other_email_after_student_when_site_language_not_offered(): void {
        $this->restrict_languages();
        [$customcert, , $student] = $this->create_certificate([], ['emailothers' => 'other@example.com'], 'es');

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing([$student->email, 'other@example.com'], array_keys($emails));
        $this->assert_email_language('es', $emails[$student->email], 'student');
        $this->assert_email_language(null, $emails['other@example.com'], 'other');
    }

    /**
     * Other addresses are emailed in the site language after the student and a teacher in other languages.
     */
    public function test_other_email_after_student_and_teacher_when_site_language_not_offered(): void {
        $this->restrict_languages();
        [$customcert, $course, $student] = $this->create_certificate(
            [],
            ['emailteachers' => 1, 'emailothers' => 'other@example.com'],
            'es'
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'fr']);

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing([$student->email, $teacher->email, 'other@example.com'], array_keys($emails));
        $this->assert_email_language('es', $emails[$student->email], 'student');
        $this->assert_email_language('fr', $emails[$teacher->email], 'other');
        $this->assert_email_language(null, $emails['other@example.com'], 'other');
    }

    /**
     * A language already forced when sending is restored after each recipient, and used for the other addresses.
     */
    public function test_previously_forced_language_restored(): void {
        global $SESSION;

        [$customcert, $course, $student] = $this->create_certificate(
            [],
            ['emailteachers' => 1, 'emailothers' => 'other@example.com'],
            'es'
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'fr']);
        $this->setUser($student);
        force_current_language('de');

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing([$student->email, $teacher->email, 'other@example.com'], array_keys($emails));
        $this->assert_email_language('es', $emails[$student->email], 'student');
        $this->assert_email_language('fr', $emails[$teacher->email], 'other');
        $this->assert_email_language('de', $emails['other@example.com'], 'other');
        $this->assertSame('de', $SESSION->forcelang);
    }

    /**
     * A previously forced language that the site does not offer is restored, and used for the other addresses.
     *
     * @param bool $withteacher Whether a teacher is emailed, in another language, before the other address.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([false], 'Student and other address')]
    #[\PHPUnit\Framework\Attributes\TestWith([true], 'Student, teacher and other address')]
    public function test_previously_forced_language_not_offered_restored(bool $withteacher): void {
        global $SESSION;

        [$customcert, $course, $student] = $this->create_certificate(
            [],
            ['emailteachers' => (int)$withteacher, 'emailothers' => 'other@example.com'],
            'es'
        );
        $recipients = [$student->email, 'other@example.com'];
        if ($withteacher) {
            $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => 'fr']);
            $recipients[] = $teacher->email;
        }
        $this->setUser($student);
        force_current_language('de');
        $this->restrict_languages(['es', 'fr']);
        $this->assertArrayNotHasKey('de', get_string_manager()->get_list_of_translations());

        $emails = $this->issue_and_send($customcert, $student);

        $this->assertEqualsCanonicalizing($recipients, array_keys($emails));
        $this->assert_email_language('es', $emails[$student->email], 'student');
        if ($withteacher) {
            $this->assert_email_language('fr', $emails[$teacher->email], 'other');
        }
        $this->assert_email_language('de', $emails['other@example.com'], 'other');
        $this->assertSame('de', $SESSION->forcelang);
    }

    /**
     * A previously forced language that the site does not offer is restored when generating the PDF fails.
     */
    public function test_previously_forced_language_not_offered_restored_when_pdf_fails(): void {
        global $DB, $SESSION;

        [$customcert, , $student] = $this->create_certificate([], [], 'es');
        // An unknown font fails rendering the PDF once its language is switched, which cannot be restored by the PDF.
        $DB->set_field('customcert_elements', 'element', 'text');
        $DB->set_field('customcert_elements', 'data', json_encode(['font' => 'unknownfont', 'text' => 'Text']));
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$student->id);
        $this->setUser($student);
        force_current_language('de');
        $this->restrict_languages(['es', 'fr']);
        $sink = $this->redirectEmails();

        $message = null;
        try {
            certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        } catch (\Exception $exception) {
            $message = $exception->getMessage();
        }

        $this->assertStringContainsString('TCPDF ERROR', (string)$message);
        $this->assertSame('de', $SESSION->forcelang);
        $this->assertSame('de', current_language());
        $this->assertSame(0, $sink->count());
        $sink->close();
    }

    /**
     * Which recipient's email fails, with the certificate options and teacher language that switch the language for it.
     *
     * @return array
     */
    public static function failed_send_provider(): array {
        return [
            'Student' => [['language' => 'fr'], 'es'],
            'Teacher' => [['emailstudents' => 0, 'emailteachers' => 1], 'fr'],
        ];
    }

    /**
     * The language is restored when sending fails after switching it, for a recipient who is already the current user.
     *
     * @param array $certoptions The certificate options.
     * @param string $teacherlang The language of the teacher.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failed_send_provider')]
    public function test_language_restored_when_send_fails(array $certoptions, string $teacherlang): void {
        global $CFG, $SESSION;

        [$customcert, $course, $student] = $this->create_certificate([], $certoptions, 'es');
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['lang' => $teacherlang]);
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$student->id);
        $this->setUser($student);
        $this->assertSame('es', current_language());
        $CFG->config_php_settings['customstringmanager'] = throwing_string_manager::class;
        get_string_manager(true);
        $sink = $this->redirectEmails();

        try {
            certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
            $this->fail('The exception was not thrown');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Send failed', $exception->getMessage());
        }

        $this->assertSame('es', current_language());
        $this->assertEmpty($SESSION->forcelang ?? '');
        $sink->close();
    }
}

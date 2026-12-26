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
use filter_manager;
use mod_customcert\output\email_certificate;
use mod_customcert\service\certificate_email_service;
use stdClass;

/**
 * Tests for customised certificate email subjects and messages (#1303).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(certificate_email_service::class, 'send_issue')]
final class certificate_email_customisation_test extends advanced_testcase {
    /** @var string Address emailed as an "other" recipient. */
    private const string OTHER = 'other@example.com';

    #[\Override]
    public function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
        set_config('sendcoursewelcomemessage', 0, 'enrol_manual');
    }

    /**
     * Create a certificate emailing the student, a teacher and another address, and issue it to a student.
     *
     * @param array $options Activity options.
     * @param array $course Course options.
     * @param array $student Student options.
     * @return array [customcert, student, teacher]
     */
    private function create_issue(array $options = [], array $course = [], array $student = []): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course($course + [
            'fullname' => 'Arts & <b>Crafts</b> 101',
            'shortname' => 'A&C',
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', $student + [
            'firstname' => 'Zoë',
            'lastname' => 'O\'Brien & "Søn" 李',
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $customcert = $this->getDataGenerator()->create_module('customcert', $options + [
            'course' => $course->id,
            'name' => 'Café & Crème',
            'emailstudents' => 1,
            'emailteachers' => 1,
            'emailothers' => self::OTHER,
        ]);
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

        return [$customcert, $student, $teacher];
    }

    /**
     * Send the certificate issued to a user and return the emails by recipient address.
     *
     * @param stdClass $customcert
     * @param stdClass $user
     * @return array<string, stdClass> Each email has the subject, plain text and HTML body.
     */
    private function send(stdClass $customcert, stdClass $user): array {
        $issueid = $this->getDataGenerator()->get_plugin_generator('mod_customcert')->create_issue([
            'cmid' => $customcert->cmid,
            'userid' => $user->id,
        ]);

        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $messages = $sink->get_messages();
        $sink->close();

        $emails = [];
        foreach ($messages as $message) {
            $parts = $this->get_body_parts($message->body);
            $emails[$message->to] = (object)[
                'subject' => $message->subject,
                'text' => $parts['text'],
                'html' => $parts['html'],
            ];
        }

        return $emails;
    }

    /**
     * Split a multipart email body into its decoded plain text and HTML parts.
     *
     * @param string $body
     * @return array{text: string, html: string}
     */
    private function get_body_parts(string $body): array {
        $parts = ['text' => '', 'html' => ''];
        foreach (preg_split('/^--b\d+=_[\w-]+(?:--)?\s*$/m', $body) as $part) {
            if (!str_contains($part, 'Content-Type: text/')) {
                continue;
            }
            [$headers, $content] = array_pad(preg_split('/\r?\n\r?\n/', $part, 2), 2, '');
            if (stripos($headers, 'quoted-printable') !== false) {
                $content = quoted_printable_decode($content);
            } else if (stripos($headers, 'base64') !== false) {
                $content = base64_decode($content);
            }
            $parts[stripos($headers, 'text/html') !== false ? 'html' : 'text'] = trim(str_replace("\r\n", "\n", $content));
        }

        return $parts;
    }

    /**
     * Collapse whitespace, as Moodle wraps long lines in the plain text part of an email.
     *
     * @param string $text
     * @return string
     */
    private function unwrap(string $text): string {
        return preg_replace('/\s+/u', ' ', $text);
    }

    /**
     * With nothing configured the emails are the same as they have always been.
     */
    public function test_defaults_are_unchanged(): void {
        [$customcert, $student, $teacher] = $this->create_issue();

        $emails = $this->send($customcert, $student);

        $this->assertCount(3, $emails);
        $subject = 'Arts & Crafts 101: Café & Crème';
        $name = fullname($student);
        $link = (new \moodle_url('/mod/customcert/view.php', ['id' => $customcert->cmid]))->out(false);

        $this->assertSame($subject, $emails[$student->email]->subject);
        $this->assertStringContainsString("Dear $name", $this->unwrap($emails[$student->email]->text));
        $this->assertStringContainsString(
            "Attached is your certificate 'Café & Crème' for the course 'Arts & Crafts 101'.",
            $this->unwrap($emails[$student->email]->text)
        );
        $this->assertStringContainsString(
            "Attached is your certificate 'Café &amp; Crème' for the course 'Arts &amp; Crafts 101'.",
            preg_replace('/\s+/', ' ', $emails[$student->email]->html)
        );
        $this->assertStringContainsString('View certificate</a>', $emails[$student->email]->html);
        $this->assertStringContainsString(htmlspecialchars($link, ENT_COMPAT), $emails[$student->email]->html);

        foreach ([$teacher->email, self::OTHER] as $address) {
            $this->assertSame($subject, $emails[$address]->subject);
            $this->assertStringStartsWith('Hi', $emails[$address]->text);
            $this->assertStringContainsString('Attached is the certificate', $emails[$address]->text);
        }
        // Only users get HTML email, an address with no account is sent plain text.
        $this->assertStringContainsString('View certificate report</a>', $emails[$teacher->email]->html);
        $this->assertSame('', $emails[self::OTHER]->html);
    }

    /**
     * Existing language customisations are used when there are no overrides, in the recipient's language.
     */
    public function test_language_strings_are_used_without_overrides(): void {
        global $CFG, $DB;

        foreach (['xx', 'yy'] as $code) {
            $dir = $CFG->dataroot . '/lang/' . $code;
            check_dir_exists($dir);
            file_put_contents(
                $dir . '/langconfig.php',
                "<?php\n\$string['thislanguage'] = '$code';\n\$string['parentlanguage'] = 'en';\n"
            );
            file_put_contents(
                $dir . '/customcert.php',
                "<?php\n\$string['emailstudentsubject'] = '$code student: {\$a->certificatename}';\n"
                . "\$string['emailnonstudentsubject'] = '$code other: {\$a->certificatename}';\n"
            );
        }
        get_string_manager()->reset_caches(true);

        // The activity language applies to every recipient.
        [$customcert, $student, $teacher] = $this->create_issue(['language' => 'xx']);
        $emails = $this->send($customcert, $student);
        $this->assertSame('xx student: Café & Crème', $emails[$student->email]->subject);
        $this->assertSame('xx other: Café & Crème', $emails[$teacher->email]->subject);

        // Otherwise a teacher's own language is used.
        [$customcert, $student, $teacher] = $this->create_issue([], ['shortname' => 'A&C 2']);
        $DB->set_field('user', 'lang', 'yy', ['id' => $teacher->id]);
        $emails = $this->send($customcert, $student);
        $this->assertSame('Arts & Crafts 101: Café & Crème', $emails[$student->email]->subject);
        $this->assertSame('yy other: Café & Crème', $emails[$teacher->email]->subject);
    }

    /**
     * Site-wide overrides apply to students and to teachers and others independently.
     */
    public function test_site_overrides_are_independent_for_students_and_others(): void {
        [$customcert, $student, $teacher] = $this->create_issue();
        set_config('emailstudentsubject', 'Site student: {CERTIFICATE_NAME}', 'customcert');
        set_config('emailstudentmessage', "Congratulations {USER_FULL_NAME}!\n{CERTIFICATE_LINK}", 'customcert');

        $emails = $this->send($customcert, $student);

        $this->assertSame('Site student: Café & Crème', $emails[$student->email]->subject);
        $studenttext = $this->unwrap($emails[$student->email]->text);
        $this->assertStringStartsWith('Congratulations ' . fullname($student) . '! ', $studenttext);
        $this->assertStringNotContainsString('Dear', $emails[$student->email]->text);
        $this->assertStringNotContainsString('Dear', $emails[$student->email]->html);

        // The others keep the default subject and message.
        foreach ([$teacher->email, self::OTHER] as $address) {
            $this->assertSame('Arts & Crafts 101: Café & Crème', $emails[$address]->subject);
            $this->assertStringContainsString('Attached is the certificate', $emails[$address]->text);
        }
    }

    /**
     * Site-wide overrides for teachers and others leave the student email alone.
     */
    public function test_non_student_site_override_leaves_student_default(): void {
        [$customcert, $student, $teacher] = $this->create_issue();
        set_config('emailnonstudentsubject', 'Issued: {USER_FULL_NAME}', 'customcert');
        set_config('emailnonstudentmessage', 'Certificate for {USER_FULL_NAME} in {COURSE_SHORT_NAME}', 'customcert');

        $emails = $this->send($customcert, $student);

        $this->assertSame('Arts & Crafts 101: Café & Crème', $emails[$student->email]->subject);
        $this->assertStringContainsString('Dear', $emails[$student->email]->text);

        foreach ([$teacher->email, self::OTHER] as $address) {
            $this->assertSame('Issued: ' . fullname($student), $emails[$address]->subject);
            $this->assertSame('Certificate for ' . fullname($student) . ' in A&C', $this->unwrap($emails[$address]->text));
        }
    }

    /**
     * An activity value is used instead of the site value, field by field.
     */
    public function test_activity_overrides_take_precedence_over_site_overrides(): void {
        [$customcert, $student, $teacher] = $this->create_issue([
            'emailstudentsubject' => 'Activity student subject',
            'emailnonstudentmessage' => 'Activity message',
            'emailnonstudentsubject' => '   ',
        ]);
        set_config('emailstudentsubject', 'Site student subject', 'customcert');
        set_config('emailstudentmessage', 'Site student message', 'customcert');
        set_config('emailnonstudentsubject', 'Site other subject', 'customcert');
        set_config('emailnonstudentmessage', 'Site other message', 'customcert');

        $emails = $this->send($customcert, $student);

        // Student: the activity subject, and the site message.
        $this->assertSame('Activity student subject', $emails[$student->email]->subject);
        $this->assertSame('Site student message', $emails[$student->email]->text);
        // Others: the site subject as the activity one is blank, and the activity message.
        foreach ([$teacher->email, self::OTHER] as $address) {
            $this->assertSame('Site other subject', $emails[$address]->subject);
            $this->assertSame('Activity message', $emails[$address]->text);
        }
        $this->assertSame("<p>\n    Activity message\n</p>", $emails[$teacher->email]->html);
    }

    /**
     * Placeholders are replaced in subjects and messages, including special characters and Unicode, and unknown
     * tokens are left as entered.
     */
    public function test_placeholders_are_replaced(): void {
        [$customcert, $student] = $this->create_issue([
            'emailstudentsubject' => '{COURSE_SHORT_NAME} / {COURSE_FULL_NAME} / {CERTIFICATE_NAME} {UNKNOWN}',
            'emailstudentmessage' => "{USER_FULL_NAME}\n{COURSE_SHORT_NAME}\n{COURSE_FULL_NAME}\n{CERTIFICATE_NAME}\n"
                . "{CERTIFICATE_LINK}\n{UNKNOWN} {user_full_name}",
        ]);

        $emails = $this->send($customcert, $student);
        $email = $emails[$student->email];
        $link = (new \moodle_url('/mod/customcert/view.php', ['id' => $customcert->cmid]))->out(false);

        $this->assertSame('A&C / Arts & Crafts 101 / Café & Crème {UNKNOWN}', $email->subject);
        $this->assertSame(
            fullname($student) . "\nA&C\nArts & Crafts 101\nCafé & Crème\n$link\n{UNKNOWN} {user_full_name}",
            $email->text
        );
    }

    /**
     * The HTML message escapes values and markup, keeps line breaks and links to the certificate, while the plain
     * text message is left as typed.
     */
    public function test_html_and_plain_text_are_safe(): void {
        [$customcert, $student] = $this->create_issue([
            'emailstudentmessage' => "Hi {USER_FULL_NAME} <script>alert(1)</script>\n{COURSE_FULL_NAME}\n{CERTIFICATE_LINK}",
        ]);

        $email = $this->send($customcert, $student)[$student->email];
        $link = (new \moodle_url('/mod/customcert/view.php', ['id' => $customcert->cmid]))->out(false);
        $escapedlink = htmlspecialchars($link, ENT_QUOTES);

        $this->assertStringNotContainsString('<script>', $email->html);
        $this->assertStringContainsString('Zoë O&#039;Brien &amp; &quot;Søn&quot; 李', $email->html);
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt;<br>\nArts &amp; Crafts 101<br>\n", $email->html);
        $this->assertStringContainsString("<a href=\"$escapedlink\">$escapedlink</a>", $email->html);

        // The text part is converted by Moodle from HTML, and still has the text as entered.
        $this->assertSame("Hi Zoë O'Brien & \"Søn\" 李 <script>alert(1)</script>\nArts & Crafts 101\n$link", $email->text);
    }

    /**
     * Install fake languages and turn on the multi-language filter for strings.
     */
    private function enable_multilang(): void {
        global $CFG;

        foreach (['xx', 'yy'] as $code) {
            $dir = $CFG->dataroot . '/lang/' . $code;
            check_dir_exists($dir);
            file_put_contents(
                $dir . '/langconfig.php',
                "<?php\n\$string['thislanguage'] = '$code';\n\$string['parentlanguage'] = 'en';\n"
            );
        }
        get_string_manager()->reset_caches(true);
        $CFG->stringfilters = 'multilang';
        $CFG->filterall = 1;
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_manager::reset_caches();
    }

    /**
     * Wrap text in a multi-language span.
     *
     * @param string $code
     * @param string $text
     * @return string
     */
    private function span(string $code, string $text): string {
        return "<span lang=\"$code\" class=\"multilang\">$text</span>";
    }

    /**
     * Multi-language content in an override is shown in the recipient's language.
     */
    public function test_multilang_override_uses_recipient_language(): void {
        $this->enable_multilang();
        $span = $this->span(...);

        [$customcert, $student, $teacher] = $this->create_issue([
            'language' => 'yy',
            'emailstudentsubject' => $span('xx', 'Hello {USER_FULL_NAME}') . $span('yy', 'Bonjour {USER_FULL_NAME}'),
            'emailstudentmessage' => $span('xx', 'Message xx') . $span('yy', 'Message yy'),
            'emailnonstudentsubject' => $span('xx', 'Other xx') . $span('yy', 'Other yy'),
            'emailnonstudentmessage' => $span('xx', 'Other message xx') . $span('yy', 'Other message yy'),
        ]);

        $emails = $this->send($customcert, $student);

        $this->assertSame('Bonjour ' . fullname($student), $emails[$student->email]->subject);
        $this->assertSame('Message yy', $emails[$student->email]->text);
        $this->assertSame('Other yy', $emails[$teacher->email]->subject);
        $this->assertSame('Other message yy', $emails[$teacher->email]->text);
    }

    /**
     * An override is shown to the student in their preferred language, while the other recipients keep the site language.
     */
    public function test_multilang_override_uses_student_preferred_language(): void {
        $this->enable_multilang();
        $span = $this->span(...);

        [$customcert, $student, $teacher] = $this->create_issue([
            'emailstudentsubject' => $span('xx', 'Hello {USER_FULL_NAME}') . $span('yy', 'Bonjour {USER_FULL_NAME}'),
            'emailstudentmessage' => $span('xx', 'Message xx') . $span('yy', 'Message yy'),
            'emailnonstudentsubject' => $span('xx', 'Other xx') . $span('yy', 'Other yy'),
        ], [], ['lang' => 'yy']);

        $emails = $this->send($customcert, $student);

        $this->assertSame('Bonjour ' . fullname($student), $emails[$student->email]->subject);
        $this->assertSame('Message yy', $emails[$student->email]->text);
        $this->assertSame('Other xx', $emails[$teacher->email]->subject);
        $this->assertSame('Other xx', $emails[self::OTHER]->subject);
    }

    /**
     * An activity override with no content in the recipient's language falls through to the site override,
     * and then to the default, for the subject and the message.
     */
    public function test_blank_override_in_recipient_language_falls_through(): void {
        $this->enable_multilang();
        $span = $this->span(...);
        $blankinyy = $span('xx', 'Activity') . $span('yy', ' ');
        $siteblankinyy = $span('xx', 'Site') . $span('yy', ' ');

        // Recipient language yy: the activity has no content, so the site one is used.
        [$customcert, $student] = $this->create_issue([
            'language' => 'yy',
            'emailstudentsubject' => $blankinyy,
            'emailstudentmessage' => $blankinyy,
        ]);
        set_config('emailstudentsubject', $span('xx', 'Site subject') . $span('yy', 'Sujet du site'), 'customcert');
        set_config('emailstudentmessage', $span('xx', 'Site message') . $span('yy', 'Message du site'), 'customcert');
        $email = $this->send($customcert, $student)[$student->email];
        $this->assertSame('Sujet du site', $email->subject);
        $this->assertSame('Message du site', $email->text);

        // Neither has content, so the defaults are used.
        set_config('emailstudentsubject', $siteblankinyy, 'customcert');
        set_config('emailstudentmessage', $siteblankinyy, 'customcert');
        $emails = $this->send($customcert, $this->getDataGenerator()->create_and_enrol(get_course($customcert->course)));
        $email = reset($emails);
        $this->assertSame('Arts & Crafts 101: Café & Crème', $email->subject);
        $this->assertStringContainsString('Dear', $email->text);

        // Recipient language xx: the activity has content.
        global $DB;
        $DB->set_field('customcert', 'language', 'xx', ['id' => $customcert->id]);
        $emails = $this->send($customcert, $this->getDataGenerator()->create_and_enrol(get_course($customcert->course)));
        $email = reset($emails);
        $this->assertSame('Activity', $email->subject);
        $this->assertSame('Activity', $email->text);
    }

    /**
     * The course and certificate name placeholders are in the recipient's language, as in the default strings.
     */
    public function test_name_placeholders_use_recipient_language(): void {
        global $CFG, $DB;

        $this->enable_multilang();
        // In language yy the full name is shown last name first.
        $CFG->fullnamedisplay = 'language';
        file_put_contents(
            $CFG->dataroot . '/lang/yy/moodle.php',
            "<?php\n\$string['fullnamedisplay'] = '{\$a->lastname} {\$a->firstname}';\n"
        );
        get_string_manager()->reset_caches(true);
        $span = $this->span(...);
        $placeholders = '{USER_FULL_NAME} / {COURSE_SHORT_NAME} / {COURSE_FULL_NAME} / {CERTIFICATE_NAME}';

        [$customcert, $student, $teacher] = $this->create_issue([
            'name' => $span('xx', 'Certificate xx') . $span('yy', 'Certificat yy'),
            'emailstudentsubject' => $placeholders,
            'emailnonstudentsubject' => $placeholders,
            'emailnonstudentmessage' => '{USER_FULL_NAME} / {COURSE_FULL_NAME} / {CERTIFICATE_NAME}',
        ], [
            'fullname' => $span('xx', 'Course xx') . $span('yy', 'Cours yy'),
            'shortname' => $span('xx', 'C xx') . $span('yy', 'C yy'),
        ]);
        $name = fullname($student);
        $this->assertNotSame($name, $student->lastname . ' ' . $student->firstname);

        // The student is emailed in the activity language, which a teacher's own language does not change.
        // The user name is formatted once, before the language switch, as in the default email.
        $DB->set_field('customcert', 'language', 'yy', ['id' => $customcert->id]);
        $emails = $this->send($customcert, $student);
        $this->assertSame("$name / C yy / Cours yy / Certificat yy", $emails[$student->email]->subject);
        $this->assertSame("$name / C yy / Cours yy / Certificat yy", $emails[$teacher->email]->subject);
        $this->assertSame("$name / Cours yy / Certificat yy", $this->unwrap($emails[$teacher->email]->text));

        $DB->set_field('customcert', 'emailnonstudentmessage', '', ['id' => $customcert->id]);
        $student3 = $this->getDataGenerator()->create_and_enrol(get_course($customcert->course));
        $default = $this->unwrap($this->send($customcert, $student3)[$teacher->email]->text);
        $this->assertStringContainsString("for '" . fullname($student3) . "'", $default);
        $this->assertStringNotContainsString($student3->lastname . ' ' . $student3->firstname, $default);

        // Without a forced language, a teacher gets their own language and the student the site one.
        $DB->set_field('customcert', 'language', '', ['id' => $customcert->id]);
        $DB->set_field('user', 'lang', 'yy', ['id' => $teacher->id]);
        $student2 = $this->getDataGenerator()->create_and_enrol(get_course($customcert->course));
        $emails = $this->send($customcert, $student2);
        $this->assertSame(
            fullname($student2) . ' / C yy / Cours yy / Certificat yy',
            $emails[$teacher->email]->subject
        );
        $this->assertSame(
            fullname($student2) . ' / C xx / Course xx / Certificate xx',
            $emails[$student2->email]->subject
        );
    }

    /**
     * A message is exported in the existing template variables, so that overridden email templates use it too.
     */
    public function test_message_is_exported_in_existing_template_variables(): void {
        global $PAGE;

        [$customcert] = $this->create_issue();
        $values = [
            'userfullname' => 'A <b>B</b>',
            'courseshortname' => 'C',
            'coursefullname' => 'D',
            'certificatename' => 'E',
            'link' => 'https://example.com/?a=1&b=2',
        ];
        $export = fn (array $messages) => (new email_certificate(
            true,
            'A <b>B</b>',
            'C',
            'D',
            'E',
            (int)$customcert->cmid,
            $messages,
            $values
        ))->export_for_template($PAGE->get_renderer('core'));

        $data = $export(['Hi {USER_FULL_NAME} <i>&</i> {CERTIFICATE_LINK}']);
        $this->assertSame('', $data->emailgreeting);
        $this->assertSame('', $data->emailfooter);
        $this->assertSame(
            'Hi A &lt;b&gt;B&lt;/b&gt; &lt;i&gt;&amp;&lt;/i&gt; <a href="https://example.com/?a=1&amp;b=2">'
                . 'https://example.com/?a=1&amp;b=2</a>',
            $data->emailbody
        );
        $this->assertSame(
            'Hi A &lt;b&gt;B&lt;/b&gt; &lt;i&gt;&amp;&lt;/i&gt; https://example.com/?a=1&amp;b=2',
            $data->emailbodyplaintext
        );
        $this->assertObjectNotHasProperty('hascustommessage', $data);

        // Without a message, the default strings are exported.
        $data = $export([]);
        $this->assertSame(get_string('emailstudentgreeting', 'customcert', 'A <b>B</b>'), $data->emailgreeting);
        $this->assertStringContainsString('View certificate</a>', $data->emailfooter);
        $this->assertStringContainsString("'E'", $data->emailbodyplaintext);
    }

    /**
     * Text entered in a message is kept as entered in both the plain text and HTML parts.
     */
    public function test_message_text_is_preserved_in_both_parts(): void {
        [$customcert, $student] = $this->create_issue([
            'emailstudentmessage' => "Code <ABC> & \"x\" 'y' &amp; &lt;DEF&gt; {CERTIFICATE_NAME}",
        ]);

        $email = $this->send($customcert, $student)[$student->email];

        $this->assertSame("Code <ABC> & \"x\" 'y' &amp; &lt;DEF&gt; Café & Crème", $email->text);
        $this->assertStringContainsString(
            'Code &lt;ABC&gt; &amp; &quot;x&quot; &#039;y&#039; &amp;amp; &amp;lt;DEF&amp;gt; Café &amp; Crème',
            $email->html
        );
    }

    /**
     * A subject or message of 0 is used.
     */
    public function test_zero_is_a_valid_subject_and_message(): void {
        [$customcert, $student] = $this->create_issue(['emailstudentsubject' => '0', 'emailstudentmessage' => '0']);

        $email = $this->send($customcert, $student)[$student->email];

        $this->assertSame('0', $email->subject);
        $this->assertSame('0', $email->text);
        $this->assertSame("<p>\n    0\n</p>", $email->html);
    }

    /**
     * A subject is a single line, and text that looks like an entity is kept as entered rather than decoded
     * into a line break.
     */
    public function test_subject_is_single_line_without_decoding_entities(): void {
        [$customcert, $student] = $this->create_issue([
            'emailstudentsubject' => "A&#10;B &amp; C\r\nD {CERTIFICATE_NAME}",
        ]);

        $email = $this->send($customcert, $student)[$student->email];

        $this->assertSame('A&#10;B &amp; C D Café & Crème', $email->subject);
        $this->assertStringNotContainsString("\n", $email->subject);
    }

    /**
     * An override does not change who is emailed, or what is recorded.
     */
    public function test_overrides_do_not_change_delivery(): void {
        global $DB;

        [$customcert, $student] = $this->create_issue(['emailstudentsubject' => 'S', 'emailnonstudentsubject' => 'N']);

        $emails = $this->send($customcert, $student);

        $this->assertCount(3, $emails);
        $issue = $DB->get_record('customcert_issues', ['customcertid' => $customcert->id, 'userid' => $student->id]);
        $this->assertEquals(1, $issue->emailed);
        $this->assertEquals(1, $issue->studentemailed);
    }
}

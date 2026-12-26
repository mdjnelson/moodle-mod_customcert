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
use context_system;
use filter_manager;
use mod_customcert\service\email_customisation;
use stdClass;

/**
 * Tests for resolving and rendering customised email subjects and messages (#1303).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(email_customisation::class)]
final class email_customisation_test extends advanced_testcase {
    /**
     * Template data for rendering.
     *
     * @param array $overrides Values to replace.
     * @return array
     */
    private function get_data(array $overrides = []): array {
        return $overrides + [
            'userfullname' => 'Ann Smith',
            'courseshortname' => 'C101',
            'coursefullname' => 'Course one',
            'certificatename' => 'Certificate',
            'link' => 'https://example.com/mod/customcert/view.php?id=7&foo=bar',
        ];
    }

    /**
     * Without an activity or site value, there are no templates.
     */
    public function test_get_templates_is_empty_when_not_configured(): void {
        $this->resetAfterTest();

        $this->assertSame([], email_customisation::get_templates(email_customisation::STUDENT_SUBJECT, null));
        $this->assertSame([], email_customisation::get_templates(email_customisation::STUDENT_SUBJECT, new stdClass()));
        $this->assertSame([], email_customisation::get_templates(
            email_customisation::STUDENT_SUBJECT,
            (object)['emailstudentsubject' => null]
        ));
    }

    /**
     * The activity value comes before the site value, and a value that is not set is left out.
     * Whitespace only counts as empty, but a value such as 0 does not.
     */
    public function test_get_templates_order(): void {
        $this->resetAfterTest();
        $field = email_customisation::NONSTUDENT_MESSAGE;

        set_config($field, '  Site message ', 'customcert');
        $this->assertSame(['Site message'], email_customisation::get_templates($field, null));
        $this->assertSame(['Site message'], email_customisation::get_templates($field, (object)[$field => null]));
        $this->assertSame(['Site message'], email_customisation::get_templates($field, (object)[$field => '']));
        $this->assertSame(['Site message'], email_customisation::get_templates($field, (object)[$field => " \n\t "]));

        $this->assertSame(
            ['Activity message', 'Site message'],
            email_customisation::get_templates($field, (object)[$field => 'Activity message'])
        );
        $this->assertSame(['0', 'Site message'], email_customisation::get_templates($field, (object)[$field => '0']));

        set_config($field, '   ', 'customcert');
        $this->assertSame([], email_customisation::get_templates($field, (object)[$field => '']));
    }

    /**
     * Student and non-student fields, and subject and message fields, are independent.
     */
    public function test_get_templates_fields_are_independent(): void {
        $this->resetAfterTest();
        set_config(email_customisation::STUDENT_SUBJECT, 'Site student subject', 'customcert');
        $customcert = (object)[email_customisation::NONSTUDENT_MESSAGE => 'Activity teacher message'];

        $this->assertSame(
            ['Site student subject'],
            email_customisation::get_templates(email_customisation::STUDENT_SUBJECT, $customcert)
        );
        $this->assertSame([], email_customisation::get_templates(email_customisation::STUDENT_MESSAGE, $customcert));
        $this->assertSame([], email_customisation::get_templates(email_customisation::NONSTUDENT_SUBJECT, $customcert));
        $this->assertSame(
            ['Activity teacher message'],
            email_customisation::get_templates(email_customisation::NONSTUDENT_MESSAGE, $customcert)
        );
    }

    /**
     * Every documented placeholder is replaced in plain text.
     */
    public function test_render_plain_replaces_all_placeholders(): void {
        $this->resetAfterTest();

        $text = email_customisation::render(
            '{USER_FULL_NAME}|{CERTIFICATE_NAME}|{COURSE_FULL_NAME}|{COURSE_SHORT_NAME}|{CERTIFICATE_LINK}',
            $this->get_data(),
            false,
            context_system::instance()
        );

        $this->assertSame('Ann Smith|Certificate|Course one|C101|https://example.com/mod/customcert/view.php?id=7&foo=bar', $text);
        $this->assertCount(5, email_customisation::PLACEHOLDERS);
    }

    /**
     * Unknown, lower case and malformed tokens are left as entered, and a placeholder may be used repeatedly.
     */
    public function test_render_leaves_unknown_tokens_untouched(): void {
        $this->resetAfterTest();

        $template = '{UNKNOWN} {user_full_name} {{USER_FULL_NAME}} {USER_FULL_NAME {USER_FULL_NAME} %USER_FULL_NAME% $1 \1';
        $this->assertSame(
            '{UNKNOWN} {user_full_name} {Ann Smith} {USER_FULL_NAME Ann Smith %USER_FULL_NAME% $1 \1',
            email_customisation::render($template, $this->get_data(), false, context_system::instance())
        );
    }

    /**
     * A substituted value is not itself searched for placeholders.
     */
    public function test_render_does_not_substitute_inside_values(): void {
        $this->resetAfterTest();
        $data = $this->get_data(['userfullname' => '{COURSE_FULL_NAME}', 'certificatename' => '{USER_FULL_NAME}']);

        $this->assertSame(
            '{COURSE_FULL_NAME} / {USER_FULL_NAME}',
            email_customisation::render('{USER_FULL_NAME} / {CERTIFICATE_NAME}', $data, false, context_system::instance())
        );
    }

    /**
     * Course and certificate names (as returned by format_string()) are converted to plain text for plain output,
     * and special characters and Unicode are kept.
     */
    public function test_render_plain_text_values(): void {
        $this->resetAfterTest();
        $data = $this->get_data([
            'userfullname' => 'Zoë <O\'Brien> & "Søn" 李',
            'coursefullname' => 'Arts &amp; <b>Crafts</b> &quot;101&quot;',
            'certificatename' => 'Café &amp; Crème 😀',
        ]);

        $this->assertSame(
            'Zoë <O\'Brien> & "Søn" 李 | Arts & Crafts "101" | Café & Crème 😀',
            email_customisation::render(
                '{USER_FULL_NAME} | {COURSE_FULL_NAME} | {CERTIFICATE_NAME}',
                $data,
                false,
                context_system::instance()
            )
        );
    }

    /**
     * HTML output escapes the template and the values, keeps Unicode, turns line breaks into <br> and the link
     * into an anchor.
     */
    public function test_render_html_escapes_and_formats(): void {
        $this->resetAfterTest();
        $data = $this->get_data([
            'userfullname' => 'Zoë <script>alert(1)</script> & "Søn" 李',
            'certificatename' => 'Café &amp; <i>Crème</i> 😀',
            'link' => 'https://example.com/view.php?id=7&foo="bar"',
        ]);

        $html = email_customisation::render(
            "Hi {USER_FULL_NAME} <b>x</b>\r\n{CERTIFICATE_NAME}\n\n{CERTIFICATE_LINK}",
            $data,
            true,
            context_system::instance()
        );

        $this->assertSame(
            "Hi Zoë &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;Søn&quot; 李 &lt;b&gt;x&lt;/b&gt;<br>\r\n"
            . "Café &amp; Crème 😀<br>\n<br>\n"
            . '<a href="https://example.com/view.php?id=7&amp;foo=&quot;bar&quot;">'
            . 'https://example.com/view.php?id=7&amp;foo=&quot;bar&quot;</a>',
            $html
        );
    }

    /**
     * HTML values with markup are shown as text rather than as markup.
     */
    public function test_render_html_strips_markup_from_names(): void {
        $this->resetAfterTest();
        $data = $this->get_data(['coursefullname' => 'Arts <b>Crafts</b> &amp; more']);

        $this->assertSame(
            'Arts Crafts &amp; more',
            email_customisation::render('{COURSE_FULL_NAME}', $data, true, context_system::instance())
        );
    }

    /**
     * Subjects are a single line, including when a value or the template has an entity for a line break.
     */
    public function test_render_subject_is_single_line(): void {
        $this->resetAfterTest();
        $context = context_system::instance();

        $this->assertSame(
            'Hello Ann Smith: Certificate Bcc: x@example.com',
            email_customisation::render_subject(
                ["Hello {USER_FULL_NAME}: {CERTIFICATE_NAME}\r\nBcc: x@example.com\n"],
                $this->get_data(),
                $context
            )
        );
        $this->assertSame(
            'One Two Three &#10; &#13;',
            email_customisation::render_subject(['One {CERTIFICATE_NAME} &#10; &#13;'], $this->get_data([
                'certificatename' => "Two&#10;Three",
            ]), $context)
        );
    }

    /**
     * The first subject template that renders with content is used.
     */
    public function test_render_subject_skips_blank_templates(): void {
        $this->resetAfterTest();
        $context = context_system::instance();
        $data = $this->get_data(['certificatename' => '']);

        $this->assertSame('Second', email_customisation::render_subject(['{CERTIFICATE_NAME}', ' Second '], $data, $context));
        $this->assertSame('', email_customisation::render_subject(['{CERTIFICATE_NAME}'], $data, $context));
        $this->assertSame('', email_customisation::render_subject([], $data, $context));
    }

    /**
     * Multi-language content in a template is filtered before placeholders are replaced, so that only the current
     * language is shown and placeholders inside it are replaced (see the email service tests for other languages).
     */
    public function test_render_applies_multilang_in_current_language(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->stringfilters = 'multilang';
        $CFG->filterall = 1;
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_manager::reset_caches();

        $template = '<span lang="en" class="multilang">Hello</span>'
            . '<span lang="fr" class="multilang">Bonjour</span> {USER_FULL_NAME}';
        $context = context_system::instance();

        $this->assertSame('Hello Ann Smith', email_customisation::render($template, $this->get_data(), false, $context));
        $this->assertSame("Hello<br>\nAnn Smith", email_customisation::render(
            str_replace(' {', "\n{", $template),
            $this->get_data(),
            true,
            $context
        ));
    }
}

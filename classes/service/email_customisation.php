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

namespace mod_customcert\service;

use context;
use filter_manager;
use stdClass;

/**
 * Resolves and renders customised certificate email subjects and messages.
 *
 * Each field falls back from the activity override to the site-wide override to the existing language
 * strings, which the callers keep using when none of the templates has content once rendered.
 *
 * Supported placeholders are listed in {@see self::PLACEHOLDERS}. They are replaced literally and
 * once only, and any other text in braces is left untouched.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class email_customisation {
    /** @var string Student email subject, the name of both the activity column and the site setting. */
    public const string STUDENT_SUBJECT = 'emailstudentsubject';

    /** @var string Student email message. */
    public const string STUDENT_MESSAGE = 'emailstudentmessage';

    /** @var string Subject of the emails sent to teachers and other recipients. */
    public const string NONSTUDENT_SUBJECT = 'emailnonstudentsubject';

    /** @var string Message of the emails sent to teachers and other recipients. */
    public const string NONSTUDENT_MESSAGE = 'emailnonstudentmessage';

    /** @var string[] The activity fields (and site settings) holding the overrides. */
    public const array FIELDS = [self::STUDENT_SUBJECT, self::STUDENT_MESSAGE, self::NONSTUDENT_SUBJECT, self::NONSTUDENT_MESSAGE];

    /** @var string[] The supported placeholders. */
    public const array PLACEHOLDERS = [
        '{USER_FULL_NAME}',
        '{CERTIFICATE_NAME}',
        '{COURSE_FULL_NAME}',
        '{COURSE_SHORT_NAME}',
        '{CERTIFICATE_LINK}',
    ];

    /**
     * Get the configured templates for a field in order of precedence: the activity value, then the site value.
     *
     * Values containing only whitespace are treated as not set. Callers use the first template that has content
     * once rendered in the recipient's language, and otherwise the language string.
     *
     * @param string $field One of the field constants.
     * @param stdClass|null $customcert The certificate activity record.
     * @return string[]
     */
    public static function get_templates(string $field, ?stdClass $customcert): array {
        $templates = [];
        foreach ([$customcert->{$field} ?? null, get_config('customcert', $field)] as $value) {
            $value = trim((string)$value);
            if ($value !== '') {
                $templates[] = $value;
            }
        }

        return $templates;
    }

    /**
     * Render a subject or message template, in the current language.
     *
     * Multi-language filters are applied to the template before the placeholders are replaced. Plain output
     * keeps the text as typed. HTML output escapes the template and all substituted values, turns the link
     * into an anchor and line breaks into <br>.
     *
     * @param string $template The template.
     * @param array $data The userfullname, courseshortname, coursefullname and certificatename (the course and
     *     certificate names as returned by format_string()) and the link to the certificate.
     * @param bool $html Whether to produce HTML rather than plain text.
     * @param context $context The context used to apply filters.
     * @return string
     */
    public static function render(string $template, array $data, bool $html, context $context): string {
        $template = filter_manager::instance()->filter_string($template, $context);

        $values = [
            '{USER_FULL_NAME}' => $data['userfullname'],
            '{CERTIFICATE_NAME}' => self::to_plain_text($data['certificatename']),
            '{COURSE_FULL_NAME}' => self::to_plain_text($data['coursefullname']),
            '{COURSE_SHORT_NAME}' => self::to_plain_text($data['courseshortname']),
            '{CERTIFICATE_LINK}' => $data['link'],
        ];

        if (!$html) {
            return strtr($template, $values);
        }

        $link = self::escape($values['{CERTIFICATE_LINK}']);
        $values = array_map([self::class, 'escape'], $values);
        $values['{CERTIFICATE_LINK}'] = '<a href="' . $link . '">' . $link . '</a>';

        return nl2br(strtr(self::escape($template), $values), false);
    }

    /**
     * Render the first subject template with content as a single line of plain text.
     *
     * @param string[] $templates The templates in order of precedence.
     * @param array $data See {@see self::render()}.
     * @param context $context The context used to apply filters.
     * @return string The subject, or an empty string if no template has content.
     */
    public static function render_subject(array $templates, array $data, context $context): string {
        foreach ($templates as $template) {
            $subject = trim(str_replace(["\r\n", "\r", "\n"], ' ', self::render($template, $data, false, $context)));
            if ($subject !== '') {
                return $subject;
            }
        }

        return '';
    }

    /**
     * Convert a value returned by format_string() to plain text.
     *
     * @param string $value
     * @return string
     */
    private static function to_plain_text(string $value): string {
        return html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Escape plain text for use in HTML.
     *
     * @param string $value
     * @return string
     */
    private static function escape(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

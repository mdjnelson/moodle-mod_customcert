<?php
// This file is part of the customcert module for Moodle - http://moodle.org/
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

use dml_exception;
use mod_customcert\local\preview_renderer;
use mod_customcert\template;
use moodle_exception;
use pdf;
use stdClass;
use stored_file;

/**
 * Handles PDF generation for customcert templates.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pdf_generation_service {
    /**
     * Send the file inline to the browser.
     */
    public const string DELIVERY_OPTION_INLINE = 'I';

    /**
     * Send to the browser and force a file download.
     */
    public const string DELIVERY_OPTION_DOWNLOAD = 'D';

    /** @var page_repository Repository for page records. */
    private page_repository $pages;

    /** @var certificate_repository Repository for certificate records. */
    private certificate_repository $certificates;

    /** @var issue_repository Repository for issue records. */
    private issue_repository $issues;

    /** @var certificate_storage_service Storage for the copies of generated certificates. */
    private certificate_storage_service $storage;

    /** @var callable Sends a stored PDF to the browser: function (stored_file $file, string $filename, bool $forcedownload). */
    private $sendstoredfile;

    /**
     * Create a pdf_generation_service with default dependencies.
     *
     * @return self
     */
    public static function create(): self {
        return new self(new page_repository(), new certificate_repository(), new issue_repository());
    }

    /**
     * pdf_generation_service constructor.
     *
     * @param page_repository $pages
     * @param certificate_repository $certificates
     * @param issue_repository $issues
     * @param certificate_storage_service|null $storage
     * @param callable|null $sendstoredfile Sends a stored PDF to the browser, replaceable in tests.
     */
    public function __construct(
        page_repository $pages,
        certificate_repository $certificates,
        issue_repository $issues,
        ?certificate_storage_service $storage = null,
        ?callable $sendstoredfile = null
    ) {
        $this->pages = $pages;
        $this->certificates = $certificates;
        $this->issues = $issues;
        $this->storage = $storage ?? certificate_storage_service::create();
        $this->sendstoredfile = $sendstoredfile ?? static function (
            stored_file $file,
            string $filename,
            bool $forcedownload
        ): void {
            global $CFG;

            require_once($CFG->libdir . '/filelib.php');
            send_stored_file($file, 0, 0, $forcedownload, ['filename' => $filename, 'dontdie' => true]);
        };
    }

    /**
     * Generate a PDF for the given template/user.
     *
     * When the activity keeps a copy of generated certificates, the PDF of an issued certificate is generated
     * once, stored, and served from storage from then on. Previews and certificates without an issue are
     * always generated dynamically.
     *
     * @param template $template
     * @param bool $preview
     * @param int|null $userid
     * @param bool $return
     * @param bool $usesessionlang Honour the current session language. Interactive use only; the resolver
     *                             ignores it unless the target user is the current user.
     * @return string|void
     * @throws dml_exception
     * @throws moodle_exception If a copy of the certificate cannot be stored.
     */
    public function generate_pdf(
        template $template,
        bool $preview = false,
        ?int $userid = null,
        bool $return = false,
        bool $usesessionlang = false
    ) {
        global $CFG, $USER;

        $userid = $userid !== null ? (int)$userid : null;
        $user = $userid !== null ? \core_user::get_user($userid) : $USER;

        require_once($CFG->libdir . '/pdflib.php');
        require_once($CFG->dirroot . '/mod/customcert/lib.php');

        $customcert = $this->certificates->get_by_template_id($template->get_id());

        if (!$preview && $customcert && !empty($customcert->keeplocalcopy)) {
            $issue = $this->issues->find_by_user_certificate((int)$customcert->id, (int)$user->id);
            if ($issue) {
                $file = $this->get_or_store_pdf($template, $customcert, $issue, $user, $usesessionlang);
                if ($file) {
                    return $this->deliver_stored_pdf($file, $template, $user, $customcert, $return, $usesessionlang);
                }
            }
        }

        $rendered = $this->render_pdf($template, $customcert, $user, $preview, $usesessionlang);
        if ($rendered === null) {
            return $return ? '' : null;
        }

        if ($return) {
            return $rendered['pdf']->Output('', 'S');
        }

        $rendered['pdf']->Output($rendered['filename'], $this->get_delivery_option($customcert));
    }

    /**
     * Get the stored PDF of an issue, generating and storing it first if it does not exist yet.
     *
     * @param template $template
     * @param stdClass $customcert
     * @param stdClass $issue
     * @param stdClass $user The issue's recipient.
     * @param bool $usesessionlang
     * @return stored_file|null Null when there is nothing to store: the issue no longer exists, or the
     *                          certificate has no pages.
     * @throws moodle_exception If the PDF cannot be stored, or another request holds the issue's lock too long.
     */
    private function get_or_store_pdf(
        template $template,
        stdClass $customcert,
        stdClass $issue,
        stdClass $user,
        bool $usesessionlang
    ): ?stored_file {
        $contextid = $this->storage->get_context_id((int)$customcert->id);
        if ($contextid === null) {
            return null;
        }

        $file = $this->storage->get_pdf($contextid, (int)$issue->id);
        if ($file) {
            return $file;
        }

        return $this->storage->with_issue_lock((int)$issue->id, function () use (
            $template,
            $customcert,
            $issue,
            $user,
            $usesessionlang,
            $contextid
        ): ?stored_file {
            // Check again now the lock is held: another request may have stored the PDF while this one waited,
            // or the issue may have been deleted, in which case nothing may be stored for it.
            $file = $this->storage->get_pdf($contextid, (int)$issue->id);
            if ($file) {
                return $file;
            }
            $current = $this->issues->find_by_user_certificate((int)$customcert->id, (int)$user->id);
            if (!$current || (int)$current->id !== (int)$issue->id) {
                return null;
            }

            $rendered = $this->render_pdf($template, $customcert, $user, false, $usesessionlang);
            if ($rendered === null) {
                return null;
            }

            return $this->storage->store_pdf($contextid, $current, $rendered['pdf']->Output('', 'S'));
        });
    }

    /**
     * Deliver a stored PDF the way a freshly generated one would be.
     *
     * @param stored_file $file
     * @param template $template
     * @param stdClass $user
     * @param stdClass $customcert
     * @param bool $return Return the content instead of sending it to the browser.
     * @param bool $usesessionlang
     * @return string|null
     */
    private function deliver_stored_pdf(
        stored_file $file,
        template $template,
        stdClass $user,
        stdClass $customcert,
        bool $return,
        bool $usesessionlang
    ): ?string {
        if ($return) {
            return $file->get_content();
        }

        // The filename is computed in the certificate's language, as it is when the PDF is rendered.
        $previousforcelang = $this->apply_runtime_language_for_user($customcert, $user, false, $usesessionlang);
        try {
            $filename = $this->compute_filename_for_user($template, $user, $customcert);
        } finally {
            $this->restore_runtime_language($previousforcelang);
        }

        ($this->sendstoredfile)(
            $file,
            $filename,
            $this->get_delivery_option($customcert) === self::DELIVERY_OPTION_DOWNLOAD
        );

        return null;
    }

    /**
     * Render the PDF of a template for a user.
     *
     * @param template $template
     * @param stdClass|null $customcert
     * @param stdClass $user
     * @param bool $preview
     * @param bool $usesessionlang
     * @return array{pdf: pdf, filename: string}|null Null when the template has no pages.
     */
    private function render_pdf(
        template $template,
        ?stdClass $customcert,
        stdClass $user,
        bool $preview,
        bool $usesessionlang
    ): ?array {
        $pages = $this->pages->list_by_template($template->get_id());
        if (empty($pages)) {
            return null;
        }

        $pdf = new pdf();

        $previousforcelang = $this->apply_runtime_language_for_user($customcert, $user, false, $usesessionlang);
        try {
            $this->configure_pdf_for_customcert($pdf, $customcert);

            $filename = $this->compute_filename_for_user($template, $user, $customcert);
            $pdf->SetTitle($filename);

            $previewrenderer = preview_renderer::create();
            foreach ($pages as $page) {
                $previewrenderer->render_pdf_page((int)$page->id, $pdf, $user, $preview);
            }
        } finally {
            $this->restore_runtime_language($previousforcelang);
        }

        return ['pdf' => $pdf, 'filename' => $filename];
    }

    /**
     * Get the delivery option of a certificate.
     *
     * @param stdClass|null $customcert
     * @return string
     */
    private function get_delivery_option(?stdClass $customcert): string {
        return ($customcert && !empty($customcert->deliveryoption))
            ? $customcert->deliveryoption
            : self::DELIVERY_OPTION_INLINE;
    }

    /**
     * Create a configured PDF instance for preview.
     *
     * Note: This keeps the runtime language switched for the preview lifecycle (restored on shutdown)
     * so callers can render pages/elements immediately after receiving the PDF instance.
     *
     * @param template $template
     * @param stdClass $user
     * @param bool $usesessionlang Honour the current session language when $user is the current user.
     * @return pdf
     * @throws dml_exception
     */
    public function create_preview_pdf(template $template, stdClass $user, bool $usesessionlang = false): pdf {
        global $CFG;

        require_once($CFG->libdir . '/pdflib.php');
        require_once($CFG->dirroot . '/mod/customcert/lib.php');

        $pdf = new pdf();
        $customcert = $this->certificates->get_by_template_id($template->get_id());

        $this->apply_runtime_language_for_user($customcert, $user, true, $usesessionlang);
        $this->configure_pdf_for_customcert($pdf, $customcert);

        return $pdf;
    }

    /**
     * Compute the PDF filename for a user/customcert.
     *
     * @param template $template
     * @param stdClass $user
     * @param stdClass|null $customcert
     * @return string
     */
    public function compute_filename_for_user(template $template, stdClass $user, ?stdClass $customcert): string {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/mod/customcert/lib.php');
        require_once($CFG->libdir . '/filelib.php');

        $haspattern = $customcert && !empty($customcert->usecustomfilename) && !empty($customcert->customfilenamepattern);

        if (!$haspattern) {
            $basename = rtrim(format_string($template->get_name(), true, ['context' => $template->get_context()]), '.');
        } else {
            $issue = $this->issues->find_by_user_certificate((int)$customcert->id, (int)$user->id);

            $issuedate = ($issue && !empty($issue->timecreated))
                ? date('Y-m-d', (int)$issue->timecreated)
                : date('Y-m-d');

            $course = !empty($customcert->course)
                ? $DB->get_record('course', ['id' => (int)$customcert->course])
                : null;

            $values = [
                '{FIRST_NAME}' => $user->firstname ?? '',
                '{LAST_NAME}' => $user->lastname ?? '',
                '{COURSE_SHORT_NAME}' => $course ? $course->shortname : '',
                '{COURSE_FULL_NAME}' => $course ? $course->fullname : '',
                '{ISSUE_DATE}' => $issuedate,
                '{GROUP_NAME}' => '',
            ];

            $needsgroup = $course && str_contains((string)$customcert->customfilenamepattern, '{GROUP_NAME}');

            if ($needsgroup) {
                require_once($CFG->dirroot . '/group/lib.php');
                $groups = groups_get_all_groups((int)$course->id, (int)$user->id);
                if (!empty($groups)) {
                    $groupnames = array_map(fn ($group) => $group->name, $groups);
                    $values['{GROUP_NAME}'] = implode(', ', $groupnames);
                }
            }

            $basename = rtrim(strtr($customcert->customfilenamepattern, $values), '.');
        }

        $basename = preg_replace('/\.pdf$/i', '', (string)$basename);

        if (empty($basename)) {
            $basename = get_string('certificate', 'customcert');
        }

        return clean_filename($basename . '.pdf');
    }

    /**
     * Apply runtime language for this certificate/user and register a shutdown restore.
     *
     * @param stdClass|null $customcert
     * @param stdClass $user
     * @param bool $registershutdown When true, register a shutdown handler to restore language.
     * @param bool $usesessionlang Honour the session language (the resolver restricts this to the current user).
     * @return string|null The previous forced-language override ('' if none) when the language was switched,
     *                     otherwise null.
     */
    private function apply_runtime_language_for_user(
        ?stdClass $customcert,
        stdClass $user,
        bool $registershutdown = true,
        bool $usesessionlang = false
    ): ?string {
        global $DB, $SESSION;

        if (!$customcert) {
            return null;
        }
        $previousforcelang = $SESSION->forcelang ?? '';
        $courselang = !empty($customcert->course)
            ? $DB->get_field('course', 'lang', ['id' => (int)$customcert->course])
            : null;
        $uselang = mod_customcert_get_language_to_use($customcert, $user, $courselang ?: null, $usesessionlang);
        $switched = mod_customcert_apply_runtime_language($uselang);
        if ($switched && $registershutdown) {
            \core_shutdown_manager::register_function('force_current_language', [$previousforcelang]);
        }
        return $switched ? $previousforcelang : null;
    }

    /**
     * Restore the previous forced-language override if the language was switched.
     *
     * @param string|null $previousforcelang Previous override ('' for none), or null if nothing was switched.
     * @return void
     */
    private function restore_runtime_language(?string $previousforcelang): void {
        if ($previousforcelang !== null) {
            force_current_language($previousforcelang);
        }
    }

    /**
     * Configure a PDF for this certificate: protection, header/footer and page break.
     *
     * @param pdf $pdf
     * @param object|null $customcert
     * @return void
     */
    private function configure_pdf_for_customcert(pdf $pdf, $customcert): void {
        if ($customcert && !empty($customcert->protection)) {
            $protection = explode(form_service::PROTECTION_SEPARATOR, $customcert->protection);
            $pdf->SetProtection($protection);
        }
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 0);
    }
}

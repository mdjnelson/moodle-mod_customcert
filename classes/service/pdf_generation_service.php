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

use Closure;
use dml_exception;
use mod_customcert\certificate_pdf;
use mod_customcert\element_helper;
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
     * A user may have duplicate issues of a certificate. One issue is chosen for the whole operation, and the
     * filename and every element show that issue's details:
     * - Unless a specific issue is requested, the preferred issue of
     *   {@see issue_repository::find_by_user_certificate()} is chosen if copies are not kept, or if its copy is
     *   stored. Otherwise, if a copy is stored for another of the user's issues, that issue is chosen, the lowest
     *   issue id if several are, so a copy is served rather than another stored when the issues' email flags
     *   change. Without any stored copy, the issue is chosen again and its copy stored under a lock of the
     *   user's issues, so at most one of a user's issues gets a copy, even if issues are created meanwhile.
     *   Several copies only exist in data stored by earlier versions, where the preferred issue's copy is
     *   served, as before.
     * - A requested issue is rendered as that issue, and its copy served if one is stored. A copy is only
     *   stored for it when it is the issue chosen as above, so rendering a specific issue, for example for an
     *   export, never changes which copy the recipient is served.
     *
     * @param template $template
     * @param bool $preview
     * @param int|null $userid
     * @param bool $return
     * @param bool $usesessionlang Honour the current session language. Interactive use only; the resolver
     *                             ignores it unless the target user is the current user.
     * @param int|null $issueid The issue to generate the PDF for, which must be the user's issue of this
     *                          certificate, or null to choose one. Ignored for previews.
     * @return string|void
     * @throws dml_exception
     * @throws moodle_exception If the requested issue does not exist or does not belong to the user and
     *                          certificate, or a copy of the certificate cannot be stored.
     */
    public function generate_pdf(
        template $template,
        bool $preview = false,
        ?int $userid = null,
        bool $return = false,
        bool $usesessionlang = false,
        ?int $issueid = null
    ) {
        global $USER;

        $user = $userid !== null ? \core_user::get_user($userid) : $USER;

        return $this->generate($template, $preview, $user, $return, $usesessionlang, $issueid, null);
    }

    /**
     * Get the issue of a user's certificate that {@see self::generate_pdf()} shows when no issue is requested.
     *
     * Nothing is stored. When copies are kept but none is stored yet, this is the issue whose copy will be stored.
     *
     * @param stdClass $customcert
     * @param int $userid
     * @return stdClass|null Null if the user has no issue of the certificate.
     */
    public function get_issue_for_user(stdClass $customcert, int $userid): ?stdClass {
        $contextid = !empty($customcert->keeplocalcopy) ? $this->storage->get_context_id((int)$customcert->id) : null;

        return $this->select_issue((int)$customcert->id, $userid, $contextid)[0];
    }

    /**
     * Generate the PDF attached when an issue of a certificate is emailed.
     *
     * The attachment is the certificate the recipient is served once the emailed issue is recorded as
     * processed: the issue is chosen as by {@see self::generate_pdf()}, counting the emailed issue as
     * processed. So it is the earliest processed issue, counting the emailed one, unless copies are kept and
     * only another issue has a stored copy, in which case that copy is attached. A copy is stored if copies
     * are kept and none exists. A retried email therefore attaches the same certificate as the first attempt.
     *
     * @param template $template
     * @param int $userid The recipient.
     * @param int $issueid The issue being emailed.
     * @return string The PDF content, or an empty string when the certificate has no pages.
     * @throws moodle_exception If a copy of the certificate cannot be stored.
     */
    public function generate_email_attachment(template $template, int $userid, int $issueid): string {
        return (string)$this->generate($template, false, \core_user::get_user($userid), true, false, null, $issueid);
    }

    /**
     * Generate a PDF for the given template/user.
     *
     * @param template $template
     * @param bool $preview
     * @param stdClass $user
     * @param bool $return
     * @param bool $usesessionlang
     * @param int|null $issueid The issue requested, see {@see self::generate_pdf()}.
     * @param int|null $processedissueid An issue to count as processed when choosing the issue.
     * @return string|void
     */
    private function generate(
        template $template,
        bool $preview,
        stdClass $user,
        bool $return,
        bool $usesessionlang,
        ?int $issueid,
        ?int $processedissueid
    ) {
        global $CFG;

        require_once($CFG->libdir . '/pdflib.php');
        require_once($CFG->dirroot . '/mod/customcert/lib.php');

        $customcert = $this->certificates->get_by_template_id($template->get_id());

        if (!$preview && !$customcert && $issueid !== null) {
            throw new moodle_exception('invalidrequest');
        }

        $issue = null;
        if (!$preview && $customcert) {
            $contextid = !empty($customcert->keeplocalcopy) ? $this->storage->get_context_id((int)$customcert->id) : null;
            if ($issueid !== null) {
                [$issue, $result] = $this->generate_requested_issue(
                    $template,
                    $customcert,
                    $user,
                    $issueid,
                    $contextid,
                    $usesessionlang
                );
                if ($result instanceof stored_file) {
                    return $this->deliver_stored_pdf($result, $template, $user, $customcert, $issue, $return, $usesessionlang);
                }
                return $this->deliver_rendered_pdf($result, $customcert, $return);
            }

            if ($contextid !== null) {
                [$issue, $file] = $this->get_or_store_chosen_pdf(
                    $template,
                    $customcert,
                    $user,
                    $contextid,
                    $processedissueid,
                    $usesessionlang
                );
                if ($issue) {
                    if ($file) {
                        return $this->deliver_stored_pdf($file, $template, $user, $customcert, $issue, $return, $usesessionlang);
                    }
                    if (!$this->issues->find_by_id_for_user_certificate((int)$issue->id, (int)$customcert->id, (int)$user->id)) {
                        // The issue was deleted meanwhile, so choose again from the issues that remain.
                        return $this->generate($template, false, $user, $return, $usesessionlang, null, $processedissueid);
                    }
                }
            } else {
                $customcertid = (int)$customcert->id;
                $issue = fn(): ?stdClass => $this->select_issue($customcertid, (int)$user->id, null, $processedissueid)[0];
            }
        }

        return $this->deliver_rendered_pdf(
            $this->render_pdf($template, $customcert, $user, $issue, $preview, $usesessionlang),
            $customcert,
            $return
        );
    }

    /**
     * Choose the issue of a user's certificate, and get its stored copy, storing it first if there is none.
     *
     * @param template $template
     * @param stdClass $customcert
     * @param stdClass $user
     * @param int $contextid The activity's module context id.
     * @param int|null $processedissueid An issue to count as processed when choosing the issue.
     * @param bool $usesessionlang
     * @return array{0: stdClass|null, 1: stored_file|null} The issue chosen, and its copy unless there is none
     *     to store: the issue was deleted meanwhile, or the certificate has no pages.
     */
    private function get_or_store_chosen_pdf(
        template $template,
        stdClass $customcert,
        stdClass $user,
        int $contextid,
        ?int $processedissueid,
        bool $usesessionlang
    ): array {
        [$issue, $file] = $this->select_issue((int)$customcert->id, (int)$user->id, $contextid, $processedissueid);
        if (!$issue || $file) {
            return [$issue, $file];
        }

        // Choose again under the lock of the user's issues, so a copy another request stored meanwhile, possibly
        // for an issue created meanwhile, is served rather than competing with this one.
        return $this->storage->with_user_lock((int)$customcert->id, (int)$user->id, function () use (
            $template,
            $customcert,
            $user,
            $contextid,
            $processedissueid,
            $usesessionlang
        ): array {
            [$issue, $file] = $this->select_issue((int)$customcert->id, (int)$user->id, $contextid, $processedissueid);
            if ($issue && !$file) {
                $file = $this->get_or_store_pdf($template, $customcert, $issue, $user, $usesessionlang, $contextid);
            }

            return [$issue, $file];
        });
    }

    /**
     * Get the stored copy of a requested issue, or render it.
     *
     * This runs under the issue's lock, so a deleted issue is never rendered from stale data. If copies are kept,
     * it also runs under the lock of the user's issues, so whether to store a copy is decided against the copies
     * stored by any concurrent request.
     *
     * @param template $template
     * @param stdClass $customcert
     * @param stdClass $user
     * @param int $issueid
     * @param int|null $contextid The activity's module context id when copies are kept, otherwise null.
     * @param bool $usesessionlang
     * @return array{0: stdClass, 1: stored_file|array|null} The issue, and its stored copy or the rendered PDF.
     * @throws moodle_exception If the issue does not exist or does not belong to the user and certificate.
     */
    private function generate_requested_issue(
        template $template,
        stdClass $customcert,
        stdClass $user,
        int $issueid,
        ?int $contextid,
        bool $usesessionlang
    ): array {
        $generate = fn(): array => $this->storage->with_issue_lock($issueid, function () use (
            $template,
            $customcert,
            $user,
            $issueid,
            $contextid,
            $usesessionlang
        ): array {
            $issue = $this->issues->find_by_id_for_user_certificate($issueid, (int)$customcert->id, (int)$user->id);
            if (!$issue) {
                throw new moodle_exception('invalidrequest');
            }

            if ($contextid !== null) {
                $file = $this->storage->get_pdf($contextid, $issueid);
                if ($file) {
                    return [$issue, $file];
                }
            }

            $rendered = $this->render_pdf($template, $customcert, $user, $issue, false, $usesessionlang);
            if ($rendered && $contextid !== null) {
                [$chosen] = $this->select_issue((int)$customcert->id, (int)$user->id, $contextid);
                if ($chosen && (int)$chosen->id === $issueid) {
                    return [$issue, $this->storage->store_pdf($contextid, $issue, $rendered['pdf']->Output('', 'S'))];
                }
            }

            return [$issue, $rendered];
        });

        return $contextid !== null
            ? $this->storage->with_user_lock((int)$customcert->id, (int)$user->id, $generate)
            : $generate();
    }

    /**
     * Deliver a rendered PDF.
     *
     * @param array|null $rendered The result of {@see self::render_pdf()}.
     * @param stdClass|null $customcert
     * @param bool $return Return the content instead of sending it to the browser.
     * @return string|void
     */
    private function deliver_rendered_pdf(?array $rendered, ?stdClass $customcert, bool $return) {
        if ($rendered === null) {
            return $return ? '' : null;
        }

        if ($return) {
            return $rendered['pdf']->Output('', 'S');
        }

        $rendered['pdf']->Output($rendered['filename'], $this->get_delivery_option($customcert));
    }

    /**
     * Choose the issue of a user's certificate to generate the PDF for, together with its stored copy.
     *
     * See {@see self::generate_pdf()}: the preferred issue of {@see issue_repository::find_by_user_certificate()}
     * if copies are not kept or its copy is stored, else the lowest issue with a stored copy, else the preferred.
     *
     * @param int $customcertid
     * @param int $userid
     * @param int|null $contextid The activity's module context id when copies are kept, otherwise null.
     * @param int|null $processedissueid An issue to count as processed, as it is about to be marked so.
     * @return array{0: stdClass|null, 1: stored_file|null}
     */
    private function select_issue(int $customcertid, int $userid, ?int $contextid, ?int $processedissueid = null): array {
        $issues = $this->issues->list_by_user_certificate($customcertid, $userid);
        ksort($issues);

        $rank = fn(stdClass $issue): array => [
            (int)(!$issue->emailed && (int)$issue->id !== $processedissueid),
            (int)$issue->id,
        ];
        $ordered = $issues;
        usort($ordered, fn(stdClass $a, stdClass $b): int => $rank($a) <=> $rank($b));
        $preferred = reset($ordered) ?: null;

        if ($preferred && $contextid !== null) {
            // The preferred issue first, then the others by id.
            foreach ([(int)$preferred->id => $preferred] + $issues as $issue) {
                $file = $this->storage->get_pdf($contextid, (int)$issue->id);
                if ($file) {
                    return [$issue, $file];
                }
            }
        }

        return [$preferred, null];
    }

    /**
     * Get the stored PDF of an issue, generating and storing it first if it does not exist yet.
     *
     * @param template $template
     * @param stdClass $customcert
     * @param stdClass $issue
     * @param stdClass $user The issue's recipient.
     * @param bool $usesessionlang
     * @param int $contextid The activity's module context id.
     * @return stored_file|null Null when there is nothing to store: the issue no longer exists, or the
     *                          certificate has no pages.
     * @throws moodle_exception If the PDF cannot be stored, or another request holds the issue's lock too long.
     */
    private function get_or_store_pdf(
        template $template,
        stdClass $customcert,
        stdClass $issue,
        stdClass $user,
        bool $usesessionlang,
        int $contextid
    ): ?stored_file {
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
            $current = $this->issues->find_by_id_for_user_certificate((int)$issue->id, (int)$customcert->id, (int)$user->id);
            if (!$current) {
                return null;
            }

            $rendered = $this->render_pdf($template, $customcert, $user, $current, false, $usesessionlang);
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
     * @param stdClass $issue The issue the PDF belongs to.
     * @param bool $return Return the content instead of sending it to the browser.
     * @param bool $usesessionlang
     * @return string|null
     */
    private function deliver_stored_pdf(
        stored_file $file,
        template $template,
        stdClass $user,
        stdClass $customcert,
        stdClass $issue,
        bool $return,
        bool $usesessionlang
    ): ?string {
        if ($return) {
            return $file->get_content();
        }

        // The filename is computed in the certificate's language, as it is when the PDF is rendered.
        $previousforcelang = $this->apply_runtime_language_for_user($customcert, $user, $usesessionlang);
        try {
            $filename = $this->compute_filename_for_user($template, $user, $customcert, $issue);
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
     * @param stdClass|Closure|null $issue The issue to render, a function returning it when first needed, or null
     *                                    to render the user's preferred issue.
     * @param bool $preview
     * @param bool $usesessionlang
     * @return array{pdf: pdf, filename: string}|null Null when the template has no pages.
     */
    private function render_pdf(
        template $template,
        ?stdClass $customcert,
        stdClass $user,
        stdClass|Closure|null $issue,
        bool $preview,
        bool $usesessionlang
    ): ?array {
        $pages = $this->pages->list_by_template($template->get_id());
        if (empty($pages)) {
            return null;
        }

        $previousforcelang = $this->apply_runtime_language_for_user($customcert, $user, $usesessionlang);
        try {
            // The PDF captures the current language for its /Lang metadata when it is created.
            $pdf = new certificate_pdf();
            $this->configure_pdf_for_customcert($pdf, $customcert);

            $render = function () use ($template, $customcert, $pages, $pdf, $user, $preview): string {
                $this->set_pdf_title($pdf, $template);
                $filename = $this->compute_filename_for_user($template, $user, $customcert);

                $previewrenderer = preview_renderer::create();
                foreach ($pages as $page) {
                    $previewrenderer->render_pdf_page((int)$page->id, $pdf, $user, $preview);
                }

                return $filename;
            };

            // The filename and every element show the same issue, looked up at most once.
            $filename = (!$preview && $customcert)
                ? element_helper::with_rendering_issue((int)$customcert->id, (int)$user->id, $issue, $render)
                : $render();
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

        $customcert = $this->certificates->get_by_template_id($template->get_id());

        $previousforcelang = $this->apply_runtime_language_for_user($customcert, $user, $usesessionlang);
        try {
            // The PDF captures the current language for its /Lang metadata when it is created.
            $pdf = new certificate_pdf();
            $this->configure_pdf_for_customcert($pdf, $customcert);
            $this->set_pdf_title($pdf, $template);
        } catch (\Throwable $exception) {
            $this->restore_runtime_language($previousforcelang);
            throw $exception;
        }

        if ($previousforcelang !== null) {
            \core_shutdown_manager::register_function('mod_customcert_restore_runtime_language', [$previousforcelang]);
        }

        return $pdf;
    }

    /**
     * Compute the PDF filename for a user/customcert.
     *
     * @param template $template
     * @param stdClass $user
     * @param stdClass|null $customcert
     * @param stdClass|null $issue The issue the PDF is for, or null to use the user's preferred issue.
     * @return string
     */
    public function compute_filename_for_user(
        template $template,
        stdClass $user,
        ?stdClass $customcert,
        ?stdClass $issue = null
    ): string {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/mod/customcert/lib.php');
        require_once($CFG->libdir . '/filelib.php');

        $haspattern = $customcert && !empty($customcert->usecustomfilename) && !empty($customcert->customfilenamepattern);

        if (!$haspattern) {
            $basename = rtrim(format_string($template->get_name(), true, ['context' => $template->get_context()]), '.');
        } else {
            $issue ??= element_helper::get_issue_for_rendering((int)$customcert->id, (int)$user->id);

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
     * Apply runtime language for this certificate/user.
     *
     * @param stdClass|null $customcert
     * @param stdClass $user
     * @param bool $usesessionlang Honour the session language (the resolver restricts this to the current user).
     * @return string|null The previous forced-language override ('' if none) when the language was switched,
     *                     otherwise null.
     */
    private function apply_runtime_language_for_user(
        ?stdClass $customcert,
        stdClass $user,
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
            mod_customcert_restore_runtime_language($previousforcelang);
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

    /**
     * Set the PDF title to the readable, plain-text template name and ask viewers to show it instead of the file name.
     *
     * DisplayDocTitle is a viewer preference, so viewers are free to ignore it.
     *
     * Must be called while the runtime language is applied so that multilang names resolve for the recipient.
     *
     * @param pdf $pdf
     * @param template $template
     * @return void
     */
    private function set_pdf_title(pdf $pdf, template $template): void {
        $title = format_string($template->get_name(), true, ['context' => $template->get_context(), 'escape' => false]);
        $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $pdf->SetTitle($title !== '' ? $title : get_string('certificate', 'customcert'));
        $pdf->setViewerPreferences(['DisplayDocTitle' => true]);
    }
}

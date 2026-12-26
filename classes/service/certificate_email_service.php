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

/**
 * Service responsible for emailing certificate issues.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\service;

use context;
use core\cron;
use moodle_page;
use moodle_url;
use renderer_base;
use mod_customcert\download_access;
use mod_customcert\output\email_certificate;
use mod_customcert\template;
use stdClass;

/**
 * Encapsulates certificate email dispatch.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class certificate_email_service {
    /**
     * @var template_repository
     */
    private template_repository $templaterepo;

    /**
     * @var pdf_generation_service
     */
    private pdf_generation_service $pdfservice;

    /**
     * @var issue_repository
     */
    private issue_repository $issues;

    /**
     * @var issue_email_repository
     */
    private issue_email_repository $emailrepository;

    /**
     * Create a certificate_email_service with default dependencies.
     *
     * @return self
     */
    public static function create(): self {
        return new self(
            new template_repository(),
            pdf_generation_service::create(),
            new issue_repository(),
            new issue_email_repository(),
        );
    }

    /**
     * certificate_email_service constructor.
     *
     * @param template_repository $templaterepo
     * @param pdf_generation_service $pdfservice
     * @param issue_repository $issues
     * @param issue_email_repository $emailrepository
     */
    public function __construct(
        template_repository $templaterepo,
        pdf_generation_service $pdfservice,
        issue_repository $issues,
        issue_email_repository $emailrepository
    ) {
        $this->templaterepo = $templaterepo;
        $this->pdfservice = $pdfservice;
        $this->issues = $issues;
        $this->emailrepository = $emailrepository;
    }

    /**
     * Send an issued certificate via email to configured recipients.
     *
     * Safe to call more than once: teachers/others are only emailed on the first call, and the
     * student is only (re)emailed while not already known to have succeeded. On an issue not yet
     * processed, an initial student send is attempted even if studentemailed is NULL (legacy or
     * restored data); once processed, NULL is treated as unknown, not retryable.
     *
     * The certificate attached is the one the recipient is served afterwards, which is another of the user's
     * duplicate issues when that one takes precedence, see {@see pdf_generation_service::generate_email_attachment()}.
     *
     * @param int $customcertid
     * @param int $issueid
     * @return void
     */
    public function send_issue(int $customcertid, int $issueid): void {
        global $USER;

        $previoususer = $USER;
        try {
            $this->send_issue_as_recipient($customcertid, $issueid);
        } finally {
            // Sending switches to the recipient; restore the caller so it is not recorded as the actor afterwards.
            if ((int)$USER->id !== (int)$previoususer->id) {
                cron::setup_user($previoususer);
            }
        }
    }

    /**
     * Send an issued certificate, switching the current user to the recipient.
     *
     * @param int $customcertid
     * @param int $issueid
     * @return void
     */
    private function send_issue_as_recipient(int $customcertid, int $issueid): void {
        global $SESSION;

        $customcert = $this->emailrepository->get_customcert_for_email($customcertid);
        if (!$customcert) {
            return;
        }

        $user = $this->emailrepository->get_user_for_issue($customcertid, $issueid);
        if (!$user) {
            return;
        }

        // Teachers/others have no per-recipient retry tracking, so they must only be emailed once.
        $alreadyprocessed = (bool)$user->emailed;

        // Another process may have emailed a duplicate issue of this certificate for the user, so a
        // recipient group already emailed for any of the user's issues is not emailed again.
        $recipientsemailed = $alreadyprocessed || (int)$user->duplicateemailed === 1;
        $studentemailedelsewhere = (int)$user->duplicatestudentemailed === 1;

        // Retry a processed issue only when studentemailed is explicitly 0.
        $studentemailed = $user->studentemailed === null ? null : (int)$user->studentemailed;
        $needsstudentemail = $studentemailed !== 1 && !$studentemailedelsewhere
            && (!$alreadyprocessed || $studentemailed === 0);
        $emailstudent = $customcert->emailstudents && $needsstudentemail;
        $emailteachers = $customcert->emailteachers && !$recipientsemailed;
        $emailothers = !empty($customcert->emailothers) && !$recipientsemailed;

        // Act as the recipient, including for the completion reevaluation when no one is emailed. A different user is
        // set up without their language, which is only applied to their own email. The email names are formatted per
        // recipient, after their language is applied, while the attachment filename and the other addresses keep the
        // original effective language. The current user is kept as is, along with their language.
        $sessionuser = clone $user;
        $sessionuser->lang = '';
        cron::setup_user($sessionuser);

        // With no one to email, skip generating the attachment. A copy of the certificate, if kept, is
        // stored when its PDF is first generated, so it is not generated here only to be stored.
        if (!$emailstudent && !$emailteachers && !$emailothers) {
            $this->record_processed($customcert, $issueid, (int)$user->id, $alreadyprocessed, false, false);
            return;
        }

        $tempdir = make_temp_directory('certificate/attachment');
        if (!$tempdir) {
            return;
        }

        $context = context::instance_by_id($customcert->contextid);
        $userfrom = \core_user::get_noreply_user();

        $page = new moodle_page();
        $htmlrenderer = $page->get_renderer('mod_customcert', 'email', 'htmlemail');
        $textrenderer = $page->get_renderer('mod_customcert', 'email', 'textemail');

        $originalforcelang = $SESSION->forcelang ?? '';
        $userfullname = fullname($user);

        $templaterecord = $this->templaterepo->get_by_id_or_fail((int)$customcert->templateid);
        $template = template::from_record($templaterecord);
        $filecontents = $this->pdfservice->generate_email_attachment($template, (int)$user->id, $issueid);

        // The filename keeps the names in the original language, not each recipient's.
        $filename = format_string($customcert->courseshortname, true, ['context' => $context]) . '_' .
            format_string($customcert->name, true, ['context' => $context]);
        $filename = \core_text::entities_to_utf8($filename);
        $filename = strip_tags($filename);
        $filename = rtrim($filename, '.');
        $filename = str_replace('&', '_', $filename) . '.pdf';

        $tempfile = $tempdir . '/' . md5(microtime() . $user->id) . '.pdf';
        file_put_contents($tempfile, $filecontents);

        $senttostudent = false;
        $attemptedstudentsend = false;

        if ($emailstudent) {
            $attemptedstudentsend = true;
            $recipientlang = mod_customcert_get_language_to_use($customcert, $user, $customcert->courselang ?? null);
            $switched = mod_customcert_apply_runtime_language($recipientlang);
            try {
                [$subject, $message, $messagehtml] = $this->get_content(
                    true,
                    $customcert,
                    $context,
                    $userfullname,
                    $textrenderer,
                    $htmlrenderer
                );
                $senttostudent = email_to_user(
                    $user,
                    $userfrom,
                    $subject,
                    $message,
                    $messagehtml,
                    $tempfile,
                    $filename
                );
            } finally {
                if ($switched) {
                    mod_customcert_restore_runtime_language($originalforcelang);
                }
            }
        }

        if ($emailteachers) {
            $teachers = get_enrolled_users($context, 'moodle/course:update');

            // Only email teachers who may see this student's certificate under the activity's group mode.
            $cm = get_coursemodule_from_instance('customcert', $customcertid, 0, false, MUST_EXIST);
            $teachers = array_filter($teachers, function ($teacher) use ($cm, $user) {
                return download_access::can_view_user_certificate($cm, (int)$teacher->id, (int)$user->id);
            });

            foreach ($teachers as $teacher) {
                $recipientlang = mod_customcert_get_language_to_use($customcert, $teacher, $customcert->courselang ?? null);
                $switched = mod_customcert_apply_runtime_language($recipientlang);
                try {
                    [$subject, $message, $messagehtml] = $this->get_content(
                        false,
                        $customcert,
                        $context,
                        $userfullname,
                        $textrenderer,
                        $htmlrenderer
                    );
                    email_to_user(
                        $teacher,
                        $userfrom,
                        $subject,
                        $message,
                        $messagehtml,
                        $tempfile,
                        $filename
                    );
                } finally {
                    if ($switched) {
                        mod_customcert_restore_runtime_language($originalforcelang);
                    }
                }
            }
        }

        if ($emailothers) {
            $others = explode(',', $customcert->emailothers);
            foreach ($others as $email) {
                $email = trim($email);
                if (validate_email($email)) {
                    [$subject, $message, $messagehtml] = $this->get_content(
                        false,
                        $customcert,
                        $context,
                        $userfullname,
                        $textrenderer,
                        $htmlrenderer
                    );

                    $emailuser = new stdClass();
                    $emailuser->id = -1;
                    $emailuser->email = $email;
                    email_to_user(
                        $emailuser,
                        $userfrom,
                        $subject,
                        $message,
                        $messagehtml,
                        $tempfile,
                        $filename
                    );
                }
            }
        }

        $this->record_processed($customcert, $issueid, (int)$user->id, $alreadyprocessed, $attemptedstudentsend, $senttostudent);
    }

    /**
     * Get the subject, plain text and HTML of an email, in the current language.
     *
     * Each of the activity override, the site-wide override and the language strings is used only if it has
     * content in the current language.
     *
     * @param bool $isstudent Whether the email is for the student.
     * @param stdClass $customcert
     * @param context $context
     * @param string $userfullname
     * @param renderer_base $textrenderer
     * @param renderer_base $htmlrenderer
     * @return string[] The subject, plain text and HTML.
     */
    private function get_content(
        bool $isstudent,
        stdClass $customcert,
        context $context,
        string $userfullname,
        renderer_base $textrenderer,
        renderer_base $htmlrenderer
    ): array {
        [$info, $renderable] = $this->prepare_email($isstudent, $customcert, $context, $userfullname);

        $subject = email_customisation::render_subject(
            email_customisation::get_templates(
                $isstudent ? email_customisation::STUDENT_SUBJECT : email_customisation::NONSTUDENT_SUBJECT,
                $customcert
            ),
            $renderable->customvalues,
            $context
        );
        if ($subject === '') {
            $subject = html_entity_decode(
                get_string($isstudent ? 'emailstudentsubject' : 'emailnonstudentsubject', 'customcert', $info),
                ENT_COMPAT
            );
        }

        return [$subject, $textrenderer->render($renderable), $htmlrenderer->render($renderable)];
    }

    /**
     * Format the course and certificate names in the current language, for an email.
     *
     * @param bool $isstudent Whether the email is for the student.
     * @param stdClass $customcert
     * @param context $context
     * @param string $userfullname
     * @return array The subject string parameters and the email renderable.
     */
    private function prepare_email(bool $isstudent, stdClass $customcert, context $context, string $userfullname): array {
        $courseshortname = format_string($customcert->courseshortname, true, ['context' => $context]);
        $coursefullname = format_string($customcert->coursefullname, true, ['context' => $context]);
        $certificatename = format_string($customcert->name, true, ['context' => $context]);

        $info = new stdClass();
        $info->coursename = $courseshortname;
        $info->courseshortname = $courseshortname;
        $info->coursefullname = $coursefullname;
        $info->certificatename = $certificatename;
        $info->userfullname = $userfullname;

        $renderable = new email_certificate(
            $isstudent,
            $userfullname,
            $courseshortname,
            $coursefullname,
            $certificatename,
            $context->instanceid,
            email_customisation::get_templates(
                $isstudent ? email_customisation::STUDENT_MESSAGE : email_customisation::NONSTUDENT_MESSAGE,
                $customcert
            ),
            [
                'userfullname' => $userfullname,
                'courseshortname' => $courseshortname,
                'coursefullname' => $coursefullname,
                'certificatename' => $certificatename,
                'link' => (new moodle_url('/mod/customcert/view.php', ['id' => $context->instanceid]))->out(false),
            ]
        );

        return [$info, $renderable];
    }

    /**
     * Record that an issue was processed and the outcome of any student email, then reevaluate completion.
     *
     * @param stdClass $customcert
     * @param int $issueid
     * @param int $userid
     * @param bool $alreadyprocessed Whether the issue was already marked as emailed.
     * @param bool $attemptedstudentsend
     * @param bool $senttostudent
     * @return void
     */
    private function record_processed(
        stdClass $customcert,
        int $issueid,
        int $userid,
        bool $alreadyprocessed,
        bool $attemptedstudentsend,
        bool $senttostudent
    ): void {
        // Field 'emailed' just means "processed"; only needs setting once.
        if (!$alreadyprocessed) {
            $this->issues->mark_emailed($issueid);
        }

        // Only record success when actually confirmed; a failed attempt moves studentemailed to
        // the explicit, retryable 0 state rather than being left NULL or unset.
        if ($senttostudent) {
            $this->issues->mark_student_emailed($issueid);
        } else if ($attemptedstudentsend) {
            $this->issues->mark_student_email_failed($issueid);
        }

        // Trigger completion reevaluation if the completionemailed rule is enabled for this instance.
        // This covers both the synchronous and adhoc email dispatch paths.
        if (!empty($customcert->completionemailed)) {
            $cm = get_coursemodule_from_instance('customcert', (int)$customcert->id, 0, false, MUST_EXIST);
            $course = get_course($cm->course);
            $completioninfo = new \completion_info($course);
            if ($completioninfo->is_enabled($cm)) {
                $completioninfo->update_state($cm, COMPLETION_UNKNOWN, $userid);
            }
        }
    }
}

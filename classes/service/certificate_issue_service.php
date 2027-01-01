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

use context_module;
use core\lock\lock_config;
use core\lock\lock_factory;
use core\message\message;
use core_user;
use mod_customcert\event\issue_created;
use moodle_exception;
use moodle_url;
use stdClass;
use Throwable;

/**
 * Issues certificates and generates issue codes.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class certificate_issue_service {
    /**
     * How long to wait for another request issuing the same certificate to the same user, in seconds.
     */
    private const int LOCK_TIMEOUT = 60;

    /** Random upper and lower case letters and digits, e.g. 6aOdbLEuoC. */
    public const int CODE_METHOD_UPPER_LOWER_DIGITS = 0;

    /** Digits separated by hyphens, e.g. 0123-4567-8901. */
    public const int CODE_METHOD_DIGITS_WITH_HYPHENS = 1;

    /**
     * Longest code prefix or suffix. With the longest generated code, 14 characters, the code stays within the 40
     * characters of the issue code field.
     */
    public const int CODE_AFFIX_MAX_LENGTH = 10;

    /**
     * @var \moodle_database
     */
    private \moodle_database $db;

    /**
     * @var callable
     */
    private $timeprovider;

    /** @var lock_factory|null Factory for the per certificate and user issuance locks, created when first needed. */
    private ?lock_factory $lockfactory;

    /**
     * Create a certificate_issue_service with default dependencies.
     *
     * @return self
     */
    public static function create(): self {
        global $DB;
        return new self($DB);
    }

    /**
     * certificate_issue_service constructor.
     *
     * @param \moodle_database $db
     * @param callable|null $timeprovider
     * @param lock_factory|null $lockfactory
     */
    public function __construct(\moodle_database $db, ?callable $timeprovider = null, ?lock_factory $lockfactory = null) {
        $this->db = $db;
        $this->timeprovider = $timeprovider ?? static fn(): int => time();
        $this->lockfactory = $lockfactory;
    }

    /**
     * Ensures a user has an issue of a certificate, creating one if they have none.
     *
     * If the user already has issues, the preferred one is returned unchanged: the earliest processed (emailed)
     * issue, otherwise the earliest issue. A code is generated, the issue_created event triggered and the student
     * notified only when an issue is created.
     *
     * The lookup and insert run under a lock of the certificate and user, so concurrent requests create at most
     * one issue. No other lock is taken while it is held.
     *
     * Must be called outside a database transaction: an issue created inside one is not visible to other requests
     * until it is committed, after the lock is released, so they could create a duplicate.
     *
     * @param int $certificateid The ID of the certificate
     * @param int $userid The ID of the user to issue the certificate to
     * @return int The ID of the issue
     * @throws moodle_exception If the lock could not be acquired in time.
     */
    public function issue_certificate(int $certificateid, int $userid): int {
        $this->lockfactory ??= lock_config::get_lock_factory('mod_customcert_issuance');
        $lock = $this->lockfactory->get_lock($certificateid . '_' . $userid, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('errorlockingissue', 'customcert');
        }

        try {
            // A read replica may not yet have an issue another request created before releasing the lock.
            $this->db->mark_tables_for_primary('customcert_issues');
            $existing = $this->db->get_records(
                'customcert_issues',
                ['customcertid' => $certificateid, 'userid' => $userid],
                'emailed DESC, id ASC',
                'id',
                0,
                1
            );
            if ($existing) {
                return (int)reset($existing)->id;
            }

            $issue = new stdClass();
            $issue->userid = $userid;
            $issue->customcertid = $certificateid;
            $issue->code = $this->generate_code($certificateid);
            $issue->emailed = 0;
            // Explicit 0 (retryable), not NULL, which is reserved for issues predating this field.
            $issue->studentemailed = 0;
            $issue->timecreated = ($this->timeprovider)();

            $issueid = $this->db->insert_record('customcert_issues', $issue);
        } finally {
            $lock->release();
        }

        $cm = get_coursemodule_from_instance('customcert', $certificateid, 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);

        $event = issue_created::create([
            'objectid' => $issueid,
            'context' => $context,
            'relateduserid' => $userid,
        ]);
        $event->trigger();

        $this->notify_student($issueid, $certificateid, $userid, $cm);

        return $issueid;
    }

    /**
     * Send the "certificate issued" notification for a newly created issue, if enabled.
     *
     * Independent of the email workflow, and never allowed to prevent issuance. Only called from
     * issue creation, so views, downloads and email retries never re-notify.
     *
     * @param int $issueid The newly created issue
     * @param int $certificateid
     * @param int $userid
     * @param stdClass $cm
     * @return void
     */
    private function notify_student(int $issueid, int $certificateid, int $userid, stdClass $cm): void {
        global $CFG;

        $previousforcelang = null;

        try {
            $customcert = $this->db->get_record('customcert', ['id' => $certificateid], '*', MUST_EXIST);
            if (empty($customcert->notifystudents)) {
                return;
            }

            // Best-effort guard against duplicate notifications should another issue for the same user exist,
            // e.g. one created outside normal issuance: skip if an earlier issue exists.
            $select = 'customcertid = :customcertid AND userid = :userid AND id < :issueid';
            $params = ['customcertid' => $certificateid, 'userid' => $userid, 'issueid' => $issueid];
            if ($this->db->record_exists_select('customcert_issues', $select, $params)) {
                return;
            }

            $user = core_user::get_user($userid, '*', MUST_EXIST);
            if ($user->deleted || $user->suspended) {
                return;
            }
            $course = get_course((int)$customcert->course);

            require_once($CFG->dirroot . '/mod/customcert/lib.php');
            $recipientlang = mod_customcert_get_language_to_use($customcert, $user, $course->lang ?? null);
            // Returns the previous forced language ('' when none), which is restored below.
            $previousforcelang = force_current_language($recipientlang);

            $url = new moodle_url('/mod/customcert/view.php', ['id' => $cm->id]);
            $a = (object)[
                'certificatename' => format_string($customcert->name, true, ['context' => context_module::instance($cm->id)]),
                'coursefullname' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
                'url' => $url->out(false),
            ];

            $message = new message();
            $message->component = 'mod_customcert';
            $message->name = 'certificateissued';
            $message->userfrom = core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string('certificateissuedsubject', 'customcert', $a);
            $message->fullmessage = get_string('certificateissuedbody', 'customcert', $a);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = format_text($message->fullmessage, FORMAT_PLAIN);
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $a->certificatename;
            $message->courseid = $course->id;

            if (!message_send($message)) {
                debugging("Could not send certificate issued notification for issue {$issueid}", DEBUG_DEVELOPER);
            }
        } catch (Throwable $e) {
            debugging('Certificate issued notification failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        } finally {
            if ($previousforcelang !== null) {
                mod_customcert_restore_runtime_language($previousforcelang);
            }
        }
    }

    /**
     * Gets the site default code generation method, which new activities start with.
     *
     * @return int One of the CODE_METHOD_* constants. Anything other than exactly the hyphens method, such as a
     *     missing or malformed setting, gives the upper/lower/digits method.
     */
    public static function get_default_code_generation_method(): int {
        $method = get_config('customcert', 'codegenerationmethod');

        return $method === (string)self::CODE_METHOD_DIGITS_WITH_HYPHENS
            ? self::CODE_METHOD_DIGITS_WITH_HYPHENS
            : self::CODE_METHOD_UPPER_LOWER_DIGITS;
    }

    /**
     * Gets the site default code prefix, which new activities start with.
     *
     * @return string A prefix that is safe to use in a code, or an empty string.
     */
    public static function get_default_code_prefix(): string {
        return self::clean_code_affix(get_config('customcert', 'codeprefix'));
    }

    /**
     * Gets the site default code suffix, which new activities start with.
     *
     * @return string A suffix that is safe to use in a code, or an empty string.
     */
    public static function get_default_code_suffix(): string {
        return self::clean_code_affix(get_config('customcert', 'codesuffix'));
    }

    /**
     * Limits a code prefix or suffix to the characters the verification page accepts, and to the longest length that
     * keeps the code within the issue code field.
     *
     * @param mixed $affix The stored value.
     * @return string
     */
    private static function clean_code_affix(mixed $affix): string {
        return \core_text::substr(clean_param((string)$affix, PARAM_ALPHANUMEXT), 0, self::CODE_AFFIX_MAX_LENGTH);
    }

    /**
     * Generates an unused code, including the prefix and suffix of the certificate.
     *
     * @param int|null $certificateid The certificate whose code settings to use, or null for the site defaults.
     * @return string
     * @throws \moodle_exception If a unique code cannot be generated after the maximum number of attempts.
     */
    public function generate_code(?int $certificateid = null): string {
        $settings = null;
        if ($certificateid !== null) {
            $settings = $this->db->get_record(
                'customcert',
                ['id' => $certificateid],
                'codegenerationmethod, codeprefix, codesuffix'
            );
        }
        $method = $settings ? (int)$settings->codegenerationmethod : self::get_default_code_generation_method();
        $prefix = $settings ? self::clean_code_affix($settings->codeprefix) : self::get_default_code_prefix();
        $suffix = $settings ? self::clean_code_affix($settings->codesuffix) : self::get_default_code_suffix();

        $maxattempts = 10;
        for ($i = 0; $i < $maxattempts; $i++) {
            $code = $prefix . match ($method) {
                self::CODE_METHOD_DIGITS_WITH_HYPHENS => $this->generate_code_digits_with_hyphens(),
                default => $this->generate_code_upper_lower_digits(),
            } . $suffix;
            if (!$this->db->record_exists('customcert_issues', ['code' => $code])) {
                return $code;
            }
        }

        throw new moodle_exception('Could not generate a unique certificate code after ' . $maxattempts . ' attempts.');
    }

    /**
     * Generate a random code of the format XXXXXXXXXX, where each X is a character from the set [A-Za-z0-9].
     * Does not check that it is unused.
     *
     * @return string
     */
    private function generate_code_upper_lower_digits(): string {
        return random_string(10);
    }

    /**
     * Generate an random code of the format XXXX-XXXX-XXXX, where each X is a random digit.
     * Does not check that it is unused.
     *
     * @return string
     */
    private function generate_code_digits_with_hyphens(): string {
        return sprintf(
            '%04d-%04d-%04d',
            random_int(0, 9999),
            random_int(0, 9999),
            random_int(0, 9999)
        );
    }
}

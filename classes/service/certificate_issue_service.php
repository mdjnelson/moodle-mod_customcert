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
use mod_customcert\code\generator_context;
use mod_customcert\code\generator_interface;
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

    /** The longest code that can be stored, the length of customcert_issues.code. */
    public const int CODE_MAX_LENGTH = 40;

    /** How many candidate codes are tried before issuing fails. */
    private const int CODE_MAX_ATTEMPTS = 10;

    /** How long to wait for another request that is allocating a code, in seconds. */
    private const int CODE_LOCK_TIMEOUT = 30;

    /** The longest that a code allocation can hold its lock, in seconds, so that a crashed request cannot block others. */
    private const int CODE_LOCK_LIFETIME = 120;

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

    /** @var code_generator_registry The installed code generators. */
    private code_generator_registry $generators;

    /** @var lock_factory|null Factory for the lock of code allocation, created when first needed. */
    private ?lock_factory $codelockfactory;

    /** @var bool[] The generators that are not installed, which were logged by this service already. */
    private array $warned = [];

    /** @var callable Returns a monotonic time in seconds, to tell how long the code allocation lock has been held. */
    private $monotonicclock;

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
     * @param code_generator_registry|null $generators
     * @param lock_factory|null $codelockfactory
     * @param callable|null $monotonicclock
     */
    public function __construct(
        \moodle_database $db,
        ?callable $timeprovider = null,
        ?lock_factory $lockfactory = null,
        ?code_generator_registry $generators = null,
        ?lock_factory $codelockfactory = null,
        ?callable $monotonicclock = null
    ) {
        $this->db = $db;
        $this->timeprovider = $timeprovider ?? static fn(): int => time();
        $this->lockfactory = $lockfactory;
        $this->generators = $generators ?? code_generator_registry::create();
        $this->codelockfactory = $codelockfactory;
        $this->monotonicclock = $monotonicclock ?? static fn(): float => hrtime(true) / 1e9;
    }

    /**
     * Ensures a user has an issue of a certificate, creating one if they have none.
     *
     * If the user already has issues, the preferred one is returned unchanged: the earliest processed (emailed)
     * issue, otherwise the earliest issue. A code is generated, the issue_created event triggered and the student
     * notified only when an issue is created.
     *
     * The lookup and insert run under a lock of the certificate and user, so concurrent requests create at most
     * one issue. The generator proposes codes outside of any other lock. Each is then checked to be unused and stored
     * under a second, short lock shared by all certificates, so that no two requests store the same code. It is the
     * only other lock taken while the first is held, and nothing else is waited for while it is held, so the locks
     * cannot deadlock.
     *
     * Must be called outside a database transaction: an issue created inside one is not visible to other requests
     * until it is committed, after the locks are released, so they could create a duplicate or reuse its code. A
     * coding_exception is thrown inside one, except for the transaction that Moodle's PHPUnit tests run in.
     *
     * @param int $certificateid The ID of the certificate
     * @param int $userid The ID of the user to issue the certificate to
     * @return int The ID of the issue
     * @throws \coding_exception If called inside a database transaction.
     * @throws moodle_exception If a lock could not be acquired in time, an unused code could not be generated, or the
     *     saved settings of the code generator are not valid. No issue is stored then.
     */
    public function issue_certificate(int $certificateid, int $userid): int {
        if ($this->db->is_transaction_started() && !$this->is_test_transaction()) {
            throw new \coding_exception('Certificates cannot be issued inside a database transaction.');
        }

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

            // The time of issue is read once, so that the generator and the issue agree on it.
            $time = ($this->timeprovider)();

            $issue = new stdClass();
            $issue->userid = $userid;
            $issue->customcertid = $certificateid;
            $issue->emailed = 0;
            // Explicit 0 (retryable), not NULL, which is reserved for issues predating this field.
            $issue->studentemailed = 0;
            $issue->timecreated = $time;

            $issueid = $this->store_with_unused_code($issue, $time);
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
     * Generates an unused code with the code generator of a certificate, for a real issue.
     *
     * The generator only proposes candidates. A candidate that is not a valid code, or is already used, is discarded
     * and another is requested, up to a limit. The code is not reserved, so issuing checks it again under a lock.
     * The generator is called as for an issue, not as for a preview, so a generator that keeps a counter is advanced:
     * use {@see self::generate_preview_code()} to show a sample.
     *
     * @param int|null $certificateid The certificate whose generator to use, or null for the site default.
     * @param int|null $userid The recipient, if known.
     * @param int|null $time The time of issue given to the generator, or null for now.
     * @return string
     * @throws moodle_exception If an unused code cannot be generated within the limit.
     */
    public function generate_code(?int $certificateid = null, ?int $userid = null, ?int $time = null): string {
        // A read replica may not yet have an issue that another request stored.
        $this->db->mark_tables_for_primary('customcert_issues');

        return $this->find_code(
            $certificateid,
            $userid,
            $time,
            fn(string $code): ?string => $this->db->record_exists('customcert_issues', ['code' => $code]) ? null : $code
        );
    }

    /**
     * Stores an issue with a code that no other issue has.
     *
     * Nothing makes a code unique in the database, so checking that a code is unused and storing it are done together
     * under a lock that all requests share, for as short a time as possible: one indexed select and one insert. The
     * generator is not run under the lock. No issue is stored unless a valid, unused code was found.
     *
     * @param stdClass $issue The issue to store, without its code.
     * @param int $time The time of issue given to the generator.
     * @return int The ID of the issue.
     * @throws moodle_exception If an unused code cannot be generated within the limit, or the lock cannot be acquired.
     */
    private function store_with_unused_code(stdClass $issue, int $time): int {
        return $this->find_code(
            (int)$issue->customcertid,
            (int)$issue->userid,
            $time,
            fn(string $code): ?int => $this->store_if_unused($issue, $code)
        );
    }

    /**
     * Asks the generator for candidates until one is accepted.
     *
     * @param int|null $certificateid The certificate whose generator to use, or null for the site default.
     * @param int|null $userid The recipient, if known.
     * @param int|null $time The time of issue given to the generator, or null for now.
     * @param callable $accept Called with a valid candidate, returns null to reject it or what to return.
     * @return mixed What $accept returned.
     * @throws moodle_exception If no candidate is accepted within the limit.
     */
    private function find_code(?int $certificateid, ?int $userid, ?int $time, callable $accept): mixed {
        $user = $userid ? (core_user::get_user($userid) ?: null) : null;
        [$generator, $context] = $this->prepare_generation($certificateid, $user, false, $time);

        for ($attempt = 0; $attempt < self::CODE_MAX_ATTEMPTS; $attempt++) {
            $code = $this->get_candidate($generator, $context);
            $result = $code === null ? null : $accept($code);
            if ($result !== null) {
                return $result;
            }
        }

        throw new moodle_exception('errorgeneratingcode', 'customcert');
    }

    /**
     * Stores an issue with a code, if no other issue has the code.
     *
     * The lock is released before returning, whatever happens. If more than half of its lifetime has passed, counting
     * from before it was requested, when the code has been checked, the lock may expire before the insert, so nothing
     * is stored. A request that stalls between that check and the insert for the rest of the lifetime is not guarded
     * against.
     *
     * @param stdClass $issue The issue to store.
     * @param string $code The candidate code.
     * @return int|null The ID of the issue, or null if the code is used or the lock was held too long.
     * @throws moodle_exception If the lock cannot be acquired in time.
     */
    private function store_if_unused(stdClass $issue, string $code): ?int {
        $this->codelockfactory ??= lock_config::get_lock_factory('mod_customcert_codes');
        // The lifetime of a lock can start before it is acquired, so the time spent acquiring it is counted.
        $started = ($this->monotonicclock)();
        $lock = $this->codelockfactory->get_lock('allocation', self::CODE_LOCK_TIMEOUT, self::CODE_LOCK_LIFETIME);
        if (!$lock) {
            throw new moodle_exception('errorlockingissue', 'customcert');
        }

        try {
            // A read replica may not yet have an issue another request stored before releasing the lock.
            $this->db->mark_tables_for_primary('customcert_issues');
            if ($this->db->record_exists('customcert_issues', ['code' => $code])) {
                return null;
            }
            if (($this->monotonicclock)() - $started > self::CODE_LOCK_LIFETIME / 2) {
                debugging('Certificate code allocation took too long, so the code was not used.', DEBUG_DEVELOPER);
                return null;
            }

            $issue->code = $code;

            return $this->db->insert_record('customcert_issues', $issue);
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether the open transaction is the one that PHPUnit tests are run in, on databases that roll back to reset.
     *
     * It is the one that advanced_testcase::setup_test_environment() started before the test. Only the newest open
     * transaction is looked at, so one that a test starts inside it, or after preventResetByRollback(), is not exempt,
     * and the guard can be tested.
     *
     * @return bool
     */
    private function is_test_transaction(): bool {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            return false;
        }

        foreach ($this->db->get_transaction_start_backtrace() ?? [] as $frame) {
            if (
                ($frame['function'] ?? '') === 'setup_test_environment'
                && ltrim($frame['class'] ?? '', '\\') === 'advanced_testcase'
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generates a sample code that is not stored and has no side effects, for previews.
     *
     * Its generator is told that it is a preview, and the code is not checked for use. A generator that fails gives
     * a random sample instead, so a preview never fails.
     *
     * @param int|null $certificateid The certificate whose generator to use, or null for the site default.
     * @param stdClass|null $user The user the preview is for, if any.
     * @return string
     */
    public function generate_preview_code(?int $certificateid = null, ?stdClass $user = null): string {
        try {
            [$generator, $context] = $this->prepare_generation($certificateid, $user, true);
            $code = $this->get_candidate($generator, $context);
        } catch (moodle_exception) {
            $code = null;
        }

        return $code ?? random_string(10);
    }

    /**
     * Whether a string can be stored and verified as a certificate code.
     *
     * The verification page cleans the code it is given with PARAM_ALPHANUMEXT, so a code with any other character
     * could never be verified.
     *
     * @param mixed $code The candidate.
     * @return bool
     */
    public static function is_valid_code(mixed $code): bool {
        return is_string($code)
            && $code !== ''
            && strlen($code) <= self::CODE_MAX_LENGTH
            && clean_param($code, PARAM_ALPHANUMEXT) === $code;
    }

    /**
     * Gets the generator of a certificate, or the site default when it has none or its own is not installed, with
     * the context to call it with.
     *
     * @param int|null $certificateid The certificate, or null for the site default.
     * @param stdClass|null $user The recipient.
     * @param bool $preview Whether the code is a sample.
     * @param int|null $time The time of issue, or null for now.
     * @return array{0: generator_interface, 1: generator_context}
     * @throws moodle_exception If no generator is installed.
     */
    private function prepare_generation(?int $certificateid, ?stdClass $user, bool $preview, ?int $time = null): array {
        $customcert = null;
        if ($certificateid !== null) {
            $customcert = $this->db->get_record('customcert', ['id' => $certificateid]) ?: null;
        }

        $selected = $customcert->codegenerator ?? null;
        $name = $this->generators->resolve_name($selected);
        $generator = $this->generators->get($name);
        if (!$generator) {
            throw new moodle_exception('errorcodegeneratorunavailable', 'customcert');
        }

        // Settings are only the activity's while its own generator is used. Saved settings that cannot be used stop an
        // issue, as its code would not be what the activity was set up for, but not a preview.
        $usesown = $selected === $name;
        if (!$usesown && !$preview && $selected !== null && $selected !== '') {
            $this->warn_generator_unavailable($selected, $name);
        }
        $context = new generator_context(
            $customcert,
            $user,
            $time ?? ($this->timeprovider)(),
            $preview,
            $this->generators->resolve_config(
                $name,
                $usesown ? ($customcert->codegeneratorconfig ?? null) : null,
                $usesown && !$preview ? (int)$certificateid : null
            )
        );

        return [$generator, $context];
    }

    /**
     * Logs once for each service, so once in a request, that the site default is used as a generator is not installed.
     *
     * Issuing is not stopped, as no certificate could be issued until the plugin is installed again. Administrators
     * are told on the settings page of the plugin.
     *
     * @param string $selected The generator of the activity.
     * @param string $used The generator that is used instead.
     */
    private function warn_generator_unavailable(string $selected, string $used): void {
        if (!isset($this->warned[$selected])) {
            $this->warned[$selected] = true;
            debugging(
                "The code generator '{$selected}' of a certificate is not installed, so '{$used}' is used instead.",
                DEBUG_NORMAL
            );
        }
    }

    /**
     * Asks a generator for a candidate code, which is not trusted.
     *
     * @param generator_interface $generator
     * @param generator_context $context
     * @return string|null The candidate, or null when it failed or is not a valid code.
     */
    private function get_candidate(generator_interface $generator, generator_context $context): ?string {
        try {
            $code = $generator->generate($context);
        } catch (Throwable $e) {
            debugging('Certificate code generator failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }

        if (!self::is_valid_code($code)) {
            debugging('Certificate code generator returned an invalid code.', DEBUG_DEVELOPER);
            return null;
        }

        return $code;
    }
}

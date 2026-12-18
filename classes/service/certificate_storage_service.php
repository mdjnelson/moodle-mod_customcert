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

use context_module;
use core\lock\lock_config;
use core\lock\lock_factory;
use moodle_exception;
use stdClass;
use stored_file;
use Throwable;

/**
 * Stores generated certificate PDFs in the File API, one file per certificate issue.
 *
 * The files live in the activity's module context, keyed by the issue id, so they follow the issue (and its
 * recipient) rather than any mutable name. They are never served directly: every delivery goes through the
 * normal authorisation checks and {@see pdf_generation_service}.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class certificate_storage_service {
    /**
     * The file area holding the stored PDFs, with the issue id as the item id.
     */
    public const string FILEAREA = 'issues';

    /**
     * The internal name of every stored PDF.
     */
    public const string FILENAME = 'certificate.pdf';

    /**
     * How long to wait for another request working on the same issue, in seconds.
     */
    private const int LOCK_TIMEOUT = 60;

    /** @var lock_factory Factory for the per-issue locks. */
    private lock_factory $lockfactory;

    /**
     * Create a certificate_storage_service with default dependencies.
     *
     * @return self
     */
    public static function create(): self {
        return new self(lock_config::get_lock_factory('mod_customcert_issue_pdf'));
    }

    /**
     * certificate_storage_service constructor.
     *
     * @param lock_factory $lockfactory
     */
    public function __construct(lock_factory $lockfactory) {
        $this->lockfactory = $lockfactory;
    }

    /**
     * Get the id of the module context of a certificate activity.
     *
     * @param int $customcertid
     * @return int|null Null when the activity has no course module.
     */
    public function get_context_id(int $customcertid): ?int {
        $cm = get_coursemodule_from_instance('customcert', $customcertid);

        return $cm ? (int)context_module::instance($cm->id)->id : null;
    }

    /**
     * Get the stored PDF of an issue.
     *
     * @param int $contextid The activity's module context id.
     * @param int $issueid
     * @return stored_file|null
     */
    public function get_pdf(int $contextid, int $issueid): ?stored_file {
        $file = get_file_storage()->get_file($contextid, 'mod_customcert', self::FILEAREA, $issueid, '/', self::FILENAME);

        return $file ?: null;
    }

    /**
     * Store the PDF of an issue.
     *
     * The first version stored for an issue is kept: if one already exists it is returned unchanged.
     *
     * @param int $contextid The activity's module context id.
     * @param stdClass $issue The issue the PDF belongs to; the stored file is owned by its recipient.
     * @param string $content The PDF content.
     * @return stored_file
     * @throws moodle_exception If the PDF could not be stored.
     */
    public function store_pdf(int $contextid, stdClass $issue, string $content): stored_file {
        $existing = $this->get_pdf($contextid, (int)$issue->id);
        if ($existing) {
            return $existing;
        }

        if ($content === '') {
            throw new moodle_exception('errorstoringcertificate', 'customcert', '', null, 'Empty PDF content');
        }

        try {
            return get_file_storage()->create_file_from_string([
                'contextid' => $contextid,
                'component' => 'mod_customcert',
                'filearea' => self::FILEAREA,
                'itemid' => (int)$issue->id,
                'filepath' => '/',
                'filename' => self::FILENAME,
                'userid' => (int)$issue->userid,
            ], $content);
        } catch (Throwable $e) {
            throw new moodle_exception('errorstoringcertificate', 'customcert', '', null, $e->getMessage());
        }
    }

    /**
     * Delete the stored PDF of an issue, if there is one.
     *
     * @param int $contextid The activity's module context id.
     * @param int $issueid
     * @return void
     */
    public function delete_pdf(int $contextid, int $issueid): void {
        get_file_storage()->delete_area_files($contextid, 'mod_customcert', self::FILEAREA, $issueid);
    }

    /**
     * Run a callback while holding the lock of an issue.
     *
     * Generating and deleting the PDF of an issue both run under this lock, so a PDF cannot be stored for an
     * issue that is being deleted, and concurrent requests cannot store competing versions.
     *
     * @param int $issueid
     * @param callable $callback
     * @return mixed The callback's return value.
     * @throws moodle_exception If the lock could not be acquired in time.
     */
    public function with_issue_lock(int $issueid, callable $callback): mixed {
        return $this->with_lock('issue_' . $issueid, $callback);
    }

    /**
     * Run a callback while holding the lock of a user's issues of a certificate.
     *
     * Choosing which of a user's duplicate issues to store a copy for runs under this lock, so concurrent requests
     * cannot store copies of different issues. It is taken before, never while holding, an issue's lock.
     *
     * @param int $customcertid
     * @param int $userid
     * @param callable $callback
     * @return mixed The callback's return value.
     * @throws moodle_exception If the lock could not be acquired in time.
     */
    public function with_user_lock(int $customcertid, int $userid, callable $callback): mixed {
        return $this->with_lock('user_' . $customcertid . '_' . $userid, $callback);
    }

    /**
     * Run a callback while holding a lock.
     *
     * @param string $resource
     * @param callable $callback
     * @return mixed The callback's return value.
     * @throws moodle_exception If the lock could not be acquired in time.
     */
    private function with_lock(string $resource, callable $callback): mixed {
        $lock = $this->lockfactory->get_lock($resource, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('errorlockingcertificate', 'customcert');
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}

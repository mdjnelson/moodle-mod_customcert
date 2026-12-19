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
use moodle_exception;
use core_user\fields;
use mod_customcert\service\certificate_issue_service;
use stdClass;

/**
 * Repository for certificate issues used by issuer/email services.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class issue_repository {
    /** @var certificate_storage_service|null Storage for the copies of generated certificates, created when first needed. */
    private ?certificate_storage_service $storage;

    /**
     * issue_repository constructor.
     *
     * @param certificate_storage_service|null $storage
     */
    public function __construct(?certificate_storage_service $storage = null) {
        $this->storage = $storage;
    }

    /**
     * Find an issue for a user/certificate pair.
     *
     * Duplicate issues are possible, so the earliest emailed issue is preferred, and otherwise the earliest issue.
     *
     * @param int $customcertid
     * @param int $userid
     * @return stdClass|null
     */
    public function find_by_user_certificate(int $customcertid, int $userid): ?stdClass {
        global $DB;

        $issues = $DB->get_records(
            'customcert_issues',
            ['userid' => $userid, 'customcertid' => $customcertid],
            'emailed DESC, id ASC',
            '*',
            0,
            1
        );

        return reset($issues) ?: null;
    }

    /**
     * Ensure a user has an issue, creating one with its side effects only if none exists.
     *
     * @see certificate_issue_service::issue_certificate()
     * @param int $customcertid
     * @param int $userid
     * @return int Id of the new issue, or of the user's existing preferred issue
     */
    public function create(int $customcertid, int $userid): int {
        $service = certificate_issue_service::create();

        return $service->issue_certificate($customcertid, $userid);
    }

    /**
     * Mark an issue as emailed.
     *
     * @param int $issueid
     * @return void
     */
    public function mark_emailed(int $issueid): void {
        global $DB;

        $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $issueid]);
    }

    /**
     * Record that the certificate was successfully emailed to this student.
     *
     * @param int $issueid
     * @return void
     */
    public function mark_student_emailed(int $issueid): void {
        global $DB;

        $DB->set_field('customcert_issues', 'studentemailed', 1, ['id' => $issueid]);
    }

    /**
     * Record that a send to this student was attempted and did not succeed.
     *
     * studentemailed = 0 means the student email has not yet succeeded and is retryable.
     *
     * @param int $issueid
     * @return void
     */
    public function mark_student_email_failed(int $issueid): void {
        global $DB;

        $DB->set_field('customcert_issues', 'studentemailed', 0, ['id' => $issueid]);
    }

    /**
     * Get an issue by id, throwing an exception if not found.
     *
     * @param int $id
     * @return stdClass
     */
    public function get_by_id_or_fail(int $id): stdClass {
        global $DB;

        return $DB->get_record('customcert_issues', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Get an issue by id, provided it is the given user's issue of the given certificate.
     *
     * @param int $id
     * @param int $customcertid
     * @param int $userid
     * @return stdClass|null Null if no such issue exists.
     */
    public function find_by_id_for_user_certificate(int $id, int $customcertid, int $userid): ?stdClass {
        global $DB;

        return $DB->get_record('customcert_issues', ['id' => $id, 'customcertid' => $customcertid, 'userid' => $userid]) ?: null;
    }

    /**
     * Delete an issue by id, together with its stored PDF.
     *
     * @param int $id
     * @return bool True on success.
     */
    public function delete(int $id): bool {
        global $DB;

        $customcertid = $DB->get_field('customcert_issues', 'customcertid', ['id' => $id]);
        if ($customcertid === false) {
            return true;
        }

        return $this->delete_with_stored_pdfs((int)$customcertid, 'id = :id', ['id' => $id]);
    }

    /**
     * Delete an issue by id, enforcing that it belongs to the given customcert.
     *
     * @param int $id
     * @param int $customcertid
     * @return bool True on success.
     * @throws \moodle_exception if the issue does not belong to the given customcert
     */
    public function delete_for_certificate(int $id, int $customcertid): bool {
        $issue = $this->get_by_id_or_fail($id);
        if ((int)$issue->customcertid !== (int)$customcertid) {
            throw new moodle_exception('invalidrequest');
        }
        return $this->delete($id);
    }

    /**
     * List all issues for a user/certificate pair.
     *
     * @param int $customcertid
     * @param int $userid
     * @return array
     */
    public function list_by_user_certificate(int $customcertid, int $userid): array {
        global $DB;

        return $DB->get_records('customcert_issues', ['userid' => $userid, 'customcertid' => $customcertid]);
    }

    /**
     * List the issues of a certificate for the given users, including any duplicate issues per user.
     *
     * @param int $customcertid
     * @param int[] $userids
     * @return stdClass[] Records with id, userid, emailed and studentemailed, keyed by issue id
     */
    public function list_by_certificate_and_users(int $customcertid, array $userids): array {
        global $DB;

        $issues = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $params['customcertid'] = $customcertid;
            $issues += $DB->get_records_select(
                'customcert_issues',
                "customcertid = :customcertid AND userid $insql",
                $params,
                'id ASC',
                'id, userid, emailed, studentemailed'
            );
        }

        return $issues;
    }

    /**
     * Check whether an issue exists for a user/certificate pair.
     *
     * @param int $customcertid
     * @param int $userid
     * @return bool
     */
    public function exists_for_user(int $customcertid, int $userid): bool {
        global $DB;

        return $DB->record_exists('customcert_issues', ['userid' => $userid, 'customcertid' => $customcertid]);
    }

    /**
     * List all issues for a certificate.
     *
     * @param int $customcertid
     * @return array
     */
    public function list_by_certificate(int $customcertid): array {
        global $DB;

        return $DB->get_records('customcert_issues', ['customcertid' => $customcertid]);
    }

    /**
     * Delete all issues for a certificate, together with their stored PDFs.
     *
     * @param int $customcertid
     * @return bool True on success.
     */
    public function delete_by_certificate(int $customcertid): bool {
        return $this->delete_with_stored_pdfs($customcertid, 'customcertid = :customcertid', ['customcertid' => $customcertid]);
    }

    /**
     * Delete the issues of some users for a certificate, together with their stored PDFs.
     *
     * @param int $customcertid
     * @param int[] $userids
     * @return bool True on success.
     */
    public function delete_by_certificate_and_users(int $customcertid, array $userids): bool {
        global $DB;

        if (empty($userids)) {
            return true;
        }

        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'user');

        return $this->delete_with_stored_pdfs(
            $customcertid,
            "customcertid = :customcertid AND userid $usersql",
            ['customcertid' => $customcertid] + $userparams
        );
    }

    /**
     * Delete all issues for all certificates in a course, together with their stored PDFs.
     *
     * @param int $courseid
     * @return bool True on success.
     */
    public function delete_by_course(int $courseid): bool {
        global $DB;

        foreach ($DB->get_fieldset('customcert', 'id', ['course' => $courseid]) as $customcertid) {
            $this->delete_by_certificate((int)$customcertid);
        }

        return true;
    }

    /**
     * Delete the issues of a certificate matching a condition, together with their stored PDFs.
     *
     * Each issue is deleted under its lock, whatever the current value of the activity's setting: a PDF may be
     * being generated for it by a request that read the setting before it was changed. Holding the lock means
     * that PDF is either stored first and deleted here, or never stored. The stored PDF and the issue record
     * are deleted in one transaction, file first, so a failure leaves both in place to be retried.
     *
     * @param int $customcertid
     * @param string $select SQL condition on the issues.
     * @param array $params Named parameters of the condition.
     * @return bool True on success.
     */
    private function delete_with_stored_pdfs(int $customcertid, string $select, array $params): bool {
        global $DB;

        $storage = $this->storage ??= certificate_storage_service::create();

        $contextid = $storage->get_context_id($customcertid);
        if ($contextid === null) {
            // Without a course module nothing can be stored for the issues.
            return $DB->delete_records_select('customcert_issues', $select, $params);
        }

        foreach ($DB->get_fieldset_select('customcert_issues', 'id', $select, $params) as $issueid) {
            $storage->with_issue_lock((int)$issueid, function () use ($DB, $storage, $contextid, $issueid): void {
                $transaction = $DB->start_delegated_transaction();
                try {
                    // The file rows are removed here; Moodle's cleanup task removes the file content later.
                    $storage->delete_pdf($contextid, (int)$issueid);
                    $DB->delete_records('customcert_issues', ['id' => $issueid]);
                    $transaction->allow_commit();
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                }
            });
        }

        return true;
    }

    /**
     * Returns a list of issued customcerts.
     *
     * @param int $customcertid
     * @param stdClass $cm the course module
     * @param int $limitfrom
     * @param int $limitnum
     * @param string $sort
     * @param int|null $groupid The group to restrict to, or null to use the current user's active group in the session.
     * @param string $search Optional recipient search term, see {@see self::get_search_sql()}.
     * @param bool $eachissue Return every issue, keyed by issue id, rather than one record per user keyed by user id.
     *                        Users may have duplicate issues.
     * @return array the users
     */
    public function get_issues(
        int $customcertid,
        stdClass $cm,
        int $limitfrom,
        int $limitnum,
        string $sort = '',
        ?int $groupid = null,
        string $search = '',
        bool $eachissue = false
    ): array {
        global $DB;

        [$conditionssql, $conditionsparams] = $this->get_conditional_issues_sql($cm, $groupid);

        if (empty($conditionsparams)) {
            return [];
        }

        [$searchsql, $searchparams] = $this->get_search_sql($cm, $search);
        $conditionssql .= $searchsql;
        $conditionsparams += $searchparams;

        $context = context_module::instance($cm->id);
        $query = fields::for_identity($context)->with_userpic()->get_sql('u', true, '', '', false);

        $allparams = $query->params + $conditionsparams + ['customcertid' => $customcertid];

        $orderby = $sort ?: $DB->sql_fullname();
        $selects = "$query->selects, ci.id as issueid";
        if ($eachissue) {
            $selects = "ci.id as issueid, $query->selects";
            $orderby .= ', ci.id';
        }

        $sql = "SELECT $selects, ci.code, ci.timecreated
                  FROM {user} u
            INNER JOIN {customcert_issues} ci ON (u.id = ci.userid)
                       $query->joins
                 WHERE u.deleted = 0 AND ci.customcertid = :customcertid
                       $conditionssql
              ORDER BY $orderby";

        return $DB->get_records_sql($sql, $allparams, $limitfrom, $limitnum);
    }

    /**
     * Returns the ids of the users whose issued certificate the current user can see for a given customcert.
     *
     * This applies the same visibility rules as {@see self::get_issues()}.
     *
     * @param int $customcertid
     * @param stdClass $cm the course module
     * @param int|null $groupid The group to restrict to, or null to use the current user's active group in the session.
     * @return int[] the user ids
     */
    public function get_visible_user_ids(int $customcertid, stdClass $cm, ?int $groupid = null): array {
        global $DB;

        [$conditionssql, $conditionsparams] = $this->get_conditional_issues_sql($cm, $groupid);

        if (empty($conditionsparams)) {
            return [];
        }

        $sql = "SELECT DISTINCT u.id
                  FROM {user} u
            INNER JOIN {customcert_issues} ci ON (u.id = ci.userid)
                 WHERE u.deleted = 0 AND ci.customcertid = :customcertid
                       $conditionssql";

        return array_map('intval', $DB->get_fieldset_sql($sql, $conditionsparams + ['customcertid' => $customcertid]));
    }

    /**
     * Returns the total number of issues for a given customcert.
     *
     * @param int $customcertid
     * @param stdClass $cm the course module
     * @param string $search Optional recipient search term, see {@see self::get_search_sql()}.
     */
    public function get_number_of_issues(int $customcertid, stdClass $cm, string $search = ''): int {
        global $DB;

        [$conditionssql, $conditionsparams] = $this->get_conditional_issues_sql($cm);

        if (empty($conditionsparams)) {
            return 0;
        }

        [$searchsql, $searchparams] = $this->get_search_sql($cm, $search);
        $conditionssql .= $searchsql;
        $conditionsparams += $searchparams;

        $allparams = $conditionsparams + ['customcertid' => $customcertid];

        $sql = "SELECT COUNT(u.id) as count
                  FROM {user} u
            INNER JOIN {customcert_issues} ci
                    ON u.id = ci.userid
                 WHERE u.deleted = 0
                   AND ci.customcertid = :customcertid
                       $conditionssql";
        return $DB->count_records_sql($sql, $allparams);
    }

    /**
     * Build the recipient search condition, to be appended to the conditions from get_conditional_issues_sql().
     *
     * Matches (case-insensitively, as a partial match) the first name, last name, full name (in either order) and the identity
     * fields the current viewer is allowed to see. Custom profile fields are not searched.
     *
     * @param stdClass $cm the course module
     * @param string $search the search term
     * @return array [sql, params], with empty values when the term is blank
     */
    private function get_search_sql(stdClass $cm, string $search): array {
        global $DB;

        $search = trim($search);
        if ($search === '') {
            return ['', []];
        }

        $context = context_module::instance($cm->id);
        $identityfields = fields::for_identity($context, false)->get_required_fields();

        $columns = array_unique(array_merge(['firstname', 'lastname'], $identityfields));
        $expressions = array_map(static fn(string $column): string => "u.$column", $columns);
        $expressions[] = $DB->sql_fullname('u.firstname', 'u.lastname');
        $expressions[] = $DB->sql_fullname('u.lastname', 'u.firstname');

        $conditions = [];
        $params = [];
        foreach (array_values($expressions) as $i => $expression) {
            $param = 'search' . $i;
            $conditions[] = $DB->sql_like($expression, ":$param", false, false);
            $params[$param] = '%' . $DB->sql_like_escape($search) . '%';
        }

        return ['AND (' . implode(' OR ', $conditions) . ') ', $params];
    }

    /**
     * Build issue-report filters for the current viewer, excluding managers/admins
     * and restricting separate-group results to the viewer's group.
     * These are visibility rules, not the issuance eligibility rules in certificate_issuer_service.
     *
     * @param stdClass $cm the course module
     * @param int|null $groupid The group to restrict to (0 for all participants), or null to use the current
     *                          user's active group in the session. Pass it when no session is available.
     * @return array the conditional variables
     */
    public function get_conditional_issues_sql(stdClass $cm, ?int $groupid = null): array {
        global $DB, $USER;

        $groupmode = groups_get_activity_groupmode($cm);

        $context = context_module::instance($cm->id);
        $conditionssql = '';
        $conditionsparams = [];

        $certmanagers = array_keys(get_users_by_capability($context, 'mod/customcert:manage', 'u.id'));
        $certmanagers = array_merge($certmanagers, array_keys(get_admins()));
        [$sql, $params] = $DB->get_in_or_equal($certmanagers, SQL_PARAMS_NAMED, 'cert');
        $conditionssql .= "AND NOT u.id $sql \n";
        $conditionsparams += $params;

        if ($groupmode) {
            $canaccessallgroups = has_capability('moodle/site:accessallgroups', $context);
            $currentgroup = $groupid ?? groups_get_activity_group($cm);

            if (!$currentgroup && !$canaccessallgroups) {
                return ['', []];
            }

            if ($currentgroup) {
                if (!$canaccessallgroups) {
                    if (isguestuser()) {
                        return ['', []];
                    }

                    $usersgroups = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid);
                    if ($usersgroups) {
                        if (!isset($usersgroups[$currentgroup])) {
                            return ['', []];
                        }
                    } else {
                        return ['', []];
                    }
                }

                $groupusers = array_keys(groups_get_members($currentgroup, 'u.*'));
                if (empty($groupusers)) {
                    return ['', []];
                }

                [$sql, $params] = $DB->get_in_or_equal($groupusers, SQL_PARAMS_NAMED, 'grp');
                $conditionssql .= "AND u.id $sql ";
                $conditionsparams += $params;
            }
        }

        return [$conditionssql, $conditionsparams];
    }

    /**
     * List user ids whose issue for a certificate needs no further email processing.
     *
     * When $requirestudentemailed is true, only studentemailed = 0 remains a retry candidate;
     * NULL (legacy/unknown) on an already-processed issue is treated as handled, not retried.
     *
     * @param int $customcertid
     * @param bool $requirestudentemailed Whether emailstudents is enabled for this certificate.
     * @return array<int, stdClass> keyed by userid
     */
    public function list_emailed_users(int $customcertid, bool $requirestudentemailed): array {
        global $DB;

        $sql = "SELECT DISTINCT u.id
                  FROM {customcert_issues} ci
                  JOIN {user} u ON ci.userid = u.id
                 WHERE ci.customcertid = :customcertid
                       AND ci.emailed = 1";

        if ($requirestudentemailed) {
            $sql .= " AND (ci.studentemailed = 1 OR ci.studentemailed IS NULL)";
        }

        return $DB->get_records_sql($sql, ['customcertid' => $customcertid]);
    }
}

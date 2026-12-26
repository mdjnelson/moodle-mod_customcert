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

namespace mod_customcert;

use context_module;
use moodle_exception;
use stdClass;

/**
 * Group visibility checks for downloading another user's certificate.
 *
 * Shared by the web and mobile download routes. Callers remain responsible for the
 * mod/customcert:viewreport capability and for checking that an issue exists.
 *
 * @package   mod_customcert
 * @copyright 2026 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class download_access {
    /**
     * Returns whether the current user may download the certificate of the given recipient.
     *
     * @param stdClass $cm The course module.
     * @param int $userid The user whose certificate is requested.
     * @return bool
     */
    public static function can_download_for_user(stdClass $cm, int $userid): bool {
        global $USER;

        return self::can_view_user_certificate($cm, (int)$USER->id, $userid);
    }

    /**
     * Returns whether the viewer may access the certificate of the given recipient.
     *
     * The decision is made from stored group membership only, never from the group selected in the
     * session or supplied in the request, and denies by default. It does not depend on the current
     * user, so it can be used while acting as someone else, such as in the email service.
     *
     * Viewers without moodle/site:accessallgroups may only access recipients who share a group
     * with them, within the activity's grouping. This applies to both separate and visible groups, as
     * the report only lists members of a group the viewer belongs to in either mode. Recipients and
     * viewers who belong to no such group are denied.
     *
     * The report's exclusion of managers and administrators is a listing convenience rather than a
     * visibility boundary, so it is intentionally not applied here.
     *
     * @param stdClass $cm The course module.
     * @param int $viewerid The user who would access the certificate.
     * @param int $userid The user whose certificate is requested.
     * @return bool
     */
    public static function can_view_user_certificate(stdClass $cm, int $viewerid, int $userid): bool {
        if ($userid == $viewerid) {
            return true;
        }

        if (!groups_get_activity_groupmode($cm)) {
            return true;
        }

        if (has_capability('moodle/site:accessallgroups', context_module::instance($cm->id), $viewerid)) {
            return true;
        }

        $viewergroups = groups_get_all_groups($cm->course, $viewerid, $cm->groupingid, 'g.id');
        if (empty($viewergroups)) {
            return false;
        }

        $recipientgroups = groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id');

        return !empty(array_intersect_key($viewergroups, $recipientgroups));
    }

    /**
     * Returns whether the viewer may see the expiry date of a recipient's certificate when it starts from a date that
     * is private to the recipient, such as a grade or enrolment.
     *
     * This is the recipient, or someone who may view the report and the recipient's certificate. Other people, such
     * as those who can only verify a certificate, only see whether it has expired.
     *
     * @param stdClass $cm The course module.
     * @param int $viewerid The user viewing the expiry, or 0 if not logged in.
     * @param int $userid The user the certificate was issued to.
     * @return bool
     */
    public static function can_view_private_expiry(stdClass $cm, int $viewerid, int $userid): bool {
        if ($viewerid <= 0) {
            return false;
        }

        if ($viewerid === $userid) {
            return true;
        }

        return has_capability('mod/customcert:viewreport', context_module::instance($cm->id), $viewerid)
            && self::can_view_user_certificate($cm, $viewerid, $userid);
    }

    /**
     * Requires that the current user may download the certificate of the given recipient.
     *
     * @param stdClass $cm The course module.
     * @param int $userid The user whose certificate is requested.
     * @throws moodle_exception If access is denied.
     */
    public static function require_download_for_user(stdClass $cm, int $userid): void {
        if (!self::can_download_for_user($cm, $userid)) {
            throw new moodle_exception('nopermissions', 'error', '', get_string('download'));
        }
    }
}

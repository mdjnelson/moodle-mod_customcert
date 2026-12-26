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

use grade_grade;
use grade_item;
use restore_customcert_activity_task;
use stdClass;

/**
 * Resolves the date sources offered by the Date and Expiry elements to a timestamp.
 *
 * A source is the value stored by the element: one of the constants below, 'gradeitem:<id>' for a grade item
 * (including outcomes and manual items), or a course module id for an activity grade.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class date_source_resolver {
    /** @var string Course grade date. */
    public const string COURSE_GRADE = '0';

    /** @var string Date the certificate was issued. */
    public const string ISSUE = '-1';

    /** @var string Course completion date. */
    public const string COMPLETION = '-2';

    /** @var string Course start date. */
    public const string COURSE_START = '-3';

    /** @var string Course end date. */
    public const string COURSE_END = '-4';

    /** @var string Current date. */
    public const string CURRENT_DATE = '-5';

    /** @var string Enrolment start date. */
    public const string ENROLMENT_START = '-6';

    /** @var string Enrolment end date. */
    public const string ENROLMENT_END = '-7';

    /** @var string Prefix of a grade item source. */
    private const string GRADE_ITEM_PREFIX = 'gradeitem:';

    /**
     * Resolve a date source to a timestamp for a user.
     *
     * Nothing falls back to another date: an unavailable or unrecognised source returns null. This only reads, so it
     * is safe wherever a certificate is viewed. See {@see self::refresh_grades()} to bring grades up to date.
     *
     * @param string $source The stored date source.
     * @param int $courseid The course the certificate belongs to. Activities and grade items must be in it.
     * @param int $userid The user the date is for.
     * @param stdClass|null $issue The user's issue, required for the ISSUE source.
     * @return int|null The timestamp, or null if the source has no date for the user.
     */
    public static function resolve(
        string $source,
        int $courseid,
        int $userid,
        ?stdClass $issue = null
    ): ?int {
        global $DB;

        $date = null;
        if ($source === self::ISSUE) {
            $date = $issue->timecreated ?? null;
        } else if ($source === self::CURRENT_DATE) {
            $date = time();
        } else if ($source === self::COMPLETION) {
            $sql = "SELECT MAX(c.timecompleted)
                      FROM {course_completions} c
                     WHERE c.userid = :userid
                       AND c.course = :courseid";
            $date = $DB->get_field_sql($sql, ['userid' => $userid, 'courseid' => $courseid]);
        } else if ($source === self::ENROLMENT_START) {
            // Across all the user's enrolments in the course, whatever their status, so that suspending one does not
            // change the date. The creation time is used for one that has no start time.
            $sql = "SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                      FROM {enrol} e
                      JOIN {user_enrolments} ue ON ue.enrolid = e.id
                     WHERE e.courseid = :courseid
                       AND ue.userid = :userid";
            $date = $DB->get_field_sql($sql, ['userid' => $userid, 'courseid' => $courseid]);
        } else if ($source === self::ENROLMENT_END) {
            // The last end of the user's enrolments. An enrolment that does not end has no end time, which is never
            // the latest unless none of them end, in which case there is no date.
            $sql = "SELECT MAX(ue.timeend)
                      FROM {enrol} e
                      JOIN {user_enrolments} ue ON ue.enrolid = e.id
                     WHERE e.courseid = :courseid
                       AND ue.userid = :userid";
            $date = $DB->get_field_sql($sql, ['userid' => $userid, 'courseid' => $courseid]);
        } else if ($source === self::COURSE_START) {
            $date = $DB->get_field('course', 'startdate', ['id' => $courseid]);
        } else if ($source === self::COURSE_END) {
            $date = $DB->get_field('course', 'enddate', ['id' => $courseid]);
        } else {
            $date = self::get_grade_date($source, $courseid, $userid);
        }

        return empty($date) ? null : (int)$date;
    }

    /**
     * Map a course module or grade item source to its restored id.
     *
     * Sources that are not tied to a course module or grade item are returned unchanged.
     *
     * @param string $source The stored date source.
     * @param restore_customcert_activity_task $restore The restore task.
     * @return string|null The source to store, or null if it is an activity or grade item that was not restored.
     */
    public static function map_restored_source(string $source, restore_customcert_activity_task $restore): ?string {
        $gradeitemid = self::get_grade_item_id($source);
        if ($gradeitemid !== null) {
            $newid = $restore->get_mappingid('grade_item', $gradeitemid);
            return $newid ? self::GRADE_ITEM_PREFIX . $newid : null;
        }

        $cmid = self::get_course_module_id($source);
        if ($cmid !== null) {
            $newid = $restore->get_mappingid('course_module', $cmid);
            return $newid ? (string)$newid : null;
        }

        return $source;
    }

    /**
     * Whether a source refers to a course module or grade item, so is only meaningful in its own course.
     *
     * @param string $source The stored date source.
     * @return bool
     */
    public static function is_course_specific(string $source): bool {
        return self::get_grade_item_id($source) !== null || self::get_course_module_id($source) !== null;
    }

    /**
     * Get the date a user was graded for a course grade, grade item or activity source.
     *
     * Only the stored grade is read, as Moodle's course grade function can create the course grade item.
     *
     * @param string $source The stored date source.
     * @param int $courseid The course the grade must belong to.
     * @param int $userid The user.
     * @return int|null Null if the source is not a grade, or there is no grade.
     */
    private static function get_grade_date(string $source, int $courseid, int $userid): ?int {
        $gradeitem = self::get_source_grade_item($source, $courseid);
        if (!$gradeitem) {
            return null;
        }

        $dategraded = (new grade_grade(['itemid' => $gradeitem->id, 'userid' => $userid]))->get_dategraded();

        return $dategraded === null ? null : (int)$dategraded;
    }

    /**
     * Regrade the course of a grade source if its grades need it, so that the stored grades are up to date.
     *
     * This writes to the gradebook, so it is only for where that is already expected, which is generating a PDF.
     * Elements that read the same grade do so before or after each other, so each refreshes first to show the same
     * date whatever their order. As Moodle does when it reads activity grades, a failed regrade is not retried by the
     * next grade read.
     *
     * @param string $source The stored date source. Only a course grade, grade item or activity in the course that
     *                       has a grade item is refreshed.
     * @param int $courseid The course.
     */
    public static function refresh_grades(string $source, int $courseid): void {
        if (self::get_source_grade_item($source, $courseid) === null) {
            return;
        }

        $courseitem = grade_item::fetch(['courseid' => $courseid, 'itemtype' => 'course']);
        if ($courseitem && $courseitem->needsupdate && grade_regrade_final_grades($courseid) !== true) {
            $courseitem->regrading_finished();
        }
    }

    /**
     * Get the existing grade item a course grade, grade item or activity source refers to.
     *
     * @param string $source The stored date source.
     * @param int $courseid The course the grade item must belong to.
     * @return grade_item|null Null if the source is not a grade or the grade item does not exist in the course.
     */
    private static function get_source_grade_item(string $source, int $courseid): ?grade_item {
        $params = ['courseid' => $courseid];
        if ($source === self::COURSE_GRADE) {
            $params['itemtype'] = 'course';
        } else if (($gradeitemid = self::get_grade_item_id($source)) !== null) {
            $params['id'] = $gradeitemid;
        } else if (($cmid = self::get_course_module_id($source)) !== null) {
            $params['id'] = self::get_course_module_grade_item_id($cmid, $courseid);
            if ($params['id'] === null) {
                return null;
            }
        } else {
            return null;
        }

        return grade_item::fetch($params) ?: null;
    }

    /**
     * Get the id of the main grade item of an activity in a course.
     *
     * @param int $cmid The course module id.
     * @param int $courseid The course the activity must belong to.
     * @return int|null Null if the activity is not in the course or has no grade item.
     */
    private static function get_course_module_grade_item_id(int $cmid, int $courseid): ?int {
        global $DB;

        $sql = "SELECT gi.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                  JOIN {grade_items} gi ON gi.itemtype = 'mod'
                                       AND gi.itemmodule = m.name
                                       AND gi.iteminstance = cm.instance
                                       AND gi.courseid = cm.course
                                       AND gi.itemnumber = 0
                 WHERE cm.id = :cmid
                   AND cm.course = :courseid";
        $id = $DB->get_field_sql($sql, ['cmid' => $cmid, 'courseid' => $courseid]);

        return $id ? (int)$id : null;
    }

    /**
     * Get the grade item id from a 'gradeitem:<id>' source.
     *
     * @param string $source The stored date source.
     * @return int|null Null if the source is not a grade item.
     */
    private static function get_grade_item_id(string $source): ?int {
        if (!str_starts_with($source, self::GRADE_ITEM_PREFIX)) {
            return null;
        }

        $id = substr($source, strlen(self::GRADE_ITEM_PREFIX));
        return ctype_digit($id) ? (int)$id : null;
    }

    /**
     * Get the course module id from a source, which stores it as a bare number.
     *
     * @param string $source The stored date source.
     * @return int|null Null if the source is not a course module.
     */
    private static function get_course_module_id(string $source): ?int {
        return ctype_digit($source) && (int)$source > 0 ? (int)$source : null;
    }
}

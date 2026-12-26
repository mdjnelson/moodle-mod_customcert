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

/**
 * Unit tests for the date source resolver.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use grade_grade;
use grade_item;
use grade_outcome;
use mod_customcert\service\date_source_resolver;
use mod_customcert\tests\fixtures\minimal_restore_task;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/customcert/backup/moodle2/restore_customcert_activity_task.class.php');
require_once(__DIR__ . '/fixtures/minimal_restore_task.php');

/**
 * Unit tests for the date source resolver.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(date_source_resolver::class)]
final class date_source_resolver_test extends advanced_testcase {
    /** @var int A fixed grade date. */
    private const int GRADED = 1700000000;

    /**
     * Give a user a grade on a grade item, graded at a known time.
     *
     * @param grade_item $item
     * @param int $userid
     * @param int $time The date graded.
     * @param float|null $finalgrade The grade, or null for an ungraded row.
     */
    private function grade(grade_item $item, int $userid, int $time, ?float $finalgrade = 75): void {
        $grade = new grade_grade();
        $grade->itemid = $item->id;
        $grade->userid = $userid;
        $grade->rawgrade = $finalgrade;
        $grade->finalgrade = $finalgrade;
        $grade->rawgrademax = 100;
        $grade->rawgrademin = 0;
        $grade->timecreated = $time;
        $grade->timemodified = $time;
        $grade->insert();
    }

    /**
     * The issue date comes from the supplied issue, and there is no date without one.
     */
    public function test_issue_date(): void {
        $this->resetAfterTest();

        $issue = (object)['timecreated' => 1600000000];
        $this->assertSame(1600000000, date_source_resolver::resolve(date_source_resolver::ISSUE, 2, 3, $issue));
        $this->assertNull(date_source_resolver::resolve(date_source_resolver::ISSUE, 2, 3));
    }

    /**
     * The current date is the current time.
     */
    public function test_current_date(): void {
        $this->resetAfterTest();

        $before = time();
        $date = date_source_resolver::resolve(date_source_resolver::CURRENT_DATE, 2, 3);
        $this->assertGreaterThanOrEqual($before, $date);
        $this->assertLessThanOrEqual(time(), $date);
    }

    /**
     * Course start and end dates, where no end date means there is no date.
     */
    public function test_course_dates(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['startdate' => 1500000000, 'enddate' => 1600000000]);
        $open = $this->getDataGenerator()->create_course(['startdate' => 1500000000, 'enddate' => 0]);

        $start = date_source_resolver::COURSE_START;
        $end = date_source_resolver::COURSE_END;
        $this->assertSame(1500000000, date_source_resolver::resolve($start, (int)$course->id, 2));
        $this->assertSame(1600000000, date_source_resolver::resolve($end, (int)$course->id, 2));
        $this->assertNull(date_source_resolver::resolve($end, (int)$open->id, 2));
    }

    /**
     * Course completion uses the latest completion, and is unavailable until completed.
     */
    public function test_completion_date(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        $source = date_source_resolver::COMPLETION;
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $DB->insert_record('course_completions', (object)[
            'userid' => $user->id,
            'course' => $course->id,
            'timeenrolled' => 0,
            'timestarted' => 0,
            'timecompleted' => 1650000000,
        ]);
        $this->assertSame(1650000000, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $other = $this->getDataGenerator()->create_user();
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$other->id));
    }

    /**
     * Enrolment start uses the start time, then the time the enrolment was created. Enrolment end needs an end time.
     */
    public function test_enrolment_dates(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $dated = $this->getDataGenerator()->create_user();
        $open = $this->getDataGenerator()->create_user();
        $unenrolled = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($dated->id, $course->id, null, 'manual', 1550000000, 1560000000);
        $before = time();
        $this->getDataGenerator()->enrol_user($open->id, $course->id);

        $start = date_source_resolver::ENROLMENT_START;
        $end = date_source_resolver::ENROLMENT_END;
        $this->assertSame(1550000000, date_source_resolver::resolve($start, (int)$course->id, (int)$dated->id));
        $this->assertSame(1560000000, date_source_resolver::resolve($end, (int)$course->id, (int)$dated->id));

        $this->assertGreaterThanOrEqual($before, date_source_resolver::resolve($start, (int)$course->id, (int)$open->id));
        $this->assertNull(date_source_resolver::resolve($end, (int)$course->id, (int)$open->id));

        $this->assertNull(date_source_resolver::resolve($start, (int)$course->id, (int)$unenrolled->id));
        $this->assertNull(date_source_resolver::resolve($end, (int)$course->id, (int)$unenrolled->id));
    }

    /**
     * Enrol a user in a course with a new enrolment method instance, with given times and statuses.
     *
     * @param \stdClass $course
     * @param int $userid
     * @param array $row The user enrolment: timestart, timeend, timecreated and optionally status and instancestatus.
     */
    private function add_enrolment(\stdClass $course, int $userid, array $row): void {
        global $DB;

        static $sortorder = 100;
        $instanceid = $DB->insert_record('enrol', (object)[
            'enrol' => 'self',
            'courseid' => $course->id,
            'status' => $row['instancestatus'] ?? ENROL_INSTANCE_ENABLED,
            'sortorder' => $sortorder++,
            'timecreated' => 1,
            'timemodified' => 1,
        ]);
        $DB->insert_record('user_enrolments', (object)[
            'enrolid' => $instanceid,
            'userid' => $userid,
            'status' => $row['status'] ?? ENROL_USER_ACTIVE,
            'timestart' => $row['timestart'],
            'timeend' => $row['timeend'],
            'timecreated' => $row['timecreated'],
            'timemodified' => $row['timecreated'],
        ]);
    }

    /**
     * Multiple enrolments in the course give the earliest start, using when it was created if it has no start, and the
     * latest end that is set, whichever order they were created in, and whatever their status.
     *
     * @param array[] $rows The user enrolments in the order to create them.
     * @param int|null $start The expected enrolment start date.
     * @param int|null $end The expected enrolment end date.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('multiple_enrolments')]
    public function test_multiple_enrolments_give_a_deterministic_date(array $rows, ?int $start, ?int $end): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach ($rows as $row) {
            $this->add_enrolment($course, (int)$user->id, $row);
        }
        // Another user's enrolments do not count.
        $this->add_enrolment($course, (int)$other->id, ['timestart' => 1, 'timeend' => 9999999999, 'timecreated' => 1]);

        $this->assertSame($start, date_source_resolver::resolve(
            date_source_resolver::ENROLMENT_START,
            (int)$course->id,
            (int)$user->id
        ));
        $this->assertSame($end, date_source_resolver::resolve(
            date_source_resolver::ENROLMENT_END,
            (int)$course->id,
            (int)$user->id
        ));
    }

    /**
     * Data provider for users with multiple enrolments, each with its rows in every order.
     *
     * @return array<string, array{array[], int|null, int|null}>
     */
    public static function multiple_enrolments(): array {
        $limited = ['timestart' => 1000, 'timeend' => 5000, 'timecreated' => 900];
        $open = ['timestart' => 0, 'timeend' => 0, 'timecreated' => 500];
        $later = ['timestart' => 2000, 'timeend' => 9000, 'timecreated' => 100];
        $scenarios = [
            'earliest start and latest end' => [[$limited, $later], 1000, 9000],
            'a start time is used before when it was created' => [[$limited, $open], 500, 5000],
            'an enrolment without an end is not counted' => [[$open, $limited], 500, 5000],
            'only enrolments without an end have none' => [[$open, ['timeend' => 0] + $limited + $open], 500, null],
            'suspended enrolment still counts' => [[$limited, ['status' => ENROL_USER_SUSPENDED] + $later], 1000, 9000],
            'suspended enrolment that is earliest still counts' => [
                [['status' => ENROL_USER_SUSPENDED] + $open, $later],
                500,
                9000,
            ],
            'disabled enrolment method still counts' => [
                [$limited, ['instancestatus' => ENROL_INSTANCE_DISABLED] + $later],
                1000,
                9000,
            ],
            'all three' => [[$limited, $open, ['status' => ENROL_USER_SUSPENDED] + $later], 500, 9000],
        ];

        $cases = [];
        foreach ($scenarios as $name => [$rows, $start, $end]) {
            $orders = ['in order' => $rows, 'reversed' => array_reverse($rows)];
            if (count($rows) > 2) {
                $orders['rotated'] = array_merge(array_slice($rows, 1), array_slice($rows, 0, 1));
            }
            foreach ($orders as $order => $ordered) {
                $cases["$name, $order"] = [$ordered, $start, $end];
            }
        }

        return $cases;
    }

    /**
     * The course grade date, which is unavailable until the user has a course grade.
     */
    public function test_course_grade_date(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        $source = date_source_resolver::COURSE_GRADE;
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $this->grade(grade_item::fetch_course_item($course->id), (int)$user->id, self::GRADED);
        $this->assertSame(self::GRADED, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));
    }

    /**
     * An activity is identified by its course module id.
     */
    public function test_activity_grade_date(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $item = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $course->id,
        ]);

        $source = (string)$assign->cmid;
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $this->grade($item, (int)$user->id, self::GRADED);
        $this->assertSame(self::GRADED, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id);
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$other->id));
    }

    /**
     * Resolving a date only reads, so it never regrades the course. Refreshing regrades it for a grade source only.
     */
    public function test_only_refreshing_grades_regrades_the_course(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $item = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $course->id,
        ]);
        $this->grade($item, (int)$user->id, self::GRADED);
        $manual = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $course->id])->id]);
        $this->grade($manual, (int)$user->id, self::GRADED);
        $courseitem = grade_item::fetch_course_item($course->id);
        $this->grade($courseitem, (int)$user->id, self::GRADED);

        $grades = [(string)$assign->cmid, 'gradeitem:' . $manual->id, date_source_resolver::COURSE_GRADE];
        $others = [
            date_source_resolver::ISSUE, date_source_resolver::COMPLETION, date_source_resolver::COURSE_START,
            date_source_resolver::ENROLMENT_START, 'gradeitem:999999', 'not a source',
        ];
        $courseitem->force_regrading();
        foreach ($grades as $source) {
            $this->assertSame(self::GRADED, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));
            $this->assertNotEmpty(grade_needs_regrade_final_grades($course->id), $source);
        }

        foreach ($others as $source) {
            date_source_resolver::refresh_grades($source, (int)$course->id);
            $this->assertNotEmpty(grade_needs_regrade_final_grades($course->id), $source);
        }

        foreach ($grades as $source) {
            $courseitem->force_regrading();
            date_source_resolver::refresh_grades($source, (int)$course->id);
            $this->assertEmpty(grade_needs_regrade_final_grades($course->id), $source);
        }
    }

    /**
     * An activity that does not exist, is in another course or has no grade item does not start a regrade, as it has
     * no date to refresh.
     */
    public function test_refreshing_an_unusable_activity_does_not_regrade_the_course(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $nograde = $this->getDataGenerator()->create_module('label', ['course' => $course->id]);
        $otherassign = $this->getDataGenerator()->create_module('assign', ['course' => $other->id]);
        grade_item::fetch_course_item($course->id)->force_regrading();

        foreach (['999999', (string)$nograde->cmid, (string)$otherassign->cmid] as $source) {
            date_source_resolver::refresh_grades($source, (int)$course->id);
            $this->assertNotEmpty(grade_needs_regrade_final_grades($course->id), $source);
        }

        date_source_resolver::refresh_grades((string)$assign->cmid, (int)$course->id);
        $this->assertEmpty(grade_needs_regrade_final_grades($course->id));
    }

    /**
     * A regrade that fails is not tried again for the next user, as a report would repeat it for every user.
     */
    public function test_failed_regrade_is_not_retried(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        // Two items that calculate from each other cannot be regraded.
        $items = [];
        foreach (['a', 'b'] as $idnumber) {
            $items[$idnumber] = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item([
                'courseid' => $course->id, 'idnumber' => $idnumber,
            ])->id]);
        }
        $items['a']->set_calculation('=##gi' . $items['b']->id . '##');
        $items['b']->set_calculation('=##gi' . $items['a']->id . '##');
        grade_item::fetch_course_item($course->id)->force_regrading();
        $this->assertNotTrue(grade_regrade_final_grades($course->id));
        grade_item::fetch_course_item($course->id)->force_regrading();

        // The failed regrade leaves nothing flagged, so the next user's grade does not start another.
        date_source_resolver::refresh_grades((string)$assign->cmid, (int)$course->id);
        $this->assertEmpty(grade_needs_regrade_final_grades($course->id));
    }

    /**
     * Resolving a course grade date never creates the course grade item.
     */
    public function test_course_grade_date_does_not_create_the_course_grade_item(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $DB->delete_records('grade_items', ['courseid' => $course->id, 'itemtype' => 'course']);

        $source = date_source_resolver::COURSE_GRADE;
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));
        date_source_resolver::refresh_grades($source, (int)$course->id);
        $this->assertFalse($DB->record_exists('grade_items', ['courseid' => $course->id, 'itemtype' => 'course']));
    }

    /**
     * A manual grade item is identified by its grade item id.
     */
    public function test_manual_grade_item_date(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $item = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $course->id])->id]);

        $source = 'gradeitem:' . $item->id;
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $this->grade($item, (int)$user->id, self::GRADED);
        $this->assertSame(self::GRADED, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));
    }

    /**
     * A grade outcome is identified by its grade item id, and has its own date.
     */
    public function test_grade_outcome_date(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->enableoutcomes = 1;

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);

        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Not yet,Competent']);
        $outcome = new grade_outcome([
            'courseid' => $course->id, 'shortname' => 'out1', 'fullname' => 'Outcome 1', 'scaleid' => $scale->id,
        ]);
        $outcome->insert();
        $item = new grade_item([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $assign->id,
            'itemnumber' => 1,
            'itemname' => 'Outcome 1',
            'outcomeid' => $outcome->id,
            'gradetype' => GRADE_TYPE_SCALE,
            'scaleid' => $scale->id,
        ]);
        $item->insert();
        $item = grade_item::fetch(['id' => $item->id]);
        $this->assertTrue($item->is_outcome_item());

        $source = 'gradeitem:' . $item->id;
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        $this->grade($item, (int)$user->id, self::GRADED + 100, 2);
        $this->assertSame(self::GRADED + 100, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));

        // The outcome is offered by the form under the grade item id.
        $this->assertArrayHasKey($source, element_helper::get_grade_items($course));
    }

    /**
     * An overridden grade is dated by the override, as the gradebook does.
     */
    public function test_overridden_grade_uses_override_date(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $item = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $course->id])->id]);
        $this->grade($item, (int)$user->id, self::GRADED);

        $grade = grade_grade::fetch(['itemid' => $item->id, 'userid' => $user->id]);
        $grade->overridden = self::GRADED + 500;
        $grade->update();

        $source = 'gradeitem:' . $item->id;
        $this->assertSame(self::GRADED + 500, date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));
    }

    /**
     * A grade row with no grade and no feedback has no date.
     */
    public function test_ungraded_row_has_no_date(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $item = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $course->id])->id]);
        $this->grade($item, (int)$user->id, self::GRADED, null);

        $this->assertNull(date_source_resolver::resolve('gradeitem:' . $item->id, (int)$course->id, (int)$user->id));
    }

    /**
     * Activities and grade items from another course are not resolved, even for a user who has a grade.
     */
    public function test_items_from_another_course_are_unavailable(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->getDataGenerator()->enrol_user($user->id, $other->id);

        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $other->id]);
        $assignitem = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $other->id,
        ]);
        $this->grade($assignitem, (int)$user->id, self::GRADED);
        $manual = grade_item::fetch(['id' => $this->getDataGenerator()->create_grade_item(['courseid' => $other->id])->id]);
        $this->grade($manual, (int)$user->id, self::GRADED);

        $this->assertSame(
            self::GRADED,
            date_source_resolver::resolve((string)$assign->cmid, (int)$other->id, (int)$user->id)
        );
        $this->assertNull(date_source_resolver::resolve((string)$assign->cmid, (int)$course->id, (int)$user->id));
        $this->assertNull(date_source_resolver::resolve('gradeitem:' . $manual->id, (int)$course->id, (int)$user->id));
    }

    /**
     * Unrecognised sources have no date.
     *
     * @param string $source
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unrecognised_sources')]
    public function test_unrecognised_sources_have_no_date(string $source): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->assertNull(date_source_resolver::resolve($source, (int)$course->id, (int)$user->id));
    }

    /**
     * Data provider for unrecognised sources.
     *
     * @return array<string, array{string}>
     */
    public static function unrecognised_sources(): array {
        return [
            'empty' => [''],
            'text' => ['coursecomplete'],
            'expiry interval constant' => ['-8'],
            'unknown negative' => ['-99'],
            'missing activity' => ['999999'],
            'missing grade item' => ['gradeitem:999999'],
            'malformed grade item' => ['gradeitem:abc'],
            'empty grade item' => ['gradeitem:'],
            'padded number' => [' 5'],
        ];
    }

    /**
     * Activities and grade items are mapped to their restored ids, and are null if they were not restored. Nothing
     * else is changed.
     */
    public function test_map_restored_source(): void {
        $task = new minimal_restore_task('rid-' . uniqid(), 0);
        $task->set_mapping('course_module', 456, 999);
        $task->set_mapping('grade_item', 321, 777);

        $this->assertSame('999', date_source_resolver::map_restored_source('456', $task));
        $this->assertSame('gradeitem:777', date_source_resolver::map_restored_source('gradeitem:321', $task));

        // An id is mapped within its own type.
        $this->assertNull(date_source_resolver::map_restored_source('321', $task));
        $this->assertNull(date_source_resolver::map_restored_source('gradeitem:456', $task));
        $this->assertNull(date_source_resolver::map_restored_source('457', $task));

        foreach (['0', '-1', '-3', '-7', 'award', 'coursecomplete', ''] as $source) {
            $this->assertSame($source, date_source_resolver::map_restored_source($source, $task));
        }
    }

    /**
     * Only activities and grade items are course specific.
     *
     * @param string $source
     * @param bool $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('course_specific_sources')]
    public function test_is_course_specific(string $source, bool $expected): void {
        $this->assertSame($expected, date_source_resolver::is_course_specific($source));
    }

    /**
     * Data provider for course specific sources.
     *
     * @return array<string, array{string, bool}>
     */
    public static function course_specific_sources(): array {
        return [
            'activity' => ['12', true],
            'grade item' => ['gradeitem:5', true],
            'course grade' => ['0', false],
            'issue' => ['-1', false],
            'course start' => ['-3', false],
            'award' => ['award', false],
            'empty' => ['', false],
            'malformed grade item' => ['gradeitem:x', false],
        ];
    }
}

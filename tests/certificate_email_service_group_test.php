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

use advanced_testcase;
use mod_customcert\service\certificate_email_service;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use stdClass;

/**
 * Tests that teacher certificate emails respect the activity group mode.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \mod_customcert\service\certificate_email_service
 */
final class certificate_email_service_group_test extends advanced_testcase {
    /**
     * Creates a course and a certificate activity with a valid template.
     *
     * @param int $groupmode The activity group mode.
     * @param int $groupingid The activity grouping.
     * @param array $courseoptions Extra course options.
     * @param array $certoptions Extra certificate options.
     * @return array The course and certificate record.
     */
    private function create_activity(
        int $groupmode,
        int $groupingid = 0,
        array $courseoptions = [],
        array $certoptions = []
    ): array {
        $course = $this->create_course($courseoptions);

        return [$course, $this->create_certificate($course, $groupmode, $groupingid, $certoptions)];
    }

    /**
     * Creates a course, preventing editing teachers from accessing all groups.
     *
     * @param array $options Course options.
     * @return stdClass
     */
    private function create_course(array $options = []): stdClass {
        global $DB;

        set_config('sendcoursewelcomemessage', 0, 'enrol_manual');

        // Teachers only differ by group when they lack moodle/site:accessallgroups.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/site:accessallgroups', CAP_PREVENT, $roleid, \context_system::instance()->id, true);

        return $this->getDataGenerator()->create_course($options);
    }

    /**
     * Creates a certificate with a valid template in the course.
     *
     * @param stdClass $course
     * @param int $groupmode
     * @param int $groupingid
     * @param array $certoptions
     * @return stdClass
     */
    private function create_certificate(stdClass $course, int $groupmode, int $groupingid, array $certoptions = []): stdClass {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', $certoptions + [
            'course' => $course->id,
            'groupmode' => $groupmode,
            'groupingid' => $groupingid,
            'emailteachers' => 1,
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $pageid = template_service::create()->add_page($template);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        return $customcert;
    }

    /**
     * Creates a user enrolled with the given role and added to the given groups.
     *
     * @param stdClass $course
     * @param string $role
     * @param stdClass[] $groups
     * @return stdClass
     */
    private function create_member(stdClass $course, string $role, array $groups = []): stdClass {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, $role);
        foreach ($groups as $group) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }

        return $user;
    }

    /**
     * Creates a group in the course.
     *
     * @param stdClass $course
     * @return stdClass
     */
    private function create_group(stdClass $course): stdClass {
        return $this->getDataGenerator()->create_group(['courseid' => $course->id]);
    }

    /**
     * Issues a certificate to the student, sends the emails and returns the recipient addresses.
     *
     * @param stdClass $customcert
     * @param stdClass $student
     * @return string[] Sorted recipient email addresses.
     */
    private function send_and_get_recipients(stdClass $customcert, stdClass $student): array {
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$student->id);

        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $recipients = array_map(fn($message) => $message->to, $sink->get_messages());
        $sink->close();

        sort($recipients);

        return $recipients;
    }

    /**
     * Returns the sorted email addresses of the given users.
     *
     * @param stdClass[] $users
     * @return string[]
     */
    private function emails(array $users): array {
        $emails = array_map(fn($user) => $user->email, $users);
        sort($emails);

        return $emails;
    }

    /**
     * Separate groups: only teachers sharing a group with the student are emailed.
     *
     * @covers ::send_issue
     */
    public function test_separate_groups_emails_only_teachers_in_shared_group(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(SEPARATEGROUPS);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $teachera = $this->create_member($course, 'editingteacher', [$groupa]);
        $this->create_member($course, 'editingteacher', [$groupb]);
        $student = $this->create_member($course, 'student', [$groupa]);

        $this->assertSame($this->emails([$teachera]), $this->send_and_get_recipients($customcert, $student));
    }

    /**
     * Teachers with moodle/site:accessallgroups are emailed for every group, including ungrouped students.
     *
     * @covers ::send_issue
     */
    public function test_accessallgroups_teacher_is_always_emailed(): void {
        global $DB;

        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(SEPARATEGROUPS);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $roleid, \context_system::instance()->id, true);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $teacher = $this->create_member($course, 'editingteacher', [$groupb]);
        $grouped = $this->create_member($course, 'student', [$groupa]);
        $ungrouped = $this->create_member($course, 'student');

        $this->assertSame($this->emails([$teacher]), $this->send_and_get_recipients($customcert, $grouped));
        $this->assertSame($this->emails([$teacher]), $this->send_and_get_recipients($customcert, $ungrouped));
    }

    /**
     * Teachers or students without a group membership are not matched in a group mode.
     *
     * @covers ::send_issue
     */
    public function test_users_without_groups_are_not_matched(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(SEPARATEGROUPS);
        $groupa = $this->create_group($course);
        $this->create_member($course, 'editingteacher');
        $this->create_member($course, 'editingteacher', [$groupa]);
        $ungrouped = $this->create_member($course, 'student');
        $grouped = $this->create_member($course, 'student', [$groupa]);

        $this->assertSame([], $this->send_and_get_recipients($customcert, $ungrouped));

        $teacherless = $this->create_member($course, 'student');
        $this->assertSame([], $this->send_and_get_recipients($customcert, $teacherless));
        $this->assertCount(1, $this->send_and_get_recipients($customcert, $grouped));
    }

    /**
     * Visible groups follows the download policy: only teachers in a shared group are emailed.
     *
     * @covers ::send_issue
     */
    public function test_visible_groups_follows_download_policy(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(VISIBLEGROUPS);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $teachera = $this->create_member($course, 'editingteacher', [$groupa]);
        $this->create_member($course, 'editingteacher', [$groupb]);
        $student = $this->create_member($course, 'student', [$groupa]);

        $this->assertSame($this->emails([$teachera]), $this->send_and_get_recipients($customcert, $student));
    }

    /**
     * Without a group mode every eligible teacher is emailed, as before.
     *
     * @covers ::send_issue
     */
    public function test_no_groups_mode_emails_all_teachers(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(NOGROUPS);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $teachera = $this->create_member($course, 'editingteacher', [$groupa]);
        $teacherb = $this->create_member($course, 'editingteacher', [$groupb]);
        $teachernone = $this->create_member($course, 'editingteacher');
        $student = $this->create_member($course, 'student', [$groupa]);

        $this->assertSame(
            $this->emails([$teachera, $teacherb, $teachernone]),
            $this->send_and_get_recipients($customcert, $student)
        );
    }

    /**
     * Any shared group is enough when teacher or student belong to several.
     *
     * @covers ::send_issue
     */
    public function test_multiple_group_memberships(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(SEPARATEGROUPS);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $groupc = $this->create_group($course);
        $teacherab = $this->create_member($course, 'editingteacher', [$groupa, $groupb]);
        $this->create_member($course, 'editingteacher', [$groupc]);
        $student = $this->create_member($course, 'student', [$groupb, $groupc]);

        $recipients = $this->send_and_get_recipients($customcert, $student);
        $this->assertCount(2, $recipients);

        $studentc = $this->create_member($course, 'student', [$groupa]);
        $this->assertSame($this->emails([$teacherab]), $this->send_and_get_recipients($customcert, $studentc));
    }

    /**
     * Groups outside the activity grouping do not grant access.
     *
     * @covers ::send_issue
     */
    public function test_activity_grouping_is_respected(): void {
        $this->resetAfterTest();

        $course = $this->create_course();
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $course->id]);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $unrelated = $this->create_group($course);
        $this->getDataGenerator()->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $groupa->id]);
        $this->getDataGenerator()->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $groupb->id]);
        $customcert = $this->create_certificate($course, SEPARATEGROUPS, (int)$grouping->id);

        $teachera = $this->create_member($course, 'editingteacher', [$groupa, $unrelated]);
        $this->create_member($course, 'editingteacher', [$unrelated]);
        $this->create_member($course, 'editingteacher', [$groupb]);
        $student = $this->create_member($course, 'student', [$groupa, $unrelated]);

        $this->assertSame($this->emails([$teachera]), $this->send_and_get_recipients($customcert, $student));
    }

    /**
     * Group mode forced at course level applies even if the activity has none.
     *
     * @covers ::send_issue
     */
    public function test_forced_course_group_mode_applies(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(NOGROUPS, 0, [
            'groupmode' => SEPARATEGROUPS,
            'groupmodeforce' => 1,
        ]);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $teachera = $this->create_member($course, 'editingteacher', [$groupa]);
        $this->create_member($course, 'editingteacher', [$groupb]);
        $student = $this->create_member($course, 'student', [$groupa]);

        $this->assertSame($this->emails([$teachera]), $this->send_and_get_recipients($customcert, $student));
    }

    /**
     * Student and additional recipient emails are unaffected by group mode.
     *
     * @covers ::send_issue
     */
    public function test_student_and_additional_recipients_are_unchanged(): void {
        $this->resetAfterTest();

        [$course, $customcert] = $this->create_activity(SEPARATEGROUPS, 0, [], [
            'emailstudents' => 1,
            'emailothers' => 'others@example.com',
        ]);
        $groupa = $this->create_group($course);
        $groupb = $this->create_group($course);
        $this->create_member($course, 'editingteacher', [$groupb]);
        $student = $this->create_member($course, 'student', [$groupa]);

        $expected = [$student->email, 'others@example.com'];
        sort($expected);
        $this->assertSame($expected, $this->send_and_get_recipients($customcert, $student));
    }
}

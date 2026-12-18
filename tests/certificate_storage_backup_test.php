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

namespace mod_customcert;

use advanced_testcase;
use backup;
use backup_controller;
use context_module;
use mod_customcert\service\certificate_storage_service;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\tests\fixtures\stored_certificate_helpers;
use restore_controller;
use restore_dbops;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once(__DIR__ . '/fixtures/stored_certificate_helpers.php');

/**
 * Tests that stored certificates are backed up, restored and duplicated correctly.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_customcert_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_customcert_activity_structure_step::class)]
final class certificate_storage_backup_test extends advanced_testcase {
    use stored_certificate_helpers;

    /**
     * Back up a course, with or without user data, and extract the backup.
     *
     * @param stdClass $course
     * @param bool $users Whether to include user data.
     * @return string The backup id.
     */
    private function backup_course(stdClass $course, bool $users): string {
        global $CFG, $USER;

        $backupid = 'cc-storage-' . $course->id . '-' . (int)$users . '-' . random_int(1000, 9999);
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $backupid);
        $bc->destroy();

        return $backupid;
    }

    /**
     * Restore an extracted backup into a new course.
     *
     * @param string $backupid
     * @param string $shortname
     * @return int The new course id.
     */
    private function restore_backup(string $backupid, string $shortname): int {
        global $DB, $USER;

        $categoryid = (int)$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
        $newcourseid = restore_dbops::create_new_course($shortname, $shortname, $categoryid);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Create a course whose activity keeps copies, with a stored certificate for two users.
     *
     * @return array{0: stdClass, 1: stdClass, 2: array<int, array{0: stdClass, 1: int, 2: string}>}
     *     The course, the activity and, for each recipient, [user, issue id, stored PDF content].
     */
    private function create_course_with_stored_certificates(): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->create_certificate(true, $course);
        $service = pdf_generation_service::create();
        $template = $this->get_template($customcert);

        $recipients = [];
        foreach ([1, 2] as $i) {
            [$user, $issueid] = $this->issue_to_new_user($customcert);
            $content = $service->generate_pdf($template, false, (int)$user->id, true);
            $recipients[$i] = [$user, $issueid, $content];
        }

        return [$course, $customcert, $recipients];
    }

    /**
     * With user data, stored certificates are restored into the new activity's context, against the new issue ids
     * and owned by their recipients.
     */
    public function test_restore_with_user_data_restores_stored_certificates(): void {
        global $DB;

        $this->resetAfterTest();

        [$course, , $recipients] = $this->create_course_with_stored_certificates();
        $backupid = $this->backup_course($course, true);

        $newcourseid = $this->restore_backup($backupid, 'cc-storage-restore');

        $newcustomcert = $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertEquals(1, $newcustomcert->keeplocalcopy);
        $newcm = get_coursemodule_from_instance('customcert', $newcustomcert->id, $newcourseid, false, MUST_EXIST);
        $newcontext = context_module::instance($newcm->id);

        foreach ($recipients as [$user, $oldissueid, $content]) {
            $newissue = $DB->get_record(
                'customcert_issues',
                ['customcertid' => $newcustomcert->id, 'userid' => $user->id],
                '*',
                MUST_EXIST
            );
            $this->assertNotEquals($oldissueid, $newissue->id);

            $file = $this->get_stored_file((int)$newissue->id);
            $this->assertNotNull($file, 'The restored issue has its stored certificate.');
            $this->assertEquals($newcontext->id, $file->get_contextid());
            $this->assertSame($content, $file->get_content());
            $this->assertEquals($user->id, $file->get_userid());

            // The original is untouched, and still the right one for the old issue.
            $this->assertSame($content, $this->get_stored_file($oldissueid)->get_content());
        }
        $this->assertSame(4, $this->count_stored_files());
    }

    /**
     * The restored stored certificate is served without being rendered again.
     */
    public function test_restored_certificate_is_served_from_storage(): void {
        global $DB;

        $this->resetAfterTest();

        [$course, , $recipients] = $this->create_course_with_stored_certificates();
        [$user, , $content] = $recipients[1];
        $backupid = $this->backup_course($course, true);
        $newcourseid = $this->restore_backup($backupid, 'cc-storage-serve');
        $newcustomcert = $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
        $DB->delete_records('customcert_pages', ['templateid' => $newcustomcert->templateid]);

        $this->assertSame($content, pdf_generation_service::create()->generate_pdf(
            $this->get_template($newcustomcert),
            false,
            (int)$user->id,
            true
        ));
    }

    /**
     * Without user data there are no issues and no stored certificates, but the setting is kept.
     */
    public function test_restore_without_user_data_has_no_stored_certificates(): void {
        global $DB;

        $this->resetAfterTest();

        [$course] = $this->create_course_with_stored_certificates();
        $backupid = $this->backup_course($course, false);

        $newcourseid = $this->restore_backup($backupid, 'cc-storage-nouserdata');

        $newcustomcert = $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertEquals(1, $newcustomcert->keeplocalcopy);
        $this->assertSame(0, $DB->count_records('customcert_issues', ['customcertid' => $newcustomcert->id]));
        $newcm = get_coursemodule_from_instance('customcert', $newcustomcert->id, $newcourseid, false, MUST_EXIST);
        $this->assertTrue(get_file_storage()->is_area_empty(
            context_module::instance($newcm->id)->id,
            'mod_customcert',
            'issues'
        ));
        $this->assertSame(2, $this->count_stored_files());
    }

    /**
     * A backup taken before the setting existed restores with it disabled, and without stored certificates.
     */
    public function test_restore_of_a_backup_without_the_setting(): void {
        global $CFG, $DB;

        $this->resetAfterTest();

        [$course] = $this->create_course_with_stored_certificates();
        $backupid = $this->backup_course($course, true);

        // Simulate the older backup: no setting, and no stored files.
        $backuppath = $CFG->tempdir . '/backup/' . $backupid;
        $activityxmls = glob($backuppath . '/activities/customcert_*/customcert.xml');
        $this->assertCount(1, $activityxmls);
        $stripped = preg_replace('#<keeplocalcopy>.*?</keeplocalcopy>#s', '', file_get_contents($activityxmls[0]), 1, $count);
        $this->assertEquals(1, $count);
        file_put_contents($activityxmls[0], $stripped);
        $filesxml = file_get_contents($backuppath . '/files.xml');
        $filesxml = preg_replace_callback(
            '#<file id="[^"]*">.*?</file>#s',
            static fn(array $match): string => str_contains($match[0], '<filearea>issues</filearea>') ? '' : $match[0],
            $filesxml
        );
        $this->assertStringNotContainsString('<filearea>issues</filearea>', $filesxml);
        file_put_contents($backuppath . '/files.xml', $filesxml);

        $newcourseid = $this->restore_backup($backupid, 'cc-storage-legacy');

        $newcustomcert = $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertEquals(0, $newcustomcert->keeplocalcopy);
        $this->assertSame(2, $DB->count_records('customcert_issues', ['customcertid' => $newcustomcert->id]));
        $this->assertSame(2, $this->count_stored_files());
    }

    /**
     * Duplicating an activity copies the setting, but never the issued certificates.
     */
    public function test_duplicating_an_activity_does_not_copy_stored_certificates(): void {
        global $DB;

        $this->resetAfterTest();

        [$course, $customcert] = $this->create_course_with_stored_certificates();

        $newcm = \core_courseformat\formatactions::cm($course)->duplicate((int)$customcert->cmid);

        $newcustomcert = $DB->get_record('customcert', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertNotEquals($customcert->id, $newcustomcert->id);
        $this->assertEquals(1, $newcustomcert->keeplocalcopy);
        $this->assertSame(0, $DB->count_records('customcert_issues', ['customcertid' => $newcustomcert->id]));
        $this->assertTrue(get_file_storage()->is_area_empty(
            context_module::instance($newcm->id)->id,
            'mod_customcert',
            'issues'
        ));
        $this->assertSame(2, $this->count_stored_files());
    }

    /**
     * After a restore, users with duplicate issues are served the restored copy of the same issue as before.
     */
    public function test_restore_keeps_the_copy_served_for_duplicate_issues(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->create_certificate(true, $course);
        $storage = certificate_storage_service::create();
        $contextid = (int)$storage->get_context_id((int)$customcert->id);
        $service = pdf_generation_service::create();

        // One user has a copy of the second issue only, the other copies of both, stored in reverse order. The
        // first issue is processed last, so it is preferred, and its row may no longer come first in the table.
        $expected = [];
        foreach ([['second'], ['second', 'first']] as $i => $stored) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            $issues = [];
            foreach (['first', 'second'] as $name) {
                $issues[$name] = (object)[
                    'customcertid' => $customcert->id,
                    'userid' => $user->id,
                    'code' => $name . $i,
                    'emailed' => 0,
                    'studentemailed' => 0,
                    'timecreated' => time(),
                ];
                $issues[$name]->id = $DB->insert_record('customcert_issues', $issues[$name]);
            }
            foreach ($stored as $name) {
                $storage->store_pdf($contextid, $issues[$name], "%PDF $name $i");
            }
            $DB->set_field('customcert_issues', 'emailed', 1, ['id' => $issues['first']->id]);

            $expected[$user->id] = '%PDF ' . ($i === 0 ? 'second' : 'first') . " $i";
            $this->assertSame(
                $expected[$user->id],
                $service->generate_pdf($this->get_template($customcert), false, (int)$user->id, true)
            );
        }

        $newcourseid = $this->restore_backup($this->backup_course($course, true), 'cc-storage-duplicates');

        $newcustomcert = $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
        foreach ($expected as $userid => $content) {
            $this->assertSame(
                $content,
                $service->generate_pdf($this->get_template($newcustomcert), false, (int)$userid, true)
            );
        }
        $this->assertSame(6, $this->count_stored_files());
    }
}

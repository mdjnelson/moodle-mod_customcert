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
use context_course;
use core_courseformat\local\cmactions;
use mod_customcert\callback\instance_callbacks;
use mod_customcert\service\certificate_email_service;
use ReflectionClass;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/customcert/mod_form.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the capability, storage, duplication and backup of the email subject and message overrides (#1303).
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert_mod_form::class, 'definition')]
#[\PHPUnit\Framework\Attributes\CoversMethod(instance_callbacks::class, 'update_instance')]
final class email_customisation_form_test extends advanced_testcase {
    /** @var string[] The fields holding the overrides. */
    private const array FIELDS = ['emailstudentsubject', 'emailstudentmessage', 'emailnonstudentsubject', 'emailnonstudentmessage'];

    /**
     * Build the edit form of an activity.
     *
     * @param stdClass $course
     * @param stdClass $customcert
     * @return \MoodleQuickForm
     */
    private function get_form(stdClass $course, stdClass $customcert): \MoodleQuickForm {
        global $PAGE;

        $PAGE->set_url('/course/modedit.php', ['update' => $customcert->cmid]);
        $PAGE->set_course($course);
        $cm = get_coursemodule_from_id('customcert', $customcert->cmid, 0, false, MUST_EXIST);
        [, , , $data, $section] = get_moduleinfo_data($cm, $course);
        $form = new \mod_customcert_mod_form($data, (int)$section->section, $cm, $course);

        return (new ReflectionClass(\moodleform::class))->getProperty('_form')->getValue($form);
    }

    /**
     * Submit the edit form of an activity as the current user and save the result.
     *
     * @param stdClass $course
     * @param stdClass $customcert
     * @param array $submitted The submitted values, in addition to the current values of the activity.
     */
    private function submit_form(stdClass $course, stdClass $customcert, array $submitted): void {
        global $PAGE;

        $PAGE->set_url('/course/modedit.php', ['update' => $customcert->cmid]);
        $PAGE->set_course($course);
        $cm = get_coursemodule_from_id('customcert', $customcert->cmid, 0, false, MUST_EXIST);
        [, , , $data, $section] = get_moduleinfo_data($cm, $course);

        \mod_customcert_mod_form::mock_submit($submitted + (array)$data);
        $form = new \mod_customcert_mod_form($data, (int)$section->section, $cm, $course);
        $result = $form->get_data();
        $this->assertNotNull($result, 'The form was submitted.');
        instance_callbacks::update_instance($result, $form);
    }

    /**
     * Create a user with a role in the course, optionally without the capability.
     *
     * @param stdClass $course
     * @param bool $hascapability
     * @return stdClass
     */
    private function create_editor(stdClass $course, bool $hascapability): stdClass {
        $user = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        if (!$hascapability) {
            $roleid = (int)$this->get_editing_teacher_role();
            assign_capability(
                'mod/customcert:manageemailmessages',
                CAP_PROHIBIT,
                $roleid,
                context_course::instance($course->id)->id,
                true
            );
            accesslib_clear_all_caches_for_unit_testing();
        }

        return $user;
    }

    /**
     * Get the id of the editing teacher role.
     *
     * @return int
     */
    private function get_editing_teacher_role(): int {
        global $DB;

        return (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
    }

    /**
     * The new capability is granted to teachers and managers by default.
     */
    public function test_capability_defaults(): void {
        global $DB;

        $this->resetAfterTest();

        foreach (['editingteacher', 'manager'] as $shortname) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
            $this->assertEquals(
                CAP_ALLOW,
                $DB->get_field('role_capabilities', 'permission', [
                    'roleid' => $roleid,
                    'capability' => 'mod/customcert:manageemailmessages',
                    'contextid' => \context_system::instance()->id,
                ])
            );
        }
        foreach (['teacher', 'student'] as $shortname) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
            $this->assertFalse($DB->record_exists('role_capabilities', [
                'roleid' => $roleid,
                'capability' => 'mod/customcert:manageemailmessages',
            ]));
        }
    }

    /**
     * The fields are on the form only for users with the capability.
     *
     * @param bool $hascapability
     */
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_form_fields_require_capability(bool $hascapability): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $this->setUser($this->create_editor($course, $hascapability));
        $mform = $this->get_form($course, $customcert);

        foreach (self::FIELDS as $field) {
            $this->assertSame($hascapability, $mform->elementExists($field), $field);
        }
        if ($hascapability) {
            $this->assertSame('textarea', $mform->getElement('emailstudentmessage')->getType());
            $this->assertSame('text', $mform->getElement('emailnonstudentsubject')->getType());
        }
    }

    /**
     * The capability carries the spam risk, as it lets a user set text that is emailed to other people.
     */
    public function test_capability_risk(): void {
        global $CFG;

        $capabilities = [];
        require($CFG->dirroot . '/mod/customcert/db/access.php');

        $this->assertSame(RISK_SPAM, $capabilities['mod/customcert:manageemailmessages']['riskbitmask']);
    }

    /**
     * The section on the edit form and the site-wide settings render with their help text, which explains that
     * the emails deliver the certificate and are separate from the notification of the Notify students setting.
     */
    public function test_form_and_settings_render_with_help(): void {
        global $CFG;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $info = get_string('emailmessagesinfo', 'customcert');
        $this->assertStringContainsString('Notify students', $info);
        // The text must not repeat the labels of the settings that Behat expects to be hidden without their capabilities.
        foreach (['emailstudents', 'emailteachers', 'emailothers'] as $label) {
            $this->assertStringNotContainsString(get_string($label, 'customcert'), $info);
        }

        $this->setUser($this->create_editor($course, true));
        $html = $this->get_form($course, $customcert)->toHtml();
        $this->assertStringContainsString($info, $html);
        foreach (self::FIELDS as $field) {
            $this->assertTrue(get_string_manager()->string_exists($field . 'custom_help', 'customcert'), $field);
            $this->assertStringContainsString('name="' . $field . '"', $html);
            $this->assertStringContainsString(get_string($field . 'custom', 'customcert'), $html);
        }

        $this->setAdminUser();
        require_once($CFG->libdir . '/adminlib.php');
        $page = admin_get_root(true, true)->locate('modsettingcustomcert');
        $html = $page->output_html();
        $this->assertStringContainsString(format_text($info, FORMAT_MARKDOWN), $html);
        foreach (self::FIELDS as $field) {
            $this->assertStringContainsString('id="id_s_customcert_' . $field . '"', $html);
            $this->assertStringContainsString(get_string($field . 'custom_desc', 'customcert'), $html);
        }
    }

    /**
     * Updating an activity without the fields, as submitted by a user without the capability, keeps the stored
     * overrides, while a user with the capability can change and clear them.
     */
    public function test_update_keeps_overrides_when_fields_not_submitted(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudentsubject' => 'Student subject',
            'emailnonstudentmessage' => "Line one\nLine two",
        ]);

        $data = (object)['instance' => $customcert->id, 'name' => 'Renamed', 'emailstudents' => 1];
        instance_callbacks::update_instance($data, null);
        $record = $DB->get_record('customcert', ['id' => $customcert->id]);
        $this->assertSame('Renamed', $record->name);
        $this->assertSame('Student subject', $record->emailstudentsubject);
        $this->assertSame("Line one\nLine two", $record->emailnonstudentmessage);

        $data = (object)[
            'instance' => $customcert->id,
            'name' => 'Renamed',
            'emailstudentsubject' => '',
            'emailstudentmessage' => 'New message',
        ];
        instance_callbacks::update_instance($data, null);
        $record = $DB->get_record('customcert', ['id' => $customcert->id]);
        $this->assertSame('', $record->emailstudentsubject);
        $this->assertSame('New message', $record->emailstudentmessage);
        $this->assertSame("Line one\nLine two", $record->emailnonstudentmessage);
    }

    /**
     * Submitting the form without the capability does not replace or clear the saved overrides, even when
     * the request includes the fields, while with the capability it does.
     *
     * @param bool $hascapability
     */
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_submitted_form_requires_capability_to_change_overrides(bool $hascapability): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'emailstudentsubject' => 'Saved subject',
            'emailnonstudentmessage' => 'Saved message',
        ]);
        $this->setUser($this->create_editor($course, $hascapability));

        $this->submit_form($course, $customcert, [
            'name' => 'Renamed',
            'availabilityconditionsjson' => '{"op":"&","c":[],"showc":[]}',
            'emailstudentsubject' => 'Replaced subject',
            'emailstudentmessage' => 'Added message',
            'emailnonstudentmessage' => '',
        ]);

        $record = $DB->get_record('customcert', ['id' => $customcert->id], '*', MUST_EXIST);
        $this->assertSame('Renamed', $record->name);
        if ($hascapability) {
            $this->assertSame('Replaced subject', $record->emailstudentsubject);
            $this->assertSame('Added message', $record->emailstudentmessage);
            $this->assertSame('', $record->emailnonstudentmessage);
        } else {
            $this->assertSame('Saved subject', $record->emailstudentsubject);
            $this->assertEmpty($record->emailstudentmessage);
            $this->assertSame('Saved message', $record->emailnonstudentmessage);
        }
    }

    /**
     * Issue a certificate to a new student of a course whose activity emails students.
     *
     * @param stdClass $course
     * @param stdClass $customcert
     * @return stdClass The student.
     */
    private function issue_to_student(stdClass $course, stdClass $customcert): stdClass {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $DB->insert_record('customcert_elements', (object)[
            'pageid' => $DB->get_field('customcert_pages', 'id', ['templateid' => $customcert->templateid], IGNORE_MULTIPLE),
            'name' => 'E',
        ]);
        $this->getDataGenerator()->get_plugin_generator('mod_customcert')->create_issue([
            'cmid' => $customcert->cmid,
            'userid' => $student->id,
        ]);

        return $student;
    }

    /**
     * Send the certificate to the student and check the subject and both parts of the email keep text as
     * entered, with markup escaped in the HTML part.
     *
     * @param stdClass $customcert
     * @param stdClass $student
     */
    private function assert_literal_text_is_delivered(stdClass $customcert, stdClass $student): void {
        global $DB;

        $issueid = (int)$DB->get_field('customcert_issues', 'id', ['userid' => $student->id, 'customcertid' => $customcert->id]);
        $sink = $this->redirectEmails();
        certificate_email_service::create()->send_issue((int)$customcert->id, $issueid);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);

        $body = quoted_printable_decode($messages[0]->body);
        [$text, $html] = explode('Content-Type: text/html', $body, 2);
        $html = explode('Content-Type: application/pdf', $html, 2)[0];

        $this->assertSame('Use code <ABC> & more', $messages[0]->subject);
        $this->assertStringContainsString('Code <ABC> <script>alert(1)</script> & done', $text);
        $this->assertStringContainsString('Code &lt;ABC&gt; &lt;script&gt;alert(1)&lt;/script&gt; &amp; done', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<ABC>', $html);
    }

    /**
     * Text with angle brackets entered in the activity form is saved as entered and delivered literally.
     */
    public function test_literal_text_from_activity_form_is_saved_and_delivered(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);
        $student = $this->issue_to_student($course, $customcert);
        $this->setUser($this->create_editor($course, true));

        $this->submit_form($course, $customcert, [
            'name' => $customcert->name,
            'availabilityconditionsjson' => '{"op":"&","c":[],"showc":[]}',
            'emailstudentsubject' => 'Use code <ABC> & more',
            'emailstudentmessage' => 'Code <ABC> <script>alert(1)</script> & done',
        ]);

        $record = $DB->get_record('customcert', ['id' => $customcert->id], '*', MUST_EXIST);
        $this->assertSame('Use code <ABC> & more', $record->emailstudentsubject);
        $this->assertSame('Code <ABC> <script>alert(1)</script> & done', $record->emailstudentmessage);
        $this->assert_literal_text_is_delivered($customcert, $student);
    }

    /**
     * Text with angle brackets entered in the site-wide settings is saved as entered and delivered literally.
     */
    public function test_literal_text_from_site_settings_is_saved_and_delivered(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/adminlib.php');
        $page = admin_get_root(true, true)->locate('modsettingcustomcert');
        $this->assertSame('', $page->settings->customcertemailstudentsubject->write_setting('Use code <ABC> & more'));
        $this->assertSame(
            '',
            $page->settings->customcertemailstudentmessage->write_setting('Code <ABC> <script>alert(1)</script> & done')
        );
        $this->assertSame('Use code <ABC> & more', get_config('customcert', 'emailstudentsubject'));
        $this->assertSame('Code <ABC> <script>alert(1)</script> & done', get_config('customcert', 'emailstudentmessage'));

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1]);
        $student = $this->issue_to_student($course, $customcert);

        $this->assert_literal_text_is_delivered($customcert, $student);
    }

    /**
     * The overrides are only stored by the create and update callbacks, which the API and other callers reach
     * without the form, for a user with the capability or with no user, such as the command line.
     *
     * @param string $who Who creates and updates the activity: 'permitted', 'denied' or 'nobody'.
     * @param bool $stored Whether the overrides are stored.
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['permitted', true])]
    #[\PHPUnit\Framework\Attributes\TestWith(['denied', false])]
    #[\PHPUnit\Framework\Attributes\TestWith(['nobody', true])]
    public function test_api_create_and_update_require_capability_to_store_overrides(string $who, bool $stored): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        if ($who !== 'nobody') {
            $this->setUser($this->create_editor($course, $who === 'permitted'));
        }

        // A new activity.
        $created = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id] + array_combine(
            self::FIELDS,
            array_map(fn($field) => "Created $field", self::FIELDS)
        ));
        $record = $DB->get_record('customcert', ['id' => $created->id], '*', MUST_EXIST);
        foreach (self::FIELDS as $field) {
            if ($stored) {
                $this->assertSame("Created $field", $record->{$field}, $field);
            } else {
                $this->assertNull($record->{$field}, $field);
            }
        }

        // An update, where a value that is not allowed is not replaced or cleared.
        $DB->set_field('customcert', 'emailstudentsubject', 'Existing subject', ['id' => $created->id]);
        instance_callbacks::update_instance((object)[
            'instance' => $created->id,
            'coursemodule' => $created->cmid,
            'course' => $course->id,
            'name' => 'Updated',
            'emailstudentsubject' => 'Updated subject',
            'emailstudentmessage' => '',
        ], null);
        $record = $DB->get_record('customcert', ['id' => $created->id], '*', MUST_EXIST);
        $this->assertSame('Updated', $record->name);
        if ($stored) {
            $this->assertSame('Updated subject', $record->emailstudentsubject);
            $this->assertSame('', $record->emailstudentmessage);
        } else {
            $this->assertSame('Existing subject', $record->emailstudentsubject);
            $this->assertNull($record->emailstudentmessage);
        }
    }

    /**
     * Without the capability, a new activity has no overrides, and so uses the site-wide values.
     */
    public function test_new_activity_has_no_overrides_by_default(): void {
        global $DB;

        $this->resetAfterTest();
        foreach (self::FIELDS as $field) {
            set_config($field, 'Site ' . $field, 'customcert');
        }
        $customcert = $this->getDataGenerator()->create_module(
            'customcert',
            ['course' => $this->getDataGenerator()->create_course()->id]
        );

        $record = $DB->get_record('customcert', ['id' => $customcert->id]);
        foreach (self::FIELDS as $field) {
            $this->assertEmpty($record->{$field}, $field);
        }
    }

    /**
     * Duplicating an activity copies the overrides.
     */
    public function test_duplicate_copies_overrides(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $options = array_combine(self::FIELDS, array_map(fn($field) => "Value of $field {USER_FULL_NAME}", self::FIELDS));
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id] + $options);

        $newcm = (new cmactions($course))->duplicate((int)$customcert->cmid);

        $copy = $DB->get_record('customcert', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertNotEquals($customcert->id, $copy->id);
        foreach ($options as $field => $value) {
            $this->assertSame($value, $copy->{$field}, $field);
        }
    }

    /**
     * Back up a course without user data.
     *
     * @param stdClass $course
     * @return string The backup id.
     */
    private function backup_course(stdClass $course): string {
        global $CFG, $USER;

        $backupid = 'cc-email-' . $course->id . '-' . random_int(1000, 9999);
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $backupid);
        $bc->destroy();

        return $backupid;
    }

    /**
     * Restore a backup into a new course as the current user.
     *
     * @param string $backupid
     * @param string $shortname
     * @return stdClass The restored activity.
     */
    private function restore_course(string $backupid, string $shortname): stdClass {
        global $DB, $USER;

        $categoryid = (int)$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
        $newcourseid = \restore_dbops::create_new_course($shortname, $shortname, $categoryid);
        $rc = new \restore_controller(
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

        return $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
    }

    /**
     * Backing up and restoring a course as an administrator keeps the overrides.
     */
    public function test_backup_and_restore_keep_overrides(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $options = array_combine(self::FIELDS, array_map(fn($field) => "Value of $field", self::FIELDS));
        $this->getDataGenerator()->create_module('customcert', ['course' => $course->id] + $options);

        $restored = $this->restore_course($this->backup_course($course), 'cc-email-restore');

        foreach ($options as $field => $value) {
            $this->assertSame($value, $restored->{$field}, $field);
        }
    }

    /**
     * Local links in the overrides are encoded by the backup, and are decoded to usable links by a restore into
     * a new course and by duplicating the activity.
     */
    public function test_local_links_in_overrides_round_trip(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = "See {$CFG->wwwroot}/mod/customcert/view.php?id={$customcert->cmid} and "
            . "{$CFG->wwwroot}/course/view.php?id={$course->id} for {USER_FULL_NAME}";
        $DB->update_record('customcert', (object)(['id' => $customcert->id] + array_fill_keys(self::FIELDS, $template)));

        $restored = $this->restore_course($this->backup_course($course), 'cc-email-links');
        $newcm = get_coursemodule_from_instance('customcert', $restored->id, $restored->course, false, MUST_EXIST);
        foreach (self::FIELDS as $field) {
            $this->assertSame(
                "See {$CFG->wwwroot}/mod/customcert/view.php?id={$newcm->id} and "
                . "{$CFG->wwwroot}/course/view.php?id={$restored->course} for {USER_FULL_NAME}",
                $restored->{$field},
                $field
            );
        }

        $duplicate = (new cmactions($course))->duplicate((int)$customcert->cmid);
        $copy = $DB->get_record('customcert', ['id' => $duplicate->instance], '*', MUST_EXIST);
        foreach (self::FIELDS as $field) {
            $this->assertStringNotContainsString('$@', $copy->{$field}, $field);
            $this->assertStringContainsString("{$CFG->wwwroot}/course/view.php?id={$course->id} for", $copy->{$field}, $field);
            $this->assertStringContainsString("{$CFG->wwwroot}/mod/customcert/view.php?id=", $copy->{$field}, $field);
        }
    }

    /**
     * Become a user who may restore courses, optionally without the capability to manage the email messages.
     *
     * @param bool $hascapability
     */
    private function become_restorer(bool $hascapability): void {
        global $DB;

        // The user restores into the category as a manager, who may restore courses.
        $user = $this->getDataGenerator()->create_user();
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        $categoryid = (int)$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
        role_assign($roleid, $user->id, \context_coursecat::instance($categoryid)->id);
        if (!$hascapability) {
            assign_capability(
                'mod/customcert:manageemailmessages',
                CAP_PROHIBIT,
                $roleid,
                \context_system::instance()->id,
                true
            );
        }
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($user);
    }

    /**
     * Whether the restore logged the warning that the overrides were not restored.
     *
     * @return bool
     */
    private function restore_warned_about_dropped_overrides(): bool {
        global $DB;

        $warnings = $DB->get_records('backup_logs', ['loglevel' => backup::LOG_WARNING]);

        return in_array(get_string('restoreemailmessagesdropped', 'customcert'), array_column($warnings, 'message'));
    }

    /**
     * A restore only keeps the overrides when the restoring user has the capability in the destination course,
     * and warns when overrides in the backup are not restored.
     *
     * @param bool $hascapability
     */
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_restore_requires_capability_to_keep_overrides(bool $hascapability): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $options = array_combine(self::FIELDS, array_map(fn($field) => "Value of $field", self::FIELDS));
        $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudents' => 1] + $options);
        $backupid = $this->backup_course($course);

        $this->become_restorer($hascapability);

        $restored = $this->restore_course($backupid, 'cc-email-restore-user');

        $this->assertEquals(1, $restored->emailstudents);
        foreach ($options as $field => $value) {
            if ($hascapability) {
                $this->assertSame($value, $restored->{$field}, $field);
            } else {
                $this->assertEmpty($restored->{$field}, $field);
            }
        }
        $this->assertSame(!$hascapability, $this->restore_warned_about_dropped_overrides());

        // The original is not changed.
        $this->assertSame(
            'Value of emailstudentsubject',
            $DB->get_field('customcert', 'emailstudentsubject', ['course' => $course->id])
        );
    }

    /**
     * A restore without the capability does not warn when the backup has no overrides.
     */
    public function test_restore_without_capability_does_not_warn_without_overrides(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'emailstudentsubject' => '  ']);
        $backupid = $this->backup_course($course);

        $this->become_restorer(false);
        $restored = $this->restore_course($backupid, 'cc-email-restore-none');

        $this->assertEmpty($restored->emailstudentsubject);
        $this->assertFalse($this->restore_warned_about_dropped_overrides());
    }
}

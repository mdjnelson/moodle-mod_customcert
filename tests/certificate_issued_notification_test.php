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
use context_module;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\certificate_issuer_service;
use mod_customcert\service\issue_repository;

/**
 * Tests for the "certificate issued" notification.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \mod_customcert\service\certificate_issue_service
 */
final class certificate_issued_notification_test extends advanced_testcase {
    /**
     * Create a course, certificate and student.
     *
     * @param array $certsettings
     * @return array [course, customcert, user]
     */
    private function setup_certificate(array $certsettings = []): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Course One']);
        $customcert = $this->getDataGenerator()->create_module(
            'customcert',
            ['course' => $course->id, 'name' => 'My cert'] + $certsettings
        );
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        return [$course, $customcert, $user];
    }

    /**
     * Enabled: the student gets a notification with the expected content and link.
     * @covers ::issue_certificate
     */
    public function test_notification_sent_when_enabled(): void {
        [$course, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1]);

        $sink = $this->redirectMessages();
        certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(1, $messages);
        $this->assertEquals($user->id, $messages[0]->useridto);
        $this->assertSame('certificateissued', $messages[0]->eventtype);
        $this->assertSame('mod_customcert', $messages[0]->component);
        $this->assertStringContainsString('My cert', $messages[0]->subject);
        $this->assertStringContainsString('Course One', $messages[0]->fullmessage);
        $this->assertStringContainsString('/mod/customcert/view.php?id=' . $customcert->cmid, $messages[0]->contexturl);
    }

    /**
     * Disabled (the default): no notification is sent.
     * @covers ::issue_certificate
     */
    public function test_no_notification_when_disabled(): void {
        [, $customcert, $user] = $this->setup_certificate();

        $sink = $this->redirectMessages();
        certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * The notification is independent of the email settings and does not mark the issue as emailed.
     * @covers ::issue_certificate
     */
    public function test_notification_independent_of_email_settings(): void {
        global $DB;

        [, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1, 'emailstudents' => 0]);

        $sink = $this->redirectMessages();
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertCount(1, $sink->get_messages());
        $sink->close();

        $issue = $DB->get_record('customcert_issues', ['id' => $issueid], '*', MUST_EXIST);
        $this->assertEquals(0, $issue->emailed);
        $this->assertEquals(0, $issue->studentemailed);
    }

    /**
     * A second issue for the same user (e.g. concurrent creation) does not re-notify.
     * @covers ::issue_certificate
     */
    public function test_no_duplicate_notification(): void {
        [, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1]);
        $service = certificate_issue_service::create();

        $sink = $this->redirectMessages();
        $service->issue_certificate((int)$customcert->id, (int)$user->id);
        $service->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
    }

    /**
     * Other issuance paths (repository, used by the scheduled task) notify too, and viewing existing issues does not.
     * @covers ::issue_certificate
     */
    public function test_repository_path_notifies_once(): void {
        [, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1]);

        $sink = $this->redirectMessages();
        $repo = new issue_repository();
        $repo->create((int)$customcert->id, (int)$user->id);
        $this->assertCount(1, $sink->get_messages());
        $repo->find_by_user_certificate((int)$customcert->id, (int)$user->id);
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
    }

    /**
     * A failure while notifying never prevents the issue from being created.
     * @covers ::issue_certificate
     */
    public function test_notification_failure_does_not_prevent_issuance(): void {
        global $DB;

        [, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1]);
        // Remove the course so building the notification throws.
        $DB->set_field('customcert', 'course', 999999, ['id' => $customcert->id]);

        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
        $this->assertDebuggingCalled();
    }

    /**
     * Suspended users are not notified, but still receive the issue.
     * @covers ::issue_certificate
     */
    public function test_suspended_user_not_notified(): void {
        global $DB;

        [, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1]);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);

        $sink = $this->redirectMessages();
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
    }

    /**
     * Install fake language packs whose notification subject is distinguishable.
     *
     * @param string ...$codes
     */
    private function install_fake_languages(string ...$codes): void {
        global $CFG;

        foreach ($codes as $code) {
            $dir = $CFG->dataroot . '/lang/' . $code;
            check_dir_exists($dir);
            file_put_contents(
                $dir . '/langconfig.php',
                "<?php\n\$string['thislanguage'] = '{$code}';\n\$string['parentlanguage'] = 'en';\n"
            );
            file_put_contents(
                $dir . '/customcert.php',
                "<?php\n\$string['certificateissuedsubject'] = '{$code}: {\$a->certificatename}';\n"
            );
        }
        // Installed languages are cached.
        get_string_manager()->reset_caches(true);
    }

    /**
     * Create an enrolled student with the given language preference.
     *
     * @param \stdClass $course
     * @param string $lang
     * @return \stdClass
     */
    private function create_student_with_lang(\stdClass $course, string $lang): \stdClass {
        global $DB;

        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $DB->set_field('user', 'lang', $lang, ['id' => $user->id]);
        $user->lang = $lang;
        return $user;
    }

    /**
     * The notification uses the recipient's language, and the previous forced language state is restored
     * after each issue, including when none was forced and when issuing to several users in one run.
     * @covers ::issue_certificate
     */
    public function test_notification_language_and_restoration(): void {
        global $SESSION;

        [$course, $customcert, $user1] = $this->setup_certificate(['notifystudents' => 1]);
        $this->install_fake_languages('xx', 'yy');
        $user1 = $this->create_student_with_lang($course, 'xx');
        $user2 = $this->create_student_with_lang($course, 'yy');
        $user3 = $this->create_student_with_lang($course, 'en');
        unset($SESSION->forcelang);

        $service = certificate_issue_service::create();
        $sink = $this->redirectMessages();
        foreach ([$user1, $user2, $user3] as $user) {
            $service->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->assertTrue(empty($SESSION->forcelang), 'No language should remain forced.');
        }
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(3, $messages);
        $this->assertStringStartsWith('xx: ', $messages[0]->subject);
        $this->assertStringStartsWith('yy: ', $messages[1]->subject);
        $this->assertStringStartsWith('Your certificate has been issued', $messages[2]->subject);

        // A pre-existing forced language is put back.
        force_current_language('yy');
        $user4 = $this->create_student_with_lang($course, 'xx');
        $sink = $this->redirectMessages();
        $service->issue_certificate((int)$customcert->id, (int)$user4->id);
        $sink->close();
        $this->assertSame('yy', $SESSION->forcelang);
    }

    /**
     * The activity's forced language takes precedence over the recipient's preference.
     * @covers ::issue_certificate
     */
    public function test_activity_language_overrides_user_language(): void {
        [$course, $customcert] = $this->setup_certificate(['notifystudents' => 1, 'language' => 'yy']);
        $this->install_fake_languages('xx', 'yy');
        $user = $this->create_student_with_lang($course, 'xx');

        $sink = $this->redirectMessages();
        certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertStringStartsWith('yy: ', $messages[0]->subject);
    }

    /**
     * Enabling notifications later does not notify students who already hold an issue.
     * @covers ::issue_if_needed
     */
    public function test_existing_issues_not_notified_when_enabled_later(): void {
        global $DB;

        [, $customcert, $user] = $this->setup_certificate();
        certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $DB->set_field('customcert', 'notifystudents', 1, ['id' => $customcert->id]);

        $sink = $this->redirectMessages();
        $issue = certificate_issuer_service::create()->issue_if_needed((int)$customcert->id, (int)$user->id);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertNotEmpty($issue->id);
    }

    /**
     * Scheduled automatic issuance with both email and notification enabled sends each exactly once.
     * @covers ::issue_certificate
     */
    public function test_automatic_issuance_sends_email_and_notification_once(): void {
        global $DB;

        [$course, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1, 'emailstudents' => 1]);
        set_config('certificateexecutionperiod', 0, 'customcert');
        set_config('certificatesperrun', 100, 'customcert');
        set_config('certificate_offset', 0, 'customcert');
        set_config('useadhoc', 0, 'customcert');
        $pageid = $DB->insert_record('customcert_pages', (object)[
            'templateid' => $customcert->templateid, 'width' => 210, 'height' => 297, 'leftmargin' => 0,
            'rightmargin' => 0, 'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $messagesink = $this->redirectMessages();
        $emailsink = $this->redirectEmails();
        for ($i = 0; $i < 2; $i++) {
            (new task\issue_certificates_task())->execute();
            set_config('certificate_offset', 0, 'customcert');
        }
        $emails = $emailsink->get_messages();
        $messages = array_filter(
            $messagesink->get_messages(),
            static fn($m) => $m->eventtype === 'certificateissued'
        );
        $emailsink->close();
        $messagesink->close();

        $this->assertCount(1, $messages);
        $this->assertCount(1, $emails);
        $issue = $DB->get_record('customcert_issues', ['customcertid' => $customcert->id], '*', MUST_EXIST);
        $this->assertEquals(1, $issue->emailed);
        $this->assertEquals(1, $issue->studentemailed);
    }

    /**
     * Scheduled automatic issuance with only the notification enabled issues the certificate, sends one
     * notification and no email, and does not notify again on a repeat run.
     * @covers ::issue_certificate
     */
    public function test_automatic_issuance_notifies_without_email(): void {
        global $DB;

        [, $customcert, $user] = $this->setup_certificate([
            'notifystudents' => 1,
            'emailstudents' => 0,
            // The scheduled task only selects certificates with an email recipient setting enabled; no
            // teachers are enrolled, so no email is sent.
            'emailteachers' => 1,
            'issueautomatically' => 1,
        ]);
        set_config('certificateexecutionperiod', 0, 'customcert');
        set_config('certificatesperrun', 100, 'customcert');
        set_config('certificate_offset', 0, 'customcert');
        set_config('useadhoc', 0, 'customcert');
        $pageid = $DB->insert_record('customcert_pages', (object)[
            'templateid' => $customcert->templateid, 'width' => 210, 'height' => 297, 'leftmargin' => 0,
            'rightmargin' => 0, 'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'E']);

        $messagesink = $this->redirectMessages();
        $emailsink = $this->redirectEmails();
        for ($i = 0; $i < 2; $i++) {
            (new task\issue_certificates_task())->execute();
            set_config('certificate_offset', 0, 'customcert');
        }
        $emails = $emailsink->get_messages();
        $messages = array_filter(
            $messagesink->get_messages(),
            static fn($m) => $m->eventtype === 'certificateissued'
        );
        $emailsink->close();
        $messagesink->close();

        $this->assertEquals(1, $DB->count_records('customcert_issues', ['customcertid' => $customcert->id]));
        $this->assertCount(1, $messages);
        $this->assertEquals($user->id, reset($messages)->useridto);
        $this->assertCount(0, $emails);
    }

    /**
     * A real message_send() failure (provider no longer registered) is logged and does not stop issuance.
     * @covers ::issue_certificate
     */
    public function test_message_send_failure_does_not_prevent_issuance(): void {
        global $DB;

        [, $customcert, $user] = $this->setup_certificate(['notifystudents' => 1]);
        $DB->delete_records('message_providers', ['component' => 'mod_customcert', 'name' => 'certificateissued']);

        $sink = $this->redirectMessages();
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();

        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
        // One from message_send() itself and one from the service.
        $this->assertDebuggingCalledCount(2);
    }

    /**
     * A missing recipient breaks notification only: the issue is still created and its event fired.
     * @covers ::issue_certificate
     */
    public function test_notification_failure_for_missing_user_still_issues(): void {
        global $DB;

        [, $customcert] = $this->setup_certificate(['notifystudents' => 1]);

        $sink = $this->redirectEvents();
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, 987654);
        $events = $sink->get_events();
        $sink->close();

        $this->assertTrue($DB->record_exists('customcert_issues', ['id' => $issueid]));
        $this->assertCount(1, $events);
        $this->assertDebuggingCalled();
    }

    /**
     * Setting defaults and capability: off by default, editing teachers may manage it, students may not.
     * @coversNothing
     */
    public function test_setting_default_and_capability(): void {
        global $DB;

        [$course, $customcert] = $this->setup_certificate();
        $this->assertEquals(0, $DB->get_field('customcert', 'notifystudents', ['id' => $customcert->id]));
        $this->assertFalse((bool)get_config('customcert', 'notifystudents'));

        $context = context_module::instance($customcert->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->assertTrue(has_capability('mod/customcert:managenotifystudents', $context, $teacher));
        $this->assertFalse(has_capability('mod/customcert:managenotifystudents', $context, $student));
    }

    /**
     * The message provider enables web notifications by default and leaves email off.
     * @coversNothing
     */
    public function test_message_provider_defaults(): void {
        $this->resetAfterTest();
        $providers = [];
        require(__DIR__ . '/../db/messages.php');
        $defaults = $messageproviders['certificateissued']['defaults'];
        $this->assertSame(MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED, $defaults['popup']);
        $this->assertSame(MESSAGE_PERMITTED, $defaults['email']);
    }
}

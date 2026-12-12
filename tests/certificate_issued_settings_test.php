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
use context_module;

/**
 * Tests for the "certificate issued" notification settings, capability and message provider defaults.
 *
 * These check configuration declared in the plugin rather than the behaviour of a class.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class certificate_issued_settings_test extends advanced_testcase {
    /**
     * Setting defaults and capability: off by default, editing teachers may manage it, students may not.
     */
    public function test_setting_default_and_capability(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Course One']);
        $customcert = $this->getDataGenerator()->create_module(
            'customcert',
            ['course' => $course->id, 'name' => 'My cert']
        );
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

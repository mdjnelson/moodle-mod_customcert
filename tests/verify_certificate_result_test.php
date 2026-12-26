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

namespace mod_customcert;

use advanced_testcase;
use mod_customcert\output\verify_certificate_result;

/**
 * Unit tests for the certificate verification result.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(verify_certificate_result::class)]
final class verify_certificate_result_test extends advanced_testcase {
    /**
     * Render the verification result for a certificate issue.
     *
     * @param array $extra Extra properties of the issue, such as its expiry.
     * @return string
     */
    private function render(array $extra): string {
        global $DB, $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $issue = (object)([
            'userid' => $user->id,
            'courseid' => $course->id,
            'coursefullname' => $course->fullname,
            'certificateid' => $customcert->id,
            'certificatename' => $customcert->name,
            'timecreated' => time(),
        ] + (array)$DB->get_record('user', ['id' => $user->id]) + $extra);

        $PAGE->set_url('/mod/customcert/verify_certificate.php');
        $renderer = $PAGE->get_renderer('mod_customcert');
        $result = new verify_certificate_result($issue);

        return $renderer->render_from_template('mod_customcert/verify_certificate_result', $result->export_for_template($renderer));
    }

    /**
     * The expiry date is shown with its label.
     */
    public function test_expiry_date_is_shown(): void {
        $this->resetAfterTest();

        $html = $this->render(['expiry' => '<span>1 January 2030</span>']);

        $this->assertStringContainsString('Expires on', $html);
        $this->assertStringContainsString('1 January 2030', $html);
        $this->assertStringNotContainsString('Expiry status', $html);
    }

    /**
     * Whether the certificate has expired is shown with its own label, so it is not read as a date.
     */
    public function test_expiry_status_is_shown(): void {
        $this->resetAfterTest();

        $html = $this->render(['expirystatus' => '<span>Valid</span>']);

        $this->assertStringContainsString('Expiry status', $html);
        $this->assertStringContainsString('Valid', $html);
        $this->assertStringNotContainsString('Expires on', $html);
    }

    /**
     * An unavailable expiry is shown with the status label, so it is not mistaken for a certificate that never expires.
     */
    public function test_unavailable_expiry_status_is_shown(): void {
        $this->resetAfterTest();

        $html = $this->render(['expirystatus' => '<span class="customcertelement-expiry unavailable">Unavailable</span>']);

        $this->assertStringContainsString('Expiry status', $html);
        $this->assertStringContainsString('Unavailable', $html);
        $this->assertStringNotContainsString('Expires on', $html);
    }

    /**
     * Nothing is shown about the expiry if there is none.
     */
    public function test_nothing_is_shown_without_an_expiry(): void {
        $this->resetAfterTest();

        $html = $this->render(['expiry' => '', 'expirystatus' => '']);

        $this->assertStringNotContainsString('Expires on', $html);
        $this->assertStringNotContainsString('Expiry status', $html);
    }
}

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
use moodle_page;

/**
 * Tests the handling of a code by the certificate verification page.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\verify_certificate_form::class)]
final class verify_certificate_page_test extends advanced_testcase {
    /**
     * Request the verification page, as the site-wide page that anyone can use.
     *
     * @param array $get The query parameters.
     * @param array|null $post The submitted form data, or null when the form was not submitted.
     * @return string The page.
     */
    private function request_page(array $get, ?array $post): string {
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE;

        $_GET = $get;
        $_POST = [];
        if ($post !== null) {
            verify_certificate_form::mock_submit($post);
        }
        $PAGE = new moodle_page();
        $OUTPUT = $PAGE->get_renderer('core');

        // The page includes the config file relative to the working directory, two levels below the Moodle root. A core
        // activity is used for that rather than this plugin, as a symlinked plugin directory is resolved to its real
        // location, where ../../config.php does not exist.
        $cwd = getcwd();
        chdir($CFG->dirroot . '/mod/page');
        ob_start();
        try {
            include(\core_component::get_component_directory('mod_customcert') . '/verify_certificate.php');
        } finally {
            $html = ob_get_clean();
            chdir($cwd);
        }

        return $html;
    }

    /**
     * Create an issued certificate that anyone can verify.
     *
     * @param string $code The code of the issued certificate.
     */
    private function create_issue(string $code = 'ABCD1234EF'): void {
        global $DB;

        $this->resetAfterTest();
        set_config('verifyallcertificates', 1, 'customcert');
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id, 'verifyany' => 1]);
        $DB->insert_record('customcert_issues', (object)[
            'customcertid' => $customcert->id,
            'userid' => $this->getDataGenerator()->create_user()->id,
            'code' => $code,
            'emailed' => 0,
            'timecreated' => time(),
        ]);
    }

    /**
     * A code in the URL is verified when the form was not submitted.
     */
    public function test_code_in_the_url_is_verified(): void {
        $this->create_issue();

        $html = $this->request_page(['code' => 'ABCD1234EF'], null);

        $this->assertStringContainsString('mod_customcert-verify-card', $html);
        $this->assertStringNotContainsString(get_string('verificationcodeerror', 'customcert'), $html);
    }

    /**
     * The form is not reported on, or looked up, before it is submitted.
     */
    public function test_nothing_is_reported_before_submitting(): void {
        $this->create_issue();

        $html = $this->request_page([], null);

        $this->assertStringContainsString('name="code"', $html);
        $this->assertStringNotContainsString(get_string('verificationcodeerror', 'customcert'), $html);
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
    }

    /**
     * Data provider for submissions without a usable code.
     *
     * @return array
     */
    public static function unusable_submission_provider(): array {
        return [
            'no code field' => [[]],
            'empty code' => [['code' => '']],
            'invalid code' => [['code' => '!!!']],
        ];
    }

    /**
     * A submission without a usable code is reported, and is not looked up with the code left in the action URL.
     *
     * @param array $post
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_submission_provider')]
    public function test_submission_does_not_fall_back_to_the_url_code(array $post): void {
        $this->create_issue();

        $html = $this->request_page(['code' => 'ABCD1234EF'], $post);

        $this->assertDebuggingNotCalled();
        $this->assertStringContainsString(get_string('verificationcodeerror', 'customcert'), $html);
        $this->assertStringNotContainsString(get_string('verified', 'customcert'), $html);
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
        $this->assertStringNotContainsString('mod_customcert-verify-card', $html);
    }

    /**
     * A submitted code is verified, whatever code is left in the action URL.
     */
    public function test_submitted_code_is_verified(): void {
        $this->create_issue();

        $html = $this->request_page(['code' => 'OTHERCODE'], ['code' => 'ABCD1234EF']);

        $this->assertStringContainsString('mod_customcert-verify-card', $html);
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
    }

    /**
     * A code of 0 is looked up, and verified when it is the code of an issued certificate, from a URL or a submission.
     */
    public function test_zero_code_is_verified(): void {
        $this->create_issue('0');

        foreach ([[['code' => '0'], null], [[], ['code' => '0']]] as [$get, $post]) {
            $html = $this->request_page($get, $post);

            $this->assertStringContainsString('mod_customcert-verify-card', $html);
            $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
            $this->assertStringNotContainsString(get_string('verificationcodeerror', 'customcert'), $html);
        }
    }

    /**
     * A code of 0 that is not found is not verified, rather than being treated as missing, whatever the way it is supplied.
     */
    public function test_zero_code_that_is_not_found_is_not_verified(): void {
        $this->create_issue();

        $requests = [
            'url' => [['code' => '0'], null],
            'submission' => [[], ['code' => '0']],
            'qr code' => [['code' => '0', 'qrcode' => 1], null],
        ];
        foreach ($requests as $name => [$get, $post]) {
            $html = $this->request_page($get, $post);

            $this->assertStringContainsString(get_string('notverified', 'customcert'), $html, $name);
            $this->assertStringContainsString(get_string('notverifieddesc', 'customcert'), $html, $name);
            $this->assertStringNotContainsString(get_string('verifynocode', 'customcert'), $html, $name);
            $this->assertStringNotContainsString(get_string('verificationcodeerror', 'customcert'), $html, $name);
        }
    }

    /**
     * A QR code with a code of 0 is verified when it is the code of an issued certificate.
     */
    public function test_zero_code_in_a_qr_code_is_verified(): void {
        $this->create_issue('0');

        $html = $this->request_page(['code' => '0', 'qrcode' => 1], null);

        $this->assertStringContainsString('mod_customcert-verify-card', $html);
        $this->assertStringNotContainsString(get_string('verifynocode', 'customcert'), $html);
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
    }
}

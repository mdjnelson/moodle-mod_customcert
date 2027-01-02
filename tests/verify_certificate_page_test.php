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
use stdClass;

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

    /**
     * A code of the longest length that can be stored, made by a generator, is verified from a URL, a submission and
     * a QR code.
     */
    public function test_longest_code_is_verified(): void {
        global $DB;

        $this->resetAfterTest();
        set_config('verifyallcertificates', 1, 'customcert');
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $this->getDataGenerator()->create_course()->id,
            'verifyany' => 1,
            'codegenerator' => 'prefixsuffix',
            'customcertcode_prefixsuffix_prefix' => 'START-1_',
            'customcertcode_prefixsuffix_suffix' => '_end-2_',
            'customcertcode_prefixsuffix_length' => '25',
        ]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);
        $issueid = \mod_customcert\service\certificate_issue_service::create()
            ->issue_certificate((int)$customcert->id, (int)$user->id);
        $code = $DB->get_field('customcert_issues', 'code', ['id' => $issueid], MUST_EXIST);
        $this->assertSame(40, strlen($code));

        $this->assert_qr_code_element_encodes_the_full_url($customcert, $user, $code);

        $requests = [
            'url' => [['code' => $code], null],
            'submission' => [[], ['code' => $code]],
            'qr code' => [['code' => $code, 'qrcode' => 1], null],
        ];
        foreach ($requests as $name => [$get, $post]) {
            $html = $this->request_page($get, $post);

            $this->assertStringContainsString('mod_customcert-verify-card', $html, $name);
            $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html, $name);
            $this->assertStringNotContainsString(get_string('verificationcodeerror', 'customcert'), $html, $name);
        }
    }

    /**
     * The QR code of a certificate encodes the whole verification URL, however long the code is.
     *
     * @param stdClass $customcert The activity.
     * @param stdClass $user The recipient of the issue that has the code.
     * @param string $code The code.
     */
    private function assert_qr_code_element_encodes_the_full_url(stdClass $customcert, stdClass $user, string $code): void {
        global $CFG, $DB;

        require_once($CFG->libdir . '/pdflib.php');
        require_once($CFG->libdir . '/tcpdf/tcpdf_barcodes_2d.php');

        $pageid = $DB->insert_record('customcert_pages', (object)[
            'templateid' => $customcert->templateid, 'width' => 297, 'height' => 210, 'leftmargin' => 0,
            'rightmargin' => 0, 'sequence' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid, 'element' => 'qrcode', 'name' => 'qrcode', 'data' => json_encode(['width' => 30, 'height' => 30]),
            'posx' => 10, 'posy' => 20, 'refpoint' => 0, 'alignment' => 'L', 'sequence' => 1,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $elements = (new \mod_customcert\service\element_repository(
            \mod_customcert\service\element_factory::build_with_defaults()
        ))->load_by_page_id($pageid);
        $this->assertCount(1, $elements);

        // Record the image that the element draws.
        $pdf = new class extends \pdf {
            /** @var string[] The content of the images drawn. */
            public array $drawnimages = [];

            // phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod
            /**
             * Record an image, then draw it.
             *
             * @param string $file
             * @param mixed ...$args
             * @return mixed
             */
            public function Image($file, ...$args) {
                $this->drawnimages[] = file_get_contents($file);
                return parent::Image($file, ...$args);
            }
            // phpcs:enable
        };
        $pdf->AddPage();
        $url = new \moodle_url('/mod/customcert/verify_certificate.php', ['code' => $code, 'qrcode' => 1]);
        $this->assertStringContainsString('code=' . $code . '&', $url->out(false));
        // TCPDF picks QR code masks at random, so seed it the same for both.
        mt_srand(1);
        try {
            reset($elements)->render($pdf, false, $user);
            mt_srand(1);
            $expected = (new \TCPDF2DBarcode($url->out(false), \customcertelement_qrcode\element::BARCODETYPE))
                ->getBarcodePngData(30, 30);
            $truncated = (new \TCPDF2DBarcode(substr($url->out(false), 0, -1), \customcertelement_qrcode\element::BARCODETYPE))
                ->getBarcodePngData(30, 30);
        } finally {
            mt_srand();
        }

        $this->assertNotEmpty($pdf->drawnimages);
        $this->assertSame($this->get_png_pixels($expected), $this->get_png_pixels($pdf->drawnimages[0]));
        $this->assertNotSame($this->get_png_pixels($truncated), $this->get_png_pixels($pdf->drawnimages[0]));
    }

    /**
     * Get the compressed image data of a PNG, so that images are compared by what they show.
     *
     * @param string $png
     * @return string
     */
    private function get_png_pixels(string $png): string {
        $data = '';
        for ($offset = 8; $offset < strlen($png); $offset += 12 + $length) {
            $length = unpack('N', substr($png, $offset, 4))[1];
            if (substr($png, $offset + 4, 4) === 'IDAT') {
                $data .= substr($png, $offset + 8, $length);
            }
        }
        $this->assertNotSame('', $data);

        return $data;
    }
}

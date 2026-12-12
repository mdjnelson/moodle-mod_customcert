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

/**
 * Tests for the my_certificates.php page script.
 *
 * The page is a script rather than a class, so there is no code to declare coverage for.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class my_certificates_page_test extends advanced_testcase {
    /**
     * Test my_certificates.php authorises the request after login and before looking up any certificate.
     */
    public function test_my_certificates_authorises_before_certificate_lookup(): void {
        $source = file_get_contents(__DIR__ . '/../my_certificates.php');

        $login = strpos($source, 'require_login(');
        $authorise = strpos($source, 'helper::require_view_user_certificates(');
        $lookup = strpos($source, "required_param('certificateid'");

        $this->assertNotFalse($login);
        $this->assertNotFalse($authorise);
        $this->assertNotFalse($lookup);
        $this->assertLessThan($authorise, $login);
        $this->assertLessThan($lookup, $authorise);
    }
}

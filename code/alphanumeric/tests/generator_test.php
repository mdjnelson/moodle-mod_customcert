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

/**
 * Unit tests for the upper/lower/digits random string code generator.
 *
 * @package    customcertcode_alphanumeric
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_alphanumeric;

use advanced_testcase;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_context;
use mod_customcert\code\generator_interface;
use mod_customcert\service\certificate_issue_service;

/**
 * Unit tests for the upper/lower/digits random string code generator.
 *
 * @package    customcertcode_alphanumeric
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(generator::class)]
final class generator_test extends advanced_testcase {
    /**
     * It is a generator without settings.
     */
    public function test_contract(): void {
        $generator = new generator();

        $this->assertInstanceOf(generator_interface::class, $generator);
        $this->assertNotInstanceOf(configurable_generator_interface::class, $generator);
    }

    /**
     * Codes are 10 characters from [A-Za-z0-9], as they always were, for an issue and for a preview.
     */
    public function test_codes_keep_the_legacy_format(): void {
        $generator = new generator();
        $codes = [];
        foreach ([false, true] as $preview) {
            for ($i = 0; $i < 20; $i++) {
                $code = $generator->generate(new generator_context(null, null, time(), $preview));
                $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $code);
                $this->assertTrue(certificate_issue_service::is_valid_code($code));
                $codes[$code] = true;
            }
        }
        $this->assertGreaterThan(1, count($codes));
    }
}

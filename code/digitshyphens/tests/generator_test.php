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
 * Unit tests for the digits with hyphens code generator.
 *
 * @package    customcertcode_digitshyphens
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_digitshyphens;

use advanced_testcase;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_context;
use mod_customcert\code\generator_interface;
use mod_customcert\service\certificate_issue_service;

/**
 * Unit tests for the digits with hyphens code generator.
 *
 * @package    customcertcode_digitshyphens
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
     * Codes are three groups of four digits separated by hyphens, as they always were, for an issue and a preview.
     */
    public function test_codes_keep_the_legacy_format(): void {
        $generator = new generator();
        $codes = [];
        foreach ([false, true] as $preview) {
            for ($i = 0; $i < 50; $i++) {
                $code = $generator->generate(new generator_context(null, null, time(), $preview));
                $this->assertMatchesRegularExpression('/^\d{4}-\d{4}-\d{4}$/', $code);
                $this->assertSame(14, strlen($code));
                $this->assertTrue(certificate_issue_service::is_valid_code($code));
                $codes[$code] = true;
            }
        }
        $this->assertGreaterThan(1, count($codes));
    }
}

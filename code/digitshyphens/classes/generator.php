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
 * Generator of random digit codes separated by hyphens.
 *
 * @package    customcertcode_digitshyphens
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_digitshyphens;

use mod_customcert\code\generator_context;
use mod_customcert\code\generator_interface;

/**
 * Generates codes of the format XXXX-XXXX-XXXX, where each X is a random digit, e.g. 0123-4567-8901.
 *
 * @package    customcertcode_digitshyphens
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generator implements generator_interface {
    #[\Override]
    public function generate(generator_context $context): string {
        return sprintf(
            '%04d-%04d-%04d',
            random_int(0, 9999),
            random_int(0, 9999),
            random_int(0, 9999)
        );
    }
}

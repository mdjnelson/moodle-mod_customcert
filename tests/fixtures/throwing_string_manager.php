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

namespace mod_customcert\tests\fixtures;

use core_string_manager_standard;

/**
 * String manager fixture that fails when the certificate email subjects are built.
 *
 * Used to make sending a certificate email fail after the recipient's language has been applied.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class throwing_string_manager extends core_string_manager_standard {
    /**
     * Throw a deliberate test exception for the certificate email subjects.
     *
     * @param string $identifier The key identifier for the localised string.
     * @param string $component The module where the key identifier is stored.
     * @param string|object|array|null $a Optional data to substitute into the string.
     * @param string|null $lang The language to get the string in, null for the current language.
     * @return string
     */
    #[\Override]
    public function get_string($identifier, $component = '', $a = null, $lang = null) {
        if ($component === 'customcert' && in_array($identifier, ['emailstudentsubject', 'emailnonstudentsubject'], true)) {
            throw new \RuntimeException('Send failed');
        }
        return parent::get_string($identifier, $component, $a, $lang);
    }
}

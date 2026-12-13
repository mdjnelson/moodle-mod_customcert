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

declare(strict_types=1);

namespace mod_customcert\export\datatypes;

use coding_exception;

/**
 * Handles integer-specific import functionality for certificate subplugin fields.
 *
 * @package    mod_customcert
 * @copyright  2026, onCampus GmbH
 * @author     Konrad Ebel <konrad.ebel@oncampus.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class int_field extends float_field {
    /**
     * Validates the value as a number within the configured bounds, then casts it to an integer.
     *
     * @param array $data Associative array with a 'value' key.
     * @return int The validated value cast to an integer.
     * @throws format_exception If the value is not numeric or is outside the configured bounds.
     */
    #[\Override]
    public function import(array $data): mixed {
        $validated = parent::import($data);
        return (int) $validated;
    }

    /**
     * Returns the minimum bound rounded up if set, otherwise the maximum bound rounded down if set.
     *
     * The rounded value is not checked against the other bound, so fractional bounds may produce a value outside them.
     *
     * @return float The rounded bound, as a whole number held in a float.
     * @throws coding_exception If neither bound is configured.
     */
    #[\Override]
    public function get_fallback(): mixed {
        if ($this->min !== null) {
            return ceil($this->min);
        } else if ($this->max !== null) {
            return floor($this->max);
        }

        throw new coding_exception('int_field requires at least one of $min or $max to be set');
    }
}

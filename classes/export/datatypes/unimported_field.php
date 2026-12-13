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

/**
 * Represents a field that cannot be imported in custom certificate exports.
 *
 * This field type is used for elements that are not exportable.
 *
 * @package    mod_customcert
 * @copyright  2026, onCampus GmbH
 * @author     Konrad Ebel <konrad.ebel@oncampus.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unimported_field implements field_interface {
    /**
     * Importing is not supported for this field.
     *
     * @param array $data Ignored.
     * @return mixed Never returns.
     * @throws format_exception Always thrown.
     */
    #[\Override]
    public function import(array $data): mixed {
        throw new format_exception('can not be imported');
    }

    /**
     * This field has no exportable data.
     *
     * @param mixed $value Ignored.
     * @return array Always an empty array.
     */
    #[\Override]
    public function export(mixed $value): array {
        return [];
    }

    /**
     * Returns an empty string, as the field cannot be imported.
     *
     * @return string An empty string.
     */
    #[\Override]
    public function get_fallback(): mixed {
        return "";
    }
}

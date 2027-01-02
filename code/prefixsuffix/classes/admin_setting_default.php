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
 * A site-wide default of the prefix and suffix code generator, which is validated with the others.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_prefixsuffix;

/**
 * A text setting that is only saved when the prefix, suffix and length are valid together, so that a default that the
 * generator would not use cannot be saved.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_default extends \admin_setting_configtext {
    #[\Override]
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }

        // The other settings are as submitted with this one, or as stored when this one is saved on its own.
        $values = [];
        foreach (['prefix', 'suffix', 'length'] as $setting) {
            $values[$setting] = $setting === $this->name
                ? (string)$data
                : optional_param('s_customcertcode_prefixsuffix_' . $setting, null, PARAM_RAW)
                    ?? get_config('customcertcode_prefixsuffix', $setting);
        }

        $errors = validation::validate_site_defaults($values);

        return $errors ? ($errors[$this->name] ?? reset($errors)) : true;
    }
}

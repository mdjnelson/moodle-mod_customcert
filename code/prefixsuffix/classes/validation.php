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
 * The rules for the prefix, suffix and length of the code generator.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_prefixsuffix;

use mod_customcert\service\certificate_issue_service;

/**
 * The rules for the prefix, suffix and length of the code generator.
 *
 * They are used by the generator, and by the settings page, which must not need to load the generator.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class validation {
    /** The fewest random characters, so that codes are hard to guess and rarely collide. */
    public const int MIN_LENGTH = 6;

    /** The length of the random part when nothing else is set. */
    public const int DEFAULT_LENGTH = 10;

    /**
     * Validates the site-wide defaults together, as they are saved on the settings page.
     *
     * A value that is empty or false, as get_config() returns for a setting that is not saved yet, is not set, and the
     * default of the plugin is used for it, as when they are read. A blank length is saved as blank for that reason.
     *
     * @param array $values Setting name => value, each as submitted or stored.
     * @return array Setting name => error message, empty when valid.
     */
    public static function validate_site_defaults(array $values): array {
        $config = ['prefix' => '', 'suffix' => '', 'length' => self::DEFAULT_LENGTH];
        foreach ($config as $name => $default) {
            if (isset($values[$name]) && $values[$name] !== false && $values[$name] !== '') {
                $config[$name] = $values[$name];
            }
        }

        return self::validate_config($config);
    }

    /**
     * Validates settings.
     *
     * @param array $config Setting name => value, with every setting present.
     * @return array Setting name => error message, empty when valid.
     */
    public static function validate_config(array $config): array {
        $errors = [];
        $max = certificate_issue_service::CODE_MAX_LENGTH;

        foreach (['prefix', 'suffix'] as $name) {
            $value = $config[$name] ?? '';
            if (!is_string($value) || clean_param($value, PARAM_ALPHANUMEXT) !== $value) {
                $errors[$name] = get_string('errorinvalidcharacters', 'customcertcode_prefixsuffix');
            }
        }

        $length = $config['length'] ?? null;
        if (is_int($length) || (is_string($length) && preg_match('/^\d{1,3}$/', $length))) {
            $length = (int)$length;
            if ($length < self::MIN_LENGTH) {
                $errors['length'] = get_string('errorlengthtooshort', 'customcertcode_prefixsuffix', self::MIN_LENGTH);
            } else if (!$errors) {
                $total = strlen($config['prefix'] ?? '') + $length + strlen($config['suffix'] ?? '');
                if ($total > $max) {
                    $errors['length'] = get_string('errorcodetoolong', 'customcertcode_prefixsuffix', $max);
                }
            }
        } else {
            $errors['length'] = get_string('errorlengthinvalid', 'customcertcode_prefixsuffix');
        }

        return $errors;
    }
}

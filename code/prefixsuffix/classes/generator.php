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
 * Generator of random codes with a configurable prefix, suffix and length.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_prefixsuffix;

use MoodleQuickForm;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_context;

/**
 * Generates codes of the format PREFIX + random characters from [A-Za-z0-9] + SUFFIX, e.g. CERT-6aOdbLEuoC-2026.
 *
 * The prefix and suffix are set for each activity, and start with the site-wide values of this plugin's settings. Each may
 * use the characters A-Z, a-z, 0-9, underscore and hyphen, and the whole code is at most as long as a stored code.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generator implements configurable_generator_interface {
    #[\Override]
    public function generate(generator_context $context): string {
        $config = $context->config + $this->get_default_config();

        return $config['prefix'] . random_string((int)$config['length']) . $config['suffix'];
    }

    #[\Override]
    public function get_default_config(): array {
        $defaults = ['prefix' => '', 'suffix' => '', 'length' => validation::DEFAULT_LENGTH];
        $config = $defaults;
        foreach ($defaults as $name => $unused) {
            $value = get_config('customcertcode_prefixsuffix', $name);
            if ($value !== false && $value !== '') {
                $config[$name] = $value;
            }
        }

        // The settings page does not save invalid values, but they can be set in other ways, for example with the
        // command line. Such values are not used, and the defaults of the plugin are used instead of all of them.
        return $this->validate_config($config) ? $defaults : $this->normalise_config($config);
    }

    #[\Override]
    public function add_config_fields(MoodleQuickForm $mform, string $prefix): void {
        $mform->addElement('text', $prefix . 'prefix', get_string('prefix', 'customcertcode_prefixsuffix'), ['size' => 20]);
        $mform->setType($prefix . 'prefix', PARAM_RAW_TRIMMED);
        $mform->addHelpButton($prefix . 'prefix', 'prefix', 'customcertcode_prefixsuffix');

        $mform->addElement('text', $prefix . 'suffix', get_string('suffix', 'customcertcode_prefixsuffix'), ['size' => 20]);
        $mform->setType($prefix . 'suffix', PARAM_RAW_TRIMMED);
        $mform->addHelpButton($prefix . 'suffix', 'suffix', 'customcertcode_prefixsuffix');

        $mform->addElement('text', $prefix . 'length', get_string('length', 'customcertcode_prefixsuffix'), ['size' => 4]);
        $mform->setType($prefix . 'length', PARAM_RAW_TRIMMED);
        $mform->addHelpButton($prefix . 'length', 'length', 'customcertcode_prefixsuffix');
    }

    #[\Override]
    public function validate_config(array $config): array {
        return validation::validate_config($config);
    }

    #[\Override]
    public function normalise_config(array $config): array {
        return [
            'prefix' => (string)($config['prefix'] ?? ''),
            'suffix' => (string)($config['suffix'] ?? ''),
            'length' => (int)($config['length'] ?? validation::DEFAULT_LENGTH),
        ];
    }
}

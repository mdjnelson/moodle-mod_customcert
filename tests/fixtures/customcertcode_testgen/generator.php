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
 * A stateful code generator used as a third-party generator in tests.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_testgen;

use Closure;
use MoodleQuickForm;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_context;

/**
 * Generates sequential codes such as SEQ-1. The counter only advances when the code is not a preview. Tests can
 * replace the output with a callback, and inspect the contexts it was called with.
 */
final class generator implements configurable_generator_interface {
    /** @var Closure|null Returns the candidate instead of the sequential code. */
    public static ?Closure $callback = null;

    /** @var generator_context[] The contexts generate() was called with. */
    public static array $contexts = [];

    /** @var bool Whether validate_config() and normalise_config() fail. */
    public static bool $failconfig = false;

    /** @var bool Whether normalise_config() fails, after validate_config() passed. */
    public static bool $failnormalise = false;

    /** @var array Settings added to the default settings. */
    public static array $extrasettings = [];

    /** @var bool Whether add_config_fields() fails. */
    public static bool $failform = false;

    /** @var int The last number used. */
    public static int $counter = 0;

    /**
     * Forget everything a test did.
     */
    public static function reset(): void {
        self::$callback = null;
        self::$contexts = [];
        self::$counter = 0;
        self::$failform = false;
        self::$failconfig = false;
        self::$failnormalise = false;
        self::$extrasettings = [];
    }

    #[\Override]
    public function generate(generator_context $context): string {
        self::$contexts[] = $context;
        if (self::$callback) {
            return (self::$callback)($context);
        }

        $number = $context->preview ? self::$counter + 1 : ++self::$counter;

        return $context->config['prefix'] . '-' . $number;
    }

    #[\Override]
    public function get_default_config(): array {
        return ['prefix' => 'SEQ'] + self::$extrasettings;
    }

    #[\Override]
    public function add_config_fields(MoodleQuickForm $mform, string $prefix): void {
        if (self::$failform) {
            throw new \coding_exception('Form failed');
        }
        $mform->addElement('text', $prefix . 'prefix', 'Prefix');
        $mform->setType($prefix . 'prefix', PARAM_RAW_TRIMMED);
    }

    #[\Override]
    public function validate_config(array $config): array {
        if (self::$failconfig) {
            throw new \coding_exception('Validation failed');
        }
        return clean_param((string)($config['prefix'] ?? ''), PARAM_ALPHANUMEXT) === ($config['prefix'] ?? '')
            ? [] : ['prefix' => 'Invalid prefix'];
    }

    #[\Override]
    public function normalise_config(array $config): array {
        if (self::$failnormalise) {
            throw new \coding_exception('Normalising failed');
        }
        return ['prefix' => (string)($config['prefix'] ?? 'SEQ')];
    }
}

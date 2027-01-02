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
 * Unit tests for the prefix, random characters and suffix code generator.
 *
 * @package    customcertcode_prefixsuffix
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertcode_prefixsuffix;

use advanced_testcase;
use MoodleQuickForm;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_context;
use mod_customcert\service\certificate_issue_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/adminlib.php');

/**
 * Unit tests for the prefix, random characters and suffix code generator.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(generator::class)]
final class generator_test extends advanced_testcase {
    /**
     * Without site settings the codes are 10 random characters and no prefix or suffix.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        $generator = new generator();

        $this->assertInstanceOf(configurable_generator_interface::class, $generator);
        $this->assertSame(['prefix' => '', 'suffix' => '', 'length' => 10], $generator->get_default_config());
    }

    /**
     * The site settings are the defaults, unless they are not valid.
     */
    public function test_site_settings_are_the_defaults(): void {
        $this->resetAfterTest();
        $generator = new generator();

        set_config('prefix', 'CERT-', 'customcertcode_prefixsuffix');
        set_config('suffix', '-X', 'customcertcode_prefixsuffix');
        set_config('length', '12', 'customcertcode_prefixsuffix');
        $this->assertSame(['prefix' => 'CERT-', 'suffix' => '-X', 'length' => 12], $generator->get_default_config());

        set_config('length', '', 'customcertcode_prefixsuffix');
        $this->assertSame(['prefix' => 'CERT-', 'suffix' => '-X', 'length' => 10], $generator->get_default_config());

        // Settings that are not valid together are not used.
        set_config('length', '38', 'customcertcode_prefixsuffix');
        $this->assertSame(['prefix' => '', 'suffix' => '', 'length' => 10], $generator->get_default_config());
        set_config('length', '10', 'customcertcode_prefixsuffix');
        set_config('prefix', 'not valid', 'customcertcode_prefixsuffix');
        $this->assertSame(['prefix' => '', 'suffix' => '', 'length' => 10], $generator->get_default_config());
    }

    /**
     * Codes are the prefix, random letters and digits of the length, and the suffix.
     */
    public function test_generate(): void {
        $generator = new generator();
        $config = ['prefix' => 'CERT-', 'suffix' => '_2027', 'length' => 8];

        foreach ([false, true] as $preview) {
            $seen = [];
            for ($i = 0; $i < 20; $i++) {
                $code = $generator->generate(new generator_context(null, null, time(), $preview, $config));
                $this->assertMatchesRegularExpression('/^CERT-[A-Za-z0-9]{8}_2027$/', $code);
                $this->assertTrue(certificate_issue_service::is_valid_code($code));
                $seen[$code] = true;
            }
            $this->assertGreaterThan(1, count($seen));
        }
    }

    /**
     * Settings that are missing are filled in with the defaults.
     */
    public function test_generate_without_settings_uses_defaults(): void {
        $this->resetAfterTest();
        $code = (new generator())->generate(new generator_context(null, null, time(), false));

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $code);
    }

    /**
     * Data provider of settings and the errors they have.
     *
     * @return array
     */
    public static function validation_provider(): array {
        $valid = ['prefix' => 'P-1', 'suffix' => 'S_2', 'length' => 10];

        return [
            'valid' => [$valid, []],
            'empty prefix and suffix' => [['prefix' => '', 'suffix' => ''] + $valid, []],
            'length as string' => [['length' => '12'] + $valid, []],
            'shortest' => [['length' => 6] + $valid, []],
            'exactly the longest code' => [['prefix' => str_repeat('a', 15), 'suffix' => str_repeat('b', 15)] + $valid, []],
            'prefix with space' => [['prefix' => 'a b'] + $valid, ['prefix']],
            'prefix with dot' => [['prefix' => 'a.b'] + $valid, ['prefix']],
            'prefix with tag' => [['prefix' => '<b>'] + $valid, ['prefix']],
            'prefix with new line' => [['prefix' => "a\n"] + $valid, ['prefix']],
            'suffix with accent' => [['suffix' => 'é'] + $valid, ['suffix']],
            'prefix not a string' => [['prefix' => 5] + $valid, ['prefix']],
            'both with characters not allowed' => [['prefix' => '!', 'suffix' => '?'] + $valid, ['prefix', 'suffix']],
            'too short' => [['length' => 5] + $valid, ['length']],
            'zero' => [['length' => 0] + $valid, ['length']],
            'negative' => [['length' => '-8'] + $valid, ['length']],
            'decimal' => [['length' => '8.5'] + $valid, ['length']],
            'text' => [['length' => 'ten'] + $valid, ['length']],
            'missing' => [['prefix' => 'P', 'suffix' => 'S'], ['length']],
            'null' => [['length' => null] + $valid, ['length']],
            'huge' => [['length' => '99999'] + $valid, ['length']],
            'too long together' => [['prefix' => str_repeat('a', 16), 'suffix' => str_repeat('b', 15)] + $valid, ['length']],
            'longer than a code' => [['length' => 41] + $valid, ['length']],
        ];
    }

    /**
     * Settings that could produce a code that cannot be stored or verified are errors.
     *
     * @param array $config
     * @param string[] $expected The settings with an error.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('validation_provider')]
    public function test_validate_config(array $config, array $expected): void {
        $errors = (new generator())->validate_config($config);

        $this->assertEqualsCanonicalizing($expected, array_keys($errors));
        foreach ($errors as $message) {
            $this->assertNotEmpty($message);
        }
    }

    /**
     * Every valid setting gives valid codes, including the longest.
     */
    public function test_valid_settings_always_give_valid_codes(): void {
        $generator = new generator();
        $config = ['prefix' => str_repeat('a', 10), 'suffix' => str_repeat('b', 10), 'length' => 20];
        $this->assertSame([], $generator->validate_config($config));

        $code = $generator->generate(new generator_context(null, null, time(), false, $config));

        $this->assertSame(certificate_issue_service::CODE_MAX_LENGTH, strlen($code));
        $this->assertTrue(certificate_issue_service::is_valid_code($code));
    }

    /**
     * Settings are stored typed, with every setting present.
     */
    public function test_normalise_config(): void {
        $generator = new generator();

        $this->assertSame(
            ['prefix' => 'A', 'suffix' => '', 'length' => 9],
            $generator->normalise_config(['prefix' => 'A', 'length' => '9', 'other' => 1])
        );
        $this->assertSame(['prefix' => '', 'suffix' => '', 'length' => 10], $generator->normalise_config([]));
    }

    /**
     * The settings are added to the form with the prefix they are given.
     */
    public function test_add_config_fields(): void {
        $mform = new MoodleQuickForm('test_prefixsuffix', 'post', '#');

        (new generator())->add_config_fields($mform, 'x_');

        foreach (['x_prefix', 'x_suffix', 'x_length'] as $field) {
            $this->assertTrue($mform->elementExists($field));
        }
    }

    /**
     * Data provider for the site defaults that are saved on the settings page.
     *
     * @return array
     */
    public static function site_defaults_provider(): array {
        return [
            'valid' => [['prefix' => 'CERT-', 'suffix' => '-2026', 'length' => '12'], true],
            'nothing set' => [['prefix' => '', 'suffix' => '', 'length' => ''], true],
            'length too short' => [['prefix' => '', 'suffix' => '', 'length' => '3'], false],
            'total too long' => [['prefix' => str_repeat('a', 20), 'suffix' => str_repeat('b', 20), 'length' => '10'], false],
            'not a number' => [['prefix' => '', 'suffix' => '', 'length' => 'ten'], false],
            'invalid prefix' => [['prefix' => 'a b', 'suffix' => '', 'length' => '10'], false],
        ];
    }

    /**
     * Each site default is validated with the others, so that defaults the generator would not use are not saved.
     *
     * @param array $submitted The settings, as submitted together.
     * @param bool $valid Whether they can be saved.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('site_defaults_provider')]
    public function test_site_defaults_are_validated_together(array $submitted, bool $valid): void {
        $this->resetAfterTest();
        foreach ($submitted as $name => $value) {
            $_POST['s_customcertcode_prefixsuffix_' . $name] = $value;
        }

        try {
            foreach ($submitted as $name => $value) {
                $setting = new admin_setting_default(
                    'customcertcode_prefixsuffix/' . $name,
                    $name,
                    '',
                    '',
                    $name === 'length' ? '/^\d*$/' : PARAM_ALPHANUMEXT
                );
                $result = $setting->validate($value);

                if ($valid) {
                    $this->assertTrue($result, $name);
                } else {
                    $this->assertNotTrue($result, $name);
                }
            }
        } finally {
            unset($_POST['s_customcertcode_prefixsuffix_prefix'], $_POST['s_customcertcode_prefixsuffix_suffix']);
            unset($_POST['s_customcertcode_prefixsuffix_length']);
        }
    }

    /**
     * Saving a site default does not load the generator class, so that the settings page does not depend on it.
     */
    public function test_saving_a_site_default_does_not_load_the_generator(): void {
        $this->resetAfterTest();
        $attempts = [];
        $recorder = static function (string $class) use (&$attempts): void {
            $attempts[] = $class;
        };
        $setting = new admin_setting_default('customcertcode_prefixsuffix/length', 'length', '', 10, '/^\d*$/');

        spl_autoload_register($recorder, true, true);
        try {
            $this->assertTrue($setting->validate('12'));
            $this->assertNotTrue($setting->validate('3'));
            $this->assertSame('', $setting->write_setting('12'));
        } finally {
            spl_autoload_unregister($recorder);
        }

        $this->assertNotContains(generator::class, $attempts);
        $this->assertSame('12', get_config('customcertcode_prefixsuffix', 'length'));
    }

    /**
     * A length saved on its own is checked with the stored prefix and suffix.
     */
    public function test_site_default_saved_on_its_own_uses_the_stored_settings(): void {
        $this->resetAfterTest();
        set_config('prefix', str_repeat('a', 32), 'customcertcode_prefixsuffix');
        $setting = new admin_setting_default('customcertcode_prefixsuffix/length', 'length', '', 10, '/^\d*$/');

        $this->assertNotTrue($setting->validate('10'));
        $this->assertTrue($setting->validate('6'));
    }

    /**
     * Defaults that were set without validation are not used, and the defaults of the plugin are used instead.
     */
    public function test_invalid_stored_defaults_are_replaced_by_the_plugin_defaults(): void {
        $this->resetAfterTest();
        set_config('prefix', 'CERT', 'customcertcode_prefixsuffix');
        set_config('length', '3', 'customcertcode_prefixsuffix');

        $this->assertSame(
            ['prefix' => '', 'suffix' => '', 'length' => 10],
            (new generator())->get_default_config()
        );
    }

    /**
     * Create the settings of the plugin as its settings page does.
     *
     * @return admin_setting_default[] Setting name => setting.
     */
    private function create_settings(): array {
        return [
            'prefix' => new admin_setting_default('customcertcode_prefixsuffix/prefix', 'prefix', '', '', PARAM_ALPHANUMEXT),
            'suffix' => new admin_setting_default('customcertcode_prefixsuffix/suffix', 'suffix', '', '', PARAM_ALPHANUMEXT),
            'length' => new admin_setting_default('customcertcode_prefixsuffix/length', 'length', '', 10, '/^\d*$/'),
        ];
    }

    /**
     * Defaults that are applied one setting at a time, as when Moodle is installed or upgraded, are all saved, even
     * though the settings that are not saved yet are false when they are read.
     */
    public function test_defaults_can_be_applied_one_setting_at_a_time(): void {
        $this->resetAfterTest();
        foreach (['prefix', 'suffix', 'length'] as $name) {
            unset_config($name, 'customcertcode_prefixsuffix');
        }

        foreach ($this->create_settings() as $name => $setting) {
            $this->assertSame('', $setting->write_setting((string)$setting->get_defaultsetting()), $name);
        }

        $this->assertSame('10', get_config('customcertcode_prefixsuffix', 'length'));
        $this->assertSame(['prefix' => '', 'suffix' => '', 'length' => 10], (new generator())->get_default_config());
    }

    /**
     * A blank length means the default length for the validation and for what is saved, so the settings that are
     * saved are the ones that were validated, and a previous length cannot combine with a new prefix.
     */
    public function test_blank_length_is_validated_and_saved_as_the_default_length(): void {
        $this->resetAfterTest();
        set_config('length', '40', 'customcertcode_prefixsuffix');
        $_POST['s_customcertcode_prefixsuffix_prefix'] = 'X';
        $_POST['s_customcertcode_prefixsuffix_suffix'] = '';
        $_POST['s_customcertcode_prefixsuffix_length'] = '';

        try {
            $settings = $this->create_settings();
            $this->assertSame('', $settings['prefix']->write_setting('X'));
            $this->assertSame('', $settings['suffix']->write_setting(''));
            $this->assertSame('', $settings['length']->write_setting(''));
        } finally {
            unset($_POST['s_customcertcode_prefixsuffix_prefix'], $_POST['s_customcertcode_prefixsuffix_suffix']);
            unset($_POST['s_customcertcode_prefixsuffix_length']);
        }

        $this->assertSame(['prefix' => 'X', 'suffix' => '', 'length' => 10], (new generator())->get_default_config());
        $this->assertSame([], (new generator())->validate_config(['prefix' => 'X', 'suffix' => '', 'length' => 10]));
    }
}

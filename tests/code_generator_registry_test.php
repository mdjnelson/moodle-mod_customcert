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
 * Tests for the discovery and configuration of code generators.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use core_component;
use core_plugin_manager;
use customcertcode_testgen\generator as testgen;
use MoodleQuickForm;
use mod_customcert\code\generator_interface;
use mod_customcert\service\code_generator_registry;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/fixtures/customcertcode_testgen/generator.php');

/**
 * Tests for the discovery and configuration of code generators.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(code_generator_registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\plugininfo\customcertcode::class)]
final class code_generator_registry_test extends advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        testgen::reset();
    }

    /**
     * A registry that also finds the test generator, as if it were an installed third-party plugin.
     *
     * @return code_generator_registry
     */
    private function registry_with_third_party(): code_generator_registry {
        return new code_generator_registry(
            static fn(): array => core_component::get_plugin_list('customcertcode') + ['testgen' => '/virtual']
        );
    }

    /**
     * The subplugin type is registered, and its plugins are found by core and by the registry.
     */
    public function test_subplugin_type_and_bundled_generators_are_discovered(): void {
        $this->assertSame('mod_customcert', core_component::get_subtype_parent('customcertcode'));
        $this->assertArrayHasKey('customcertcode', core_component::get_subplugins('mod_customcert'));

        $registry = code_generator_registry::create();
        $this->assertSame(code_generator_registry::BUNDLED, $registry->get_names());
        foreach ($registry->get_names() as $name) {
            $this->assertInstanceOf(generator_interface::class, $registry->get($name));
            $this->assertTrue($registry->has($name));
        }
        $this->assertSame(
            [
                'alphanumeric' => '6aOdbLEuoC (Upper/lower/digits random string)',
                'digitshyphens' => '0123-4567-8901 (Digits with hyphens)',
                'prefixsuffix' => 'Prefix, random characters and suffix',
            ],
            $registry->get_options()
        );
    }

    /**
     * Bundled generators cannot be uninstalled from the plugin manager.
     */
    public function test_bundled_generators_cannot_be_uninstalled(): void {
        $plugins = core_plugin_manager::instance()->get_plugins_of_type('customcertcode');

        $this->assertEqualsCanonicalizing(code_generator_registry::BUNDLED, array_keys($plugins));
        foreach ($plugins as $plugin) {
            $this->assertFalse($plugin->is_uninstall_allowed());
        }
        $this->assertSame('customcertcode_prefixsuffix', $plugins['prefixsuffix']->get_settings_section_name());
        $this->assertNull($plugins['alphanumeric']->get_settings_section_name());
    }

    /**
     * The plugin information of generators does not depend on that of elements.
     */
    public function test_plugininfo_is_independent_of_elements(): void {
        $plugin = core_plugin_manager::instance()->get_plugin_info('customcertcode_prefixsuffix');

        $this->assertInstanceOf(\core\plugininfo\base::class, $plugin);
        $this->assertNotInstanceOf(\mod_customcert\plugininfo\customcertelement::class, $plugin);
        $this->assertFalse($plugin->is_uninstall_allowed());
    }

    /**
     * Listing the plugins for the administration pages does not load any generator class, so a generator that cannot
     * be loaded cannot stop them from working, and it is not offered where its class is needed.
     */
    public function test_installed_plugins_are_listed_without_loading_their_classes(): void {
        // Every attempt to load a generator class is recorded, and only the class of the generator that is not there
        // fails, so that this does not depend on which generator classes another test has loaded already.
        $attempts = [];
        $broken = 'customcertcode_third\\generator';
        $loader = static function (string $class) use (&$attempts, $broken): void {
            if (str_starts_with($class, 'customcertcode_')) {
                $attempts[] = $class;
            }
            if ($class === $broken) {
                throw new \Error('Failed to load ' . $class);
            }
        };
        $registry = new code_generator_registry(
            static fn(): array => core_component::get_plugin_list('customcertcode') + ['third' => '/virtual']
        );

        spl_autoload_register($loader, true, true);
        try {
            $this->assertSame(['alphanumeric', 'digitshyphens', 'prefixsuffix', 'third'], $registry->get_installed_names());
            $this->assertSame(
                ['alphanumeric', 'digitshyphens', 'prefixsuffix', 'third'],
                array_keys($registry->get_installed_options())
            );
            $this->assertSame('third', $registry->get_installed_options()['third']);
            $this->assertSame([], $attempts);

            // Loading them is what fails, for that generator only.
            $this->assertSame(code_generator_registry::BUNDLED, $registry->get_names());
            $this->assertContains($broken, $attempts);
            $this->assertDebuggingCalled();
        } finally {
            spl_autoload_unregister($loader);
        }
    }

    /**
     * Administrators are told on the settings page when certificates use a generator that is not installed.
     */
    public function test_settings_page_warns_about_generators_that_are_not_installed(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $customcert = $generator->create_module('customcert', ['course' => $generator->create_course()->id]);
        $notice = function (): ?string {
            $root = \admin_get_root(true, true);
            foreach ($root->locate('modsettingcustomcert')->settings as $setting) {
                if ($setting->get_full_name() === 's_customcert_codegeneratorunavailablenotice') {
                    return $setting->description;
                }
            }

            return null;
        };

        $this->assertNull($notice());

        $GLOBALS['DB']->set_field('customcert', 'codegenerator', 'gone', ['id' => $customcert->id]);
        $html = $notice();
        $this->assertNotNull($html);
        $this->assertStringContainsString('gone (1)', $html);
    }

    /**
     * The site default setting lists the installed generators, and the generators with settings have a page.
     */
    public function test_admin_settings_list_the_installed_generators(): void {
        $this->setAdminUser();
        $root = \admin_get_root(true, true);

        $page = $root->locate('modsettingcustomcert');
        $setting = null;
        foreach ($page->settings as $candidate) {
            if ($candidate->get_full_name() === 's_customcert_codegenerator') {
                $setting = $candidate;
            }
        }
        $this->assertNotNull($setting);
        $setting->load_choices();
        $this->assertSame(code_generator_registry::BUNDLED, array_keys($setting->choices));
        $this->assertSame(code_generator_registry::FALLBACK, $setting->get_defaultsetting());
        $this->assertSame('', $setting->write_setting('prefixsuffix'));
        $this->assertSame('prefixsuffix', get_config('customcert', 'codegenerator'));
        // A generator that is not installed is not stored.
        $setting->write_setting('uninstalled');
        $this->assertSame('prefixsuffix', get_config('customcert', 'codegenerator'));

        $this->assertNotNull($root->locate('customcertcodegenerators'));
        $this->assertNotNull($root->locate('customcertcode_prefixsuffix'));
        $this->assertNull($root->locate('customcertcode_alphanumeric'));
    }

    /**
     * Other generators are listed after the bundled ones, and must provide a generator class.
     */
    public function test_third_party_generators_are_discovered_and_invalid_ones_skipped(): void {
        $registry = new code_generator_registry(static fn(): array => [
            'zeta' => '/virtual',
            'testgen' => '/virtual',
            'prefixsuffix' => '/virtual',
            'missingclass' => '/virtual',
            'alphanumeric' => '/virtual',
        ]);

        $this->assertSame(['alphanumeric', 'prefixsuffix', 'testgen'], $registry->get_names());
        $this->assertDebuggingCalledCount(2);
        $this->assertNull($registry->get('missingclass'));
        $this->assertNull($registry->get(null));
        $this->assertFalse($registry->has('missingclass'));
        $this->assertFalse($registry->has(null));
    }

    /**
     * Data provider of the site setting and the generator new activities start with.
     *
     * @return array
     */
    public static function default_name_provider(): array {
        return [
            'alphanumeric' => ['alphanumeric', 'alphanumeric'],
            'hyphens' => ['digitshyphens', 'digitshyphens'],
            'prefix and suffix' => ['prefixsuffix', 'prefixsuffix'],
            'not installed' => ['gone', 'alphanumeric'],
            'legacy number' => ['1', 'alphanumeric'],
            'empty' => ['', 'alphanumeric'],
            'missing' => [null, 'alphanumeric'],
        ];
    }

    /**
     * The site default is the setting when it is an installed generator, otherwise the alphanumeric generator.
     *
     * @param string|null $setting
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('default_name_provider')]
    public function test_default_name(?string $setting, string $expected): void {
        if ($setting === null) {
            unset_config('codegenerator', 'customcert');
        } else {
            set_config('codegenerator', $setting, 'customcert');
        }
        $registry = code_generator_registry::create();

        $this->assertSame($expected, $registry->get_default_name());
        $this->assertSame($expected, $registry->resolve_name('gone'));
        $this->assertSame($expected, $registry->resolve_name(null));
    }

    /**
     * An installed generator is kept by resolve_name(), and the default is the first installed one if the
     * alphanumeric generator is not there.
     */
    public function test_resolve_name_keeps_installed_generator_and_falls_back_to_first_installed(): void {
        $registry = $this->registry_with_third_party();
        set_config('codegenerator', 'digitshyphens', 'customcert');
        $this->assertSame('testgen', $registry->resolve_name('testgen'));

        $only = new code_generator_registry(static fn(): array => ['testgen' => '/virtual']);
        $this->assertSame('testgen', $only->get_default_name());

        $none = new code_generator_registry(static fn(): array => []);
        $this->assertSame(code_generator_registry::FALLBACK, $none->get_default_name());
        $this->assertSame([], $none->get_names());
    }

    /**
     * Stored settings are applied over the defaults, and unusable ones are ignored.
     */
    public function test_resolve_config(): void {
        $registry = $this->registry_with_third_party();
        set_config('prefix', 'SITE', 'customcertcode_prefixsuffix');
        set_config('length', '12', 'customcertcode_prefixsuffix');

        $defaults = ['prefix' => 'SITE', 'suffix' => '', 'length' => 12];
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', null));
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', ''));
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', 'not json'));
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', '"text"'));
        $this->assertSame(
            ['prefix' => 'A', 'suffix' => 'Z', 'length' => 8],
            $registry->resolve_config('prefixsuffix', '{"prefix":"A","suffix":"Z","length":8,"other":1}')
        );
        // A partial value takes the rest from the defaults.
        $this->assertSame(
            ['prefix' => 'A', 'suffix' => '', 'length' => 12],
            $registry->resolve_config('prefixsuffix', '{"prefix":"A"}')
        );
        // Invalid stored settings are not used.
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', '{"prefix":"a b","length":8}'));
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', '{"length":2}'));
        $this->assertSame($defaults, $registry->resolve_config('prefixsuffix', '{"length":40,"prefix":"A"}'));
        // Generators without settings, and generators that are not installed, have none.
        $this->assertSame([], $registry->resolve_config('alphanumeric', '{"prefix":"A"}'));
        $this->assertSame([], $registry->resolve_config('gone', '{"prefix":"A"}'));
    }

    /**
     * Settings are stored in a validated, normalised form.
     */
    public function test_encode_config(): void {
        $registry = $this->registry_with_third_party();

        $this->assertSame('{"prefix":"SEQ"}', $registry->encode_config('testgen'));
        $this->assertSame('{"prefix":"AB"}', $registry->encode_config('testgen', ['prefix' => 'AB', 'junk' => 1]));
        $this->assertSame('{"prefix":"SEQ"}', $registry->encode_config('testgen', ['prefix' => 'not valid']));
        $this->assertSame(
            '{"prefix":"P","suffix":"S","length":"9"}',
            str_replace('"length":9', '"length":"9"', (string)$registry->encode_config(
                'prefixsuffix',
                ['prefix' => 'P', 'suffix' => 'S', 'length' => '9']
            ))
        );
        $this->assertSame(
            '{"prefix":"","suffix":"","length":10}',
            $registry->encode_config('prefixsuffix', ['prefix' => 'a b'])
        );
        $this->assertNull($registry->encode_config('alphanumeric', ['prefix' => 'A']));
        $this->assertNull($registry->encode_config('gone', ['prefix' => 'A']));
    }

    /**
     * Submitted settings are found by their field names, and validated for the selected generator only.
     */
    public function test_submitted_settings_and_form_validation(): void {
        $registry = $this->registry_with_third_party();
        $data = [
            'codegenerator' => 'prefixsuffix',
            'customcertcode_prefixsuffix_prefix' => 'A b',
            'customcertcode_prefixsuffix_suffix' => 'Z',
            'customcertcode_prefixsuffix_length' => '3',
            'customcertcode_testgen_prefix' => 'not valid',
            'name' => 'Certificate',
        ];

        $this->assertSame(
            ['prefix' => 'A b', 'suffix' => 'Z', 'length' => '3'],
            $registry->get_submitted_config('prefixsuffix', $data)
        );
        $this->assertSame(['prefix' => 'not valid'], $registry->get_submitted_config('testgen', (object)$data));
        $this->assertNull($registry->get_submitted_config('alphanumeric', $data));

        $errors = $registry->validate_form_data($data);
        $this->assertEqualsCanonicalizing(
            ['customcertcode_prefixsuffix_prefix', 'customcertcode_prefixsuffix_length'],
            array_keys($errors)
        );

        // The settings of other generators are not validated, and a generator without settings has no errors.
        $this->assertSame([], $registry->validate_form_data(['codegenerator' => 'alphanumeric'] + $data));
        $this->assertSame([], $registry->validate_form_data(['codegenerator' => 'gone'] + $data));
        $this->assertSame([], $registry->validate_form_data([]));

        // A setting that is missing from the submission is its default.
        $this->assertSame([], $registry->validate_form_data(['codegenerator' => 'prefixsuffix']));
        $this->assertSame(
            ['customcertcode_testgen_prefix'],
            array_keys($registry->validate_form_data(['codegenerator' => 'testgen'] + $data))
        );
    }

    /**
     * A generator that cannot be loaded, whether by a parse error or any other error, is reported as unavailable
     * and does not stop the other generators from being found.
     */
    public function test_generator_that_fails_to_load_does_not_affect_the_others(): void {
        $loader = static function (string $class): void {
            if (str_starts_with($class, 'customcertcode_broken')) {
                throw $class === 'customcertcode_brokenparse\\generator'
                    ? new \ParseError('syntax error, unexpected end of file')
                    : new \Error('Failed to load ' . $class);
            }
        };
        spl_autoload_register($loader);
        try {
            $registry = new code_generator_registry(
                static fn(): array => ['brokenparse' => '/virtual', 'brokenerror' => '/virtual']
                    + core_component::get_plugin_list('customcertcode')
            );

            $this->assertSame(code_generator_registry::BUNDLED, $registry->get_names());
            $this->assertFalse($registry->has('brokenparse'));
            $this->assertFalse($registry->has('brokenerror'));
            $this->assertNotNull($registry->get('alphanumeric'));
            $this->assertSame('alphanumeric', $registry->resolve_name('brokenparse'));
            $this->assertDebuggingCalledCount(2);
        } finally {
            spl_autoload_unregister($loader);
        }
    }

    /**
     * Files that are left by a plugin that was uninstalled do not make its generator installed, so selections of it
     * use the site default, for forms, issuing and restores.
     */
    public function test_generator_of_an_uninstalled_plugin_is_not_used(): void {
        $this->assertTrue(code_generator_registry::create()->has('prefixsuffix'));

        unset_config('version', 'customcertcode_prefixsuffix');
        core_plugin_manager::reset_caches();
        $registry = code_generator_registry::create();

        $this->assertFalse($registry->has('prefixsuffix'));
        $this->assertSame(['alphanumeric', 'digitshyphens'], $registry->get_names());
        $this->assertSame('alphanumeric', $registry->resolve_name('prefixsuffix'));
        $this->assertSame(
            ['alphanumeric', null, 'unavailable'],
            $registry->resolve_restored((object)['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => '{}'])
        );
    }

    /**
     * Setting names are limited so that the field of one setting of a generator cannot be the field of a setting of
     * another: foo with bar_prefix and foo_bar with prefix would both be customcertcode_foo_bar_prefix.
     */
    public function test_generator_with_a_setting_that_could_collide_is_not_used(): void {
        testgen::$extrasettings = ['bar_prefix' => 'x'];

        $registry = $this->registry_with_third_party();

        $this->assertFalse($registry->has('testgen'));
        $this->assertDebuggingCalled();

        // A name that ends with a new line is not valid, although $ would match before it.
        testgen::$extrasettings = ["bar\n" => 'x'];
        $registry = $this->registry_with_third_party();
        $this->assertFalse($registry->has('testgen'));
        $this->assertDebuggingCalled();

        testgen::$extrasettings = ['barprefix2' => 'x', 'length' => 5];
        $registry = $this->registry_with_third_party();
        $this->assertTrue($registry->has('testgen'));
        $this->assertSame('customcertcode_testgen_barprefix2', code_generator_registry::get_field_name('testgen', 'barprefix2'));
    }

    /**
     * Only the settings that a generator declares are taken from the form data, not the fields of another generator
     * that start with its name: customcertcode_testgen_bar_prefix is the prefix of testgen_bar, not bar_prefix of testgen.
     */
    public function test_submitted_settings_do_not_include_fields_of_other_generators(): void {
        testgen::$extrasettings = ['barprefix' => 'x'];
        $registry = $this->registry_with_third_party();
        $data = [
            'codegenerator' => 'testgen',
            'customcertcode_testgen_prefix' => 'A',
            'customcertcode_testgen_bar_prefix' => 'not for testgen',
            'customcertcode_testgen_barprefix' => 'B',
            'customcertcode_testgen_unknown' => 'C',
        ];

        $this->assertSame(['prefix' => 'A', 'barprefix' => 'B'], $registry->get_submitted_config('testgen', $data));
    }

    /**
     * Settings that pass validation but cannot be normalised give an error, so that the form is not saved as if
     * the settings were stored.
     */
    public function test_failing_normalisation_is_a_form_error(): void {
        $registry = $this->registry_with_third_party();
        $data = ['codegenerator' => 'testgen', 'customcertcode_testgen_prefix' => 'A'];
        $this->assertSame([], $registry->validate_form_data($data));

        testgen::$failnormalise = true;
        $errors = $registry->validate_form_data($data);

        $this->assertSame(['codegenerator'], array_keys($errors));
        $this->assertDebuggingCalled();
    }

    /**
     * A generator that fails while its settings are validated gives an error, so that the form is not saved.
     */
    public function test_failing_validation_is_an_error(): void {
        $registry = $this->registry_with_third_party();
        testgen::$failconfig = true;

        $errors = $registry->validate_form_data(['codegenerator' => 'testgen', 'customcertcode_testgen_prefix' => 'A']);

        $this->assertSame(['codegenerator'], array_keys($errors));
        $this->assertDebuggingCalled();
    }

    /**
     * The form lists the installed generators, shows the settings of configurable ones only while they are selected,
     * and keeps a stored generator that is not installed.
     */
    public function test_form_fields(): void {
        $registry = $this->registry_with_third_party();
        $mform = new MoodleQuickForm('test_form_fields', 'post', '#');

        $registry->add_form_fields($mform, 'codegenerator', 'gone');

        $options = [];
        foreach ($mform->getElement('codegenerator')->_options as $option) {
            $options[$option['attr']['value']] = $option['text'];
        }
        $this->assertSame(['alphanumeric', 'digitshyphens', 'prefixsuffix', 'testgen', 'gone'], array_keys($options));
        // A generator without a name string is listed by its name.
        $this->assertSame('testgen', $options['testgen']);
        $this->assertSame('gone (not installed)', $options['gone']);
        $this->assertSame('gone', $mform->_defaultValues['codegenerator']);

        $hideifs = (new \ReflectionProperty($mform, '_hideifs'))->getValue($mform)['codegenerator']['neq'];
        $fields = array_map(
            static fn(string $setting): string => 'customcertcode_prefixsuffix_' . $setting,
            ['prefix', 'suffix', 'length']
        );
        foreach ($fields as $field) {
            $this->assertTrue($mform->elementExists($field));
            $this->assertContains($field, $hideifs['prefixsuffix']);
        }
        $this->assertContains('customcertcode_testgen_prefix', $hideifs['testgen']);
        $this->assertSame(10, $mform->_defaultValues['customcertcode_prefixsuffix_length']);
        $this->assertTrue($mform->elementExists('customcertcode_testgen_prefix'));
        $this->assertSame('SEQ', $mform->_defaultValues['customcertcode_testgen_prefix']);
        $this->assertFalse($mform->elementExists('customcertcode_alphanumeric_prefix'));
    }

    /**
     * A new activity form selects the site default, and a generator that fails to add its fields does not break it.
     */
    public function test_form_defaults_and_failing_generator(): void {
        set_config('codegenerator', 'digitshyphens', 'customcert');
        $mform = new MoodleQuickForm('test_form_defaults', 'post', '#');
        code_generator_registry::create()->add_form_fields($mform, 'codegenerator');
        $this->assertSame('digitshyphens', $mform->_defaultValues['codegenerator']);

        $registry = new code_generator_registry(static fn(): array => ['testgen' => '/virtual']);
        $mform = new MoodleQuickForm('test_form_failing', 'post', '#');
        testgen::$failform = true;
        $registry->add_form_fields($mform, 'codegenerator');
        testgen::$failform = false;
        $this->assertDebuggingCalled();
        $this->assertTrue($mform->elementExists('codegenerator'));
    }

    /**
     * Data provider of what is restored from a backup, as the activity record that was backed up.
     *
     * @return array
     */
    public static function restored_provider(): array {
        $defaults = '{"prefix":"SITE","suffix":"","length":10}';

        return [
            'generator with settings' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => '{"prefix":"A","suffix":"","length":8}'],
                'prefixsuffix', '{"prefix":"A","suffix":"","length":8}', null,
            ],
            'explicit null settings are kept' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => null],
                'prefixsuffix', null, null,
            ],
            'missing settings' => [['codegenerator' => 'prefixsuffix'], 'prefixsuffix', null, null],
            'empty settings without settings' => [
                ['codegenerator' => 'digitshyphens', 'codegeneratorconfig' => ''], 'digitshyphens', null, null,
            ],
            'empty string is not settings' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => ''], 'prefixsuffix', $defaults, 'invalidconfig',
            ],
            'blank string is not settings' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => ' '], 'prefixsuffix', $defaults, 'invalidconfig',
            ],
            'empty list is not settings' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => '[]'], 'prefixsuffix', $defaults, 'invalidconfig',
            ],
            'list is not settings' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => '[{"prefix":"A"}]'],
                'prefixsuffix', $defaults, 'invalidconfig',
            ],
            'empty object is all defaults' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => '{}'],
                'prefixsuffix', '{"prefix":"SITE","suffix":"","length":10}', null,
            ],
            'settings that are not json' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => 'junk'], 'prefixsuffix', $defaults, 'invalidconfig',
            ],
            'settings that are not valid' => [
                ['codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => '{"prefix":"a b"}'],
                'prefixsuffix', $defaults, 'invalidconfig',
            ],
            'generator not installed' => [
                ['codegenerator' => 'gone', 'codegeneratorconfig' => '{"prefix":"A"}'], 'digitshyphens', null, 'unavailable',
            ],
            'legacy alphanumeric method' => [['codegenerationmethod' => '0'], 'alphanumeric', null, null],
            'legacy hyphens method' => [['codegenerationmethod' => 1], 'digitshyphens', null, null],
            'legacy unknown method' => [['codegenerationmethod' => 7], 'alphanumeric', null, null],
            'nothing backed up' => [[], 'digitshyphens', null, null],
            'null generator and method' => [
                ['codegenerator' => null, 'codegenerationmethod' => null], 'digitshyphens', null, null,
            ],
            'null generator with method' => [['codegenerator' => null, 'codegenerationmethod' => 0], 'alphanumeric', null, null],
        ];
    }

    /**
     * Restored activities keep what was backed up when it can be used, and otherwise get the site default. The
     * site default is only used for values that are absent, never for explicit ones.
     *
     * @param array $backedup The backed up fields.
     * @param string $generator The expected generator.
     * @param string|null $config The expected settings.
     * @param string|null $replaced Why the backed up generator or settings are expected to be replaced, if they are.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('restored_provider')]
    public function test_resolve_restored(array $backedup, string $generator, ?string $config, ?string $replaced): void {
        set_config('codegenerator', 'digitshyphens', 'customcert');
        set_config('prefix', 'SITE', 'customcertcode_prefixsuffix');

        $result = code_generator_registry::create()->resolve_restored((object)$backedup);

        $this->assertSame([$generator, $config, $replaced], $result);
    }

    /**
     * A generator that replaces one that is not installed, or one that was not backed up, gets its own default
     * settings stored, so that later changes of the site defaults do not change the restored activity.
     */
    public function test_restored_replacement_keeps_the_default_settings_of_the_generator(): void {
        set_config('codegenerator', 'prefixsuffix', 'customcert');
        set_config('prefix', 'OLD', 'customcertcode_prefixsuffix');
        $registry = code_generator_registry::create();

        $gone = $registry->resolve_restored((object)['codegenerator' => 'gone', 'codegeneratorconfig' => null]);
        $nothing = $registry->resolve_restored((object)[]);

        $this->assertSame(['prefixsuffix', '{"prefix":"OLD","suffix":"","length":10}', 'unavailable'], $gone);
        $this->assertSame(['prefixsuffix', '{"prefix":"OLD","suffix":"","length":10}', null], $nothing);
    }
}

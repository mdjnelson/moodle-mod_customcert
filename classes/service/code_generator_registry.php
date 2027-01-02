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
 * Discovers the installed customcertcode subplugins and handles their activity configuration.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert\service;

use core_component;
use core_plugin_manager;
use MoodleQuickForm;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_interface;
use moodle_exception;
use stdClass;
use Throwable;

/**
 * Finds the installed code generators and converts their activity configuration between its stored, submitted and
 * validated forms. Only plugins that Moodle has installed are used, not files left on disk by an uninstalled plugin.
 *
 * A generator that is missing, cannot be loaded, or throws is reported as unavailable or ignored, and never breaks
 * the others. That is only true of what can be thrown: a PHP fatal error, such as a method that is not compatible with
 * the interface, when the class is loaded ends the request and cannot be caught.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class code_generator_registry {
    /** The generators shipped with this plugin, in the order they are listed. They cannot be uninstalled. */
    public const array BUNDLED = ['alphanumeric', 'digitshyphens', 'prefixsuffix'];

    /** The generator used when the site default is not set or not installed. */
    public const string FALLBACK = 'alphanumeric';

    /** The code generation methods of activities before generators were subplugins, and their generators. */
    public const array LEGACY_METHODS = [0 => 'alphanumeric', 1 => 'digitshyphens'];

    /** @var callable Returns the installed customcertcode plugins as name => directory. */
    private $lister;

    /** @var array<string, generator_interface>|null Installed generators by name, found when first needed. */
    private ?array $generators = null;

    /** @var self|null The registry that create() returns instead of a new one, in tests. */
    private static ?self $override = null;

    /**
     * Create a registry of the installed generators.
     *
     * @return self
     */
    public static function create(): self {
        return self::$override ?? new self();
    }

    /**
     * Makes create() return a registry, for tests that need a generator that is not installed.
     *
     * @param self|null $registry The registry, or null to use the installed generators again.
     */
    public static function set_override_for_testing(?self $registry): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('The registry can only be replaced in tests.');
        }
        self::$override = $registry;
    }

    /**
     * Constructor.
     *
     * @param callable|null $lister Returns the customcertcode plugins as name => directory, for tests.
     */
    public function __construct(?callable $lister = null) {
        $this->lister = $lister ?? static fn(): array => array_intersect_key(
            core_component::get_plugin_list('customcertcode'),
            core_plugin_manager::instance()->get_installed_plugins('customcertcode')
        );
    }

    /**
     * Gets the name of each installed generator, the bundled ones first.
     *
     * This loads every generator class, so a generator that cannot be loaded is left out.
     *
     * @return string[]
     */
    public function get_names(): array {
        return self::order_names(array_keys($this->load()));
    }

    /**
     * Gets the name of each installed plugin, the bundled ones first, without loading any generator class.
     *
     * For pages that must keep working when a third-party generator is broken, such as the administration pages. A
     * plugin may be listed although its generator cannot be loaded.
     *
     * @return string[]
     */
    public function get_installed_names(): array {
        return self::order_names(array_map('strval', array_keys(($this->lister)())));
    }

    /**
     * Puts the bundled generators first, and the others in alphabetical order.
     *
     * @param string[] $names
     * @return string[]
     */
    private static function order_names(array $names): array {
        $bundled = array_values(array_intersect(self::BUNDLED, $names));
        $others = array_diff($names, $bundled);
        sort($others);

        return array_merge($bundled, $others);
    }

    /**
     * Whether a generator is installed.
     *
     * @param string|null $name
     * @return bool
     */
    public function has(?string $name): bool {
        return $name !== null && array_key_exists($name, $this->load());
    }

    /**
     * Gets an installed generator.
     *
     * @param string|null $name
     * @return generator_interface|null Null when it is not installed.
     */
    public function get(?string $name): ?generator_interface {
        return $this->load()[$name ?? ''] ?? null;
    }

    /**
     * Gets the installed generators for a select, as name => display name.
     *
     * @return array<string, string>
     */
    public function get_options(): array {
        return $this->get_options_of($this->get_names());
    }

    /**
     * Gets the installed plugins for a select, as name => display name, without loading any generator class.
     *
     * @return array<string, string>
     */
    public function get_installed_options(): array {
        return $this->get_options_of($this->get_installed_names());
    }

    /**
     * Gets the display names of generators.
     *
     * @param string[] $names
     * @return array<string, string>
     */
    private function get_options_of(array $names): array {
        $options = [];
        foreach ($names as $name) {
            $component = 'customcertcode_' . $name;
            $options[$name] = get_string_manager()->string_exists('pluginname', $component)
                ? get_string('pluginname', $component)
                : $name;
        }

        return $options;
    }

    /**
     * Gets the generator the site setting selects for new activities.
     *
     * @return string A missing, malformed or uninstalled setting gives the bundled alphanumeric generator, or the
     *     first installed one when it is missing too. The bundled one's name when no generator is installed.
     */
    public function get_default_name(): string {
        $setting = get_config('customcert', 'codegenerator');
        if (is_string($setting) && $this->has($setting)) {
            return $setting;
        }

        return $this->has(self::FALLBACK) ? self::FALLBACK : ($this->get_names()[0] ?? self::FALLBACK);
    }

    /**
     * Gets the generator to use for a stored selection.
     *
     * @param string|null $name The generator stored with an activity.
     * @return string That generator when it is installed, otherwise the site default.
     */
    public function resolve_name(?string $name): string {
        return $this->has($name) ? $name : $this->get_default_name();
    }

    /**
     * Gets the name of the field that holds a setting of a generator on the activity form.
     *
     * @param string $name The generator.
     * @param string $setting The setting.
     * @return string
     */
    public static function get_field_name(string $name, string $setting): string {
        return 'customcertcode_' . $name . '_' . $setting;
    }

    /**
     * Gets the settings a generator is given: the stored ones over its defaults, valid and normalised.
     *
     * Settings that are not stored at all (null) are not a problem: the defaults are used. Stored settings that cannot
     * be used are, including an empty string and a JSON list, as ignoring them would issue certificates with codes
     * the activity was not set up for.
     *
     * @param string $name The generator.
     * @param string|null $stored The JSON stored with the activity.
     * @param int|null $activityid Set when issuing: stored settings that are not valid then throw, with this
     *     activity in the message. Otherwise they are ignored and the defaults are used.
     * @return array Empty when the generator is not configurable.
     * @throws moodle_exception If $activityid is set and the stored settings are not valid.
     */
    public function resolve_config(string $name, ?string $stored, ?int $activityid = null): array {
        $generator = $this->get($name);
        if (!$generator instanceof configurable_generator_interface) {
            return [];
        }

        $fallback = [];
        try {
            $defaults = $fallback = $generator->get_default_config();
            if ($stored === null) {
                return $defaults;
            }
            // Only a JSON object holds settings. Decoding to an array would not tell {} from [].
            $decoded = json_decode($stored);
            if ($decoded instanceof \stdClass) {
                $config = array_replace($defaults, array_intersect_key((array)$decoded, $defaults));
                if (!$generator->validate_config($config)) {
                    return $generator->normalise_config($config);
                }
            }
        } catch (Throwable $e) {
            debugging("Code generator '{$name}' configuration failed: " . $e->getMessage(), DEBUG_DEVELOPER);
        }

        if ($activityid !== null) {
            throw new moodle_exception(
                'errorinvalidgeneratorconfig',
                'customcert',
                '',
                (object)['generator' => $name, 'id' => $activityid]
            );
        }

        return $fallback;
    }

    /**
     * Converts settings to the JSON that is stored with an activity.
     *
     * @param string $name The generator.
     * @param array|null $submitted Setting name => value, or null to use the defaults.
     * @return string|null Null when the generator is not configurable. Settings that are not valid are replaced by
     *     the defaults.
     * @throws Throwable If the generator fails, in which case nothing should be stored.
     */
    public function encode_config(string $name, ?array $submitted = null): ?string {
        $generator = $this->get($name);
        if (!$generator instanceof configurable_generator_interface) {
            return null;
        }

        $defaults = $generator->get_default_config();
        $config = array_replace($defaults, array_intersect_key($submitted ?? [], $defaults));
        if ($generator->validate_config($config)) {
            $config = $defaults;
        }

        return json_encode($generator->normalise_config($config));
    }

    /**
     * Adds the selection of the generator and the settings of each configurable one to the activity form.
     *
     * The settings of a generator are hidden unless it is selected.
     *
     * @param MoodleQuickForm $mform The form.
     * @param string $field The name of the field to add.
     * @param string|null $stored The generator stored with the activity, if any. It is listed even when it is not
     *     installed, so that saving the form keeps it.
     */
    public function add_form_fields(MoodleQuickForm $mform, string $field, ?string $stored = null): void {
        $options = $this->get_options();
        if ($stored !== null && $stored !== '' && !isset($options[$stored])) {
            $options[$stored] = get_string('codegeneratorunavailable', 'customcert', $stored);
        }

        $mform->addElement('select', $field, get_string('codegenerationmethod', 'customcert'), $options);
        $mform->setDefault($field, $stored ?: $this->get_default_name());
        $mform->addHelpButton($field, 'codegenerationmethod', 'customcert');
        $mform->setType($field, PARAM_ALPHANUMEXT);

        foreach ($this->get_names() as $name) {
            $generator = $this->get($name);
            if (!$generator instanceof configurable_generator_interface) {
                continue;
            }

            try {
                $first = count($mform->_elements);
                $generator->add_config_fields($mform, self::get_field_name($name, ''));
                $defaults = $generator->get_default_config();
                $added = array_slice($mform->_elements, $first);
            } catch (Throwable $e) {
                debugging("Code generator '{$name}' form failed: " . $e->getMessage(), DEBUG_DEVELOPER);
                continue;
            }

            foreach ($added as $element) {
                $fieldname = $element->getName();
                if ($fieldname === '' || !str_starts_with($fieldname, self::get_field_name($name, ''))) {
                    continue;
                }
                $setting = substr($fieldname, strlen(self::get_field_name($name, '')));
                if (array_key_exists($setting, $defaults)) {
                    $mform->setDefault($fieldname, $defaults[$setting]);
                }
                $mform->hideIf($fieldname, $field, 'neq', $name);
            }
        }
    }

    /**
     * Gets the submitted settings of a generator from activity form data.
     *
     * Only the settings that the generator declares are returned, so that a field of another generator whose name
     * starts with this one's, such as foo_bar_prefix for foo, is not taken as a setting of this one.
     *
     * @param string $name The generator.
     * @param array|stdClass $data The form data.
     * @return array|null Setting name => value, or null when none was submitted.
     */
    public function get_submitted_config(string $name, array|stdClass $data): ?array {
        $generator = $this->get($name);
        if (!$generator instanceof configurable_generator_interface) {
            return null;
        }

        try {
            $declared = $generator->get_default_config();
        } catch (Throwable) {
            return null;
        }

        $submitted = null;
        foreach ($declared as $setting => $unused) {
            $key = self::get_field_name($name, (string)$setting);
            if (array_key_exists($key, (array)$data)) {
                $submitted[(string)$setting] = ((array)$data)[$key];
            }
        }

        return $submitted;
    }

    /**
     * Validates the submitted settings of the selected generator.
     *
     * @param array $data The form data.
     * @return array Form field name => error message.
     */
    public function validate_form_data(array $data): array {
        $name = (string)($data['codegenerator'] ?? '');
        $generator = $this->get($name);
        if (!$generator instanceof configurable_generator_interface) {
            return [];
        }

        $errors = [];
        try {
            $submitted = array_replace($generator->get_default_config(), $this->get_submitted_config($name, $data) ?? []);
            foreach ($generator->validate_config($submitted) as $setting => $message) {
                $errors[self::get_field_name($name, (string)$setting)] = $message;
            }
            if (!$errors) {
                // Normalising can fail after validation passes, so check it before the form is saved, not after.
                $this->encode_config($name, $submitted);
            }
        } catch (Throwable $e) {
            // The form cannot be saved, as the settings could not be checked.
            debugging("Code generator '{$name}' validation failed: " . $e->getMessage(), DEBUG_DEVELOPER);
            $errors['codegenerator'] = get_string('errorcodegeneratorvalidation', 'customcert');
        }

        return $errors;
    }

    /**
     * Works out the generator and settings to store for an activity restored from a backup.
     *
     * When the generator is replaced, or its settings cannot be used, the settings stored are the defaults of the
     * generator that is used, not nothing, so that a later change of the site defaults does not change the activity.
     *
     * @param stdClass $data The backed up activity. A backup from before generators were plugins has only
     *     codegenerationmethod, and one from before that choice was made per activity has neither.
     * @return array{0: string, 1: string|null, 2: string|null} The generator, the JSON settings, and why they were
     *     replaced: 'unavailable' when the backed up generator is not installed here and the site default was used,
     *     'invalidconfig' when its backed up settings are not valid, or null.
     */
    public function resolve_restored(stdClass $data): array {
        if (property_exists($data, 'codegenerator') && is_string($data->codegenerator) && $data->codegenerator !== '') {
            $backedup = $data->codegenerator;
        } else if (property_exists($data, 'codegenerationmethod') && $data->codegenerationmethod !== null) {
            $backedup = self::LEGACY_METHODS[(int)$data->codegenerationmethod] ?? self::FALLBACK;
        } else {
            $name = $this->get_default_name();

            return [$name, $this->encode_defaults($name), null];
        }

        if (!$this->has($backedup)) {
            $name = $this->get_default_name();

            return [$name, $this->encode_defaults($name), 'unavailable'];
        }

        // Stored settings are kept as backed up, including an explicit null, unless they are not valid.
        $config = property_exists($data, 'codegeneratorconfig') ? $data->codegeneratorconfig : null;
        if ($config === null) {
            return [$backedup, null, null];
        }

        try {
            $valid = $this->resolve_config($backedup, (string)$config, 0);
        } catch (moodle_exception) {
            return [$backedup, $this->encode_defaults($backedup), 'invalidconfig'];
        }

        return [$backedup, $this->get($backedup) instanceof configurable_generator_interface ? json_encode($valid) : null, null];
    }

    /**
     * Converts the default settings of a generator to the JSON that is stored with an activity.
     *
     * @param string $name The generator.
     * @return string|null Null when the generator is not configurable or its defaults cannot be read.
     */
    private function encode_defaults(string $name): ?string {
        try {
            return $this->encode_config($name);
        } catch (Throwable $e) {
            debugging("Code generator '{$name}' configuration failed: " . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Finds the installed generators.
     *
     * @return array<string, generator_interface>
     */
    private function load(): array {
        if ($this->generators !== null) {
            return $this->generators;
        }

        $this->generators = [];
        foreach (array_keys(($this->lister)()) as $name) {
            $class = '\\customcertcode_' . $name . '\\generator';
            // Loading the class can fail, for example with a parse error, and must not affect the other generators.
            try {
                if (!class_exists($class) || !is_a($class, generator_interface::class, true)) {
                    debugging("Found plugin 'customcertcode_{$name}' but no generator class {$class}.", DEBUG_DEVELOPER);
                    continue;
                }
                $generator = new $class();
                // Field names are the name of the generator and of the setting, so a setting cannot contain the
                // separator. Otherwise two generators could be given the same field.
                if ($generator instanceof configurable_generator_interface) {
                    $settings = array_map('strval', array_keys($generator->get_default_config()));
                    if (preg_grep('/^[a-z][a-z0-9]*\z/', $settings, PREG_GREP_INVERT)) {
                        debugging("Code generator '{$name}' has settings not named with a-z and 0-9 only.", DEBUG_DEVELOPER);
                        continue;
                    }
                }
                $this->generators[(string)$name] = $generator;
            } catch (Throwable $e) {
                debugging("Code generator '{$name}' could not be loaded: " . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        return $this->generators;
    }
}

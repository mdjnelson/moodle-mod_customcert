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
 * Contract for certificate code generators with activity settings.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert\code;

use MoodleQuickForm;

/**
 * A code generator that is configured for each activity. Its configuration is an array of scalar values, which the
 * plugin stores as JSON with the activity and passes back in {@see generator_context::$config}.
 *
 * Setting names must use only a-z and 0-9, and start with a letter: a generator with other names is not used.
 *
 * The settings are part of the activity backup in full, even when user data is not included, so they must not hold
 * secrets or anything about a recipient.
 */
interface configurable_generator_interface extends generator_interface {
    /**
     * The configuration a new activity starts with, and the values used for any setting that is not stored.
     *
     * @return array Setting name => scalar value.
     */
    public function get_default_config(): array;

    /**
     * Adds the settings of the generator to the activity form. It is shown only while the generator is selected.
     *
     * Each field must be named with the prefix followed by the name of a setting from get_default_config(), and have
     * its type set. Its default is set from get_default_config(). Required rules should not be added, as the fields
     * of generators that are not selected are submitted empty: validate_config() is used instead.
     *
     * @param MoodleQuickForm $mform The activity form.
     * @param string $prefix The prefix of the field names.
     */
    public function add_config_fields(MoodleQuickForm $mform, string $prefix): void;

    /**
     * Validates submitted or stored settings.
     *
     * The values can come from a form, but also from a restored backup and from code that saves an activity without a
     * form, and then nothing has cleaned them by the type of a form field. They can be missing or of any type, so
     * every value must be validated here.
     *
     * @param array $config Setting name => value, cleaned by the form's field types when they came from a form.
     * @return array Setting name => error message, empty when valid.
     */
    public function validate_config(array $config): array;

    /**
     * Returns valid settings in the form they are stored in, with every setting present and typed.
     *
     * @param array $config Setting name => value that passed validate_config(). It is called with settings from any
     *     source, as for validate_config(), and must not assume more than that validation has passed.
     * @return array Setting name => scalar value.
     */
    public function normalise_config(array $config): array;
}

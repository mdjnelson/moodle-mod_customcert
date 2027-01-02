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
 * Contract for certificate code generators.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert\code;

/**
 * A certificate code generator, implemented by the class \customcertcode_NAME\generator of a customcertcode subplugin.
 *
 * A generator only proposes a candidate code. The certificate issue service owns everything else: it checks the
 * candidate, makes sure it is unused, retries a bounded number of times and stores it. Its output is never trusted.
 *
 * A candidate must be 1 to {@see \mod_customcert\service\certificate_issue_service::CODE_MAX_LENGTH} characters
 * long and use only the characters A-Z, a-z, 0-9, underscore and hyphen, as the verification page cleans the code
 * it is given with PARAM_ALPHANUMEXT. Anything else is discarded and another candidate is requested.
 *
 * Generators that need activity settings also implement {@see configurable_generator_interface}.
 */
interface generator_interface {
    /**
     * Returns a candidate code.
     *
     * When {@see generator_context::$preview} is true the code is only shown as a sample, for example in the template
     * editor, and is never stored. The generator must then have no side effects: it must not consume or increment
     * a counter, write to the database or a cache, or otherwise change state. Stateless generators can ignore the flag.
     *
     * The generator may be called several times for one issue, when a candidate is rejected or already in use,
     * so a stateful generator should expect that some values it returns are never stored.
     *
     * @param generator_context $context What to generate the code for, and the activity configuration.
     * @return string The candidate code.
     */
    public function generate(generator_context $context): string;
}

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
 * Context given to a certificate code generator.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert\code;

use stdClass;

/**
 * What a certificate code is generated for. It is read only.
 */
final class generator_context {
    /**
     * Constructor.
     *
     * @param stdClass|null $customcert The customcert activity record, including its course id, or null when the code
     *     is a preview for a template that does not belong to an activity.
     * @param stdClass|null $user The recipient, or null for a preview that has no recipient.
     * @param int $time The time of issue, or the current time for a preview.
     * @param bool $preview True when the code is only a sample and must not change any state.
     * @param array $config The activity configuration of the generator, with its defaults applied. Empty when the
     *     generator is not configurable.
     */
    public function __construct(
        /** @var stdClass|null The customcert activity record, or null. */
        public readonly ?stdClass $customcert,
        /** @var stdClass|null The recipient, or null. */
        public readonly ?stdClass $user,
        /** @var int The time of issue. */
        public readonly int $time,
        /** @var bool Whether the code is a sample that must not change any state. */
        public readonly bool $preview,
        /** @var array The validated activity configuration. */
        public readonly array $config = [],
    ) {
    }
}

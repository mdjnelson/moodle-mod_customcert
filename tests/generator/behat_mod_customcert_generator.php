<?php
// This file is part of the customcert module for Moodle - http://moodle.org/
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
 * Behat data generator for mod_customcert.
 *
 * @package mod_customcert
 * @category test
 * @copyright 2026 Mark Nelson <mdjnelson@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_customcert_generator extends behat_generator_base {
    /**
     * Get the list of creatable entities.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'issues' => [
                'singular' => 'issue',
                'datagenerator' => 'issue',
                'required' => ['activity', 'user'],
                'switchids' => ['activity' => 'cmid', 'user' => 'userid'],
            ],
        ];
    }
}

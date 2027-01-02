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
 * Strings for the customcertcode_prefixsuffix plugin.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['errorcodetoolong'] = 'The prefix, random characters and suffix together can be at most {$a} characters.';
$string['errorinvalidcharacters'] = 'Only letters A-Z and a-z, digits, underscores and hyphens can be used.';
$string['errorlengthinvalid'] = 'Enter a whole number.';
$string['errorlengthtooshort'] = 'There must be at least {$a} random characters.';
$string['length'] = 'Random characters';
$string['length_desc'] = 'The number of random characters between the prefix and suffix that new certificates start with. Leave blank for 10.';
$string['length_help'] = 'The number of random letters and digits between the prefix and the suffix. The prefix, random characters and suffix together can be at most 40 characters.';
$string['pluginname'] = 'Prefix, random characters and suffix';
$string['prefix'] = 'Prefix';
$string['prefix_desc'] = 'The text that the codes of new certificates start with. Letters A-Z and a-z, digits, underscores and hyphens can be used.';
$string['prefix_help'] = 'Text that each code starts with. Letters A-Z and a-z, digits, underscores and hyphens can be used. Leave empty for none.';
$string['privacy:metadata'] = 'The Prefix, random characters and suffix code generator does not store any personal data.';
$string['suffix'] = 'Suffix';
$string['suffix_desc'] = 'The text that the codes of new certificates end with. Letters A-Z and a-z, digits, underscores and hyphens can be used.';
$string['suffix_help'] = 'Text that each code ends with. Letters A-Z and a-z, digits, underscores and hyphens can be used. Leave empty for none.';

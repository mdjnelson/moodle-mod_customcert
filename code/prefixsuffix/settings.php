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
 * Site-wide defaults of the prefix and suffix code generator, which new activities start with.
 *
 * @package    customcertcode_prefixsuffix
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$settings->add(new \customcertcode_prefixsuffix\admin_setting_default(
    'customcertcode_prefixsuffix/prefix',
    get_string('prefix', 'customcertcode_prefixsuffix'),
    get_string('prefix_desc', 'customcertcode_prefixsuffix'),
    '',
    PARAM_ALPHANUMEXT
));

$settings->add(new \customcertcode_prefixsuffix\admin_setting_default(
    'customcertcode_prefixsuffix/suffix',
    get_string('suffix', 'customcertcode_prefixsuffix'),
    get_string('suffix_desc', 'customcertcode_prefixsuffix'),
    '',
    PARAM_ALPHANUMEXT
));

$settings->add(new \customcertcode_prefixsuffix\admin_setting_default(
    'customcertcode_prefixsuffix/length',
    get_string('length', 'customcertcode_prefixsuffix'),
    get_string('length_desc', 'customcertcode_prefixsuffix'),
    10,
    '/^\d*$/'
));

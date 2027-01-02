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
 * Code generator subplugin info class.
 *
 * @package   mod_customcert
 * @copyright 2026 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\plugininfo;

use admin_settingpage;
use core\plugininfo\base;
use mod_customcert\service\code_generator_registry;

/**
 * Code generator subplugin info class.
 *
 * @package   mod_customcert
 * @copyright 2026 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class customcertcode extends base {
    /**
     * The bundled generators cannot be uninstalled, so that one is always available. Any other can be: the activities
     * that selected it use the site default afterwards, and the codes already issued are not affected.
     *
     * @return bool
     */
    #[\Override]
    public function is_uninstall_allowed(): bool {
        return !in_array($this->name, code_generator_registry::BUNDLED, true);
    }

    #[\Override]
    public function load_settings(\part_of_admin_tree $adminroot, $parentnodename, $hassiteconfig): void {
        global $CFG, $USER, $DB, $OUTPUT, $PAGE;
        $ADMIN = $adminroot;
        $plugininfo = $this;

        if (!$this->is_installed_and_upgraded() || !$hassiteconfig || !file_exists($this->full_path('settings.php'))) {
            return;
        }

        $settings = new admin_settingpage($this->get_settings_section_name(), $this->displayname, 'moodle/site:config', false);

        include($this->full_path('settings.php'));
        $ADMIN->add($parentnodename, $settings);
    }

    #[\Override]
    public function get_settings_section_name(): ?string {
        if (file_exists($this->full_path('settings.php'))) {
            return 'customcertcode_' . $this->name;
        }

        return null;
    }
}

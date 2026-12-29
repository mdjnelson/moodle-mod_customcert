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
 * Provides useful functions related to setting up the page.
 *
 * @package    mod_customcert
 * @copyright  2016 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

use context;
use moodle_url;
use navigation_node;

/**
 * Class helper.
 *
 * Provides useful functions.
 *
 * @package    mod_customcert
 * @copyright  2016 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_helper {
    /**
     * Sets up the page variables.
     *
     * @param moodle_url $pageurl
     * @param context $context
     * @param string $title the page title
     * @param bool $managing False for public pages, which must not use the template management layout and navigation.
     */
    public static function page_setup(moodle_url $pageurl, context $context, string $title, bool $managing = true): void {
        global $COURSE, $PAGE, $SITE;

        $PAGE->set_url($pageurl);
        $PAGE->set_context($context);
        $PAGE->set_title(format_string($title));

        // If we are in the system context then we are managing templates, and we want to show that in the navigation.
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $PAGE->set_heading($SITE->fullname);

            if ($managing) {
                $PAGE->set_pagelayout('admin');

                $urloverride = new moodle_url('/admin/settings.php?section=modsettingcustomcert');
                navigation_node::override_active_url($urloverride);
            } else {
                $PAGE->set_pagelayout('standard');
            }
        } else {
            $PAGE->set_heading(format_string($COURSE->fullname));
        }
    }
}

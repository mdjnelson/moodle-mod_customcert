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

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use context_module;
use context_system;
use moodle_page;
use moodle_url;
use navigation_node;
use ReflectionClass;

/**
 * Tests for the page_helper.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\page_helper::class)]
final class page_helper_test extends advanced_testcase {
    /**
     * Get the URL that the navigation treats as active in place of the page URL.
     *
     * @return string|null
     */
    private function get_active_url_override(): ?string {
        $url = (new ReflectionClass(navigation_node::class))->getStaticPropertyValue('fullmeurl', null);

        return $url ? $url->out_as_local_url(false) : null;
    }

    /**
     * The system context page is a template management page by default, as it is for the other callers.
     */
    public function test_system_context_manages_templates_by_default(): void {
        global $PAGE, $SITE;

        $this->resetAfterTest();
        $PAGE = new moodle_page();

        page_helper::page_setup(
            new moodle_url('/mod/customcert/manage_templates.php'),
            context_system::instance(),
            'Templates'
        );

        $this->assertSame('admin', $PAGE->pagelayout);
        $this->assertSame($SITE->fullname, $PAGE->heading);
        $this->assertSame('/admin/settings.php?section=modsettingcustomcert', $this->get_active_url_override());
    }

    /**
     * A public page in the system context does not get the layout or navigation of template management.
     */
    public function test_system_context_public_page_does_not_manage_templates(): void {
        global $PAGE, $SITE;

        $this->resetAfterTest();
        $PAGE = new moodle_page();

        page_helper::page_setup(
            new moodle_url('/mod/customcert/verify_certificate.php'),
            context_system::instance(),
            $SITE->fullname,
            false
        );

        $this->assertSame('standard', $PAGE->pagelayout);
        $this->assertSame($SITE->fullname, $PAGE->heading);
        $this->assertNull($this->get_active_url_override());
    }

    /**
     * The module context keeps the layout it already has, whether or not the page is for managing templates.
     */
    public function test_module_context_is_unchanged(): void {
        global $PAGE;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $context = context_module::instance($customcert->cmid);

        foreach ([true, false] as $managing) {
            foreach (['base', 'incourse'] as $layout) {
                $PAGE = new moodle_page();
                $PAGE->set_course($course);
                $PAGE->set_pagelayout($layout);

                page_helper::page_setup(new moodle_url('/mod/customcert/view.php'), $context, 'Certificate', $managing);

                $this->assertSame($context->id, $PAGE->context->id);
                $this->assertSame($course->fullname, $PAGE->heading);
                $this->assertSame($layout, $PAGE->pagelayout);
                $this->assertNull($this->get_active_url_override());
            }
        }
    }
}

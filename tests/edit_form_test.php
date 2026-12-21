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

namespace mod_customcert;

use advanced_testcase;

/**
 * Tests for the certificate layout form.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(edit_form::class)]
final class edit_form_test extends advanced_testcase {
    /**
     * Render the layout form.
     *
     * @param array $customdata Form custom data.
     * @return string
     */
    private function render_form(array $customdata): string {
        global $PAGE;

        $PAGE->set_url('/mod/customcert/edit.php');

        return (new edit_form(null, $customdata))->render();
    }

    /**
     * Create a certificate whose single page holds the given number of elements.
     *
     * @param int $numelements Number of elements on the page.
     * @return array The template id and the page id.
     */
    private function create_template_with_page(int $numelements): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $templateid = (int)$DB->get_field('customcert', 'templateid', ['id' => $customcert->id], MUST_EXIST);
        $pageid = (int)$DB->insert_record('customcert_pages', (object)[
            'templateid' => $templateid,
            'width' => 210,
            'height' => 297,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        for ($i = 1; $i <= $numelements; $i++) {
            $DB->insert_record('customcert_elements', (object)[
                'pageid' => $pageid,
                'element' => 'text',
                'name' => 'Element ' . $i,
                'refpoint' => 0,
                'alignment' => 'L',
                'data' => json_encode(['text' => 'Text']),
                'sequence' => $i,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        return [$templateid, $pageid];
    }

    /**
     * An empty page links to the reposition editor, which is where its first element can be added.
     */
    public function test_empty_page_links_to_reposition_editor(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$templateid, $pageid] = $this->create_template_with_page(0);

        $html = $this->render_form(['tid' => $templateid]);

        $this->assertStringContainsString('/mod/customcert/rearrange.php?pid=' . $pageid, $html);
        $this->assertStringNotContainsString('elementstable', $html);
    }

    /**
     * A page with elements keeps its element table and the link to the reposition editor.
     */
    public function test_page_with_elements_keeps_table_and_link(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$templateid, $pageid] = $this->create_template_with_page(2);

        $html = $this->render_form(['tid' => $templateid]);

        $this->assertStringContainsString('/mod/customcert/rearrange.php?pid=' . $pageid, $html);
        $this->assertStringContainsString('elementstable', $html);
        $this->assertStringContainsString('Element 2', $html);
    }

    /**
     * A template that has not been saved has no page to reposition, so no link is offered.
     */
    public function test_new_template_has_no_reposition_link(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->render_form([]);

        $this->assertStringNotContainsString('rearrange.php', $html);
    }
}

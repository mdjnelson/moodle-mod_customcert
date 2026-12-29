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
use context_module;
use mod_customcert\callback\ajax_callbacks;

/**
 * Tests for the data the reposition editor relies on when an element is saved with Save and continue.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\external::class, 'save_element')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\ajax_callbacks::class, 'output_fragment_editelement')]
final class save_and_continue_test extends advanced_testcase {
    /**
     * An upload saved from the edit form is stored, and the reloaded form offers it for selection.
     */
    public function test_saved_upload_is_offered_by_the_reloaded_form(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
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
        $elementid = (int)$DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'name' => 'Logo',
            'element' => 'image',
            'data' => null,
            'posx' => 0,
            'posy' => 0,
            'refpoint' => 1,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->setUser($teacher);

        $args = [
            'templateid' => $templateid,
            'elementid' => $elementid,
            'context' => context_module::instance($customcert->cmid),
        ];
        $before = ajax_callbacks::output_fragment_editelement($args);
        $this->assertStringContainsString('id_saveandcontinue', $before);
        $this->assertStringNotContainsString('logo.png', $before);

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($teacher->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'logo.png',
        ], base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));

        external::save_element($templateid, $elementid, [
            ['name' => 'name', 'value' => 'Logo'],
            ['name' => 'customcertimage', 'value' => (string)$draftid],
        ]);

        $this->assertSame(
            1,
            $DB->count_records_select(
                'files',
                "component = 'mod_customcert' AND filearea = 'image' AND filename = 'logo.png'"
            )
        );
        $after = ajax_callbacks::output_fragment_editelement($args);
        $this->assertStringContainsString('logo.png', $after);
        $this->assertSame(1, $DB->count_records('customcert_elements', ['pageid' => $pageid]));
    }
}

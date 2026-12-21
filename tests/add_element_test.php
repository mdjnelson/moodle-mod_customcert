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
use core_external\external_api;
use invalid_parameter_exception;
use moodle_exception;
use mod_customcert\callback\ajax_callbacks;
use mod_customcert\event\element_created;
use mod_customcert\event\template_updated;
use stdClass;

/**
 * Tests for adding an element from the reposition elements page.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\external::class, 'add_element')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\ajax_callbacks::class, 'output_fragment_addelement')]
final class add_element_test extends advanced_testcase {
    /** @var stdClass Course the teacher can manage. */
    private stdClass $coursea;

    /** @var stdClass Course the teacher has no access to. */
    private stdClass $courseb;

    /** @var stdClass The teacher, enrolled in course A only. */
    private stdClass $teacher;

    /** @var int Template id of the certificate in course A. */
    private int $templateid;

    /** @var int Page id of the certificate in course A. */
    private int $pageid;

    /** @var int Template id of the certificate in course B. */
    private int $foreigntemplateid;

    /** @var int Page id of the certificate in course B. */
    private int $foreignpageid;

    /**
     * Create two certificates, each with one empty page, and a teacher who can manage only the first.
     */
    #[\Override]
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();

        $this->coursea = $this->getDataGenerator()->create_course();
        $this->courseb = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->coursea, 'editingteacher');

        $customcerta = $this->getDataGenerator()->create_module('customcert', ['course' => $this->coursea->id]);
        $this->templateid = (int)$DB->get_field('customcert', 'templateid', ['id' => $customcerta->id], MUST_EXIST);
        $this->pageid = $this->create_page($this->templateid);

        $customcertb = $this->getDataGenerator()->create_module('customcert', ['course' => $this->courseb->id]);
        $this->foreigntemplateid = (int)$DB->get_field('customcert', 'templateid', ['id' => $customcertb->id], MUST_EXIST);
        $this->foreignpageid = $this->create_page($this->foreigntemplateid);

        $this->setUser($this->teacher);
    }

    /**
     * Insert an empty page into a template.
     *
     * @param int $templateid Template id.
     * @return int Page id.
     */
    private function create_page(int $templateid): int {
        global $DB;

        return (int)$DB->insert_record('customcert_pages', (object)[
            'templateid' => $templateid,
            'width' => 210,
            'height' => 297,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Insert an element directly into a page.
     *
     * @param int $pageid Page id.
     * @param int $sequence Sequence.
     * @return int Element id.
     */
    private function create_element(int $pageid, int $sequence): int {
        global $DB;

        return (int)$DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'element' => 'text',
            'name' => 'Existing',
            'posx' => 5,
            'posy' => 6,
            'refpoint' => 0,
            'alignment' => 'L',
            'data' => json_encode(['text' => 'Existing text']),
            'sequence' => $sequence,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Convert a map of field name to value into the web service structure.
     *
     * @param array $values Map of field name to value.
     * @return array
     */
    private function values(array $values): array {
        $result = [];
        foreach ($values as $name => $value) {
            $result[] = ['name' => $name, 'value' => (string)$value];
        }

        return $result;
    }

    /**
     * Add a text element through the web service and validate the returned structure.
     *
     * @param array $values Map of field name to value.
     * @param int|null $pageid Page id, defaulting to the course A page.
     * @param int|null $templateid Template id, defaulting to the course A template.
     * @return array Web service result.
     */
    private function add_text(array $values, ?int $pageid = null, ?int $templateid = null): array {
        $result = external::add_element(
            $templateid ?? $this->templateid,
            $pageid ?? $this->pageid,
            'text',
            $this->values($values)
        );

        return external_api::clean_returnvalue(external::add_element_returns(), $result);
    }

    /**
     * Count the elements stored for a page.
     *
     * @param int $pageid Page id.
     * @return int
     */
    private function count_elements(int $pageid): int {
        global $DB;

        return $DB->count_records('customcert_elements', ['pageid' => $pageid]);
    }

    /**
     * Adding to an empty page stores the element with the validated values and returns what was persisted.
     */
    public function test_add_element_to_empty_page(): void {
        global $DB;

        $result = $this->add_text(['name' => 'Heading', 'text' => 'Hello', 'colour' => '#ff0000', 'alignment' => 'C']);

        $record = $DB->get_record('customcert_elements', ['id' => $result['id']], '*', MUST_EXIST);
        $this->assertSame($this->pageid, (int)$record->pageid);
        $this->assertSame('text', $record->element);
        $this->assertSame('Heading', $record->name);
        $this->assertSame(1, (int)$record->sequence);
        $this->assertSame('Hello', json_decode($record->data, true)['text']);
        $this->assertSame('#ff0000', json_decode($record->data, true)['colour']);

        $this->assertSame('Heading', $result['name']);
        $this->assertSame('C', $result['alignment']);
        $this->assertSame((int)($record->posx ?? 0), $result['posx']);
        $this->assertSame((int)($record->posy ?? 0), $result['posy']);
        $this->assertSame((int)($record->refpoint ?? 0), $result['refpoint']);
        $this->assertStringContainsString('Hello', $result['html']);
    }

    /**
     * The new element goes after the existing ones, as in the template editor, and they are untouched.
     */
    public function test_add_element_is_appended_using_existing_sequence_rules(): void {
        global $DB;

        $first = $this->create_element($this->pageid, 1);
        $second = $this->create_element($this->pageid, 2);

        $result = $this->add_text(['name' => 'Third', 'text' => 'Third text']);

        $this->assertSame(3, (int)$DB->get_field('customcert_elements', 'sequence', ['id' => $result['id']]));
        $this->assertSame(1, (int)$DB->get_field('customcert_elements', 'sequence', ['id' => $first]));
        $this->assertSame(2, (int)$DB->get_field('customcert_elements', 'sequence', ['id' => $second]));
        $this->assertSame('Existing', $DB->get_field('customcert_elements', 'name', ['id' => $first]));
        $this->assertSame(3, $this->count_elements($this->pageid));
    }

    /**
     * Positions typed into the form are stored when the position fields are shown, and reported back.
     */
    public function test_add_element_stores_form_position(): void {
        set_config('showposxy', 1, 'customcert');

        $result = $this->add_text(['name' => 'Positioned', 'text' => 'Text', 'posx' => 40, 'posy' => 55]);

        $this->assertSame(40, $result['posx']);
        $this->assertSame(55, $result['posy']);
    }

    /**
     * Creation fires the same events as the add path of the element form.
     */
    public function test_add_element_triggers_events(): void {
        $sink = $this->redirectEvents();

        $result = $this->add_text(['name' => 'Evented', 'text' => 'Text']);

        $events = $sink->get_events();
        $sink->close();
        $created = array_values(array_filter($events, static fn($event) => $event instanceof element_created));
        $updated = array_values(array_filter($events, static fn($event) => $event instanceof template_updated));
        $this->assertCount(1, $created);
        $this->assertSame($result['id'], (int)$created[0]->objectid);
        $this->assertCount(1, $updated);
        $this->assertSame($this->templateid, (int)$updated[0]->objectid);
    }

    /**
     * A page from another template cannot be targeted, even when the template is authorised.
     */
    public function test_add_element_rejects_page_of_another_template(): void {
        try {
            $this->add_text(['name' => 'Wrong page', 'text' => 'Text'], $this->foreignpageid);
            $this->fail('A page of another template must be rejected');
        } catch (moodle_exception $e) {
            $this->assertSame(0, $this->count_elements($this->foreignpageid));
            $this->assertSame(0, $this->count_elements($this->pageid));
        }
    }

    /**
     * A teacher cannot add to a template they cannot manage.
     */
    public function test_add_element_rejects_unauthorised_template(): void {
        try {
            $this->add_text(['name' => 'Foreign', 'text' => 'Text'], $this->foreignpageid, $this->foreigntemplateid);
            $this->fail('A template the user cannot manage must be rejected');
        } catch (moodle_exception $e) {
            $this->assertSame(0, $this->count_elements($this->foreignpageid));
        }
    }

    /**
     * Users who can view the certificate but not manage it cannot add elements.
     */
    public function test_add_element_requires_manage_capability(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->coursea, 'student');
        $this->setUser($student);

        try {
            $this->add_text(['name' => 'Student', 'text' => 'Text']);
            $this->fail('Users without mod/customcert:manage must be rejected');
        } catch (moodle_exception $e) {
            $this->assertInstanceOf(\required_capability_exception::class, $e);
        }
        $this->assertSame(0, $this->count_elements($this->pageid));
    }

    /**
     * Unknown and non-addable element types are rejected.
     *
     * @param string $type Element type.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_type_provider')]
    public function test_add_element_rejects_invalid_type(string $type): void {
        try {
            external::add_element($this->templateid, $this->pageid, $type, $this->values(['name' => 'Bad']));
            $this->fail('An invalid element type must be rejected');
        } catch (invalid_parameter_exception $e) {
            $this->assertSame(0, $this->count_elements($this->pageid));
        }
    }

    /**
     * Provides invalid element types.
     *
     * @return array
     */
    public static function invalid_type_provider(): array {
        return [
            'unknown type' => ['doesnotexist'],
            'path-like type' => ['..text'],
            'empty type' => [''],
        ];
    }

    /**
     * Identity fields supplied with the form values cannot override the authorised page and type.
     */
    public function test_add_element_rejects_protected_fields(): void {
        foreach (['id', 'pageid', 'element', 'sequence', 'timecreated', 'timemodified'] as $field) {
            try {
                $this->add_text(['name' => 'Protected', 'text' => 'Text', $field => $this->foreignpageid]);
                $this->fail("Field {$field} must be rejected");
            } catch (invalid_parameter_exception $e) {
                $this->assertSame(0, $this->count_elements($this->pageid));
                $this->assertSame(0, $this->count_elements($this->foreignpageid));
            }
        }
    }

    /**
     * Values failing the element form validation create nothing, so a retry cannot leave a duplicate behind.
     */
    public function test_add_element_rejects_invalid_form_values(): void {
        try {
            $this->add_text(['name' => 'Invalid', 'text' => 'Text', 'colour' => 'not-a-colour']);
            $this->fail('Invalid form values must be rejected');
        } catch (invalid_parameter_exception $e) {
            $this->assertSame(0, $this->count_elements($this->pageid));
        }

        // The same request with valid values then creates exactly one element.
        $this->add_text(['name' => 'Valid', 'text' => 'Text', 'colour' => '#00ff00']);
        $this->assertSame(1, $this->count_elements($this->pageid));
    }

    /**
     * Observer that leaves the request without a course, so the course field preview cannot be rendered.
     */
    public static function remove_course(): void {
        global $COURSE;

        $COURSE = null;
    }

    /**
     * If the preview cannot be rendered nothing is persisted, so a retry does not create a duplicate.
     */
    public function test_add_element_persists_nothing_when_the_preview_fails(): void {
        global $COURSE;

        // Some databases run each test in a transaction, which would swallow the rollback below.
        $this->preventResetByRollback();

        // The observer runs after the element is inserted and before its preview is rendered.
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => template_updated::class,
            'callback' => [self::class, 'remove_course'],
            'internal' => true,
            'priority' => 0,
        ]]);
        $course = $COURSE;
        try {
            external::add_element($this->templateid, $this->pageid, 'coursefield', $this->values([
                'name' => 'Course field',
                'coursefield' => 'shortname',
            ]));
            $this->fail('A failing preview must fail the request');
        } catch (\TypeError $e) {
            $this->assertStringContainsString('stdClass', $e->getMessage());
        } finally {
            $COURSE = $course;
            \core\event\manager::phpunit_reset();
        }

        $this->assertSame(0, $this->count_elements($this->pageid));
    }

    /**
     * Observer that removes the element just created, so reading it back fails.
     *
     * @param element_created $event The event.
     */
    public static function delete_created_element(element_created $event): void {
        global $DB;

        $DB->delete_records('customcert_elements', ['id' => $event->objectid]);
    }

    /**
     * Create a draft area holding an image for the current user.
     *
     * @param string $filename File name.
     * @return int Draft item id.
     */
    private function create_draft_image(string $filename): int {
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($this->teacher->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));

        return $draftid;
    }

    /**
     * Names of the image files stored for the plugin.
     *
     * @return string[]
     */
    private function get_stored_image_names(): array {
        global $DB;

        return array_values($DB->get_fieldset_select(
            'files',
            'filename',
            "component = 'mod_customcert' AND filearea = 'image' AND filename <> '.'"
        ));
    }

    /**
     * Uploaded files are stored with the element, and rolled back with it when creation fails afterwards.
     */
    public function test_add_element_keeps_no_uploaded_files_when_creation_fails(): void {
        // Some databases run each test in a transaction, which would swallow the rollback below.
        $this->preventResetByRollback();

        external::add_element($this->templateid, $this->pageid, 'image', $this->values([
            'name' => 'Logo',
            'customcertimage' => $this->create_draft_image('first.png'),
        ]));
        $this->assertSame(['first.png'], $this->get_stored_image_names());

        \core\event\manager::phpunit_replace_observers([[
            'eventname' => element_created::class,
            'callback' => [self::class, 'delete_created_element'],
            'internal' => true,
            'priority' => 0,
        ]]);
        try {
            external::add_element($this->templateid, $this->pageid, 'image', $this->values([
                'name' => 'Second logo',
                'customcertimage' => $this->create_draft_image('second.png'),
            ]));
            $this->fail('A failure after the element was created must fail the request');
        } catch (\dml_missing_record_exception $e) {
            $this->assertInstanceOf(moodle_exception::class, $e);
        } finally {
            \core\event\manager::phpunit_reset();
        }

        // The upload of the failed request is rolled back with the element, and the existing file is untouched.
        $this->assertSame(1, $this->count_elements($this->pageid));
        $this->assertSame(['first.png'], $this->get_stored_image_names());
    }

    /**
     * Uploading an image while adding stores the file, and the next edit can select it, so no second upload is needed.
     */
    public function test_add_element_image_upload_can_be_selected_on_the_next_edit(): void {
        global $DB;

        $result = external::add_element($this->templateid, $this->pageid, 'image', $this->values([
            'name' => 'Logo',
            'customcertimage' => $this->create_draft_image('logo.png'),
        ]));
        $this->assertSame(['logo.png'], $this->get_stored_image_names());

        // The upload is offered by the image select of the edit form, which is how it gets attached to the element.
        $fileid = (int)$DB->get_field_select(
            'files',
            'id',
            "component = 'mod_customcert' AND filearea = 'image' AND filename = 'logo.png'"
        );
        $this->assertArrayHasKey($fileid, \customcertelement_image\element::get_images());

        external::save_element($this->templateid, $result['id'], $this->values(['name' => 'Logo', 'fileid' => $fileid]));

        $data = json_decode($DB->get_field('customcert_elements', 'data', ['id' => $result['id']]), true);
        $this->assertSame('logo.png', $data['filename']);
        $this->assertSame('image', $data['filearea']);
        $this->assertSame(1, $this->count_elements($this->pageid));
    }

    /**
     * Both uploads of a digital signature element are stored when it is added.
     */
    public function test_add_element_digitalsignature_stores_both_uploads(): void {
        global $DB;

        $signaturedraftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($this->teacher->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $signaturedraftid,
            'filepath' => '/',
            'filename' => 'signer.crt',
        ], 'certificate');

        $result = external::add_element($this->templateid, $this->pageid, 'digitalsignature', $this->values([
            'name' => 'Signature',
            'customcertimage' => $this->create_draft_image('stamp.png'),
            'digitalsignature' => $signaturedraftid,
        ]));

        $this->assertSame(['stamp.png'], $this->get_stored_image_names());
        $this->assertSame(
            ['signer.crt'],
            array_values($DB->get_fieldset_select(
                'files',
                'filename',
                "component = 'mod_customcert' AND filearea = 'signature' AND filename <> '.'"
            ))
        );
        $this->assertSame(1, $this->count_elements($this->pageid));
        $this->assertSame('digitalsignature', $DB->get_field('customcert_elements', 'element', ['id' => $result['id']]));
    }

    /**
     * Element types with uploads get their file manager, with its own draft area, from the fragment.
     *
     * @param string $type Element type.
     * @param string[] $fields Names of the draft area fields of the form.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('upload_element_provider')]
    public function test_addelement_fragment_renders_file_managers(string $type, array $fields): void {
        $html = ajax_callbacks::output_fragment_addelement($this->fragment_args(['element' => $type]));

        foreach ($fields as $field) {
            $this->assertMatchesRegularExpression(
                '/<input[^>]*value="\d+"[^>]*name="' . $field . '"[^>]*type="hidden"/',
                $html
            );
        }
        $this->assertStringContainsString('fp-', $html);
    }

    /**
     * Element types that upload files, with the draft area fields of their forms.
     *
     * @return array
     */
    public static function upload_element_provider(): array {
        return [
            'image' => ['image', ['customcertimage']],
            'background image' => ['bgimage', ['customcertimage']],
            'digital signature' => ['digitalsignature', ['customcertimage', 'digitalsignature']],
        ];
    }

    /**
     * Element names with digits and underscores, as third-party plugins may use, pass parameter validation and
     * are then checked against the available element types.
     */
    public function test_add_element_accepts_plugin_style_type_names_for_validation(): void {
        try {
            external::add_element($this->templateid, $this->pageid, 'third_party2', $this->values(['name' => 'Third']));
            $this->fail('An unavailable element type must be rejected');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('Invalid element type', $e->getMessage());
        }
        $this->assertSame(0, $this->count_elements($this->pageid));
    }

    /**
     * The add element form fragment renders the form for an addable type on an authorised page.
     */
    public function test_addelement_fragment_renders_form(): void {
        $html = mod_customcert_output_fragment_addelement($this->fragment_args());

        $this->assertStringContainsString('editelementform', $html);
        $this->assertStringContainsString('name="text"', $html);
        $this->assertSame(0, $this->count_elements($this->pageid));
    }

    /**
     * Build the arguments the fragment loader supplies.
     *
     * @param array $overrides Values replacing the defaults.
     * @return array
     */
    private function fragment_args(array $overrides = []): array {
        $cm = get_coursemodule_from_instance(
            'customcert',
            $this->get_instance_id($this->templateid),
            $this->coursea->id,
            false,
            MUST_EXIST
        );

        return $overrides + [
            'templateid' => $this->templateid,
            'pageid' => $this->pageid,
            'element' => 'text',
            'context' => context_module::instance($cm->id),
        ];
    }

    /**
     * Find the certificate instance id for a template.
     *
     * @param int $templateid Template id.
     * @return int
     */
    private function get_instance_id(int $templateid): int {
        global $DB;

        return (int)$DB->get_field('customcert', 'id', ['templateid' => $templateid], MUST_EXIST);
    }

    /**
     * The fragment rejects a page of another template.
     */
    public function test_addelement_fragment_rejects_page_of_another_template(): void {
        $this->expectException(moodle_exception::class);
        ajax_callbacks::output_fragment_addelement($this->fragment_args(['pageid' => $this->foreignpageid]));
    }

    /**
     * The fragment rejects a template that is not in the fragment context.
     */
    public function test_addelement_fragment_rejects_template_outside_context(): void {
        $this->expectException(moodle_exception::class);
        ajax_callbacks::output_fragment_addelement($this->fragment_args([
            'templateid' => $this->foreigntemplateid,
            'pageid' => $this->foreignpageid,
        ]));
    }

    /**
     * The fragment rejects element types that cannot be added.
     */
    public function test_addelement_fragment_rejects_invalid_type(): void {
        $this->expectException(invalid_parameter_exception::class);
        ajax_callbacks::output_fragment_addelement($this->fragment_args(['element' => 'doesnotexist']));
    }

    /**
     * The fragment rejects a missing required argument as an invalid parameter.
     *
     * @param string $argument Name of the argument to remove.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missing_fragment_argument_provider')]
    public function test_addelement_fragment_rejects_missing_argument(string $argument): void {
        $args = $this->fragment_args();
        unset($args[$argument]);

        $this->expectException(invalid_parameter_exception::class);
        $this->expectExceptionMessage($argument);
        ajax_callbacks::output_fragment_addelement($args);
    }

    /**
     * Required fragment arguments.
     *
     * @return array
     */
    public static function missing_fragment_argument_provider(): array {
        return [
            'templateid' => ['templateid'],
            'pageid' => ['pageid'],
            'element' => ['element'],
        ];
    }

    /**
     * The fragment requires the manage capability.
     */
    public function test_addelement_fragment_requires_manage_capability(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->coursea, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        ajax_callbacks::output_fragment_addelement($this->fragment_args());
    }
}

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
 * Unit tests for the element repository.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2025 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

use context_course;
use mod_customcert\service\element_factory;
use mod_customcert\service\element_registry;
use mod_customcert\service\element_repository;
use mod_customcert\service\page_repository;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use advanced_testcase;
use mod_customcert\event\element_deleted;

/**
 * Tests for element_repository list behaviour and ordering.
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'list_by_page')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'update_position')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'update_name')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'delete')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'get_template_id_for_element')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'get_for_template_or_fail')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_repository::class, 'delete_by_id')]
#[\PHPUnit\Framework\Attributes\CoversMethod(element_repository::class, 'exists_of_type_for_certificate')]
#[\PHPUnit\Framework\Attributes\CoversMethod(element_repository::class, 'find_first_of_type_for_certificate')]
final class element_repository_test extends advanced_testcase {
    /**
     * Repository under test.
     *
     * @var element_repository
     */
    private element_repository $repo;

    /**
     * Template repository for setup.
     *
     * @var template_repository
     */
    private template_repository $trepo;

    /**
     * Page repository for setup.
     *
     * @var page_repository
     */
    private page_repository $prepo;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        $registry = new element_registry();
        $factory = new element_factory($registry);
        $this->repo = new element_repository($factory);
        $this->trepo = new template_repository();
        $this->prepo = new page_repository();
    }

    /**
     * Ensures list_by_page orders by sequence then id.
     */
    public function test_list_by_page_orders_by_sequence_then_id(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);

        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);

        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);

        $now = time();
        // Sequences 2,2,1 to verify sequence ASC then id ASC tie-breaker.
        $e1 = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'First',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 2,
            'timecreated' => $now,
            'timemodified' => $now,
        ], true);
        $e2 = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'Second',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 2,
            'timecreated' => $now,
            'timemodified' => $now,
        ], true);
        $e3 = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'Third',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ], true);

        $records = array_values($this->repo->list_by_page($pageid));
        $this->assertCount(3, $records);
        $this->assertSame([$e3, $e1, $e2], array_map(static fn($r) => (int) $r->id, $records));
    }

    /**
     * Ensures list_by_page filters to the given page.
     */
    public function test_list_by_page_filters_by_pageid(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);

        $templateid = $this->trepo->create((object) [
            'name' => 'T2',
            'contextid' => $context->id,
        ]);

        $page1 = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);
        $page2 = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 2,
        ]);

        $now = time();
        $DB->insert_record('customcert_elements', (object) [
            'pageid' => $page1,
            'name' => 'On page1',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $otherid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $page2,
            'name' => 'On page2',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ], true);

        $records = array_values($this->repo->list_by_page($page1));
        $this->assertCount(1, $records);
        $this->assertSame([$page1], [(int) $records[0]->pageid]);
        $this->assertNotSame($otherid, (int) $records[0]->id);
    }

    /**
     * Ensures update_position() persists the new coordinates.
     */
    public function test_update_position_persists_coordinates(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);

        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);

        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);

        $now = time();
        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'Pos test',
            'element' => 'text',
            'data' => null,
            'posx' => 10,
            'posy' => 20,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ], true);

        $this->repo->update_position($elementid, 55, 77, $context->id);

        $record = $DB->get_record('customcert_elements', ['id' => $elementid], '*', MUST_EXIST);
        $this->assertSame(55, (int) $record->posx);
        $this->assertSame(77, (int) $record->posy);
    }

    /**
     * Ensures update_name() persists the new name.
     */
    public function test_update_name_persists_name(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);

        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);

        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);

        $now = time();
        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'Old name',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ], true);

        $this->repo->update_name($elementid, 'New name', $context->id);

        $record = $DB->get_record('customcert_elements', ['id' => $elementid], '*', MUST_EXIST);
        $this->assertSame('New name', $record->name);
    }

    /**
     * Ensures delete() removes the DB record and fires element_deleted event.
     */
    public function test_delete_removes_record_and_fires_event(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);

        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);

        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);

        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'To delete',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $repo = new element_repository(element_factory::build_with_defaults());
        $element = $repo->load_by_page_id($pageid)[0];

        $sink = $this->redirectEvents();
        $result = $this->repo->delete($element);
        $events = $sink->get_events();
        $sink->close();

        $this->assertTrue($result);
        $this->assertFalse($DB->record_exists('customcert_elements', ['id' => $elementid]));

        $eventclasses = array_map(fn($e) => get_class($e), $events);
        $this->assertContains(element_deleted::class, $eventclasses);
    }

    /**
     * Ensures get_template_id_for_element returns the owning templateid.
     */
    public function test_get_template_id_for_element_returns_templateid(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);
        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);
        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);
        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'E',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $result = $this->repo->get_template_id_for_element($elementid);
        $this->assertSame($templateid, $result);
    }

    /**
     * Ensures get_template_id_for_element returns null for a non-existent element.
     */
    public function test_get_template_id_for_element_returns_null_for_missing(): void {
        $result = $this->repo->get_template_id_for_element(999999);
        $this->assertNull($result);
    }

    /**
     * Ensures get_for_template_or_fail returns the element when it belongs to the template.
     */
    public function test_get_for_template_or_fail_returns_element_for_correct_template(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);
        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);
        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);
        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'E',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $record = $this->repo->get_for_template_or_fail($templateid, $elementid);
        $this->assertSame($elementid, (int) $record->id);
    }

    /**
     * Ensures get_for_template_or_fail throws when the element belongs to a different template.
     */
    public function test_get_for_template_or_fail_throws_for_mismatched_template(): void {
        global $DB;
        $generator = $this->getDataGenerator();

        // Two separate courses model the cross-course tamper scenario.
        $coursea = $generator->create_course();
        $contexta = context_course::instance($coursea->id);
        $courseb = $generator->create_course();
        $contextb = context_course::instance($courseb->id);

        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $contexta->id,
        ]);
        $othertemplateid = $this->trepo->create((object) [
            'name' => 'Other',
            'contextid' => $contextb->id,
        ]);
        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);
        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'E',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $this->expectException(\dml_missing_record_exception::class);
        $this->repo->get_for_template_or_fail($othertemplateid, $elementid);
    }

    /**
     * Ensures delete_by_id removes the DB record without firing an event.
     */
    public function test_delete_by_id_removes_record(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);
        $templateid = $this->trepo->create((object) [
            'name' => 'T',
            'contextid' => $context->id,
        ]);
        $pageid = $this->prepo->create((object) [
            'templateid' => $templateid,
            'width' => 800,
            'height' => 600,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
        ]);
        $elementid = $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'name' => 'To delete by id',
            'element' => 'text',
            'data' => null,
            'posx' => null,
            'posy' => null,
            'refpoint' => null,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $sink = $this->redirectEvents();
        $this->repo->delete_by_id($elementid);
        $events = $sink->get_events();
        $sink->close();
        $this->assertFalse($DB->record_exists('customcert_elements', ['id' => $elementid]));
        $eventclasses = array_map(fn($e) => get_class($e), $events);
        $this->assertNotContains(element_deleted::class, $eventclasses);
    }

    /**
     * Ensures elements of a type are found on a certificate's template only.
     */
    public function test_exists_and_find_first_of_type_for_certificate(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $othercert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page(
            template::from_record($this->trepo->get_by_id_or_fail((int)$customcert->templateid))
        );
        $otherpageid = $templateservice->add_page(
            template::from_record($this->trepo->get_by_id_or_fail((int)$othercert->templateid))
        );

        $DB->insert_record('customcert_elements', (object)['pageid' => $pageid, 'name' => 'Text', 'element' => 'text']);
        $DB->insert_record('customcert_elements', (object)['pageid' => $otherpageid, 'name' => 'Expiry', 'element' => 'expiry']);

        $this->assertFalse($this->repo->exists_of_type_for_certificate((int)$customcert->id, 'expiry'));
        $this->assertNull($this->repo->find_first_of_type_for_certificate((int)$customcert->id, 'expiry'));

        $expiryid = $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'name' => 'Expiry',
            'element' => 'expiry',
        ]);

        $this->assertTrue($this->repo->exists_of_type_for_certificate((int)$customcert->id, 'expiry'));
        $record = $this->repo->find_first_of_type_for_certificate((int)$customcert->id, 'expiry');
        $this->assertNotNull($record);
        $this->assertSame($expiryid, (int)$record->id);
        $this->assertFalse($this->repo->exists_of_type_for_certificate(999999, 'expiry'));

        // A later sequence loses to the earlier one even with a lower ID; equal sequences fall back to ID.
        $DB->set_field('customcert_elements', 'sequence', 5, ['id' => $expiryid]);
        $earlierid = $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'name' => 'Expiry',
            'element' => 'expiry',
            'sequence' => 1,
        ]);
        $record = $this->repo->find_first_of_type_for_certificate((int)$customcert->id, 'expiry');
        $this->assertSame($earlierid, (int)$record->id);
    }
}

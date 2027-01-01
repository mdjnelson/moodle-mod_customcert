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
 * Unit tests for the badge element.
 *
 * @package    customcertelement_badge
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_badge;

use advanced_testcase;
use context_module;
use core_badges_generator;
use mod_customcert\element\form_element_interface;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\restorable_element_interface;
use mod_customcert\element\validatable_element_interface;
use pdf;
use restore_customcert_activity_task;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/badgeslib.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/customcert/backup/moodle2/restore_customcert_activity_task.class.php');

/**
 * Unit tests for the badge element.
 *
 * @package    customcertelement_badge
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_badge\element::class)]
final class element_test extends advanced_testcase {
    /**
     * Create an element of a certificate in the given course and return it.
     *
     * @param stdClass $course
     * @param array $payload
     * @return element
     */
    private function create_element(stdClass $course, array $payload): element {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = $DB->get_record(
            'customcert_templates',
            ['contextid' => context_module::instance($customcert->cmid)->id],
            '*',
            MUST_EXIST
        );
        $pageid = $DB->insert_record('customcert_pages', (object) [
            'templateid' => $template->id,
            'width' => 210,
            'height' => 297,
            'leftmargin' => 0,
            'rightmargin' => 0,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $record = (object) [
            'pageid' => $pageid,
            'name' => 'Badge',
            'element' => 'badge',
            'data' => json_encode($payload),
            'posx' => 10,
            'posy' => 10,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $record->id = $DB->insert_record('customcert_elements', $record);

        return new element($record);
    }

    /**
     * Create a course badge with an image.
     *
     * @param stdClass $course
     * @param array $overrides Badge fields to override.
     * @return \core_badges\badge
     */
    private function create_badge(stdClass $course, array $overrides = []): \core_badges\badge {
        /** @var core_badges_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_badges');

        return $generator->create_badge($overrides + [
            'name' => 'Level 1',
            'type' => BADGE_TYPE_COURSE,
            'courseid' => $course->id,
            'image' => 'badges/tests/behat/badge.png',
        ]);
    }

    /**
     * Test that the element implements the expected interfaces.
     */
    public function test_implements_interfaces(): void {
        $this->resetAfterTest();
        $element = $this->create_element($this->getDataGenerator()->create_course(), []);

        $this->assertInstanceOf(form_element_interface::class, $element);
        $this->assertInstanceOf(persistable_element_interface::class, $element);
        $this->assertInstanceOf(renderable_element_interface::class, $element);
        $this->assertInstanceOf(restorable_element_interface::class, $element);
        $this->assertNotInstanceOf(validatable_element_interface::class, $element);
    }

    /**
     * Test that the element can only be added while badges and course badges are enabled.
     */
    public function test_can_add_requires_course_badges_enabled(): void {
        $this->resetAfterTest();

        set_config('enablebadges', 1);
        set_config('badges_allowcoursebadges', 1);
        $this->assertTrue(element::can_add());
        set_config('badges_allowcoursebadges', 0);
        $this->assertFalse(element::can_add());
        set_config('badges_allowcoursebadges', 1);
        set_config('enablebadges', 0);
        $this->assertFalse(element::can_add());
    }

    /**
     * Test that normalise_data() stores a badge of the current course and the size.
     */
    public function test_normalise_data_stores_course_badge(): void {
        global $COURSE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $COURSE = $course;
        $badge = $this->create_badge($course);
        $element = $this->create_element($course, []);

        $result = $element->normalise_data((object) ['badgeid' => $badge->id, 'width' => '30', 'height' => '20']);

        $this->assertSame(['badgeid' => (int)$badge->id, 'width' => 30, 'height' => 20], $result);
    }

    /**
     * Test that normalise_data() handles missing fields.
     */
    public function test_normalise_data_handles_missing_fields(): void {
        global $COURSE;

        $this->resetAfterTest();
        $COURSE = $this->getDataGenerator()->create_course();
        $element = $this->create_element($COURSE, []);

        $this->assertSame(['badgeid' => 0, 'width' => 0, 'height' => 0], $element->normalise_data(new stdClass()));
    }

    /**
     * Test that normalise_data() rejects badges that are not available badges of the current course.
     */
    public function test_normalise_data_rejects_unavailable_badges(): void {
        global $COURSE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $COURSE = $course;
        $othercourse = $this->getDataGenerator()->create_course();
        $element = $this->create_element($course, []);

        $other = $this->create_badge($othercourse);
        $site = $this->create_badge($course, ['type' => BADGE_TYPE_SITE, 'courseid' => null]);
        $archived = $this->create_badge($course, ['status' => BADGE_STATUS_ARCHIVED]);

        foreach ([$other, $site, $archived, (object) ['id' => 987654]] as $badge) {
            $result = $element->normalise_data((object) ['badgeid' => $badge->id]);
            $this->assertSame(0, $result['badgeid']);
        }

        $badge = $this->create_badge($course);
        foreach (['enablebadges', 'badges_allowcoursebadges'] as $setting) {
            set_config($setting, 0);
            $this->assertSame(0, $element->normalise_data((object) ['badgeid' => $badge->id])['badgeid'], $setting);
            set_config($setting, 1);
        }
    }

    /**
     * Test that the badge already saved stays available when it is no longer selectable.
     */
    public function test_saved_badge_is_kept_when_it_is_no_longer_selectable(): void {
        global $COURSE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $COURSE = $course;
        $saved = $this->create_badge($course, ['name' => 'Saved']);
        $foreign = $this->create_badge($this->getDataGenerator()->create_course(), ['name' => 'Foreign']);
        $element = $this->create_element($course, ['badgeid' => $saved->id, 'width' => 10, 'height' => 10]);
        $formdata = (object) ['badgeid' => $saved->id, 'width' => 20, 'height' => 20];

        $options = function () use ($element, $course): array {
            global $COURSE;

            $mform = new \MoodleQuickForm('badgetest', 'post', '');
            // Creating a form resets the current course.
            $COURSE = $course;
            $element->build_form($mform);
            return array_column($mform->getElement('badgeid')->_options, 'text');
        };

        $cases = [
            'archived' => function () use ($saved): void {
                $saved->set_status(BADGE_STATUS_ARCHIVED);
            },
            'badges disabled' => fn() => set_config('enablebadges', 0),
            'course badges disabled' => fn() => set_config('badges_allowcoursebadges', 0),
        ];
        foreach ($cases as $name => $change) {
            $change();
            $this->assertSame((int)$saved->id, $element->normalise_data($formdata)['badgeid'], $name);
            $this->assertSame(20, $element->normalise_data($formdata)['width'], $name);
            $this->assertSame(0, $element->normalise_data((object) ['badgeid' => $foreign->id])['badgeid'], $name);
            $this->assertContains('Saved', $options(), $name);
            set_config('enablebadges', 1);
            set_config('badges_allowcoursebadges', 1);
        }
    }

    /**
     * Test that the image is drawn only for a recipient who has earned the badge.
     */
    public function test_render_draws_badge_only_when_earned(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $earner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $badge = $this->create_badge($course);
        $badge->issue($earner->id, true);
        $element = $this->create_element($course, ['badgeid' => $badge->id, 'width' => 30, 'height' => 30]);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->once())->method('Image')->with($this->anything(), 10, 10, 30, 30);
        $element->render($pdf, false, $earner);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->never())->method('Image');
        $element->render($pdf, false, $other);
    }

    /**
     * Test that a badge the recipient has not earned costs a single query.
     */
    public function test_render_unearned_badge_uses_one_query(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $badge = $this->create_badge($course);
        $element = $this->create_element($course, ['badgeid' => $badge->id]);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $reads = $DB->perf_get_reads();
        $element->render($pdf, false, $user);

        $this->assertSame(1, $DB->perf_get_reads() - $reads);
    }

    /**
     * Test that several badge elements draw only the badge the recipient earned.
     */
    public function test_render_draws_only_the_earned_level(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $level1 = $this->create_badge($course, ['name' => 'Level 1']);
        $level2 = $this->create_badge($course, ['name' => 'Level 2']);
        $level2->issue($user->id, true);

        $element1 = $this->create_element($course, ['badgeid' => $level1->id]);
        $element2 = $this->create_element($course, ['badgeid' => $level2->id]);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->once())->method('Image');
        $element1->render($pdf, false, $user);
        $element2->render($pdf, false, $user);
    }

    /**
     * Test that the image is not drawn when the badge cannot be used.
     *
     * @param string $case What is wrong with the badge.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_badge_provider')]
    public function test_render_draws_nothing_for_unusable_badge(string $case): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $badgecourse = $case === 'othercourse' ? $this->getDataGenerator()->create_course() : $course;
        $badge = $this->create_badge($badgecourse);
        $badge->issue($user->id, true);
        $element = $this->create_element($course, ['badgeid' => $badge->id]);

        switch ($case) {
            case 'expired':
                $DB->set_field('badge_issued', 'dateexpire', time() - DAYSECS, ['badgeid' => $badge->id]);
                break;
            case 'sitebadge':
                $DB->set_field('badge', 'type', BADGE_TYPE_SITE, ['id' => $badge->id]);
                break;
            case 'disabled':
                set_config('enablebadges', 0);
                break;
            case 'coursebadgesdisabled':
                set_config('badges_allowcoursebadges', 0);
                break;
            case 'noimage':
                get_file_storage()->delete_area_files(
                    $badge->get_context()->id,
                    'badges',
                    'badgeimage',
                    $badge->id
                );
                break;
            case 'deleted':
                $DB->delete_records('badge', ['id' => $badge->id]);
                break;
        }

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->never())->method('Image');
        $element->render($pdf, false, $user);
    }

    /**
     * Badge problems that stop the image being drawn.
     *
     * @return array
     */
    public static function unusable_badge_provider(): array {
        return [
            'badge of another course' => ['othercourse'],
            'expired award' => ['expired'],
            'site badge' => ['sitebadge'],
            'badges disabled' => ['disabled'],
            'course badges disabled' => ['coursebadgesdisabled'],
            'badge without image' => ['noimage'],
            'deleted badge' => ['deleted'],
        ];
    }

    /**
     * Test that an archived badge is still drawn for a recipient who earned it, and not for anyone else.
     */
    public function test_render_draws_archived_badge_only_when_earned(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $earner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $badge = $this->create_badge($course, ['status' => BADGE_STATUS_ARCHIVED]);
        $badge->issue($earner->id, true);
        $element = $this->create_element($course, ['badgeid' => $badge->id]);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->once())->method('Image');
        $element->render($pdf, false, $earner);
        $element->render($pdf, false, $other);
        $this->assertStringContainsString('<img', $element->render_html());
    }

    /**
     * Test that an award with a future expiry date is still displayed.
     */
    public function test_render_draws_badge_that_has_not_expired(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $badge = $this->create_badge($course);
        $badge->issue($user->id, true);
        $DB->set_field('badge_issued', 'dateexpire', time() + DAYSECS, ['badgeid' => $badge->id]);
        $element = $this->create_element($course, ['badgeid' => $badge->id]);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->once())->method('Image');
        $element->render($pdf, false, $user);
    }

    /**
     * Test that a preview draws the badge even when it has not been earned, and nothing with no badge.
     */
    public function test_render_preview_draws_unearned_badge(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $badge = $this->create_badge($course);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->once())->method('Image');
        $this->create_element($course, ['badgeid' => $badge->id])->render($pdf, true, $user);

        $pdf = $this->getMockBuilder(pdf::class)->disableOriginalConstructor()->onlyMethods(['Image'])->getMock();
        $pdf->expects($this->never())->method('Image');
        $this->create_element($course, ['badgeid' => 0])->render($pdf, true, $user);
    }

    /**
     * Test that the designer preview shows the badge image, and nothing for an unusable badge.
     */
    public function test_render_html(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $badge = $this->create_badge($course);
        $otherbadge = $this->create_badge($othercourse);

        $element = $this->create_element($course, ['badgeid' => $badge->id, 'width' => 25, 'height' => 0]);
        $html = $element->render_html();
        $this->assertStringContainsString('<img', $html);
        $this->assertStringContainsString("/badges/badgeimage/{$badge->id}/f3", $html);
        $this->assertStringContainsString('width: 25mm; height: 25mm', $html);

        $this->assertSame('', $this->create_element($course, ['badgeid' => $otherbadge->id])->render_html());
        $this->assertSame('', $this->create_element($course, [])->render_html());

        get_file_storage()->delete_area_files($badge->get_context()->id, 'badges', 'badgeimage', $badge->id);
        $this->assertSame('', $element->render_html());

        set_config('badges_allowcoursebadges', 0);
        $this->assertSame('', $this->create_element($course, ['badgeid' => $badge->id])->render_html());
    }

    /**
     * Create a restore task double that reports a source and has the given badge mapping.
     *
     * @param bool $samesite Whether the backup was made on this site.
     * @param int $oldcourseid Course the backup was made from.
     * @param int $courseid Course being restored into.
     * @param int|false $mapping The new id of badge 11, or false for no mapping.
     * @return restore_customcert_activity_task
     */
    private function create_restore_task(
        bool $samesite,
        int $oldcourseid,
        int $courseid,
        int|false $mapping
    ): restore_customcert_activity_task {
        $restore = $this->getMockBuilder(restore_customcert_activity_task::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_mappingid', 'is_samesite', 'get_old_courseid', 'get_courseid'])
            ->getMock();
        $restore->method('get_mappingid')->with('badge', 11)->willReturn($mapping);
        $restore->method('is_samesite')->willReturn($samesite);
        $restore->method('get_old_courseid')->willReturn($oldcourseid);
        $restore->method('get_courseid')->willReturn($courseid);

        return $restore;
    }

    /**
     * Test that a restore points the element at the restored badge.
     */
    public function test_after_restore_from_backup_remaps_badge(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $element = $this->create_element($course, ['badgeid' => 11, 'width' => 5, 'height' => 6]);

        $element->after_restore_from_backup($this->create_restore_task(false, 50, 51, 42));

        $payload = json_decode($DB->get_field('customcert_elements', 'data', ['id' => $element->get_id()]), true);
        $this->assertSame(['badgeid' => 42, 'width' => 5, 'height' => 6], $payload);
    }

    /**
     * Test that a badge with no mapping is only kept when restoring into the same course of the same site.
     */
    public function test_after_restore_from_backup_without_mapping_depends_on_source(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $cases = [
            'same site and course' => [true, 50, 50, 11],
            'same site, different course' => [true, 50, 51, 0],
            'different site, same course id' => [false, 50, 50, 0],
            'different site and course' => [false, 50, 51, 0],
        ];
        foreach ($cases as $name => [$samesite, $oldcourseid, $courseid, $expected]) {
            $element = $this->create_element($course, ['badgeid' => 11, 'width' => 5, 'height' => 6]);
            $element->after_restore_from_backup($this->create_restore_task($samesite, $oldcourseid, $courseid, false));

            $payload = json_decode($DB->get_field('customcert_elements', 'data', ['id' => $element->get_id()]), true);
            $this->assertSame($expected, $payload['badgeid'], $name);
            $this->assertSame(5, $payload['width'], $name);
        }
    }
}

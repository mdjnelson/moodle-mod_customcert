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
 * Access-control tests for the image filearea in pluginfile().
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert;

use advanced_testcase;
use context_course;
use context_coursecat;
use context_module;
use context_system;
use context_user;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/customcert/lib.php');

/**
 * Access-control tests for the image filearea in pluginfile().
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers ::customcert_pluginfile
 */
final class pluginfile_image_access_test extends advanced_testcase {
    /** @var string Stored test image filename. */
    private const IMAGE_FILENAME = 'testimage.png';

    /**
     * Test set up.
     */
    protected function setUp(): void {
        $this->resetAfterTest();
        parent::setUp();
    }

    /**
     * Test course context denies anonymous user.
     */
    public function test_course_context_denies_anonymous_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);
        $this->store_image($context);

        $this->setUser(0);

        // The require_login() redirects; under PHPUnit this surfaces as moodle_exception.
        $this->expectException(moodle_exception::class);
        $this->serve_image($course, null, $context, self::IMAGE_FILENAME);
    }

    /**
     * Test course context denies non-enrolled user.
     */
    public function test_course_context_denies_non_enrolled_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);
        $this->store_image($context);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(moodle_exception::class);
        $this->serve_image($course, null, $context, self::IMAGE_FILENAME);
    }

    /**
     * Test course context allows enrolled user.
     */
    public function test_course_context_allows_enrolled_user(): void {
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);
        $this->store_image($context);
        $this->assert_image_exists($context);

        // Confirm non-enrolled user is denied (outcome depends on principal).
        $nonenrolled = $this->getDataGenerator()->create_user();
        $this->setUser($nonenrolled);
        $denied = false;
        try {
            $this->serve_image($course, null, $context, self::IMAGE_FILENAME);
        } catch (moodle_exception $e) {
            $denied = true;
        }
        $this->assertTrue($denied, 'Non-enrolled user should be denied');

        // Enrolled user passes authorisation; request non-existent file to avoid send_stored_file() exit.
        $student = $this->enrol_student($course);
        $this->setUser($student);
        $result = $this->serve_image($course, null, $context, 'nonexistent.png');
        $this->assertFalse($result);
    }

    /**
     * Test module context denies anonymous user.
     */
    public function test_module_context_denies_anonymous_user(): void {
        [$course, $cm, $context] = $this->create_activity();
        $this->store_image($context);

        $this->setUser(0);

        $this->expectException(moodle_exception::class);
        $this->serve_image($course, $cm, $context, self::IMAGE_FILENAME);
    }

    /**
     * Test module context denies non-enrolled user.
     */
    public function test_module_context_denies_non_enrolled_user(): void {
        [$course, $cm, $context] = $this->create_activity();
        $this->store_image($context);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(moodle_exception::class);
        $this->serve_image($course, $cm, $context, self::IMAGE_FILENAME);
    }

    /**
     * Test module context allows enrolled user.
     */
    public function test_module_context_allows_enrolled_user(): void {
        [$course, $cm, $context] = $this->create_activity();
        $this->store_image($context);
        $this->assert_image_exists($context);

        // Confirm non-enrolled user is denied.
        $nonenrolled = $this->getDataGenerator()->create_user();
        $this->setUser($nonenrolled);
        $denied = false;
        try {
            $this->serve_image($course, $cm, $context, self::IMAGE_FILENAME);
        } catch (moodle_exception $e) {
            $denied = true;
        }
        $this->assertTrue($denied, 'Non-enrolled user should be denied');

        // Enrolled user passes authorisation.
        $student = $this->enrol_student($course);
        $this->setUser($student);
        $result = $this->serve_image($course, $cm, $context, 'nonexistent.png');
        $this->assertFalse($result);
    }

    /**
     * Test system context denies anonymous user.
     */
    public function test_system_context_denies_anonymous_user(): void {
        $context = context_system::instance();
        $this->store_image($context);

        $this->setUser(0);
        $this->assertFalse(has_capability('mod/customcert:manage', $context));

        $result = $this->serve_image(null, null, $context, self::IMAGE_FILENAME);
        $this->assertFalse($result);
    }

    /**
     * Test system context denies user without manage capability.
     */
    public function test_system_context_denies_user_without_manage_capability(): void {
        $context = context_system::instance();
        $this->store_image($context);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertFalse(has_capability('mod/customcert:manage', $context));

        $result = $this->serve_image(null, null, $context, self::IMAGE_FILENAME);
        $this->assertFalse($result);
    }

    /**
     * Test system context allows user with manage capability.
     */
    public function test_system_context_allows_user_with_manage_capability(): void {
        $context = context_system::instance();
        $this->store_image($context);
        $this->assert_image_exists($context);

        // Admin has mod/customcert:manage; request non-existent file to avoid exit.
        $this->setAdminUser();
        $this->assertTrue(has_capability('mod/customcert:manage', $context));

        $result = $this->serve_image(null, null, $context, 'nonexistent.png');
        $this->assertFalse($result);
    }

    /**
     * Test user context is rejected.
     */
    public function test_user_context_is_rejected(): void {
        $user = $this->getDataGenerator()->create_user();
        $context = context_user::instance($user->id);
        $this->store_image($context);

        $this->setUser($user);

        $result = $this->serve_image(null, null, $context, self::IMAGE_FILENAME);
        $this->assertFalse($result);
    }

    /**
     * Test category context is rejected.
     */
    public function test_category_context_is_rejected(): void {
        $category = $this->getDataGenerator()->create_category();
        $context = context_coursecat::instance($category->id);
        $this->store_image($context);

        $this->setAdminUser();

        $result = $this->serve_image(null, null, $context, self::IMAGE_FILENAME);
        $this->assertFalse($result);
    }

    /**
     * Call the pluginfile callback for the image filearea.
     *
     * @param \stdClass|null $course The course.
     * @param \stdClass|null $cm The course module.
     * @param \context $context The context.
     * @param string $filename The filename to request.
     * @return bool|null
     */
    private function serve_image(?\stdClass $course, ?\stdClass $cm, \context $context, string $filename): ?bool {
        return customcert_pluginfile($course, $cm, $context, 'image', [0, $filename], false);
    }

    /**
     * Store a test image in the given context.
     *
     * @param \context $context The context.
     */
    private function store_image(\context $context): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_customcert',
            'filearea' => 'image',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => self::IMAGE_FILENAME,
        ], 'PNG test content');
    }

    /**
     * Assert the stored image exists.
     *
     * @param \context $context The context.
     */
    private function assert_image_exists(\context $context): void {
        $file = get_file_storage()->get_file(
            $context->id,
            'mod_customcert',
            'image',
            0,
            '/',
            self::IMAGE_FILENAME
        );
        $this->assertNotFalse($file);
    }

    /**
     * Create a course and customcert activity.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: context_module}
     */
    private function create_activity(): array {
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, $course->id, false, MUST_EXIST);
        return [$course, $cm, context_module::instance($cm->id)];
    }

    /**
     * Enrol a student in a course.
     *
     * @param \stdClass $course The course.
     * @return \stdClass The enrolled student.
     */
    private function enrol_student(\stdClass $course): \stdClass {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        return $student;
    }
}

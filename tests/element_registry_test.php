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
 * Unit tests for element registry and default bootstrap.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2025 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/customcertelement_legacy45/element.php');
require_once(__DIR__ . '/fixtures/independent_native_element.php');

use advanced_testcase;
use mod_customcert\service\element_registry;
use mod_customcert\service\element_factory;
use mod_customcert\element\element_bootstrap;
use mod_customcert\element\stylable_element_interface;
use mod_customcert\tests\fixtures\independent_native_element;
use customcertelement_date\element as customcertelement_date_element;
use customcertelement_image\element as customcertelement_image_element;
use customcertelement_text\element;

/**
 * Tests for the element registry + bootstrap default registrations.
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_registry::class, 'can_add')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_registry::class, 'has')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_registry::class, 'all')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_registry::class, 'get')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_registry::class, 'register')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\element_factory::class, 'create')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\element\element_bootstrap::class, 'register_defaults')]
final class element_registry_test extends advanced_testcase {
    /**
     * A native element needs only the required interfaces: no base class, styling or availability hook.
     */
    public function test_independent_native_element_is_available_by_default(): void {
        $record = (object)['id' => 1, 'pageid' => 2, 'name' => 'Independent', 'element' => 'independent'];

        $registry = new element_registry();
        $registry->register('independent', independent_native_element::class);
        $this->assertTrue($registry->has('independent'));
        $this->assertTrue($registry->can_add('independent'));

        $element = (new element_factory($registry))->create('independent', $record);
        $this->assertNotInstanceOf(\mod_customcert\element::class, $element);
        $this->assertNotInstanceOf(stylable_element_interface::class, $element);
        $this->assertSame('Independent preview', $element->render_html());
        $element->render($this->createMock(\pdf::class), false, new \stdClass());
    }

    /**
     * A public static can_add() hook controls availability when an element provides one.
     */
    public function test_can_add_hook_controls_availability(): void {
        $unavailable = new class (new \stdClass()) extends independent_native_element {
            /**
             * Hide the element type.
             *
             * @return bool
             */
            public static function can_add(): bool {
                return false;
            }
        };
        $available = new class (new \stdClass()) extends independent_native_element {
            /**
             * Offer the element type.
             *
             * @return bool
             */
            public static function can_add(): bool {
                return true;
            }
        };

        $registry = new element_registry();
        $registry->register('unavailable', $unavailable::class);
        $registry->register('available', $available::class);

        $this->assertFalse($registry->can_add('unavailable'));
        $this->assertTrue($registry->can_add('available'));
    }

    /**
     * Ensure default registrations register all expected keys.
     */
    public function test_register_defaults_registers_all_expected_keys(): void {
        $this->resetAfterTest();

        $registry = new element_registry();
        element_bootstrap::register_defaults($registry);

        $expected = [
            'text', 'image', 'date', 'grade', 'coursename', 'code',
            'badge', 'bgimage', 'border', 'categoryname', 'coursefield',
            'digitalsignature', 'expiry', 'gradeitemname', 'qrcode',
            'studentname', 'teachername', 'userfield', 'userpicture',
        ];

        foreach ($expected as $key) {
            $this->assertTrue($registry->has($key), "Missing expected registration for '{$key}'");
        }

        $all = $registry->all();
        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $all);
            $this->assertIsString($all[$key]);
            $this->assertNotEmpty($all[$key]);
        }
    }

    /**
     * Smoke-test factory create() with a minimal stdClass record for a few types.
     */
    public function test_factory_create_instantiates_expected_classes(): void {
        $this->resetAfterTest();

        $registry = new element_registry();
        element_bootstrap::register_defaults($registry);
        $factory = new element_factory($registry);

        // Minimal record with required fields.
        $record = (object) [
            'id' => 1,
            'pageid' => 1,
            'name' => 'Example',
            'data' => '',
            'font' => null,
            'fontsize' => null,
            'colour' => null,
            'posx' => null,
            'posy' => null,
            'width' => null,
            'refpoint' => null,
            'alignment' => 'L',
        ];

        // Test a small representative subset to avoid heavy dependencies.
        $map = [
            'text' => element::class,
            'image' => customcertelement_image_element::class,
            'date' => customcertelement_date_element::class,
        ];

        foreach ($map as $type => $expectedclass) {
            $instance = $factory->create($type, $record);
            $this->assertInstanceOf($expectedclass, $instance, "Factory did not create expected class for '{$type}'");
        }
    }

    /**
     * Registering a class that is neither a v2 element nor a legacy element subclass must
     * throw a coding_exception with a clear developer-facing message.
     */
    public function test_registering_non_element_class_throws_coding_exception(): void {
        $this->resetAfterTest();

        // Neither stdClass nor other plain classes are valid element types.
        $classname = \stdClass::class;

        $registry = new element_registry();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessageMatches('/renderable_element_interface/');
        $this->expectExceptionMessageMatches('/mod_customcert\\\\element/');

        $registry->register('legacytype', $classname);
    }

    /**
     * Registration must reject legacy-only subclasses that lack the v2 interfaces.
     */
    public function test_registering_legacy_only_element_throws_coding_exception(): void {
        $this->resetAfterTest();

        $registry = new element_registry();

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessageMatches('/renderable_element_interface/');

        $registry->register('legacy45', \customcertelement_legacy45\element::class);
    }
}

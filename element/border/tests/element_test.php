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
 * Unit tests for the border element.
 *
 * @package    customcertelement_border
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_border;

use advanced_testcase;
use mod_customcert\element\form_element_interface;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\validatable_element_interface;
use stdClass;

/**
 * Unit tests for the border element.
 *
 * @package    customcertelement_border
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_border\element::class)]
final class element_test extends advanced_testcase {
    /**
     * Helper to build a minimal element DB record.
     *
     * @param array $override
     * @return stdClass
     */
    private function make_record(array $override = []): stdClass {
        return (object) array_merge([
            'id' => 1,
            'pageid' => 1,
            'name' => 'Border',
            'element' => 'border',
            'data' => json_encode([
                'colour' => '#000000',
                'width' => 1,
            ]),
            'font' => null,
            'fontsize' => null,
            'colour' => null,
            'posx' => 0,
            'posy' => 0,
            'width' => 0,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ], $override);
    }

    /**
     * Test that the constructor returns an instance of element.
     */
    public function test_constructor_returns_instance(): void {
        $el = new element($this->make_record());
        $this->assertInstanceOf(element::class, $el);
    }

    /**
     * Test that the element implements all required interfaces.
     */
    public function test_implements_interfaces(): void {
        $el = new element($this->make_record());
        $this->assertInstanceOf(form_element_interface::class, $el);
        $this->assertInstanceOf(persistable_element_interface::class, $el);
        $this->assertInstanceOf(renderable_element_interface::class, $el);
        $this->assertNotInstanceOf(validatable_element_interface::class, $el);
    }

    /**
     * Test that normalise_data() returns colour and width.
     */
    public function test_normalise_data_returns_expected_keys(): void {
        $el = new element($this->make_record());
        $formdata = (object) [
            'colour' => '#ff0000',
            'width' => 3,
        ];
        $result = $el->normalise_data($formdata);
        $this->assertArrayHasKey('colour', $result);
        $this->assertArrayHasKey('width', $result);
        $this->assertSame('#ff0000', $result['colour']);
        $this->assertSame(3, $result['width']);
    }

    /**
     * Test that normalise_data() handles missing fields gracefully.
     */
    public function test_normalise_data_handles_missing_fields(): void {
        $el = new element($this->make_record());
        $result = $el->normalise_data(new stdClass());
        $this->assertSame('', $result['colour']);
        $this->assertSame(0, $result['width']);
    }

    /**
     * Test that render_html() returns the styled designer container with no content.
     */
    public function test_render_html_returns_styled_empty_container(): void {
        $el = new element($this->make_record());
        $html = $el->render_html();
        $this->assertSame('<div style="color: #000000; width: 1mm"></div>', $html);
    }

    /**
     * Data provider for the colour shown in the preview.
     *
     * The preview shows the colour TCPDF draws, which is its fallback gray when the stored colour is missing or is
     * not one that TCPDF reads, such as hex digits without the leading #. A spot colour such as Key has CMYK values,
     * and TCPDF warns about one that is not spelt as it spells it, and about hex digits that are not hexadecimal.
     * The preview must not raise either, and shows what TCPDF draws, which reads a missing RGB channel as 0.
     *
     * @return array
     */
    public static function preview_colour_provider(): array {
        return [
            'six digit hex' => [['colour' => '#336699', 'width' => 1], '#336699'],
            'three digit hex' => [['colour' => '#369', 'width' => 1], '#336699'],
            'upper case hex' => [['colour' => '#FF0000', 'width' => 1], '#ff0000'],
            'colour name' => [['colour' => 'red', 'width' => 1], '#ff0000'],
            'rgb function' => [['colour' => 'rgb(255,0,0)', 'width' => 1], '#ff0000'],
            'hex without hash' => [['colour' => '336699', 'width' => 1], '#808080'],
            'empty colour' => [['colour' => '', 'width' => 1], '#808080'],
            'unreadable colour' => [['colour' => 'notacolour', 'width' => 1], '#808080'],
            'foo' => [['colour' => 'foo', 'width' => 1], '#808080'],
            'null colour' => [['colour' => null, 'width' => 1], '#808080'],
            'imported without a colour' => [['width' => 1], '#808080'],
            'cmyk function' => [['colour' => 'cmyk(0,100,100,0)', 'width' => 1], '#ff0000'],
            'spot colour' => [['colour' => 'Key', 'width' => 1], '#000000'],
            'spot colour in lower case' => [['colour' => 'key', 'width' => 1], '#000000'],
            'spot colour with spaces' => [['colour' => ' KEY ', 'width' => 1], '#000000'],
            'malformed three digit hex' => [['colour' => '#ggg', 'width' => 1], '#000000'],
            'malformed six digit hex' => [['colour' => '#gggggg', 'width' => 1], '#000000'],
            'malformed eight digit hex' => [['colour' => '#gggggggg', 'width' => 1], '#ffffff'],
            'partly malformed hex' => [['colour' => '#1g2h3i', 'width' => 1], '#010203'],
            'hex of another length' => [['colour' => '#abcd', 'width' => 1], '#808080'],
            'hex with spaces' => [['colour' => ' #33 66 99 ', 'width' => 1], '#336699'],
            'class name' => [['colour' => 'color.red', 'width' => 1], '#ff0000'],
            'rgb with two components' => [['colour' => 'rgb(255,128)', 'width' => 1], '#ff8000'],
            'rgb with one component' => [['colour' => 'rgb(255)', 'width' => 1], '#ffffff'],
            'rgb with percentages' => [['colour' => 'rgb(10%,20%,30%)', 'width' => 1], '#1a334d'],
            'rgb with four components' => [['colour' => 'rgb(1,2,3,4)', 'width' => 1], '#f2f0ed'],
            'rgb out of range' => [['colour' => 'rgb(-5,300,12)', 'width' => 1], '#00ff0c'],
            'cmyk with two components' => [['colour' => 'cmyk(0,100)', 'width' => 1], '#006400'],
            'transparent' => [['colour' => 'color.transparent', 'width' => 1], '#000000'],
            'integer colour' => [['colour' => 5, 'width' => 1], '#808080'],
            'boolean colour' => [['colour' => true, 'width' => 1], '#808080'],
            'array colour' => [['colour' => ['red'], 'width' => 1], '#808080'],
            'empty array colour' => [['colour' => [], 'width' => 1], '#808080'],
            'object colour' => [['colour' => ['a' => 'b'], 'width' => 1], '#808080'],
        ];
    }

    /**
     * Test that the preview carries the colour the PDF draws, and the width of the line.
     *
     * @param array $data Stored element data.
     * @param string $expected Colour expected in the preview.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('preview_colour_provider')]
    public function test_render_html_shows_the_colour_the_pdf_draws(array $data, string $expected): void {
        $el = new element($this->make_record(['data' => json_encode($data)]));
        $this->assertSame('<div style="color: ' . $expected . '; width: 1mm"></div>', $el->render_html());
    }

    /**
     * Test that a border without a width has no width in the preview.
     */
    public function test_render_html_without_width(): void {
        $el = new element($this->make_record(['data' => json_encode(['colour' => '#336699'])]));
        $this->assertSame('<div style="color: #336699;"></div>', $el->render_html());
    }

    /**
     * Test that get_type() returns 'border'.
     */
    public function test_get_type(): void {
        $el = new element($this->make_record());
        $this->assertSame('border', $el->get_type());
    }
}

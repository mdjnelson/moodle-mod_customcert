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
use pdf;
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
     * The preview shows the colour TCPDF draws, as {@see \mod_customcert\element_helper::get_tcpdf_colour()} reads it:
     * TCPDF's gray if the stored colour is missing, transparent or not recognised, the spot colour's CMYK values for
     * a spot colour such as Key, and a missing channel as the lowest value.
     *
     * @return array
     */
    public static function preview_colour_provider(): array {
        return [
            'six digit hex' => [['colour' => '#336699', 'width' => 1], '#336699'],
            'three digit hex' => [['colour' => '#369', 'width' => 1], '#336699'],
            'upper case hex' => [['colour' => '#FF0000', 'width' => 1], '#ff0000'],
            'six digit hex without hash' => [['colour' => '336699', 'width' => 1], '#336699'],
            'three digit hex without hash' => [['colour' => '369', 'width' => 1], '#336699'],
            'hex with spaces' => [['colour' => ' #33 66 99 ', 'width' => 1], '#336699'],
            'colour name' => [['colour' => 'red', 'width' => 1], '#ff0000'],
            'colour name with capital' => [['colour' => 'Green', 'width' => 1], '#008000'],
            'class name' => [['colour' => 'color.red', 'width' => 1], '#ff0000'],
            'rgb function' => [['colour' => 'rgb(255,0,0)', 'width' => 1], '#ff0000'],
            'rgb with percentages' => [['colour' => 'rgb(10%,20%,30%)', 'width' => 1], '#1a334d'],
            'rgb with two components' => [['colour' => 'rgb(255,128)', 'width' => 1], '#ff8000'],
            'rgb with one component' => [['colour' => 'rgb(255)', 'width' => 1], '#ffffff'],
            'cmyk function' => [['colour' => 'cmyk(0,100,100,0)', 'width' => 1], '#ff0000'],
            'cmyk with two components' => [['colour' => 'cmyk(0,100)', 'width' => 1], '#006400'],
            'spot colour' => [['colour' => 'Key', 'width' => 1], '#000000'],
            'spot colour in lower case' => [['colour' => 'key', 'width' => 1], '#000000'],
            'spot colour with spaces' => [['colour' => ' KEY ', 'width' => 1], '#000000'],
            'spot colour all' => [['colour' => 'all', 'width' => 1], '#000000'],
            'spot colour none' => [['colour' => 'none', 'width' => 1], '#808080'],
            'transparent' => [['colour' => 'transparent', 'width' => 1], '#808080'],
            'transparent class name' => [['colour' => 'color.transparent', 'width' => 1], '#808080'],
            'empty colour' => [['colour' => '', 'width' => 1], '#808080'],
            'unreadable colour' => [['colour' => 'notacolour', 'width' => 1], '#808080'],
            'hex of another length' => [['colour' => '#abcd', 'width' => 1], '#808080'],
            'null colour' => [['colour' => null, 'width' => 1], '#808080'],
            'imported without a colour' => [['width' => 1], '#808080'],
            'integer colour' => [['colour' => 5, 'width' => 1], '#808080'],
            'boolean colour' => [['colour' => true, 'width' => 1], '#808080'],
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
     * Data provider for the CSS colour the designer container is styled with.
     *
     * @return array
     */
    public static function render_html_colour_provider(): array {
        return [
            'six digit hex' => ['#336699', 'color: #336699;'],
            'six digit hex without hash' => ['336699', 'color: #336699;'],
            'three digit hex without hash' => ['369', 'color: #336699;'],
            'css colour name' => ['green', 'color: #008000;'],
        ];
    }

    /**
     * Test that render_html() styles the container with a valid CSS colour, even if the stored hex has no #.
     *
     * @param string $colour Stored colour.
     * @param string $expected Expected CSS declaration.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_html_colour_provider')]
    public function test_render_html_uses_a_valid_css_colour(string $colour, string $expected): void {
        $el = new element($this->make_record(['data' => json_encode(['width' => 1, 'colour' => $colour])]));
        $this->assertStringContainsString($expected, $el->render_html());
    }

    /**
     * Data provider for the line colour the PDF is drawn with.
     *
     * Each case is the stored colour, the PDF operator that draws the lines in it, and the spot colour
     * definition (name and CMYK values) that the PDF must contain, or null when it is not a spot colour.
     *
     * @return array
     */
    public static function render_colour_provider(): array {
        $key = ['Key', [0, 0, 0, 100]];
        $all = ['All', [100, 100, 100, 100]];
        $rgb = '0.200000 0.400000 0.600000 RG';
        return [
            'spot colour' => ['Key', '/CS1 CS 1.000000 SCN', $key],
            'spot colour in lower case' => ['key', '/CS1 CS 1.000000 SCN', $key],
            'spot colour with spaces' => [' KEY ', '/CS1 CS 1.000000 SCN', $key],
            'spot colour none' => ['none', '0.501961 0.501961 0.501961 RG', null],
            'spot colour all' => ['all', '/CS1 CS 1.000000 SCN', $all],
            'six digit hex' => ['#336699', $rgb, null],
            'three digit hex' => ['#369', $rgb, null],
            'six digit hex without hash' => ['336699', $rgb, null],
            'three digit hex without hash' => ['369', $rgb, null],
            'css colour name' => ['green', '0.000000 0.501961 0.000000 RG', null],
            'css colour name with capital' => ['Green', '0.000000 0.501961 0.000000 RG', null],
            'rgb function' => ['rgb(51,102,153)', $rgb, null],
            'rgba function' => ['rgba(51,102,153,1)', $rgb, null],
            'cmyk function' => ['cmyk(0,0,0,100)', '0.000000 0.000000 0.000000 1.000000 K', null],
            'unknown colour name' => ['notacolour', '0.501961 0.501961 0.501961 RG', null],
            'transparent' => ['color.transparent', '0.501961 0.501961 0.501961 RG', null],
            'empty string' => ['', '0.501961 0.501961 0.501961 RG', null],
            'no colour' => [null, '0.501961 0.501961 0.501961 RG', null],
        ];
    }

    /**
     * Test that render() draws the page border in the stored colour, including a TCPDF spot colour.
     *
     * @param string|null $colour Stored colour.
     * @param string $expected PDF operator that draws the border in that colour.
     * @param array|null $spot Name and CMYK values of the spot colour the PDF must define, if any.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_colour_provider')]
    public function test_render_draws_the_border_in_the_stored_colour(?string $colour, string $expected, ?array $spot): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $data = ['width' => 1];
        if ($colour !== null) {
            $data['colour'] = $colour;
        }
        $el = new element($this->make_record(['data' => json_encode($data)]));
        $pdf = new pdf();
        $pdf->setCompression(false);
        $pdf->AddPage();
        $el->render($pdf, false, new stdClass());

        $spots = $pdf->getAllSpotColors();
        $content = $pdf->getPDFData();
        $line = preg_quote($expected, '/') . '\s+[\d.]+ [\d.]+ m\s+[\d.]+ [\d.]+ l\s+S';
        $this->assertMatchesRegularExpression('/' . $line . '/', $content);
        if ($spot === null) {
            $this->assertSame([], $spots);
            $this->assertStringNotContainsString('/Separation', $content);
        } else {
            [$name, $cmyk] = $spot;
            $this->assertSame([$name], array_keys($spots));
            $this->assertEquals($cmyk, [$spots[$name]['C'], $spots[$name]['M'], $spots[$name]['Y'], $spots[$name]['K']]);
            $this->assertStringContainsString('/Separation /' . $name . ' /DeviceCMYK', $content);
        }
    }

    /**
     * Test that get_type() returns 'border'.
     */
    public function test_get_type(): void {
        $el = new element($this->make_record());
        $this->assertSame('border', $el->get_type());
    }
}

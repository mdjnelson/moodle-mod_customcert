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
 * This file contains the customcert element border's core interaction API.
 *
 * @package    customcertelement_border
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_border;

use mod_customcert\element as base_element;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\preparable_form_interface;
use mod_customcert\element_helper;
use html_writer;
use MoodleQuickForm;
use pdf;
use stdClass;
use TCPDF_COLORS;

/**
 * The customcert element border's core interaction API.
 *
 * @package    customcertelement_border
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends base_element implements
    persistable_element_interface,
    preparable_form_interface,
    renderable_element_interface
{
    #[\Override]
    public function build_form(MoodleQuickForm $mform): void {
        element_helper::render_form_element_width($mform);
        element_helper::render_form_element_colour($mform);
    }

    #[\Override]
    public function prepare_form(MoodleQuickForm $mform): void {
        $width = $this->get_width();
        if ($width !== null) {
            $mform->getElement('width')->setValue($width);
        }
    }

    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user): void {
        $colour = TCPDF_COLORS::convertHTMLColorToDec($this->get_colour(), $colour);
        $pdf->SetLineStyle(['width' => $this->get_width() ?? 0, 'color' => $colour]);
        $pdf->Line(0, 0, $pdf->getPageWidth(), 0);
        $pdf->Line($pdf->getPageWidth(), 0, $pdf->getPageWidth(), $pdf->getPageHeight());
        $pdf->Line(0, $pdf->getPageHeight(), $pdf->getPageWidth(), $pdf->getPageHeight());
        $pdf->Line(0, 0, 0, $pdf->getPageHeight());
    }

    /**
     * The preview carries the colour as the PDF draws it, which is #808080 for a missing or unreadable colour.
     *
     * @return string
     */
    #[\Override]
    public function render_html(): string {
        $style = 'color: ' . $this->get_preview_colour() . ';';
        if ($this->get_width()) {
            $style .= ' width: ' . $this->get_width() . 'mm';
        }

        return html_writer::div('', '', ['style' => $style]);
    }

    /**
     * The colour the PDF draws, as a CSS hex colour.
     *
     * The stored colour is read as TCPDF reads it in render(), without the diagnostics TCPDF raises for some values.
     * A colour that is missing, unreadable or not text is drawn in TCPDF's fallback gray.
     *
     * @return string
     */
    private function get_preview_colour(): string {
        global $CFG;
        // The designer preview does not load the PDF library, which provides TCPDF_COLORS.
        require_once($CFG->libdir . '/pdflib.php');

        $stored = $this->get_payload()['colour'] ?? null;
        if (!is_scalar($stored)) {
            return '#808080';
        }
        $stored = (string)$stored;

        // TCPDF removes spaces and reads class names (color.red) and hex digits from what is left.
        $compact = strtolower(preg_replace('/\s*/', '', $stored));
        $normalised = $compact;
        if (!str_contains($normalised, '[') && !preg_match('/^(?:cmyk|rgb)/', $normalised) && str_contains($normalised, '.')) {
            $normalised = substr($normalised, strpos($normalised, '.') + 1);
        }
        if (preg_match('/^#(?:.{3}|.{6}|.{8})$/', $normalised)) {
            // TCPDF reads what is not a hexadecimal digit as nothing, and raises a deprecation for it. Give it the
            // same colour in valid hex.
            $digits = substr($normalised, 1);
            $parts = str_split($digits, strlen($digits) === 3 ? 1 : 2);
            $stored = '#' . implode('', array_map(
                fn(string $part): string => str_pad(preg_replace('/[^0-9a-f]/', '', $part), strlen($part), '0', STR_PAD_LEFT),
                $parts
            ));
        }

        // TCPDF looks a spot colour up under the name it was given and warns unless that is its own spelling.
        $spotname = TCPDF_COLORS::$spotcolor[$compact][4] ?? null;
        $spotcolours = [];
        $colour = TCPDF_COLORS::convertHTMLColorToDec($spotname ?? $stored, $spotcolours);
        if (!is_array($colour)) {
            return '#808080';
        }

        // TCPDF reads up to four components, as gray, RGB or CMYK, and a missing one is the lowest it takes.
        $colour = array_values($colour);
        [$first, $second, $third, $fourth] = array_map(
            fn(int $index) => isset($colour[$index]) && is_numeric($colour[$index]) ? $colour[$index] : -1,
            range(0, 3)
        );
        if ($first < 0) {
            // TCPDF keeps its current line colour, which is black unless something drawn earlier changed it.
            return '#000000';
        }
        if ($second == -1 && $third == -1 && $fourth == -1) {
            $red = $green = $blue = $first;
        } else if ($fourth == -1) {
            [$red, $green, $blue] = [$first, max(0, $second), max(0, $third)];
        } else {
            // CMYK, in percent. An approximation, as PDF viewers colour-manage DeviceCMYK.
            $black = min(100, $fourth);
            $red = 255 * (1 - min(100, $first) / 100) * (1 - $black / 100);
            $green = 255 * (1 - min(100, max(0, $second)) / 100) * (1 - $black / 100);
            $blue = 255 * (1 - min(100, max(0, $third)) / 100) * (1 - $black / 100);
        }

        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, (int)round((float)$red))),
            max(0, min(255, (int)round((float)$green))),
            max(0, min(255, (int)round((float)$blue)))
        );
    }

    #[\Override]
    public function normalise_data(stdClass $formdata): array {
        return [
            'colour' => isset($formdata->colour) ? (string)$formdata->colour : '',
            'width' => (int)($formdata->width ?? 0),
        ];
    }
}

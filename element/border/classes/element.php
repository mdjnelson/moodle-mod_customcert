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
        $colour = element_helper::get_tcpdf_colour($this->get_colour());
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
     * @return string
     */
    private function get_preview_colour(): string {
        $colour = element_helper::get_tcpdf_colour($this->get_colour());
        // Grey, RGB, or CMYK (also for a spot colour), padded with -1 as TCPDF does for the components it is not given.
        [$first, $second, $third, $fourth] = array_pad(array_values($colour), 4, -1);
        if ($fourth != -1) {
            // CMYK, in percent. An approximation, as PDF viewers colour-manage DeviceCMYK.
            $key = 1 - $fourth / 100;
            [$first, $second, $third] = array_map(fn($ink) => 255 * (1 - $ink / 100) * $key, [$first, $second, $third]);
        } else if ($second == -1 && $third == -1) {
            $second = $third = $first;
        }

        $rgb = array_map(fn($value) => max(0, min(255, (int) round($value))), [$first, $second, $third]);

        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    #[\Override]
    public function normalise_data(stdClass $formdata): array {
        return [
            'colour' => isset($formdata->colour) ? (string)$formdata->colour : '',
            'width' => (int)($formdata->width ?? 0),
        ];
    }
}

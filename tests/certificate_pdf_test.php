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

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use pdf;

/**
 * Unit tests for the certificate PDF class.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(certificate_pdf::class)]
final class certificate_pdf_test extends advanced_testcase {
    /** @var string Text with a bullet. */
    private const BULLET_TEXT = '@@w@%WWW• %WWW';

    /**
     * Data provider for the core fonts.
     *
     * @return array
     */
    public static function core_font_provider(): array {
        return [
            'helvetica' => ['helvetica', ''],
            'helvetica bold' => ['helvetica', 'B'],
            'times' => ['times', ''],
            'times italic' => ['times', 'I'],
            'courier' => ['courier', ''],
        ];
    }

    /**
     * Test that a character above Latin-1 has the width it is drawn with in a core font, whichever way it is measured.
     *
     * @param string $family Font family.
     * @param string $style Font style.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('core_font_provider')]
    public function test_characters_above_latin1_have_the_width_they_are_drawn_with(string $family, string $style): void {
        $pdf = new certificate_pdf();
        $pdf->AddPage();
        $pdf->setFont($family, $style, 30);
        $this->assertFalse($pdf->isUnicodeFont());

        // A bullet, euro sign, en dash, curly quote, trade mark, ellipsis and a character the font does not have.
        foreach ([0x2022, 0x20AC, 0x2013, 0x201C, 0x2122, 0x2026, 0x0100] as $codepoint) {
            $this->assertEqualsWithDelta(
                $pdf->GetStringWidth(mb_chr($codepoint)),
                $pdf->GetCharWidth($codepoint, false),
                0.000001,
                sprintf('U+%04X', $codepoint)
            );
        }
    }

    /**
     * Test that the width of a bullet is its own width, not the default width of the font.
     */
    public function test_bullet_width_is_not_the_default_width(): void {
        $pdf = new certificate_pdf();
        $pdf->AddPage();
        $pdf->setFont('helvetica', '', 30);

        $standard = new pdf();
        $standard->AddPage();
        $standard->setFont('helvetica', '', 30);

        // The bullet is 350/1000 of the font size, but the standard class uses the font's wider default width.
        $this->assertEqualsWithDelta(0.35 * $pdf->getFontSize(), $pdf->GetCharWidth(0x2022, false), 0.000001);
        $this->assertGreaterThan($pdf->GetCharWidth(0x2022, false), $standard->GetCharWidth(0x2022, false));
    }

    /**
     * Test that the widths of characters up to Latin-1, and of characters that are already encoded, do not change.
     *
     * @param string $family Font family.
     * @param string $style Font style.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('core_font_provider')]
    public function test_latin1_character_widths_are_unchanged(string $family, string $style): void {
        $pdf = new certificate_pdf();
        $pdf->AddPage();
        $pdf->setFont($family, $style, 30);

        $standard = new pdf();
        $standard->AddPage();
        $standard->setFont($family, $style, 30);

        // Includes 149, the code a bullet is encoded as, which must not be encoded again.
        for ($code = 0; $code < 256; $code++) {
            $this->assertSame($standard->getRawCharWidth($code), $pdf->getRawCharWidth($code), (string) $code);
        }
    }

    /**
     * Test that the widths of characters in a Unicode font do not change.
     */
    public function test_unicode_font_widths_are_unchanged(): void {
        $pdf = new certificate_pdf();
        $pdf->AddPage();
        $pdf->setFont('freesans', '', 30);
        $this->assertTrue($pdf->isUnicodeFont());

        $standard = new pdf();
        $standard->AddPage();
        $standard->setFont('freesans', '', 30);

        foreach ([0x41, 0xE9, 0x2022, 0x20AC, 0x0100, 0x0416, 0x4E2D] as $codepoint) {
            $this->assertSame($standard->getRawCharWidth($codepoint), $pdf->getRawCharWidth($codepoint), (string) $codepoint);
            $this->assertEqualsWithDelta(
                $pdf->GetStringWidth(mb_chr($codepoint)),
                $pdf->GetCharWidth($codepoint, false),
                0.000001,
                (string) $codepoint
            );
        }
    }

    /**
     * Data provider for the reference point, alignment and configured width of the text.
     *
     * @return array
     */
    public static function render_content_provider(): array {
        $refpoints = [
            'top centre' => element_helper::CUSTOMCERT_REF_POINT_TOPCENTER,
            'top right' => element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT,
        ];
        // The text is drawn 125.27mm wide.
        $widths = ['automatic width' => 0, 'width just above the text' => 126, 'wide width' => 200];
        $cases = [];
        foreach ($refpoints as $refname => $refpoint) {
            foreach (['L', 'C', 'R'] as $alignment) {
                foreach ($widths as $widthname => $width) {
                    $cases["$refname $alignment $widthname"] = [$refpoint, $alignment, $width];
                }
            }
        }
        return $cases;
    }

    /**
     * Test that render_content() keeps text with bullets on one line, where the text is drawn, as it does without bullets.
     *
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     * @param int $width Configured width.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('render_content_provider')]
    public function test_render_content_keeps_bullets_on_one_line(int $refpoint, string $alignment, int $width): void {
        $this->resetAfterTest();

        $args = [];
        $height = $this->render(self::BULLET_TEXT, $refpoint, $alignment, $width, $args);
        $hyphenheight = $this->render(str_replace('•', '-', self::BULLET_TEXT), $refpoint, $alignment, $width);
        $this->assertEqualsWithDelta($hyphenheight, $height, 0.001);

        $measure = new certificate_pdf();
        $measure->AddPage();
        $measure->setFont('helvetica', '', 30);
        $drawnwidth = $measure->GetStringWidth(self::BULLET_TEXT);
        $this->assertLessThan(126, $drawnwidth);
        $divisor = $refpoint === element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT ? 1 : 2;

        // The cell is the width of the text, and is placed by it.
        $this->assertEqualsWithDelta($drawnwidth + 0.0001, $args[0], 0.000001);
        $this->assertEqualsWithDelta(150 - $drawnwidth / $divisor, $args[2], 0.000001);
        $this->assertSame($alignment, $args[9]);
    }

    /**
     * Test that render_content() still wraps text with bullets that is wider than the configured width.
     */
    public function test_render_content_wraps_bullets_wider_than_the_configured_width(): void {
        $this->resetAfterTest();

        $line = $this->render('W', element_helper::CUSTOMCERT_REF_POINT_TOPCENTER, 'C', 0);
        $height = $this->render(
            self::BULLET_TEXT,
            element_helper::CUSTOMCERT_REF_POINT_TOPCENTER,
            'C',
            100
        );
        $this->assertEqualsWithDelta(2 * $line, $height, 0.001);
    }

    /**
     * Renders text for a student name element, as a certificate does.
     *
     * @param string $content The content.
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     * @param int $width Configured width.
     * @param array|null $args Set to the arguments writeHTMLCell() is called with, when given.
     * @return float The height of the text.
     */
    private function render(string $content, int $refpoint, string $alignment, int $width, ?array &$args = null): float {
        $element = new \customcertelement_studentname\element((object) [
            'id' => 1,
            'pageid' => 1,
            'name' => 'Student name',
            'element' => 'studentname',
            'data' => json_encode(['font' => 'helvetica', 'fontsize' => 30, 'width' => $width]),
            'posx' => 150,
            'posy' => 10,
            'refpoint' => $refpoint,
            'alignment' => $alignment,
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        if ($args !== null) {
            $recorder = $this->getMockBuilder(certificate_pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
            $recorder->method('writeHTMLCell')->willReturnCallback(function (...$callargs) use (&$args) {
                $args = $callargs;
            });
            $recorder->AddPage();
            element_helper::render_content($recorder, $element, $content);
        }

        $pdf = new certificate_pdf();
        $pdf->AddPage();
        element_helper::render_content($pdf, $element, $content);
        return $pdf->getLastH();
    }
}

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

declare(strict_types=1);

namespace mod_customcert;

use TCPDF_FONTS;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * The PDF used to render certificates.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certificate_pdf extends \pdf {
    /**
     * Returns the width of a character in the current font.
     *
     * Write() looks up the width of each character by its Unicode code point, but the core fonts are indexed by
     * the character they are encoded as, which is how GetStringWidth() looks them up. A character above Latin-1,
     * such as a bullet, then gets the default width instead of its own when a line is broken.
     *
     * @param int $char The Unicode code point.
     * @return float
     */
    #[\Override]
    public function getRawCharWidth($char) {
        if ($char > 255 && $this->isunicode && !$this->isUnicodeFont()) {
            $char = TCPDF_FONTS::UTF8ArrToLatin1Arr([$char])[0] ?? $char;
        }
        return parent::getRawCharWidth($char);
    }
}

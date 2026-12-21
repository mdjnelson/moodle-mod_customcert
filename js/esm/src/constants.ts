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
 * Shared constants for the custom certificate rearranger.
 *
 * @module     mod_customcert/constants
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Number of CSS pixels in one millimetre (matches legacy YUI rearranger). */
export const PIXELSINMM = 3.779527559055;

/** Reference point: top-left of the element. */
export const REF_POINT_TOPLEFT = 0;

/** Reference point: top-center of the element. */
export const REF_POINT_TOPCENTER = 1;

/** Reference point: top-right of the element. */
export const REF_POINT_TOPRIGHT = 2;

/** Text alignment left (TCPDF 'L'). */
export const ALIGN_LEFT = 'L';

/** Text alignment center (TCPDF 'C'). */
export const ALIGN_CENTER = 'C';

/** Text alignment right (TCPDF 'R'). */
export const ALIGN_RIGHT = 'R';

/** Keyboard nudge step in millimetres. */
export const KEYBOARD_NUDGE_MM = 1;

/** Keyboard nudge step when Shift is held, in millimetres. */
export const KEYBOARD_NUDGE_MM_LARGE = 5;

/**
 * Pointer movement, in CSS pixels, allowed during a pointer down/up before it is
 * treated as a drag rather than a click. Large enough to tolerate the small
 * incidental movement of a normal mouse click, small enough to still register a
 * deliberate drag promptly.
 */
export const DRAG_THRESHOLD_PX = 8;

/** Display zoom levels offered by the zoom in and zoom out controls, as scale factors. */
export const ZOOM_STEPS = [0.25, 0.5, 0.75, 1, 1.25, 1.5, 2];

/** Smallest zoom Fit to width may choose, so very wide pages still fit narrow screens. */
export const ZOOM_FIT_MIN = 0.01;

/** Most unsaved position changes kept for undo; the oldest are dropped beyond this. */
export const HISTORY_LIMIT = 100;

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
 * Position and refpoint math helpers for the certificate rearranger.
 *
 * Pure functions ported from the legacy YUI/AMD rearranger so drag, keyboard
 * nudging, and save/load round-trips stay consistent with existing certificates.
 *
 * @module     mod_customcert/position
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    ALIGN_CENTER,
    ALIGN_LEFT,
    ALIGN_RIGHT,
    PIXELSINMM,
    REF_POINT_TOPCENTER,
    REF_POINT_TOPLEFT,
    REF_POINT_TOPRIGHT,
    ZOOM_FIT_MIN,
    ZOOM_STEPS,
} from './constants';
import type {CertificatePage} from './types';

/**
 * Convert millimetres to CSS pixels.
 *
 * @param mm Distance in millimetres.
 * @returns Distance in pixels.
 */
export function mmToPx(mm: number): number {
    return mm * PIXELSINMM;
}

/**
 * Convert CSS pixels to millimetres, rounded to the nearest integer.
 *
 * @param px Distance in pixels.
 * @returns Distance in millimetres.
 */
export function pxToMm(px: number): number {
    return Math.round(px / PIXELSINMM);
}

/**
 * Convert a distance measured in the zoomed viewport, such as a pointer delta or a
 * getBoundingClientRect() size, to unscaled page pixels.
 *
 * @param clientPx Distance in viewport pixels.
 * @param scale Display zoom factor applied to the page.
 * @returns Distance in unscaled page pixels.
 */
export function clientToPagePx(clientPx: number, scale: number): number {
    return scale > 0 ? clientPx / scale : clientPx;
}

/**
 * Convert a pointer coordinate in the zoomed viewport to unscaled page pixels, relative to
 * the page's current on-screen origin, so scrolling or re-scaling during a gesture is accounted for.
 *
 * @param clientPx Pointer coordinate in viewport pixels.
 * @param originClientPx Current viewport coordinate of the page's top-left corner on the same axis.
 * @param scale Display zoom factor applied to the page.
 * @returns Coordinate in unscaled page pixels.
 */
export function clientToPagePoint(clientPx: number, originClientPx: number, scale: number): number {
    return clientToPagePx(clientPx - originClientPx, scale);
}

/**
 * The zoom factor at which the whole page width fits the available width, never enlarging
 * the page beyond its actual size. It may be lower than the manual zoom minimum. When the
 * available height is given and known, the whole page height must fit it as well.
 *
 * @param availableWidthPx Width available for the page in CSS pixels.
 * @param page Page geometry in millimetres.
 * @param availableHeightPx Height available for the page in CSS pixels; ignored when unknown (zero or less).
 * @returns Zoom factor, or 1 when the available width is unknown.
 */
export function fitZoom(availableWidthPx: number, page: CertificatePage, availableHeightPx = 0): number {
    const pageWidthPx = mmToPx(page.width);
    if (availableWidthPx <= 0 || pageWidthPx <= 0) {
        return 1;
    }

    const pageHeightPx = mmToPx(page.height);
    let ratio = availableWidthPx / pageWidthPx;
    if (availableHeightPx > 0 && pageHeightPx > 0) {
        ratio = Math.min(ratio, availableHeightPx / pageHeightPx);
    }

    // Rounded down to a whole percentage so the scaled page never overflows by a fraction of a pixel.
    // Fitting may go below the manual zoom minimum so large pages still fit narrow screens.
    return Math.max(ZOOM_FIT_MIN, Math.min(1, Math.floor(ratio * 100) / 100));
}

/**
 * The next zoom step above or below the current zoom factor.
 *
 * @param scale Current zoom factor, which need not be one of the steps (e.g. after fitting).
 * @param direction 1 to zoom in, -1 to zoom out.
 * @returns The next step, or null when there is none in that direction.
 */
export function stepZoom(scale: number, direction: 1 | -1): number | null {
    const epsilon = 1e-6;
    if (direction > 0) {
        return ZOOM_STEPS.find(step => step > scale + epsilon) ?? null;
    }

    const lower = ZOOM_STEPS.filter(step => step < scale - epsilon);

    return lower.length > 0 ? lower[lower.length - 1] : null;
}

/**
 * CSS class encoding the element's reference point.
 *
 * @param refpoint Reference-point constant.
 * @returns Class name used by styles.css.
 */
export function refpointClassName(refpoint: number): string {
    switch (refpoint) {
        case REF_POINT_TOPCENTER:
            return 'refpoint-center';
        case REF_POINT_TOPRIGHT:
            return 'refpoint-right';
        case REF_POINT_TOPLEFT:
        default:
            return 'refpoint-left';
    }
}

/**
 * CSS class encoding the element's text alignment.
 *
 * @param alignment Alignment letter L/C/R.
 * @returns Class name used by styles.css.
 */
export function alignmentClassName(alignment: string): string {
    switch (alignment) {
        case ALIGN_CENTER:
            return 'align-center';
        case ALIGN_RIGHT:
            return 'align-right';
        case ALIGN_LEFT:
        default:
            return 'align-left';
    }
}

/**
 * Effective rendered width in pixels, capped by the optional max width in mm.
 *
 * @param measuredWidthPx Measured DOM width in pixels.
 * @param maxWidthMm Optional max width in millimetres.
 * @returns Width to use for refpoint offset calculations.
 */
export function effectiveNodeWidthPx(measuredWidthPx: number, maxWidthMm: number | null | undefined): number {
    const maxWidthPx = maxWidthMm ? mmToPx(maxWidthMm) : 0;
    if (maxWidthPx && measuredWidthPx > maxWidthPx) {
        return maxWidthPx;
    }
    return measuredWidthPx;
}

/**
 * Convert a stored mm position (at the refpoint) into a left offset in pixels
 * from the PDF origin for absolutely positioning the element box.
 *
 * Mirrors the legacy YUI setpositions()/rearrange-area _setPosition() logic.
 *
 * @param posxMm Stored X position in mm (at the refpoint).
 * @param refpoint Reference-point constant.
 * @param nodeWidthPx Element width in pixels (already effective/capped).
 * @returns Left offset in pixels relative to the PDF origin.
 */
export function leftPxFromPosxMm(posxMm: number, refpoint: number, nodeWidthPx: number): number {
    let posx = mmToPx(posxMm);

    switch (refpoint) {
        case REF_POINT_TOPCENTER:
            posx -= nodeWidthPx / 2;
            break;
        case REF_POINT_TOPRIGHT:
            // Legacy code subtracted nodewidth then added 2px for the right refpoint.
            posx = posx - nodeWidthPx + 2;
            break;
        default:
            break;
    }

    return posx;
}

/**
 * Convert a stored mm Y position into a top offset in pixels from the PDF origin.
 *
 * @param posyMm Stored Y position in millimetres.
 * @returns Top offset in pixels relative to the PDF origin.
 */
export function topPxFromPosyMm(posyMm: number): number {
    return mmToPx(posyMm);
}

/**
 * PDF page boundaries in pixels relative to the PDF origin (0,0 top-left).
 *
 * @param page Page geometry in millimetres.
 * @returns Left/right/top/bottom edges in pixels.
 */
export function pageBoundariesPx(page: CertificatePage): {
    left: number;
    right: number;
    top: number;
    bottom: number;
} {
    const widthPx = mmToPx(page.width);
    const heightPx = mmToPx(page.height);
    const left = mmToPx(page.leftmargin || 0);
    const right = widthPx - mmToPx(page.rightmargin || 0);

    return {
        left,
        right,
        top: 0,
        bottom: heightPx,
    };
}

/** Element position in whole millimetres, at its reference point. */
export type PositionMm = {
    posx: number;
    posy: number;
};

/** A position after applying the page constraints. */
export type ConstrainedPosition = PositionMm & {
    /** True when the requested position had to be changed to respect the page bounds. */
    constrained: boolean;
};

/** Tolerance for floating-point error when converting pixel bounds to whole millimetres. */
const LIMIT_EPSILON_MM = 1e-6;

/**
 * Range of whole-mm stored positions that keep the element box inside the usable PDF area.
 *
 * The minimum is rounded up and the maximum down, so no permitted position lets the element
 * extend past a margin or page edge. The box is the one the PDF places at the reference point
 * (left edge, centre or right edge at X); the legacy 2px preview adjustment for the right
 * reference point is not part of it, so a right-referenced element can sit exactly on the
 * right margin. For an element larger than the usable area on an axis, min is greater than max.
 *
 * @param refpoint Reference-point constant.
 * @param widthPx Rendered element width in pixels.
 * @param heightPx Rendered element height in pixels.
 * @param page Page geometry in millimetres.
 * @returns Minimum and maximum X and Y positions in millimetres.
 */
export function positionLimitsMm(refpoint: number, widthPx: number, heightPx: number, page: CertificatePage): {
    minx: number;
    maxx: number;
    miny: number;
    maxy: number;
} {
    const bounds = pageBoundariesPx(page);
    let offset = 0;
    if (refpoint === REF_POINT_TOPCENTER) {
        offset = widthPx / 2;
    } else if (refpoint === REF_POINT_TOPRIGHT) {
        offset = widthPx;
    }

    // Adding 0 turns a -0 result (e.g. for the top edge) into 0.
    const ceilMm = (px: number) => Math.ceil((px / PIXELSINMM) - LIMIT_EPSILON_MM) + 0;
    const floorMm = (px: number) => Math.floor((px / PIXELSINMM) + LIMIT_EPSILON_MM);

    return {
        minx: ceilMm(bounds.left + offset),
        maxx: floorMm(bounds.right - widthPx + offset),
        miny: ceilMm(bounds.top),
        maxy: floorMm(bounds.bottom - heightPx),
    };
}

/**
 * Constrain one axis. The current value always stays allowed, so an element that is
 * already out of bounds (or oversized) never jumps: it may move towards the usable
 * area but not further away from it.
 *
 * @param value Requested value.
 * @param current Current value.
 * @param min Smallest in-bounds value.
 * @param max Largest in-bounds value.
 * @returns Constrained value.
 */
function constrainAxis(value: number, current: number, min: number, max: number): number {
    // An oversized element may be placed anywhere it still covers the whole usable area.
    const low = Math.min(min, max, current);
    const high = Math.max(min, max, current);

    return Math.min(Math.max(value, low), high);
}

/**
 * Constrain a requested position to the usable PDF area.
 *
 * Shared by drag, keyboard nudging and typed coordinates so all three agree.
 *
 * @param target Requested position in mm.
 * @param current Current position in mm.
 * @param refpoint Reference-point constant.
 * @param widthPx Rendered element width in pixels.
 * @param heightPx Rendered element height in pixels.
 * @param page Page geometry in millimetres.
 * @returns Constrained position and whether it differs from the request.
 */
export function constrainPosition(
    target: PositionMm,
    current: PositionMm,
    refpoint: number,
    widthPx: number,
    heightPx: number,
    page: CertificatePage,
): ConstrainedPosition {
    const limits = positionLimitsMm(refpoint, widthPx, heightPx, page);
    const posx = constrainAxis(target.posx, current.posx, limits.minx, limits.maxx);
    const posy = constrainAxis(target.posy, current.posy, limits.miny, limits.maxy);

    return {posx, posy, constrained: posx !== target.posx || posy !== target.posy};
}

/**
 * Whether a stored position lies outside the usable PDF area for the element's size.
 *
 * @param position Position in mm.
 * @param refpoint Reference-point constant.
 * @param widthPx Rendered element width in pixels.
 * @param heightPx Rendered element height in pixels.
 * @param page Page geometry in millimetres.
 * @returns True when the element extends beyond the margins or page edges.
 */
export function isPositionOutOfBounds(
    position: PositionMm,
    refpoint: number,
    widthPx: number,
    heightPx: number,
    page: CertificatePage,
): boolean {
    const limits = positionLimitsMm(refpoint, widthPx, heightPx, page);

    return position.posx < limits.minx || position.posx > limits.maxx
        || position.posy < limits.miny || position.posy > limits.maxy;
}

/** Edges of a rectangle in viewport coordinates, as returned by getBoundingClientRect(). */
export type ClientEdges = {
    top: number;
    right: number;
    bottom: number;
    left: number;
};

/**
 * Whether one axis of a rectangle is visible within a clipping range: either it fits entirely,
 * or it is larger than the range and already overlaps it (so scrolling cannot show more of it).
 *
 * @param start Rectangle start edge.
 * @param end Rectangle end edge.
 * @param clipStart Clipping range start edge.
 * @param clipEnd Clipping range end edge.
 * @returns True when no scrolling along this axis would improve visibility.
 */
function isAxisVisible(start: number, end: number, clipStart: number, clipEnd: number): boolean {
    if (start >= clipStart && end <= clipEnd) {
        return true;
    }

    return end - start > clipEnd - clipStart && start < clipEnd && end > clipStart;
}

/**
 * Whether a rectangle is visible within every one of the given clipping rectangles, such as the
 * browser viewport and the scrollable canvas container.
 *
 * @param rect Element rectangle.
 * @param clips Clipping rectangles.
 * @returns True when the element does not need scrolling into view.
 */
export function isRectVisibleWithin(rect: ClientEdges, clips: ClientEdges[]): boolean {
    return clips.every(clip => isAxisVisible(rect.left, rect.right, clip.left, clip.right)
        && isAxisVisible(rect.top, rect.bottom, clip.top, clip.bottom));
}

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
 * Tests for certificate rearranger position helpers.
 *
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
} from '../src/constants';
import {
    alignmentClassName,
    clientToPagePoint,
    clientToPagePx,
    constrainPosition,
    effectiveNodeWidthPx,
    fitZoom,
    isPositionOutOfBounds,
    isRectVisibleWithin,
    leftPxFromPosxMm,
    mmToPx,
    pageBoundariesPx,
    positionLimitsMm,
    pxToMm,
    refpointClassName,
    stepZoom,
    topPxFromPosyMm,
} from '../src/position';
import type {CertificatePage} from '../src/types';

const page: CertificatePage = {
    width: 210,
    height: 297,
    leftmargin: 10,
    rightmargin: 15,
};

describe('position helpers', () => {
    describe('unit conversion', () => {
        it('converts millimetres to pixels using the legacy constant', () => {
            expect(mmToPx(1)).toBeCloseTo(PIXELSINMM);
            expect(mmToPx(10)).toBeCloseTo(10 * PIXELSINMM);
        });

        it('converts pixels to rounded millimetres', () => {
            expect(pxToMm(PIXELSINMM)).toBe(1);
            expect(pxToMm(PIXELSINMM * 10.4)).toBe(10);
            expect(pxToMm(PIXELSINMM * 10.5)).toBe(11);
        });
    });

    describe('class name helpers', () => {
        it('maps refpoints to CSS classes', () => {
            expect(refpointClassName(REF_POINT_TOPLEFT)).toBe('refpoint-left');
            expect(refpointClassName(REF_POINT_TOPCENTER)).toBe('refpoint-center');
            expect(refpointClassName(REF_POINT_TOPRIGHT)).toBe('refpoint-right');
            expect(refpointClassName(99)).toBe('refpoint-left');
        });

        it('maps alignments to CSS classes', () => {
            expect(alignmentClassName(ALIGN_LEFT)).toBe('align-left');
            expect(alignmentClassName(ALIGN_CENTER)).toBe('align-center');
            expect(alignmentClassName(ALIGN_RIGHT)).toBe('align-right');
            expect(alignmentClassName('X')).toBe('align-left');
        });
    });

    describe('refpoint offsets', () => {
        it('keeps left refpoint at the stored x position', () => {
            const left = leftPxFromPosxMm(50, REF_POINT_TOPLEFT, 100);
            expect(left).toBeCloseTo(mmToPx(50));
        });

        it('offsets center refpoint by half the node width', () => {
            const left = leftPxFromPosxMm(50, REF_POINT_TOPCENTER, 100);
            expect(left).toBeCloseTo(mmToPx(50) - 50);
        });

        it('offsets right refpoint by the node width minus 2px', () => {
            const left = leftPxFromPosxMm(50, REF_POINT_TOPRIGHT, 100);
            expect(left).toBeCloseTo(mmToPx(50) - 100 + 2);
        });

        it('converts y positions without refpoint adjustment', () => {
            expect(topPxFromPosyMm(20)).toBeCloseTo(mmToPx(20));
        });
    });

    describe('effective width', () => {
        it('returns the measured width when no max width is set', () => {
            expect(effectiveNodeWidthPx(120, null)).toBe(120);
            expect(effectiveNodeWidthPx(120, undefined)).toBe(120);
            expect(effectiveNodeWidthPx(120, 0)).toBe(120);
        });

        it('caps the measured width when it exceeds the max width in mm', () => {
            const maxMm = 10;
            expect(effectiveNodeWidthPx(mmToPx(20), maxMm)).toBeCloseTo(mmToPx(maxMm));
            expect(effectiveNodeWidthPx(mmToPx(5), maxMm)).toBeCloseTo(mmToPx(5));
        });
    });

    describe('page bounds', () => {
        it('computes usable boundaries including margins', () => {
            const bounds = pageBoundariesPx(page);
            expect(bounds.left).toBeCloseTo(mmToPx(10));
            expect(bounds.right).toBeCloseTo(mmToPx(210) - mmToPx(15));
            expect(bounds.top).toBe(0);
            expect(bounds.bottom).toBeCloseTo(mmToPx(297));
        });
    });

    describe('position constraints', () => {
        const marginPage: CertificatePage = {width: 210, height: 297, leftmargin: 10, rightmargin: 10};

        it.each([
            [REF_POINT_TOPLEFT, 10, 173],
            [REF_POINT_TOPCENTER, 24, 186],
            [REF_POINT_TOPRIGHT, 37, 200],
        ])('computes in-bounds mm limits for refpoint %i including margins', (refpoint, minx, maxx) => {
            expect(positionLimitsMm(refpoint, 100, 20, marginPage)).toEqual({minx, maxx, miny: 0, maxy: 291});
        });

        it.each([REF_POINT_TOPLEFT, REF_POINT_TOPCENTER, REF_POINT_TOPRIGHT])(
            'keeps the rendered element inside the margins at every permitted limit for refpoint %i',
            (refpoint) => {
                const bounds = pageBoundariesPx(marginPage);
                const limits = positionLimitsMm(refpoint, 100, 20, marginPage);
                // The right refpoint preview is shifted by the legacy 2px; the PDF box itself is not.
                const previewShift = refpoint === REF_POINT_TOPRIGHT ? 2 : 0;
                const edges = (posx: number, posy: number) => {
                    const left = leftPxFromPosxMm(posx, refpoint, 100) - previewShift;
                    const top = topPxFromPosyMm(posy);

                    return {left, right: left + 100, top, bottom: top + 20};
                };
                const tolerance = 1e-9;

                const min = edges(limits.minx, limits.miny);
                const max = edges(limits.maxx, limits.maxy);
                expect(min.left).toBeGreaterThanOrEqual(bounds.left - tolerance);
                expect(min.top).toBeGreaterThanOrEqual(bounds.top);
                expect(max.right).toBeLessThanOrEqual(bounds.right + tolerance);
                expect(max.bottom).toBeLessThanOrEqual(bounds.bottom);

                // One more millimetre in any direction crosses a boundary.
                expect(edges(limits.minx - 1, 0).left).toBeLessThan(bounds.left);
                expect(edges(limits.maxx + 1, 0).right).toBeGreaterThan(bounds.right);
                expect(edges(0, limits.maxy + 1).bottom).toBeGreaterThan(bounds.bottom);
            },
        );

        it('leaves in-bounds positions unchanged', () => {
            expect(constrainPosition({posx: 50, posy: 60}, {posx: 20, posy: 30}, REF_POINT_TOPLEFT, 100, 20, marginPage))
                .toEqual({posx: 50, posy: 60, constrained: false});
        });

        it('clamps requests beyond the margins and page edges and reports the constraint', () => {
            expect(constrainPosition({posx: -40, posy: 400}, {posx: 20, posy: 30}, REF_POINT_TOPLEFT, 100, 20, marginPage))
                .toEqual({posx: 10, posy: 291, constrained: true});
            expect(constrainPosition({posx: 500, posy: -1}, {posx: 100, posy: 30}, REF_POINT_TOPRIGHT, 100, 20, marginPage))
                .toEqual({posx: 200, posy: 0, constrained: true});
        });

        it('never moves an already out-of-bounds element further out, but allows moving it back', () => {
            const current = {posx: 5, posy: 295};

            expect(constrainPosition(current, current, REF_POINT_TOPLEFT, 100, 20, marginPage))
                .toEqual({...current, constrained: false});
            expect(constrainPosition({posx: 4, posy: 296}, current, REF_POINT_TOPLEFT, 100, 20, marginPage))
                .toEqual({...current, constrained: true});
            expect(constrainPosition({posx: 6, posy: 294}, current, REF_POINT_TOPLEFT, 100, 20, marginPage))
                .toEqual({posx: 6, posy: 294, constrained: false});
        });

        it('keeps an oversized element in place and only lets it move while it still covers the usable area', () => {
            // A 210mm-wide background is wider than the 190mm usable width.
            const width = mmToPx(210);
            const current = {posx: 0, posy: 0};

            expect(positionLimitsMm(REF_POINT_TOPLEFT, width, 20, marginPage)).toMatchObject({minx: 10, maxx: -10});
            expect(constrainPosition(current, current, REF_POINT_TOPLEFT, width, 20, marginPage))
                .toEqual({...current, constrained: false});
            expect(constrainPosition({posx: 8, posy: 0}, current, REF_POINT_TOPLEFT, width, 20, marginPage))
                .toEqual({posx: 8, posy: 0, constrained: false});
            expect(constrainPosition({posx: 30, posy: 0}, current, REF_POINT_TOPLEFT, width, 20, marginPage))
                .toEqual({posx: 10, posy: 0, constrained: true});
        });

        it('detects positions outside the usable area', () => {
            expect(isPositionOutOfBounds({posx: 10, posy: 0}, REF_POINT_TOPLEFT, 100, 20, marginPage)).toBe(false);
            expect(isPositionOutOfBounds({posx: 9, posy: 0}, REF_POINT_TOPLEFT, 100, 20, marginPage)).toBe(true);
            expect(isPositionOutOfBounds({posx: 173, posy: 291}, REF_POINT_TOPLEFT, 100, 20, marginPage)).toBe(false);
            // Rounding to the nearest mm would allow these, but the element would cross the margin or page edge.
            expect(isPositionOutOfBounds({posx: 174, posy: 0}, REF_POINT_TOPLEFT, 100, 20, marginPage)).toBe(true);
            expect(isPositionOutOfBounds({posx: 10, posy: 292}, REF_POINT_TOPLEFT, 100, 20, marginPage)).toBe(true);
            expect(isPositionOutOfBounds({posx: 200, posy: 293}, REF_POINT_TOPRIGHT, 100, 20, marginPage)).toBe(true);
            expect(isPositionOutOfBounds({posx: 0, posy: 0}, REF_POINT_TOPLEFT, mmToPx(210), 20, marginPage)).toBe(true);
        });
    });

    describe('isRectVisibleWithin', () => {
        const viewport = {top: 0, left: 0, bottom: 800, right: 1000};
        const container = {top: 100, left: 0, bottom: 700, right: 400};

        it('is visible when the rectangle fits inside every clip', () => {
            expect(isRectVisibleWithin({top: 150, left: 10, bottom: 170, right: 60}, [viewport, container])).toBe(true);
        });

        it('is hidden when the rectangle is outside one of the clips', () => {
            expect(isRectVisibleWithin({top: 150, left: 500, bottom: 170, right: 560}, [viewport, container])).toBe(false);
            expect(isRectVisibleWithin({top: 900, left: 10, bottom: 920, right: 60}, [viewport, container])).toBe(false);
        });

        it('is hidden when a rectangle that fits is only partly visible', () => {
            expect(isRectVisibleWithin({top: 150, left: 380, bottom: 170, right: 420}, [container])).toBe(false);
        });

        it('is visible when a rectangle larger than the clip already overlaps it', () => {
            expect(isRectVisibleWithin({top: 50, left: -100, bottom: 900, right: 900}, [container])).toBe(true);
            expect(isRectVisibleWithin({top: 50, left: 500, bottom: 900, right: 1500}, [container])).toBe(false);
        });
    });

    describe('display zoom', () => {
        const scales = [0.5, 1, 1.5];

        it.each(scales)('converts viewport distances to unscaled page pixels at %p', (scale) => {
            expect(clientToPagePx(100 * scale, scale)).toBeCloseTo(100);
            expect(clientToPagePx(-40 * scale, scale)).toBeCloseTo(-40);
        });

        it('leaves distances unchanged for an invalid scale', () => {
            expect(clientToPagePx(100, 0)).toBe(100);
        });

        it.each(scales)('round-trips every whole-mm pointer movement at %p', (scale) => {
            for (let mm = -60; mm <= 60; mm++) {
                const start = clientToPagePoint(300, 120, scale);
                const end = clientToPagePoint(300 + (mmToPx(mm) * scale), 120, scale);
                expect(pxToMm(end - start)).toBe(mm);
            }
        });

        it('measures pointer points against the current page origin, so scrolling changes the result', () => {
            expect(clientToPagePoint(400, 100, 1.5)).toBeCloseTo(200);
            // The page scrolled 30 viewport px left under a stationary pointer: 20 page px further along.
            expect(clientToPagePoint(400, 70, 1.5)).toBeCloseTo(220);
        });

        it.each(
            scales.flatMap(scale => [REF_POINT_TOPLEFT, REF_POINT_TOPCENTER, REF_POINT_TOPRIGHT].map(refpoint => [scale, refpoint])),
        )('keeps the same limits and positions for a measured element at %p, refpoint %p', (scale, refpoint) => {
            // A 100 x 20 px element, as measured in the viewport at this zoom.
            const width = clientToPagePx(100 * scale, scale);
            const height = clientToPagePx(20 * scale, scale);
            const expected = positionLimitsMm(refpoint, 100, 20, page);

            expect(positionLimitsMm(refpoint, width, height, page)).toEqual(expected);

            const current = {posx: 100, posy: 100};
            const moved = constrainPosition(
                {posx: current.posx + pxToMm(-5000 / scale), posy: current.posy + pxToMm(5000 / scale)},
                current,
                refpoint,
                width,
                height,
                page,
            );
            expect(moved).toEqual({posx: expected.minx, posy: expected.maxy, constrained: true});

            // The element box at the left limit starts on the left margin whatever the zoom.
            expect(leftPxFromPosxMm(expected.minx, refpoint, width)).toBeGreaterThanOrEqual(mmToPx(page.leftmargin) - 1e-6);
        });

        it('fits portrait, landscape and custom page widths without enlarging them', () => {
            const portrait = {...page, width: 210};
            const landscape = {...page, width: 297};
            const custom = {...page, width: 500};

            expect(fitZoom(375, portrait)).toBe(0.47);
            expect(fitZoom(1200, portrait)).toBe(1);
            expect(fitZoom(800, landscape)).toBe(0.71);
            expect(fitZoom(1600, landscape)).toBe(1);
            expect(fitZoom(1200, custom)).toBe(0.63);
            // Fit may go below the manual minimum so a large custom page still fits a narrow screen.
            expect(fitZoom(375, custom)).toBe(0.19);
            for (const width of [320, 375, 768, 1024, 1440]) {
                for (const fitted of [portrait, landscape, custom, {...page, width: 1000}, {...page, width: 2000}]) {
                    const scale = fitZoom(width, fitted);
                    expect(mmToPx(fitted.width) * scale).toBeLessThanOrEqual(width);
                }
            }
        });

        it('fits the whole page when the available height is known, never enlarging it', () => {
            // A4 portrait is 210 x 297 mm, which is about 793.7 x 1122.5 px.
            const portrait = {...page, width: 210, height: 297};
            const landscape = {...page, width: 297, height: 210};

            expect(fitZoom(1200, portrait, 600)).toBe(0.53);
            expect(fitZoom(400, portrait, 1200)).toBe(0.5);
            expect(fitZoom(1200, portrait, 2000)).toBe(1);
            expect(fitZoom(1200, landscape, 600)).toBe(0.75);
            expect(fitZoom(1600, landscape, 1000)).toBe(1);
            for (const [width, height] of [[320, 480], [800, 500], [1440, 700], [1920, 900]]) {
                for (const fitted of [portrait, landscape, {...page, width: 500, height: 100}]) {
                    const scale = fitZoom(width, fitted, height);
                    expect(mmToPx(fitted.width) * scale).toBeLessThanOrEqual(width);
                    expect(mmToPx(fitted.height) * scale).toBeLessThanOrEqual(height);
                }
            }
        });

        it('fits the width alone when the available height is unknown', () => {
            const portrait = {...page, width: 210, height: 297};

            expect(fitZoom(400, portrait, 0)).toBe(fitZoom(400, portrait));
            expect(fitZoom(1200, portrait, -1)).toBe(1);
        });

        it('keeps the actual size when the available width is unknown', () => {
            expect(fitZoom(0, page)).toBe(1);
        });

        it('steps between zoom levels, including from a fitted zoom', () => {
            expect(stepZoom(1, 1)).toBe(1.25);
            expect(stepZoom(1, -1)).toBe(0.75);
            expect(stepZoom(0.71, 1)).toBe(0.75);
            expect(stepZoom(0.71, -1)).toBe(0.5);
            expect(stepZoom(2, 1)).toBeNull();
            expect(stepZoom(0.25, -1)).toBeNull();
        });
    });
});

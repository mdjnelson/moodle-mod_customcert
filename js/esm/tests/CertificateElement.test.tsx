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
 * Tests for pointer-driven click-vs-drag behaviour on the certificate element.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, fireEvent, render, screen} from '@testing-library/react';
import CertificateElement from '../src/CertificateElement';
import {positionLimitsMm} from '../src/position';
import type {CertificateElement as CertificateElementData, CertificatePage} from '../src/types';

const page: CertificatePage = {
    width: 210,
    height: 297,
    leftmargin: 0,
    rightmargin: 0,
};

const element: CertificateElementData = {
    id: 21,
    name: 'Course name',
    posx: 20,
    posy: 30,
    width: null,
    refpoint: 0,
    alignment: 'L',
    html: '<span class="preview">Course name</span>',
};

/**
 * Dispatches a pointerdown/(optional move)/pointerup sequence on a node, mirroring a real
 * mouse interaction rather than a synthetic fireEvent.click().
 *
 * @param node Target DOM node.
 * @param options Coordinates for the down/up events and an optional intermediate move.
 */
function firePointerSequence(node: Element, options: {
    downX: number;
    downY: number;
    moveX?: number;
    moveY?: number;
    upX: number;
    upY: number;
    cancel?: boolean;
}) {
    const pointerId = 1;
    act(() => {
        node.dispatchEvent(new MouseEvent('pointerdown', {
            bubbles: true,
            cancelable: true,
            clientX: options.downX,
            clientY: options.downY,
            // @ts-expect-error jsdom's MouseEvent does not type pointerId.
            pointerId,
            button: 0,
        }));
        if (options.moveX !== undefined && options.moveY !== undefined) {
            node.dispatchEvent(new MouseEvent('pointermove', {
                bubbles: true,
                cancelable: true,
                clientX: options.moveX,
                clientY: options.moveY,
                // @ts-expect-error jsdom's MouseEvent does not type pointerId.
                pointerId,
            }));
        }
        node.dispatchEvent(new MouseEvent(options.cancel ? 'pointercancel' : 'pointerup', {
            bubbles: true,
            cancelable: true,
            clientX: options.upX,
            clientY: options.upY,
            // @ts-expect-error jsdom's MouseEvent does not type pointerId.
            pointerId,
            button: 0,
        }));
        if (!options.cancel) {
            // Real browsers always fire a click after a pointerdown/pointerup pair on the same
            // target; it is up to the component to ignore it when a drag actually occurred.
            node.dispatchEvent(new MouseEvent('click', {
                bubbles: true,
                cancelable: true,
                clientX: options.upX,
                clientY: options.upY,
                button: 0,
            }));
        }
    });
}

describe('CertificateElement pointer interaction', () => {
    beforeEach(() => {
        mockString('draggableelement', 'mod_customcert', 'draggable element');
        mockString('elementdefaultname', 'mod_customcert', 'Element 21');

        // Jsdom does not implement pointer capture; provide harmless no-op stubs.
        HTMLElement.prototype.setPointerCapture = jest.fn();
        HTMLElement.prototype.releasePointerCapture = jest.fn();
        HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);
        jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
            left: 0,
            top: 0,
            right: 100,
            bottom: 20,
            width: 100,
            height: 20,
            x: 0,
            y: 0,
            toJSON: () => ({}),
        });
    });

    it('selects the element on a stationary pointer down/up', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        firePointerSequence(node, {downX: 50, downY: 10, upX: 50, upY: 10});

        expect(onSelect).toHaveBeenCalledWith(21);
        expect(onPositionChange).not.toHaveBeenCalled();
    });

    it('still selects the element when the pointer moves slightly during a click', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        // Small incidental movement (well under the drag threshold) during a real click.
        firePointerSequence(node, {downX: 50, downY: 10, moveX: 52, moveY: 11, upX: 52, upY: 11});

        expect(onSelect).toHaveBeenCalledWith(21);
        expect(onPositionChange).not.toHaveBeenCalled();
    });

    it('treats a deliberate large pointer movement as a drag that selects the element once', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        firePointerSequence(node, {downX: 50, downY: 10, moveX: 90, moveY: 40, upX: 90, upY: 40});

        expect(onSelect).toHaveBeenCalledTimes(1);
        expect(onSelect).toHaveBeenCalledWith(21);
        expect(onPositionChange).toHaveBeenCalledWith(21, expect.any(Number), expect.any(Number), false);
    });

    it('commits a drag and selects once when movement is only observed at pointerup', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        // No intermediate pointermove is dispatched; the movement beyond the drag threshold
        // is only visible from the pointerdown/pointerup coordinates.
        firePointerSequence(node, {downX: 50, downY: 10, upX: 90, upY: 40});

        expect(onPositionChange).toHaveBeenCalledWith(21, expect.any(Number), expect.any(Number), false);
        expect(onSelect).toHaveBeenCalledTimes(1);
    });

    it('restores the original position without committing when the pointer gesture is cancelled', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});
        const {left, top} = node.style;

        firePointerSequence(node, {
            downX: 50,
            downY: 10,
            moveX: 90,
            moveY: 40,
            upX: 90,
            upY: 40,
            cancel: true,
        });

        expect(onPositionChange).not.toHaveBeenCalled();
        expect(node.style.left).toBe(left);
        expect(node.style.top).toBe(top);
        expect(node).not.toHaveClass('is-dragging');
    });

    it('restores the original position without committing when pointer capture is lost mid-drag', () => {
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={jest.fn()}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});
        const {left, top} = node.style;
        const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

        act(() => {
            node.dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
            node.dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 90, clientY: 40}));
        });
        expect(node.style.left).not.toBe(left);

        act(() => {
            node.dispatchEvent(new MouseEvent('lostpointercapture', pointer));
            // A late pointerup for the lost gesture must not commit either.
            node.dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 90, clientY: 40}));
        });

        expect(onPositionChange).not.toHaveBeenCalled();
        expect(node.style.left).toBe(left);
        expect(node.style.top).toBe(top);
    });

    it('leaves the arrow keys to the editor, which moves the element', () => {
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={true}
                onSelect={jest.fn()}
                onDeselect={jest.fn()}
            />,
        );

        const proceeded = fireEvent.keyDown(screen.getByRole('button', {name: 'Course name'}), {key: 'ArrowRight'});

        expect(proceeded).toBe(true);
        expect(onPositionChange).not.toHaveBeenCalled();
    });

    it('selects the element on a click without a preceding pointer press', () => {
        const onSelect = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={jest.fn()}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        // Assistive technology can activate a button with a click alone.
        act(() => {
            node.click();
        });

        expect(onSelect).toHaveBeenCalledTimes(1);
        expect(onSelect).toHaveBeenCalledWith(21);
    });

    it('draws the selection indicator in the supplied layer, not inside the element', () => {
        const layer = document.createElement('div');
        document.body.append(layer);
        const {rerender} = render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={jest.fn()}
                selected={true}
                selectionLayer={layer}
                onSelect={jest.fn()}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});
        const indicator = layer.querySelector('.rearrange-selection-indicator') as HTMLElement;

        expect(indicator).not.toBeNull();
        expect(indicator).toHaveClass('refpoint-left');
        expect(indicator.style.left).toBe(node.style.left);
        expect(indicator.style.top).toBe(node.style.top);
        expect(indicator.style.width).toBe('100px');
        expect(indicator.style.height).toBe('20px');
        expect(node.innerHTML).toBe(element.html);

        rerender(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={jest.fn()}
                selected={false}
                selectionLayer={layer}
                onSelect={jest.fn()}
                onDeselect={jest.fn()}
            />,
        );
        expect(layer.querySelector('.rearrange-selection-indicator')).toBeNull();
        layer.remove();
    });

    it('renders the opaque server-rendered preview directly inside the interactive wrapper', () => {
        // Real browser CSS hit-testing (i.e. that `pointer-events: none` on descendants of
        // `.element` actually routes clicks on the preview to the `.element` wrapper itself) is
        // not something JSDOM can verify; that behaviour was checked manually/with a real
        // browser. This test instead asserts the DOM structure the CSS fix depends on: the
        // preview HTML is a direct child of the interactive `.element` wrapper (matching the
        // structure used before this fix, so third-party CSS relying on it keeps working), and
        // that wrapper node (not the preview content) is the one exposing the pointer/keyboard
        // handlers.
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={jest.fn()}
                selected={false}
                onSelect={jest.fn()}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        expect(node.innerHTML).toBe(element.html);
        // The wrapper is the interactive/focusable node; the preview content has no handlers of
        // its own.
        expect(node.tabIndex).toBe(0);
        expect(node.firstElementChild?.getAttribute('tabindex')).toBeNull();
    });

    it('leaves a preview out of the tab order when it is not focusable, and keeps it selectable', () => {
        const onSelect = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={jest.fn()}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
                focusable={false}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        expect(node.tabIndex).toBe(-1);
        fireEvent.click(node);
        expect(onSelect).toHaveBeenCalledWith(element.id);
    });

    it('selects the element when clicking the reference-point marker area (the wrapper itself)', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        // The reference-point marker is rendered as a ::before pseudo-element on the wrapper
        // itself, so a click there targets the wrapper directly rather than its content.
        firePointerSequence(node, {downX: 5, downY: 2, upX: 5, upY: 2});

        expect(onSelect).toHaveBeenCalledTimes(1);
        expect(onSelect).toHaveBeenCalledWith(21);
        expect(onPositionChange).not.toHaveBeenCalled();
    });

    it('does not fire onSelect more than once for a single click', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        firePointerSequence(node, {downX: 50, downY: 10, upX: 50, upY: 10});

        expect(onSelect).toHaveBeenCalledTimes(1);
    });

    it('selects the element when Enter is pressed', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        act(() => {
            node.dispatchEvent(new KeyboardEvent('keydown', {bubbles: true, cancelable: true, key: 'Enter'}));
        });

        expect(onSelect).toHaveBeenCalledWith(21);
        expect(onPositionChange).not.toHaveBeenCalled();
    });

    it('selects the element when Space is pressed', () => {
        const onSelect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        act(() => {
            node.dispatchEvent(new KeyboardEvent('keydown', {bubbles: true, cancelable: true, key: ' '}));
        });

        expect(onSelect).toHaveBeenCalledWith(21);
        expect(onPositionChange).not.toHaveBeenCalled();
    });

    it('leaves Enter and Space to a field inside the element, and still selects from its other content', () => {
        const onSelect = jest.fn();
        render(
            <CertificateElement
                element={{...element, html: '<input class="inner"><textarea class="area"></textarea><span class="plain">Name</span>'}}
                page={page}
                onPositionChange={jest.fn()}
                selected={false}
                onSelect={onSelect}
                onDeselect={jest.fn()}
            />,
        );

        for (const selector of ['.inner', '.area']) {
            for (const key of ['Enter', ' ']) {
                expect(fireEvent.keyDown(document.querySelector(selector) as Element, {key})).toBe(true);
            }
        }

        expect(onSelect).not.toHaveBeenCalled();

        for (const target of [screen.getByRole('button', {name: 'Course name'}), document.querySelector('.plain') as Element]) {
            for (const key of ['Enter', ' ']) {
                expect(fireEvent.keyDown(target, {key})).toBe(false);
            }
        }

        expect(onSelect).toHaveBeenCalledTimes(4);
        expect(onSelect).toHaveBeenCalledWith(21);
    });

    it('marks the selected element and clears the selection with Escape', () => {
        const onSelect = jest.fn();
        const onDeselect = jest.fn();
        const onPositionChange = jest.fn();
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={onPositionChange}
                selected={true}
                onSelect={onSelect}
                onDeselect={onDeselect}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});
        const left = node.style.left;
        const top = node.style.top;

        expect(node).toHaveClass('is-selected');
        expect(node).toHaveAttribute('aria-pressed', 'true');

        act(() => {
            node.dispatchEvent(new KeyboardEvent('keydown', {bubbles: true, cancelable: true, key: 'Escape'}));
        });

        expect(onDeselect).toHaveBeenCalledTimes(1);
        expect(onSelect).not.toHaveBeenCalled();
        expect(onPositionChange).not.toHaveBeenCalled();
        expect(node.style.left).toBe(left);
        expect(node.style.top).toBe(top);
    });

    it('leaves Escape alone while the editor shortcuts are disabled, and clears the selection again once enabled', () => {
        const onDeselect = jest.fn();
        const props = {element, page, onPositionChange: jest.fn(), selected: true, onSelect: jest.fn(), onDeselect};
        const {rerender} = render(<CertificateElement {...props} shortcutsEnabled={false} />);
        const node = screen.getByRole('button', {name: 'Course name'});

        expect(fireEvent.keyDown(node, {key: 'Escape'})).toBe(true);
        expect(onDeselect).not.toHaveBeenCalled();

        rerender(<CertificateElement {...props} shortcutsEnabled={true} />);
        expect(fireEvent.keyDown(node, {key: 'Escape'})).toBe(false);
        expect(onDeselect).toHaveBeenCalledTimes(1);
    });

    it('leaves Escape to a field, menu or dialogue inside the element', () => {
        const onDeselect = jest.fn();
        render(
            <CertificateElement
                element={{...element, html: '<input class="inner"><dialog><button class="close"></button></dialog>'}}
                page={page}
                onPositionChange={jest.fn()}
                selected={true}
                onSelect={jest.fn()}
                onDeselect={onDeselect}
            />,
        );

        for (const selector of ['.inner', '.close']) {
            expect(fireEvent.keyDown(document.querySelector(selector) as Element, {key: 'Escape'})).toBe(true);
        }

        expect(onDeselect).not.toHaveBeenCalled();
    });

    it('is not marked as selected when another element is selected', () => {
        render(
            <CertificateElement
                element={element}
                page={page}
                onPositionChange={jest.fn()}
                selected={false}
                onSelect={jest.fn()}
                onDeselect={jest.fn()}
            />,
        );
        const node = screen.getByRole('button', {name: 'Course name'});

        expect(node).not.toHaveClass('is-selected');
        expect(node).toHaveAttribute('aria-pressed', 'false');
    });

    describe('position constraints', () => {
        const marginPage: CertificatePage = {width: 210, height: 297, leftmargin: 10, rightmargin: 10};

        /**
         * Renders the element on the margin page.
         *
         * @param overrides Element property overrides.
         * @returns Callback mocks and the element node.
         */
        function renderOnMarginPage(overrides: Partial<CertificateElementData> = {}) {
            const onPositionChange = jest.fn();
            const onDragPreview = jest.fn();
            render(
                <CertificateElement
                    element={{...element, ...overrides}}
                    page={marginPage}
                    onPositionChange={onPositionChange}
                    onDragPreview={onDragPreview}
                    selected={true}
                    onSelect={jest.fn()}
                    onDeselect={jest.fn()}
                />,
            );

            return {onPositionChange, onDragPreview, node: screen.getByRole('button', {name: 'Course name'})};
        }

        it.each([0, 1, 2])('stops drags at the margin limits for refpoint %i', (refpoint) => {
            const limits = positionLimitsMm(refpoint, 100, 20, marginPage);
            const {onPositionChange, onDragPreview, node} = renderOnMarginPage({refpoint, posx: 100, posy: 100});

            firePointerSequence(node, {downX: 50, downY: 10, moveX: 3000, moveY: 3000, upX: 3000, upY: 3000});

            expect(onDragPreview).toHaveBeenCalledWith(21, {posx: limits.maxx, posy: limits.maxy, constrained: true});
            expect(onDragPreview).toHaveBeenLastCalledWith(21, null);
            expect(onPositionChange).toHaveBeenLastCalledWith(21, limits.maxx, limits.maxy, true);

            firePointerSequence(node, {downX: 50, downY: 10, upX: -3000, upY: -3000});
            expect(onPositionChange).toHaveBeenLastCalledWith(21, limits.minx, limits.miny, true);
        });

        it('keeps X unchanged for purely vertical drags of a right-referenced element', () => {
            const onPositionChange = jest.fn();
            const props = {
                page: marginPage,
                onPositionChange,
                selected: true,
                onSelect: jest.fn(),
                onDeselect: jest.fn(),
            };
            const {rerender} = render(<CertificateElement {...props} element={{...element, refpoint: 2, posx: 100, posy: 50}}/>);
            const node = screen.getByRole('button', {name: 'Course name'});

            // Repeated drags well inside the page, so clamping cannot hide any drift.
            let posy = 50;
            for (let i = 0; i < 3; i++) {
                firePointerSequence(node, {downX: 50, downY: 10, moveX: 50, moveY: 48, upX: 50, upY: 48});
                expect(onPositionChange).toHaveBeenLastCalledWith(21, 100, posy + 10, false);
                posy += 10;
                rerender(<CertificateElement {...props} element={{...element, refpoint: 2, posx: 100, posy}}/>);
            }
        });

        it('shows the constrained position while dragging, snapped to whole millimetres', () => {
            const {node} = renderOnMarginPage({posx: 20, posy: 30});
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

            act(() => {
                node.dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                node.dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: -500, clientY: 10}));
            });

            // Held at the 10 mm left margin rather than following the pointer off the page.
            expect(parseFloat(node.style.left)).toBeCloseTo(10 * 3.779527559055);
        });

        it('does not move an out-of-bounds or oversized element on press, click or cancelled drag', () => {
            // The mocked 100px-wide box at 5 mm is left of the 10 mm margin.
            const {onPositionChange, node} = renderOnMarginPage({posx: 5, posy: 295});
            const {left, top} = node.style;

            firePointerSequence(node, {downX: 50, downY: 10, upX: 50, upY: 10});
            firePointerSequence(node, {downX: 50, downY: 10, moveX: 400, moveY: 400, upX: 400, upY: 400, cancel: true});
            act(() => {
                node.click();
            });

            expect(onPositionChange).not.toHaveBeenCalled();
            expect(node.style.left).toBe(left);
            expect(node.style.top).toBe(top);
        });
    });

    describe('display zoom', () => {
        const marginPage: CertificatePage = {width: 210, height: 297, leftmargin: 10, rightmargin: 10};
        const pxInMm = 3.779527559055;

        /**
         * Renders the element at a display zoom, with its 100 x 20 px box measured at that zoom.
         *
         * @param scale Display zoom factor.
         * @param overrides Element property overrides.
         * @returns Callback mocks and the element node.
         */
        function renderAtScale(scale: number, overrides: Partial<CertificateElementData> = {}) {
            jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
                left: 0,
                top: 0,
                right: 100 * scale,
                bottom: 20 * scale,
                width: 100 * scale,
                height: 20 * scale,
                x: 0,
                y: 0,
                toJSON: () => ({}),
            });
            const onPositionChange = jest.fn();
            const onSizeChange = jest.fn();
            const onSelect = jest.fn();
            render(
                <CertificateElement
                    element={{...element, ...overrides}}
                    page={marginPage}
                    onPositionChange={onPositionChange}
                    onSizeChange={onSizeChange}
                    selected={true}
                    onSelect={onSelect}
                    onDeselect={jest.fn()}
                    scale={scale}
                />,
            );

            return {onPositionChange, onSizeChange, onSelect, node: screen.getByRole('button', {name: 'Course name'})};
        }

        it.each([0.5, 1, 1.5])('reports the unscaled size and position at %p', (scale) => {
            const {onSizeChange, node} = renderAtScale(scale);

            expect(onSizeChange).toHaveBeenLastCalledWith(21, 100, 20);
            expect(parseFloat(node.style.left)).toBeCloseTo(20 * pxInMm);
            expect(parseFloat(node.style.top)).toBeCloseTo(30 * pxInMm);
        });

        it.each([
            [0.5, 0], [0.5, 1], [0.5, 2],
            [1, 0], [1, 1], [1, 2],
            [1.5, 0], [1.5, 1], [1.5, 2],
        ])('converts a drag at %p to whole page millimetres for refpoint %p', (scale, refpoint) => {
            const {onPositionChange, node} = renderAtScale(scale, {refpoint, posx: 100, posy: 100});
            // Move 15 mm right and 10 mm down on the page, as seen in the zoomed viewport, plus a fraction.
            const dx = ((15 * pxInMm) + 1) * scale;
            const dy = ((10 * pxInMm) - 1) * scale;

            firePointerSequence(node, {downX: 50, downY: 10, moveX: 50 + dx, moveY: 10 + dy, upX: 50 + dx, upY: 10 + dy});

            expect(onPositionChange).toHaveBeenCalledTimes(1);
            expect(onPositionChange).toHaveBeenCalledWith(21, 115, 110, false);
        });

        it.each([
            [0.5, 0], [0.5, 1], [0.5, 2],
            [1.5, 0], [1.5, 1], [1.5, 2],
        ])('stops a drag at %p at the same margin limits for refpoint %p', (scale, refpoint) => {
            const limits = positionLimitsMm(refpoint, 100, 20, marginPage);
            const {onPositionChange, node} = renderAtScale(scale, {refpoint, posx: 100, posy: 100});

            firePointerSequence(node, {downX: 50, downY: 10, upX: 3000, upY: 3000});
            expect(onPositionChange).toHaveBeenLastCalledWith(21, limits.maxx, limits.maxy, true);

            firePointerSequence(node, {downX: 50, downY: 10, upX: -3000, upY: -3000});
            expect(onPositionChange).toHaveBeenLastCalledWith(21, limits.minx, limits.miny, true);
        });

        it('keeps the click threshold in viewport pixels when zoomed out', () => {
            const {onPositionChange, onSelect, node} = renderAtScale(0.5);

            // 6 viewport px would be 3 mm of page movement at 50%, but is still a click.
            firePointerSequence(node, {downX: 50, downY: 10, moveX: 56, moveY: 10, upX: 56, upY: 10});

            expect(onPositionChange).not.toHaveBeenCalled();
            expect(onSelect).toHaveBeenCalledTimes(1);
        });

        /**
         * Renders the element in a page whose on-screen origin can change, as when the canvas scrolls
         * or is re-scaled during a drag.
         *
         * @param scale Initial display zoom factor.
         * @param overrides Element property overrides.
         * @returns Render helpers, callbacks, the element node and a setter for the page origin.
         */
        function renderInScrollablePage(scale: number, overrides: Partial<CertificateElementData> = {}) {
            const origin = {left: 0, top: 0};
            let current = scale;
            jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function(this: HTMLElement) {
                const isElement = this.classList.contains('element');
                const width = isElement ? 100 * current : 0;
                const height = isElement ? 20 * current : 0;
                const left = isElement ? 0 : origin.left;
                const top = isElement ? 0 : origin.top;

                return {
                    left, top, right: left + width, bottom: top + height, width, height, x: left, y: top, toJSON: () => ({}),
                } as DOMRect;
            });
            const onPositionChange = jest.fn();
            const onDragPreview = jest.fn();
            const props = {
                page: marginPage,
                onPositionChange,
                onDragPreview,
                selected: true,
                onSelect: jest.fn(),
                onDeselect: jest.fn(),
            };
            const ui = (zoom: number) => (
                <CertificateElement {...props} element={{...element, posx: 100, posy: 100, ...overrides}} scale={zoom}/>
            );
            const {rerender} = render(ui(scale));

            return {
                onPositionChange,
                onDragPreview,
                node: screen.getByRole('button', {name: 'Course name'}),
                origin,
                setScale: (zoom: number) => {
                    current = zoom;
                    rerender(ui(zoom));
                },
            };
        }

        /**
         * Dispatches a pointer event on a node.
         *
         * @param node Target node.
         * @param type Event type.
         * @param clientX Pointer X.
         * @param clientY Pointer Y.
         */
        function pointer(node: Element, type: string, clientX: number, clientY: number) {
            act(() => {
                node.dispatchEvent(new MouseEvent(type, {
                    bubbles: true,
                    cancelable: true,
                    clientX,
                    clientY,
                    // @ts-expect-error jsdom's MouseEvent does not type pointerId.
                    pointerId: 1,
                    button: 0,
                }));
            });
        }

        it('accounts for the canvas scrolling during a drag at 150%', () => {
            const {onPositionChange, node, origin} = renderInScrollablePage(1.5);

            pointer(node, 'pointerdown', 200, 100);
            // The pointer moves 15 mm right (viewport px at 150%) while the canvas scrolls 60 px left.
            origin.left = -60;
            const x = 200 + (15 * pxInMm * 1.5);
            pointer(node, 'pointermove', x, 100);
            pointer(node, 'pointerup', x, 100);

            // Content moved 40 page px (about 10.6 mm) under the pointer on top of the pointer's own 15 mm.
            expect(onPositionChange).toHaveBeenCalledWith(21, 100 + Math.round(15 + (60 / 1.5 / pxInMm)), 100, false);
        });

        it('keeps an established drag when the pointer returns within the click threshold after scrolling', () => {
            const {onPositionChange, node, origin} = renderInScrollablePage(1.5);

            pointer(node, 'pointerdown', 200, 100);
            pointer(node, 'pointermove', 230, 100);
            // The canvas scrolls 60 px right, then the pointer returns to where it was pressed.
            origin.left = 60;
            pointer(node, 'pointermove', 200, 100);
            pointer(node, 'pointerup', 200, 100);

            // The page moved 60 viewport px (40 page px, about 11 mm) under the pointer.
            expect(onPositionChange).toHaveBeenCalledTimes(1);
            expect(onPositionChange).toHaveBeenCalledWith(21, 100 - Math.round(40 / pxInMm), 100, false);
        });

        it('commits no change when the canvas scroll exactly cancels the pointer movement', () => {
            const {onPositionChange, node, origin} = renderInScrollablePage(1.5);

            pointer(node, 'pointerdown', 200, 100);
            origin.left = 150;
            pointer(node, 'pointermove', 350, 100);
            pointer(node, 'pointerup', 350, 100);

            expect(onPositionChange).toHaveBeenCalledWith(21, 100, 100, false);
        });

        it('treats a stationary press and release as a click when the zoom changes in between', () => {
            const {onPositionChange, onDragPreview, node, setScale} = renderInScrollablePage(0.5);

            pointer(node, 'pointerdown', 100, 100);
            setScale(1);
            pointer(node, 'pointerup', 100, 100);

            expect(onPositionChange).not.toHaveBeenCalled();
            expect(onDragPreview).not.toHaveBeenCalledWith(21, expect.objectContaining({posx: expect.any(Number)}));
        });

        it('treats a stationary press and release as a click when the page origin moves in between', () => {
            const {onPositionChange, node, origin} = renderInScrollablePage(1);

            pointer(node, 'pointerdown', 100, 100);
            origin.left = 150;
            pointer(node, 'pointerup', 100, 100);

            expect(onPositionChange).not.toHaveBeenCalled();
        });

        it('measures a drag that starts after the zoom changed from the press location in the new layout', () => {
            const {onPositionChange, node, setScale} = renderInScrollablePage(0.5);

            pointer(node, 'pointerdown', 100, 100);
            setScale(1);
            pointer(node, 'pointermove', 100 + (20 * pxInMm), 100);
            pointer(node, 'pointerup', 100 + (20 * pxInMm), 100);

            expect(onPositionChange).toHaveBeenCalledWith(21, 120, 100, false);
        });

        it('keeps the drag aligned with the pointer when the zoom changes mid-drag', () => {
            const {onPositionChange, node, setScale} = renderInScrollablePage(0.5);

            // The pointer starts 100 viewport px (200 page px) from the page origin, at 50%.
            pointer(node, 'pointerdown', 100, 100);
            pointer(node, 'pointermove', 120, 100);
            setScale(1);
            // After fit changes to 100% the same page point is 200 viewport px from the origin; the pointer
            // has moved 20 mm right of it.
            pointer(node, 'pointermove', 200 + (20 * pxInMm), 200);
            pointer(node, 'pointerup', 200 + (20 * pxInMm), 200);

            expect(onPositionChange).toHaveBeenCalledWith(21, 120, 100, false);
        });
    });
});

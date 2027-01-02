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
 * Draggable / keyboard-operable certificate element preview.
 *
 * @module     mod_customcert/CertificateElement
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    type KeyboardEvent as ReactKeyboardEvent,
    type PointerEvent as ReactPointerEvent,
} from 'react';
import {createPortal} from 'react-dom';
import {getString} from '@moodle/lms/core/stringUtils';
import {DRAG_THRESHOLD_PX} from './constants';
import {
    alignmentClassName,
    clientToPagePoint,
    clientToPagePx,
    pxToMm,
    constrainPosition,
    effectiveNodeWidthPx,
    leftPxFromPosxMm,
    refpointClassName,
    topPxFromPosyMm,
    type ConstrainedPosition,
} from './position';
import type {CertificateElement as CertificateElementData, CertificatePage} from './types';
import {hasOwnKeys, isPlainKey} from './useEditorKeyboard';

export type CertificateElementProps = {
    /** Element data including server-rendered preview HTML. */
    element: CertificateElementData;
    /** Page geometry used for bounds checks. */
    page: CertificatePage;
    /** Called when the user finishes a drag, with whether the page bounds limited it. */
    onPositionChange: (id: number, posx: number, posy: number, constrained: boolean) => void;
    /** Called with the live position while dragging, and with null when the drag ends or is cancelled. */
    onDragPreview?: (id: number, position: ConstrainedPosition | null) => void;
    /** Called with the rendered size in pixels used for bounds checks. */
    onSizeChange?: (id: number, width: number, height: number) => void;
    /** Whether this element is the current selection. */
    selected: boolean;
    /** Layer above all elements where the selection indicator is drawn, so overlapping elements cannot hide it. */
    selectionLayer?: HTMLElement | null;
    /** Called when the user selects the element by click, tap, keyboard or drag. */
    onSelect: (id: number) => void;
    /** Called when the user clears the selection with Escape. */
    onDeselect: () => void;
    /** False while a form or menu owns the keyboard, so Escape is left to it. */
    shortcutsEnabled?: boolean;
    /** Whether any element is being dragged, so Escape is left alone while another element is moved. */
    isDragging?: () => boolean;
    /** Display zoom factor applied to the page, used to convert viewport measurements to page pixels. */
    scale?: number;
    /** Whether the preview is in the tab order; false for one the canvas does not show, which stays selectable elsewhere. */
    focusable?: boolean;
};

type DragState = {
    pointerId: number;
    /** Pointer press location in viewport pixels, which decides whether the gesture is a click or a drag. */
    startClientX: number;
    startClientY: number;
    /** Pointer start in unscaled page pixels, so scrolling or zoom changes during the drag do not skew it. */
    startPageX: number;
    startPageY: number;
    /** The display zoom that startPageX and startPageY were measured at. */
    startScale: number;
    /** Whether the movement has crossed the click threshold, after which the page-relative start is final. */
    started: boolean;
    width: number;
    height: number;
};

/**
 * A pointer location in unscaled page pixels, relative to the page (the node's offset parent)
 * as it is currently drawn, which follows scrolling and zoom changes.
 *
 * @param node Element node, whose parent is the page.
 * @param clientX Pointer X in viewport pixels.
 * @param clientY Pointer Y in viewport pixels.
 * @param scale Display zoom factor applied to the page.
 * @returns Pointer location in page pixels.
 */
function pagePoint(node: HTMLElement | null, clientX: number, clientY: number, scale: number) {
    const origin = node?.parentElement?.getBoundingClientRect();

    return {
        x: clientToPagePoint(clientX, origin?.left ?? 0, scale),
        y: clientToPagePoint(clientY, origin?.top ?? 0, scale),
    };
}

/**
 * One certificate element on the rearranger canvas.
 *
 * @param props Component props.
 * @returns Element node.
 */
export default function CertificateElement({
    element,
    page,
    onPositionChange,
    selected,
    selectionLayer = null,
    onSelect,
    onDeselect,
    shortcutsEnabled = true,
    isDragging,
    onDragPreview,
    onSizeChange,
    scale = 1,
    focusable = true,
}: CertificateElementProps) {
    const nodeRef = useRef<HTMLDivElement | null>(null);
    const dragRef = useRef<DragState | null>(null);
    const skipClickRef = useRef(false);
    const [nodeSize, setNodeSize] = useState({width: 0, height: 0});
    // Set while pressed or dragging. Without a position it follows the stored one, which a typed coordinate may just have moved.
    const [dragOffset, setDragOffset] = useState<{left?: number; top?: number} | null>(null);
    const [draggableLabel, setDraggableLabel] = useState('draggable element');
    const [defaultName, setDefaultName] = useState(`Element ${element.id}`);

    useEffect(() => {
        let cancelled = false;
        getString('draggableelement', 'mod_customcert').then((value) => {
            if (!cancelled) {
                setDraggableLabel(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        let cancelled = false;
        getString('elementdefaultname', 'mod_customcert', element.id).then((value) => {
            if (!cancelled) {
                setDefaultName(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        return () => {
            cancelled = true;
        };
    }, [element.id]);

    const measure = useCallback(() => {
        const node = nodeRef.current;
        if (!node) {
            return;
        }
        // The rendered box is scaled by the display zoom; sizes are kept in unscaled page pixels.
        const rect = node.getBoundingClientRect();
        const width = clientToPagePx(rect.width, scale);
        const height = clientToPagePx(rect.height, scale);
        setNodeSize({width, height});
        onSizeChange?.(element.id, effectiveNodeWidthPx(width, element.width), height);
    }, [element.id, element.width, onSizeChange, scale]);

    useLayoutEffect(() => {
        measure();
    }, [measure, element.html, element.width, element.refpoint]);

    useEffect(() => {
        const node = nodeRef.current;
        if (!node || typeof ResizeObserver === 'undefined') {
            return undefined;
        }
        const observer = new ResizeObserver(() => measure());
        observer.observe(node);
        return () => observer.disconnect();
    }, [measure]);

    const widthPx = effectiveNodeWidthPx(nodeSize.width, element.width);
    const baseLeft = leftPxFromPosxMm(element.posx, element.refpoint, widthPx || nodeSize.width);
    const baseTop = topPxFromPosyMm(element.posy);
    const left = dragOffset?.left ?? baseLeft;
    const top = dragOffset?.top ?? baseTop;

    /**
     * The constrained position for the pointer location, or null while the movement is still
     * within the click threshold. Uses the same mm conversion and bounds as keyboard and typed moves.
     */
    const dragTarget = useCallback((drag: DragState, clientX: number, clientY: number): ConstrainedPosition | null => {
        // Whether this is a drag is decided by the pointer's own movement, so the page being resized or
        // re-scaled under a stationary pointer cannot turn a click into a move. Once started, it stays a drag.
        if (!drag.started
            && Math.abs(clientX - drag.startClientX) <= DRAG_THRESHOLD_PX
            && Math.abs(clientY - drag.startClientY) <= DRAG_THRESHOLD_PX) {
            return null;
        }

        if (!drag.started && drag.startScale !== scale) {
            // The zoom changed before the drag began, so measure the press location in the current layout.
            const press = pagePoint(nodeRef.current, drag.startClientX, drag.startClientY, scale);
            drag.startPageX = press.x;
            drag.startPageY = press.y;
            drag.startScale = scale;
        }

        drag.started = true;
        const point = pagePoint(nodeRef.current, clientX, clientY, scale);
        const deltaX = point.x - drag.startPageX;
        const deltaY = point.y - drag.startPageY;

        // Apply the pointer movement to the stored position rather than converting the rendered offset
        // back, which would add the legacy right-refpoint preview adjustment to X on every drag.
        // The movement is measured against the page's current on-screen position, in unscaled page pixels.
        return constrainPosition(
            {
                posx: element.posx + pxToMm(deltaX),
                posy: element.posy + pxToMm(deltaY),
            },
            {posx: element.posx, posy: element.posy},
            element.refpoint,
            drag.width,
            drag.height,
            page,
        );
    }, [element.posx, element.posy, element.refpoint, page, scale]);

    const handlePointerDown = useCallback((event: ReactPointerEvent<HTMLDivElement>) => {
        if (event.button !== 0) {
            return;
        }
        const node = nodeRef.current;
        if (!node) {
            return;
        }
        // Suppressing the default also suppresses focus, so focus the element here: arrow keys then move it,
        // the page does not scroll to it, and a press does not draw the keyboard focus ring. A coordinate being
        // typed is committed by the field's blur, which runs now, before the selection changes.
        event.preventDefault();
        node.focus({preventScroll: true, focusVisible: false});

        node.setPointerCapture(event.pointerId);
        const rect = node.getBoundingClientRect();
        const start = pagePoint(node, event.clientX, event.clientY, scale);
        dragRef.current = {
            pointerId: event.pointerId,
            startClientX: event.clientX,
            startClientY: event.clientY,
            startPageX: start.x,
            startPageY: start.y,
            startScale: scale,
            started: false,
            width: effectiveNodeWidthPx(clientToPagePx(rect.width, scale), element.width),
            height: clientToPagePx(rect.height, scale),
        };
        // The press selects the element, so the click that follows this pointer gesture is ignored.
        skipClickRef.current = true;
        setDragOffset({});
        onSelect(element.id);
    }, [element.id, element.width, onSelect, scale]);

    const handlePointerMove = useCallback((event: ReactPointerEvent<HTMLDivElement>) => {
        const drag = dragRef.current;
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }
        const target = dragTarget(drag, event.clientX, event.clientY);
        if (!target) {
            setDragOffset({});
            onDragPreview?.(element.id, null);
            return;
        }
        setDragOffset({
            left: leftPxFromPosxMm(target.posx, element.refpoint, drag.width),
            top: topPxFromPosyMm(target.posy),
        });
        onDragPreview?.(element.id, target);
    }, [dragTarget, element.id, element.refpoint, onDragPreview]);

    const handlePointerUp = useCallback((event: ReactPointerEvent<HTMLDivElement>) => {
        const drag = dragRef.current;
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }
        dragRef.current = null;
        const node = nodeRef.current;
        if (node?.hasPointerCapture(event.pointerId)) {
            node.releasePointerCapture(event.pointerId);
        }
        const target = dragTarget(drag, event.clientX, event.clientY);
        setDragOffset(null);
        onDragPreview?.(element.id, null);
        if (target) {
            onPositionChange(element.id, target.posx, target.posy, target.constrained);
        }
    }, [dragTarget, element.id, onDragPreview, onPositionChange]);

    /**
     * A cancelled pointer gesture (e.g. the browser takes over for a system gesture, or pointer
     * capture is lost) must never be treated as a completed drag: release capture, clear drag
     * state and the temporary offset, and do not commit any position.
     */
    const handlePointerCancel = useCallback((event: ReactPointerEvent<HTMLDivElement>) => {
        const drag = dragRef.current;
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }
        dragRef.current = null;
        skipClickRef.current = false;
        const node = nodeRef.current;
        if (node?.hasPointerCapture(event.pointerId)) {
            node.releasePointerCapture(event.pointerId);
        }
        setDragOffset(null);
        onDragPreview?.(element.id, null);
    }, [element.id, onDragPreview]);

    const handleClick = useCallback(() => {
        if (skipClickRef.current) {
            skipClickRef.current = false;
            return;
        }

        onSelect(element.id);
    }, [element.id, onSelect]);

    const handleKeyDown = useCallback((event: ReactKeyboardEvent<HTMLDivElement>) => {
        if ((event.key === 'Enter' || event.key === ' ') && !hasOwnKeys(event.target)) {
            event.preventDefault();
            onSelect(element.id);
            return;
        }

        if (event.key === 'Escape' && selected && shortcutsEnabled && !dragRef.current && !isDragging?.()
            && isPlainKey(event.nativeEvent) && !hasOwnKeys(event.target)) {
            event.preventDefault();
            onDeselect();
            return;
        }
    }, [element.id, isDragging, onDeselect, onSelect, selected, shortcutsEnabled]);

    const className = [
        'element',
        refpointClassName(element.refpoint),
        alignmentClassName(element.alignment),
        dragOffset ? 'is-dragging' : '',
        selected ? 'is-selected' : '',
    ].filter(Boolean).join(' ');

    const label = element.name
        ? `${element.name}`
        : defaultName;

    const indicator = selected && selectionLayer
        ? createPortal(
            <div
                className={`rearrange-selection-indicator ${refpointClassName(element.refpoint)}`}
                data-elementid={element.id}
                style={{
                    left,
                    top,
                    width: nodeSize.width,
                    height: nodeSize.height,
                }}
            />,
            selectionLayer,
        )
        : null;

    const preview = (
        <div
            ref={nodeRef}
            id={`element-${element.id}`}
            className={className}
            data-refpoint={element.refpoint}
            role="button"
            tabIndex={focusable ? 0 : -1}
            aria-label={label}
            aria-roledescription={draggableLabel}
            aria-pressed={selected}
            aria-grabbed={dragOffset ? true : undefined}
            style={{
                left,
                top,
                position: 'absolute',
                maxWidth: element.width ? `${element.width}mm` : undefined,
                touchAction: 'none',
                cursor: dragOffset ? 'grabbing' : 'move',
            }}
            onPointerDown={handlePointerDown}
            onPointerMove={handlePointerMove}
            onPointerUp={handlePointerUp}
            onPointerCancel={handlePointerCancel}
            onLostPointerCapture={handlePointerCancel}
            onClick={handleClick}
            onKeyDown={handleKeyDown}
            // The server-rendered preview HTML from each element plugin's render_html() stays
            // opaque here and is purely visual; it is kept as a direct child of this wrapper (as
            // it was before this fix) so third-party CSS relying on that DOM relationship
            // (e.g. ".element > img") keeps working. Pointer interaction on descendant preview
            // content (e.g. an <img>, which browsers make natively draggable) is instead disabled
            // via the "pointer-events: none" CSS rule on ".element *".
            dangerouslySetInnerHTML={{__html: element.html}}
        />
    );

    return (
        <>
            {preview}
            {indicator}
        </>
    );
}

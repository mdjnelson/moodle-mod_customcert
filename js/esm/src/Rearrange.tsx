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
 * React certificate rearranger.
 *
 * Owns the interactive PDF preview: drag/keyboard positioning, element
 * selection (canvas and elements panel) and explicit editing of the selection.
 * Element preview HTML and edit forms remain server-rendered so third-party
 * customcertelement_* plugins keep working without frontend changes.
 *
 * @module     mod_customcert/Rearrange
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    Fragment,
    useCallback,
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
    type FocusEvent as ReactFocusEvent,
    type KeyboardEvent as ReactKeyboardEvent,
    type MouseEvent as ReactMouseEvent,
    type UIEvent as ReactUIEvent,
} from 'react';
import {getString, getStrings} from '@moodle/lms/core/stringUtils';
import {redirect} from '@moodle/lms/core/location';
import CertificateElement from './CertificateElement';
import {
    KEYBOARD_NUDGE_MM,
    KEYBOARD_NUDGE_MM_LARGE,
    REF_POINT_TOPLEFT,
    ZOOM_STEPS,
} from './constants';
import EditElementModal from './EditElementModal';
import {
    EMPTY_HISTORY,
    forgetSavedMoves,
    recordMove,
    redoMove,
    settlePersistedCoordinates,
    undoMove,
    type PositionHistory,
} from './history';
import PositionInspector, {type PositionFeedback, type PositionInspectorHandle} from './PositionInspector';
import {
    constrainPosition,
    fitZoom,
    isPositionOutOfBounds,
    isRectVisibleWithin,
    leftPxFromPosxMm,
    mmToPx,
    stepZoom,
    topPxFromPosyMm,
    type ConstrainedPosition,
    type PositionMm,
} from './position';
import {confirmDiscard, notifyException, savePositions} from './repository';
import type {
    CertificateElement as CertificateElementData,
    CertificatePage,
    ElementPositionValue,
    RearrangeProps,
} from './types';

/**
 * A computed CSS length in pixels.
 *
 * @param value Computed value such as "10px".
 * @returns The length, or 0 when the value is not a pixel length (such as an unmeasured empty string).
 */
function cssPixels(value: string): number {
    const pixels = Number(value.replace('px', ''));

    return Number.isNaN(pixels) ? 0 : pixels;
}

/**
 * Horizontal padding of an element in pixels, so fitting uses the width actually available to the page.
 *
 * @param element Element to measure.
 * @returns Combined left and right padding.
 */
function horizontalPadding(element: HTMLElement): number {
    const style = getComputedStyle(element);

    return cssPixels(style.paddingLeft) + cssPixels(style.paddingRight);
}

/**
 * Vertical padding of an element in pixels, so fitting uses the height actually available to the page.
 *
 * @param element Element to measure.
 * @returns Combined top and bottom padding.
 */
function verticalPadding(element: HTMLElement): number {
    const style = getComputedStyle(element);

    return cssPixels(style.paddingTop) + cssPixels(style.paddingBottom);
}

/**
 * Whether an element lies wholly beyond the page, so a canvas that shows only the page does not show it.
 *
 * @param element Element to check.
 * @param size Rendered size of the element in unscaled page pixels.
 * @param page Page geometry in millimetres.
 * @returns True when no part of the element is on the page.
 */
function isBeyondPage(element: CertificateElementData, size: {width: number; height: number}, page: CertificatePage): boolean {
    const left = leftPxFromPosxMm(element.posx, element.refpoint, size.width);
    const top = topPxFromPosyMm(element.posy);

    return left >= mmToPx(page.width) || left + size.width < 0 || top >= mmToPx(page.height) || top + size.height < 0;
}

/** What the PDF draws when a border has no usable colour. */
const PDF_FALLBACK_COLOUR = '#808080';

/**
 * The colour of a Border element as the PDF draws it.
 *
 * The Border element puts the colour the PDF uses, as #rrggbb, in its preview HTML, so it follows an edit. It is
 * read from the style attribute as written, because a browser would accept values that the PDF does not.
 *
 * @param html Preview HTML of the border element.
 * @returns A CSS hex colour.
 */
function pdfBorderColour(html: string): string {
    const preview = new DOMParser().parseFromString(html, 'text/html').body.firstElementChild;
    const declared = /(?:^|;)\s*color\s*:(?<value>[^;]*)/iu.exec(preview?.getAttribute('style') ?? '')?.groups?.value ?? '';
    const colour = declared.trim().toLowerCase();

    return /^#(?:[\da-f]{3}){1,2}$/u.test(colour) ? colour : PDF_FALLBACK_COLOUR;
}

/**
 * Display style of a Border element, which the PDF draws as a line of its width along each page edge.
 *
 * The line is centred on the edge and the page cuts off its outer half, so half the width shows. An inset shadow
 * draws it, as a border would be rounded to whole pixels and a thin line would come out too narrow. Forced
 * colours do not draw shadows, so the width is also given to the border that styles.css uses there.
 *
 * @param element Element of the border type.
 * @param zoom Scale the page is displayed at, which the overlay is drawn inside.
 * @returns Shadow style for the page overlay.
 */
function pageBorderStyle(element: CertificateElementData, zoom: number) {
    // A zero width is the thinnest line the PDF can draw, one edge pixel at any scale, so it is one display pixel
    // however far the page is scaled.
    const widthPx = (element.width ?? 0) > 0 ? mmToPx((element.width ?? 0) / 2) : 1 / zoom;

    return {
        boxShadow: `inset 0 0 0 ${widthPx}px ${pdfBorderColour(element.html)}`,
        '--rearrange-border-width': `${widthPx}px`,
    };
}

type SavedPositions = Record<number, {posx: number; posy: number}>;

/**
 * Whether the editor's undo and redo shortcuts apply to a keyboard event: it comes from the page itself
 * or from the editor, but not from a field with its own undo, a dialog, or unrelated controls such as
 * the site navigation.
 *
 * @param target Event target.
 * @returns True when the shortcut may be used.
 */
function isEditorShortcutTarget(target: EventTarget | null): boolean {
    if (!(target instanceof Element)) {
        return true;
    }

    if (target === document.body || target === document.documentElement) {
        return true;
    }

    return target.closest('.rearrange-header, .rearrange-workspace') !== null
        && target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"]), '
            + '[role="dialog"], [aria-modal="true"]') === null;
}

const NUDGE_DIRECTIONS = new Map([
    ['ArrowLeft', {x: -1, y: 0}],
    ['ArrowRight', {x: 1, y: 0}],
    ['ArrowUp', {x: 0, y: -1}],
    ['ArrowDown', {x: 0, y: 1}],
]);

/**
 * Whether an arrow or Escape key from a target acts on the selection: it comes from the page itself, the canvas or
 * the Elements list, but not from a field, menu, dialog or any other control, which keep their own keys.
 *
 * @param target Event target.
 * @param editorActive Whether the last press or focus was in the editor, so the page itself is not another area.
 * @returns True when the key may act on the selection.
 */
function isNudgeTarget(target: EventTarget | null, editorActive: boolean): boolean {
    if (!(target instanceof Element)) {
        return false;
    }

    // Clicking blank space leaves focus on the page itself, so that is where its keys arrive.
    if (target === document.body || target === document.documentElement) {
        return editorActive;
    }

    return target.closest('.rearrange-canvas-wrap, .rearrange-elements-list') !== null;
}

/**
 * Whether any element is not at its persisted position.
 *
 * @param elements Current elements.
 * @param saved Persisted positions by element id.
 * @returns True when there are unsaved position changes.
 */
function hasUnsavedPositions(elements: CertificateElementData[], saved: SavedPositions): boolean {
    return elements.some((element) => {
        const persisted = saved[element.id] as SavedPositions[number] | undefined;

        return persisted !== undefined && (persisted.posx !== element.posx || persisted.posy !== element.posy);
    });
}

/**
 * Top-level rearranger mounted via Moodle's React auto-init mechanism.
 *
 * @param props Props supplied from rearrange.php.
 * @returns Rearranger UI.
 */
export default function Rearrange(props: RearrangeProps) {
    const {
        templateid,
        contextid,
        pageid,
        page,
        elements: initialElements,
        elementtypes,
        editurl,
    } = props;

    const [elements, setElements] = useState<CertificateElementData[]>(initialElements);
    // Positions known to be persisted. Unsaved changes are the difference between these and the elements.
    const [savedPositions, setSavedPositions] = useState<SavedPositions>(() => Object.fromEntries(
        initialElements.map(element => [element.id, {posx: element.posx, posy: element.posy}]),
    ));
    const [saveResult, setSaveResult] = useState<'saved' | 'failed' | null>(null);
    // Undo and redo for unsaved moves. Only moves are recorded, never the saved positions, so the baseline is untouched.
    const [history, setHistory] = useState<PositionHistory>(EMPTY_HISTORY);
    // The latest history, so a typed coordinate committed just before an undo or redo is already part of it.
    const historyReference = useRef(EMPTY_HISTORY);
    const updateHistory = useCallback((update: (current: PositionHistory) => PositionHistory) => {
        historyReference.current = update(historyReference.current);
        setHistory(historyReference.current);
    }, []);
    const moveSequenceReference = useRef(0);
    // Typed coordinates that have not been applied yet are lost by leaving, like unsaved moves.
    const [typedPending, setTypedPending] = useState(false);
    const typedPendingReference = useRef(false);
    const handleTypedPending = useCallback((pending: boolean) => {
        typedPendingReference.current = pending;
        setTypedPending(pending);
    }, []);
    const unsaved = hasUnsavedPositions(elements, savedPositions) || typedPending;
    // An old failure no longer applies once the editor is back to its saved state.
    if (!unsaved && saveResult === 'failed') {
        setSaveResult(null);
    }

    // Latest elements for a save that completes after more moves were made, and a flag that stops the
    // leave-page prompt once leaving has been decided.
    const elementsReference = useRef(elements);
    const leavingReference = useRef(false);
    useEffect(() => {
        elementsReference.current = elements;
    }, [elements]);
    const [editingId, setEditingId] = useState<number | null>(null);
    // Type of the element being created in the add element dialogue, null while it is closed.
    const [addingType, setAddingType] = useState<string | null>(null);
    const [pickerOpen, setPickerOpen] = useState(false);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    // Ref guards against duplicate saves before React re-renders disabled buttons.
    const savingRef = useRef(false);
    const [saveAndCloseLabel, setSaveAndCloseLabel] = useState('Save and close');
    const [saveAndContinueLabel, setSaveAndContinueLabel] = useState('Save and continue');
    const [cancelLabel, setCancelLabel] = useState('Cancel');
    const [pageLabel, setPageLabel] = useState('Certificate page');
    const [elementsLabel, setElementsLabel] = useState('Elements');
    const [noElementsLabel, setNoElementsLabel] = useState('There are no elements on this page.');
    const [newElementLabels, setNewElementLabels] = useState({add: 'Add element', type: 'Element type'});
    const [saveLabels, setSaveLabels] = useState({
        unsaved: 'Unsaved changes',
        saving: 'Saving...',
        saved: 'Saved',
        failed: 'Your changes could not be saved. They have been kept, so you can try again.',
        discardTitle: 'Discard unsaved changes?',
        discardQuestion: 'The new element positions have not been saved and will be lost. '
            + 'Changes already saved from the Edit element form are not undone.',
        discard: 'Discard changes',
    });
    const [historyLabels, setHistoryLabels] = useState({undo: 'Undo', redo: 'Redo'});
    const [toolLabels, setToolLabels] = useState({
        tools: 'Canvas tools',
        guides: 'Show margin guides',
        size: `${page.width} \u{00D7} ${page.height} mm`,
    });
    const [selectionLabels, setSelectionLabels] = useState({none: 'No element selected.', selected: 'Selected element: {$a}'});
    const [zoomLabels, setZoomLabels] = useState({
        group: 'Zoom',
        level: 'Zoom level',
        zoomIn: 'Zoom in',
        zoomOut: 'Zoom out',
        fitPage: 'Fit to page ({$a}%)',
        fitWidth: 'Fit to width ({$a}%)',
        actual: '{$a}% (Actual size)',
        percent: '{$a}%',
    });
    // Display zoom: 'page' and 'width' follow the available canvas, a number is a fixed scale factor.
    const [zoomMode, setZoomMode] = useState<'page' | 'width' | number>('page');
    const [fitScales, setFitScales] = useState({page: 1, width: 1});
    const zoom = zoomMode === 'page' || zoomMode === 'width' ? fitScales[zoomMode] : zoomMode;
    // Editor-only display preference for the margin guides.
    const [showGuides, setShowGuides] = useState(true);
    const [fallbackNames, setFallbackNames] = useState<Record<number, string>>({});
    const [selectionLayer, setSelectionLayer] = useState<HTMLDivElement | null>(null);
    // Rendered element sizes in pixels, reported by the canvas, for bounds checks on typed positions.
    const [sizes, setSizes] = useState<Record<number, {width: number; height: number}>>({});
    const [dragPreview, setDragPreview] = useState<(ConstrainedPosition & {id: number}) | null>(null);
    // Elements being dragged, as separate pointers can drag different elements at once. A save finishing
    // must not interrupt a drag by leaving the page.
    const activeDragsReference = useRef(new Set<number>());
    const [positionFeedback, setPositionFeedback] = useState<{id: number; feedback: PositionFeedback} | null>(null);
    const [feedbackSelectionId, setFeedbackSelectionId] = useState<number | null>(null);
    // Rejected typed values are discarded with the inspector when the selection changes, so drop their error too.
    if (feedbackSelectionId !== selectedId) {
        setFeedbackSelectionId(selectedId);
        if (positionFeedback?.feedback === 'invalid') {
            setPositionFeedback(null);
        }
    }
    const canvasWrapReference = useRef<HTMLDivElement | null>(null);
    const pickerReference = useRef<HTMLDivElement | null>(null);
    const pickerToggleReference = useRef<HTMLButtonElement | null>(null);
    const inspectorReference = useRef<PositionInspectorHandle | null>(null);
    const panelHeadingId = useId();
    const pickerId = useId();
    const guidesId = useId();
    const selectionStatusId = useId();

    useEffect(() => {
        let cancelled = false;
        getString('saveandclose', 'mod_customcert').then((value) => {
            if (!cancelled) {
                setSaveAndCloseLabel(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        getString('saveandcontinue', 'mod_customcert').then((value) => {
            if (!cancelled) {
                setSaveAndContinueLabel(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        getString('cancel', 'core').then((value) => {
            if (!cancelled) {
                setCancelLabel(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        getString('certificatepage', 'mod_customcert').then((value) => {
            if (!cancelled) {
                setPageLabel(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        // Placeholders are kept and substituted in render.
        getStrings([
            {key: 'elements', component: 'mod_customcert'},
            {key: 'noelementsonpage', component: 'mod_customcert'},
            {key: 'zoom', component: 'mod_customcert'},
            {key: 'zoomin', component: 'mod_customcert'},
            {key: 'zoomout', component: 'mod_customcert'},
            {key: 'zoomfitwidth', component: 'mod_customcert', param: '{$a}'},
            {key: 'zoompercent', component: 'mod_customcert', param: '{$a}'},
            {key: 'addelement', component: 'mod_customcert'},
            {key: 'elementtype', component: 'mod_customcert'},
        ]).then(([list, empty, group, zoomIn, zoomOut, fitWidth, percent, add, type]) => {
            if (!cancelled) {
                setElementsLabel(list);
                setNoElementsLabel(empty);
                setNewElementLabels({add, type});
                setZoomLabels(current => ({
                    ...current,
                    group,
                    zoomIn,
                    zoomOut,
                    fitWidth,
                    percent,
                }));
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback labels.
        });
        getStrings([
            {key: 'zoomlevel', component: 'mod_customcert'},
            {key: 'zoomfitpage', component: 'mod_customcert', param: '{$a}'},
            {key: 'zoomactualsize', component: 'mod_customcert', param: '{$a}'},
            {key: 'canvastools', component: 'mod_customcert'},
            {key: 'showmarginguides', component: 'mod_customcert'},
            {key: 'noelementselected', component: 'mod_customcert'},
            // The placeholder is kept and substituted in render so the status follows the selection.
            {key: 'selectedelement', component: 'mod_customcert', param: '{$a}'},
            {key: 'pagesize', component: 'mod_customcert', param: {width: page.width, height: page.height}},
        ]).then(([level, fitPage, actual, tools, guides, noneSelected, selected, size]) => {
            if (!cancelled) {
                setToolLabels({tools, guides, size});
                setSelectionLabels({none: noneSelected, selected});
                setZoomLabels(current => ({
                    ...current,
                    level,
                    fitPage,
                    actual,
                }));
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback labels.
        });
        return () => {
            cancelled = true;
        };
    }, [page.height, page.width]);

    useEffect(() => {
        let cancelled = false;
        getStrings([
            {key: 'positionsunsaved', component: 'mod_customcert'},
            {key: 'positionssaving', component: 'mod_customcert'},
            {key: 'positionssaved', component: 'mod_customcert'},
            {key: 'positionssavefailed', component: 'mod_customcert'},
            {key: 'discardpositionchanges', component: 'mod_customcert'},
            {key: 'discardpositionchangesconfirm', component: 'mod_customcert'},
            {key: 'discardchanges', component: 'mod_customcert'},
            {key: 'undo', component: 'mod_customcert'},
            {key: 'redo', component: 'mod_customcert'},
        ]).then(([unsavedLabel, savingLabel, saved, failed, discardTitle, discardQuestion, discard, undo, redo]) => {
            if (!cancelled) {
                setHistoryLabels({undo, redo});
                setSaveLabels({
                    unsaved: unsavedLabel,
                    saving: savingLabel,
                    saved,
                    failed,
                    discardTitle,
                    discardQuestion,
                    discard,
                });
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback labels.
        });

        return () => {
            cancelled = true;
        };
    }, []);

    // Warn before the browser leaves the page (links, reload, closing the tab) while positions are unsaved
    // or being saved, since a request in flight may not hold the latest moves.
    const protectLeaving = unsaved || saving;
    useEffect(() => {
        if (!protectLeaving) {
            return undefined;
        }

        const warn = (event: BeforeUnloadEvent) => {
            if (!leavingReference.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        return () => {
            window.removeEventListener('beforeunload', warn);
        };
    }, [protectLeaving]);

    // Ids of unnamed elements, as a stable key so fallback names are only fetched when they change.
    const unnamedIds = elements.filter(element => element.name === '').map(element => element.id).join(',');

    useEffect(() => {
        if (unnamedIds === '') {
            return undefined;
        }

        let cancelled = false;
        const ids = unnamedIds.split(',').map(Number);
        getStrings(ids.map(id => ({key: 'elementdefaultname', component: 'mod_customcert', param: id}))).then(names => {
            if (!cancelled) {
                setFallbackNames(Object.fromEntries(ids.map((id, index) => [id, names[index]])));
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback names.
        });

        return () => {
            cancelled = true;
        };
    }, [unnamedIds]);

    const elementLabel = useCallback((element: CertificateElementData) => {
        if (element.name !== '') {
            return element.name;
        }

        return fallbackNames[element.id] ?? `Element ${element.id}`;
    }, [fallbackNames]);

    // The page is laid out at its actual size and scaled for display only, so element positions and
    // sizes inside it stay in unscaled page pixels. It is anchored to the top-left of a sizer that
    // takes up the scaled size, so scrolling and centring follow the zoom in either page direction.
    const pageStyle = useMemo(() => ({
        width: `${page.width}mm`,
        height: `${page.height}mm`,
        position: 'absolute' as const,
        top: 0,
        left: 0,
        transform: zoom === 1 ? undefined : `scale(${zoom})`,
        transformOrigin: 'top left',
    }), [page.height, page.width, zoom]);

    const sizerStyle = useMemo(() => ({
        width: mmToPx(page.width) * zoom,
        height: mmToPx(page.height) * zoom,
    }), [page.height, page.width, zoom]);

    useEffect(() => {
        const wrap = canvasWrapReference.current;
        if (!wrap) {
            return undefined;
        }

        const update = () => {
            const width = wrap.clientWidth - horizontalPadding(wrap);
            const height = wrap.clientHeight - verticalPadding(wrap);
            const next = {page: fitZoom(width, page, height), width: fitZoom(width, page)};
            setFitScales(current => (current.page === next.page && current.width === next.width ? current : next));
        };

        update();

        if (typeof ResizeObserver === 'undefined') {
            return undefined;
        }

        const observer = new ResizeObserver(update);
        observer.observe(wrap);

        return () => {
            observer.disconnect();
        };
    }, [page]);

    const zoomButtonClass = 'btn btn-outline-secondary btn-sm';
    const zoomInTo = stepZoom(zoom, 1);
    const zoomOutTo = stepZoom(zoom, -1);
    const withPercent = (label: string, scale: number) => label.replace('{$a}', () => String(Math.round(scale * 100)));
    // The fit options and Actual size show their scale, which is what the page is displayed at. A translation
    // written before they did has no placeholder for it, so the percentage follows the name.
    const namedZoomLabel = (name: string, scale: number) => (name.includes('{$a}')
        ? withPercent(name, scale)
        : `${name} (${withPercent(zoomLabels.percent, scale)})`);
    const zoomOptionLabel = (mode: typeof zoomMode) => {
        if (mode === 'page' || mode === 'width') {
            return namedZoomLabel(mode === 'page' ? zoomLabels.fitPage : zoomLabels.fitWidth, fitScales[mode]);
        }

        return mode === 1 ? namedZoomLabel(zoomLabels.actual, 1) : withPercent(zoomLabels.percent, mode);
    };

    const editingElement = editingId === null
        ? null
        : elements.find((element) => element.id === editingId) ?? null;

    // Moves an element without recording history, and keeps the latest elements available straight away.
    const setElementPosition = useCallback((id: number, posx: number, posy: number) => {
        elementsReference.current = elementsReference.current.map((element) => (
            element.id === id ? {...element, posx, posy} : element
        ));
        setElements((current) => current.map((element) => (
            element.id === id ? {...element, posx, posy} : element
        )));
    }, []);

    // Every completed drag, nudge and committed coordinate arrives here once, so each is one history entry.
    const handlePositionChange = useCallback((id: number, posx: number, posy: number, constrained: boolean) => {
        const previous = elementsReference.current.find(element => element.id === id);
        if (previous) {
            moveSequenceReference.current += 1;
            const move = {
                sequence: moveSequenceReference.current,
                id,
                from: {posx: previous.posx, posy: previous.posy},
                to: {posx, posy},
            };
            updateHistory(current => recordMove(current, move));
        }

        setElementPosition(id, posx, posy);
        setPositionFeedback(constrained ? {id, feedback: 'constrained'} : null);
    }, [setElementPosition, updateHistory]);

    // History is frozen while saving, so what a save covers stays clear, and while the Edit element or Add
    // element form is open. A drag under way also holds it. A typed coordinate that is not confirmed yet can be undone,
    // because Undo applies it first; a rejected one is reported instead.
    const historyAvailable = !saving && editingId === null && addingType === null;
    const canUndo = historyAvailable && (history.past.length > 0 || typedPending);
    const canRedo = historyAvailable && history.future.length > 0;

    const handleDragPreview = useCallback((id: number, position: ConstrainedPosition | null) => {
        if (position === null) {
            activeDragsReference.current.delete(id);
        } else {
            activeDragsReference.current.add(id);
        }

        // Pointer moves are snapped to whole millimetres, so most of them do not change the preview.
        setDragPreview(current => {
            if (position === null) {
                return null;
            }

            if (current?.id === id && current.posx === position.posx && current.posy === position.posy
                && current.constrained === position.constrained) {
                return current;
            }

            return {...position, id};
        });
        setPositionFeedback(current => {
            if (!position?.constrained) {
                return null;
            }

            return current?.id === id && current.feedback === 'constrained' ? current : {id, feedback: 'constrained'};
        });
    }, []);

    const handleSizeChange = useCallback((id: number, width: number, height: number) => {
        setSizes(current => {
            const size = current[id] as {width: number; height: number} | undefined;
            if (size?.width === width && size.height === height) {
                return current;
            }

            return {...current, [id]: {width, height}};
        });
    }, []);

    const selectedElement = selectedId === null
        ? null
        : elements.find(element => element.id === selectedId) ?? null;

    const handlePositionInput = useCallback((posx: number, posy: number): CertificateElementData[] => {
        if (!selectedElement) {
            return elements;
        }

        const size = sizes[selectedElement.id] ?? {width: 0, height: 0};
        const target = constrainPosition(
            {posx, posy},
            {posx: selectedElement.posx, posy: selectedElement.posy},
            selectedElement.refpoint,
            size.width,
            size.height,
            page,
        );
        handlePositionChange(selectedElement.id, target.posx, target.posy, target.constrained);

        return elements.map(element => (
            element.id === selectedElement.id ? {...element, posx: target.posx, posy: target.posy} : element
        ));
    }, [elements, handlePositionChange, page, selectedElement, sizes]);

    /**
     * Apply a typed position that was not confirmed with Enter or blur, which browsers do not always fire
     * before a button click.
     *
     * @returns The elements including that position, or null when a typed value was rejected.
     */
    const commitPendingPosition = useCallback((): CertificateElementData[] | null => {
        const pending = inspectorReference.current?.commitPending() ?? null;
        if (pending === 'invalid') {
            return null;
        }

        return pending === null ? elements : handlePositionInput(pending.posx, pending.posy);
    }, [elements, handlePositionInput]);

    const applyHistoryMove = useCallback((id: number, position: PositionMm) => {
        setElementPosition(id, position.posx, position.posy);
        setPositionFeedback(null);
        setSelectedId(id);
    }, [setElementPosition]);

    // A typed coordinate that was not confirmed yet is applied first, as blur or Enter would, because
    // browsers do not always blur the field before a button click. It becomes the latest move, so an
    // undo reverses it and a redo has nothing left to redo. A rejected value is reported and nothing runs.
    const handleUndo = useCallback((): boolean => {
        if (!historyAvailable || activeDragsReference.current.size > 0 || commitPendingPosition() === null) {
            return false;
        }

        const result = undoMove(historyReference.current);
        if (result === null) {
            return false;
        }

        updateHistory(() => result.history);
        applyHistoryMove(result.move.id, result.move.from);

        return true;
    }, [applyHistoryMove, commitPendingPosition, historyAvailable, updateHistory]);

    const handleRedo = useCallback((): boolean => {
        if (!historyAvailable || activeDragsReference.current.size > 0 || commitPendingPosition() === null) {
            return false;
        }

        const result = redoMove(historyReference.current);
        if (result === null) {
            return false;
        }

        updateHistory(() => result.history);
        applyHistoryMove(result.move.id, result.move.to);

        return true;
    }, [applyHistoryMove, commitPendingPosition, historyAvailable, updateHistory]);

    // Ctrl or Cmd+Z undoes; Ctrl or Cmd+Shift+Z and Ctrl+Y redo. Fields and dialogs keep their own undo,
    // and the Edit element form is not part of this history.
    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent) => {
            if (event.defaultPrevented || event.isComposing || event.altKey || !(event.ctrlKey || event.metaKey)
                || !isEditorShortcutTarget(event.target)) {
                return;
            }

            const key = event.key.toLowerCase();
            let handled = false;
            if (key === 'z') {
                handled = event.shiftKey ? handleRedo() : handleUndo();
            } else if (key === 'y' && event.ctrlKey && !event.metaKey && !event.shiftKey) {
                handled = handleRedo();
            }

            if (handled) {
                event.preventDefault();
            }
        };
        document.addEventListener('keydown', handleShortcut);

        return () => {
            document.removeEventListener('keydown', handleShortcut);
        };
    }, [handleRedo, handleUndo]);

    // Whether the last press or focus was in the editor, so keys from a page left blank are not taken once the
    // user has moved on to the rest of the page.
    const editorReference = useRef<HTMLDivElement | null>(null);
    const editorActiveReference = useRef(true);
    // Whether the selection was cleared since focus last moved.
    const clearedReference = useRef(false);
    const previousSelectedReference = useRef(selectedId);
    useEffect(() => {
        if (selectedId === null && previousSelectedReference.current !== null) {
            clearedReference.current = true;
        }

        previousSelectedReference.current = selectedId;
    }, [selectedId]);
    useEffect(() => {
        const track = (event: Event) => {
            if (event.type === 'focusin') {
                clearedReference.current = false;
            }

            editorActiveReference.current = event.target instanceof Node
                && editorReference.current?.contains(event.target) === true;
        };

        document.addEventListener('pointerdown', track, {capture: true});
        document.addEventListener('focusin', track);

        return () => {
            document.removeEventListener('pointerdown', track, {capture: true});
            document.removeEventListener('focusin', track);
        };
    }, []);

    // Arrow keys move the selected element, or the element that has focus, and Escape clears the selection,
    // wherever focus is in the editor: a click or a pick from the Elements list does not always move focus to
    // the element. Nothing happens during a drag, or while a form or the Add element menu is open.
    const nudgeEditable = editingId === null && addingType === null && !pickerOpen;
    useEffect(() => {
        const handleNudge = (event: KeyboardEvent) => {
            const direction = NUDGE_DIRECTIONS.get(event.key);
            if ((!direction && event.key !== 'Escape') || event.defaultPrevented || event.isComposing || event.ctrlKey
                || event.metaKey || event.altKey || !nudgeEditable || activeDragsReference.current.size > 0
                || !isNudgeTarget(event.target, editorActiveReference.current)) {
                return;
            }

            if (!direction) {
                setSelectedId(null);

                return;
            }

            const focused = event.target instanceof Element ? event.target.closest('.element') : null;
            // Escape leaves focus on the element, so its arrow keys stay with the browser until focus moves or
            // something is selected again.
            if (focused && selectedId === null && clearedReference.current) {
                return;
            }

            const id = focused ? elements.find(element => `element-${element.id}` === focused.id)?.id : selectedId;
            const element = elements.find(candidate => candidate.id === id);
            if (!element) {
                return;
            }

            // Whole millimetres, so every step moves the stored position by exactly the step size.
            const step = event.shiftKey ? KEYBOARD_NUDGE_MM_LARGE : KEYBOARD_NUDGE_MM;
            const size = sizes[element.id] ?? {width: 0, height: 0};
            const target = constrainPosition(
                {posx: element.posx + (direction.x * step), posy: element.posy + (direction.y * step)},
                {posx: element.posx, posy: element.posy},
                element.refpoint,
                size.width,
                size.height,
                page,
            );
            event.preventDefault();
            setSelectedId(element.id);
            handlePositionChange(element.id, target.posx, target.posy, target.constrained);
        };

        document.addEventListener('keydown', handleNudge);

        return () => {
            document.removeEventListener('keydown', handleNudge);
        };
    }, [elements, handlePositionChange, nudgeEditable, page, selectedId, sizes]);

    const handleInvalidPosition = useCallback(() => {
        if (selectedId !== null) {
            setPositionFeedback({id: selectedId, feedback: 'invalid'});
        }
    }, [selectedId]);

    const selectedSize = selectedElement ? sizes[selectedElement.id] ?? {width: 0, height: 0} : null;
    const selectedPosition = dragPreview !== null && dragPreview.id === selectedId ? dragPreview : selectedElement;
    const inspected = selectedElement && selectedPosition && selectedSize
        ? {element: selectedElement, position: selectedPosition, size: selectedSize}
        : null;

    const handleSelect = useCallback((id: number) => {
        setSelectedId(id);
    }, []);

    const handleDeselect = useCallback(() => {
        setSelectedId(null);
    }, []);

    const handleListSelect = useCallback((id: number) => {
        if (selectedId === id) {
            setSelectedId(null);

            return;
        }

        setSelectedId(id);
        // Only scroll when the preview is hidden by the viewport or the scrollable canvas, so the
        // focused list button is not scrolled away needlessly. Fit to page already shows the whole page, so
        // scrolling to an element beyond it would only hide part of it; the canvas keeps its origin there.
        const wrap = canvasWrapReference.current;
        const node = wrap?.querySelector<HTMLElement>(`#element-${id}`);
        const element = elements.find(candidate => candidate.id === id);
        if (!wrap || !node || !element || typeof node.scrollIntoView !== 'function'
            || (zoomMode === 'page' && isBeyondPage(element, sizes[id] ?? {width: 0, height: 0}, page))) {
            return;
        }

        const viewport = {
            top: 0,
            left: 0,
            bottom: window.innerHeight,
            right: window.innerWidth,
        };
        if (!isRectVisibleWithin(node.getBoundingClientRect(), [viewport, wrap.getBoundingClientRect()])) {
            node.scrollIntoView({block: 'nearest', inline: 'nearest'});
        }
    }, [elements, page, selectedId, sizes, zoomMode]);

    const handleListKeyDown = useCallback((event: ReactKeyboardEvent<HTMLButtonElement>) => {
        if (event.key !== 'Escape') {
            return;
        }

        event.preventDefault();
        setSelectedId(null);
    }, []);

    const handleCanvasClick = useCallback((event: ReactMouseEvent<HTMLDivElement>) => {
        // Clicking empty page space clears the selection; element clicks are handled by the element.
        if (event.target !== event.currentTarget) {
            return;
        }

        setSelectedId(null);
    }, []);

    const handleEditSelected = useCallback(() => {
        if (selectedId === null || commitPendingPosition() === null) {
            return;
        }

        setEditingId(selectedId);
    }, [commitPendingPosition, selectedId]);

    const handleCloseEdit = useCallback(() => {
        setEditingId(null);
    }, []);

    const handleAddElement = useCallback((type: string) => {
        if (savingRef.current || commitPendingPosition() === null) {
            return;
        }

        // Focus returns to the Add element button when the form closes, not to the type that was chosen.
        pickerToggleReference.current?.focus();
        setPickerOpen(false);
        setAddingType(type);
    }, [commitPendingPosition]);

    const handlePickerKeyDown = useCallback((event: ReactKeyboardEvent<HTMLDivElement>) => {
        if (event.key !== 'Escape' || !pickerOpen) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        pickerToggleReference.current?.focus();
        setPickerOpen(false);
    }, [pickerOpen]);

    const handlePickerBlur = useCallback((event: ReactFocusEvent<HTMLDivElement>) => {
        // Safari reports no destination when a click on an option follows keyboard focus, so only a known target
        // outside the picker closes it here; a press outside is handled below.
        if (event.relatedTarget !== null && !event.currentTarget.contains(event.relatedTarget)) {
            setPickerOpen(false);
        }
    }, []);

    // Safari does not focus a button that is clicked, so a menu opened by a click has no focus to lose or to press
    // Escape in. A press or Escape outside it closes it.
    useEffect(() => {
        if (!pickerOpen) {
            return undefined;
        }

        const dismiss = (event: Event) => {
            if (!(event.target instanceof Node && pickerReference.current?.contains(event.target))) {
                setPickerOpen(false);
            }
        };

        const dismissOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                dismiss(event);
            }
        };

        document.addEventListener('pointerdown', dismiss);
        document.addEventListener('keydown', dismissOnEscape);

        return () => {
            document.removeEventListener('pointerdown', dismiss);
            document.removeEventListener('keydown', dismissOnEscape);
        };
    }, [pickerOpen]);

    const handleCloseAdd = useCallback(() => {
        setAddingType(null);
    }, []);

    // The element is already persisted, so it is not an unsaved change and cannot be undone from here. Its
    // persisted position becomes its saved position, and other elements' unsaved moves are untouched.
    const handleAdded = useCallback((result: CertificateElementData) => {
        const added = {...result, type: addingType ?? undefined};
        elementsReference.current = [...elementsReference.current.filter(element => element.id !== added.id), added];
        setElements(elementsReference.current);
        setSavedPositions(current => ({...current, [added.id]: {posx: added.posx, posy: added.posy}}));
        setPositionFeedback(null);
        setSelectedId(added.id);
        setAddingType(null);
    }, [addingType]);

    const handleSaved = useCallback((update: Partial<CertificateElementData> & {id: number}, continueEditing: boolean) => {
        setElements((current) => current.map((element) => (
            element.id === update.id ? {...element, ...update} : element
        )));
        // The form has already persisted this element, including the position it returned. That cannot be
        // undone from here, so it becomes the saved position; other elements' unsaved moves are untouched.
        setSavedPositions(current => {
            const saved = current[update.id] as SavedPositions[number] | undefined;

            return saved === undefined
                ? current
                : {...current, [update.id]: {posx: update.posx ?? saved.posx, posy: update.posy ?? saved.posy}};
        });
        // Undo and redo must not change what the form saved. Coordinates it did not submit stay undoable.
        updateHistory(current => settlePersistedCoordinates(current, update.id, {posx: update.posx, posy: update.posy}));

        if (!continueEditing) {
            setEditingId(null);
        }
    }, [updateHistory]);

    const handleSavePositions = useCallback(async(closeAfterSave: boolean) => {
        if (savingRef.current) {
            return;
        }

        const current = commitPendingPosition();
        if (current === null) {
            return;
        }

        const positions: ElementPositionValue[] = current.map((element) => ({
            id: element.id,
            posx: element.posx,
            posy: element.posy,
        }));
        // Every move up to here, including a typed value just applied, is part of this save.
        const savedThrough = moveSequenceReference.current;
        savingRef.current = true;
        setSaving(true);
        setSaveResult(null);
        try {
            await savePositions(templateid, positions);
        } catch (error) {
            // The unsaved changes stay in the editor, so the save can be retried.
            savingRef.current = false;
            setSaving(false);
            setSaveResult('failed');
            await notifyException(error);

            return;
        }

        // What was sent is now persisted. Anything moved while the request was in flight is not, so it
        // stays unsaved rather than being lost or reported as saved.
        setSavedPositions(Object.fromEntries(positions.map(({id, posx, posy}) => [id, {posx, posy}])));
        updateHistory(existing => forgetSavedMoves(existing, savedThrough));
        setSaveResult('saved');
        const movedWhileSaving = elementsReference.current.some((element) => {
            const sent = positions.find(({id}) => id === element.id);

            return sent !== undefined && (sent.posx !== element.posx || sent.posy !== element.posy);
        });
        if (closeAfterSave && !movedWhileSaving && !typedPendingReference.current && activeDragsReference.current.size === 0) {
            leavingReference.current = true;
            redirect(editurl);

            return;
        }

        savingRef.current = false;
        setSaving(false);
    }, [commitPendingPosition, editurl, templateid, updateHistory]);

    const handleSaveAndClose = useCallback(() => {
        void handleSavePositions(true);
    }, [handleSavePositions]);

    const handleSaveAndContinue = useCallback(() => {
        void handleSavePositions(false);
    }, [handleSavePositions]);

    const handleCancel = useCallback(async() => {
        if (unsaved && !await confirmDiscard(saveLabels.discardTitle, saveLabels.discardQuestion, saveLabels.discard)) {
            return;
        }

        leavingReference.current = true;
        redirect(editurl);
    }, [editurl, saveLabels, unsaved]);

    let saveStatus = '';
    if (saving) {
        saveStatus = saveLabels.saving;
    } else if (unsaved) {
        saveStatus = saveResult === 'failed' ? saveLabels.failed : saveLabels.unsaved;
    } else if (saveResult === 'saved') {
        saveStatus = saveLabels.saved;
    }

    // Left/right margin guides matching the usable area; the toggle only shows when a guide could be drawn.
    const hasMarginGuides = page.leftmargin > 0 || page.rightmargin > 0;
    const leftGuide = mmToPx(page.leftmargin || 0);
    const rightGuide = mmToPx(page.width) - mmToPx(page.rightmargin || 0);

    // Fit to page shows the whole page, so the canvas stays at its origin: focusing an element beyond the page
    // would otherwise pan it, and choosing Fit to page again cannot restore the view.
    const handleCanvasScroll = (event: ReactUIEvent<HTMLDivElement>) => {
        const wrap = event.currentTarget;
        if (zoomMode === 'page' && (wrap.scrollTop !== 0 || wrap.scrollLeft !== 0)) {
            wrap.scrollTop = 0;
            wrap.scrollLeft = 0;
        }
    };

    // Fit to page shows only the page, so an element wholly beyond it is left out of the canvas tab order. It stays
    // selectable from the Elements list.
    const isCanvasFocusable = (element: CertificateElementData) => zoomMode !== 'page'
        || !isBeyondPage(element, sizes[element.id] ?? {width: 0, height: 0}, page);

    // The zoom follows the select, whose value is a fit mode or a fixed zoom step. The buttons only ever move
    // to a step, so the select always shows an option that matches the zoom.
    const handleZoomSelect = (value: string) => {
        if (value === 'page') {
            // The whole page fits, so a scroll position kept from a larger zoom would only hide part of it.
            const wrap = canvasWrapReference.current;
            if (wrap) {
                wrap.scrollTop = 0;
                wrap.scrollLeft = 0;
            }

            setZoomMode('page');
        } else if (value === 'width') {
            setZoomMode('width');
        } else {
            const step = ZOOM_STEPS.find(candidate => String(candidate) === value);
            if (step !== undefined) {
                setZoomMode(step);
            }
        }
    };

    return (
        <div ref={editorReference} className='rearrange-editor'>
            <div className='rearrange-header'>
                <div className='buttons rearrange-actions'>
                    <span
                        className={`rearrange-save-status small${saveResult === 'failed' && !saving ? ' text-danger' : ''}`}
                        aria-live='polite'
                    >
                        {/* Hidden copy of the longest status, so the toolbar keeps its height as the status changes. */}
                        <span className='rearrange-save-status-reserve' aria-hidden='true'>{saveLabels.failed}</span>
                        <span className='rearrange-save-status-text'>{saveStatus}</span>
                    </span>
                    <button
                        type='button'
                        className='btn btn-link cancelbtn'
                        onClick={() => {
                            void handleCancel();
                        }}
                        disabled={saving}
                    >
                        {cancelLabel}
                    </button>
                    {/* Not disabled while saving, so keyboard focus stays on the button that was pressed. */}
                    <button
                        type='button'
                        className={`btn btn-secondary applypositionsbtn${saving ? ' disabled' : ''}`}
                        onClick={handleSaveAndContinue}
                        aria-disabled={saving}
                    >
                        {saveAndContinueLabel}
                    </button>
                    <button
                        type='button'
                        className={`btn btn-primary savepositionsbtn${saving ? ' disabled' : ''}`}
                        onClick={handleSaveAndClose}
                        aria-disabled={saving}
                    >
                        {saveAndCloseLabel}
                    </button>
                </div>
                {/* Controls stay enabled when unavailable, so keyboard focus is not lost at the limits. */}
                <div className='rearrange-toolbar' role='toolbar' aria-label={toolLabels.tools}>
                    <div className='btn-group' role='group'>
                        <button
                            type='button'
                            className={`${zoomButtonClass} rearrange-undo${canUndo ? '' : ' disabled'}`}
                            aria-disabled={!canUndo}
                            aria-keyshortcuts='Control+Z Meta+Z'
                            onClick={() => {
                                handleUndo();
                            }}
                        >
                            {historyLabels.undo}
                        </button>
                        <button
                            type='button'
                            className={`${zoomButtonClass} rearrange-redo${canRedo ? '' : ' disabled'}`}
                            aria-disabled={!canRedo}
                            aria-keyshortcuts='Control+Shift+Z Meta+Shift+Z Control+Y'
                            onClick={() => {
                                handleRedo();
                            }}
                        >
                            {historyLabels.redo}
                        </button>
                    </div>
                    <div className='rearrange-zoom-controls' role='group' aria-label={zoomLabels.group}>
                        <button
                            type='button'
                            className={`${zoomButtonClass} rearrange-zoom-out${zoomOutTo === null ? ' disabled' : ''}`}
                            aria-label={zoomLabels.zoomOut}
                            title={zoomLabels.zoomOut}
                            aria-disabled={zoomOutTo === null}
                            onClick={() => {
                                if (zoomOutTo !== null) {
                                    setZoomMode(zoomOutTo);
                                }
                            }}
                        >
                            <span aria-hidden='true'>{'\u{2212}'}</span>
                        </button>
                        <select
                            className='form-select form-select-sm rearrange-zoom-select'
                            aria-label={zoomLabels.level}
                            value={typeof zoomMode === 'number' ? String(zoomMode) : zoomMode}
                            onChange={event => {
                                handleZoomSelect(event.target.value);
                            }}
                        >
                            <option value='page'>{zoomOptionLabel('page')}</option>
                            <option value='width'>{zoomOptionLabel('width')}</option>
                            {ZOOM_STEPS.map(step => (
                                <option key={step} value={String(step)}>{zoomOptionLabel(step)}</option>
                            ))}
                        </select>
                        {/* The buttons change the select without moving focus, so the new zoom is announced here. */}
                        <span className='visually-hidden' aria-live='polite' aria-atomic='true'>{zoomOptionLabel(zoomMode)}</span>
                        <button
                            type='button'
                            className={`${zoomButtonClass} rearrange-zoom-in${zoomInTo === null ? ' disabled' : ''}`}
                            aria-label={zoomLabels.zoomIn}
                            title={zoomLabels.zoomIn}
                            aria-disabled={zoomInTo === null}
                            onClick={() => {
                                if (zoomInTo !== null) {
                                    setZoomMode(zoomInTo);
                                }
                            }}
                        >
                            <span aria-hidden='true'>+</span>
                        </button>
                    </div>
                    {hasMarginGuides && (
                        <div className='form-check form-switch rearrange-guides-toggle'>
                            <input
                                id={guidesId}
                                type='checkbox'
                                role='switch'
                                className='form-check-input'
                                checked={showGuides}
                                onChange={event => {
                                    setShowGuides(event.target.checked);
                                }}
                            />
                            <label htmlFor={guidesId} className='form-check-label small'>{toolLabels.guides}</label>
                        </div>
                    )}
                </div>
            </div>
            {/* Always mounted, so a change of selection is announced; the Position panel is replaced on each change. */}
            <p id={selectionStatusId} className='visually-hidden' aria-live='polite'>
                {selectedElement
                    ? selectionLabels.selected.replace('{$a}', () => elementLabel(selectedElement))
                    : selectionLabels.none}
            </p>
            <div className='rearrange-workspace'>
                <section className='rearrange-elements-panel' aria-labelledby={panelHeadingId}>
                    <div className='rearrange-panel-header'>
                        <h4 id={panelHeadingId} className='rearrange-panel-heading'>{elementsLabel}</h4>
                        <div
                            ref={pickerReference}
                            className='rearrange-add-element'
                            onKeyDown={handlePickerKeyDown}
                            onBlur={handlePickerBlur}
                        >
                            <button
                                ref={pickerToggleReference}
                                type='button'
                                className='btn btn-outline-secondary btn-sm rearrange-add-element-btn'
                                aria-expanded={pickerOpen}
                                aria-controls={pickerOpen ? pickerId : undefined}
                                onClick={() => {
                                    setPickerOpen(open => !open);
                                }}
                                disabled={saving || elementtypes.length === 0}
                            >
                                <span aria-hidden='true'>+</span> {newElementLabels.add}
                            </button>
                            {pickerOpen && (
                                <ul
                                    id={pickerId}
                                    className='dropdown-menu show rearrange-add-menu'
                                    aria-label={newElementLabels.type}
                                >
                                    {elementtypes.map(({type, label}) => (
                                        <li key={type}>
                                            <button
                                                type='button'
                                                className='dropdown-item rearrange-add-menu-item'
                                                data-elementtype={type}
                                                onClick={() => {
                                                    handleAddElement(type);
                                                }}
                                            >
                                                {label}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                    {elements.length === 0
                        ? <p className='rearrange-elements-empty'>{noElementsLabel}</p>
                        : (
                            <ul className='rearrange-elements-list list-unstyled'>
                                {elements.map(element => (
                                    <li key={element.id}>
                                        <button
                                            type='button'
                                            className={[
                                                'rearrange-elements-item',
                                                element.id === selectedId ? 'is-selected' : '',
                                            ].filter(Boolean).join(' ')}
                                            data-elementid={element.id}
                                            aria-pressed={element.id === selectedId}
                                            onClick={() => {
                                                handleListSelect(element.id);
                                            }}
                                            onKeyDown={handleListKeyDown}
                                        >
                                            {elementLabel(element)}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                </section>
                {/*
                    Before the canvas, so the tab order follows the visual order where it is above or beside it. It is
                    always shown, with disabled fields until an element is selected, so selecting or deselecting never
                    changes the layout. It is static, so it never covers the page.
                */}
                <PositionInspector
                    ref={inspectorReference}
                    elementId={inspected?.element.id ?? null}
                    position={inspected && {posx: inspected.position.posx, posy: inspected.position.posy}}
                    refpoint={inspected?.element.refpoint ?? REF_POINT_TOPLEFT}
                    name={inspected ? elementLabel(inspected.element) : null}
                    statusId={selectionStatusId}
                    disabled={saving}
                    outOfBounds={inspected !== null && isPositionOutOfBounds(
                        inspected.position,
                        inspected.element.refpoint,
                        inspected.size.width,
                        inspected.size.height,
                        page,
                    )}
                    feedback={inspected && positionFeedback?.id === inspected.element.id
                        ? positionFeedback.feedback
                        : null}
                    onEdit={handleEditSelected}
                    onChange={(posx, posy) => {
                        handlePositionInput(posx, posy);
                    }}
                    onInvalid={handleInvalidPosition}
                    onPendingChange={handleTypedPending}
                />
                <div className='rearrange-canvas-column'>
                    <div
                        ref={canvasWrapReference}
                        className={`rearrange-canvas-wrap${zoomMode === 'page' ? ' is-fit-page' : ''}`}
                        onScroll={handleCanvasScroll}
                    >
                        <div className='rearrange-zoom-sizer' style={sizerStyle}>
                            <div
                                id="pdf"
                                className="rearrange-pdf"
                                data-templateid={templateid}
                                data-contextid={contextid}
                                style={pageStyle}
                                role="group"
                                aria-label={pageLabel}
                                onClick={handleCanvasClick}
                            >
                                {(showGuides && page.leftmargin > 0) && (
                                    <div
                                        className="rearrange-margin-guide rearrange-margin-guide-left"
                                        style={{left: leftGuide}}
                                        aria-hidden="true"
                                    />
                                )}
                                {(showGuides && page.rightmargin > 0) && (
                                    <div
                                        className="rearrange-margin-guide rearrange-margin-guide-right"
                                        style={{left: rightGuide}}
                                        aria-hidden="true"
                                    />
                                )}
                                {elements.map((element) => (
                                    <Fragment key={element.id}>
                                        <CertificateElement
                                            element={element}
                                            page={page}
                                            onPositionChange={handlePositionChange}
                                            selected={element.id === selectedId}
                                            selectionLayer={selectionLayer}
                                            onSelect={handleSelect}
                                            onDeselect={handleDeselect}
                                            onDragPreview={handleDragPreview}
                                            onSizeChange={handleSizeChange}
                                            scale={zoom}
                                            focusable={isCanvasFocusable(element)}
                                        />
                                        {/*
                                            Page decoration, not an element: the PDF draws it in sequence,
                                            so later elements cover it.
                                        */}
                                        {element.type === 'border' && (
                                            <div
                                                className='rearrange-page-border'
                                                style={pageBorderStyle(element, zoom)}
                                                aria-hidden='true'
                                            />
                                        )}
                                    </Fragment>
                                ))}
                                <div ref={setSelectionLayer} className='rearrange-selection-layer' aria-hidden='true'/>
                            </div>
                        </div>
                    </div>
                    <p className='rearrange-page-size small text-body-secondary'>{toolLabels.size}</p>
                </div>
            </div>
            {editingElement && (
                <EditElementModal
                    templateid={templateid}
                    contextid={contextid}
                    element={editingElement}
                    currentPosx={editingElement.posx}
                    currentPosy={editingElement.posy}
                    onClose={handleCloseEdit}
                    onSaved={handleSaved}
                />
            )}
            {addingType !== null && (
                <EditElementModal
                    templateid={templateid}
                    contextid={contextid}
                    newElement={{pageid, type: addingType}}
                    onClose={handleCloseAdd}
                    onAdded={handleAdded}
                />
            )}
        </div>
    );
}

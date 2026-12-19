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
    useCallback,
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
    type KeyboardEvent as ReactKeyboardEvent,
    type MouseEvent as ReactMouseEvent,
} from 'react';
import {getString, getStrings} from '@moodle/lms/core/stringUtils';
import {redirect} from '@moodle/lms/core/location';
import CertificateElement from './CertificateElement';
import EditElementModal from './EditElementModal';
import PositionInspector, {type PositionFeedback, type PositionInspectorHandle} from './PositionInspector';
import {
    constrainPosition,
    isPositionOutOfBounds,
    isRectVisibleWithin,
    mmToPx,
    type ConstrainedPosition,
} from './position';
import {notifyException, savePositions} from './repository';
import type {
    CertificateElement as CertificateElementData,
    ElementPositionValue,
    RearrangeProps,
} from './types';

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
        page,
        elements: initialElements,
        editurl,
        rearrangeurl,
    } = props;

    const [elements, setElements] = useState<CertificateElementData[]>(initialElements);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    // Ref guards against duplicate saves before React re-renders disabled buttons.
    const savingRef = useRef(false);
    const [saveAndCloseLabel, setSaveAndCloseLabel] = useState('Save and close');
    const [saveAndContinueLabel, setSaveAndContinueLabel] = useState('Save and continue');
    const [cancelLabel, setCancelLabel] = useState('Cancel');
    const [pageLabel, setPageLabel] = useState('Certificate page');
    const [editLabel, setEditLabel] = useState('Edit element');
    const [elementsLabel, setElementsLabel] = useState('Elements');
    const [noElementsLabel, setNoElementsLabel] = useState('There are no elements on this page.');
    const [noSelectionLabel, setNoSelectionLabel] = useState('No element selected.');
    const [selectedTemplate, setSelectedTemplate] = useState('Selected element: {$a}');
    const [fallbackNames, setFallbackNames] = useState<Record<number, string>>({});
    const [selectionLayer, setSelectionLayer] = useState<HTMLDivElement | null>(null);
    // Rendered element sizes in pixels, reported by the canvas, for bounds checks on typed positions.
    const [sizes, setSizes] = useState<Record<number, {width: number; height: number}>>({});
    const [dragPreview, setDragPreview] = useState<(ConstrainedPosition & {id: number}) | null>(null);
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
    const inspectorReference = useRef<PositionInspectorHandle | null>(null);
    const panelHeadingId = useId();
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
        // The selection placeholder is kept and substituted in render so the status follows the selection.
        getStrings([
            {key: 'editelement', component: 'mod_customcert'},
            {key: 'elements', component: 'mod_customcert'},
            {key: 'noelementsonpage', component: 'mod_customcert'},
            {key: 'noelementselected', component: 'mod_customcert'},
            {key: 'selectedelement', component: 'mod_customcert', param: '{$a}'},
        ]).then(([edit, list, empty, none, selection]) => {
            if (!cancelled) {
                setEditLabel(edit);
                setElementsLabel(list);
                setNoElementsLabel(empty);
                setNoSelectionLabel(none);
                setSelectedTemplate(selection);
            }

            return undefined;
        }).catch(() => {
            // Keep the English fallback labels.
        });
        return () => {
            cancelled = true;
        };
    }, []);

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

    const pageStyle = useMemo(() => ({
        width: `${page.width}mm`,
        height: `${page.height}mm`,
        position: 'relative' as const,
    }), [page.height, page.width]);

    const editingElement = editingId === null
        ? null
        : elements.find((element) => element.id === editingId) ?? null;

    const handlePositionChange = useCallback((id: number, posx: number, posy: number, constrained: boolean) => {
        setElements((current) => current.map((element) => (
            element.id === id ? {...element, posx, posy} : element
        )));
        setPositionFeedback(constrained ? {id, feedback: 'constrained'} : null);
    }, []);

    const handleDragPreview = useCallback((id: number, position: ConstrainedPosition | null) => {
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

    const handleInvalidPosition = useCallback(() => {
        if (selectedId !== null) {
            setPositionFeedback({id: selectedId, feedback: 'invalid'});
        }
    }, [selectedId]);

    const selectedSize = selectedElement ? sizes[selectedElement.id] ?? {width: 0, height: 0} : null;
    const selectedPosition = dragPreview !== null && dragPreview.id === selectedId ? dragPreview : selectedElement;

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
        // focused list button is not scrolled away needlessly.
        const wrap = canvasWrapReference.current;
        const node = wrap?.querySelector<HTMLElement>(`#element-${id}`);
        if (!wrap || !node || typeof node.scrollIntoView !== 'function') {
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
    }, [selectedId]);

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

    const handleSaved = useCallback((update: Partial<CertificateElementData> & {id: number}) => {
        setElements((current) => current.map((element) => (
            element.id === update.id ? {...element, ...update} : element
        )));
        setEditingId(null);
    }, []);

    const handleSavePositions = useCallback(async(redirectUrl: string) => {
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
        savingRef.current = true;
        setSaving(true);
        try {
            await savePositions(templateid, positions);
            redirect(redirectUrl);
        } catch (error) {
            savingRef.current = false;
            setSaving(false);
            await notifyException(error);
        }
    }, [commitPendingPosition, templateid]);

    const handleSaveAndClose = useCallback(() => {
        void handleSavePositions(editurl);
    }, [editurl, handleSavePositions]);

    const handleSaveAndContinue = useCallback(() => {
        void handleSavePositions(rearrangeurl);
    }, [handleSavePositions, rearrangeurl]);

    const handleCancel = useCallback(() => {
        redirect(editurl);
    }, [editurl]);

    // Left/right margin guides matching the usable area.
    const leftGuide = mmToPx(page.leftmargin || 0);
    const rightGuide = mmToPx(page.width) - mmToPx(page.rightmargin || 0);

    return (
        <>
            <div className="buttons rearrange-actions">
                <button
                    type="button"
                    className="btn btn-primary savepositionsbtn"
                    onClick={handleSaveAndClose}
                    disabled={saving}
                >
                    {saveAndCloseLabel}
                </button>
                <button
                    type="button"
                    className="btn btn-secondary applypositionsbtn"
                    onClick={handleSaveAndContinue}
                    disabled={saving}
                >
                    {saveAndContinueLabel}
                </button>
                <button
                    type='button'
                    className='btn btn-outline-secondary editelementbtn'
                    onClick={handleEditSelected}
                    disabled={saving || selectedElement === null}
                    aria-describedby={selectionStatusId}
                >
                    {editLabel}
                </button>
                <button
                    type="button"
                    className="btn btn-link cancelbtn"
                    onClick={handleCancel}
                    disabled={saving}
                >
                    {cancelLabel}
                </button>
            </div>
            <div className="rearrange-workspace">
                <section className='rearrange-elements-panel' aria-labelledby={panelHeadingId}>
                    <h4 id={panelHeadingId} className='h6 rearrange-elements-heading'>{elementsLabel}</h4>
                    <p id={selectionStatusId} className='rearrange-selection-status small' aria-live='polite'>
                        {selectedElement
                            ? selectedTemplate.replace('{$a}', () => elementLabel(selectedElement))
                            : noSelectionLabel}
                    </p>
                    {elements.length === 0
                        ? <p className='rearrange-elements-empty'>{noElementsLabel}</p>
                        : (
                            <ul className='rearrange-elements-list list-unstyled'>
                                {elements.map(element => (
                                    <li key={element.id}>
                                        <button
                                            type='button'
                                            className={[
                                                'btn',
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
                <div ref={canvasWrapReference} className='rearrange-canvas-wrap'>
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
                        {(page.leftmargin > 0) && (
                            <div
                                className="rearrange-margin-guide rearrange-margin-guide-left"
                                style={{left: leftGuide}}
                                aria-hidden="true"
                            />
                        )}
                        {(page.rightmargin > 0) && (
                            <div
                                className="rearrange-margin-guide rearrange-margin-guide-right"
                                style={{left: rightGuide}}
                                aria-hidden="true"
                            />
                        )}
                        {elements.map((element) => (
                            <CertificateElement
                                key={element.id}
                                element={element}
                                page={page}
                                onPositionChange={handlePositionChange}
                                selected={element.id === selectedId}
                                selectionLayer={selectionLayer}
                                onSelect={handleSelect}
                                onDeselect={handleDeselect}
                                onDragPreview={handleDragPreview}
                                onSizeChange={handleSizeChange}
                            />
                        ))}
                        <div ref={setSelectionLayer} className='rearrange-selection-layer' aria-hidden='true'/>
                    </div>
                </div>
                {/* After the canvas, so showing it on selection never shifts the canvas under the pointer. */}
                {selectedElement && selectedPosition && selectedSize && (
                    <PositionInspector
                        ref={inspectorReference}
                        key={selectedElement.id}
                        position={{posx: selectedPosition.posx, posy: selectedPosition.posy}}
                        refpoint={selectedElement.refpoint}
                        outOfBounds={isPositionOutOfBounds(
                            selectedPosition,
                            selectedElement.refpoint,
                            selectedSize.width,
                            selectedSize.height,
                            page,
                        )}
                        feedback={positionFeedback?.id === selectedElement.id ? positionFeedback.feedback : null}
                        disabled={saving}
                        onChange={(posx, posy) => {
                            handlePositionInput(posx, posy);
                        }}
                        onInvalid={handleInvalidPosition}
                    />
                )}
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
        </>
    );
}

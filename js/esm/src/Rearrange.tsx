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
import {isRectVisibleWithin, mmToPx} from './position';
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
    const canvasWrapReference = useRef<HTMLDivElement | null>(null);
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

    const handlePositionChange = useCallback((id: number, posx: number, posy: number) => {
        setElements((current) => current.map((element) => (
            element.id === id ? {...element, posx, posy} : element
        )));
    }, []);

    const selectedElement = selectedId === null
        ? null
        : elements.find(element => element.id === selectedId) ?? null;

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
        if (selectedId === null) {
            return;
        }

        setEditingId(selectedId);
    }, [selectedId]);

    const handleCloseEdit = useCallback(() => {
        setEditingId(null);
    }, []);

    const handleSaved = useCallback((update: Partial<CertificateElementData> & {id: number}) => {
        setElements((current) => current.map((element) => (
            element.id === update.id ? {...element, ...update} : element
        )));
        setEditingId(null);
    }, []);

    const collectPositions = useCallback((): ElementPositionValue[] => {
        return elements.map((element) => ({
            id: element.id,
            posx: element.posx,
            posy: element.posy,
        }));
    }, [elements]);

    const handleSavePositions = useCallback(async(redirectUrl: string) => {
        if (savingRef.current) {
            return;
        }
        savingRef.current = true;
        setSaving(true);
        try {
            await savePositions(templateid, collectPositions());
            redirect(redirectUrl);
        } catch (error) {
            savingRef.current = false;
            setSaving(false);
            await notifyException(error);
        }
    }, [collectPositions, templateid]);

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
                            />
                        ))}
                        <div ref={setSelectionLayer} className='rearrange-selection-layer' aria-hidden='true'/>
                    </div>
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
        </>
    );
}

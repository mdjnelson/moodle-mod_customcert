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
 * Accessible edit dialogue for a certificate element.
 *
 * Loads the server-rendered editelement fragment and keeps the frontend
 * agnostic of concrete customcertelement_* types.
 *
 * @module     mod_customcert/EditElementModal
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    useCallback,
    useEffect,
    useId,
    useRef,
    useState,
    type KeyboardEvent as ReactKeyboardEvent,
    type MouseEvent as ReactMouseEvent,
} from 'react';
import {getString} from '@moodle/lms/core/stringUtils';
import {
    addElement,
    loadAddElementFragment,
    loadEditElementFragment,
    notifyException,
    replaceNodeContents,
    resetFormDirtyStates,
    saveElement,
    serializeForm,
} from './repository';
import type {CertificateElement} from './types';

type CommonModalProps = {
    /** Template id being edited. */
    templateid: number;
    /** Context id used for fragment loading. */
    contextid: number;
    /** Called when the dialogue should close without applying changes. */
    onClose: () => void;
};

/** Edit an existing element. */
type EditModeProps = CommonModalProps & {
    /** Element currently being edited. */
    element: CertificateElement;
    /** Latest posx/posy in mm to seed into the form (after drag). */
    currentPosx: number;
    /** Latest posy in mm to seed into the form (after drag). */
    currentPosy: number;
    /** Called after a successful save with updated element fields. */
    onSaved: (update: Partial<CertificateElement> & {id: number}) => void;
    newElement?: undefined;
};

/** Create a new element of one type on a page. */
type AddModeProps = CommonModalProps & {
    /** Page and type of the element being created. */
    newElement: {pageid: number; type: string};
    /** Called after the element was created, with the persisted element. */
    onAdded: (element: CertificateElement) => void;
    element?: undefined;
};

export type EditElementModalProps = EditModeProps | AddModeProps;

/**
 * Modal dialogue that hosts the PHP editelement form fragment.
 *
 * @param props Component props.
 * @returns Modal markup.
 */
export default function EditElementModal(props: EditElementModalProps) {
    const {templateid, contextid, onClose, element} = props;
    const currentPosx = props.element ? props.currentPosx : undefined;
    const currentPosy = props.element ? props.currentPosy : undefined;
    const newPageId = props.newElement?.pageid;
    const newType = props.newElement?.type;
    const onSaved = props.newElement === undefined ? props.onSaved : undefined;
    const onAdded = props.newElement === undefined ? undefined : props.onAdded;
    const titleId = useId();
    const contentId = useId();
    const dialogRef = useRef<HTMLDivElement | null>(null);
    const contentRef = useRef<HTMLDivElement | null>(null);
    const previousFocusRef = useRef<HTMLElement | null>(null);
    const [title, setTitle] = useState('Edit element');
    const [closeLabel, setCloseLabel] = useState('Close');
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    // Ref keeps close/cancel handlers (escape, backdrop, form cancel) in sync with the
    // latest saving state without re-subscribing document-level listeners on every change.
    const savingRef = useRef(false);

    useEffect(() => {
        savingRef.current = saving;
    }, [saving]);

    useEffect(() => {
        let cancelled = false;
        getString(newType === undefined ? 'editelement' : 'addelement', 'mod_customcert').then((value) => {
            if (!cancelled) {
                setTitle(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback title.
        });
        getString('close', 'core').then((value) => {
            if (!cancelled) {
                setCloseLabel(value);
            }
            return undefined;
        }).catch(() => {
            // Keep the English fallback label.
        });
        return () => {
            cancelled = true;
        };
    }, [newType]);

    useEffect(() => {
        previousFocusRef.current = document.activeElement instanceof HTMLElement
            ? document.activeElement
            : null;

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                if (!savingRef.current) {
                    onClose();
                }
            }
        };
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('keydown', handleKeyDown);
            previousFocusRef.current?.focus();
        };
    }, [onClose]);

    useEffect(() => {
        let cancelled = false;

        const load = async() => {
            setLoading(true);
            try {
                const fragment = newType === undefined || newPageId === undefined
                    ? await loadEditElementFragment(contextid, templateid, element?.id ?? 0)
                    : await loadAddElementFragment(contextid, templateid, newPageId, newType);
                if (cancelled || !contentRef.current) {
                    return;
                }
                await replaceNodeContents(contentRef.current, fragment.html, fragment.javascript);

                const posxInput = contentRef.current.querySelector<HTMLInputElement>('#id_posx');
                const posyInput = contentRef.current.querySelector<HTMLInputElement>('#id_posy');
                if (posxInput && currentPosx !== undefined) {
                    posxInput.value = String(currentPosx);
                }
                if (posyInput && currentPosy !== undefined) {
                    posyInput.value = String(currentPosy);
                }

                // Creation saves through the web service only. Save and continue would submit the form to the
                // page natively, bypassing it, so it is not offered here.
                if (newType !== undefined) {
                    contentRef.current.querySelector('#id_saveandcontinue')?.remove();
                }

                setLoading(false);
                // Move focus into the dialogue once content is ready. Hidden inputs, such as the form's
                // sesskey, are not focusable, so only controls that can take focus are considered.
                window.setTimeout(() => {
                    const focusable = [...contentRef.current?.querySelectorAll<HTMLElement>(
                        'button, [href], input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])',
                    ) ?? []].find(node => !node.hasAttribute('disabled') && node.closest('[hidden]') === null);
                    (focusable ?? dialogRef.current)?.focus();
                }, 0);
            } catch (error) {
                if (!cancelled) {
                    await notifyException(error);
                    onClose();
                }
            }
        };

        void load();
        return () => {
            cancelled = true;
        };
    }, [contextid, templateid, element?.id, newPageId, newType, currentPosx, currentPosy, onClose]);

    const handleBackdropClick = useCallback((event: ReactMouseEvent<HTMLDivElement>) => {
        if (event.target === event.currentTarget && !savingRef.current) {
            onClose();
        }
    }, [onClose]);

    const handleDialogKeyDown = useCallback((event: ReactKeyboardEvent<HTMLDivElement>) => {
        if (event.key !== 'Tab' || !dialogRef.current) {
            return;
        }
        const focusable = Array.from(dialogRef.current.querySelectorAll<HTMLElement>(
            'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
        )).filter((node) => !node.hasAttribute('disabled') && node.tabIndex !== -1);

        if (focusable.length === 0) {
            event.preventDefault();
            dialogRef.current.focus();
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement as HTMLElement | null;

        if (event.shiftKey && active === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    }, []);

    const handleContentClick = useCallback(async(event: ReactMouseEvent<HTMLDivElement>) => {
        const target = event.target as HTMLElement | null;
        if (!target) {
            return;
        }

        const cancelButton = target.closest('#id_cancel');
        if (cancelButton) {
            event.preventDefault();
            if (!savingRef.current) {
                onClose();
            }
            return;
        }

        const saveButton = target.closest('#id_savechanges');
        if (!saveButton) {
            return;
        }

        // Always handled here, even while a save is pending, so the form is never submitted natively. The ref
        // is current before React re-renders, so a repeated submit can never save twice.
        event.preventDefault();
        if (saving || savingRef.current) {
            return;
        }

        const form = contentRef.current?.querySelector<HTMLFormElement>('#editelementform');
        if (!form) {
            return;
        }

        savingRef.current = true;
        setSaving(true);
        try {
            const values = serializeForm(form);
            if (newType !== undefined && newPageId !== undefined) {
                // The element is persisted by the server, which returns what was stored so the editor starts from it.
                const added = await addElement(templateid, newPageId, newType, values);
                try {
                    await resetFormDirtyStates();
                } catch {
                    // The element exists now, so a failure to clear the form's dirty state must not report the
                    // creation as failed and invite a retry, which would create it again.
                }

                onAdded?.(added);

                return;
            }

            // An axis the form does not submit (the showposxy setting is off, or a single-axis form) is left
            // alone by the save, so the value returned for it is the persisted one and must not replace an
            // unsaved move.
            const xSubmitted = values.some(({name}) => name === 'posx');
            const ySubmitted = values.some(({name}) => name === 'posy');
            // Server returns the name and generic layout properties (width/pos/refpoint/alignment/html)
            // so React state stays in sync without a page reload.
            const saved = await saveElement(templateid, element?.id ?? 0, values);
            // Only tell Moodle the form is no longer dirty once the save has actually
            // succeeded; a failed save must leave the dirty state intact.
            await resetFormDirtyStates();
            onSaved?.({
                id: saved.id,
                name: saved.name,
                html: saved.html,
                width: saved.width,
                refpoint: saved.refpoint,
                ...xSubmitted && {posx: saved.posx},
                ...ySubmitted && {posy: saved.posy},
                alignment: saved.alignment,
            });
        } catch (error) {
            await notifyException(error);
            savingRef.current = false;
            setSaving(false);
        }
    }, [element?.id, newPageId, newType, onAdded, onSaved, saving, templateid]);

    return (
        <div
            className="modal show d-block"
            tabIndex={-1}
            role="presentation"
            style={{backgroundColor: 'rgba(0, 0, 0, 0.5)'}}
            onClick={handleBackdropClick}
        >
            <div className="modal-dialog modal-dialog-scrollable modal-lg" role="presentation">
                <div
                    ref={dialogRef}
                    className="modal-content"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby={titleId}
                    tabIndex={-1}
                    onKeyDown={handleDialogKeyDown}
                >
                    <div className="modal-header">
                        <h2 id={titleId} className="modal-title h5 mb-0">{title}</h2>
                        <button
                            type="button"
                            className="btn-close"
                            aria-label={closeLabel}
                            onClick={onClose}
                            disabled={saving}
                        />
                    </div>
                    <div className="modal-body">
                        {loading && (
                            <div className="text-center p-3" role="status">
                                <div className="spinner-border" aria-hidden="true" />
                            </div>
                        )}
                        <div
                            id={contentId}
                            ref={contentRef}
                            onClick={handleContentClick}
                            // Content is server-rendered element forms; keep the container always mounted
                            // so replaceNodeContents can target it as soon as the fragment returns.
                            hidden={loading}
                        />
                    </div>
                </div>
            </div>
        </div>
    );
}

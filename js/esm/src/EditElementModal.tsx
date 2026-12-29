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
    loadEditElementFragment,
    notifyException,
    replaceNodeContents,
    resetFormDirtyStates,
    saveElement,
    serializeForm,
} from './repository';
import type {CertificateElement} from './types';

export type EditElementModalProps = {
    /** Template id being edited. */
    templateid: number;
    /** Context id used for fragment loading. */
    contextid: number;
    /** Element currently being edited. */
    element: CertificateElement;
    /** Latest posx/posy in mm to seed into the form (after drag). */
    currentPosx: number;
    /** Latest posy in mm to seed into the form (after drag). */
    currentPosy: number;
    /** Called when the dialogue should close without applying changes. */
    onClose: () => void;
    /**
     * Called after a successful save with updated element fields. The editor stays open and reloads
     * from the saved state when continueEditing is true.
     */
    onSaved: (update: Partial<CertificateElement> & {id: number}, continueEditing: boolean) => void;
};

// Includes the widgets of rich text editors: an editable area, or the frame of an editor that uses one.
const FOCUSABLE_SELECTOR = 'button, [href], input, select, textarea, iframe, [contenteditable]:not([contenteditable="false"]), '
    + '[tabindex]:not([tabindex="-1"])';

/**
 * Whether an element is shown. Moodle keeps some dialogues in every page, such as the notification popover and the
 * blocks drawer, hidden with visibility, which still leaves them with a layout box.
 *
 * @param node Element to check.
 * @returns True if it is displayed and visible.
 */
function isShown(node: HTMLElement): boolean {
    return node.getClientRects().length > 0 && window.getComputedStyle(node).visibility !== 'hidden';
}

/**
 * Whether a control can take focus: not a hidden input such as the form's sesskey, and not disabled, inert or
 * hidden, for example while the form is loading or saving.
 *
 * @param node Control to check.
 * @returns True if it can be focused.
 */
function canTakeFocus(node: HTMLElement): boolean {
    if (node.matches(':disabled') || (node instanceof HTMLInputElement && node.type === 'hidden')) {
        return false;
    }
    if (node.closest('[inert]') || window.getComputedStyle(node).visibility === 'hidden') {
        return false;
    }
    for (let ancestor: HTMLElement | null = node; ancestor; ancestor = ancestor.parentElement) {
        if (ancestor.hidden || window.getComputedStyle(ancestor).display === 'none') {
            return false;
        }
    }
    return true;
}

/**
 * Modal dialogue that hosts the PHP editelement form fragment.
 *
 * @param props Component props.
 * @returns Modal markup.
 */
export default function EditElementModal({
    templateid,
    contextid,
    element,
    currentPosx,
    currentPosy,
    onClose,
    onSaved,
}: EditElementModalProps) {
    const titleId = useId();
    const contentId = useId();
    const dialogRef = useRef<HTMLDivElement | null>(null);
    const contentRef = useRef<HTMLDivElement | null>(null);
    const previousFocusRef = useRef<HTMLElement | null>(null);
    const [title, setTitle] = useState('Edit element');
    const [closeLabel, setCloseLabel] = useState('Close');
    const [retryLabel, setRetryLabel] = useState('Retry');
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    // Incremented to reload the form from the saved state after Save and continue.
    const [reloadCount, setReloadCount] = useState(0);
    // True when reloading the form after a save failed; the save itself stands, so the dialogue stays open to retry.
    const [reloadFailed, setReloadFailed] = useState(false);
    // Ref keeps close/cancel handlers (escape, backdrop, form cancel) in sync with the
    // latest saving state without re-subscribing document-level listeners on every change.
    const savingRef = useRef(false);

    // Incremented for every completed load, so focus moves into the content each time, even when React batches
    // the loading flag's change away.
    const [loadedCount, setLoadedCount] = useState(0);
    // Control to focus again once a failed save lets the form be used again.
    const restoreFocusRef = useRef<HTMLElement | null>(null);

    useEffect(() => {
        savingRef.current = saving;
    }, [saving]);

    useEffect(() => {
        // The dialogue itself, never a control in the form: whatever the form holds, such as help icons or an editor
        // that replaces its field once it starts, focus stays where Escape and Tab work, and Tab enters the form.
        if (loadedCount > 0) {
            dialogRef.current?.focus();
        }
    }, [loadedCount]);

    useEffect(() => {
        if (!saving && restoreFocusRef.current) {
            restoreFocusRef.current.focus();
            restoreFocusRef.current = null;
        }
    }, [saving]);

    useEffect(() => {
        let cancelled = false;
        getString('editelement', 'mod_customcert').then((value) => {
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
        getString('retry', 'core').then((value) => {
            if (!cancelled) {
                setRetryLabel(value);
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
        previousFocusRef.current = document.activeElement instanceof HTMLElement
            ? document.activeElement
            : null;

        // Escape belongs to the topmost dialogue. While another one opened from the form, such as the file
        // picker, is visible it is left to that dialogue, wherever focus is, including on the body. This is
        // recorded while capturing, before that dialogue's own Escape handler runs and possibly removes it, which
        // would otherwise let the one key press close this editor as well.
        let otherDialogueOpen = false;
        const recordDialogues = () => {
            otherDialogueOpen = [...document.querySelectorAll<HTMLElement>('[role="dialog"]')]
                .some(node => !dialogRef.current?.contains(node) && isShown(node));
        };
        // Acting happens while bubbling, so anything outside the editor that handles the key and stops it, such as
        // the date selector's calendar, keeps it to itself.
        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !otherDialogueOpen) {
                event.preventDefault();
                if (!savingRef.current) {
                    onClose();
                }
            }
            // When focus is lost to the body, for example because a dialogue opened from here was dismissed, Tab
            // must not reach the page behind this modal, so it is brought back into the dialogue. Focus elsewhere
            // outside it, such as in a calendar, is left alone.
            const active = document.activeElement;
            const focusLost = !active || active === document.body || active === document.documentElement;
            if (event.key === 'Tab' && !otherDialogueOpen && focusLost) {
                event.preventDefault();
                dialogRef.current?.focus();
            }
        };
        document.addEventListener('keydown', recordDialogues, true);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('keydown', recordDialogues, true);
            document.removeEventListener('keydown', handleKeyDown);
            previousFocusRef.current?.focus();
        };
    }, [onClose]);

    useEffect(() => {
        let cancelled = false;

        const load = async() => {
            setLoading(true);
            try {
                const fragment = await loadEditElementFragment(contextid, templateid, element.id);
                if (cancelled || !contentRef.current) {
                    return;
                }
                await replaceNodeContents(contentRef.current, fragment.html, fragment.javascript);
                if (cancelled || !contentRef.current) {
                    return;
                }

                const posxInput = contentRef.current.querySelector<HTMLInputElement>('#id_posx');
                const posyInput = contentRef.current.querySelector<HTMLInputElement>('#id_posy');
                if (posxInput) {
                    posxInput.value = String(currentPosx);
                }
                if (posyInput) {
                    posyInput.value = String(currentPosy);
                }

                setLoading(false);
                setLoadedCount(count => count + 1);
            } catch (error) {
                if (!cancelled) {
                    if (reloadCount > 0) {
                        // Save and continue already stored the element, so keep the dialogue open and let the
                        // form be reloaded again instead of discarding the editor. The stale form is removed.
                        // This is set before notifying, so a failing notification cannot leave only a spinner.
                        contentRef.current?.replaceChildren();
                        setReloadFailed(true);
                        setLoading(false);
                    }
                    try {
                        await notifyException(error);
                    } catch {
                        // The failure could not be displayed; the retry button or closing still follows.
                    }
                    if (reloadCount === 0 && !cancelled) {
                        onClose();
                    }
                }
            }
        };

        void load();
        return () => {
            cancelled = true;
        };
    }, [contextid, templateid, element.id, currentPosx, currentPosy, onClose, reloadCount]);

    const handleBackdropClick = useCallback((event: ReactMouseEvent<HTMLDivElement>) => {
        if (event.target === event.currentTarget && !savingRef.current) {
            onClose();
        }
    }, [onClose]);

    const handleDialogKeyDown = useCallback((event: ReactKeyboardEvent<HTMLDivElement>) => {
        if (event.key !== 'Tab' || !dialogRef.current) {
            return;
        }
        const focusable = Array.from(dialogRef.current.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR))
            .filter((node) => node.tabIndex !== -1 && canTakeFocus(node));

        if (focusable.length === 0) {
            event.preventDefault();
            dialogRef.current.focus();
            return;
        }

        const active = document.activeElement as HTMLElement | null;
        const position = focusable.indexOf(active as HTMLElement);
        // A widget in the dialogue that is not in the list, such as an editable area without a tabindex, is left to
        // the browser while a control follows it (or precedes it, for Shift+Tab). Wrapping from it would send focus
        // back to the start and never let Tab reach the rest of the form.
        const unlisted = position === -1 && active !== null && active !== dialogRef.current
            && dialogRef.current.contains(active) && canTakeFocus(active);
        if (unlisted && active) {
            const elements = Array.from(dialogRef.current.querySelectorAll('*'));
            const from = elements.indexOf(active);
            if (focusable.some(node => event.shiftKey ? elements.indexOf(node) < from : elements.indexOf(node) > from)) {
                return;
            }
        }
        // Any other active element that is not one of the controls, such as the dialogue itself or a control that
        // has just become disabled, counts as outside them, so the browser never moves focus out of the dialogue.
        if (event.shiftKey && position <= 0) {
            event.preventDefault();
            focusable[focusable.length - 1].focus();
        } else if (!event.shiftKey && (position === -1 || position === focusable.length - 1)) {
            event.preventDefault();
            focusable[0].focus();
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

        const saveButton = target.closest('#id_savechanges, #id_saveandcontinue');
        if (!saveButton) {
            return;
        }
        const continueEditing = saveButton.id === 'id_saveandcontinue';

        // Always handled here, even while a save is pending, so the form is never submitted natively. The ref
        // is current before React re-renders, so a repeated submit can never save twice.
        event.preventDefault();
        if (saving || savingRef.current || loading) {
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
            // The form is not usable from here on (see inert below), so text typed while the save is pending
            // cannot be lost when the form is reloaded. Focus moves to the dialogue first, as an inert control
            // would otherwise drop it onto the page behind.
            dialogRef.current?.focus();
            // An axis the form does not submit (the showposxy setting is off, or a single-axis form) is left
            // alone by the save, so the value returned for it is the persisted one and must not replace an
            // unsaved move.
            const xSubmitted = values.some(({name}) => name === 'posx');
            const ySubmitted = values.some(({name}) => name === 'posy');
            // Server returns generic layout properties (width/pos/refpoint/alignment/html)
            // so React state stays in sync without a page reload.
            const saved = await saveElement(templateid, element.id, values);
            // Only tell Moodle the form is no longer dirty once the save has actually
            // succeeded; a failed save must leave the dirty state intact.
            try {
                await resetFormDirtyStates();
            } catch {
                // The element is stored now, so a failure to clear the dirty state must not skip the update or
                // reload, which would leave the editor stale and invite resubmitting the same draft.
            }
            onSaved({
                id: saved.id,
                html: saved.html,
                width: saved.width,
                refpoint: saved.refpoint,
                ...xSubmitted && {posx: saved.posx},
                ...ySubmitted && {posy: saved.posy},
                alignment: saved.alignment,
            }, continueEditing);
            if (continueEditing) {
                // Reload the form so it reflects what was stored, such as uploaded files now offered for selection.
                // Loading starts in the same update that ends saving, so the old form is never shown usable
                // between the two: it stays inert, and hidden, until the reloaded form replaces it.
                savingRef.current = false;
                setLoading(true);
                setSaving(false);
                setReloadCount(count => count + 1);
            }
        } catch (error) {
            // Cleared before notifying, so a failing notification cannot leave the editor stuck in saving.
            savingRef.current = false;
            restoreFocusRef.current = saveButton as HTMLElement;
            setSaving(false);
            try {
                await notifyException(error);
            } catch {
                // The failure could not be displayed; the editor is usable again regardless.
            }
        }
    }, [element.id, loading, onSaved, saving, templateid]);

    return (
        <div
            // Core's modal markup does the same: Moodle's YUI dialogues, such as the file picker, stack themselves
            // above the highest z-index found on these elements, so without it they open behind this modal.
            className="modal show d-block moodle-has-zindex"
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
                        {reloadFailed && (
                            <button
                                type="button"
                                className="btn btn-secondary"
                                onClick={() => {
                                    // Same as after a save: loading starts in the update that removes this button,
                                    // and focus moves to the dialogue, as the button it was on is going away.
                                    dialogRef.current?.focus();
                                    setLoading(true);
                                    setReloadFailed(false);
                                    setReloadCount(count => count + 1);
                                }}
                            >
                                {retryLabel}
                            </button>
                        )}
                        <div
                            id={contentId}
                            ref={contentRef}
                            onClick={handleContentClick}
                            // Content is server-rendered element forms; keep the container always mounted
                            // so replaceNodeContents can target it as soon as the fragment returns.
                            hidden={loading}
                            // Once a save has taken its snapshot of the form, nothing more can be typed into it, and
                            // nothing can while a form is being loaded.
                            inert={saving || loading}
                        />
                    </div>
                </div>
            </div>
        </div>
    );
}

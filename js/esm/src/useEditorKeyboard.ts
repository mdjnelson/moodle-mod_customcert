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
 * Keyboard handling for the certificate rearranger.
 *
 * Owns the document-level shortcuts (undo, redo, arrow nudging and Escape), the checks for which part of the
 * page a key press belongs to, and the listeners that carry them. Movement limits stay in ./position and
 * the undo history in ./history; the editor supplies what to do with each result.
 *
 * @module     mod_customcert/useEditorKeyboard
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useRef} from 'react';
import {KEYBOARD_NUDGE_MM, KEYBOARD_NUDGE_MM_LARGE} from './constants';
import {constrainPosition} from './position';
import type {CertificateElement, CertificatePage} from './types';

/** Controls and content with their own keys, which the editor's shortcuts never take. */
const OWN_KEYS_SELECTOR = 'input, textarea, select, [contenteditable]:not([contenteditable="false"]), '
    + 'dialog, [role="dialog"], [aria-modal="true"], [role="menu"], .dropdown-menu';

/**
 * Whether a target is, or is inside, a field, menu, dialog or other control with its own keys.
 *
 * @param target Event target.
 * @returns True when the target keeps its own keys.
 */
export function hasOwnKeys(target: EventTarget | null): boolean {
    return target instanceof Element && target.closest(OWN_KEYS_SELECTOR) !== null;
}

/**
 * Whether a key press from a target belongs to the editor: from the page itself, or from within one of its
 * regions but not from a field, menu, dialog or other control with its own keys. Focus on the page itself
 * (clicking blank space leaves it there) is the editor's only while the editor was the last thing used, so
 * the rest of the page keeps its keys once the user has moved on.
 *
 * @param target Event target.
 * @param editorActive Whether the last press or focus was in the editor.
 * @param regions Selector for the parts of the editor the key may come from.
 * @returns True when the key belongs to the editor.
 */
function isEditorTarget(target: EventTarget | null, editorActive: boolean, regions: string): boolean {
    if (!(target instanceof Element) || target === document.body || target === document.documentElement) {
        return editorActive;
    }

    return target.closest(regions) !== null && !hasOwnKeys(target);
}

/**
 * Whether the editor's undo and redo shortcuts apply to a keyboard event: it comes from the page itself
 * or from the editor, but not from a field with its own undo, a dialog, or unrelated controls such as
 * the site navigation.
 *
 * @param target Event target.
 * @param editorActive Whether the last press or focus was in the editor, so the page itself is not another area.
 * @returns True when the shortcut may be used.
 */
function isEditorShortcutTarget(target: EventTarget | null, editorActive: boolean): boolean {
    return isEditorTarget(target, editorActive, '.rearrange-header, .rearrange-workspace');
}

/**
 * Whether a key press belongs to an input method composition. Some browsers report the key that ends a
 * composition with isComposing already false, and only keyCode 229 tells it apart.
 *
 * @param event Keyboard event.
 * @returns True when the key is part of a composition.
 */
function isComposingKey(event: KeyboardEvent): boolean {
    // eslint-disable-next-line unicorn/prefer-keyboard-event-key, @typescript-eslint/no-deprecated
    return event.isComposing || event.keyCode === 229;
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
    return isEditorTarget(target, editorActive, '.rearrange-canvas-wrap, .rearrange-elements-list');
}

/**
 * Whether a key press is free for the editor to act on: not part of a composition, not already handled,
 * and without a modifier that makes it a different shortcut.
 *
 * @param event Keyboard event.
 * @returns True when the key is unmodified, not composing and not already handled.
 */
export function isPlainKey(event: KeyboardEvent): boolean {
    return !event.defaultPrevented && !isComposingKey(event) && !event.ctrlKey && !event.metaKey && !event.altKey;
}

export type EditorKeyboardOptions = {
    /** Editor container, used to tell whether the last press or focus was in the editor. */
    editorReference: {current: HTMLElement | null};
    elements: CertificateElement[];
    page: CertificatePage;
    /** Rendered element sizes in pixels, by element id. */
    sizes: Record<number, {width: number; height: number}>;
    selectedId: number | null;
    /** False while a form or menu owns the keyboard, so the shortcuts, arrow keys and Escape are left alone. */
    shortcutsEnabled: boolean;
    /** Whether a drag is under way, which keyboard moves must not interrupt. */
    isDragging: () => boolean;
    /** Records a keyboard move of an element to an already constrained position. */
    onMove: (id: number, posx: number, posy: number, constrained: boolean) => void;
    onSelect: (id: number | null) => void;
    /** Undo the last move, returning false when there was nothing to undo. */
    onUndo: () => boolean;
    /** Redo the last undone move, returning false when there was nothing to redo. */
    onRedo: () => boolean;
};

/**
 * Registers the editor's document-level keyboard handling while the editor is mounted.
 *
 * - Ctrl or Cmd+Z undoes; Ctrl or Cmd+Shift+Z and Ctrl+Y redo. Fields and dialogs keep their own undo.
 * - Arrow keys move the selected element, or the element that has focus, by 1 mm, or 5 mm with Shift.
 * - Escape clears the selection. Focus staying on that element does not resume nudging until focus moves or
 * something is selected again.
 *
 * Composition, modified and already handled keys are ignored, and nothing moves during a drag.
 *
 * @param options Editor state and callbacks.
 */
export function useEditorKeyboard(options: EditorKeyboardOptions) {
    const {
        editorReference,
        elements,
        page,
        sizes,
        selectedId,
        shortcutsEnabled,
        isDragging,
        onMove,
        onSelect,
        onUndo,
        onRedo,
    } = options;

    // Whether the last press or focus was in the editor, so keys from a page left blank are not taken once the
    // user has moved on to the rest of the page.
    const editorActiveReference = useRef(true);

    // While the Edit element or Add element form, or the Add element menu, is open, shortcutsEnabled is false and
    // undo and redo are left to the browser or the menu instead of undoing a move behind them.
    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent) => {
            if (event.defaultPrevented || isComposingKey(event) || event.altKey || !(event.ctrlKey || event.metaKey)
                || !shortcutsEnabled || !isEditorShortcutTarget(event.target, editorActiveReference.current)) {
                return;
            }

            const key = event.key.toLowerCase();
            let handled = false;
            if (key === 'z') {
                handled = event.shiftKey ? onRedo() : onUndo();
            } else if (key === 'y' && event.ctrlKey && !event.metaKey && !event.shiftKey) {
                handled = onRedo();
            }

            if (handled) {
                event.preventDefault();
            }
        };

        document.addEventListener('keydown', handleShortcut);

        return () => {
            document.removeEventListener('keydown', handleShortcut);
        };
    }, [onRedo, onUndo, shortcutsEnabled]);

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
        document.addEventListener('focusin', track, {capture: true});

        return () => {
            document.removeEventListener('pointerdown', track, {capture: true});
            document.removeEventListener('focusin', track, {capture: true});
        };
    }, [editorReference]);

    // Arrow keys move the selected element, or the element that has focus, and Escape clears the selection,
    // wherever focus is in the editor: a click or a pick from the Elements list does not always move focus to
    // the element. Nothing happens during a drag, or while a form or the Add element menu is open.
    useEffect(() => {
        const handleNudge = (event: KeyboardEvent) => {
            const direction = NUDGE_DIRECTIONS.get(event.key);
            if ((!direction && event.key !== 'Escape') || !isPlainKey(event) || !shortcutsEnabled || isDragging()
                || !isNudgeTarget(event.target, editorActiveReference.current)) {
                return;
            }

            if (!direction) {
                onSelect(null);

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
            onSelect(element.id);
            onMove(element.id, target.posx, target.posy, target.constrained);
        };

        document.addEventListener('keydown', handleNudge);

        return () => {
            document.removeEventListener('keydown', handleNudge);
        };
    }, [elements, isDragging, onMove, onSelect, page, selectedId, shortcutsEnabled, sizes]);
}

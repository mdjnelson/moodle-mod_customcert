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
 * Tests for the keyboard handling of the certificate rearranger.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fireEvent, renderHook} from '@testing-library/react';
import type {CertificateElement} from '../src/types';
import {useEditorKeyboard, type EditorKeyboardOptions} from '../src/useEditorKeyboard';

const page = {width: 210, height: 297, leftmargin: 10, rightmargin: 10};

/**
 * An element at a position.
 *
 * @param id Element id.
 * @param posx X position.
 * @param posy Y position.
 * @returns The element.
 */
function element(id: number, posx: number, posy: number): CertificateElement {
    return {id, name: `Element ${id}`, posx, posy, width: null, refpoint: 0, alignment: 'L', html: ''};
}

/** The parts of the page the editor listens in, as the rearranger renders them. */
type Page = {
    editor: HTMLElement;
    canvas: HTMLElement;
    node11: HTMLElement;
    node12: HTMLElement;
    listButton: HTMLElement;
    undoButton: HTMLElement;
    coordinate: HTMLInputElement;
    dialogueButton: HTMLElement;
    outside: HTMLElement;
};

/**
 * Builds the editor's markup, a dialogue and an unrelated control in the document.
 *
 * @returns The nodes to press keys in.
 */
function buildPage(): Page {
    document.body.innerHTML = `
        <nav><button id="outside">Site menu</button></nav>
        <div class="rearrange-editor">
            <div class="rearrange-header"><button id="undo">Undo</button></div>
            <div class="rearrange-workspace">
                <div class="rearrange-canvas-wrap">
                    <div id="element-11" class="element" tabindex="0"></div>
                    <div id="element-12" class="element" tabindex="0"></div>
                </div>
                <div class="rearrange-panel">
                    <ul class="rearrange-elements-list"><li><button id="list-11">Element 11</button></li></ul>
                    <input id="coordinate" type="text">
                </div>
            </div>
        </div>
        <div role="dialog"><button id="dialogue-button">Close</button></div>
    `;
    const get = (id: string) => document.getElementById(id) as HTMLElement;

    return {
        editor: document.querySelector<HTMLElement>('.rearrange-editor') as HTMLElement,
        canvas: document.querySelector<HTMLElement>('.rearrange-canvas-wrap') as HTMLElement,
        node11: get('element-11'),
        node12: get('element-12'),
        listButton: get('list-11'),
        undoButton: get('undo'),
        coordinate: get('coordinate') as HTMLInputElement,
        dialogueButton: get('dialogue-button'),
        outside: get('outside'),
    };
}

/**
 * Renders the hook against the page, with callbacks that record what the editor was asked to do.
 *
 * @param overrides Options to change from a selected, idle editor.
 * @returns The page, the callbacks, and a way to change the options.
 */
function setup(overrides: Partial<EditorKeyboardOptions> = {}) {
    const nodes = buildPage();
    const callbacks = {
        onMove: jest.fn(),
        onSelect: jest.fn(),
        onUndo: jest.fn(() => true),
        onRedo: jest.fn(() => true),
    };
    const options: EditorKeyboardOptions = {
        editorReference: {current: nodes.editor},
        elements: [element(11, 20, 30), element(12, 0, 0)],
        page,
        sizes: {},
        selectedId: 11,
        shortcutsEnabled: true,
        isDragging: () => false,
        ...callbacks,
        ...overrides,
    };
    const hook = renderHook((props: EditorKeyboardOptions) => {
        useEditorKeyboard(props);
    }, {initialProps: options});

    // The callbacks the hook was actually given, which an override replaces.
    return {
        ...nodes,
        onMove: options.onMove as jest.Mock,
        onSelect: options.onSelect as jest.Mock,
        onUndo: options.onUndo as jest.Mock,
        onRedo: options.onRedo as jest.Mock,
        options,
        hook,
        /**
         * Re-renders with changed options, as the editor does when its state changes.
         *
         * @param changes Options to change.
         */
        update(changes: Partial<EditorKeyboardOptions>) {
            Object.assign(options, changes);
            hook.rerender({...options});
        },
    };
}

describe('useEditorKeyboard', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    describe('arrow keys', () => {
        it('moves the selected element by 1 mm, or 5 mm with Shift, and keeps it selected', () => {
            const {node11, onMove, onSelect} = setup();

            expect(fireEvent.keyDown(node11, {key: 'ArrowRight'})).toBe(false);
            expect(onMove).toHaveBeenLastCalledWith(11, 21, 30, false);
            fireEvent.keyDown(node11, {key: 'ArrowLeft'});
            expect(onMove).toHaveBeenLastCalledWith(11, 19, 30, false);
            fireEvent.keyDown(node11, {key: 'ArrowDown', shiftKey: true});
            expect(onMove).toHaveBeenLastCalledWith(11, 20, 35, false);
            fireEvent.keyDown(node11, {key: 'ArrowUp', shiftKey: true});
            expect(onMove).toHaveBeenLastCalledWith(11, 20, 25, false);
            expect(onSelect).toHaveBeenLastCalledWith(11);
        });

        it('stops at the page bounds and reports that the move was constrained', () => {
            const {node12, onMove} = setup();

            fireEvent.keyDown(node12, {key: 'ArrowLeft'});
            expect(onMove).toHaveBeenLastCalledWith(12, 0, 0, true);
            fireEvent.keyDown(node12, {key: 'ArrowUp', shiftKey: true});
            expect(onMove).toHaveBeenLastCalledWith(12, 0, 0, true);
        });

        it('moves the element that has focus in preference to the selected one, and selects it', () => {
            const {node12, onMove, onSelect} = setup();

            fireEvent.keyDown(node12, {key: 'ArrowRight'});

            expect(onMove).toHaveBeenCalledWith(12, 1, 0, false);
            expect(onSelect).toHaveBeenCalledWith(12);
        });

        it('moves the selected element when focus is on the Elements list or, once the editor was used, the page', () => {
            const {listButton, onMove} = setup();

            fireEvent.keyDown(listButton, {key: 'ArrowRight'});
            expect(onMove).toHaveBeenLastCalledWith(11, 21, 30, false);

            fireEvent.pointerDown(listButton);
            fireEvent.keyDown(document.body, {key: 'ArrowDown'});
            expect(onMove).toHaveBeenLastCalledWith(11, 20, 31, false);
        });

        it('does nothing when no element is selected and none has focus', () => {
            const {listButton, onMove, onSelect} = setup({selectedId: null});

            expect(fireEvent.keyDown(listButton, {key: 'ArrowRight'})).toBe(true);

            expect(onMove).not.toHaveBeenCalled();
            expect(onSelect).not.toHaveBeenCalled();
        });
    });

    describe('Escape', () => {
        it('clears the selection', () => {
            const {listButton, node11, onSelect} = setup();

            fireEvent.keyDown(listButton, {key: 'Escape'});
            expect(onSelect).toHaveBeenLastCalledWith(null);

            fireEvent.keyDown(node11, {key: 'Escape'});
            expect(onSelect).toHaveBeenCalledTimes(2);
        });

        it('does not let an arrow key resume nudging while focus stays on the element', () => {
            const {node11, onMove, update} = setup();
            node11.focus();

            fireEvent.keyDown(node11, {key: 'Escape'});
            update({selectedId: null});

            expect(fireEvent.keyDown(node11, {key: 'ArrowRight'})).toBe(true);
            expect(fireEvent.keyDown(node11, {key: 'ArrowDown', shiftKey: true})).toBe(true);
            expect(onMove).not.toHaveBeenCalled();
        });

        it('lets an arrow key move the element again once focus has moved away and back', () => {
            const {node11, listButton, onMove, update} = setup();
            node11.focus();
            fireEvent.keyDown(node11, {key: 'Escape'});
            update({selectedId: null});

            listButton.focus();
            node11.focus();
            fireEvent.keyDown(node11, {key: 'ArrowRight'});

            expect(onMove).toHaveBeenCalledWith(11, 21, 30, false);
        });

        it('lets an arrow key move the element again once it is selected again', () => {
            const {node11, onMove, update} = setup();
            node11.focus();
            fireEvent.keyDown(node11, {key: 'Escape'});
            update({selectedId: null});
            update({selectedId: 11});

            fireEvent.keyDown(node11, {key: 'ArrowRight'});

            expect(onMove).toHaveBeenCalledWith(11, 21, 30, false);
        });
    });

    describe('focus and targets', () => {
        it.each([
            ['a coordinate field', (nodes: Page) => nodes.coordinate],
            ['a control in the toolbar', (nodes: Page) => nodes.undoButton],
            ['a control in a dialogue', (nodes: Page) => nodes.dialogueButton],
            ['a control outside the editor', (nodes: Page) => nodes.outside],
        ])('leaves the arrow keys and Escape to %s', (name, target) => {
            const nodes = setup();
            const node = target(nodes);
            node.focus();

            expect(fireEvent.keyDown(node, {key: 'ArrowRight'})).toBe(true);
            expect(fireEvent.keyDown(node, {key: 'Escape'})).toBe(true);

            expect(nodes.onMove).not.toHaveBeenCalled();
            expect(nodes.onSelect).not.toHaveBeenCalled();
        });

        it('leaves the page to itself once focus or a press has moved outside the editor, until it returns', () => {
            const {outside, listButton, onMove} = setup();

            outside.focus();
            fireEvent.keyDown(document.body, {key: 'ArrowRight'});
            expect(onMove).not.toHaveBeenCalled();

            fireEvent.pointerDown(listButton);
            fireEvent.keyDown(document.body, {key: 'ArrowRight'});
            expect(onMove).toHaveBeenCalledTimes(1);

            fireEvent.pointerDown(outside);
            fireEvent.keyDown(document.body, {key: 'ArrowRight'});
            expect(onMove).toHaveBeenCalledTimes(1);
        });

        it.each([
            ['the body', () => document.body],
            ['the document element', () => document.documentElement],
            ['the document itself', () => document],
        ])('gives undo, redo, arrow keys and Escape on %s to the editor only while it was last used', (_name, target) => {
            const {outside, listButton, onMove, onSelect, onUndo, onRedo} = setup();
            const press = (init: KeyboardEventInit) => fireEvent.keyDown(target(), init);
            const counts = () => [
                onUndo.mock.calls.length,
                onRedo.mock.calls.length,
                onMove.mock.calls.length,
                onSelect.mock.calls.filter(([id]) => id === null).length,
            ];
            const presses = () => [
                press({key: 'z', ctrlKey: true}),
                press({key: 'y', ctrlKey: true}),
                press({key: 'ArrowRight'}),
                press({key: 'Escape'}),
            ];

            expect(presses()).toEqual([false, false, false, true]);
            expect(counts()).toEqual([1, 1, 1, 1]);

            fireEvent.pointerDown(outside);
            expect(presses()).toEqual([true, true, true, true]);
            expect(counts()).toEqual([1, 1, 1, 1]);

            fireEvent.pointerDown(listButton);
            expect(presses()).toEqual([false, false, false, true]);
            expect(counts()).toEqual([2, 2, 2, 2]);
        });

        it('leaves fields, editable content, menus and dialogues inside the editor their own keys', () => {
            const {canvas, onMove, onSelect, onUndo, onRedo} = setup();
            canvas.insertAdjacentHTML('beforeend', '<div id="own-1" contenteditable="true"></div><input id="own-2">'
                + '<div role="menu"><button id="own-3"></button></div><div role="dialog"><button id="own-4"></button></div>'
                + '<dialog><button id="own-5"></button></dialog><div class="dropdown-menu"><button id="own-6"></button></div>');

            for (const id of ['own-1', 'own-2', 'own-3', 'own-4', 'own-5', 'own-6']) {
                const node = document.getElementById(id) as HTMLElement;
                expect(fireEvent.keyDown(node, {key: 'ArrowRight'})).toBe(true);
                expect(fireEvent.keyDown(node, {key: 'Escape'})).toBe(true);
                expect(fireEvent.keyDown(node, {key: 'z', ctrlKey: true})).toBe(true);
                expect(fireEvent.keyDown(node, {key: 'y', ctrlKey: true})).toBe(true);
            }

            expect(onMove).not.toHaveBeenCalled();
            expect(onSelect).not.toHaveBeenCalled();
            expect(onUndo).not.toHaveBeenCalled();
            expect(onRedo).not.toHaveBeenCalled();
        });

        it('notices focus leaving the editor even when the control it moved to stops the event', () => {
            const {node11, outside, onMove, onUndo} = setup();
            node11.focus();
            outside.addEventListener('focusin', event => {
                event.stopPropagation();
            });

            outside.focus();
            outside.blur();

            expect(fireEvent.keyDown(document.body, {key: 'z', ctrlKey: true})).toBe(true);
            expect(fireEvent.keyDown(document.body, {key: 'ArrowRight'})).toBe(true);
            expect(onUndo).not.toHaveBeenCalled();
            expect(onMove).not.toHaveBeenCalled();
        });

        it('ignores modified keys, composition, and keys that were already handled', () => {
            const {node11, onMove, onSelect} = setup();
            const claim = (event: KeyboardEvent) => {
                if (event.key === 'ArrowDown' || event.key === 'Escape') {
                    event.preventDefault();
                }
            };
            document.addEventListener('keydown', claim, {capture: true});

            try {
                fireEvent.keyDown(node11, {key: 'ArrowRight', ctrlKey: true});
                fireEvent.keyDown(node11, {key: 'ArrowRight', metaKey: true});
                fireEvent.keyDown(node11, {key: 'ArrowRight', altKey: true});
                fireEvent.keyDown(node11, {key: 'ArrowRight', isComposing: true});
                fireEvent.keyDown(node11, {key: 'Escape', isComposing: true});
                fireEvent.keyDown(node11, {key: 'ArrowRight', keyCode: 229});
                fireEvent.keyDown(node11, {key: 'Escape', keyCode: 229});
                fireEvent.keyDown(node11, {key: 'ArrowDown'});
                fireEvent.keyDown(node11, {key: 'Escape'});
                fireEvent.keyDown(node11, {key: 'a'});
            } finally {
                document.removeEventListener('keydown', claim, {capture: true});
            }

            expect(onMove).not.toHaveBeenCalled();
            expect(onSelect).not.toHaveBeenCalled();
        });

        it('leaves the keys alone while a form or menu owns the keyboard', () => {
            const {node11, onMove, onSelect, onUndo, onRedo} = setup({shortcutsEnabled: false});

            expect(fireEvent.keyDown(node11, {key: 'ArrowRight'})).toBe(true);
            fireEvent.keyDown(node11, {key: 'Escape'});
            for (const target of [node11, document.body]) {
                expect(fireEvent.keyDown(target, {key: 'z', ctrlKey: true})).toBe(true);
                expect(fireEvent.keyDown(target, {key: 'y', ctrlKey: true})).toBe(true);
            }

            expect(onMove).not.toHaveBeenCalled();
            expect(onSelect).not.toHaveBeenCalled();
            expect(onUndo).not.toHaveBeenCalled();
            expect(onRedo).not.toHaveBeenCalled();
        });

        it('does nothing while a drag is under way, and works again when it ends', () => {
            let dragging = true;
            const {node11, onMove, onSelect, update} = setup({isDragging: () => dragging});

            expect(fireEvent.keyDown(node11, {key: 'ArrowRight'})).toBe(true);
            fireEvent.keyDown(node11, {key: 'Escape'});
            expect(onMove).not.toHaveBeenCalled();
            expect(onSelect).not.toHaveBeenCalled();

            dragging = false;
            update({});
            fireEvent.keyDown(node11, {key: 'ArrowRight'});
            expect(onMove).toHaveBeenCalledTimes(1);
        });
    });

    describe('undo and redo', () => {
        it('undoes with Ctrl or Cmd+Z and redoes with Ctrl or Cmd+Shift+Z and Ctrl+Y, preventing the browser default', () => {
            const {node11, onUndo, onRedo} = setup();

            expect(fireEvent.keyDown(node11, {key: 'z', ctrlKey: true})).toBe(false);
            expect(fireEvent.keyDown(node11, {key: 'z', metaKey: true})).toBe(false);
            expect(onUndo).toHaveBeenCalledTimes(2);

            expect(fireEvent.keyDown(node11, {key: 'Z', ctrlKey: true, shiftKey: true})).toBe(false);
            expect(fireEvent.keyDown(node11, {key: 'z', metaKey: true, shiftKey: true})).toBe(false);
            expect(fireEvent.keyDown(document.body, {key: 'y', ctrlKey: true})).toBe(false);
            expect(onRedo).toHaveBeenCalledTimes(3);
        });

        it('leaves the browser default when there is nothing to undo or redo', () => {
            const {node11, onUndo, onRedo} = setup({onUndo: jest.fn(() => false), onRedo: jest.fn(() => false)});

            expect(fireEvent.keyDown(node11, {key: 'z', ctrlKey: true})).toBe(true);
            expect(fireEvent.keyDown(node11, {key: 'y', ctrlKey: true})).toBe(true);
            expect(onUndo).toHaveBeenCalledTimes(1);
            expect(onRedo).toHaveBeenCalledTimes(1);
        });

        it('leaves native undo to text fields, selects, editable content and dialogues', () => {
            const {coordinate, dialogueButton, editor, onUndo, onRedo} = setup();
            const editable = document.createElement('div');
            editable.setAttribute('contenteditable', 'true');
            editor.querySelector('.rearrange-workspace')?.appendChild(editable);
            const select = document.createElement('select');
            editor.querySelector('.rearrange-header')?.appendChild(select);

            for (const target of [coordinate, dialogueButton, editable, select]) {
                expect(fireEvent.keyDown(target, {key: 'z', ctrlKey: true})).toBe(true);
                expect(fireEvent.keyDown(target, {key: 'z', metaKey: true, shiftKey: true})).toBe(true);
                expect(fireEvent.keyDown(target, {key: 'y', ctrlKey: true})).toBe(true);
            }

            expect(onUndo).not.toHaveBeenCalled();
            expect(onRedo).not.toHaveBeenCalled();
        });

        it('leaves the shortcuts to controls outside the editor, but takes them from the page itself', () => {
            const {outside, undoButton, onUndo} = setup();

            expect(fireEvent.keyDown(outside, {key: 'z', ctrlKey: true})).toBe(true);
            expect(onUndo).not.toHaveBeenCalled();

            expect(fireEvent.keyDown(undoButton, {key: 'z', ctrlKey: true})).toBe(false);
            expect(fireEvent.keyDown(document.body, {key: 'z', ctrlKey: true})).toBe(false);
            expect(onUndo).toHaveBeenCalledTimes(2);
        });

        it('ignores composition, Alt combinations and keys that were already handled', () => {
            const {node11, onUndo} = setup();

            fireEvent.keyDown(node11, {key: 'z', ctrlKey: true, isComposing: true});
            fireEvent.keyDown(node11, {key: 'z', ctrlKey: true, keyCode: 229});
            fireEvent.keyDown(node11, {key: 'z', ctrlKey: true, altKey: true});
            fireEvent.keyDown(node11, {key: 'z'});
            fireEvent.keyDown(node11, {key: 'y', ctrlKey: true, metaKey: true});
            const claim = (event: KeyboardEvent) => {
                event.preventDefault();
            };
            document.addEventListener('keydown', claim, {capture: true});
            try {
                fireEvent.keyDown(node11, {key: 'z', ctrlKey: true});
            } finally {
                document.removeEventListener('keydown', claim, {capture: true});
            }

            expect(onUndo).not.toHaveBeenCalled();
        });
    });

    describe('listeners', () => {
        /**
         * The listeners the hook has on the document at the moment, by event type: additions less removals. Effects
         * whose inputs change are removed and added again, so this shows that listeners do not accumulate, not that
         * none is re-registered.
         *
         * @param additions Recorded addEventListener calls.
         * @param removals Recorded removeEventListener calls.
         * @returns Count of live listeners per event type.
         */
        function live(additions: jest.SpyInstance, removals: jest.SpyInstance): Record<string, number> {
            const counts: Record<string, number> = {};
            for (const [type] of additions.mock.calls as [string][]) {
                counts[type] = (counts[type] ?? 0) + 1;
            }
            for (const [type] of removals.mock.calls as [string][]) {
                counts[type] = (counts[type] ?? 0) - 1;
            }

            return counts;
        }

        it('does not accumulate listeners as the editor re-renders, keeping one active set, and leaves none once unmounted', () => {
            const additions = jest.spyOn(document, 'addEventListener');
            const removals = jest.spyOn(document, 'removeEventListener');
            try {
                const {hook, update, node11, onMove, onUndo} = setup();
                expect(live(additions, removals)).toEqual({keydown: 2, pointerdown: 1, focusin: 1});

                for (let index = 0; index < 5; index++) {
                    update({elements: [element(11, 20 + index, 30), element(12, 0, 0)]});
                }
                expect(live(additions, removals)).toEqual({keydown: 2, pointerdown: 1, focusin: 1});

                fireEvent.keyDown(node11, {key: 'ArrowRight'});
                fireEvent.keyDown(node11, {key: 'z', ctrlKey: true});
                expect(onMove).toHaveBeenCalledTimes(1);
                expect(onUndo).toHaveBeenCalledTimes(1);

                hook.unmount();
                expect(live(additions, removals)).toEqual({keydown: 0, pointerdown: 0, focusin: 0});

                fireEvent.keyDown(node11, {key: 'ArrowRight'});
                fireEvent.keyDown(node11, {key: 'z', ctrlKey: true});
                expect(onMove).toHaveBeenCalledTimes(1);
                expect(onUndo).toHaveBeenCalledTimes(1);
            } finally {
                additions.mockRestore();
                removals.mockRestore();
            }
        });

        it('leaves one set of listeners, each acting once, when the editor is unmounted and mounted again', () => {
            const additions = jest.spyOn(document, 'addEventListener');
            const removals = jest.spyOn(document, 'removeEventListener');
            try {
                const {hook, options, node11, onMove, onUndo} = setup();
                hook.unmount();
                expect(live(additions, removals)).toEqual({keydown: 0, pointerdown: 0, focusin: 0});

                const again = renderHook((props: EditorKeyboardOptions) => {
                    useEditorKeyboard(props);
                }, {initialProps: options});
                expect(live(additions, removals)).toEqual({keydown: 2, pointerdown: 1, focusin: 1});

                fireEvent.keyDown(node11, {key: 'ArrowRight'});
                fireEvent.keyDown(node11, {key: 'z', ctrlKey: true});
                expect(onMove).toHaveBeenCalledTimes(1);
                expect(onUndo).toHaveBeenCalledTimes(1);

                again.unmount();
                expect(live(additions, removals)).toEqual({keydown: 0, pointerdown: 0, focusin: 0});
            } finally {
                additions.mockRestore();
                removals.mockRestore();
            }
        });

        it('removes each listener with the options it was added with', () => {
            const additions = jest.spyOn(document, 'addEventListener');
            const removals = jest.spyOn(document, 'removeEventListener');
            try {
                const {hook} = setup();
                hook.unmount();

                const capturing = (calls: unknown[][], type: string) => calls.filter(([name]) => name === type);
                for (const type of ['pointerdown', 'focusin']) {
                    expect(capturing(additions.mock.calls, type)[0]?.[2]).toEqual({capture: true});
                    expect(capturing(removals.mock.calls, type)[0]?.[2]).toEqual({capture: true});
                }
            } finally {
                additions.mockRestore();
                removals.mockRestore();
            }
        });
    });
});

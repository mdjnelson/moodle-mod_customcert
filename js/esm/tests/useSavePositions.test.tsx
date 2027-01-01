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
 * Tests for the save lifecycle of the certificate rearranger.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, renderHook} from '@testing-library/react';
import * as repository from '../src/repository';
import type {CertificateElement} from '../src/types';
import {useSavePositions} from '../src/useSavePositions';

const editurl = '/mod/customcert/edit.php?tid=7';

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

/**
 * Renders the hook against a small fake editor whose elements, move sequence and pending input can be changed
 * while a request is in flight.
 *
 * @returns The hook result and the editor state.
 */
function setup() {
    const editor = {
        elements: [element(11, 20, 30), element(12, 40, 60)],
        sequence: 0,
        pendingInput: false,
        onPersisted: jest.fn(),
        onLeave: jest.fn(),
    };
    const {result} = renderHook(() => useSavePositions({
        templateid: 7,
        editurl,
        getElements: () => editor.elements,
        getMoveSequence: () => editor.sequence,
        hasPendingInput: () => editor.pendingInput,
        onPersisted: editor.onPersisted,
        onLeave: editor.onLeave,
    }));

    return {result, editor};
}

/**
 * Moves an element the way the editor does, recording the move.
 *
 * @param editor Fake editor.
 * @param editor.elements Current elements.
 * @param editor.sequence Move sequence.
 * @param id Element id.
 * @param posx New X position.
 */
function move(editor: {elements: CertificateElement[]; sequence: number}, id: number, posx: number) {
    editor.sequence += 1;
    editor.elements = editor.elements.map(item => (item.id === id ? {...item, posx} : item));
}

/**
 * A save request that is settled by the test.
 *
 * @returns The spy and the functions that settle each request.
 */
function delayedSave() {
    const settle: Array<{resolve: () => void; reject: (error: Error) => void}> = [];
    const spy = jest.spyOn(repository, 'savePositions').mockImplementation(
        () => new Promise<void>((resolve, reject) => {
            settle.push({resolve, reject});
        }),
    );

    return {spy, settle};
}

describe('useSavePositions', () => {
    beforeEach(() => {
        jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
    });

    it('does not submit when a pending coordinate is rejected', async() => {
        const {spy} = delayedSave();
        const {result} = setup();

        await act(async() => {
            await result.current.save(false, () => false);
        });

        expect(spy).not.toHaveBeenCalled();
        expect(result.current.saving).toBe(false);
        expect(result.current.saveResult).toBeNull();
    });

    it('sends the snapshot taken after a pending coordinate is applied', async() => {
        const {spy, settle} = delayedSave();
        const {result, editor} = setup();

        act(() => {
            void result.current.save(false, () => {
                move(editor, 11, 25);

                return true;
            });
        });

        expect(spy).toHaveBeenCalledWith(7, [
            {id: 11, posx: 25, posy: 30},
            {id: 12, posx: 40, posy: 60},
        ]);
        await act(async() => {
            settle[0].resolve();
        });
        expect(editor.onPersisted).toHaveBeenCalledWith(expect.anything(), 1);
    });

    it('does not start a second save while one is in flight', async() => {
        const {spy, settle} = delayedSave();
        const {result} = setup();

        act(() => {
            void result.current.save(false, () => true);
            void result.current.save(false, () => true);
        });
        expect(spy).toHaveBeenCalledTimes(1);
        expect(result.current.saving).toBe(true);
        expect(result.current.isSaving()).toBe(true);

        await act(async() => {
            settle[0].resolve();
        });
        expect(result.current.saving).toBe(false);
        expect(result.current.saveResult).toBe('saved');

        act(() => {
            void result.current.save(false, () => true);
        });
        expect(spy).toHaveBeenCalledTimes(2);
    });

    it('confirms only the submitted snapshot when an element moves again during the save', async() => {
        const {settle} = delayedSave();
        const {result, editor} = setup();
        move(editor, 11, 21);

        act(() => {
            void result.current.save(false, () => true);
        });
        move(editor, 11, 22);
        await act(async() => {
            settle[0].resolve();
        });

        // The save covers the first move only, and the second one is left for the editor to keep unsaved.
        expect(editor.onPersisted).toHaveBeenCalledWith([
            {id: 11, posx: 21, posy: 30},
            {id: 12, posx: 40, posy: 60},
        ], 1);
        expect(editor.elements[0].posx).toBe(22);
        expect(result.current.saveResult).toBe('saved');
    });

    it('stays open after Save and close when an element moved during the save', async() => {
        const {settle} = delayedSave();
        const {result, editor} = setup();

        act(() => {
            void result.current.save(true, () => true);
        });
        move(editor, 12, 41);
        await act(async() => {
            settle[0].resolve();
        });

        // expectRedirect is not set, so navigating would fail the test.
        expect(editor.onLeave).not.toHaveBeenCalled();
        expect(result.current.saving).toBe(false);
    });

    it('stays open after Save and close while a typed coordinate or a drag is pending', async() => {
        const {settle} = delayedSave();
        const {result, editor} = setup();

        act(() => {
            void result.current.save(true, () => true);
        });
        editor.pendingInput = true;
        await act(async() => {
            settle[0].resolve();
        });

        expect(editor.onLeave).not.toHaveBeenCalled();
        expect(result.current.saving).toBe(false);
    });

    it('closes after Save and close when nothing else needs attention', async() => {
        expectRedirect({url: editurl});
        const {settle} = delayedSave();
        const {result, editor} = setup();

        act(() => {
            void result.current.save(true, () => true);
        });
        await act(async() => {
            settle[0].resolve();
        });

        expect(editor.onLeave).toHaveBeenCalledTimes(1);
    });

    it('leaves the changes available after a failure, and a retry then closes cleanly', async() => {
        expectRedirect({url: editurl});
        const {spy, settle} = delayedSave();
        const notify = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
        const {result, editor} = setup();
        move(editor, 11, 21);

        act(() => {
            void result.current.save(true, () => true);
        });
        await act(async() => {
            settle[0].reject(new Error('Network error'));
        });

        expect(notify).toHaveBeenCalledWith(expect.objectContaining({message: 'Network error'}));
        expect(editor.onPersisted).not.toHaveBeenCalled();
        expect(editor.onLeave).not.toHaveBeenCalled();
        expect(result.current.saving).toBe(false);
        expect(result.current.saveResult).toBe('failed');

        act(() => {
            void result.current.save(true, () => true);
        });
        expect(spy).toHaveBeenCalledTimes(2);
        expect(spy).toHaveBeenLastCalledWith(7, [
            {id: 11, posx: 21, posy: 30},
            {id: 12, posx: 40, posy: 60},
        ]);
        await act(async() => {
            settle[1].resolve();
        });

        expect(editor.onPersisted).toHaveBeenCalledWith(expect.anything(), 1);
        expect(editor.onLeave).toHaveBeenCalledTimes(1);
        expect(result.current.saveResult).toBe('saved');
    });

    it('clears a failure on request', async() => {
        const {settle} = delayedSave();
        const {result} = setup();

        act(() => {
            void result.current.save(false, () => true);
        });
        await act(async() => {
            settle[0].reject(new Error('Network error'));
        });
        act(() => {
            result.current.clearFailure();
        });

        expect(result.current.saveResult).toBeNull();
    });
});

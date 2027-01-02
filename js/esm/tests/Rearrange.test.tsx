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
 * Tests for the React certificate rearranger.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {readFileSync} from 'node:fs';
import {join} from 'node:path';
import {act, fireEvent, render, screen, waitFor, within} from '@testing-library/react';
import * as Ajax from '@moodle/lms/core/ajax';
import * as stringUtils from '@moodle/lms/core/stringUtils';
import Rearrange from '../src/Rearrange';
import type {RearrangeProps, SaveElementResult} from '../src/types';
import * as repository from '../src/repository';

const baseProps: RearrangeProps = {
    templateid: 7,
    contextid: 42,
    pageid: 3,
    page: {
        width: 210,
        height: 297,
        leftmargin: 10,
        rightmargin: 10,
    },
    elements: [
        {
            id: 11,
            name: 'Title text',
            posx: 20,
            posy: 30,
            width: null,
            refpoint: 0,
            alignment: 'L',
            html: '<span class="preview">Certificate title</span>',
        },
        {
            id: 12,
            name: 'Student name',
            posx: 40,
            posy: 60,
            width: 50,
            refpoint: 1,
            alignment: 'C',
            html: '<span class="preview">Student name</span>',
        },
    ],
    elementtypes: [
        {type: 'studentname', label: 'Student name'},
        {type: 'text', label: 'Text'},
    ],
    editurl: '/mod/customcert/edit.php?tid=7',
};

/**
 * Returns the canvas preview node for an element.
 *
 * @param id Element id.
 * @returns Canvas node.
 */
function canvasNode(id: number): HTMLElement {
    const node = document.getElementById(`element-${id}`);
    if (!node) {
        throw new Error(`Missing canvas element ${id}`);
    }
    return node;
}

/**
 * Returns the elements panel button for an element.
 *
 * @param id Element id.
 * @returns Panel button.
 */
function listItem(id: number): HTMLElement {
    const node = document.querySelector<HTMLElement>(`.rearrange-elements-item[data-elementid="${id}"]`);
    if (!node) {
        throw new Error(`Missing list item ${id}`);
    }
    return node;
}

/**
 * Returns the Edit element button, which belongs to the position inspector and is replaced when the selection changes.
 *
 * @returns Edit element button.
 */
function editButton(): HTMLElement {
    return screen.getByRole('button', {name: 'Edit element'});
}

/**
 * Returns the ids of the canvas nodes in DOM (stacking) order.
 *
 * @returns Element ids.
 */
function canvasOrder(): string[] {
    return Array.from(document.querySelectorAll('#pdf .element')).map((node) => node.id);
}

/**
 * Returns the label of the zoom select's current option, which is how the zoom is shown.
 *
 * @returns Option text such as "Fit to page (50%)" or "75%".
 */
function shownZoom(): string {
    const select = screen.getByRole('combobox', {name: 'Zoom level'}) as HTMLSelectElement;

    return select.selectedOptions[0].textContent ?? '';
}

const savedElement: SaveElementResult = {
    id: 12,
    name: 'Learner name',
    posx: 55,
    posy: 70,
    width: 120,
    refpoint: 2,
    alignment: 'R',
    html: '<span class="preview">Updated student name</span>',
};

describe('Rearrange', () => {
    beforeEach(() => {
        mockString('saveandclose', 'mod_customcert', 'Save and close');
        mockString('saveandcontinue', 'mod_customcert', 'Save and continue');
        mockString('cancel', 'core', 'Cancel');
        mockString('editelement', 'mod_customcert', 'Edit element');
        mockString('addelement', 'mod_customcert', 'Add element');
        mockString('elementtype', 'mod_customcert', 'Element type');
        mockString('close', 'core', 'Close');
        mockString('certificatepage', 'mod_customcert', 'Certificate page');
        mockString('draggableelement', 'mod_customcert', 'draggable element');
        mockString('elementdefaultname', 'mod_customcert', 'Element');
        mockString('elements', 'mod_customcert', 'Elements');
        mockString('noelementsonpage', 'mod_customcert', 'There are no elements on this page.');
        mockString('noelementselected', 'mod_customcert', 'No element selected.');
        mockString('selectedelement', 'mod_customcert', 'Selected element: {$a}');
        mockString('positionxmm', 'mod_customcert', 'X (mm)');
        mockString('positionymm', 'mod_customcert', 'Y (mm)');
        mockString('positioninvalid', 'mod_customcert', 'Enter a whole number of millimetres.');
        mockString('zoom', 'mod_customcert', 'Zoom');
        mockString('zoomin', 'mod_customcert', 'Zoom in');
        mockString('zoomout', 'mod_customcert', 'Zoom out');
        mockString('zoomfitpage', 'mod_customcert', 'Fit to page ({$a}%)');
        mockString('zoomfitwidth', 'mod_customcert', 'Fit to width ({$a}%)');
        mockString('zoomactualsize', 'mod_customcert', '{$a}% (Actual size)');
        mockString('zoomlevel', 'mod_customcert', 'Zoom level');
        mockString('zoompercent', 'mod_customcert', '{$a}%');
        mockString('positionsunsaved', 'mod_customcert', 'Unsaved changes');
        mockString('positionssaving', 'mod_customcert', 'Saving...');
        mockString('positionssaved', 'mod_customcert', 'Saved');
        mockString('positionssavefailed', 'mod_customcert', 'Your changes could not be saved.');
        mockString('discardpositionchanges', 'mod_customcert', 'Discard unsaved changes?');
        mockString('discardpositionchangesconfirm', 'mod_customcert', 'The new element positions will be lost.');
        mockString('discardchanges', 'mod_customcert', 'Discard changes');
        mockAmdModule('core/templates', {
            replaceNodeContents: jest.fn(async(element: Element, html: string) => {
                if (typeof element !== 'string') {
                    element.innerHTML = html;
                }
            }),
        });
        mockAmdModule('core_form/changechecker', {
            resetAllFormDirtyStates: jest.fn(),
        });
        mockAmdModule('core/notification', {
            exception: jest.fn(),
            saveCancelPromise: jest.fn().mockResolvedValue(undefined),
        });
        mockAmdModule('core/fragment', {
            processCollectedJavascript: jest.fn((js: string) => js),
        });
    });

    it('renders the PDF canvas and server-provided element previews', async() => {
        render(<Rearrange {...baseProps} />);
        await screen.findByRole('button', {name: 'Save and close'});

        const pdf = document.getElementById('pdf') as HTMLElement;
        expect(pdf).toBeInTheDocument();
        expect(within(pdf).getByText('Certificate title')).toBeInTheDocument();
        expect(within(pdf).getByText('Student name')).toBeInTheDocument();

        const first = document.getElementById('element-11');
        expect(first).toHaveAttribute('data-refpoint', '0');
        expect(first).toHaveClass('element');
        expect(first).toHaveClass('refpoint-left');
        expect(first).toHaveAttribute('tabindex', '0');
        expect(first).toHaveAttribute('role', 'button');
    });

    it('exposes accessible names for keyboard users', async() => {
        render(<Rearrange {...baseProps} />);
        await screen.findByRole('button', {name: 'Save and close'});

        expect(canvasNode(11)).toHaveAccessibleName('Title text');
        expect(canvasNode(12)).toHaveAccessibleName('Student name');
    });

    it('nudges an element with arrow keys without hardcoding element types', async() => {
        render(<Rearrange {...baseProps} />);
        await screen.findByRole('button', {name: 'Save and close'});
        const node = canvasNode(11);
        const beforeLeft = node.style.left;

        fireEvent.keyDown(node, {key: 'ArrowRight'});

        // Position style should change after a keyboard nudge.
        expect(node.style.left).not.toBe(beforeLeft);
    });

    it('renders Save and close, Save and continue, and Cancel controls in React', async() => {
        render(<Rearrange {...baseProps} />);

        await waitFor(() => {
            expect(screen.getByRole('button', {name: 'Save and close'})).toBeInTheDocument();
        });
        expect(screen.getByRole('button', {name: 'Save and continue'})).toBeInTheDocument();
        expect(screen.getByRole('button', {name: 'Cancel'})).toBeInTheDocument();
    });

    it('saves positions then navigates to editurl on Save and close', async() => {
        const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
        expectRedirect({url: baseProps.editurl});

        render(<Rearrange {...baseProps} />);
        await waitFor(() => {
            expect(screen.getByRole('button', {name: 'Save and close'})).toBeInTheDocument();
        });

        await act(async() => {
            fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
        });

        expect(savePositions).toHaveBeenCalledTimes(1);
        expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
            expect.objectContaining({id: 11, posx: 20, posy: 30}),
            expect.objectContaining({id: 12, posx: 40, posy: 60}),
        ]));
    });

    it('navigates to editurl without saving on Cancel', async() => {
        const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
        expectRedirect({url: baseProps.editurl});

        render(<Rearrange {...baseProps} />);
        await waitFor(() => {
            expect(screen.getByRole('button', {name: 'Cancel'})).toBeInTheDocument();
        });

        await act(async() => {
            fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
        });

        expect(savePositions).not.toHaveBeenCalled();
    });

    it('prevents duplicate saves while a save is in flight', async() => {
        let resolveSave: (() => void) | undefined;
        const savePositions = jest.spyOn(repository, 'savePositions').mockImplementation(
            () => new Promise<void>((resolve) => {
                resolveSave = resolve;
            }),
        );
        expectRedirect({url: baseProps.editurl});

        render(<Rearrange {...baseProps} />);
        const saveButton = await screen.findByRole('button', {name: 'Save and close'});

        await act(async() => {
            fireEvent.click(saveButton);
            fireEvent.click(saveButton);
        });

        expect(savePositions).toHaveBeenCalledTimes(1);

        await act(async() => {
            resolveSave?.();
        });
    });

    it('disables Cancel while a position save is in flight so navigation cannot happen', async() => {
        let resolveSave: (() => void) | undefined;
        jest.spyOn(repository, 'savePositions').mockImplementation(
            () => new Promise<void>((resolve) => {
                resolveSave = resolve;
            }),
        );
        expectRedirect({url: baseProps.editurl});

        render(<Rearrange {...baseProps} />);
        const saveButton = await screen.findByRole('button', {name: 'Save and close'});
        const cancelButton = screen.getByRole('button', {name: 'Cancel'});
        expect(cancelButton).not.toBeDisabled();

        await act(async() => {
            fireEvent.click(saveButton);
        });

        expect(cancelButton).toBeDisabled();

        await act(async() => {
            resolveSave?.();
        });
    });

    it('merges generic layout properties from save into element state without reload', async() => {
        jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
            if (request.methodname === 'core_get_fragment') {
                return {
                    html: `
                        <form id="editelementform">
                            <input type="hidden" name="name" value="Student name" />
                            <button type="submit" id="id_savechanges">Save</button>
                        </form>
                    `,
                    javascript: '',
                };
            }
            if (request.methodname === 'mod_customcert_save_element') {
                return savedElement;
            }
            throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
        });

        render(<Rearrange {...baseProps} />);

        await act(async() => {
            fireEvent.click(canvasNode(12));
        });
        await act(async() => {
            fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
        });

        const closeButton = await screen.findByRole('button', {name: 'Close'});
        expect(closeButton).toHaveAttribute('aria-label', 'Close');

        const saveChanges = await screen.findByRole('button', {name: 'Save'});
        await act(async() => {
            fireEvent.click(saveChanges);
        });

        await waitFor(() => {
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        });

        const updated = document.getElementById('element-12');
        expect(updated).not.toBeNull();
        expect(updated).toHaveAttribute('data-refpoint', '2');
        expect(updated).toHaveClass('refpoint-right');
        expect(updated).toHaveClass('align-right');
        expect(updated?.style.maxWidth).toBe('120mm');
        expect(screen.getByText('Updated student name')).toBeInTheDocument();
    });

    it('updates the panel, status and canvas names after the element is renamed', async() => {
        jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
            if (request.methodname === 'core_get_fragment') {
                return {
                    html: '<form id="editelementform"><button type="submit" id="id_savechanges">Save</button></form>',
                    javascript: '',
                };
            }
            if (request.methodname === 'mod_customcert_save_element') {
                return savedElement;
            }
            throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
        });

        render(<Rearrange {...baseProps} />);
        await screen.findByRole('list');

        fireEvent.click(listItem(12));
        await act(async() => {
            fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
        });
        await act(async() => {
            fireEvent.click(await screen.findByRole('button', {name: 'Save'}));
        });
        await waitFor(() => {
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        });

        expect(listItem(12)).toHaveTextContent('Learner name');
        expect(canvasNode(12)).toHaveAccessibleName('Learner name');
        expect(screen.getByText('Selected element: Learner name')).toBeInTheDocument();
    });

    describe('saving and unsaved changes', () => {
        const cleanup: Array<() => void> = [];

        afterEach(() => {
            cleanup.splice(0).forEach(restore => {
                restore();
            });
        });

        /**
         * The save status text shown with the save buttons.
         *
         * @returns Status text.
         */
        function saveStatus(): string {
            return document.querySelector('.rearrange-save-status-text')?.textContent ?? '';
        }

        /**
         * The X coordinate input of the position inspector.
         *
         * @returns Input element.
         */
        function xInput(): HTMLInputElement {
            return document.querySelector<HTMLInputElement>('input[data-axis="x"]') as HTMLInputElement;
        }

        /**
         * Replaces fetch, which jsdom does not provide, for the duration of a test.
         *
         * @param response Response returned to the position save.
         */
        function mockFetch(response: Partial<Response>) {
            const original = globalThis.fetch as typeof fetch | undefined;
            globalThis.fetch = jest.fn().mockResolvedValue(response) as unknown as typeof fetch;
            cleanup.push(() => {
                globalThis.fetch = original as typeof fetch;
            });
        }

        /**
         * Nudges an element one step to the right with the keyboard.
         *
         * @param id Element id.
         */
        function nudge(id: number) {
            fireEvent.keyDown(canvasNode(id), {key: 'ArrowRight'});
        }

        /**
         * Opens the edit form for an element and saves it, as the modal does.
         *
         * @param id Element id.
         */
        async function saveThroughModal(id: number) {
            fireEvent.click(canvasNode(id));
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
            });
            await act(async() => {
                fireEvent.click(await screen.findByRole('button', {name: 'Save'}));
            });
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });
        }

        /**
         * Returns the leave-page prompt state for a beforeunload event.
         *
         * @returns True when the browser would be asked to confirm leaving.
         */
        function leavePagePrompted(): boolean {
            const event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event);

            return event.defaultPrevented;
        }

        /**
         * Mocks the element form fragment and its save, returning the supplied element from the save.
         *
         * @param saved Element returned by mod_customcert_save_element.
         * @param positionFields Which position fields the form has: both, as when the showposxy setting is on,
         *     none, or a single axis as a third-party form might.
         */
        function mockModalSave(saved: SaveElementResult, positionFields: boolean | 'x' | 'y' = true) {
            jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
                if (request.methodname === 'core_get_fragment') {
                    return {
                        html: '<form id="editelementform">'
                            + (positionFields === true || positionFields === 'x' ? '<input name="posx" value="0" />' : '')
                            + (positionFields === true || positionFields === 'y' ? '<input name="posy" value="0" />' : '')
                            + '<button type="submit" id="id_savechanges">Save</button></form>',
                        javascript: '',
                    };
                }
                if (request.methodname === 'mod_customcert_save_element') {
                    return saved;
                }
                throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
            });
        }

        /**
         * Replaces the confirmation dialogue with one the user accepts or declines.
         *
         * @param accept Whether discarding is confirmed.
         * @returns The mocked dialogue function.
         */
        function mockDiscardChoice(accept: boolean): jest.Mock {
            const saveCancelPromise = accept ? jest.fn().mockResolvedValue(undefined) : jest.fn().mockRejectedValue(undefined);
            mockAmdModule('core/notification', {exception: jest.fn(), saveCancelPromise});

            return saveCancelPromise;
        }

        it('tracks unsaved changes against the persisted positions', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            expect(saveStatus()).toBe('');

            nudge(11);
            expect(saveStatus()).toBe('Unsaved changes');

            // Moving back to the persisted position is no longer a change.
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
            expect(saveStatus()).toBe('');

            nudge(11);
            nudge(12);
            expect(saveStatus()).toBe('Unsaved changes');
        });

        it('saves in place on Save and continue, keeping selection and zoom', async() => {
            let resolveSave: (() => void) | undefined;
            const savePositions = jest.spyOn(repository, 'savePositions').mockImplementation(
                () => new Promise<void>((resolve) => {
                    resolveSave = resolve;
                }),
            );

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.change(screen.getByRole('combobox', {name: 'Zoom level'}), {target: {value: '1'}});
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            // jsdom does not scroll, so keep the scroll position as a plain property, like a browser would.
            Object.defineProperty(wrap, 'scrollTop', {value: 0, writable: true, configurable: true});
            Object.defineProperty(wrap, 'scrollLeft', {value: 0, writable: true, configurable: true});
            wrap.scrollTop = 120;
            wrap.scrollLeft = 35;
            fireEvent.click(listItem(12));
            nudge(12);
            expect(saveStatus()).toBe('Unsaved changes');

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(saveStatus()).toBe('Saving...');
            expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 20, posy: 30}),
                expect.objectContaining({id: 12, posx: 41, posy: 60}),
            ]));

            await act(async() => {
                resolveSave?.();
            });

            // expectRedirect is not set, so any navigation would have failed the test.
            expect(saveStatus()).toBe('Saved');
            expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
            expect(canvasNode(12)).toHaveClass('is-selected');
            expect(shownZoom()).toBe('100% (Actual size)');
            // Query again rather than reuse the earlier node, which would still pass if the canvas was remounted.
            const liveWrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            expect(liveWrap.scrollTop).toBe(120);
            expect(liveWrap.scrollLeft).toBe(35);
            expect(screen.getByRole('button', {name: 'Save and continue'})).not.toHaveAttribute('aria-disabled', 'true');
            expect(leavePagePrompted()).toBe(false);

            // The saved position is the new baseline.
            nudge(12);
            expect(saveStatus()).toBe('Unsaved changes');
        });

        it('keeps focus on the pressed save button while saving', async() => {
            jest.spyOn(repository, 'savePositions').mockImplementation(() => new Promise<void>(() => undefined));

            render(<Rearrange {...baseProps} />);
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            button.focus();

            await act(async() => {
                fireEvent.click(button);
            });

            expect(button).toHaveAttribute('aria-disabled', 'true');
            expect(button).not.toBeDisabled();
            expect(button).toHaveFocus();
        });

        it('keeps unsaved changes and allows a retry when a save fails', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions')
                .mockRejectedValueOnce(new Error('500 Internal Server Error'))
                .mockResolvedValueOnce(undefined);
            const notify = jest.spyOn(repository, 'notifyException');

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });

            expect(notify).toHaveBeenCalledWith(expect.objectContaining({message: '500 Internal Server Error'}));
            expect(saveStatus()).toBe('Your changes could not be saved.');
            expect(canvasNode(11).style.left).not.toBe('');
            expect(screen.getByRole('button', {name: 'Save and continue'})).not.toHaveAttribute('aria-disabled', 'true');
            expect(leavePagePrompted()).toBe(true);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });

            expect(savePositions).toHaveBeenCalledTimes(2);
            expect(savePositions).toHaveBeenLastCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 21, posy: 30}),
            ]));
            expect(saveStatus()).toBe('Saved');
            expect(leavePagePrompted()).toBe(false);
        });

        it('stays on the page when Save and close fails, and closes when retried', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions')
                .mockRejectedValueOnce(new Error('Network error'))
                .mockResolvedValueOnce(undefined);
            expectRedirect({url: baseProps.editurl});

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(saveStatus()).toBe('Your changes could not be saved.');

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(savePositions).toHaveBeenCalledTimes(2);
        });

        it('does not lose moves made while a save is in flight', async() => {
            const resolvers: Array<() => void> = [];
            const savePositions = jest.spyOn(repository, 'savePositions').mockImplementation(
                () => new Promise<void>((resolve) => {
                    resolvers.push(resolve);
                }),
            );

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            nudge(12);
            // A second request cannot start while the first is in flight.
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(savePositions).toHaveBeenCalledTimes(1);

            await act(async() => {
                resolvers[0]();
            });

            // The first save persisted element 11 only; the later move is still unsaved.
            expect(saveStatus()).toBe('Unsaved changes');
            expect(leavePagePrompted()).toBe(true);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(savePositions).toHaveBeenLastCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 21, posy: 30}),
                expect.objectContaining({id: 12, posx: 41, posy: 60}),
            ]));
            await act(async() => {
                resolvers[1]();
            });
            expect(saveStatus()).toBe('Saved');
        });

        it('does not leave the page on Save and close when a move was made during the save', async() => {
            let resolveSave: (() => void) | undefined;
            jest.spyOn(repository, 'savePositions').mockImplementation(
                () => new Promise<void>((resolve) => {
                    resolveSave = resolve;
                }),
            );

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            nudge(11);

            // expectRedirect is not set, so navigating would fail the test.
            await act(async() => {
                resolveSave?.();
            });

            expect(saveStatus()).toBe('Unsaved changes');
            expect(screen.getByRole('button', {name: 'Cancel'})).not.toBeDisabled();
        });

        it('confirms before Cancel discards unsaved position changes', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            const dialogue = mockDiscardChoice(false);

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });

            expect(dialogue).toHaveBeenCalledWith(
                'Discard unsaved changes?',
                'The new element positions will be lost.',
                'Discard changes',
            );
            expect(saveStatus()).toBe('Unsaved changes');

            // Accepting leaves without saving.
            mockDiscardChoice(true);
            expectRedirect({url: baseProps.editurl});
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });

            expect(savePositions).not.toHaveBeenCalled();
            // Leaving was decided, so the browser does not ask a second time.
            expect(leavePagePrompted()).toBe(false);
        });

        it('does not ask before Cancel when nothing is unsaved', async() => {
            const dialogue = mockDiscardChoice(false);
            expectRedirect({url: baseProps.editurl});

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });

            expect(dialogue).not.toHaveBeenCalled();
        });

        it('asks the browser to confirm leaving only while positions are unsaved', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            expect(leavePagePrompted()).toBe(false);

            nudge(11);
            expect(leavePagePrompted()).toBe(true);

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
            expect(leavePagePrompted()).toBe(false);
        });

        it('protects typed coordinates that have not been applied yet', async() => {
            const dialogue = mockDiscardChoice(false);

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const input = xInput();

            // Typing the current value is not a change.
            fireEvent.change(input, {target: {value: '20'}});
            expect(saveStatus()).toBe('');
            expect(leavePagePrompted()).toBe(false);

            fireEvent.change(input, {target: {value: '70'}});
            expect(saveStatus()).toBe('Unsaved changes');
            expect(leavePagePrompted()).toBe(true);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });
            expect(dialogue).toHaveBeenCalledTimes(1);

            // Discarding the typed value leaves nothing to protect.
            fireEvent.keyDown(input, {key: 'Escape'});
            expect(saveStatus()).toBe('');
            expect(leavePagePrompted()).toBe(false);
        });

        it('does not close after Save and close when a coordinate was typed during the save', async() => {
            let resolveSave: (() => void) | undefined;
            jest.spyOn(repository, 'savePositions').mockImplementation(
                () => new Promise<void>((resolve) => {
                    resolveSave = resolve;
                }),
            );

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            fireEvent.change(xInput(), {target: {value: '70'}});

            // expectRedirect is not set, so navigating would fail the test.
            await act(async() => {
                resolveSave?.();
            });

            expect(saveStatus()).toBe('Unsaved changes');
            expect(leavePagePrompted()).toBe(true);
        });

        it('keeps the leave-page prompt while a save is in flight, even if the move is reverted', async() => {
            let resolveSave: (() => void) | undefined;
            jest.spyOn(repository, 'savePositions').mockImplementation(
                () => new Promise<void>((resolve) => {
                    resolveSave = resolve;
                }),
            );

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });

            // Back at the old saved position while the request carrying the new one is in flight.
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
            expect(leavePagePrompted()).toBe(true);

            await act(async() => {
                resolveSave?.();
            });

            // The server now holds the sent position, so the reverted one is an unsaved change.
            expect(saveStatus()).toBe('Unsaved changes');
            expect(leavePagePrompted()).toBe(true);
        });

        it('does not report Saved when the save request was redirected, such as to the login page', async() => {
            mockFetch({
                ok: true,
                redirected: true,
                status: 200,
                url: 'https://example.com/login/index.php',
            });
            jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            // Earlier tests leave savePositions mocked, and this one needs the real request handling.
            const actual = jest.requireActual<typeof repository>('../src/repository');
            jest.spyOn(repository, 'savePositions').mockImplementation(actual.savePositions);

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });

            expect(saveStatus()).toBe('Your changes could not be saved.');
            expect(leavePagePrompted()).toBe(true);
        });

        describe('a drag in progress when a save completes', () => {
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};
            let measure: jest.SpyInstance;

            beforeEach(() => {
                HTMLElement.prototype.setPointerCapture = jest.fn();
                HTMLElement.prototype.releasePointerCapture = jest.fn();
                HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);
                measure = jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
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

            afterEach(() => {
                measure.mockRestore();
            });

            /**
             * Starts Save and close with a deferred response, then drags element 11 without releasing it.
             *
             * @returns Function that completes the save.
             */
            async function dragDuringSave(): Promise<() => Promise<void>> {
                let resolveSave: (() => void) | undefined;
                jest.spyOn(repository, 'savePositions').mockImplementation(
                    () => new Promise<void>((resolve) => {
                        resolveSave = resolve;
                    }),
                );
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
                });
                act(() => {
                    canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                    // About 10 mm right and 5 mm down.
                    canvasNode(11).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
                });

                return async() => {
                    await act(async() => {
                        resolveSave?.();
                    });
                };
            }

            it('does not leave on Save and close, and keeps the drag so it can be released', async() => {
                const completeSave = await dragDuringSave();

                // expectRedirect is not set, so navigating before the release would fail the test.
                await completeSave();
                expect(saveStatus()).toBe('Saved');
                expect(screen.getByRole('button', {name: 'Save and close'})).not.toHaveAttribute('aria-disabled', 'true');
                expect(canvasNode(11)).toHaveClass('is-dragging');

                act(() => {
                    canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
                });

                // The released move was not part of the save, so it is an unsaved change.
                expect(canvasNode(11)).not.toHaveClass('is-dragging');
                expect(saveStatus()).toBe('Unsaved changes');
                expect(leavePagePrompted()).toBe(true);
            });

            it('keeps the page open while another element is still dragged after one drag is released', async() => {
                const completeSave = await dragDuringSave();
                const second = {...pointer, pointerId: 2};
                act(() => {
                    canvasNode(12).dispatchEvent(new MouseEvent('pointerdown', {...second, clientX: 50, clientY: 10}));
                    canvasNode(12).dispatchEvent(new MouseEvent('pointermove', {...second, clientX: 88, clientY: 29}));
                    // The first gesture ends while the second is still going.
                    canvasNode(11).dispatchEvent(new MouseEvent('pointercancel', pointer));
                });

                // expectRedirect is not set, so navigating would fail the test.
                await completeSave();

                expect(saveStatus()).toBe('Saved');
                expect(canvasNode(12)).toHaveClass('is-dragging');
            });

            it('leaves nothing unsaved when the drag is cancelled after the save', async() => {
                const completeSave = await dragDuringSave();

                await completeSave();
                act(() => {
                    canvasNode(11).dispatchEvent(new MouseEvent('pointercancel', pointer));
                });

                expect(canvasNode(11)).not.toHaveClass('is-dragging');
                expect(saveStatus()).toBe('Saved');
                expect(leavePagePrompted()).toBe(false);
            });

            it('still closes when the drag was cancelled before the save completed', async() => {
                const completeSave = await dragDuringSave();
                expectRedirect({url: baseProps.editurl});

                act(() => {
                    canvasNode(11).dispatchEvent(new MouseEvent('pointercancel', pointer));
                });
                await completeSave();
            });
        });

        it('reserves room for the longest status, hidden from assistive technology, so the toolbar keeps its height', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            const reserve = document.querySelector('.rearrange-save-status-reserve');
            expect(reserve).toHaveAttribute('aria-hidden', 'true');
            expect(reserve).toHaveTextContent('Your changes could not be saved.');
            expect(saveStatus()).toBe('');

            nudge(11);
            expect(saveStatus()).toBe('Unsaved changes');
            expect(document.querySelector('.rearrange-save-status-reserve')).toBe(reserve);
        });

        it('clears an old failure once the editor is back at the saved positions', async() => {
            jest.spyOn(repository, 'savePositions').mockRejectedValue(new Error('500 Internal Server Error'));

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(saveStatus()).toBe('Your changes could not be saved.');

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
            expect(saveStatus()).toBe('');

            nudge(11);
            expect(saveStatus()).toBe('Unsaved changes');
        });

        it('treats an element saved through the edit form as persisted, and keeps other unsaved moves', async() => {
            mockModalSave(savedElement);
            const dialogue = mockDiscardChoice(false);

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(11);
            nudge(12);
            await saveThroughModal(12);

            // Element 12 is saved by the form; element 11's move is not.
            expect(saveStatus()).toBe('Unsaved changes');
            expect(leavePagePrompted()).toBe(true);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });
            expect(dialogue).toHaveBeenCalledTimes(1);

            // Only the unsaved move is sent; the form's saved position is the baseline for element 12.
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 21, posy: 30}),
                expect.objectContaining({id: 12, posx: savedElement.posx, posy: savedElement.posy}),
            ]));
        });

        it('is not unsaved after the edit form saves the only moved element, so Cancel does not ask', async() => {
            mockModalSave(savedElement);
            const dialogue = mockDiscardChoice(false);
            expectRedirect({url: baseProps.editurl});

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(12);
            expect(saveStatus()).toBe('Unsaved changes');
            await saveThroughModal(12);

            expect(saveStatus()).toBe('');
            expect(leavePagePrompted()).toBe(false);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });
            expect(dialogue).not.toHaveBeenCalled();
        });

        it('keeps an unsaved move of the edited element when the form has no position fields', async() => {
            // The save returns the persisted position, which must not replace the move made in the editor.
            mockModalSave({...savedElement, posx: 40, posy: 60}, false);

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            nudge(12);
            await saveThroughModal(12);

            expect(listItem(12)).toHaveTextContent('Learner name');
            expect(saveStatus()).toBe('Unsaved changes');
            expect(leavePagePrompted()).toBe(true);

            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 12, posx: 41, posy: 60}),
            ]));
        });

        it.each([
            ['x', 'ArrowDown', {posx: 40, posy: 61}, {posx: 40, posy: 60}],
            ['y', 'ArrowRight', {posx: 41, posy: 60}, {posx: 40, posy: 60}],
        ] as const)(
            'keeps an unsaved move on the axis the %s-only form does not submit',
            async(axis, key, expected, persisted) => {
                // The save returns the persisted value for the axis that was not submitted.
                mockModalSave({...savedElement, ...persisted}, axis);

                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.keyDown(canvasNode(12), {key});
                await saveThroughModal(12);

                expect(saveStatus()).toBe('Unsaved changes');
                expect(leavePagePrompted()).toBe(true);

                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });
                expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                    expect.objectContaining({id: 12, ...expected}),
                ]));
            },
        );

        it('reconciles only the submitted axis as saved, so a later move of the other axis is still unsaved', async() => {
            mockModalSave({...savedElement, posx: 55, posy: 60}, 'x');

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            await saveThroughModal(12);
            // The form's X is now the persisted one: nothing is unsaved.
            expect(saveStatus()).toBe('');

            fireEvent.keyDown(canvasNode(12), {key: 'ArrowDown'});
            expect(saveStatus()).toBe('Unsaved changes');
        });

        it('treats a move after an edit form save as unsaved against the form\'s saved position', async() => {
            mockModalSave(savedElement);

            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            await saveThroughModal(12);
            expect(saveStatus()).toBe('');

            nudge(12);

            expect(saveStatus()).toBe('Unsaved changes');
        });

        describe('undo and redo', () => {
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

            beforeEach(() => {
                mockString('undo', 'mod_customcert', 'Undo');
                mockString('redo', 'mod_customcert', 'Redo');
                ['position', 'positionxmm', 'positionymm', 'positionreftopleft', 'positionreftopcenter', 'positionreftopright',
                    'positionconstrained', 'positioninvalid', 'positionoutofbounds', 'positionnoselection',
                ].forEach(key => mockString(key, 'mod_customcert', key));
                mockString('positioninvalid', 'mod_customcert', 'Enter a whole number of millimetres.');
            });

            /**
             * The Undo button.
             *
             * @returns Button element.
             */
            function undoButton(): HTMLElement {
                return screen.getByRole('button', {name: 'Undo'});
            }

            /**
             * The Redo button.
             *
             * @returns Button element.
             */
            function redoButton(): HTMLElement {
                return screen.getByRole('button', {name: 'Redo'});
            }

            /**
             * Whether a control is unavailable. It stays enabled so keyboard focus is not lost.
             *
             * @param button Control.
             * @returns True when unavailable.
             */
            function unavailable(button: HTMLElement): boolean {
                return button.getAttribute('aria-disabled') === 'true';
            }

            /**
             * Presses a shortcut key combination on the page.
             *
             * @param init Key event details.
             * @param target Where focus is.
             * @returns False when the editor handled the shortcut and prevented the browser default.
             */
            function pressKey(init: KeyboardEventInit, target: Element = document.body): boolean {
                return fireEvent.keyDown(target, init);
            }

            /**
             * The X position of an element as shown by the position fields, selecting the element if needed.
             *
             * @param id Element id.
             * @returns X in mm.
             */
            function posx(id: number): number {
                if (listItem(id).getAttribute('aria-pressed') !== 'true') {
                    fireEvent.click(listItem(id));
                }

                return Number(xInput().value);
            }

            it('offers labelled Undo and Redo buttons that are unavailable until there is something to do', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                expect(unavailable(undoButton())).toBe(true);
                expect(unavailable(redoButton())).toBe(true);
                expect(undoButton()).toHaveAttribute('type', 'button');

                nudge(11);
                expect(unavailable(undoButton())).toBe(false);
                expect(unavailable(redoButton())).toBe(true);

                fireEvent.click(undoButton());
                expect(unavailable(undoButton())).toBe(true);
                expect(unavailable(redoButton())).toBe(false);

                // An unavailable control does nothing but keeps focus.
                undoButton().focus();
                fireEvent.click(undoButton());
                expect(undoButton()).toHaveFocus();
                expect(posx(11)).toBe(20);
            });

            it('undoes and redoes each nudge separately', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(11);
                nudge(12);
                expect([posx(11), posx(12)]).toEqual([22, 41]);

                fireEvent.click(undoButton());
                expect([posx(11), posx(12)]).toEqual([22, 40]);
                fireEvent.click(undoButton());
                expect(posx(11)).toBe(21);
                fireEvent.click(undoButton());
                expect(posx(11)).toBe(20);
                expect(saveStatus()).toBe('');
                expect(unavailable(undoButton())).toBe(true);

                fireEvent.click(redoButton());
                fireEvent.click(redoButton());
                expect(posx(11)).toBe(22);
                expect(saveStatus()).toBe('Unsaved changes');
            });

            it('selects the element that was moved back so the change can be seen', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(12);
                fireEvent.click(listItem(11));
                expect(canvasNode(11)).toHaveClass('is-selected');

                fireEvent.click(undoButton());

                expect(canvasNode(12)).toHaveClass('is-selected');
                expect(xInput().value).toBe('40');
            });

            it('ends the redo chain when a new move is made after an undo', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                fireEvent.click(undoButton());
                expect(unavailable(redoButton())).toBe(false);

                nudge(12);

                expect(unavailable(redoButton())).toBe(true);
            });

            /**
             * Makes every element preview measure 100px by 20px and pointer capture available.
             *
             * @returns The measurement spy, to restore.
             */
            function mockDragging(): jest.SpyInstance {
                HTMLElement.prototype.setPointerCapture = jest.fn();
                HTMLElement.prototype.releasePointerCapture = jest.fn();
                HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);

                return jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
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
            }

            it('treats a completed drag as one entry however many pointer events it produced', async() => {
                const measure = mockDragging();
                try {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');

                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                        [60, 70, 80, 88].forEach((clientX) => {
                            canvasNode(11).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX, clientY: 29}));
                        });
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
                    });
                    expect(posx(11)).toBe(30);

                    fireEvent.click(undoButton());
                    expect(posx(11)).toBe(20);
                    expect(unavailable(undoButton())).toBe(true);
                    expect(saveStatus()).toBe('');
                } finally {
                    measure.mockRestore();
                }
            });

            it('does not record a cancelled drag, or a drag or click that does not move the element', async() => {
                const measure = mockDragging();
                try {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');

                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                        canvasNode(11).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
                        canvasNode(11).dispatchEvent(new MouseEvent('pointercancel', pointer));
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 50, clientY: 10}));
                        // Dragged away and back to the starting point.
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                        canvasNode(11).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 50, clientY: 10}));
                    });

                    expect(unavailable(undoButton())).toBe(true);
                    expect(saveStatus()).toBe('');
                } finally {
                    measure.mockRestore();
                }
            });

            it('does not record a nudge that the page margin blocks', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                // Element 11 starts 10mm from the left margin, so five of these 15 nudges are blocked.
                for (let step = 0; step < 15; step += 1) {
                    fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
                }

                let undone = 0;
                while (!unavailable(undoButton())) {
                    fireEvent.click(undoButton());
                    undone += 1;
                }

                expect(undone).toBe(10);
                expect(posx(11)).toBe(20);
            });

            it('treats a committed coordinate as one entry', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));
                fireEvent.change(xInput(), {target: {value: '45'}});
                fireEvent.keyDown(xInput(), {key: 'Enter'});
                // Leaving the field after Enter does not commit the same value again.
                fireEvent.blur(xInput());
                expect(xInput().value).toBe('45');

                fireEvent.click(undoButton());

                expect(xInput().value).toBe('20');
                expect(unavailable(undoButton())).toBe(true);
            });

            it('undoes and redoes with Ctrl or Cmd+Z, Ctrl or Cmd+Shift+Z and Ctrl+Y', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(11);

                expect(pressKey({key: 'z', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(21);
                expect(pressKey({key: 'Z', ctrlKey: true, shiftKey: true})).toBe(false);
                expect(posx(11)).toBe(22);
                expect(pressKey({key: 'z', metaKey: true})).toBe(false);
                expect(posx(11)).toBe(21);
                expect(pressKey({key: 'z', metaKey: true, shiftKey: true})).toBe(false);
                expect(posx(11)).toBe(22);
                pressKey({key: 'z', ctrlKey: true});
                pressKey({key: 'y', ctrlKey: true});
                expect(posx(11)).toBe(22);

                // Works wherever focus is on the editor, such as on an element or a button.
                pressKey({key: 'z', ctrlKey: true}, canvasNode(11));
                expect(posx(11)).toBe(21);
                pressKey({key: 'z', ctrlKey: true}, undoButton());
                expect(posx(11)).toBe(20);
            });

            it('leaves undo and redo alone while the Add element menu is open, with focus in it or on the page', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(11);
                expect(posx(11)).toBe(22);

                // Leave something to redo, and show the editor redoes it with the menu closed.
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(21);
                expect(unavailable(redoButton())).toBe(false);
                expect(pressKey({key: 'y', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(22);
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(21);

                fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
                const item = document.querySelector('.rearrange-add-menu-item') as HTMLElement;
                item.focus();
                const suppressed = (target: Element) => {
                    expect(pressKey({key: 'y', ctrlKey: true}, target)).toBe(true);
                    expect(pressKey({key: 'z', ctrlKey: true, shiftKey: true}, target)).toBe(true);
                    expect(pressKey({key: 'z', metaKey: true, shiftKey: true}, target)).toBe(true);
                    expect(pressKey({key: 'z', ctrlKey: true}, target)).toBe(true);
                    expect(pressKey({key: 'z', metaKey: true}, target)).toBe(true);
                };
                suppressed(item);
                (document.activeElement as HTMLElement).blur();
                suppressed(document.body);
                expect(posx(11)).toBe(21);
                expect(unavailable(redoButton())).toBe(false);
                expect(unavailable(undoButton())).toBe(false);

                fireEvent.keyDown(document.body, {key: 'Escape'});
                expect(document.querySelector('.rearrange-add-menu')).toBeNull();
                expect(pressKey({key: 'y', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(22);
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(21);
                expect(pressKey({key: 'z', ctrlKey: true, shiftKey: true})).toBe(false);
                expect(posx(11)).toBe(22);
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(false);
                expect(posx(11)).toBe(21);
                expect(pressKey({key: 'z', metaKey: true, shiftKey: true})).toBe(false);
                expect(posx(11)).toBe(22);
            });

            it('leaves other key combinations and unavailable shortcuts to the browser', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');

                // Nothing to undo or redo, so the browser keeps the shortcut.
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(true);
                expect(pressKey({key: 'y', ctrlKey: true})).toBe(true);

                nudge(11);
                expect(pressKey({key: 'z'})).toBe(true);
                expect(pressKey({key: 'z', ctrlKey: true, altKey: true})).toBe(true);
                expect(pressKey({key: 'y', metaKey: true})).toBe(true);
                expect(posx(11)).toBe(21);
            });

            it('does not take over undo in text fields or dialogs', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                fireEvent.click(listItem(12));
                fireEvent.change(xInput(), {target: {value: '99'}});

                expect(pressKey({key: 'z', ctrlKey: true}, xInput())).toBe(true);
                expect(xInput().value).toBe('99');

                const dialogue = document.createElement('div');
                dialogue.setAttribute('role', 'dialog');
                const button = document.createElement('button');
                dialogue.appendChild(button);
                document.body.appendChild(dialogue);
                try {
                    expect(pressKey({key: 'z', ctrlKey: true}, button)).toBe(true);
                } finally {
                    dialogue.remove();
                }
                fireEvent.keyDown(xInput(), {key: 'Escape'});
                expect(posx(11)).toBe(21);
            });

            it('ignores the shortcuts while an IME composition is under way', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);

                expect(pressKey({key: 'z', ctrlKey: true, isComposing: true})).toBe(true);
                expect(posx(11)).toBe(21);
            });

            it('leaves the shortcuts to the page when focus is on controls outside the editor', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                const outside = document.createElement('button');
                document.body.appendChild(outside);
                try {
                    expect(pressKey({key: 'z', ctrlKey: true}, outside)).toBe(true);
                    expect(posx(11)).toBe(21);
                } finally {
                    outside.remove();
                }

                // The page itself and the editor's own controls still work.
                expect(pressKey({key: 'z', ctrlKey: true}, document.documentElement)).toBe(false);
                expect(posx(11)).toBe(20);
            });

            it('keeps undo and redo inert while the Edit element form is open', async() => {
                mockModalSave(savedElement);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(11);
                fireEvent.click(undoButton());
                fireEvent.click(canvasNode(12));
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
                });
                await screen.findByRole('dialog');
                const requests = () => (Ajax.fetchOne as jest.Mock).mock.calls.length;
                const before = requests();

                expect(unavailable(undoButton())).toBe(true);
                expect(unavailable(redoButton())).toBe(true);
                fireEvent.click(undoButton());
                fireEvent.click(redoButton());
                pressKey({key: 'z', ctrlKey: true});
                pressKey({key: 'y', ctrlKey: true});

                expect(requests()).toBe(before);
                expect(coordinates(11)).toEqual([21, 30]);
            });

            it('keeps the position history out of the Edit element form', async() => {
                mockModalSave({...savedElement, id: 12, posx: 40, posy: 60}, false);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                fireEvent.click(canvasNode(12));
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
                });
                await screen.findByRole('dialog');

                expect(pressKey({key: 'z', ctrlKey: true}, screen.getByRole('dialog'))).toBe(true);
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(true);
                expect(posx(11)).toBe(21);
            });

            it('forgets the history of a save but keeps the saved positions as the baseline', async() => {
                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(11);
                fireEvent.click(undoButton());
                expect(unavailable(redoButton())).toBe(false);

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });

                expect(saveStatus()).toBe('Saved');
                expect(unavailable(undoButton())).toBe(true);
                expect(unavailable(redoButton())).toBe(true);
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(true);
                expect(posx(11)).toBe(21);

                // A later move can be undone, back to the saved position rather than the original one.
                nudge(11);
                expect(saveStatus()).toBe('Unsaved changes');
                fireEvent.click(undoButton());
                expect(posx(11)).toBe(21);
                expect(saveStatus()).toBe('Saved');
                expect(leavePagePrompted()).toBe(false);

                // Undoing never changes what was saved: only the saved positions are sent again.
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });
                expect(savePositions).toHaveBeenLastCalledWith(7, expect.arrayContaining([
                    expect.objectContaining({id: 11, posx: 21, posy: 30}),
                ]));
            });

            it('leaves nothing unsaved and no prompt when everything is undone', async() => {
                const dialogue = mockDiscardChoice(false);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(12);
                expect(leavePagePrompted()).toBe(true);

                fireEvent.click(undoButton());
                fireEvent.click(undoButton());

                expect(saveStatus()).toBe('');
                expect(leavePagePrompted()).toBe(false);
                expectRedirect({url: baseProps.editurl});
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
                });
                expect(dialogue).not.toHaveBeenCalled();
            });

            it('keeps the history when a save fails, so the changes can still be undone', async() => {
                jest.spyOn(repository, 'savePositions').mockRejectedValue(new Error('500 Internal Server Error'));
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });
                expect(saveStatus()).toBe('Your changes could not be saved.');
                expect(unavailable(undoButton())).toBe(false);

                fireEvent.click(undoButton());

                expect(posx(11)).toBe(20);
                expect(saveStatus()).toBe('');
            });

            it('freezes undo and redo while saving, and keeps moves made during the save undoable', async() => {
                let resolveSave: (() => void) | undefined;
                jest.spyOn(repository, 'savePositions').mockImplementation(
                    () => new Promise<void>((resolve) => {
                        resolveSave = resolve;
                    }),
                );
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });

                expect(unavailable(undoButton())).toBe(true);
                expect(pressKey({key: 'z', ctrlKey: true})).toBe(true);
                expect(posx(11)).toBe(21);

                nudge(12);
                await act(async() => {
                    resolveSave?.();
                });

                // Element 11's move was saved; element 12's was made during the save and is still unsaved.
                expect(saveStatus()).toBe('Unsaved changes');
                fireEvent.click(undoButton());
                expect(posx(12)).toBe(40);
                expect(posx(11)).toBe(21);
                expect(unavailable(undoButton())).toBe(true);
                expect(saveStatus()).toBe('Saved');
            });

            it('keeps a second move of the same element unsaved and undoable when it is made during the save', async() => {
                let resolveSave: (() => void) | undefined;
                jest.spyOn(repository, 'savePositions').mockImplementation(
                    () => new Promise<void>((resolve) => {
                        resolveSave = resolve;
                    }),
                );
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });
                nudge(11);
                await act(async() => {
                    resolveSave?.();
                });

                expect(saveStatus()).toBe('Unsaved changes');
                expect(leavePagePrompted()).toBe(true);
                expect(posx(11)).toBe(22);

                // Undo reverses only the move made during the save, back to the position that was saved.
                fireEvent.click(undoButton());
                expect(posx(11)).toBe(21);
                expect(unavailable(undoButton())).toBe(true);
                expect(saveStatus()).toBe('Saved');
            });

            it('does not undo moves made by the typed coordinate that is applied when saving', async() => {
                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));
                // Typed but not confirmed: Save applies it first, and it is then part of the save.
                fireEvent.change(xInput(), {target: {value: '50'}});

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
                });

                expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                    expect.objectContaining({id: 11, posx: 50}),
                ]));
                expect(unavailable(undoButton())).toBe(true);
            });

            it('does not let undo reverse a position saved from the Edit element form', async() => {
                mockModalSave(savedElement);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(11);
                nudge(12);
                nudge(12);
                await saveThroughModal(12);

                // The form saved element 12; only element 11's move can be undone.
                expect(unavailable(undoButton())).toBe(false);
                fireEvent.click(undoButton());
                expect(posx(11)).toBe(20);
                expect(posx(12)).toBe(savedElement.posx);
                expect(unavailable(undoButton())).toBe(true);
                expect(unavailable(redoButton())).toBe(false);

                // Redo still only concerns element 11.
                fireEvent.click(redoButton());
                expect(posx(11)).toBe(21);
                expect(posx(12)).toBe(savedElement.posx);
                expect(unavailable(redoButton())).toBe(true);
            });

            /**
             * The coordinates of an element as shown by the position fields, selecting the element if needed.
             *
             * @param id Element id.
             * @returns X and Y in mm.
             */
            function coordinates(id: number): number[] {
                posx(id);

                return [
                    Number(xInput().value),
                    Number(document.querySelector<HTMLInputElement>('input[data-axis="y"]')?.value),
                ];
            }

            it.each([
                {
                    fields: false as boolean | 'x' | 'y',
                    saved: [41, 61],
                    undos: [[41, 60], [40, 60]],
                    redos: [[41, 60], [41, 61]],
                },
                {fields: 'x' as const, saved: [55, 61], undos: [[55, 60]], redos: [[55, 61]]},
                {fields: 'y' as const, saved: [41, 70], undos: [[40, 70]], redos: [[41, 70]]},
                {fields: true, saved: [55, 70], undos: [], redos: []},
            ])(
                'keeps undo and redo for the coordinates an Edit element form with fields $fields did not save',
                async({fields, saved, undos, redos}) => {
                    mockModalSave({...savedElement, posx: 55, posy: 70}, fields);
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    fireEvent.keyDown(canvasNode(12), {key: 'ArrowRight'});
                    fireEvent.keyDown(canvasNode(12), {key: 'ArrowDown'});
                    await saveThroughModal(12);
                    expect(coordinates(12)).toEqual(saved);

                    // Undo only reverses what is still unsaved, and never changes a saved coordinate.
                    undos.forEach((expected) => {
                        fireEvent.click(undoButton());
                        expect(coordinates(12)).toEqual(expected);
                    });
                    expect(unavailable(undoButton())).toBe(true);
                    expect(unavailable(redoButton())).toBe(redos.length === 0);

                    redos.forEach((expected) => {
                        fireEvent.click(redoButton());
                        expect(coordinates(12)).toEqual(expected);
                    });
                    expect(unavailable(redoButton())).toBe(true);
                    expect(unavailable(undoButton())).toBe(undos.length === 0);
                },
            );

            it('drops the redo of an element once the Edit element form saved it', async() => {
                mockModalSave(savedElement);
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                nudge(12);
                fireEvent.click(undoButton());
                expect(unavailable(redoButton())).toBe(false);

                await saveThroughModal(12);

                expect(unavailable(redoButton())).toBe(true);
                expect(posx(12)).toBe(savedElement.posx);
            });

            describe('with a typed coordinate that has not been confirmed', () => {
                /**
                 * Types a value into the X field of an element and leaves it focused and unconfirmed, as when a
                 * browser does not move focus to a clicked button. Returns the blur handler so tests can show
                 * that no blur happened.
                 *
                 * @param id Element id.
                 * @param value Typed value.
                 * @returns Spy called if the field loses focus.
                 */
                function typeWithoutConfirming(id: number, value: string) {
                    if (listItem(id).getAttribute('aria-pressed') !== 'true') {
                        fireEvent.click(listItem(id));
                    }

                    xInput().focus();
                    const onBlur = jest.fn();
                    xInput().addEventListener('blur', onBlur);
                    fireEvent.change(xInput(), {target: {value}});

                    return onBlur;
                }

                it('commits a valid value as a move that Undo then reverses, so it can be redone', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    nudge(11);
                    const onBlur = typeWithoutConfirming(11, '50');

                    fireEvent.click(undoButton());

                    expect(onBlur).not.toHaveBeenCalled();
                    expect(posx(11)).toBe(21);
                    expect(unavailable(undoButton())).toBe(false);
                    expect(unavailable(redoButton())).toBe(false);

                    // Nothing was lost: the typed value is the move to redo, and the earlier nudge is still there.
                    fireEvent.click(redoButton());
                    expect(posx(11)).toBe(50);
                    fireEvent.click(undoButton());
                    fireEvent.click(undoButton());
                    expect(posx(11)).toBe(20);
                });

                it('commits a valid value when there was nothing else to undo', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    expect(unavailable(undoButton())).toBe(true);
                    typeWithoutConfirming(11, '50');

                    // Boost does not let a click reach a control with the disabled class, so it must be actionable.
                    expect(unavailable(undoButton())).toBe(false);
                    expect(undoButton()).not.toHaveClass('disabled');
                    fireEvent.click(undoButton());

                    expect(posx(11)).toBe(20);
                    expect(saveStatus()).toBe('');
                    expect(unavailable(redoButton())).toBe(false);
                    fireEvent.click(redoButton());
                    expect(posx(11)).toBe(50);
                });

                it('offers Undo for a rejected value with nothing to undo, and reports it when used', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    const onBlur = typeWithoutConfirming(11, '12.5');

                    expect(unavailable(undoButton())).toBe(false);
                    expect(undoButton()).not.toHaveClass('disabled');
                    fireEvent.click(undoButton());

                    expect(onBlur).not.toHaveBeenCalled();
                    expect(xInput()).toHaveAttribute('aria-invalid', 'true');
                    expect(xInput()).toHaveFocus();
                    expect(screen.getByRole('status')).toHaveTextContent('Enter a whole number of millimetres.');
                    expect(canvasNode(11).style.left).toBe(`${20 * 3.779527559055}px`);

                    // Once the value is discarded there is nothing to undo again.
                    fireEvent.keyDown(xInput(), {key: 'Escape'});
                    expect(unavailable(undoButton())).toBe(true);
                    expect(undoButton()).toHaveClass('disabled');
                });

                it('commits a valid value on Redo, which ends the redo chain like any new move', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    nudge(11);
                    fireEvent.click(undoButton());
                    expect(unavailable(redoButton())).toBe(false);
                    const onBlur = typeWithoutConfirming(11, '50');

                    fireEvent.click(redoButton());

                    expect(onBlur).not.toHaveBeenCalled();
                    expect(posx(11)).toBe(50);
                    expect(unavailable(redoButton())).toBe(true);
                    expect(saveStatus()).toBe('Unsaved changes');
                    fireEvent.click(undoButton());
                    expect(posx(11)).toBe(20);
                });

                it('commits a valid value before a shortcut used while focus is outside the field', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    nudge(11);
                    typeWithoutConfirming(11, '50');

                    expect(pressKey({key: 'z', ctrlKey: true})).toBe(false);
                    expect(posx(11)).toBe(21);
                    expect(pressKey({key: 'z', ctrlKey: true, shiftKey: true})).toBe(false);
                    expect(posx(11)).toBe(50);
                });

                it.each([
                    ['Undo', undoButton],
                    ['Redo', redoButton],
                ])('does not run %s while a typed value is rejected, and reports it as blur would', async(name, button) => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    nudge(11);
                    nudge(11);
                    fireEvent.click(undoButton());
                    const left = canvasNode(11).style.left;
                    const onBlur = typeWithoutConfirming(11, '12.5');

                    fireEvent.click(button());

                    expect(onBlur).not.toHaveBeenCalled();
                    expect(canvasNode(11).style.left).toBe(left);
                    expect(xInput().value).toBe('12.5');
                    expect(xInput()).toHaveAttribute('aria-invalid', 'true');
                    expect(xInput()).toHaveFocus();
                    expect(screen.getByRole('status')).toHaveTextContent('Enter a whole number of millimetres.');
                    // Both stacks are untouched, so nothing was undone or redone behind the message.
                    expect(unavailable(undoButton())).toBe(false);
                    expect(unavailable(redoButton())).toBe(false);

                    // Discarding the rejected value makes both work again.
                    fireEvent.keyDown(xInput(), {key: 'Escape'});
                    fireEvent.click(button());
                    expect(posx(11)).toBe(name === 'Undo' ? 20 : 22);
                });

                it('applies a valid value typed next to a rejected one before reporting it, like leaving that field', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    nudge(11);
                    fireEvent.click(undoButton());
                    typeWithoutConfirming(11, '12.5');
                    fireEvent.blur(xInput());
                    const yInput = document.querySelector<HTMLInputElement>('input[data-axis="y"]') as HTMLInputElement;
                    yInput.focus();
                    fireEvent.change(yInput, {target: {value: '50'}});
                    expect(unavailable(redoButton())).toBe(false);

                    fireEvent.click(redoButton());

                    // Focusing the rejected X field blurred Y, which committed it as a move and ended the redo chain.
                    expect(canvasNode(11).style.top).toBe(`${50 * 3.779527559055}px`);
                    expect(unavailable(redoButton())).toBe(true);
                    expect(xInput()).toHaveAttribute('aria-invalid', 'true');
                    expect(xInput()).toHaveFocus();
                    expect(xInput().value).toBe('12.5');
                    expect(canvasNode(11).style.left).toBe(`${20 * 3.779527559055}px`);
                });

                it('leaves Ctrl and Cmd+Z, Shift+Z and Y to the field, without applying the value or undoing', async() => {
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    nudge(11);
                    typeWithoutConfirming(11, '50');

                    [
                        {key: 'z', ctrlKey: true},
                        {key: 'z', metaKey: true},
                        {key: 'z', ctrlKey: true, shiftKey: true},
                        {key: 'z', metaKey: true, shiftKey: true},
                        {key: 'y', ctrlKey: true},
                    ].forEach((init) => {
                        expect(pressKey(init, xInput())).toBe(true);
                    });

                    expect(xInput().value).toBe('50');
                    expect(canvasNode(11).style.left).toBe(`${21 * 3.779527559055}px`);
                    expect(unavailable(undoButton())).toBe(false);
                    expect(unavailable(redoButton())).toBe(true);
                });
            });
        });
    });

    describe('element selection and elements panel', () => {
        const overlappingProps: RearrangeProps = {
            ...baseProps,
            elements: [
                {
                    id: 21,
                    name: 'Background image',
                    posx: 0,
                    posy: 0,
                    width: 210,
                    refpoint: 0,
                    alignment: 'L',
                    html: '<span class="preview">Background</span>',
                },
                {
                    id: 22,
                    name: '',
                    posx: 0,
                    posy: 0,
                    width: 1,
                    refpoint: 1,
                    alignment: 'L',
                    html: '',
                },
                {
                    id: 23,
                    name: 'Covered text',
                    posx: 0,
                    posy: 0,
                    width: null,
                    refpoint: 2,
                    alignment: 'R',
                    html: '<span class="preview">Covered</span>',
                },
            ],
        };

        it('lists the page elements in existing sequence with fallback names', async() => {
            render(<Rearrange {...overlappingProps} />);
            const list = await screen.findByRole('list');

            await waitFor(() => {
                const names = Array.from(list.querySelectorAll('button')).map((button) => button.textContent);
                expect(names).toEqual(['Background image', 'Element', 'Covered text']);
            });
            expect(screen.getByRole('heading', {name: 'Elements'})).toBeInTheDocument();
            expect(screen.getByText('No element selected.')).toBeInTheDocument();
        });

        it('shows an empty state when the page has no elements', async() => {
            render(<Rearrange {...baseProps} elements={[]} />);

            expect(await screen.findByText('There are no elements on this page.')).toBeInTheDocument();
            expect(screen.queryByRole('list')).not.toBeInTheDocument();
            expect(screen.getByRole('button', {name: 'Edit element'})).toBeDisabled();
        });

        it('selects every element from the list, including background, tiny, unnamed and covered ones', async() => {
            render(<Rearrange {...overlappingProps} />);
            await screen.findByRole('list');

            for (const id of [21, 22, 23]) {
                fireEvent.click(listItem(id));

                expect(listItem(id)).toHaveAttribute('aria-pressed', 'true');
                expect(canvasNode(id)).toHaveClass('is-selected');
                expect(canvasNode(id)).toHaveAttribute('aria-pressed', 'true');
                expect(document.querySelectorAll('#pdf .element.is-selected')).toHaveLength(1);
                expect(document.querySelectorAll('.rearrange-elements-item.is-selected')).toHaveLength(1);
            }
            expect(screen.getByText('Selected element: Covered text')).toBeInTheDocument();
        });

        it('keeps the list in sync when an element is selected on the canvas', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            fireEvent.click(canvasNode(12));

            expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
            expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
            expect(screen.getByText('Selected element: Student name')).toBeInTheDocument();

            fireEvent.keyDown(canvasNode(11), {key: 'Enter'});

            expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
            expect(canvasNode(12)).not.toHaveClass('is-selected');
        });

        it('deselects from the list, with Escape and by clicking empty page space', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            fireEvent.click(listItem(11));
            expect(editButton()).not.toBeDisabled();
            fireEvent.click(listItem(11));
            expect(canvasNode(11)).not.toHaveClass('is-selected');
            expect(editButton()).toBeDisabled();

            fireEvent.click(canvasNode(11));
            fireEvent.keyDown(canvasNode(11), {key: 'Escape'});
            expect(canvasNode(11)).not.toHaveClass('is-selected');

            fireEvent.click(listItem(12));
            fireEvent.keyDown(listItem(12), {key: 'Escape'});
            expect(listItem(12)).toHaveAttribute('aria-pressed', 'false');

            fireEvent.click(canvasNode(12));
            fireEvent.click(document.getElementById('pdf') as HTMLElement);
            expect(canvasNode(12)).not.toHaveClass('is-selected');
            expect(screen.getByText('No element selected.')).toBeInTheDocument();
        });

        it('does not move, reorder or save elements when selecting and deselecting', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            const fetchOne = jest.spyOn(Ajax, 'fetchOne');
            render(<Rearrange {...overlappingProps} />);
            await screen.findByRole('list');
            const order = canvasOrder();
            const positions = order.map((id) => {
                const node = document.getElementById(id) as HTMLElement;
                return [node.style.left, node.style.top, node.style.zIndex];
            });

            fireEvent.click(listItem(23));
            fireEvent.click(canvasNode(21));
            fireEvent.click(listItem(21));

            expect(canvasOrder()).toEqual(order);
            expect(canvasOrder()).toEqual(['element-21', 'element-22', 'element-23']);
            expect(order.map((id) => {
                const node = document.getElementById(id) as HTMLElement;
                return [node.style.left, node.style.top, node.style.zIndex];
            })).toEqual(positions);
            expect(savePositions).not.toHaveBeenCalled();
            expect(fetchOne).not.toHaveBeenCalled();
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        });

        it('scrolls a preview into view only when the viewport or canvas container hides it', async() => {
            const scrollIntoView = jest.fn();
            HTMLElement.prototype.scrollIntoView = scrollIntoView;
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.change(screen.getByRole('combobox', {name: 'Zoom level'}), {target: {value: '1'}});
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            jest.spyOn(wrap, 'getBoundingClientRect').mockReturnValue({
                top: 0,
                bottom: 500,
                left: 0,
                right: 300,
            } as DOMRect);
            const rect = jest.spyOn(canvasNode(11), 'getBoundingClientRect');
            const selectFromList = (edges: {top: number; bottom: number; left: number; right: number}) => {
                rect.mockReturnValue(edges as DOMRect);
                fireEvent.click(listItem(11));
                // Deselect again, which must never scroll.
                fireEvent.click(listItem(11));
            };

            // Fully visible in the viewport and the container.
            selectFromList({top: 10, bottom: 30, left: 10, right: 60});
            // Larger than the container but already overlapping it, like a background image.
            selectFromList({top: 0, bottom: 1200, left: 0, right: 800});
            expect(scrollIntoView).not.toHaveBeenCalled();

            // Inside the viewport but scrolled out of the horizontally scrollable canvas.
            selectFromList({top: 10, bottom: 30, left: 400, right: 450});
            expect(scrollIntoView).toHaveBeenCalledTimes(1);
            expect(scrollIntoView).toHaveBeenCalledWith({block: 'nearest', inline: 'nearest'});

            // Below the viewport.
            selectFromList({top: window.innerHeight + 100, bottom: window.innerHeight + 120, left: 10, right: 60});
            expect(scrollIntoView).toHaveBeenCalledTimes(2);

            Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
        });

        it('does not scroll the canvas to an element beyond the page in Fit to page, so the whole page stays in view', async() => {
            const scrollIntoView = jest.fn();
            HTMLElement.prototype.scrollIntoView = scrollIntoView;
            render(<Rearrange {...baseProps} elements={[{...baseProps.elements[0], posy: 400}, baseProps.elements[1]]} />);
            await screen.findByRole('list');
            const mode = screen.getByRole('combobox', {name: 'Zoom level'});
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            jest.spyOn(wrap, 'getBoundingClientRect').mockReturnValue({top: 0, bottom: 500, left: 0, right: 300} as DOMRect);
            // An element placed below the page, outside the canvas.
            jest.spyOn(canvasNode(11), 'getBoundingClientRect').mockReturnValue(
                {top: 700, bottom: 720, left: 10, right: 60} as DOMRect,
            );
            expect(mode).toHaveValue('page');

            fireEvent.click(listItem(11));
            expect(scrollIntoView).not.toHaveBeenCalled();
            expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
            expect(canvasNode(11)).toHaveClass('is-selected');
            expect(wrap.scrollTop).toBe(0);
            fireEvent.click(listItem(11));

            // Other zoom modes still reveal an element the canvas hides.
            fireEvent.change(mode, {target: {value: 'width'}});
            fireEvent.click(listItem(11));
            expect(scrollIntoView).toHaveBeenCalledTimes(1);

            Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
        });

        it('still scrolls the browser window to an on-page element below the fold in Fit to page', async() => {
            const scrollIntoView = jest.fn();
            HTMLElement.prototype.scrollIntoView = scrollIntoView;
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            expect(screen.getByRole('combobox', {name: 'Zoom level'})).toHaveValue('page');
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            // The canvas shows the whole page, but the browser window ends above the element.
            jest.spyOn(wrap, 'getBoundingClientRect').mockReturnValue(
                {top: 0, bottom: window.innerHeight + 500, left: 0, right: 300} as DOMRect,
            );
            jest.spyOn(canvasNode(11), 'getBoundingClientRect').mockReturnValue(
                {top: window.innerHeight + 100, bottom: window.innerHeight + 120, left: 10, right: 60} as DOMRect,
            );

            fireEvent.click(listItem(11));

            expect(scrollIntoView).toHaveBeenCalledTimes(1);
            expect(scrollIntoView).toHaveBeenCalledWith({block: 'nearest', inline: 'nearest'});
            expect(canvasNode(11)).toHaveClass('is-selected');

            // The canvas itself is brought back to its origin if the browser panned it.
            Object.defineProperty(wrap, 'scrollTop', {value: 90, writable: true, configurable: true});
            fireEvent.scroll(wrap);
            expect(wrap.scrollTop).toBe(0);

            Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
        });

        it('selects an element when it is dragged or nudged, keeping the list and Edit action in sync', async() => {
            HTMLElement.prototype.setPointerCapture = jest.fn();
            HTMLElement.prototype.releasePointerCapture = jest.fn();
            HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

            act(() => {
                canvasNode(12).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                canvasNode(12).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 90, clientY: 40}));
            });
            expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
            expect(editButton()).not.toBeDisabled();
            act(() => {
                canvasNode(12).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 90, clientY: 40}));
            });
            expect(canvasNode(12)).toHaveClass('is-selected');

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
            expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
            expect(listItem(12)).toHaveAttribute('aria-pressed', 'false');
            expect(screen.getByText('Selected element: Title text')).toBeInTheDocument();
        });

        it('draws the selection indicator above overlapping elements without reordering them', async() => {
            render(<Rearrange {...overlappingProps} />);
            await screen.findByRole('list');
            const pdf = document.querySelector('#pdf') as HTMLElement;

            fireEvent.click(listItem(21));

            const layer = pdf.lastElementChild as HTMLElement;
            expect(layer).toHaveClass('rearrange-selection-layer');
            expect(layer).toHaveAttribute('aria-hidden', 'true');
            const indicators = layer.querySelectorAll('.rearrange-selection-indicator');
            expect(indicators).toHaveLength(1);
            expect(indicators[0]).toHaveAttribute('data-elementid', '21');
            expect((indicators[0] as HTMLElement).style.left).toBe(canvasNode(21).style.left);
            expect(canvasOrder()).toEqual(['element-21', 'element-22', 'element-23']);

            fireEvent.click(listItem(23));
            expect(layer.querySelector('.rearrange-selection-indicator')).toHaveClass('refpoint-right');

            fireEvent.click(listItem(23));
            expect(layer.querySelector('.rearrange-selection-indicator')).toBeNull();
        });

        it('opens the existing edit modal only from the Edit element action', async() => {
            const fetchOne = jest.spyOn(Ajax, 'fetchOne').mockResolvedValue({
                html: '<form id="editelementform"><button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            expect(editButton()).toBeDisabled();
            expect(editButton()).toHaveAccessibleDescription('No element selected.');

            fireEvent.click(canvasNode(12));
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expect(editButton()).toHaveAccessibleDescription('Selected element: Student name');

            const button = editButton();
            button.focus();
            await act(async() => {
                fireEvent.click(button);
            });

            expect(await screen.findByRole('dialog')).toBeInTheDocument();
            expect(fetchOne).toHaveBeenCalledWith(expect.objectContaining({
                methodname: 'core_get_fragment',
                args: expect.objectContaining({
                    args: expect.arrayContaining([expect.objectContaining({name: 'elementid', value: '12'})]),
                }),
            }));

            await act(async() => {
                fireEvent.click(await screen.findByRole('button', {name: 'Close'}));
            });

            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expect(button).toHaveFocus();
            expect(canvasNode(12)).toHaveClass('is-selected');
        });
    });

    describe('position inspector', () => {
        const strings: Record<string, string> = {
            position: 'Position',
            positionxmm: 'X (mm)',
            positionymm: 'Y (mm)',
            positionreftopleft: 'Measured to the top-left corner of the element.',
            positionreftopcenter: 'Measured to the centre of the top edge of the element.',
            positionreftopright: 'Measured to the top-right corner of the element.',
            positionconstrained: 'The position was limited to keep the element within the page margins.',
            positioninvalid: 'Enter a whole number of millimetres.',
            positionoutofbounds: 'This element extends beyond the page margins.',
            positionnoselection: 'Select an element to set its position.',
        };

        let measure: jest.SpyInstance;

        beforeEach(() => {
            Object.entries(strings).forEach(([key, value]) => mockString(key, 'mod_customcert', value));
            HTMLElement.prototype.setPointerCapture = jest.fn();
            HTMLElement.prototype.releasePointerCapture = jest.fn();
            HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);
            // Every element preview measures 100px by 20px.
            measure = jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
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

        afterEach(() => {
            measure.mockRestore();
        });

        /**
         * Returns an inspector coordinate input.
         *
         * @param name Accessible name.
         * @returns Input element.
         */
        function coordinate(name: 'X (mm)' | 'Y (mm)'): HTMLInputElement {
            return screen.getByRole('spinbutton', {name}) as HTMLInputElement;
        }

        /**
         * Types a value into a coordinate input and commits it with Enter.
         *
         * @param name Accessible name.
         * @param value Typed value.
         */
        function typeCoordinate(name: 'X (mm)' | 'Y (mm)', value: string) {
            const input = coordinate(name);
            fireEvent.change(input, {target: {value}});
            fireEvent.keyDown(input, {key: 'Enter'});
        }

        it('shows the selected element coordinates and reference point meaning', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            expect(coordinate('X (mm)')).toBeDisabled();
            expect(coordinate('Y (mm)')).toBeDisabled();
            expect(coordinate('X (mm)').value).toBe('');
            expect(await screen.findByText(strings.positionnoselection)).toBeInTheDocument();

            fireEvent.click(listItem(11));
            expect(screen.getByRole('heading', {name: 'Position'})).toBeInTheDocument();
            expect(coordinate('X (mm)')).toBeEnabled();
            expect(screen.queryByText(strings.positionnoselection)).not.toBeInTheDocument();
            expect(coordinate('X (mm)').value).toBe('20');
            expect(coordinate('Y (mm)').value).toBe('30');
            await waitFor(() => {
                expect(coordinate('X (mm)')).toHaveAccessibleDescription(expect.stringContaining(strings.positionreftopleft));
            });

            fireEvent.click(listItem(12));
            expect(coordinate('X (mm)').value).toBe('40');
            expect(coordinate('Y (mm)').value).toBe('60');
            await waitFor(() => {
                expect(coordinate('X (mm)')).toHaveAccessibleDescription(expect.stringContaining(strings.positionreftopcenter));
            });

            fireEvent.click(listItem(12));
            expect(coordinate('X (mm)')).toBeDisabled();
            expect(coordinate('X (mm)').value).toBe('');
            expect(screen.getByText(strings.positionnoselection)).toBeInTheDocument();
        });

        it('moves the element from typed coordinates and saves them', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            expectRedirect({url: baseProps.editurl});
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const before = canvasNode(11).style.left;

            typeCoordinate('X (mm)', '50');
            const input = coordinate('Y (mm)');
            fireEvent.change(input, {target: {value: '70'}});
            fireEvent.blur(input);

            expect(coordinate('X (mm)').value).toBe('50');
            expect(coordinate('Y (mm)').value).toBe('70');
            expect(canvasNode(11).style.left).not.toBe(before);
            expect(screen.getByRole('status')).toBeEmptyDOMElement();

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 50, posy: 70}),
            ]));
        });

        it('rejects invalid input with visible feedback and keeps the element in place', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const left = canvasNode(11).style.left;

            typeCoordinate('X (mm)', '12.5');

            // The rejected value stays in its field so it can be corrected.
            expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);
            expect(coordinate('X (mm)')).toHaveAttribute('aria-invalid', 'true');
            expect(coordinate('Y (mm)')).not.toHaveAttribute('aria-invalid');
            expect(coordinate('X (mm)').value).toBe('12.5');
            expect(canvasNode(11).style.left).toBe(left);

            fireEvent.blur(coordinate('X (mm)'));
            expect(coordinate('X (mm)').value).toBe('12.5');
            expect(canvasNode(11).style.left).toBe(left);

            typeCoordinate('X (mm)', '21');
            expect(screen.getByRole('status')).toBeEmptyDOMElement();
            expect(coordinate('X (mm)')).not.toHaveAttribute('aria-invalid');
        });

        it('clears the error when a rejected value is corrected back to the current value or discarded', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));

            typeCoordinate('Y (mm)', '1e3');
            expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);
            typeCoordinate('Y (mm)', '30');
            expect(screen.getByRole('status')).toBeEmptyDOMElement();
            expect(coordinate('Y (mm)')).not.toHaveAttribute('aria-invalid');
            expect(coordinate('Y (mm)').value).toBe('30');

            typeCoordinate('X (mm)', '1.5');
            expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);
            fireEvent.keyDown(coordinate('X (mm)'), {key: 'Escape'});
            expect(screen.getByRole('status')).toBeEmptyDOMElement();
            expect(coordinate('X (mm)')).not.toHaveAttribute('aria-invalid');
            expect(coordinate('X (mm)').value).toBe('20');
            expect(coordinate('Y (mm)').value).toBe('30');
        });

        it('drops the error for a discarded rejected value when the element is selected again', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            typeCoordinate('X (mm)', '12.5');
            expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);

            fireEvent.click(listItem(11));
            expect(coordinate('X (mm)')).toBeDisabled();
            fireEvent.click(listItem(11));

            expect(coordinate('X (mm)').value).toBe('20');
            expect(screen.getByRole('status')).toBeEmptyDOMElement();
            expect(coordinate('X (mm)')).not.toHaveAttribute('aria-invalid');

            // Selecting another element and coming back behaves the same.
            typeCoordinate('Y (mm)', 'x');
            fireEvent.click(listItem(12));
            fireEvent.click(listItem(11));
            expect(screen.getByRole('status')).toBeEmptyDOMElement();
        });

        describe('unconfirmed typed values when a button is used', () => {
            // Values are typed without Enter or blur, as in browsers where clicking a button does not move focus.
            it.each([
                ['Save and close', true],
                ['Save and continue', false],
            ])('%s saves the typed position', async(button, closes) => {
                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                if (closes) {
                    expectRedirect({url: baseProps.editurl});
                }

                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(12));
                fireEvent.change(coordinate('X (mm)'), {target: {value: '70'}});
                fireEvent.change(coordinate('Y (mm)'), {target: {value: '80'}});

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: button}));
                });

                expect(savePositions).toHaveBeenCalledWith(7, [
                    {id: 11, posx: 20, posy: 30},
                    {id: 12, posx: 70, posy: 80},
                ]);
            });

            it('saves the constrained position when the typed value is beyond the margins', async() => {
                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                expectRedirect({url: baseProps.editurl});
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));
                fireEvent.change(coordinate('X (mm)'), {target: {value: '1000'}});

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
                });

                expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                    expect.objectContaining({id: 11, posx: 173, posy: 30}),
                ]));
            });

            it.each(['Save and close', 'Save and continue', 'Edit element'])(
                '%s is blocked with visible feedback when a typed value is invalid',
                async(button) => {
                    const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                    const fetchOne = jest.spyOn(Ajax, 'fetchOne');
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    fireEvent.click(listItem(11));
                    fireEvent.change(coordinate('X (mm)'), {target: {value: '30'}});
                    fireEvent.change(coordinate('Y (mm)'), {target: {value: '-'}});

                    await act(async() => {
                        fireEvent.click(screen.getByRole('button', {name: button}));
                    });

                    expect(savePositions).not.toHaveBeenCalled();
                    expect(fetchOne).not.toHaveBeenCalled();
                    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
                    expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);
                    expect(coordinate('Y (mm)')).toHaveAttribute('aria-invalid', 'true');
                    expect(coordinate('Y (mm)')).toHaveFocus();
                    // Nothing is applied while any typed value is rejected.
                    expect(coordinate('X (mm)').value).toBe('30');
                    expect(canvasNode(11).style.left).toBe(`${20 * 3.779527559055}px`);
                },
            );

            it.each(['Save and close', 'Save and continue', 'Edit element'])(
                '%s is blocked by a rejected X after a valid Y is committed by blur',
                async(button) => {
                    const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                    const fetchOne = jest.spyOn(Ajax, 'fetchOne');
                    render(<Rearrange {...baseProps} />);
                    await screen.findByRole('list');
                    fireEvent.click(listItem(11));

                    // Blur fires before the click, as in browsers that move focus to the button.
                    fireEvent.change(coordinate('X (mm)'), {target: {value: '12.5'}});
                    fireEvent.blur(coordinate('X (mm)'));
                    fireEvent.change(coordinate('Y (mm)'), {target: {value: '40'}});
                    fireEvent.blur(coordinate('Y (mm)'));

                    expect(coordinate('Y (mm)').value).toBe('40');
                    expect(coordinate('X (mm)').value).toBe('12.5');
                    expect(coordinate('X (mm)')).toHaveAttribute('aria-invalid', 'true');
                    expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);

                    await act(async() => {
                        fireEvent.click(screen.getByRole('button', {name: button}));
                    });

                    expect(savePositions).not.toHaveBeenCalled();
                    expect(fetchOne).not.toHaveBeenCalled();
                    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
                    expect(screen.getByRole('status')).toHaveTextContent(strings.positioninvalid);
                    expect(coordinate('X (mm)')).toHaveAttribute('aria-invalid', 'true');
                    expect(coordinate('X (mm)')).toHaveFocus();
                    expect(coordinate('X (mm)').value).toBe('12.5');
                },
            );

            it('Save and continue keeps the editor open with the saved name, while Save closes it', async() => {
                let loads = 0;
                const fetchOne = jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
                    if (request.methodname === 'core_get_fragment') {
                        loads++;
                        // The reloaded form offers the image uploaded and saved before it was reloaded.
                        const uploaded = loads > 1 ? '<option value="9">logo.png</option>' : '';
                        return {
                            html: '<form id="editelementform"><input type="hidden" name="name" value="Renamed" />'
                                + `<select id="id_fileid"><option value="0">None</option>${uploaded}</select>`
                                + '<button type="submit" id="id_savechanges">Save</button>'
                                + '<button type="submit" id="id_saveandcontinue">Save and continue</button></form>',
                            javascript: '',
                        };
                    }
                    if (request.methodname === 'mod_customcert_save_element') {
                        return {id: 12, name: 'Renamed', posx: 40, posy: 60, width: 50, refpoint: 1, alignment: 'C', html: '<span>Renamed</span>'};
                    }
                    throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
                });
                const fragmentLoads = () => fetchOne.mock.calls.filter(([request]) => request.methodname === 'core_get_fragment').length;
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(12));
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
                });

                const dialog = await screen.findByRole('dialog');
                const saveAndContinue = await within(dialog).findByRole('button', {name: 'Save and continue'});
                expect(within(dialog).queryByRole('option', {name: 'logo.png'})).toBeNull();
                await act(async() => {
                    fireEvent.click(saveAndContinue);
                });
                await waitFor(() => {
                    expect(fragmentLoads()).toBe(2);
                });

                expect(screen.getByRole('dialog')).toBeInTheDocument();
                expect(await within(screen.getByRole('dialog')).findByRole('option', {name: 'logo.png'})).toBeInTheDocument();
                expect(listItem(12)).toHaveTextContent('Renamed');

                const save = await within(screen.getByRole('dialog')).findByRole('button', {name: 'Save'});
                await act(async() => {
                    fireEvent.click(save);
                });
                await waitFor(() => {
                    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
                });
            });

            it('Edit element opens the form with the typed position', async() => {
                jest.spyOn(Ajax, 'fetchOne').mockResolvedValue({
                    html: '<form id="editelementform"><input id="id_posx" value="40"><input id="id_posy" value="60">'
                        + '<button type="submit" id="id_savechanges">Save</button></form>',
                    javascript: '',
                });
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(12));
                fireEvent.change(coordinate('Y (mm)'), {target: {value: '90'}});

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
                });

                const dialog = await screen.findByRole('dialog');
                await waitFor(() => {
                    expect(dialog.querySelector<HTMLInputElement>('#id_posy')?.value).toBe('90');
                });
                expect(dialog.querySelector<HTMLInputElement>('#id_posx')?.value).toBe('40');
            });
        });

        it('keeps the inspector in the layout, between the elements list and the canvas, as selection changes', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const panel = document.querySelector('.rearrange-elements-panel') as HTMLElement;
            const canvasColumn = document.querySelector('.rearrange-canvas-column') as HTMLElement;
            const inspector = () => screen.getByRole('heading', {name: 'Position'}).closest('section') as HTMLElement;
            const before = inspector();

            expect(before.previousElementSibling).toBe(panel);
            expect(before.nextElementSibling).toBe(canvasColumn);

            fireEvent.click(canvasNode(11));
            expect(inspector().previousElementSibling).toBe(panel);
            expect(inspector().nextElementSibling).toBe(canvasColumn);

            fireEvent.click(document.getElementById('pdf') as HTMLElement);
            expect(inspector().previousElementSibling).toBe(panel);
            expect(inspector().nextElementSibling).toBe(canvasColumn);
        });

        it('reaches the inspector after the elements list and before the canvas in tab order, without positive tabindex', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));

            const workspace = document.querySelector('.rearrange-workspace') as HTMLElement;
            const order = Array.from(workspace.querySelectorAll<HTMLElement>('button, input, [tabindex]'));
            const position = (node: HTMLElement) => order.indexOf(node);

            expect(position(listItem(12))).toBeLessThan(position(coordinate('X (mm)')));
            expect(position(coordinate('X (mm)'))).toBeLessThan(position(coordinate('Y (mm)')));
            expect(position(coordinate('Y (mm)'))).toBeLessThan(position(editButton()));
            expect(position(editButton())).toBeLessThan(position(canvasNode(11)));
            expect(order.every(node => node.tabIndex <= 0)).toBe(true);
        });

        it('leaves the canvas markup and styles untouched as the inspector appears, changes and goes', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const pdf = document.getElementById('pdf') as HTMLElement;
            const sizer = pdf.parentElement as HTMLElement;
            const canvasStyles = () => [sizer.style.cssText, pdf.style.cssText];
            const before = canvasStyles();

            fireEvent.click(canvasNode(11));
            expect(canvasStyles()).toEqual(before);

            // A rejected value shows a message in the inspector, changing its height.
            fireEvent.change(coordinate('X (mm)'), {target: {value: 'abc'}});
            fireEvent.keyDown(coordinate('X (mm)'), {key: 'Enter'});
            expect(coordinate('X (mm)')).toHaveAttribute('aria-invalid', 'true');
            expect(canvasStyles()).toEqual(before);

            fireEvent.keyDown(coordinate('X (mm)'), {key: 'Escape'});
            fireEvent.click(pdf);
            expect(coordinate('X (mm)')).toBeDisabled();
            expect(canvasStyles()).toEqual(before);
        });

        it('restores the current value on Escape without moving the element', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const input = coordinate('Y (mm)');

            fireEvent.change(input, {target: {value: '99'}});
            fireEvent.keyDown(input, {key: 'Escape'});
            fireEvent.blur(input);

            expect(input.value).toBe('30');
            expect(canvasNode(11)).toHaveClass('is-selected');
        });

        it.each([
            [0, 173],
            [1, 186],
            [2, 200],
        ])('constrains typed, nudged and dragged positions identically for refpoint %i', async(refpoint, maxx) => {
            const props = {
                ...baseProps,
                elements: [{...baseProps.elements[0], refpoint, posx: 100, posy: 100}],
            };
            render(<Rearrange {...props} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));

            typeCoordinate('X (mm)', '1000');
            expect(coordinate('X (mm)').value).toBe(String(maxx));
            expect(screen.getByRole('status')).toHaveTextContent(strings.positionconstrained);

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            expect(coordinate('X (mm)').value).toBe(String(maxx));
            expect(screen.getByRole('status')).toHaveTextContent(strings.positionconstrained);

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowLeft'});
            expect(coordinate('X (mm)').value).toBe(String(maxx - 1));
            expect(screen.getByRole('status')).toBeEmptyDOMElement();

            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};
            act(() => {
                canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 3000, clientY: 10}));
            });
            expect(coordinate('X (mm)').value).toBe(String(maxx));
            expect(screen.getByRole('status')).toHaveTextContent(strings.positionconstrained);
        });

        it('commits an unconfirmed typed value when the element is pressed, and drags from there', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            expectRedirect({url: baseProps.editurl});
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const input = coordinate('X (mm)');
            input.focus();
            fireEvent.change(input, {target: {value: '50'}});
            const node = canvasNode(11);
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

            // The press moves focus to the element, which commits the typed value before the drag begins.
            act(() => {
                node.dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
            });
            expect(node).toHaveFocus();
            expect(input.value).toBe('50');
            act(() => {
                // About 10 mm right and 5 mm down.
                node.dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
            });
            expect(input.value).toBe('60');
            expect(coordinate('Y (mm)').value).toBe('35');

            act(() => {
                node.dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
            });
            fireEvent.blur(input);

            expect(input.value).toBe('60');
            expect(coordinate('Y (mm)').value).toBe('35');
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 60, posy: 35}),
            ]));
        });

        it('discards an unconfirmed typed value when the element is nudged', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const input = coordinate('Y (mm)');
            fireEvent.change(input, {target: {value: '90'}});

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            expect(input.value).toBe('30');
            fireEvent.blur(input);

            expect(coordinate('X (mm)').value).toBe('21');
            expect(input.value).toBe('30');
        });

        it('shows live coordinates while dragging and restores them when the drag is cancelled', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const node = canvasNode(11);
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

            act(() => {
                node.dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                // About 10 mm right and 5 mm down.
                node.dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
            });
            expect(coordinate('X (mm)').value).toBe('30');
            expect(coordinate('Y (mm)').value).toBe('35');

            act(() => {
                node.dispatchEvent(new MouseEvent('pointercancel', pointer));
            });
            expect(coordinate('X (mm)').value).toBe('20');
            expect(coordinate('Y (mm)').value).toBe('30');
        });

        it('explains an out-of-bounds element without moving it on load or selection', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            expectRedirect({url: baseProps.editurl});
            const props = {
                ...baseProps,
                elements: [{...baseProps.elements[0], posx: 2, posy: 295}],
            };
            render(<Rearrange {...props} />);
            await screen.findByRole('list');
            const {left, top} = canvasNode(11).style;

            fireEvent.click(canvasNode(11));
            fireEvent.click(listItem(11));
            fireEvent.click(listItem(11));

            expect(screen.getByRole('status')).toHaveTextContent(strings.positionoutofbounds);
            expect(coordinate('X (mm)').value).toBe('2');
            expect(coordinate('Y (mm)').value).toBe('295');
            expect(canvasNode(11).style.left).toBe(left);
            expect(canvasNode(11).style.top).toBe(top);

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, [{id: 11, posx: 2, posy: 295}]);
        });

        describe('keyboard nudging', () => {
            /**
             * Presses a key where focus is, returning false when the editor prevented the browser default.
             *
             * @param init Key event details.
             * @param target Where focus is; the page itself by default.
             * @returns False when the default was prevented.
             */
            function press(init: KeyboardEventInit, target: Element = document.body): boolean {
                return fireEvent.keyDown(target, init);
            }

            /**
             * The coordinates of an element, selecting it from the list if needed.
             *
             * @param id Element id.
             * @returns X and Y in mm.
             */
            function position(id: number): number[] {
                if (listItem(id).getAttribute('aria-pressed') !== 'true') {
                    fireEvent.click(listItem(id));
                }

                return [Number(coordinate('X (mm)').value), Number(coordinate('Y (mm)').value)];
            }

            /**
             * Adds an element to the page outside the editor, as a Moodle modal or the site navigation is.
             *
             * @param tag Tag name.
             * @param parent Where to add it.
             * @returns The element.
             */
            function addOutside<T extends HTMLElement>(tag: string, parent: HTMLElement = document.body): T {
                const node = document.createElement(tag) as T;
                parent.appendChild(node);
                cleanupNodes.push(node);

                return node;
            }

            const cleanupNodes: HTMLElement[] = [];

            afterEach(() => {
                cleanupNodes.splice(0).forEach(node => {
                    node.remove();
                });
            });

            it('moves the element selected on the canvas when focus is not on it', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(canvasNode(11));

                // Focus stays on the page, or on the canvas, as a click that does not focus the element leaves it.
                expect(press({key: 'ArrowRight'})).toBe(false);
                expect(press({key: 'ArrowDown'}, document.querySelector('.rearrange-canvas-wrap') as Element)).toBe(false);
                expect(press({key: 'ArrowDown'}, document.getElementById('pdf') as Element)).toBe(false);
                expect(press({key: 'ArrowUp'})).toBe(false);

                expect(position(11)).toEqual([21, 31]);
                expect(position(12)).toEqual([40, 60]);
            });

            it('moves the element selected from the Elements list, whether focus is on the list or the page', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(12));

                expect(press({key: 'ArrowLeft'}, listItem(12))).toBe(false);
                expect(press({key: 'ArrowDown'}, listItem(11))).toBe(false);
                expect(press({key: 'ArrowDown'})).toBe(false);

                expect(position(12)).toEqual([39, 62]);
                expect(position(11)).toEqual([20, 30]);
            });

            const opposite: Record<string, string> = {
                ArrowRight: 'ArrowLeft',
                ArrowLeft: 'ArrowRight',
                ArrowDown: 'ArrowUp',
                ArrowUp: 'ArrowDown',
            };

            it.each([
                ['ArrowRight', [105, 100]],
                ['ArrowLeft', [95, 100]],
                ['ArrowDown', [100, 105]],
                ['ArrowUp', [100, 95]],
            ])('moves 5 mm with Shift and %s, and 1 mm without it, for each reference point', async(key, shifted) => {
                for (const refpoint of [0, 1, 2]) {
                    const {unmount} = render(<Rearrange
                        {...baseProps}
                        elements={[{...baseProps.elements[0], refpoint, posx: 100, posy: 100}]}
                    />);
                    await screen.findByRole('list');
                    fireEvent.click(listItem(11));

                    press({key, shiftKey: true});
                    expect([Number(coordinate('X (mm)').value), Number(coordinate('Y (mm)').value)]).toEqual(shifted);

                    press({key: opposite[key], shiftKey: true});
                    press({key});
                    expect([Number(coordinate('X (mm)').value), Number(coordinate('Y (mm)').value)])
                        .toEqual(shifted.map(value => 100 + ((value - 100) / 5)));
                    unmount();
                }
            });

            it('moves nothing, and leaves the keys to the browser, when no element is selected', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');

                expect(press({key: 'ArrowRight'})).toBe(true);
                expect(press({key: 'ArrowDown', shiftKey: true}, document.getElementById('pdf') as Element)).toBe(true);
                expect(press({key: 'ArrowLeft'}, screen.getByRole('button', {name: 'Add element'}))).toBe(true);
                fireEvent.click(canvasNode(11));
                fireEvent.keyDown(canvasNode(11), {key: 'Escape'});
                expect(press({key: 'ArrowRight'})).toBe(true);

                expect(position(11)).toEqual([20, 30]);
                expect(position(12)).toEqual([40, 60]);
            });

            it('stops at the page margins and reports the limit', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));

                press({key: 'ArrowLeft', shiftKey: true});
                press({key: 'ArrowLeft', shiftKey: true});
                expect(coordinate('X (mm)').value).toBe('10');
                expect(screen.getByRole('status')).not.toHaveTextContent(strings.positionconstrained);

                press({key: 'ArrowLeft', shiftKey: true});
                expect(coordinate('X (mm)').value).toBe('10');
                expect(screen.getByRole('status')).toHaveTextContent(strings.positionconstrained);
            });

            it('lets an element beyond the margins move back towards the page but not further out', async() => {
                render(<Rearrange {...baseProps} elements={[{...baseProps.elements[0], posx: 5, posy: 295}]} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));

                press({key: 'ArrowLeft'});
                press({key: 'ArrowDown'});
                expect([coordinate('X (mm)').value, coordinate('Y (mm)').value]).toEqual(['5', '295']);
                expect(screen.getByRole('status')).toHaveTextContent(strings.positionconstrained);

                press({key: 'ArrowRight'});
                expect(coordinate('X (mm)').value).toBe('6');
            });

            it('moves whole millimetres at any zoom', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.change(screen.getByRole('combobox', {name: 'Zoom level'}), {target: {value: '1.5'}});
                fireEvent.click(listItem(11));

                press({key: 'ArrowRight'});

                expect(coordinate('X (mm)').value).toBe('21');
            });

            it('records one history entry for each nudge, whichever way it arrives', async() => {
                mockString('undo', 'mod_customcert', 'Undo');
                mockString('redo', 'mod_customcert', 'Redo');
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));

                press({key: 'ArrowRight'});
                press({key: 'ArrowRight', shiftKey: true}, listItem(11));
                fireEvent.keyDown(canvasNode(11), {key: 'ArrowDown'});
                expect(position(11)).toEqual([26, 31]);

                fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
                expect(position(11)).toEqual([26, 30]);
                fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
                expect(position(11)).toEqual([21, 30]);
                fireEvent.click(screen.getByRole('button', {name: 'Redo'}));
                expect(position(11)).toEqual([26, 30]);
                fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
                fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
                expect(position(11)).toEqual([20, 30]);
                expect(screen.getByRole('button', {name: 'Undo'})).toHaveAttribute('aria-disabled', 'true');
            });

            it('moves an element that has focus once, and selects it', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(12));

                expect(press({key: 'ArrowRight'}, canvasNode(11))).toBe(false);

                expect(position(11)).toEqual([21, 30]);
                expect(position(12)).toEqual([40, 60]);
            });

            it('keeps the arrow keys for fields, menus, other controls and dialogs', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));
                fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
                const item = document.querySelector('.rearrange-add-menu-item') as HTMLElement;
                const dialogue = addOutside('div');
                dialogue.setAttribute('role', 'dialog');
                const dialogueButton = addOutside('button', dialogue);
                const field = addOutside<HTMLInputElement>('input', dialogue);
                const editable = addOutside('div', dialogue);
                editable.setAttribute('contenteditable', 'true');

                [
                    coordinate('X (mm)'),
                    coordinate('Y (mm)'),
                    screen.getByRole('combobox', {name: 'Zoom level'}),
                    screen.getByRole('button', {name: 'Zoom in'}),
                    dialogueButton,
                    field,
                    editable,
                ].forEach(target => {
                    ['ArrowRight', 'ArrowUp'].forEach(key => {
                        expect(press({key}, target)).toBe(true);
                        expect(press({key, shiftKey: true}, target)).toBe(true);
                    });
                });
                // The open menu moves its own focus with the up and down arrow keys, from its button as well.
                const add = screen.getByRole('button', {name: 'Add element'});
                expect(press({key: 'ArrowRight'}, add)).toBe(true);
                expect(press({key: 'ArrowDown'}, add)).toBe(false);
                expect(press({key: 'ArrowDown'}, item)).toBe(false);
                expect(press({key: 'ArrowRight'}, item)).toBe(true);

                expect(position(11)).toEqual([20, 30]);
            });

            it('ignores keys from outside the editor', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));
                const outside = addOutside('button');
                const link = addOutside('a');
                link.setAttribute('href', '#');

                expect(press({key: 'ArrowRight'}, outside)).toBe(true);
                expect(press({key: 'ArrowDown'}, link)).toBe(true);

                expect(position(11)).toEqual([20, 30]);
            });

            it('ignores Ctrl, Cmd and Alt keys, composition and keys that were already handled', async() => {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));

                expect(press({key: 'ArrowRight', ctrlKey: true})).toBe(true);
                expect(press({key: 'ArrowRight', metaKey: true})).toBe(true);
                expect(press({key: 'ArrowRight', altKey: true})).toBe(true);
                expect(press({key: 'ArrowRight', isComposing: true})).toBe(true);
                const handled = new KeyboardEvent('keydown', {key: 'ArrowRight', bubbles: true, cancelable: true});
                handled.preventDefault();
                document.body.dispatchEvent(handled);
                expect(press({key: 'Home'})).toBe(true);

                expect(position(11)).toEqual([20, 30]);
            });

            it('leaves the arrow keys alone while the Edit element form is open', async() => {
                jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
                    if (request.methodname === 'core_get_fragment') {
                        return {html: '<form id="editelementform"><input name="name" value="x" /></form>', javascript: ''};
                    }
                    throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
                });
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));
                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
                });
                await screen.findByRole('dialog');

                expect(press({key: 'ArrowRight'})).toBe(true);
                expect(press({key: 'ArrowRight'}, screen.getByRole('dialog'))).toBe(true);

                expect(canvasNode(11).style.left).toBe(`${20 * 3.779527559055}px`);
            });

            describe('with real focus and pointer sequences', () => {
                const mmPx = 3.779527559055;
                const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};
                const props = {...baseProps, elements: baseProps.elements.map(element => ({...element, refpoint: 0}))};

                beforeEach(() => {
                    HTMLElement.prototype.setPointerCapture = jest.fn();
                    HTMLElement.prototype.releasePointerCapture = jest.fn();
                    HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);
                });

                /**
                 * A canvas element's position in mm, read from the canvas so the selection is not changed.
                 *
                 * @param id Element id.
                 * @returns X and Y in mm.
                 */
                function at(id: number): number[] {
                    const {left, top} = canvasNode(id).style;

                    return [Math.round(parseFloat(left) / mmPx), Math.round(parseFloat(top) / mmPx)];
                }

                /**
                 * Clicks as a browser does: the press moves focus unless it is prevented, and a click on an area
                 * that cannot take focus leaves focus on the page.
                 *
                 * @param target Where the press lands.
                 */
                function click(target: HTMLElement) {
                    act(() => {
                        if (target.dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}))) {
                            if (target.matches('button, input, select, [tabindex]')) {
                                target.focus();
                            } else {
                                (document.activeElement as HTMLElement | null)?.blur();
                            }
                        }
                        target.dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 50, clientY: 10}));
                        target.dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true}));
                    });
                }

                /**
                 * Presses a key where focus is now, as the browser sends it.
                 *
                 * @param key Key name.
                 * @param shiftKey Whether Shift is held.
                 * @returns False when the default was prevented.
                 */
                function pressFocused(key: string, shiftKey = false): boolean {
                    return fireEvent.keyDown(document.activeElement ?? document.body, {key, shiftKey});
                }

                /**
                 * Moves focus to a target, or to the page itself when the target is the body.
                 *
                 * @param target Element to focus.
                 */
                function focusTarget(target: HTMLElement) {
                    act(() => {
                        if (target === document.body) {
                            (document.activeElement as HTMLElement | null)?.blur();
                            expect(document.activeElement).toBe(document.body);
                        } else {
                            target.focus();
                        }
                    });
                }

                /**
                 * Starts a drag on a canvas element, moving past the click threshold.
                 *
                 * @param id Element id.
                 */
                function startDrag(id: number) {
                    act(() => {
                        canvasNode(id).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                        canvasNode(id).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
                    });
                }

                it('focuses the element pressed on the canvas without scrolling, so arrows move it', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    const focus = jest.spyOn(canvasNode(11), 'focus');

                    click(canvasNode(11));

                    expect(focus).toHaveBeenCalledWith({preventScroll: true, focusVisible: false});
                    expect(canvasNode(11)).toHaveFocus();
                    expect(pressFocused('ArrowRight')).toBe(false);
                    expect(pressFocused('ArrowDown', true)).toBe(false);
                    expect(at(11)).toEqual([21, 35]);
                    expect(at(12)).toEqual([40, 60]);
                });

                it('moves the element clicked last when another was selected on the canvas first', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');

                    click(canvasNode(11));
                    click(canvasNode(12));
                    pressFocused('ArrowLeft');

                    expect(at(11)).toEqual([20, 30]);
                    expect(at(12)).toEqual([39, 60]);
                });

                it('moves the canvas element clicked after one was picked from the Elements list', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');

                    click(listItem(11));
                    expect(listItem(11)).toHaveFocus();
                    expect(pressFocused('ArrowDown')).toBe(false);
                    click(canvasNode(12));
                    pressFocused('ArrowDown');

                    expect(at(11)).toEqual([20, 31]);
                    expect(at(12)).toEqual([40, 61]);
                });

                it('keeps the keys for the toolbar control that has focus, and moves the element again once focus is back', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));

                    click(screen.getByRole('button', {name: 'Zoom in'}));
                    expect(screen.getByRole('button', {name: 'Zoom in'})).toHaveFocus();
                    expect(pressFocused('ArrowRight')).toBe(true);
                    expect(at(11)).toEqual([20, 30]);

                    // Where a browser does not focus a clicked button, focus is on the page and the selection still moves.
                    (document.activeElement as HTMLElement).blur();
                    expect(pressFocused('ArrowRight')).toBe(false);
                    expect(at(11)).toEqual([21, 30]);

                    click(screen.getByRole('combobox', {name: 'Zoom level'}));
                    expect(pressFocused('ArrowDown')).toBe(true);
                    click(canvasNode(11));
                    pressFocused('ArrowDown');
                    expect(at(11)).toEqual([21, 31]);
                });

                it('moves the selected element from its committed position after a coordinate was edited', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    click(canvasNode(12));
                    const field = screen.getByRole('spinbutton', {name: 'X (mm)'}) as HTMLInputElement;

                    click(field);
                    fireEvent.change(field, {target: {value: '60'}});
                    expect(pressFocused('ArrowRight')).toBe(true);
                    fireEvent.keyDown(field, {key: 'Enter'});
                    expect(at(12)).toEqual([60, 60]);
                    field.blur();
                    expect(pressFocused('ArrowRight')).toBe(false);

                    expect(at(12)).toEqual([61, 60]);
                    expect(at(11)).toEqual([20, 30]);
                    expect((screen.getByRole('spinbutton', {name: 'X (mm)'}) as HTMLInputElement).value).toBe('61');
                });

                /**
                 * Types a value into a coordinate field of the selected element, leaving it focused and unconfirmed.
                 *
                 * @param name Field name.
                 * @param value Typed value.
                 * @returns The field.
                 */
                function typeInto(name: 'X (mm)' | 'Y (mm)', value: string): HTMLInputElement {
                    const field = screen.getByRole('spinbutton', {name}) as HTMLInputElement;
                    field.focus();
                    fireEvent.change(field, {target: {value}});

                    return field;
                }

                it('commits a typed coordinate for the previous element when another is pressed, and arrows then move the pressed one', async() => {
                    mockString('undo', 'mod_customcert', 'Undo');
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    const field = typeInto('X (mm)', '50');

                    click(canvasNode(12));

                    expect(at(11)).toEqual([50, 30]);
                    expect(at(12)).toEqual([40, 60]);
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
                    expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
                    expect(canvasNode(12)).toHaveFocus();
                    expect(document.activeElement).not.toBe(field);
                    expect(field.value).toBe('40');

                    expect(pressFocused('ArrowRight')).toBe(false);

                    expect(at(12)).toEqual([41, 60]);
                    expect(at(11)).toEqual([50, 30]);
                    expect(field.value).toBe('41');

                    // The typed value and the nudge are one history entry each, in that order.
                    fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
                    expect(at(12)).toEqual([40, 60]);
                    fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
                    expect(at(11)).toEqual([20, 30]);
                    expect(screen.getByRole('button', {name: 'Undo'})).toHaveAttribute('aria-disabled', 'true');
                });

                it('reports a rejected typed coordinate as blur does when another element is pressed, without moving anything', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    const field = typeInto('X (mm)', '12.5');

                    click(canvasNode(12));

                    expect(at(11)).toEqual([20, 30]);
                    expect(at(12)).toEqual([40, 60]);
                    expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
                    expect(canvasNode(12)).toHaveFocus();
                    // The rejected value belonged to the previous element, so it is dropped with its error.
                    expect(field.value).toBe('40');
                    expect(field).not.toHaveAttribute('aria-invalid');
                    expect(screen.getByRole('status')).toBeEmptyDOMElement();

                    expect(pressFocused('ArrowDown')).toBe(false);

                    expect(at(12)).toEqual([40, 61]);
                    expect(at(11)).toEqual([20, 30]);
                    expect(field.value).toBe('40');
                });

                it('focuses the pressed element after a field was edited, and applies the typed value to it', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    const field = typeInto('Y (mm)', '45');

                    click(canvasNode(11));

                    expect(canvasNode(11)).toHaveFocus();
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                    expect(at(11)).toEqual([20, 45]);
                    expect(field.value).toBe('45');

                    expect(pressFocused('ArrowRight')).toBe(false);

                    expect(at(11)).toEqual([21, 45]);
                    expect(field.value).toBe('45');
                });

                it('commits a typed coordinate before a drag that starts from another element', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    typeInto('X (mm)', '50');

                    startDrag(12);

                    expect(at(11)).toEqual([50, 30]);
                    expect(canvasNode(12)).toHaveFocus();
                    expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');

                    act(() => {
                        canvasNode(12).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
                    });
                    expect(at(12)).toEqual([50, 65]);
                    expect(at(11)).toEqual([50, 30]);
                });

                it('keeps the pressed element where the typed coordinate put it until it is dragged', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    typeInto('X (mm)', '50');

                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                    });
                    expect(at(11)).toEqual([50, 30]);
                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 51, clientY: 10}));
                    });
                    expect(at(11)).toEqual([50, 30]);
                });

                it.each([
                    ['the page', () => document.body, true],
                    ['the canvas', () => document.querySelector('.rearrange-canvas-wrap') as HTMLElement, true],
                    ['the page of the certificate', () => document.getElementById('pdf') as HTMLElement, true],
                    ['an Elements list button', () => listItem(12), false],
                    ['the selected element', () => canvasNode(11), false],
                ])('clears the selection with Escape on %s, and the arrow keys then scroll the page', async(_name, target, passed) => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));

                    expect(fireEvent.keyDown(target(), {key: 'Escape'})).toBe(passed);

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
                    expect(fireEvent.keyDown(document.body, {key: 'ArrowRight'})).toBe(true);
                    expect(at(11)).toEqual([20, 30]);
                });

                it('leaves the arrow keys to the browser after Escape, with focus kept on the element', async() => {
                    mockString('undo', 'mod_customcert', 'Undo');
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    expect(fireEvent.keyDown(document.activeElement as Element, {key: 'Escape'})).toBe(false);

                    expect(canvasNode(11)).toHaveFocus();
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
                    expect(canvasNode(11)).not.toHaveClass('is-selected');
                    expect(screen.getByRole('spinbutton', {name: 'X (mm)'})).toBeDisabled();
                    ['ArrowRight', 'ArrowDown', 'ArrowLeft', 'ArrowUp'].forEach(key => {
                        expect(fireEvent.keyDown(document.activeElement as Element, {key})).toBe(true);
                        expect(fireEvent.keyDown(document.activeElement as Element, {key, shiftKey: true})).toBe(true);
                    });

                    expect(canvasNode(11)).toHaveFocus();
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
                    expect(canvasNode(11)).not.toHaveClass('is-selected');
                    expect(screen.getByRole('spinbutton', {name: 'X (mm)'})).toBeDisabled();
                    expect(at(11)).toEqual([20, 30]);
                    expect(screen.getByRole('button', {name: 'Undo'})).toHaveAttribute('aria-disabled', 'true');
                });

                it.each([
                    ['Enter', 'Enter'],
                    ['Space', ' '],
                ])('reselects the focused element with %s after Escape, and arrows move it again', async(_name, key) => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    fireEvent.keyDown(canvasNode(11), {key: 'Escape'});
                    expect(fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'})).toBe(true);

                    fireEvent.keyDown(canvasNode(11), {key});

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                    expect(canvasNode(11)).toHaveFocus();
                    expect(pressFocused('ArrowRight')).toBe(false);
                    expect(at(11)).toEqual([21, 30]);
                });

                it('reselects the focused element with a pointer click after Escape, and arrows move it again', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    fireEvent.keyDown(canvasNode(11), {key: 'Escape'});
                    expect(pressFocused('ArrowDown')).toBe(true);

                    click(canvasNode(11));

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                    expect(canvasNode(11)).toHaveFocus();
                    expect(pressFocused('ArrowDown')).toBe(false);
                    expect(at(11)).toEqual([20, 31]);
                });

                it('moves a focused element that was reached by focus alone, after Escape was used elsewhere', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    fireEvent.keyDown(canvasNode(11), {key: 'Escape'});

                    // Focus moving to an element, as Tab does, is not the selection being cleared under it.
                    canvasNode(12).focus();

                    expect(pressFocused('ArrowRight')).toBe(false);
                    expect(at(12)).toEqual([41, 60]);
                    expect(at(11)).toEqual([20, 30]);
                });

                it('does not clear the selection when Escape closes the Add element menu', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));

                    click(screen.getByRole('button', {name: 'Add element'}));
                    const item = document.querySelector('.rearrange-add-menu-item') as HTMLElement;
                    item.focus();
                    fireEvent.keyDown(item, {key: 'Escape'});
                    expect(document.querySelector('.rearrange-add-menu')).toBeNull();
                    expect(screen.getByRole('button', {name: 'Add element'})).toHaveFocus();

                    // Where a click leaves focus on the page, the menu is closed from there and keeps the selection too.
                    fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
                    (document.activeElement as HTMLElement).blur();
                    expect(fireEvent.keyDown(document.body, {key: 'ArrowRight'})).toBe(true);
                    fireEvent.keyDown(document.body, {key: 'Escape'});
                    expect(document.querySelector('.rearrange-add-menu')).toBeNull();

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                    expect(at(11)).toEqual([20, 30]);
                });

                it.each([
                    ['the Add element menu', () => document.querySelector('.rearrange-add-menu-item') as HTMLElement],
                    ['a canvas element', () => canvasNode(11)],
                    ['an Elements list button', () => listItem(11)],
                    ['the page', () => document.body],
                ])('closes the Add element menu with Escape on %s without clearing the selection', async(_name, target) => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));

                    // Opened without moving focus, as where a click does not focus the button.
                    fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
                    expect(document.querySelector('.rearrange-add-menu')).not.toBeNull();
                    focusTarget(target());
                    fireEvent.keyDown(target(), {key: 'Escape'});

                    expect(document.querySelector('.rearrange-add-menu')).toBeNull();
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                    expect(canvasNode(11)).toHaveClass('is-selected');

                    // With the menu closed, Escape clears the selection again.
                    fireEvent.keyDown(canvasNode(11), {key: 'Escape'});
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
                });

                it.each([
                    ['the Add element menu', () => document.querySelector('.rearrange-add-menu-item') as HTMLElement],
                    ['a canvas element', () => canvasNode(11)],
                    ['an Elements list button', () => listItem(11)],
                    ['the page', () => document.body],
                ])('leaves the Add element menu and the selection alone for a composing, Ctrl, Cmd, Alt or handled Escape on %s', async(_name, target) => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
                    focusTarget(target());

                    fireEvent.keyDown(target(), {key: 'Escape', isComposing: true});
                    fireEvent.keyDown(target(), {key: 'Escape', keyCode: 229});
                    fireEvent.keyDown(target(), {key: 'Escape', ctrlKey: true});
                    fireEvent.keyDown(target(), {key: 'Escape', metaKey: true});
                    fireEvent.keyDown(target(), {key: 'Escape', altKey: true});
                    const claim = (event: KeyboardEvent) => {
                        event.preventDefault();
                    };
                    document.addEventListener('keydown', claim, {capture: true});
                    try {
                        fireEvent.keyDown(target(), {key: 'Escape'});
                    } finally {
                        document.removeEventListener('keydown', claim, {capture: true});
                    }

                    expect(document.querySelector('.rearrange-add-menu')).not.toBeNull();
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');

                    fireEvent.keyDown(target(), {key: 'Escape'});

                    expect(document.querySelector('.rearrange-add-menu')).toBeNull();
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                });

                it('does not clear the selection when Escape is pressed in a field, a menu, a dialogue or a handled key', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    const dialogue = document.createElement('div');
                    dialogue.setAttribute('role', 'dialog');
                    const outsideButton = document.createElement('button');
                    dialogue.appendChild(outsideButton);
                    const outsideField = document.createElement('input');
                    document.body.append(dialogue, outsideField);

                    [
                        screen.getByRole('spinbutton', {name: 'X (mm)'}),
                        screen.getByRole('combobox', {name: 'Zoom level'}),
                        screen.getByRole('button', {name: 'Zoom in'}),
                        outsideButton,
                        outsideField,
                    ].forEach(target => {
                        fireEvent.keyDown(target, {key: 'Escape'});
                    });
                    const handled = new KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true});
                    handled.preventDefault();
                    document.body.dispatchEvent(handled);
                    fireEvent.keyDown(document.body, {key: 'Escape', shiftKey: true, ctrlKey: true});
                    dialogue.remove();
                    outsideField.remove();

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                });

                it.each([
                    ['canvas element', () => canvasNode(11)],
                    ['Elements list button', () => listItem(11)],
                ])('does not clear the selection for a composing or already handled Escape on the %s', async(_name, target) => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));

                    fireEvent.keyDown(target(), {key: 'Escape', isComposing: true});
                    fireEvent.keyDown(target(), {key: 'Escape', keyCode: 229});
                    const claim = (event: KeyboardEvent) => {
                        event.preventDefault();
                    };
                    document.addEventListener('keydown', claim, {capture: true});
                    try {
                        fireEvent.keyDown(target(), {key: 'Escape'});
                    } finally {
                        document.removeEventListener('keydown', claim, {capture: true});
                    }

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                    expect(canvasNode(11)).toHaveClass('is-selected');

                    fireEvent.keyDown(target(), {key: 'Escape'});

                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'false');
                });

                it('does not clear the selection when Escape closes the Edit element form', async() => {
                    jest.spyOn(Ajax, 'fetchOne').mockResolvedValue({html: '<form id="editelementform"></form>', javascript: ''});
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    await act(async() => {
                        fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
                    });
                    await screen.findByRole('dialog');

                    fireEvent.keyDown(screen.getByRole('dialog'), {key: 'Escape'});

                    await waitFor(() => {
                        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
                    });
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
                });

                it('does nothing with arrow keys or Escape during a drag, and works again once it ends or is cancelled', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));

                    startDrag(11);
                    expect(canvasNode(11)).toHaveFocus();
                    expect(pressFocused('ArrowRight')).toBe(true);
                    expect(fireEvent.keyDown(document.body, {key: 'ArrowDown'})).toBe(true);
                    fireEvent.keyDown(document.body, {key: 'Escape'});
                    fireEvent.keyDown(canvasNode(11), {key: 'Escape'});
                    fireEvent.keyDown(listItem(11), {key: 'Escape'});
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');

                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
                    });
                    expect(at(11)).toEqual([30, 35]);
                    expect(pressFocused('ArrowRight')).toBe(false);
                    expect(at(11)).toEqual([31, 35]);

                    startDrag(11);
                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointercancel', pointer));
                    });
                    expect(at(11)).toEqual([31, 35]);
                    expect(pressFocused('ArrowDown')).toBe(false);
                    expect(at(11)).toEqual([31, 36]);
                });

                it('leaves Escape alone on a selected element while another element is being dragged', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');

                    startDrag(11);
                    fireEvent.keyDown(canvasNode(12), {key: 'Enter'});
                    expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
                    canvasNode(12).focus();

                    expect(fireEvent.keyDown(canvasNode(12), {key: 'Escape'})).toBe(true);
                    expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');

                    act(() => {
                        canvasNode(11).dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
                    });
                    fireEvent.keyDown(canvasNode(12), {key: 'Escape'});
                    expect(listItem(12)).toHaveAttribute('aria-pressed', 'false');
                });

                it('keeps the page keys once the user has left the editor, until they return to it', async() => {
                    render(<Rearrange {...props} />);
                    await screen.findByRole('list');
                    click(canvasNode(11));
                    const blank = document.createElement('div');
                    const outsideInput = document.createElement('input');
                    document.body.append(blank, outsideInput);

                    // Clicking blank page space outside the editor leaves focus on the page.
                    click(blank);
                    expect(document.body).toHaveFocus();
                    expect(pressFocused('ArrowRight')).toBe(true);
                    fireEvent.keyDown(document.body, {key: 'Escape'});
                    expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');

                    // Unrelated controls on the page keep their keys, and a return to the editor restores them.
                    click(outsideInput);
                    expect(pressFocused('ArrowRight')).toBe(true);
                    outsideInput.blur();
                    expect(pressFocused('ArrowRight')).toBe(true);
                    listItem(12).focus();
                    (document.activeElement as HTMLElement).blur();
                    expect(pressFocused('ArrowRight')).toBe(false);
                    expect(at(11)).toEqual([21, 30]);

                    // Tabbing out to the page and blurring to it behaves as clicking out does.
                    outsideInput.focus();
                    outsideInput.blur();
                    expect(pressFocused('ArrowRight')).toBe(true);
                    expect(at(11)).toEqual([21, 30]);
                    blank.remove();
                    outsideInput.remove();
                });
            });
        });
    });

    describe('editor layout', () => {
        beforeEach(() => {
            mockString('canvastools', 'mod_customcert', 'Canvas tools');
            mockString('showmarginguides', 'mod_customcert', 'Show margin guides');
            mockString('pagesize', 'mod_customcert', '210 \u{00D7} 297 mm');
            mockString('undo', 'mod_customcert', 'Undo');
            mockString('redo', 'mod_customcert', 'Redo');
            mockString('position', 'mod_customcert', 'Position');
            mockString('positionxmm', 'mod_customcert', 'X (mm)');
            mockString('positionymm', 'mod_customcert', 'Y (mm)');
            mockString('positionnoselection', 'mod_customcert', 'Select an element to set its position.');
            mockString('positionreftopleft', 'mod_customcert', 'Measured to the top-left corner of the element.');
            mockString('positionreftopcenter', 'mod_customcert', 'Measured to the centre of the top edge of the element.');
            mockString('positionrefpoint', 'mod_customcert', 'Reference point');
            mockString('positionpointtopleft', 'mod_customcert', 'Top left');
            mockString('positionpointtopcenter', 'mod_customcert', 'Top centre');
            mockString('positionhintnudge', 'mod_customcert', 'Arrow keys: move 1 mm');
            mockString('positionhintnudgelarge', 'mod_customcert', 'Shift + arrow keys: move 5 mm');
        });

        /**
         * Returns the Position panel.
         *
         * @returns Panel node.
         */
        function inspector(): HTMLElement {
            return screen.getByRole('heading', {name: 'Position'}).closest('section') as HTMLElement;
        }

        it('separates the document actions from the canvas tools', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const actions = document.querySelector('.rearrange-actions') as HTMLElement;
            const tools = screen.getByRole('toolbar', {name: 'Canvas tools'});

            expect(within(actions).getAllByRole('button').map(button => button.textContent))
                .toEqual(['Cancel', 'Save and continue', 'Save and close']);
            expect(actions.querySelector('.rearrange-save-status')).not.toBeNull();
            expect(within(actions).queryByRole('button', {name: 'Edit element'})).not.toBeInTheDocument();
            expect(within(tools).getByRole('button', {name: 'Undo'})).toBeInTheDocument();
            expect(within(tools).getByRole('button', {name: 'Redo'})).toBeInTheDocument();
            expect(within(tools).getByRole('group', {name: 'Zoom'})).toBeInTheDocument();
            expect(within(tools).getByRole('switch', {name: 'Show margin guides'})).toBeChecked();
            expect(within(tools).queryByRole('button', {name: /^Save/u})).not.toBeInTheDocument();
            expect(actions.closest('.rearrange-header')).toBe(tools.closest('.rearrange-header'));
        });

        it('lays out the Elements panel, the Position panel and the canvas as one workspace', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const workspace = document.querySelector('.rearrange-workspace') as HTMLElement;

            expect(Array.from(workspace.children).map(child => child.className.split(' ')[0])).toEqual([
                'rearrange-elements-panel',
                'rearrange-position-inspector',
                'rearrange-canvas-column',
            ]);
        });

        it('keeps the Elements panel compact, with no selected element paragraph or permanent type picker', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const panel = screen.getByRole('heading', {name: 'Elements'}).closest('section') as HTMLElement;
            fireEvent.click(listItem(12));

            expect(within(panel).queryByRole('combobox')).not.toBeInTheDocument();
            expect(within(panel).queryByText(/Selected element/u)).not.toBeInTheDocument();
            expect(within(panel).getByRole('button', {name: 'Add element'})).toBeInTheDocument();
            // The selection is still announced.
            expect(screen.getByText('Selected element: Student name')).toHaveAttribute('aria-live', 'polite');
        });

        it('announces selection changes in one live region that stays mounted', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const status = screen.getByText('No element selected.');
            expect(status).toHaveAttribute('aria-live', 'polite');

            fireEvent.click(listItem(12));
            // The Position panel is replaced when the selection changes, so the announcement must not be inside it.
            expect(inspector()).not.toContainElement(status);
            expect(status).toBeInTheDocument();
            expect(status).toHaveTextContent('Selected element: Student name');
            expect(screen.getByRole('button', {name: 'Edit element'})).toHaveAttribute('aria-describedby', status.id);

            fireEvent.click(canvasNode(11));
            expect(status).toBeInTheDocument();
            expect(status).toHaveTextContent('Selected element: Title text');

            fireEvent.click(listItem(11));
            expect(status).toBeInTheDocument();
            expect(status).toHaveTextContent('No element selected.');
            expect(screen.getAllByText(/Selected element|No element selected/u)).toEqual([status]);
        });

        it('lets long element type names wrap inside a type list bounded by the panel', async() => {
            const rules = (selector: string) => {
                const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
                const match = new RegExp(`${selector.replace('.', '\\.')}\\s*\\{([^}]*)\\}`, 'u').exec(css);

                return match?.[1] ?? '';
            };

            expect(rules('.rearrange-add-menu-item')).toMatch(/white-space:\s*normal/u);
            expect(rules('.rearrange-add-menu')).toMatch(/inset-inline:\s*0/u);
            render(<Rearrange {...baseProps} elementtypes={[{type: 'long', label: 'A very long element type name '.repeat(4)}]} />);
            await screen.findByRole('list');
            fireEvent.click(screen.getByRole('button', {name: 'Add element'}));

            expect(screen.getByRole('list', {name: 'Element type'}).closest('.rearrange-panel-header')).not.toBeNull();
        });

        it('explains in visible text how X and Y are measured, and keeps the full help for assistive technology', async() => {
            mockString('positionmeasured', 'mod_customcert', 'X and Y are measured in mm from the top-left corner of the page to the reference point.');
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(12));
            const note = await within(inspector()).findByText(/measured in mm from the top-left corner of the page/u);

            expect(note).not.toHaveClass('visually-hidden');
            expect(note).toBeVisible();
            for (const name of ['X (mm)', 'Y (mm)']) {
                const field = within(inspector()).getByRole('spinbutton', {name});
                expect(field).toHaveAccessibleDescription(expect.stringContaining('measured in mm from the top-left corner of the page'));
                expect(field).toHaveAccessibleDescription(expect.stringContaining('Measured to the centre of the top edge of the element.'));
            }
        });

        it.each([
            [0, '3'],
            [1, '12'],
            [2, '21'],
        ])('marks reference point %i on a decorative page diagram', async(refpoint, pointX) => {
            render(<Rearrange {...baseProps} elements={[{...baseProps.elements[0], refpoint}]} />);
            await screen.findByRole('list');
            const icon = () => inspector().querySelector('.rearrange-refpoint-icon') as SVGElement;

            // The panel keeps its size while nothing is selected, but shows no point.
            expect(icon()).toHaveClass('is-hidden');

            fireEvent.click(listItem(11));
            expect(icon()).not.toHaveClass('is-hidden');
            expect(icon()).toHaveAttribute('aria-hidden', 'true');
            expect(icon().querySelector('.rearrange-refpoint-dot')).toHaveAttribute('cx', pointX);
        });

        it('draws the reference point diagram with Moodle design tokens, as a physical page diagram', () => {
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');

            expect(css).toMatch(/\.rearrange-refpoint-dot\s*\{[^}]*var\(--bs-primary/u);
            expect(css).toMatch(/\.rearrange-refpoint-page\s*\{[^}]*var\(--bs-border-color/u);
            expect(css).toMatch(/\.rearrange-refpoint-icon\.is-hidden\s*\{[^}]*visibility:\s*hidden/u);
        });

        it('shows the selected element, its Edit element action and a compact reference point together in Position', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            expect(within(inspector()).getByText('Select an element to set its position.')).toBeInTheDocument();
            expect(within(inspector()).getByRole('button', {name: 'Edit element'})).toBeDisabled();

            fireEvent.click(listItem(12));
            const panel = inspector();
            expect(panel.querySelector('.rearrange-position-name')).toHaveTextContent('Student name');
            expect(within(panel).getByRole('button', {name: 'Edit element'})).toBeEnabled();
            expect(await within(panel).findByText('Reference point')).toBeInTheDocument();
            expect(within(panel).getByText('Top centre', {selector: '.rearrange-position-refpoint-name'})).toBeInTheDocument();
            // The full explanation is help text for the fields, not always-visible text.
            const help = within(panel).getByText('Measured to the centre of the top edge of the element.');
            expect(help).toHaveClass('visually-hidden');
            expect(within(panel).getByRole('spinbutton', {name: 'X (mm)'})).toHaveAccessibleDescription(
                expect.stringContaining('Measured to the centre of the top edge of the element.'),
            );
            expect(within(panel).getByText('Arrow keys: move 1 mm')).toBeInTheDocument();
            expect(within(panel).getByText('Shift + arrow keys: move 5 mm')).toBeInTheDocument();
        });

        it('keeps the Position panel the same shape when nothing, or something, is selected', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const shape = () => Array.from(inspector().querySelectorAll('*')).map(node => node.tagName);
            const none = shape();

            fireEvent.click(listItem(11));
            expect(shape()).toEqual(none);
            fireEvent.click(listItem(11));
            expect(shape()).toEqual(none);
        });

        it('shows an element name that is unnamed or long in full as a tooltip', async() => {
            const name = 'A very long element name that is certainly longer than the panel is wide, to check it wraps';
            render(<Rearrange {...baseProps} elements={[{...baseProps.elements[0], name}]} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));

            expect(inspector().querySelector('.rearrange-position-name')).toHaveAttribute('title', name);
        });

        it('shows and hides the margin guides without changing the page or the elements', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const pdf = document.getElementById('pdf') as HTMLElement;
            const style = pdf.style.cssText;
            const {left, top} = canvasNode(11).style;
            const toggle = screen.getByRole('switch', {name: 'Show margin guides'});

            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(2);

            fireEvent.click(toggle);
            expect(toggle).not.toBeChecked();
            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(0);
            expect(pdf.style.cssText).toBe(style);
            expect(canvasNode(11).style.left).toBe(left);
            expect(canvasNode(11).style.top).toBe(top);
            expect(document.querySelector('.rearrange-save-status-text')).toHaveTextContent('');

            fireEvent.click(toggle);
            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(2);
        });

        it.each([
            ['a left margin only', {leftmargin: 10, rightmargin: 0}, 1],
            ['a right margin only', {leftmargin: 0, rightmargin: 10}, 1],
            ['both margins', {leftmargin: 10, rightmargin: 10}, 2],
        ])('offers the margin guides toggle with %s', async(_name, margins, guides) => {
            render(<Rearrange {...baseProps} page={{...baseProps.page, ...margins}} />);
            await screen.findByRole('list');
            const toggle = within(screen.getByRole('toolbar', {name: 'Canvas tools'}))
                .getByRole('switch', {name: 'Show margin guides'});

            expect(toggle).toBeChecked();
            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(guides);
            expect(document.querySelector('label[for="' + toggle.id + '"]')).toHaveTextContent('Show margin guides');

            fireEvent.click(toggle);
            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(0);
            fireEvent.click(toggle);
            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(guides);
        });

        it.each([
            ['zero', {leftmargin: 0, rightmargin: 0}],
            ['missing', {}],
        ])('hides the margin guides toggle when both margins are %s', async(_name, margins) => {
            const page = {width: baseProps.page.width, height: baseProps.page.height, ...margins} as RearrangeProps['page'];
            render(<Rearrange {...baseProps} page={page} />);
            await screen.findByRole('list');
            const tools = screen.getByRole('toolbar', {name: 'Canvas tools'});

            expect(screen.queryByRole('switch')).not.toBeInTheDocument();
            expect(document.querySelector('.rearrange-guides-toggle')).toBeNull();
            expect(document.querySelectorAll('.rearrange-margin-guide')).toHaveLength(0);
            expect(within(tools).getByRole('group', {name: 'Zoom'})).toBeInTheDocument();
        });

        it('keeps the Edit element button mounted, and focused, as the selection changes through undo', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            fireEvent.click(listItem(12));
            const button = editButton();
            button.focus();

            fireEvent.keyDown(button, {key: 'z', ctrlKey: true});

            // The undo selects the element it moved back, but the button and its focus are not replaced.
            expect(canvasNode(11)).toHaveClass('is-selected');
            expect(editButton()).toBe(button);
            expect(button).toBeEnabled();
            expect(button).toHaveFocus();

            fireEvent.click(document.getElementById('pdf') as HTMLElement);
            expect(editButton()).toBe(button);
            expect(button).toBeDisabled();
        });

        it('drops unconfirmed typed values when another element is selected, without replacing the panel', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            const panel = inspector();
            const x = screen.getByRole('spinbutton', {name: 'X (mm)'}) as HTMLInputElement;
            fireEvent.change(x, {target: {value: '77'}});
            expect(x.value).toBe('77');

            fireEvent.click(listItem(12));

            expect(inspector()).toBe(panel);
            expect(screen.getByRole('spinbutton', {name: 'X (mm)'})).toBe(x);
            expect(x.value).toBe('40');
        });

        it('keeps X and Y editable while positions are saving, and only holds back Edit element', async() => {
            let finish: () => void = () => undefined;
            jest.spyOn(repository, 'savePositions').mockImplementation(() => new Promise<void>(resolve => {
                finish = resolve;
            }));
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(listItem(11));
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            const x = screen.getByRole('spinbutton', {name: 'X (mm)'});
            expect(x).toBeEnabled();
            expect(screen.getByRole('spinbutton', {name: 'Y (mm)'})).toBeEnabled();
            expect(editButton()).toBeDisabled();
            fireEvent.change(x, {target: {value: '30'}});
            fireEvent.keyDown(x, {key: 'Enter'});
            expect(canvasNode(11).style.left).toBe(`${30 * 3.779527559055}px`);

            await act(async() => {
                finish();
            });
            expect(editButton()).toBeEnabled();
        });

        it('keeps the save actions at the end, Cancel first and the primary Save and close last, even when they wrap', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const actions = document.querySelector('.rearrange-actions') as HTMLElement;
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const rule = /\.rearrange-actions\s*\{([^}]*)\}/u.exec(css)?.[1] ?? '';

            expect(Array.from(actions.querySelectorAll('button')).map(button => button.textContent)).toEqual([
                'Cancel', 'Save and continue', 'Save and close',
            ]);
            expect(within(actions).getByRole('button', {name: 'Cancel'})).toHaveClass('btn-link');
            expect(within(actions).getByRole('button', {name: 'Save and continue'})).toHaveClass('btn-secondary');
            expect(within(actions).getByRole('button', {name: 'Save and close'})).toHaveClass('btn-primary');
            expect(rule).toMatch(/flex-wrap:\s*wrap/u);
            expect(rule).toMatch(/justify-content:\s*flex-end/u);
        });

        it('lets the toolbar groups and the zoom select shrink instead of widening the page', () => {
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const rules = (selector: string) => new RegExp(`${selector.replace('.', '\\.')}\\s*\\{([^}]*)\\}`, 'u')
                .exec(css)?.[1] ?? '';

            expect(rules('.rearrange-toolbar')).toMatch(/flex-wrap:\s*wrap/u);
            expect(rules('.rearrange-zoom-controls')).toMatch(/flex-wrap:\s*wrap/u);
            expect(rules('.rearrange-zoom-controls')).toMatch(/max-width:\s*100%/u);
            expect(rules('.rearrange-zoom-controls')).toMatch(/min-width:\s*0/u);
            expect(rules('.rearrange-zoom-select')).toMatch(/max-width:\s*100%/u);
            expect(rules('.rearrange-zoom-select')).toMatch(/min-width:\s*0/u);
        });

        it('keeps previews wholly beyond the page out of the canvas tab order in Fit to page only', async() => {
            const props = {
                ...baseProps,
                elements: [
                    baseProps.elements[0],
                    {...baseProps.elements[1], id: 13, name: 'Below the page', posx: 20, posy: 400},
                    {...baseProps.elements[1], id: 14, name: 'Right of the page', posx: 300, posy: 20},
                ],
            };
            render(<Rearrange {...props} />);
            await screen.findByRole('list');
            const mode = screen.getByRole('combobox', {name: 'Zoom level'});

            expect(canvasNode(11).tabIndex).toBe(0);
            expect(canvasNode(13).tabIndex).toBe(-1);
            expect(canvasNode(14).tabIndex).toBe(-1);
            // They remain selectable from the Elements list, which is still in the tab order.
            expect(listItem(13).tabIndex).toBe(0);
            fireEvent.click(listItem(13));
            expect(canvasNode(13)).toHaveClass('is-selected');
            expect(screen.getByRole('spinbutton', {name: 'Y (mm)'})).toHaveValue(400);

            fireEvent.change(mode, {target: {value: 'width'}});
            expect(canvasNode(13).tabIndex).toBe(0);
            expect(canvasNode(14).tabIndex).toBe(0);

            fireEvent.change(mode, {target: {value: 'page'}});
            expect(canvasNode(13).tabIndex).toBe(-1);
            expect(canvasNode(11).tabIndex).toBe(0);
        });

        it('lets the canvas shrink below a fitted page in short windows, and unsticks the header there', () => {
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const heights = Array.from(css.matchAll(/--rearrange-canvas-height:\s*([^;]+);/gu), match => match[1]);
            const short = /@media \(max-height:\s*32rem\)\s*\{[^{]*\{([^}]*)\}/u.exec(css)?.[1] ?? '';

            expect(heights[1]).toMatch(/^clamp\(10rem,\s*calc\(100vh - 14rem\),\s*56rem\)$/u);
            expect(short).toMatch(/position:\s*static/u);
        });

        it('sizes the canvas from the viewport height left below the header, so Fit to page fits short windows', () => {
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const heights = Array.from(css.matchAll(/--rearrange-canvas-height:\s*([^;]+);/gu), match => match[1]);

            // Narrow editors, where the header is not sticky, and wider ones, where it is.
            expect(heights).toHaveLength(2);
            // Both are limited by the viewport height, so Fit to page is not clipped in a short, narrow window either.
            expect(heights[0]).toMatch(/^clamp\(10rem,\s*min\(60vh,\s*40rem\),\s*calc\(100vh - 8rem\)\)$/u);
            expect(heights[1]).toMatch(/calc\(100vh - 14rem\)/u);
            expect(heights[1]).not.toMatch(/75vh|22rem/u);
        });

        it('does not let the canvas trap wheel scrolling in Fit to page, and scrolls in the other zoom modes', async() => {
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const rules = (selector: string) => new RegExp(`${selector.replace(/\./gu, '\\.')}\\s*\\{([^}]*)\\}`, 'u')
                .exec(css)?.[1] ?? '';
            // Something placed beyond the page makes the canvas overflow.
            render(<Rearrange {...baseProps} elements={[{...baseProps.elements[0], posy: 400}]} />);
            await screen.findByRole('list');
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            const mode = screen.getByRole('combobox', {name: 'Zoom level'});

            expect(wrap).toHaveClass('is-fit-page');
            expect(rules('.rearrange-canvas-wrap.is-fit-page')).toMatch(/overflow:\s*hidden/u);
            expect(rules('.rearrange-canvas-wrap')).toMatch(/overflow:\s*auto/u);

            fireEvent.change(mode, {target: {value: 'width'}});
            expect(wrap).not.toHaveClass('is-fit-page');
            fireEvent.change(mode, {target: {value: '1'}});
            expect(wrap).not.toHaveClass('is-fit-page');
            fireEvent.change(mode, {target: {value: 'page'}});
            expect(wrap).toHaveClass('is-fit-page');
        });

        it('reserves the scrollbar gutter outside Fit to page, so a scrollbar appearing does not resize a fitted page', () => {
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const rules = (selector: string) => new RegExp(`${selector.replace(/\./gu, '\\.')}\\s*\\{([^}]*)\\}`, 'u')
                .exec(css)?.[1] ?? '';

            expect(rules('.rearrange-canvas-wrap')).toMatch(/scrollbar-gutter:\s*stable/u);
            // Fit to page hides its overflow, so it has no scrollbar to reserve room for.
            expect(rules('.rearrange-canvas-wrap.is-fit-page')).toMatch(/scrollbar-gutter:\s*auto/u);
        });

        it('keeps the canvas at its origin in Fit to page when focus or the user pans it, but not at other zooms', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            const mode = screen.getByRole('combobox', {name: 'Zoom level'});
            // jsdom does not scroll, so keep the scroll position as a plain property, like a browser would.
            Object.defineProperty(wrap, 'scrollTop', {value: 0, writable: true, configurable: true});
            Object.defineProperty(wrap, 'scrollLeft', {value: 0, writable: true, configurable: true});
            expect(mode).toHaveValue('page');

            // The browser pans the canvas to a focused element beyond the page.
            canvasNode(11).focus();
            wrap.scrollTop = 175;
            wrap.scrollLeft = 20;
            fireEvent.scroll(wrap);
            expect(wrap.scrollTop).toBe(0);
            expect(wrap.scrollLeft).toBe(0);
            expect(canvasNode(11)).toHaveFocus();
            expect(shownZoom()).toBe('Fit to page (100%)');

            fireEvent.change(mode, {target: {value: '1'}});
            wrap.scrollTop = 175;
            fireEvent.scroll(wrap);
            expect(wrap.scrollTop).toBe(175);
        });

        it('keeps the keyboard hints readable, with the nudge distances, if the language strings cannot be loaded', async() => {
            // Restored afterwards, so the tests that follow load their strings.
            const getStrings = jest.spyOn(stringUtils, 'getStrings').mockRejectedValue(new Error('Strings unavailable'));
            try {
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(listItem(11));

                const panel = inspector();
                expect(within(panel).getByText('Arrow keys: move 1 mm')).toBeInTheDocument();
                expect(within(panel).getByText('Shift + arrow keys: move 5 mm')).toBeInTheDocument();
                expect(panel).not.toHaveTextContent('{$a}');
            } finally {
                getStrings.mockRestore();
            }
        });

        it('shows the page size under the page', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            expect(document.querySelector('.rearrange-canvas-column .rearrange-page-size'))
                .toHaveTextContent('210 \u{00D7} 297 mm');
        });
    });

    describe('zoom', () => {
        let clientWidth: jest.SpyInstance;

        /**
         * Renders the rearranger with the canvas a given width wide.
         *
         * @param width Available canvas width in pixels.
         * @returns The zoom controls group.
         */
        async function renderWithWidth(width: number): Promise<HTMLElement> {
            clientWidth = jest.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(width);
            render(<Rearrange {...baseProps} />);

            return screen.findByRole('group', {name: 'Zoom'});
        }

        /**
         * Returns the sizer that takes up the zoomed page size.
         *
         * @returns Sizer node.
         */
        function sizer(): HTMLElement {
            return (document.getElementById('pdf') as HTMLElement).parentElement as HTMLElement;
        }

        afterEach(() => {
            clientWidth.mockRestore();
        });

        it('fits the page to a narrow canvas by default', async() => {
            const controls = await renderWithWidth(400);

            // 210 mm is about 793.7 px, so the page is shown at 50%.
            expect(shownZoom()).toBe('Fit to page (50%)');
            expect(within(controls).getByRole('combobox', {name: 'Zoom level'})).toHaveValue('page');
            expect(document.getElementById('pdf')).toHaveStyle({transform: 'scale(0.5)', width: '210mm', height: '297mm'});
            expect(parseFloat(sizer().style.width)).toBeCloseTo(210 * 3.779527559055 * 0.5);
            expect(parseFloat(sizer().style.height)).toBeCloseTo(297 * 3.779527559055 * 0.5);
        });

        it('shows a page that already fits at its actual size', async() => {
            const controls = await renderWithWidth(1200);

            expect(shownZoom()).toBe('Fit to page (100%)');
            expect((document.getElementById('pdf') as HTMLElement).style.transform).toBe('');
        });

        it.each([
            ['25%', 0.25], ['50%', 0.5], ['75%', 0.75], ['100%', 1], ['125%', 1.25], ['150%', 1.5], ['200%', 2],
        ])('sizes the scrollable area to the scaled page at %s', async(label, scale) => {
            const controls = await renderWithWidth(1200);
            const pdf = document.getElementById('pdf') as HTMLElement;
            const shown = label === '100%' ? '100% (Actual size)' : label;
            // The page already fits at 100%, which is a fit until the 100% option is chosen.
            fireEvent.change(within(controls).getByRole('combobox', {name: 'Zoom level'}), {target: {value: '1'}});
            const direction = scale < 1 ? 'Zoom out' : 'Zoom in';
            for (let i = 0; i < 10 && shownZoom() !== shown; i++) {
                fireEvent.click(within(controls).getByRole('button', {name: direction}));
            }

            expect(shownZoom()).toBe(shown);
            // The page keeps its real size and is scaled from its top-left corner into a box of the scaled size,
            // so zooming out leaves no blank scrollable space and zooming in only scrolls the scaled page.
            expect(parseFloat(sizer().style.width)).toBeCloseTo(210 * 3.779527559055 * scale);
            expect(parseFloat(sizer().style.height)).toBeCloseTo(297 * 3.779527559055 * scale);
            expect(pdf.style.width).toBe('210mm');
            expect(pdf.style.height).toBe('297mm');
            expect(pdf.style.position).toBe('absolute');
            expect(pdf.style.transformOrigin).toBe('top left');
            expect(pdf.style.transform).toBe(scale === 1 ? '' : `scale(${scale})`);
        });

        it('keeps elements placed beyond the page reachable by not clipping the page', async() => {
            const props = {...baseProps, elements: [{...baseProps.elements[0], posx: 260, posy: 330}]};
            clientWidth = jest.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(400);
            render(<Rearrange {...props} />);
            await screen.findByRole('list');

            // The element stays inside the scrollable canvas; neither the page nor the sizer clips it.
            const pdf = document.getElementById('pdf') as HTMLElement;
            expect(pdf).toContainElement(canvasNode(11));
            expect(pdf.style.overflow).toBe('');
            expect((pdf.parentElement as HTMLElement).style.overflow).toBe('');
            expect(canvasNode(11).style.left).toBe(`${260 * 3.779527559055}px`);
            expect(canvasNode(11).style.top).toBe(`${330 * 3.779527559055}px`);

            fireEvent.click(listItem(11));
            expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
            expect((screen.getByRole('spinbutton', {name: 'X (mm)'}) as HTMLInputElement).value).toBe('260');
        });

        it('fits to the width left inside the canvas padding', async() => {
            const original = window.getComputedStyle.bind(window);
            const computedStyle = jest.spyOn(window, 'getComputedStyle').mockImplementation((element: Element, pseudo?: string | null) => {
                const style = original(element, pseudo);
                if (!element.classList.contains('rearrange-canvas-wrap')) {
                    return style;
                }

                return {paddingLeft: '10px', paddingRight: '10px', paddingTop: '0px', paddingBottom: '0px'} as CSSStyleDeclaration;
            });

            try {
                await renderWithWidth(400);

                // 380 px usable of 793.7 px is 47%, where 400 px would have been 50%.
                expect(shownZoom()).toBe('Fit to page (47%)');
            } finally {
                computedStyle.mockRestore();
            }
        });

        it('zooms in, out, to actual size and back to fit from the controls', async() => {
            const controls = await renderWithWidth(400);
            const zoomIn = within(controls).getByRole('button', {name: 'Zoom in'});
            const zoomOut = within(controls).getByRole('button', {name: 'Zoom out'});
            const mode = within(controls).getByRole('combobox', {name: 'Zoom level'});

            // From a fit, the buttons step from the fitted scale to the next step, which the select then shows.
            fireEvent.click(zoomIn);
            expect(shownZoom()).toBe('75%');
            expect(mode).toHaveValue('0.75');

            fireEvent.change(mode, {target: {value: '1'}});
            expect(shownZoom()).toBe('100% (Actual size)');
            expect(mode).toHaveValue('1');
            expect((document.getElementById('pdf') as HTMLElement).style.transform).toBe('');

            fireEvent.click(zoomIn);
            fireEvent.click(zoomIn);
            fireEvent.click(zoomIn);
            expect(shownZoom()).toBe('200%');
            expect(zoomIn).toHaveAttribute('aria-disabled', 'true');
            zoomIn.focus();
            fireEvent.click(zoomIn);
            expect(shownZoom()).toBe('200%');
            expect(zoomIn).toHaveFocus();

            for (let i = 0; i < 7; i++) {
                fireEvent.click(zoomOut);
            }
            expect(shownZoom()).toBe('25%');
            expect(zoomOut).toHaveAttribute('aria-disabled', 'true');
            expect(zoomIn).toHaveAttribute('aria-disabled', 'false');

            fireEvent.change(mode, {target: {value: 'page'}});
            expect(shownZoom()).toBe('Fit to page (50%)');
            expect(mode).toHaveValue('page');
        });

        it('shows the top of the page again when Fit to page is chosen after scrolling at a larger zoom', async() => {
            const controls = await renderWithWidth(400);
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            const mode = within(controls).getByRole('combobox', {name: 'Zoom level'});
            // jsdom does not scroll, so keep the scroll position as a plain property, like a browser would.
            Object.defineProperty(wrap, 'scrollTop', {value: 0, writable: true, configurable: true});
            Object.defineProperty(wrap, 'scrollLeft', {value: 0, writable: true, configurable: true});

            fireEvent.change(mode, {target: {value: '1'}});
            wrap.scrollTop = 119;
            wrap.scrollLeft = 30;
            fireEvent.change(mode, {target: {value: 'page'}});

            expect(wrap.scrollTop).toBe(0);
            expect(wrap.scrollLeft).toBe(0);
            expect(shownZoom()).toBe('Fit to page (50%)');
        });

        it('has one zoom dropdown between the zoom buttons, with no separate percentage or mode selector', async() => {
            const controls = await renderWithWidth(400);
            const select = within(controls).getByRole('combobox', {name: 'Zoom level'});

            expect(within(controls).getAllByRole('combobox')).toHaveLength(1);
            expect(controls.querySelector('.rearrange-zoom-level')).toBeNull();
            expect(Array.from(controls.querySelectorAll('button, select')).map(node => node.tagName.toLowerCase()
                + (node.getAttribute('aria-label') ?? ''))).toEqual(['buttonZoom out', 'selectZoom level', 'buttonZoom in']);
            expect(within(select).getAllByRole('option').map(option => option.textContent)).toEqual([
                'Fit to page (50%)',
                'Fit to width (50%)',
                '25%',
                '50%',
                '75%',
                '100% (Actual size)',
                '125%',
                '150%',
                '200%',
            ]);
        });

        it('appends the percentage to a Fit or Actual size translation that has no placeholder for it', async() => {
            mockString('zoomfitwidth', 'mod_customcert', 'Fit to width');
            mockString('zoomfitpage', 'mod_customcert', 'Fit to page');
            mockString('zoomactualsize', 'mod_customcert', 'Actual size');
            const controls = await renderWithWidth(400);
            const select = within(controls).getByRole('combobox', {name: 'Zoom level'});
            const status = controls.querySelector('[aria-live="polite"]');
            // The strings load after the first render, which shows the English fallbacks.
            const options = () => Array.from(select.querySelectorAll('option')).map(option => option.textContent);

            await waitFor(() => {
                expect(options()).toEqual([
                    'Fit to page (50%)', 'Fit to width (50%)', '25%', '50%', '75%', 'Actual size (100%)', '125%', '150%', '200%',
                ]);
            });
            expect(status).toHaveTextContent('Fit to page (50%)');
            fireEvent.change(select, {target: {value: 'width'}});
            expect(status).toHaveTextContent('Fit to width (50%)');
            fireEvent.change(select, {target: {value: '1'}});
            expect(shownZoom()).toBe('Actual size (100%)');
            expect(status).toHaveTextContent('Actual size (100%)');
        });

        it('keeps the dropdown in step with the zoom when fitting, stepping and choosing an option', async() => {
            const controls = await renderWithWidth(400);
            const select = within(controls).getByRole('combobox', {name: 'Zoom level'}) as HTMLSelectElement;

            expect(select).toHaveValue('page');
            fireEvent.change(select, {target: {value: 'width'}});
            expect(select).toHaveValue('width');
            expect(shownZoom()).toBe('Fit to width (50%)');

            // Zooming out from a fit of 50% goes to the step below it, never to a blank or unlisted value.
            fireEvent.click(within(controls).getByRole('button', {name: 'Zoom out'}));
            expect(select).toHaveValue('0.25');
            expect(select.selectedIndex).toBeGreaterThanOrEqual(0);

            fireEvent.change(select, {target: {value: '1.5'}});
            expect(select).toHaveValue('1.5');
            expect(document.getElementById('pdf')).toHaveStyle({transform: 'scale(1.5)'});

            // An unknown value leaves the zoom as it was.
            fireEvent.change(select, {target: {value: 'bogus'}});
            expect(document.getElementById('pdf')).toHaveStyle({transform: 'scale(1.5)'});
        });

        it('announces the new zoom when the buttons change it', async() => {
            const controls = await renderWithWidth(400);
            const status = controls.querySelector('[aria-live="polite"]') as HTMLElement;

            expect(status).toHaveTextContent('Fit to page (50%)');
            fireEvent.click(within(controls).getByRole('button', {name: 'Zoom in'}));
            expect(status).toHaveTextContent('75%');
        });

        describe('with a canvas of limited height', () => {
            let clientHeight: jest.SpyInstance;

            beforeEach(() => {
                clientHeight = jest.spyOn(Element.prototype, 'clientHeight', 'get').mockReturnValue(600);
            });

            afterEach(() => {
                clientHeight.mockRestore();
            });

            it('fits the whole page, height as well as width, with Fit to page', async() => {
                await renderWithWidth(1200);

                // 297 mm is about 1122.5 px, so 600 px high gives 53%, where the width alone would give 100%.
                expect(shownZoom()).toBe('Fit to page (53%)');
                expect(parseFloat(sizer().style.height)).toBeLessThanOrEqual(600);
            });

            it('fits only the width with Fit to width, which may need vertical scrolling', async() => {
                const controls = await renderWithWidth(1200);

                fireEvent.change(within(controls).getByRole('combobox', {name: 'Zoom level'}), {target: {value: 'width'}});
                expect(shownZoom()).toBe('Fit to width (100%)');

                fireEvent.change(within(controls).getByRole('combobox', {name: 'Zoom level'}), {target: {value: 'page'}});
                expect(shownZoom()).toBe('Fit to page (53%)');
            });

            it('leaves the canvas padding out of the available height', async() => {
                const original = window.getComputedStyle.bind(window);
                const computedStyle = jest.spyOn(window, 'getComputedStyle').mockImplementation((element: Element, pseudo?: string | null) => {
                    const style = original(element, pseudo);
                    if (!element.classList.contains('rearrange-canvas-wrap')) {
                        return style;
                    }

                    return {paddingLeft: '0px', paddingRight: '0px', paddingTop: '50px', paddingBottom: '50px'} as CSSStyleDeclaration;
                });

                try {
                    await renderWithWidth(1200);

                    // 500 px usable of 1122.5 px is 44%.
                    expect(shownZoom()).toBe('Fit to page (44%)');
                } finally {
                    computedStyle.mockRestore();
                }
            });

            it('keeps the fit while elements are selected, without changing positions', async() => {
                await renderWithWidth(1200);
                const {left, top} = canvasNode(11).style;

                fireEvent.click(listItem(11));
                expect(shownZoom()).toBe('Fit to page (53%)');
                expect(canvasNode(11).style.left).toBe(left);
                expect(canvasNode(11).style.top).toBe(top);
            });
        });

        describe('when the canvas is resized', () => {
            const originalObserver = global.ResizeObserver;
            let callbacks: ResizeObserverCallback[];

            beforeEach(() => {
                callbacks = [];
                global.ResizeObserver = class {
                    constructor(callback: ResizeObserverCallback) {
                        callbacks.push(callback);
                    }

                    observe() {}

                    unobserve() {}

                    disconnect() {}
                } as unknown as typeof ResizeObserver;
            });

            afterEach(() => {
                global.ResizeObserver = originalObserver;
            });

            /**
             * Resizes the canvas and notifies every observer.
             *
             * @param width New canvas width in pixels.
             */
            function resizeCanvas(width: number) {
                clientWidth.mockReturnValue(width);
                act(() => {
                    callbacks.forEach(callback => {
                        callback([], {} as ResizeObserver);
                    });
                });
            }

            it('refits the page while in fit mode without changing positions', async() => {
                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                expectRedirect({url: baseProps.editurl});
                await renderWithWidth(400);
                const {left, top} = canvasNode(11).style;
                fireEvent.click(listItem(11));
                expect(shownZoom()).toBe('Fit to page (50%)');

                resizeCanvas(1200);
                expect(shownZoom()).toBe('Fit to page (100%)');
                resizeCanvas(300);
                expect(shownZoom()).toBe('Fit to page (37%)');

                expect(canvasNode(11).style.left).toBe(left);
                expect(canvasNode(11).style.top).toBe(top);
                expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');

                await act(async() => {
                    fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
                });
                expect(savePositions).toHaveBeenCalledWith(7, [
                    {id: 11, posx: 20, posy: 30},
                    {id: 12, posx: 40, posy: 60},
                ]);
            });

            it('keeps a manual zoom when the canvas is resized', async() => {
                const controls = await renderWithWidth(400);
                const left = canvasNode(12).style.left;
                fireEvent.click(within(controls).getByRole('button', {name: 'Zoom in'}));
                fireEvent.click(listItem(12));
                expect(shownZoom()).toBe('75%');

                resizeCanvas(1200);
                resizeCanvas(250);

                expect(shownZoom()).toBe('75%');
                expect(within(controls).getByRole('combobox', {name: 'Zoom level'})).toHaveValue('0.75');
                expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
                expect(canvasNode(12).style.left).toBe(left);
            });
        });

        it('keeps stored positions and keyboard movement unchanged when zooming', async() => {
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            expectRedirect({url: baseProps.editurl});
            const controls = await renderWithWidth(400);
            const {left, top} = canvasNode(11).style;

            fireEvent.click(within(controls).getByRole('button', {name: 'Zoom in'}));
            fireEvent.change(within(controls).getByRole('combobox', {name: 'Zoom level'}), {target: {value: '1'}});
            fireEvent.click(within(controls).getByRole('button', {name: 'Zoom in'}));
            fireEvent.click(within(controls).getByRole('button', {name: 'Zoom in'}));
            expect(canvasNode(11).style.left).toBe(left);
            expect(canvasNode(11).style.top).toBe(top);

            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, [
                {id: 11, posx: 21, posy: 30},
                {id: 12, posx: 40, posy: 60},
            ]);
        });
    });
    describe('adding an element', () => {
        const createdElement: SaveElementResult = {
            id: 21,
            name: 'New heading',
            posx: 15,
            posy: 25,
            width: null,
            refpoint: 0,
            alignment: 'L',
            html: '<span class="preview">New heading preview</span>',
        };

        beforeEach(() => {
            mockString('undo', 'mod_customcert', 'Undo');
            mockString('redo', 'mod_customcert', 'Redo');
        });

        /**
         * Mocks the add element form fragment and the creation request.
         *
         * @param create Handles the creation request, defaulting to creating the element.
         * @returns The mocked request function.
         */
        function mockAdd(create: () => Promise<SaveElementResult> = async() => createdElement): jest.SpyInstance {
            return jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
                if (request.methodname === 'core_get_fragment') {
                    return {
                        html: '<form id="editelementform"><input name="name" value="New heading" />'
                            + '<button type="submit" id="id_savechanges">Save</button>'
                            + '<button type="button" id="id_cancel">Cancel form</button></form>',
                        javascript: '',
                    };
                }
                if (request.methodname === 'mod_customcert_add_element') {
                    return create();
                }
                throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
            });
        }

        /**
         * Requests of one web service method.
         *
         * @param fetchOne The mocked request function.
         * @param methodname Web service method.
         * @returns The calls.
         */
        function callsOf(fetchOne: jest.SpyInstance, methodname: string) {
            return fetchOne.mock.calls.filter(([request]) => request.methodname === methodname);
        }

        /**
         * Opens the add element form for the chosen type from the Add element picker.
         *
         * @param type Element type to choose.
         */
        async function openAddForm(type = 'studentname') {
            fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
            await act(async() => {
                fireEvent.click(document.querySelector(`.rearrange-add-menu-item[data-elementtype="${type}"]`) as HTMLElement);
            });
            await screen.findByRole('button', {name: 'Save'});
        }

        /**
         * Submits the open form.
         */
        async function submitForm() {
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save'}));
            });
        }

        /**
         * The save status text shown with the save buttons.
         *
         * @returns Status text.
         */
        function saveStatus(): string {
            return document.querySelector('.rearrange-save-status-text')?.textContent ?? '';
        }

        it('labels the add button with visible text and a decorative plus, with no icon-only name', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});

            expect(add).toHaveTextContent('+ Add element');
            expect(add.querySelector('[aria-hidden="true"]')).toHaveTextContent('+');
            expect(add).not.toHaveAttribute('aria-label');
            expect(add).not.toHaveAttribute('title');
            expect(add).toHaveClass('btn-sm');
            expect(add).toHaveAttribute('aria-expanded', 'false');
        });

        it('offers the available element types and Add element, also on an empty page', async() => {
            render(<Rearrange {...baseProps} elements={[]} />);
            await screen.findByText('There are no elements on this page.');

            // The type picker is closed until Add element is used, so it takes no room in the panel.
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
            const add = screen.getByRole('button', {name: 'Add element'});
            expect(add).toBeEnabled();
            expect(add).toHaveAttribute('aria-expanded', 'false');

            fireEvent.click(add);
            const picker = screen.getByRole('list', {name: 'Element type'});
            expect(add).toHaveAttribute('aria-expanded', 'true');
            expect(within(picker).getAllByRole('button').map(item => item.textContent)).toEqual(['Student name', 'Text']);
        });

        it('closes the type picker with Escape, returning focus to Add element, and when focus leaves it', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});

            fireEvent.click(add);
            const item = document.querySelector('.rearrange-add-menu-item') as HTMLElement;
            item.focus();
            fireEvent.keyDown(item, {key: 'Escape'});
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
            expect(add).toHaveFocus();

            fireEvent.click(add);
            expect(screen.getByRole('list', {name: 'Element type'})).toBeInTheDocument();
            fireEvent.blur(add, {relatedTarget: listItem(11)});
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
        });

        it('treats Shift+ArrowDown and Shift+Escape in the type picker like the plain keys', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});

            fireEvent.click(add);
            add.focus();
            const [first, second] = Array.from(document.querySelectorAll<HTMLElement>('.rearrange-add-menu-item'));
            fireEvent.keyDown(add, {key: 'ArrowDown', shiftKey: true});
            expect(first).toHaveFocus();
            fireEvent.keyDown(first, {key: 'ArrowDown', shiftKey: true});
            expect(second).toHaveFocus();

            fireEvent.keyDown(second, {key: 'Escape', shiftKey: true});
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
            expect(add).toHaveFocus();
        });

        it('closes the type picker with a plain Escape on the Add element button, and leaves a composing, Ctrl, Cmd, Alt or handled one', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});
            const picker = () => screen.queryByRole('list', {name: 'Element type'});

            fireEvent.click(add);
            add.focus();
            fireEvent.keyDown(add, {key: 'Escape', isComposing: true});
            fireEvent.keyDown(add, {key: 'Escape', keyCode: 229});
            fireEvent.keyDown(add, {key: 'Escape', ctrlKey: true});
            fireEvent.keyDown(add, {key: 'Escape', metaKey: true});
            fireEvent.keyDown(add, {key: 'Escape', altKey: true});
            // Something else handled this one before the picker saw it.
            const claim = (event: KeyboardEvent) => {
                event.preventDefault();
            };
            document.addEventListener('keydown', claim, {capture: true});
            try {
                fireEvent.keyDown(add, {key: 'Escape'});
            } finally {
                document.removeEventListener('keydown', claim, {capture: true});
            }
            expect(picker()).toBeInTheDocument();

            fireEvent.keyDown(add, {key: 'Escape'});
            expect(picker()).not.toBeInTheDocument();
            expect(add).toHaveFocus();
        });

        it('moves between the types with the arrow keys, Home and End, and leaves the elements where they are', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(canvasNode(11));
            const add = screen.getByRole('button', {name: 'Add element'});
            const before = canvasNode(11).getAttribute('style');

            fireEvent.click(add);
            add.focus();
            const [first, second] = Array.from(document.querySelectorAll<HTMLElement>('.rearrange-add-menu-item'));

            expect(fireEvent.keyDown(add, {key: 'ArrowDown'})).toBe(false);
            expect(first).toHaveFocus();
            expect(fireEvent.keyDown(first, {key: 'ArrowDown'})).toBe(false);
            expect(second).toHaveFocus();
            fireEvent.keyDown(second, {key: 'ArrowDown'});
            expect(first).toHaveFocus();
            fireEvent.keyDown(first, {key: 'ArrowUp'});
            expect(second).toHaveFocus();
            fireEvent.keyDown(second, {key: 'Home'});
            expect(first).toHaveFocus();
            fireEvent.keyDown(first, {key: 'End'});
            expect(second).toHaveFocus();

            expect(screen.getByRole('list', {name: 'Element type'})).toBeInTheDocument();
            expect(canvasNode(11).getAttribute('style')).toEqual(before);
            expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');
        });

        it('keeps the type picker open while Tab and Shift+Tab move through it, and closes it when focus leaves', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});
            const picker = () => screen.queryByRole('list', {name: 'Element type'});

            fireEvent.click(add);
            const options = Array.from(document.querySelectorAll<HTMLElement>('.rearrange-add-menu-item'));
            const [first, second] = options;
            // The browser's Tab order, which the picker leaves alone: before, Add element, the types, then after.
            const tabbable = Array.from(document.querySelectorAll<HTMLElement>('button, input, select, textarea, a[href], [tabindex]'))
                .filter(element => element.tabIndex >= 0 && !element.hasAttribute('disabled') && !element.hidden);
            const previous = tabbable[tabbable.indexOf(add) - 1];
            const next = tabbable[tabbable.indexOf(options[options.length - 1]) + 1];
            expect(previous).toBe(screen.getByRole('switch'));
            expect(tabbable.slice(tabbable.indexOf(add), tabbable.indexOf(add) + options.length + 1)).toEqual([add, ...options]);
            expect(next).toBe(listItem(11));
            for (const option of options) {
                expect(option).not.toBeDisabled();
                expect(option).not.toHaveAttribute('tabindex', '-1');
                expect(option).toBeVisible();
            }

            // Tab does not move focus in jsdom, so the press is checked to be left to the browser, and the focus move
            // it makes is done with focus(), which sends the blur, with its destination, that the picker reacts to.
            const tab = (from: HTMLElement, to: HTMLElement, shiftKey: boolean) => {
                expect(fireEvent.keyDown(from, {key: 'Tab', shiftKey})).toBe(true);
                act(() => {
                    to.focus();
                });
                expect(to).toHaveFocus();
            };

            act(() => {
                add.focus();
            });
            tab(add, first, false);
            tab(first, second, false);
            tab(second, first, true);
            tab(first, add, true);
            expect(picker()).toBeInTheDocument();

            tab(add, previous, true);
            expect(picker()).not.toBeInTheDocument();

            fireEvent.click(add);
            const last = Array.from(document.querySelectorAll<HTMLElement>('.rearrange-add-menu-item')).pop() as HTMLElement;
            act(() => {
                last.focus();
            });
            expect(picker()).toBeInTheDocument();
            tab(last, next, false);
            expect(picker()).not.toBeInTheDocument();
        });

        it.each([
            ['Enter', 2, 'text'],
            [' ', 1, 'studentname'],
        ])('opens the form for the type chosen with the arrow keys and then %j', async(key, arrows, type) => {
            const fetchOne = mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});

            fireEvent.click(add);
            add.focus();
            for (let index = 0; index < arrows; index++) {
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'ArrowDown'});
            }

            // Enter or Space on a button is not turned into a click in jsdom, as a browser does when the press is not
            // prevented: on keydown for Enter, and on keyup for Space. So the press must reach the browser unprevented.
            const target = document.activeElement as HTMLElement;
            expect(target).toHaveAttribute('data-elementtype', type);
            await act(async() => {
                expect(fireEvent.keyDown(target, {key})).toBe(true);
                if (key === ' ') {
                    expect(fireEvent.keyUp(target, {key})).toBe(true);
                }
                fireEvent.click(target);
            });
            await screen.findByRole('button', {name: 'Save'});

            expect(screen.getByRole('dialog', {name: 'Add element'})).toBeInTheDocument();
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
            expect(callsOf(fetchOne, 'core_get_fragment')).toHaveLength(1);
            expect(callsOf(fetchOne, 'core_get_fragment')[0][0].args.args).toContainEqual({name: 'element', value: type});
        });

        it('leaves composing, Ctrl, Cmd, Alt and handled arrow keys in the type picker alone, and Tab to the browser', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});

            fireEvent.click(add);
            const first = document.querySelector('.rearrange-add-menu-item') as HTMLElement;
            first.focus();
            for (const init of [{isComposing: true}, {keyCode: 229}, {ctrlKey: true}, {metaKey: true}, {altKey: true}]) {
                expect(fireEvent.keyDown(first, {key: 'ArrowDown', ...init})).toBe(true);
            }

            const claim = (event: KeyboardEvent) => {
                event.preventDefault();
            };
            document.addEventListener('keydown', claim, {capture: true});
            try {
                fireEvent.keyDown(first, {key: 'ArrowDown'});
            } finally {
                document.removeEventListener('keydown', claim, {capture: true});
            }

            expect(first).toHaveFocus();
            expect(fireEvent.keyDown(first, {key: 'Tab'})).toBe(true);
            expect(fireEvent.keyDown(first, {key: 'Enter'})).toBe(true);
            expect(screen.getByRole('list', {name: 'Element type'})).toBeInTheDocument();
        });

        it('is not handled by Bootstrap\'s dropdown handler, so no key pressed in the type picker throws', async() => {
            // Bootstrap's delegated `.dropdown-menu` handler prevents the default of Escape and the up and down arrows,
            // then throws for a menu with no Bootstrap toggle. Load the real bundle, and take its listeners off again.
            type Registration = [EventTarget, string, EventListenerOrEventListenerObject | null, boolean | AddEventListenerOptions | undefined];
            const registered: Registration[] = [];
            const spies = [document, globalThis].map((target: EventTarget) => {
                const original = target.addEventListener.bind(target);

                return jest.spyOn(target, 'addEventListener').mockImplementation((type, listener, options) => {
                    registered.push([target, type, listener, options]);
                    original(type, listener, options);
                });
            });
            // As in a browser, an error thrown by a listener is only reported; any that is, fails the test below.
            const errors: unknown[] = [];
            const collectError = (event: ErrorEvent) => {
                errors.push(event.error);
                event.preventDefault();
            };
            globalThis.addEventListener('error', collectError);
            try {
                jest.isolateModules(() => {
                    jest.requireActual('bootstrap/dist/js/bootstrap.bundle.js');
                });
                for (const spy of spies) {
                    spy.mockRestore();
                }
                render(<Rearrange {...baseProps} />);
                await screen.findByRole('list');
                fireEvent.click(canvasNode(11));
                const before = canvasNode(11).getAttribute('style');
                const add = screen.getByRole('button', {name: 'Add element'});
                fireEvent.click(add);
                const picker = screen.getByRole('list', {name: 'Element type'});

                // The real bundle acts on a keydown in a `.dropdown-menu`, which shows it is loaded and listening.
                const probe = document.createElement('ul');
                probe.className = 'dropdown-menu';
                document.body.append(probe);
                fireEvent.keyDown(probe, {key: 'Escape'});
                probe.remove();
                expect(errors).toHaveLength(1);
                errors.length = 0;

                const keys: KeyboardEventInit[] = [];
                for (const key of ['Escape', 'ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'Tab', 'Enter', ' ']) {
                    keys.push(
                        {key},
                        {key, isComposing: true},
                        {key, keyCode: 229},
                        {key, ctrlKey: true},
                        {key, metaKey: true},
                        {key, altKey: true},
                        {key, shiftKey: true},
                    );
                }

                // Every key but a plain Escape leaves the picker open, whichever of its controls has focus.
                for (const target of [add, ...Array.from(picker.querySelectorAll<HTMLElement>('.rearrange-add-menu-item'))]) {
                    for (const init of keys.filter(({key, isComposing, keyCode, ctrlKey, metaKey, altKey}) =>
                        key !== 'Escape' || isComposing || keyCode || ctrlKey || metaKey || altKey)) {
                        target.focus();
                        fireEvent.keyDown(target, init);
                    }
                }

                expect(errors).toEqual([]);
                expect(screen.getByRole('list', {name: 'Element type'})).toBeInTheDocument();
                expect(canvasNode(11).getAttribute('style')).toEqual(before);
                expect(listItem(11)).toHaveAttribute('aria-pressed', 'true');

                const item = document.querySelector('.rearrange-add-menu-item') as HTMLElement;
                item.focus();
                fireEvent.keyDown(item, {key: 'Escape'});
                expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
                expect(add).toHaveFocus();
                expect(errors).toEqual([]);

                // The Add element button is not in the list, so a plain Escape there closes it the same way.
                fireEvent.click(add);
                fireEvent.keyDown(add, {key: 'Escape'});
                expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
                expect(errors).toEqual([]);
            } finally {
                for (const spy of spies) {
                    spy.mockRestore();
                }
                for (const [target, type, listener, options] of registered) {
                    target.removeEventListener(type, listener, options);
                }
                globalThis.removeEventListener('error', collectError);
            }
        });

        it('does not use Bootstrap\'s dropdown classes for the type picker', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.click(screen.getByRole('button', {name: 'Add element'}));

            expect(document.querySelector('.rearrange-add-element .dropdown-menu, .rearrange-add-element .dropdown-item')).toBeNull();
        });

        it('keeps the type picker open when focus leaves with no known destination, so a click on a type still lands', async() => {
            const fetchOne = mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
            const [first, second] = Array.from(document.querySelectorAll<HTMLElement>('.rearrange-add-menu-item'));
            first.focus();
            // As in Safari, which reports no relatedTarget before the click on another type reaches it.
            fireEvent.blur(first, {relatedTarget: null});
            expect(screen.getByRole('list', {name: 'Element type'})).toBeInTheDocument();

            fireEvent.click(second);
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
            await waitFor(() => {
                expect(fetchOne).toHaveBeenCalled();
            });
        });

        it('closes the type picker on a press or Escape outside it, as in Safari where a click does not focus it', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const add = screen.getByRole('button', {name: 'Add element'});
            const picker = () => screen.queryByRole('list', {name: 'Element type'});

            fireEvent.click(add);
            // Presses inside the picker and on its button do not close it.
            fireEvent.pointerDown(add);
            fireEvent.pointerDown(document.querySelector('.rearrange-add-menu-item') as HTMLElement);
            expect(picker()).toBeInTheDocument();
            fireEvent.pointerDown(document.body);
            expect(picker()).not.toBeInTheDocument();

            fireEvent.click(add);
            expect(picker()).toBeInTheDocument();
            fireEvent.keyDown(document.body, {key: 'Escape'});
            expect(picker()).not.toBeInTheDocument();

            fireEvent.click(add);
            fireEvent.keyDown(document.body, {key: 'Enter'});
            expect(picker()).toBeInTheDocument();
        });

        it('cannot add an element when no element types are available', async() => {
            render(<Rearrange {...baseProps} elementtypes={[]} />);
            await screen.findByRole('list');

            expect(screen.getByRole('button', {name: 'Add element'})).toBeDisabled();
        });

        it('loads the form for the chosen type on the current page', async() => {
            const fetchOne = mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            await openAddForm('text');

            expect(screen.getByRole('dialog', {name: 'Add element'})).toBeInTheDocument();
            expect(screen.queryByRole('list', {name: 'Element type'})).not.toBeInTheDocument();
            expect(fetchOne).toHaveBeenCalledWith(expect.objectContaining({
                methodname: 'core_get_fragment',
                args: expect.objectContaining({
                    callback: 'addelement',
                    contextid: 42,
                    args: [
                        {name: 'templateid', value: '7'},
                        {name: 'pageid', value: '3'},
                        {name: 'element', value: 'text'},
                    ],
                }),
            }));
        });

        it('creates nothing when the form is dismissed', async() => {
            const fetchOne = mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const addButton = screen.getByRole('button', {name: 'Add element'});
            addButton.focus();

            await openAddForm();
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel form'}));
            });
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expect(addButton).toHaveFocus();

            await openAddForm();
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Close'}));
            });
            await openAddForm();
            await act(async() => {
                fireEvent.keyDown(document, {key: 'Escape'});
            });

            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expect(callsOf(fetchOne, 'mod_customcert_add_element')).toHaveLength(0);
            expect(document.querySelectorAll('#pdf .element')).toHaveLength(2);
            expect(saveStatus()).toBe('');
        });

        it('adds the created element to the list and preview and selects it', async() => {
            const fetchOne = mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            await openAddForm('text');
            await submitForm();

            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });
            expect(callsOf(fetchOne, 'mod_customcert_add_element')).toEqual([[expect.objectContaining({
                args: {
                    templateid: 7,
                    pageid: 3,
                    element: 'text',
                    values: [{name: 'name', value: 'New heading'}],
                },
            })]]);
            expect(canvasOrder()).toEqual(['element-11', 'element-12', 'element-21']);
            expect(within(canvasNode(21)).getByText('New heading preview')).toBeInTheDocument();
            expect(listItem(21)).toHaveTextContent('New heading');
            expect(listItem(21)).toHaveAttribute('aria-pressed', 'true');
            expect(canvasNode(21)).toHaveClass('is-selected');
            expect(screen.getByText('Selected element: New heading')).toBeInTheDocument();
            expect(saveStatus()).toBe('');
        });

        it('adds to an empty page', async() => {
            mockAdd();
            render(<Rearrange {...baseProps} elements={[]} />);
            await screen.findByText('There are no elements on this page.');

            await openAddForm();
            await submitForm();

            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });
            expect(screen.queryByText('There are no elements on this page.')).not.toBeInTheDocument();
            expect(canvasOrder()).toEqual(['element-21']);
            expect(listItem(21)).toHaveAttribute('aria-pressed', 'true');
        });

        it('keeps unsaved moves unsaved, zoom and scroll, and does not treat the new element as unsaved', async() => {
            mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            fireEvent.click(screen.getByRole('button', {name: 'Zoom in'}));
            const zoomLevel = shownZoom();
            const left = canvasNode(11).style.left;
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            wrap.scrollLeft = 30;
            wrap.scrollTop = 40;

            await openAddForm();
            await submitForm();
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });

            // The move of element 11 is still unsaved and keeps its position.
            expect(saveStatus()).toBe('Unsaved changes');
            expect(canvasNode(11).style.left).toBe(left);
            expect(shownZoom()).toBe(zoomLevel);
            expect(wrap.scrollLeft).toBe(30);
            expect(wrap.scrollTop).toBe(40);

            // Only the move is sent for saving as a change; the new element is sent at its persisted position.
            const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, [
                {id: 11, posx: 21, posy: 30},
                {id: 12, posx: 40, posy: 60},
                {id: 21, posx: 15, posy: 25},
            ]);
            expect(saveStatus()).toBe('Saved');
        });

        it('is not unsaved after adding when nothing else was moved, so Cancel does not ask', async() => {
            mockAdd();
            const saveCancelPromise = jest.fn().mockResolvedValue(undefined);
            mockAmdModule('core/notification', {exception: jest.fn(), saveCancelPromise});
            expectRedirect({url: baseProps.editurl});
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            await openAddForm();
            await submitForm();
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });

            const event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event);
            expect(event.defaultPrevented).toBe(false);
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel'}));
            });
            expect(saveCancelPromise).not.toHaveBeenCalled();
        });

        it('tracks a later move of the new element as an unsaved change from its persisted position', async() => {
            mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            await openAddForm();
            await submitForm();
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });

            fireEvent.keyDown(canvasNode(21), {key: 'ArrowRight'});
            expect(saveStatus()).toBe('Unsaved changes');

            fireEvent.keyDown(canvasNode(21), {key: 'ArrowLeft'});
            expect(saveStatus()).toBe('');
        });

        it('keeps the saved position of an element added while a save is in flight, so a later move of it is unsaved', async() => {
            mockAdd();
            let finish: () => void = () => undefined;
            const savePositions = jest.spyOn(repository, 'savePositions').mockImplementation(() => new Promise<void>(resolve => {
                finish = resolve;
            }));
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});

            // The save sends elements 11 and 12 only, and the form creates element 21 before it completes.
            // Clicking Save and continue while the Add element dialogue is open deliberately bypasses the normal
            // modal interaction restrictions, to verify that overlapping saves preserve the new element's persisted position.
            await openAddForm();
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            await submitForm();
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });
            expect(savePositions).toHaveBeenCalledWith(7, [
                {id: 11, posx: 21, posy: 30},
                {id: 12, posx: 40, posy: 60},
            ]);
            await act(async() => {
                finish();
            });
            expect(saveStatus()).toBe('Saved');

            // The save confirmed the snapshot without discarding the saved position of the new element.
            fireEvent.keyDown(canvasNode(21), {key: 'ArrowRight'});
            expect(saveStatus()).toBe('Unsaved changes');
            fireEvent.keyDown(canvasNode(21), {key: 'ArrowLeft'});
            expect(saveStatus()).toBe('Saved');
        });

        it('does not let undo or redo reverse the creation, only earlier moves', async() => {
            mockAdd();
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            const undo = screen.getByRole('button', {name: 'Undo'});

            await openAddForm();
            // History is frozen while the form is open.
            expect(undo).toHaveAttribute('aria-disabled', 'true');
            await submitForm();
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });

            expect(undo).toHaveAttribute('aria-disabled', 'false');
            fireEvent.click(undo);
            expect(canvasNode(11)).toBeInTheDocument();
            expect(canvasNode(21)).toBeInTheDocument();
            expect(listItem(21)).toBeInTheDocument();
            expect(saveStatus()).toBe('');
            expect(undo).toHaveAttribute('aria-disabled', 'true');
            expect(screen.getByRole('button', {name: 'Redo'})).toHaveAttribute('aria-disabled', 'false');
            fireEvent.click(screen.getByRole('button', {name: 'Redo'}));
            expect(canvasNode(21)).toBeInTheDocument();
            expect(saveStatus()).toBe('Unsaved changes');
        });

        it('keeps the form and editor state when creation fails, and a retry creates one element', async() => {
            const notify = jest.spyOn(repository, 'notifyException');
            let attempts = 0;
            const fetchOne = mockAdd(async() => {
                attempts += 1;
                if (attempts === 1) {
                    throw new Error('Invalid element values');
                }

                return createdElement;
            });
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            await openAddForm();
            const name = document.querySelector<HTMLInputElement>('input[name="name"]') as HTMLInputElement;
            fireEvent.change(name, {target: {value: 'Typed heading'}});

            await submitForm();

            await waitFor(() => {
                expect(notify).toHaveBeenCalledWith(expect.objectContaining({message: 'Invalid element values'}));
            });
            expect(screen.getByRole('dialog')).toBeInTheDocument();
            expect(name.value).toBe('Typed heading');
            expect(screen.getByRole('button', {name: 'Save'})).toBeEnabled();
            expect(document.querySelectorAll('#pdf .element')).toHaveLength(2);
            expect(saveStatus()).toBe('Unsaved changes');

            await submitForm();

            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });
            expect(callsOf(fetchOne, 'mod_customcert_add_element')).toHaveLength(2);
            expect(document.querySelectorAll('#pdf .element')).toHaveLength(3);
            expect(document.querySelectorAll('#pdf #element-21')).toHaveLength(1);
        });

        it('keeps selection, unsaved moves, zoom, scroll and undo history when creation fails or is cancelled', async() => {
            const notify = jest.spyOn(repository, 'notifyException');
            mockAdd(async() => {
                throw new Error('Invalid element values');
            });
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});
            fireEvent.click(listItem(12));
            fireEvent.click(screen.getByRole('button', {name: 'Zoom in'}));
            const zoomLevel = shownZoom();
            const left = canvasNode(11).style.left;
            const wrap = document.querySelector('.rearrange-canvas-wrap') as HTMLElement;
            wrap.scrollLeft = 30;
            wrap.scrollTop = 40;
            const expectEditorUnchanged = () => {
                expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
                expect(canvasNode(12)).toHaveClass('is-selected');
                expect(canvasNode(11).style.left).toBe(left);
                expect(saveStatus()).toBe('Unsaved changes');
                expect(shownZoom()).toBe(zoomLevel);
                expect(wrap.scrollLeft).toBe(30);
                expect(wrap.scrollTop).toBe(40);
                expect(document.querySelectorAll('#pdf .element')).toHaveLength(2);
            };

            await openAddForm();
            await submitForm();
            await waitFor(() => {
                expect(notify).toHaveBeenCalled();
            });
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Cancel form'}));
            });
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expectEditorUnchanged();

            // The earlier move is still the one undo reverses, and redo restores it.
            fireEvent.click(screen.getByRole('button', {name: 'Undo'}));
            expect(saveStatus()).toBe('');
            fireEvent.click(screen.getByRole('button', {name: 'Redo'}));
            expect(canvasNode(11).style.left).toBe(left);
            expect(saveStatus()).toBe('Unsaved changes');
        });

        it('sends one creation request however many times the form is submitted while it is in flight', async() => {
            let finish: (element: SaveElementResult) => void = () => undefined;
            const fetchOne = mockAdd(() => new Promise<SaveElementResult>(resolve => {
                finish = resolve;
            }));
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            await openAddForm();

            const save = screen.getByRole('button', {name: 'Save'});
            await act(async() => {
                fireEvent.click(save);
                fireEvent.click(save);
                fireEvent.click(save);
            });
            expect(callsOf(fetchOne, 'mod_customcert_add_element')).toHaveLength(1);

            await act(async() => {
                finish(createdElement);
            });
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });
            expect(document.querySelectorAll('#pdf #element-21')).toHaveLength(1);
        });

        it('cannot be started again while the form is open or positions are saving', async() => {
            mockAdd();
            let finish: () => void = () => undefined;
            jest.spyOn(repository, 'savePositions').mockImplementation(() => new Promise<void>(resolve => {
                finish = resolve;
            }));
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            fireEvent.keyDown(canvasNode(11), {key: 'ArrowRight'});

            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
            });
            expect(screen.getByRole('button', {name: 'Add element'})).toBeDisabled();

            await act(async() => {
                finish();
            });
            await waitFor(() => {
                expect(screen.getByRole('button', {name: 'Add element'})).toBeEnabled();
            });
        });
    });

    describe('page border', () => {
        const borderHtml = (colour: string, width: number) => '<div style="font-family: times; '
            + `color: ${colour}; font-size: 12pt; width: ${width}mm"></div>`;
        const border = {
            id: 31,
            type: 'border',
            name: 'Border',
            posx: 0,
            posy: 0,
            width: 4,
            refpoint: 0,
            alignment: 'L',
            html: borderHtml('#ff0000', 4),
        };
        const props = {...baseProps, elements: [...baseProps.elements, border]};

        beforeEach(() => {
            mockString('undo', 'mod_customcert', 'Undo');
            mockString('redo', 'mod_customcert', 'Redo');
            mockString('showmarginguides', 'mod_customcert', 'Show margin guides');
        });

        /**
         * Returns the border overlays drawn on the page.
         *
         * @returns Overlay nodes.
         */
        function overlays(): HTMLElement[] {
            return Array.from(document.querySelectorAll<HTMLElement>('#pdf .rearrange-page-border'));
        }

        /**
         * Reads the inset line an overlay draws.
         *
         * @param overlay Overlay node.
         * @returns The width of the line in unscaled page pixels and its colour.
         */
        function line(overlay: HTMLElement): {px: number; colour: string} {
            const match = /inset 0(?:px)? 0(?:px)? 0(?:px)? ([\d.]+)px (.+)$/u.exec(overlay.style.boxShadow);
            if (match === null) {
                throw new Error(`Not an inset line: ${overlay.style.boxShadow}`);
            }

            return {px: Number(match[1]), colour: match[2]};
        }

        it('draws the border element as a decorative overlay in its colour, half its width as the PDF shows it', async() => {
            render(<Rearrange {...props} />);
            await screen.findByRole('list');

            expect(overlays()).toHaveLength(1);
            const [overlay] = overlays();
            expect(overlay).toHaveAttribute('aria-hidden', 'true');
            expect(overlay).toHaveTextContent('');
            // Half of 4 mm, in pixels at 96 per inch.
            expect(line(overlay)).toEqual({px: 2 * 3.779527559055, colour: '#ff0000'});
            // A page decoration, so it is neither an element nor a tab stop.
            expect(overlay).not.toHaveClass('element');
            expect(overlay.closest('.element')).toBeNull();
            expect(overlay.querySelector('[tabindex]')).toBeNull();
        });

        it('is drawn after the elements before it, below the selection layer, and never takes the pointer', async() => {
            render(<Rearrange {...props} />);
            await screen.findByRole('list');
            const pdf = document.getElementById('pdf') as HTMLElement;
            const children = Array.from(pdf.children);

            expect(children.indexOf(overlays()[0])).toBeGreaterThan(children.indexOf(canvasNode(12)));
            expect(children.indexOf(overlays()[0])).toBeLessThan(children.indexOf(
                document.querySelector('.rearrange-selection-layer') as HTMLElement,
            ));

            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const rule = /\.rearrange-page-border\s*\{([^}]*)\}/u.exec(css)?.[1] ?? '';
            expect(rule).toMatch(/pointer-events:\s*none/u);
            expect(rule).toMatch(/position:\s*absolute/u);
            expect(rule).not.toMatch(/border-style/u);
            expect(rule).toMatch(/top:\s*0/u);
            expect(rule).toMatch(/bottom:\s*0/u);
        });

        it('is drawn below the elements after it, as the PDF draws them in sequence', async() => {
            const [first, second] = baseProps.elements;
            render(<Rearrange {...baseProps} elements={[first, border, second]} />);
            await screen.findByRole('list');
            const children = Array.from((document.getElementById('pdf') as HTMLElement).children);
            const overlayIndex = children.indexOf(overlays()[0]);

            expect(overlayIndex).toBeGreaterThan(children.indexOf(canvasNode(first.id)));
            expect(overlayIndex).toBeLessThan(children.indexOf(canvasNode(second.id)));
        });

        it('leaves the page size, element positions, order and selection as they were without it', async() => {
            const {unmount} = render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const sizerBefore = (document.getElementById('pdf')?.parentElement as HTMLElement).style.cssText;
            const pageBefore = (document.getElementById('pdf') as HTMLElement).style.cssText;
            const positions = (ids: number[]) => ids.map(id => [canvasNode(id).style.left, canvasNode(id).style.top]);
            const before = positions([11, 12]);
            unmount();

            render(<Rearrange {...props} />);
            await screen.findByRole('list');

            expect((document.getElementById('pdf')?.parentElement as HTMLElement).style.cssText).toBe(sizerBefore);
            expect((document.getElementById('pdf') as HTMLElement).style.cssText).toBe(pageBefore);
            expect(positions([11, 12])).toEqual(before);
            expect(canvasOrder()).toEqual(['element-11', 'element-12', 'element-31']);

            // It is still an element in the list and can be selected there, which does not draw a second border.
            fireEvent.click(listItem(31));
            expect(listItem(31)).toHaveAttribute('aria-pressed', 'true');
            expect(overlays()).toHaveLength(1);

            fireEvent.click(document.getElementById('pdf') as HTMLElement);
            expect(listItem(31)).toHaveAttribute('aria-pressed', 'false');
        });

        it.each([
            ['#336699', '#336699'],
            ['#369', '#369'],
            ['#ABC', '#abc'],
            [' #336699 ', '#336699'],
            // The Border element supplies the colour the PDF draws as hex. Anything else, which a browser might
            // accept but the PDF would not, is shown in the PDF's fallback gray.
            ['336699', '#808080'],
            ['369', '#808080'],
            ['', '#808080'],
            ['#12', '#808080'],
            ['#12345', '#808080'],
            ['#gggggg', '#808080'],
            ['red', '#808080'],
            ['rgb(255, 0, 0)', '#808080'],
            ['url(x)', '#808080'],
        ])('draws the preview colour %j as the PDF does', async(colour, drawn) => {
            render(<Rearrange {...baseProps} elements={[{...border, html: borderHtml(colour, 4)}]} />);
            await screen.findByRole('list');

            expect(line(overlays()[0]).colour).toBe(drawn);
        });

        it('gives forced colours a border of the same width in the text colour, which takes no space', async() => {
            render(<Rearrange {...props} />);
            await screen.findByRole('list');
            const css = readFileSync(join(__dirname, '../../../styles.css'), 'utf8');
            const block = /@media \(forced-colors: active\)\s*\{(?<rules>(?:[^{}]|\{[^}]*\})*)\}/u.exec(css)?.groups?.rules ?? '';
            const rule = /\.rearrange-page-border\s*\{(?<body>[^}]*)\}/u.exec(block)?.groups?.body ?? '';

            expect(overlays()[0].style.getPropertyValue('--rearrange-border-width')).toBe(`${2 * 3.779527559055}px`);
            expect(rule).toMatch(/border:\s*var\(--rearrange-border-width,\s*1px\)\s+solid\s+CanvasText/u);
            expect(rule).toMatch(/box-sizing:\s*border-box/u);
            // The border comes from the same rule as the overlay's position, so it stays out of the layout and the pointer.
            expect(rule).not.toMatch(/position|pointer-events|display/u);
        });

        it('does not take the colour from other style properties of the preview', async() => {
            const html = '<div style="background-color: #ff0000; border-color: #00ff00; font-size: 12pt"></div>';
            render(<Rearrange {...baseProps} elements={[{...border, html}]} />);
            await screen.findByRole('list');

            expect(line(overlays()[0]).colour).toBe('#808080');
        });

        it.each([
            [1, 0.5 * 3.779527559055],
            [2, 1 * 3.779527559055],
            [3, 1.5 * 3.779527559055],
            [0, 1],
        ])('draws a %i mm border with the visible half of the stroke at its fractional pixel width', async(width, px) => {
            render(<Rearrange {...baseProps} elements={[{...border, width, html: borderHtml('#000000', width)}]} />);
            await screen.findByRole('list');

            // Not snapped to a whole pixel, which a CSS border would be; a zero width is a single pixel.
            expect(line(overlays()[0]).px).toBeCloseTo(px, 5);
        });

        it.each(['0.25', '0.5', '1', '1.5', '2'])('keeps a zero width border one display pixel at %s zoom', async(zoom) => {
            render(<Rearrange {...baseProps} elements={[{...border, width: 0, html: borderHtml('#000000', 0)}]} />);
            await screen.findByRole('list');
            fireEvent.change(screen.getByRole('combobox', {name: 'Zoom level'}), {target: {value: zoom}});
            const [overlay] = overlays();

            // The page is scaled by the zoom, so the unscaled line is a whole pixel on screen.
            expect(line(overlay).px * Number(zoom)).toBeCloseTo(1, 5);
            expect(overlay.style.getPropertyValue('--rearrange-border-width')).toBe(`${1 / Number(zoom)}px`);
        });

        it.each(['0.25', '1', '2'])('scales a border with a width with the page at %s zoom', async(zoom) => {
            render(<Rearrange {...props} />);
            await screen.findByRole('list');
            fireEvent.change(screen.getByRole('combobox', {name: 'Zoom level'}), {target: {value: zoom}});

            // Half of 4 mm, which the page scale then multiplies, as it does the rest of the page.
            expect(line(overlays()[0]).px).toBeCloseTo(2 * 3.779527559055, 5);
        });

        it('keeps a zero width border visible, in the PDF fallback gray when its preview names no colour', async() => {
            render(<Rearrange {...baseProps} elements={[{...border, width: 0, html: ''}]} />);
            await screen.findByRole('list');

            expect(line(overlays()[0])).toEqual({px: 1, colour: '#808080'});
        });

        it('draws only border elements, one overlay for each', async() => {
            const elements = [
                {...baseProps.elements[0], type: 'text'},
                {...baseProps.elements[1], type: 'unknown_thirdparty'},
                border,
                {...border, id: 32, html: borderHtml('#0000ff', 2), width: 2},
            ];
            render(<Rearrange {...baseProps} elements={elements} />);
            await screen.findByRole('list');

            expect(overlays().map(overlay => line(overlay).colour)).toEqual(['#ff0000', '#0000ff']);
        });

        it('shows nothing for elements from a payload without types', async() => {
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');

            expect(overlays()).toHaveLength(0);
        });

        it('does not change when the guides are hidden or the zoom changes', async() => {
            render(<Rearrange {...props} />);
            await screen.findByRole('list');

            fireEvent.click(screen.getByRole('switch', {name: 'Show margin guides'}));
            fireEvent.click(screen.getByRole('button', {name: 'Zoom in'}));

            expect(overlays()).toHaveLength(1);
            expect(canvasNode(11).style.left).toBe(`${20 * 3.779527559055}px`);
        });

        it('follows the colour and width saved from the Edit element form', async() => {
            jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
                if (request.methodname === 'core_get_fragment') {
                    return {
                        html: '<form id="editelementform"><input type="hidden" name="name" value="Border" />'
                            + '<button type="submit" id="id_savechanges">Save</button></form>',
                        javascript: '',
                    };
                }
                if (request.methodname === 'mod_customcert_save_element') {
                    return {...border, width: 10, html: borderHtml('#00ff00', 10)};
                }
                throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
            });
            render(<Rearrange {...props} />);
            await screen.findByRole('list');

            fireEvent.click(listItem(31));
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Edit element'}));
            });
            await act(async() => {
                fireEvent.click(await screen.findByRole('button', {name: 'Save'}));
            });
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });

            expect(overlays()).toHaveLength(1);
            expect(line(overlays()[0])).toEqual({px: 5 * 3.779527559055, colour: '#00ff00'});
        });

        it('draws a border as soon as one is added', async() => {
            jest.spyOn(Ajax, 'fetchOne').mockImplementation(async(request) => {
                if (request.methodname === 'core_get_fragment') {
                    return {
                        html: '<form id="editelementform"><input type="hidden" name="name" value="Border" />'
                            + '<button type="submit" id="id_savechanges">Save</button></form>',
                        javascript: '',
                    };
                }
                if (request.methodname === 'mod_customcert_add_element') {
                    return {
                        id: 41,
                        name: 'Border',
                        posx: 0,
                        posy: 0,
                        width: 2,
                        refpoint: 0,
                        alignment: 'L',
                        html: borderHtml('#336699', 2),
                    };
                }
                throw new Error(`Unexpected fetch request to method: ${request.methodname}`);
            });
            render(<Rearrange {...baseProps} elementtypes={[{type: 'border', label: 'Border'}]} />);
            await screen.findByRole('list');
            expect(overlays()).toHaveLength(0);

            fireEvent.click(screen.getByRole('button', {name: 'Add element'}));
            await act(async() => {
                fireEvent.click(document.querySelector('.rearrange-add-menu-item[data-elementtype="border"]') as HTMLElement);
            });
            await act(async() => {
                fireEvent.click(await screen.findByRole('button', {name: 'Save'}));
            });
            await waitFor(() => {
                expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            });

            expect(overlays()).toHaveLength(1);
            expect(line(overlays()[0]).colour).toBe('#336699');
        });
    });
});

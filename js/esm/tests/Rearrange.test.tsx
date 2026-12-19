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

import {act, fireEvent, render, screen, waitFor, within} from '@testing-library/react';
import * as Ajax from '@moodle/lms/core/ajax';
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
    editurl: '/mod/customcert/edit.php?tid=7',
    rearrangeurl: '/mod/customcert/rearrange.php?pid=3',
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
 * Returns the ids of the canvas nodes in DOM (stacking) order.
 *
 * @returns Element ids.
 */
function canvasOrder(): string[] {
    return Array.from(document.querySelectorAll('#pdf .element')).map((node) => node.id);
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
        mockString('close', 'core', 'Close');
        mockString('certificatepage', 'mod_customcert', 'Certificate page');
        mockString('draggableelement', 'mod_customcert', 'draggable element');
        mockString('elementdefaultname', 'mod_customcert', 'Element');
        mockString('elements', 'mod_customcert', 'Elements');
        mockString('noelementsonpage', 'mod_customcert', 'There are no elements on this page.');
        mockString('noelementselected', 'mod_customcert', 'No element selected.');
        mockString('selectedelement', 'mod_customcert', 'Selected element: {$a}');
        mockString('zoom', 'mod_customcert', 'Zoom');
        mockString('zoomin', 'mod_customcert', 'Zoom in');
        mockString('zoomout', 'mod_customcert', 'Zoom out');
        mockString('zoomfitwidth', 'mod_customcert', 'Fit to width');
        mockString('zoompercent', 'mod_customcert', '{$a}%');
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

    it('saves positions then navigates to rearrangeurl on Save and continue', async() => {
        const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
        expectRedirect({url: baseProps.rearrangeurl});

        render(<Rearrange {...baseProps} />);
        await waitFor(() => {
            expect(screen.getByRole('button', {name: 'Save and continue'})).toBeInTheDocument();
        });

        await act(async() => {
            fireEvent.click(screen.getByRole('button', {name: 'Save and continue'}));
        });

        expect(savePositions).toHaveBeenCalledTimes(1);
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
            const editButton = screen.getByRole('button', {name: 'Edit element'});

            fireEvent.click(listItem(11));
            expect(editButton).not.toBeDisabled();
            fireEvent.click(listItem(11));
            expect(canvasNode(11)).not.toHaveClass('is-selected');
            expect(editButton).toBeDisabled();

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

        it('selects an element when it is dragged or nudged, keeping the list and Edit action in sync', async() => {
            HTMLElement.prototype.setPointerCapture = jest.fn();
            HTMLElement.prototype.releasePointerCapture = jest.fn();
            HTMLElement.prototype.hasPointerCapture = jest.fn(() => true);
            render(<Rearrange {...baseProps} />);
            await screen.findByRole('list');
            const editButton = screen.getByRole('button', {name: 'Edit element'});
            const pointer = {bubbles: true, cancelable: true, pointerId: 1, button: 0};

            act(() => {
                canvasNode(12).dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                canvasNode(12).dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 90, clientY: 40}));
            });
            expect(listItem(12)).toHaveAttribute('aria-pressed', 'true');
            expect(editButton).not.toBeDisabled();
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
            const editButton = screen.getByRole('button', {name: 'Edit element'});
            expect(editButton).toBeDisabled();
            expect(editButton).toHaveAccessibleDescription('No element selected.');

            fireEvent.click(canvasNode(12));
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expect(editButton).toHaveAccessibleDescription('Selected element: Student name');

            editButton.focus();
            await act(async() => {
                fireEvent.click(editButton);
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
            expect(editButton).toHaveFocus();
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
                ['Save and close', baseProps.editurl],
                ['Save and continue', baseProps.rearrangeurl],
            ])('%s saves the typed position', async(button, url) => {
                const savePositions = jest.spyOn(repository, 'savePositions').mockResolvedValue(undefined);
                expectRedirect({url});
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
            const zoomIn = screen.getByRole('button', {name: 'Zoom in'});

            expect(position(listItem(12))).toBeLessThan(position(coordinate('X (mm)')));
            expect(position(coordinate('X (mm)'))).toBeLessThan(position(coordinate('Y (mm)')));
            expect(position(coordinate('Y (mm)'))).toBeLessThan(position(zoomIn));
            expect(position(zoomIn)).toBeLessThan(position(canvasNode(11)));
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

        it('discards an unconfirmed typed value when the element is dragged, so a later blur keeps the drag', async() => {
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

            // The pointer press prevents default, so the input keeps focus during the drag.
            act(() => {
                node.dispatchEvent(new MouseEvent('pointerdown', {...pointer, clientX: 50, clientY: 10}));
                // About 10 mm right and 5 mm down.
                node.dispatchEvent(new MouseEvent('pointermove', {...pointer, clientX: 88, clientY: 29}));
            });
            expect(input).toHaveFocus();
            expect(input.value).toBe('30');
            expect(coordinate('Y (mm)').value).toBe('35');

            act(() => {
                node.dispatchEvent(new MouseEvent('pointerup', {...pointer, clientX: 88, clientY: 29}));
            });
            fireEvent.blur(input);

            expect(input.value).toBe('30');
            expect(coordinate('Y (mm)').value).toBe('35');
            await act(async() => {
                fireEvent.click(screen.getByRole('button', {name: 'Save and close'}));
            });
            expect(savePositions).toHaveBeenCalledWith(7, expect.arrayContaining([
                expect.objectContaining({id: 11, posx: 30, posy: 35}),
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
            expect(within(controls).getByText('50%')).toBeInTheDocument();
            expect(within(controls).getByRole('button', {name: 'Fit to width'})).toHaveAttribute('aria-pressed', 'true');
            expect(document.getElementById('pdf')).toHaveStyle({transform: 'scale(0.5)', width: '210mm', height: '297mm'});
            expect(parseFloat(sizer().style.width)).toBeCloseTo(210 * 3.779527559055 * 0.5);
            expect(parseFloat(sizer().style.height)).toBeCloseTo(297 * 3.779527559055 * 0.5);
        });

        it('shows a page that already fits at its actual size', async() => {
            const controls = await renderWithWidth(1200);

            expect(within(controls).getByText('100%', {selector: '.rearrange-zoom-level'})).toBeInTheDocument();
            expect((document.getElementById('pdf') as HTMLElement).style.transform).toBe('');
        });

        it.each([
            ['25%', 0.25], ['50%', 0.5], ['75%', 0.75], ['100%', 1], ['125%', 1.25], ['150%', 1.5], ['200%', 2],
        ])('sizes the scrollable area to the scaled page at %s', async(label, scale) => {
            const controls = await renderWithWidth(1200);
            const level = controls.querySelector('.rearrange-zoom-level') as HTMLElement;
            const pdf = document.getElementById('pdf') as HTMLElement;
            const stepTo = (name: string, direction: 'Zoom in' | 'Zoom out') => {
                for (let i = 0; i < 10 && level.textContent !== name; i++) {
                    fireEvent.click(within(controls).getByRole('button', {name: direction}));
                }
            };

            stepTo(label, scale < 1 ? 'Zoom out' : 'Zoom in');

            expect(level).toHaveTextContent(label);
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

                return {paddingLeft: '10px', paddingRight: '10px'} as CSSStyleDeclaration;
            });

            try {
                const controls = await renderWithWidth(400);

                // 380 px usable of 793.7 px is 47%, where 400 px would have been 50%.
                expect(within(controls).getByText('47%')).toBeInTheDocument();
            } finally {
                computedStyle.mockRestore();
            }
        });

        it('zooms in, out, to 100% and back to fit from the controls', async() => {
            const controls = await renderWithWidth(400);
            const level = controls.querySelector('.rearrange-zoom-level') as HTMLElement;
            const zoomIn = within(controls).getByRole('button', {name: 'Zoom in'});
            const zoomOut = within(controls).getByRole('button', {name: 'Zoom out'});
            const fit = within(controls).getByRole('button', {name: 'Fit to width'});

            fireEvent.click(zoomIn);
            expect(level).toHaveTextContent('75%');
            expect(fit).toHaveAttribute('aria-pressed', 'false');

            fireEvent.click(within(controls).getByRole('button', {name: '100%'}));
            expect(level).toHaveTextContent('100%');
            expect((document.getElementById('pdf') as HTMLElement).style.transform).toBe('');

            fireEvent.click(zoomIn);
            fireEvent.click(zoomIn);
            fireEvent.click(zoomIn);
            expect(level).toHaveTextContent('200%');
            expect(zoomIn).toHaveAttribute('aria-disabled', 'true');
            zoomIn.focus();
            fireEvent.click(zoomIn);
            expect(level).toHaveTextContent('200%');
            expect(zoomIn).toHaveFocus();

            for (let i = 0; i < 7; i++) {
                fireEvent.click(zoomOut);
            }
            expect(level).toHaveTextContent('25%');
            expect(zoomOut).toHaveAttribute('aria-disabled', 'true');
            expect(zoomIn).toHaveAttribute('aria-disabled', 'false');

            fireEvent.click(fit);
            expect(level).toHaveTextContent('50%');
            expect(fit).toHaveAttribute('aria-pressed', 'true');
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
                const controls = await renderWithWidth(400);
                const level = controls.querySelector('.rearrange-zoom-level') as HTMLElement;
                const {left, top} = canvasNode(11).style;
                fireEvent.click(listItem(11));
                expect(level).toHaveTextContent('50%');

                resizeCanvas(1200);
                expect(level).toHaveTextContent('100%');
                resizeCanvas(300);
                expect(level).toHaveTextContent('37%');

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
                const level = controls.querySelector('.rearrange-zoom-level') as HTMLElement;
                const left = canvasNode(12).style.left;
                fireEvent.click(within(controls).getByRole('button', {name: 'Zoom in'}));
                fireEvent.click(listItem(12));
                expect(level).toHaveTextContent('75%');

                resizeCanvas(1200);
                resizeCanvas(250);

                expect(level).toHaveTextContent('75%');
                expect(within(controls).getByRole('button', {name: 'Fit to width'})).toHaveAttribute('aria-pressed', 'false');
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
            fireEvent.click(within(controls).getByRole('button', {name: '100%'}));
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
});

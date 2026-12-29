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
 * Tests that the element edit dialogue cannot be dismissed while a save is in flight.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Profiler} from 'react';
import {act, cleanup, fireEvent, render, screen, waitFor} from '@testing-library/react';
import EditElementModal from '../src/EditElementModal';
import * as repository from '../src/repository';
import type {CertificateElement, SaveElementResult} from '../src/types';

const element: CertificateElement = {
    id: 12,
    name: 'Student name',
    posx: 40,
    posy: 60,
    width: 50,
    refpoint: 1,
    alignment: 'C',
    html: '<span class="preview">Student name</span>',
};

const savedElement: SaveElementResult = {
    id: 12,
    posx: 40,
    posy: 60,
    width: 50,
    refpoint: 1,
    alignment: 'C',
    html: '<span class="preview">Student name</span>',
};

let resetAllFormDirtyStates: jest.Mock;

describe('EditElementModal', () => {
    beforeEach(() => {
        mockString('editelement', 'mod_customcert', 'Edit element');
        mockString('close', 'core', 'Close');
        mockString('retry', 'core', 'Retry');
        mockAmdModule('core/templates', {
            replaceNodeContents: jest.fn(async(target: Element, html: string) => {
                if (typeof target !== 'string') {
                    target.innerHTML = html;
                }
            }),
        });
        resetAllFormDirtyStates = jest.fn();
        mockAmdModule('core_form/changechecker', {
            resetAllFormDirtyStates,
        });
        mockAmdModule('core/notification', {
            exception: jest.fn(),
        });
        jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({
            html: `
                <form id="editelementform">
                    <input type="hidden" name="name" value="Student name" />
                    <button type="submit" id="id_savechanges">Save</button>
                    <button type="button" id="id_cancel">Form cancel</button>
                </form>
            `,
            javascript: '',
        });
    });

    /**
     * Renders the modal with a save() that never resolves, so `saving` stays true for the
     * duration of the test, and returns the resolver so it can be settled afterwards.
     *
     * @returns onClose spy and the pending save resolver.
     */
    async function renderWithPendingSave() {
        let resolveSave: ((value: SaveElementResult) => void) | undefined;
        jest.spyOn(repository, 'saveElement').mockImplementation(
            () => new Promise<SaveElementResult>((resolve) => {
                resolveSave = resolve;
            }),
        );
        const onClose = jest.fn();
        const onSaved = jest.fn();

        render(
            <EditElementModal
                templateid={7}
                contextid={42}
                element={element}
                currentPosx={40}
                currentPosy={60}
                onClose={onClose}
                onSaved={onSaved}
            />,
        );

        const saveChanges = await screen.findByRole('button', {name: 'Save'});
        await act(async() => {
            fireEvent.click(saveChanges);
        });

        return {onClose, resolveSave: resolveSave!};
    }

    it('closes on Escape when no save is in progress', async() => {
        const onClose = jest.fn();
        render(
            <EditElementModal
                templateid={7}
                contextid={42}
                element={element}
                currentPosx={40}
                currentPosy={60}
                onClose={onClose}
                onSaved={jest.fn()}
            />,
        );
        await screen.findByRole('button', {name: 'Save'});

        fireEvent.keyDown(document, {key: 'Escape'});

        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('is marked so dialogues opened from the form, such as the file picker, stack above it', async() => {
        render(
            <EditElementModal
                templateid={7}
                contextid={42}
                element={element}
                currentPosx={40}
                currentPosy={60}
                onClose={jest.fn()}
                onSaved={jest.fn()}
            />,
        );
        await screen.findByRole('button', {name: 'Save'});

        // Moodle's YUI dialogues take their z-index from the highest .moodle-has-zindex node, which is this modal.
        expect(screen.getByRole('dialog').closest('.modal')).toHaveClass('moodle-has-zindex');
    });

    describe('Escape with another dialogue open', () => {
        let picker: HTMLElement;

        beforeEach(() => {
            picker = document.createElement('div');
            picker.setAttribute('role', 'dialog');
            picker.innerHTML = '<button type="button">Upload</button>';
            document.body.appendChild(picker);
        });

        afterEach(() => {
            picker.remove();
        });

        /** Without layout in jsdom, a dialogue counts as visible only when it reports a client rectangle. */
        function showPicker() {
            picker.getClientRects = () => [{}] as unknown as DOMRectList;
        }

        async function renderModal() {
            const onClose = jest.fn();
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={element}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={onClose}
                    onSaved={jest.fn()}
                />,
            );
            const save = await screen.findByRole('button', {name: 'Save'});

            return {onClose, save};
        }

        it('leaves Escape to the file picker, wherever focus is', async() => {
            const {onClose} = await renderModal();
            showPicker();

            fireEvent.keyDown(picker.querySelector('button') as HTMLElement, {key: 'Escape'});
            fireEvent.keyDown(document.body, {key: 'Escape'});

            expect(onClose).not.toHaveBeenCalled();
        });

        it('is not closed by the same Escape press that closes the file picker', async() => {
            const {onClose} = await renderModal();
            showPicker();
            // Like core's modal, the picker removes itself from its own Escape handler.
            picker.addEventListener('keydown', () => picker.remove());

            fireEvent.keyDown(picker.querySelector('button') as HTMLElement, {key: 'Escape'});

            expect(picker.isConnected).toBe(false);
            expect(onClose).not.toHaveBeenCalled();
        });

        it('is not closed by an Escape that an outside popup, such as the calendar, handles and stops', async() => {
            const {onClose} = await renderModal();
            const calendar = document.createElement('div');
            calendar.innerHTML = '<button type="button">Day</button>';
            calendar.addEventListener('keydown', event => event.stopPropagation());
            document.body.appendChild(calendar);
            const day = calendar.querySelector('button') as HTMLElement;
            day.focus();

            fireEvent.keyDown(day, {key: 'Escape'});

            expect(onClose).not.toHaveBeenCalled();
            calendar.remove();
        });

        it('does not intercept Tab from an element outside the dialogue', async() => {
            await renderModal();
            const calendar = document.createElement('button');
            document.body.appendChild(calendar);
            calendar.focus();

            const notPrevented = fireEvent.keyDown(calendar, {key: 'Tab'});

            expect(notPrevented).toBe(true);
            expect(calendar).toHaveFocus();
            calendar.remove();
        });

        it('closes on Escape again once the file picker is closed', async() => {
            const {onClose, save} = await renderModal();
            showPicker();
            fireEvent.keyDown(document.body, {key: 'Escape'});
            expect(onClose).not.toHaveBeenCalled();

            picker.remove();
            fireEvent.keyDown(save, {key: 'Escape'});

            expect(onClose).toHaveBeenCalledTimes(1);
        });

        it('is not held back by a dialogue that is hidden with visibility, as Moodle keeps in every page', async() => {
            const {onClose, save} = await renderModal();
            picker.style.visibility = 'hidden';
            // Hidden this way, it still has a layout box.
            showPicker();

            fireEvent.keyDown(save, {key: 'Escape'});

            expect(onClose).toHaveBeenCalledTimes(1);
        });

        it('is not held back by a dialogue that is hidden', async() => {
            const {onClose, save} = await renderModal();

            fireEvent.keyDown(save, {key: 'Escape'});

            expect(onClose).toHaveBeenCalledTimes(1);
        });
    });

    it('ignores Escape while a save is in flight', async() => {
        const {onClose, resolveSave} = await renderWithPendingSave();

        fireEvent.keyDown(document, {key: 'Escape'});
        expect(onClose).not.toHaveBeenCalled();

        await act(async() => {
            resolveSave(savedElement);
        });
    });

    it('ignores a backdrop click while a save is in flight', async() => {
        const {onClose, resolveSave} = await renderWithPendingSave();

        const backdrop = document.querySelector('.modal.show');
        expect(backdrop).not.toBeNull();
        fireEvent.click(backdrop!);
        expect(onClose).not.toHaveBeenCalled();

        await act(async() => {
            resolveSave(savedElement);
        });
    });

    it('ignores the form Cancel button while a save is in flight', async() => {
        const {onClose, resolveSave} = await renderWithPendingSave();

        fireEvent.click(screen.getByRole('button', {name: 'Form cancel'}));
        expect(onClose).not.toHaveBeenCalled();

        await act(async() => {
            resolveSave(savedElement);
        });
    });

    it('keeps the close button disabled while a save is in flight', async() => {
        const {resolveSave} = await renderWithPendingSave();

        expect(screen.getByRole('button', {name: 'Close'})).toBeDisabled();

        await act(async() => {
            resolveSave(savedElement);
        });
    });

    it('reports a successful save via onSaved without closing itself', async() => {
        let resolveSave: ((value: SaveElementResult) => void) | undefined;
        jest.spyOn(repository, 'saveElement').mockImplementation(
            () => new Promise<SaveElementResult>((resolve) => {
                resolveSave = resolve;
            }),
        );
        const onClose = jest.fn();
        const onSaved = jest.fn();

        render(
            <EditElementModal
                templateid={7}
                contextid={42}
                element={element}
                currentPosx={40}
                currentPosy={60}
                onClose={onClose}
                onSaved={onSaved}
            />,
        );
        const saveChanges = await screen.findByRole('button', {name: 'Save'});
        await act(async() => {
            fireEvent.click(saveChanges);
        });

        await act(async() => {
            resolveSave!(savedElement);
        });

        // A successful save reports the result via onSaved (the parent, e.g. Rearrange,
        // decides whether to close); the modal must not close itself.
        await waitFor(() => {
            expect(onSaved).toHaveBeenCalledWith(expect.objectContaining({id: 12}), false);
        });
        expect(onClose).not.toHaveBeenCalled();
    });

    it('does not reset the form dirty state when saveElement() rejects', async() => {
        jest.spyOn(repository, 'saveElement').mockRejectedValue(new Error('save failed'));

        render(
            <EditElementModal
                templateid={7}
                contextid={42}
                element={element}
                currentPosx={40}
                currentPosy={60}
                onClose={jest.fn()}
                onSaved={jest.fn()}
            />,
        );
        const saveChanges = await screen.findByRole('button', {name: 'Save'});
        await act(async() => {
            fireEvent.click(saveChanges);
        });

        expect(resetAllFormDirtyStates).not.toHaveBeenCalled();
    });

    it('resets the form dirty state once saveElement() succeeds', async() => {
        jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);

        render(
            <EditElementModal
                templateid={7}
                contextid={42}
                element={element}
                currentPosx={40}
                currentPosy={60}
                onClose={jest.fn()}
                onSaved={jest.fn()}
            />,
        );
        const saveChanges = await screen.findByRole('button', {name: 'Save'});
        await act(async() => {
            fireEvent.click(saveChanges);
        });

        await waitFor(() => {
            expect(resetAllFormDirtyStates).toHaveBeenCalledTimes(1);
        });
    });

    describe('Save and continue', () => {
        const formWithContinue = `
            <form id="editelementform">
                <input type="hidden" name="name" value="Student name" />
                <button type="submit" id="id_savechanges">Save</button>
                <button type="submit" id="id_saveandcontinue">Save and continue</button>
            </form>
        `;

        beforeEach(() => {
            jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({html: formWithContinue, javascript: ''});
        });

        function renderModal(onClose = jest.fn(), onSaved = jest.fn()) {
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={element}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={onClose}
                    onSaved={onSaved}
                />,
            );
        }

        async function clickSaveAndContinue() {
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            let notPrevented = true;
            await act(async() => {
                notPrevented = fireEvent.click(button);
            });
            return notPrevented;
        }

        it('saves through the web service, keeps the editor open and reloads the form', async() => {
            const saveElement = jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const onClose = jest.fn();
            const onSaved = jest.fn();
            renderModal(onClose, onSaved);

            // The click is prevented, so the browser never submits the form natively.
            expect(await clickSaveAndContinue()).toBe(false);

            await waitFor(() => {
                expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(2);
            });
            expect(saveElement).toHaveBeenCalledWith(7, 12, [{name: 'name', value: 'Student name'}]);
            expect(onSaved).toHaveBeenCalledWith(expect.objectContaining({id: 12}), true);
            expect(resetAllFormDirtyStates).toHaveBeenCalledTimes(1);
            expect(onClose).not.toHaveBeenCalled();
            expect(screen.getByRole('dialog')).toBeInTheDocument();
        });

        it('makes the form inert while a save is pending, so later typing cannot be lost, and restores it on failure', async() => {
            let rejectSave: (reason: Error) => void = () => undefined;
            jest.spyOn(repository, 'saveElement').mockImplementation(
                () => new Promise<SaveElementResult>((resolve, reject) => {
                    rejectSave = reject;
                }),
            );
            jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            renderModal();
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            const content = document.getElementById('editelementform')!.parentElement!;
            expect(content).not.toHaveAttribute('inert');

            await act(async() => {
                fireEvent.click(button);
            });
            expect(content).toHaveAttribute('inert');

            await act(async() => {
                rejectSave(new Error('save failed'));
            });
            expect(content).not.toHaveAttribute('inert');
            expect(button).toHaveFocus();
        });

        it('keeps focus inside the dialogue while a save is pending, including on Tab', async() => {
            jest.spyOn(repository, 'saveElement').mockImplementation(
                () => new Promise<SaveElementResult>(() => undefined),
            );
            renderModal();
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await waitFor(() => {
                expect(screen.getByRole('dialog')).toHaveFocus();
            });
            button.focus();

            await act(async() => {
                fireEvent.click(button);
            });
            const dialog = screen.getByRole('dialog');
            expect(dialog).toHaveFocus();

            // The controls in the inert form cannot take focus, so Tab stays on the dialogue.
            for (const shiftKey of [false, true]) {
                let notPrevented = true;
                await act(async() => {
                    notPrevented = fireEvent.keyDown(dialog, {key: 'Tab', shiftKey});
                });
                expect(notPrevented).toBe(false);
                expect(dialog.contains(document.activeElement)).toBe(true);
            }
        });

        it('keeps Tab and Shift+Tab inside the dialogue while the form reloads', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            loadFragment.mockImplementationOnce(() => new Promise(() => undefined));
            renderModal();

            await clickSaveAndContinue();
            await waitFor(() => {
                expect(loadFragment).toHaveBeenCalledTimes(2);
            });

            // The hidden form's controls must not count as places for focus to go, only the close button can.
            const dialog = screen.getByRole('dialog');
            dialog.focus();
            for (const shiftKey of [false, true]) {
                let notPrevented = true;
                await act(async() => {
                    notPrevented = fireEvent.keyDown(dialog, {key: 'Tab', shiftKey});
                });
                expect(notPrevented).toBe(false);
                expect(screen.getByRole('button', {name: 'Close'})).toHaveFocus();
                dialog.focus();
            }
        });

        it('wraps Tab and Shift+Tab from the dialogue itself to the first and last control', async() => {
            renderModal();
            await screen.findByRole('button', {name: 'Save'});
            const dialog = screen.getByRole('dialog');

            dialog.focus();
            expect(fireEvent.keyDown(dialog, {key: 'Tab', shiftKey: true})).toBe(false);
            expect(screen.getByRole('button', {name: 'Save and continue'})).toHaveFocus();

            dialog.focus();
            expect(fireEvent.keyDown(dialog, {key: 'Tab'})).toBe(false);
            expect(screen.getByRole('button', {name: 'Close'})).toHaveFocus();
        });

        it('wraps Tab from the last control and Shift+Tab from the first control', async() => {
            renderModal();
            await screen.findByRole('button', {name: 'Save'});
            const close = screen.getByRole('button', {name: 'Close'});
            const last = screen.getByRole('button', {name: 'Save and continue'});

            last.focus();
            expect(fireEvent.keyDown(last, {key: 'Tab'})).toBe(false);
            expect(close).toHaveFocus();

            expect(fireEvent.keyDown(close, {key: 'Tab', shiftKey: true})).toBe(false);
            expect(last).toHaveFocus();
        });

        it('leaves Tab between listed controls to the browser', async() => {
            renderModal();
            await screen.findByRole('button', {name: 'Save'});
            const save = screen.getByRole('button', {name: 'Save'});
            save.focus();

            expect(fireEvent.keyDown(save, {key: 'Tab'})).toBe(true);
            expect(fireEvent.keyDown(save, {key: 'Tab', shiftKey: true})).toBe(true);
        });

        describe('from a widget the Tab trap does not list', () => {
            // An editable area without a tabindex has a tabIndex of -1 in browsers and jsdom, but Tab reaches it.
            const editorForm = (before: string, after: string) => `<form id="editelementform">${before}`
                + '<div contenteditable="true" role="textbox" aria-label="Editor"><div contenteditable="true" aria-label="Inner">'
                + `</div></div>${after}</form>`;

            async function renderWith(html: string) {
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValueOnce({html, javascript: ''});
                renderModal();
                return screen.findByRole('textbox', {name: 'Editor'});
            }

            it('does not trap Tab or Shift+Tab, so the browser moves on to the controls after and before it', async() => {
                const editor = await renderWith(editorForm('', '<input type="text" aria-label="After" />'));
                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                editor.focus();

                expect(fireEvent.keyDown(editor, {key: 'Tab'})).toBe(true);
                expect(fireEvent.keyDown(editor, {key: 'Tab', shiftKey: true})).toBe(true);
            });

            it('does not trap Tab from an editable area nested in another', async() => {
                const editor = await renderWith(editorForm('', '<input type="text" aria-label="After" />'));
                const inner = editor.querySelector<HTMLElement>('[aria-label="Inner"]') as HTMLElement;
                inner.focus();
                expect(inner).toHaveFocus();

                expect(fireEvent.keyDown(inner, {key: 'Tab'})).toBe(true);
                expect(fireEvent.keyDown(inner, {key: 'Tab', shiftKey: true})).toBe(true);
            });

            it('does not trap Tab from an editable area in the middle of the form', async() => {
                const editor = await renderWith(editorForm(
                    '<input type="text" aria-label="Before" />',
                    '<input type="text" aria-label="After" />',
                ));
                editor.focus();

                expect(fireEvent.keyDown(editor, {key: 'Tab'})).toBe(true);
                expect(fireEvent.keyDown(editor, {key: 'Tab', shiftKey: true})).toBe(true);
            });

            it('still wraps Tab when nothing follows it, so focus cannot leave the dialogue', async() => {
                // The form has no controls after the editable area, which is the last thing in the dialogue.
                const editor = await renderWith(editorForm('', ''));
                editor.focus();

                expect(fireEvent.keyDown(editor, {key: 'Tab'})).toBe(false);
                expect(screen.getByRole('button', {name: 'Close'})).toHaveFocus();
            });

            it('still contains Tab from the dialogue itself while a save is pending', async() => {
                jest.spyOn(repository, 'saveElement').mockImplementation(() => new Promise<SaveElementResult>(() => undefined));
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValueOnce({
                    html: editorForm('', '<button type="submit" id="id_saveandcontinue">Save and continue</button>'),
                    javascript: '',
                });
                renderModal();
                await clickSaveAndContinue();
                const dialog = screen.getByRole('dialog');
                expect(dialog).toHaveFocus();

                for (const shiftKey of [false, true]) {
                    let notPrevented = true;
                    await act(async() => {
                        notPrevented = fireEvent.keyDown(dialog, {key: 'Tab', shiftKey});
                    });
                    expect(notPrevented).toBe(false);
                    expect(dialog.contains(document.activeElement)).toBe(true);
                }
            });
        });

        it('brings Tab back into the dialogue when focus was lost to the body', async() => {
            renderModal();
            await screen.findByRole('button', {name: 'Save'});
            (document.activeElement as HTMLElement).blur();
            expect(document.body).toHaveFocus();

            const notPrevented = fireEvent.keyDown(document.body, {key: 'Tab'});

            expect(notPrevented).toBe(false);
            expect(screen.getByRole('dialog')).toHaveFocus();
        });

        it('leaves Tab alone while another dialogue, such as the error dialogue, is open', async() => {
            renderModal();
            await screen.findByRole('button', {name: 'Save'});
            const other = document.createElement('div');
            other.setAttribute('role', 'dialog');
            other.getClientRects = () => [{}] as unknown as DOMRectList;
            document.body.appendChild(other);

            const notPrevented = fireEvent.keyDown(document.body, {key: 'Tab'});

            expect(notPrevented).toBe(true);
            other.remove();
        });

        it('is usable again after a failed save even when displaying the failure fails', async() => {
            jest.spyOn(repository, 'saveElement').mockRejectedValue(new Error('save failed'));
            jest.spyOn(repository, 'notifyException').mockRejectedValue(new Error('notification failed'));
            const onClose = jest.fn();
            renderModal(onClose);

            await clickSaveAndContinue();

            expect(screen.getByRole('button', {name: 'Close'})).toBeEnabled();
            fireEvent.keyDown(document, {key: 'Escape'});
            expect(onClose).toHaveBeenCalledTimes(1);
        });

        it('prevents native submission by a second click while a save is pending', async() => {
            const saveElement = jest.spyOn(repository, 'saveElement').mockImplementation(
                () => new Promise<SaveElementResult>(() => undefined),
            );
            renderModal();
            const button = await screen.findByRole('button', {name: 'Save and continue'});

            await act(async() => {
                fireEvent.click(button);
            });
            let notPrevented = true;
            await act(async() => {
                notPrevented = fireEvent.click(button);
            });
            let savePrevented = true;
            await act(async() => {
                savePrevented = !fireEvent.click(screen.getByRole('button', {name: 'Save'}));
            });

            expect(notPrevented).toBe(false);
            expect(savePrevented).toBe(true);
            expect(saveElement).toHaveBeenCalledTimes(1);
        });

        it('only applies the position the form submitted', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const onSaved = jest.fn();
            renderModal(jest.fn(), onSaved);

            await clickSaveAndContinue();

            const update = onSaved.mock.calls[0][0];
            expect(update).not.toHaveProperty('posx');
            expect(update).not.toHaveProperty('posy');
        });

        it('applies the position when the form submits it', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue({...savedElement, posx: 55, posy: 70});
            jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({
                html: formWithContinue.replace(
                    '<button',
                    '<input type="text" name="posx" id="id_posx" /><input type="text" name="posy" id="id_posy" /><button',
                ),
                javascript: '',
            });
            const onSaved = jest.fn();
            renderModal(jest.fn(), onSaved);

            await clickSaveAndContinue();

            expect(onSaved).toHaveBeenCalledWith(expect.objectContaining({posx: 55, posy: 70}), true);
        });

        it('focuses the dialogue after the first load, not a control in the form', async() => {
            renderModal();

            await screen.findByRole('button', {name: 'Save'});

            await waitFor(() => {
                expect(screen.getByRole('dialog')).toHaveFocus();
            });
        });

        const helpIcon = '<button type="button" class="btn btn-link p-0 me-2 icon-no-margin help-icon" '
            + 'data-bs-toggle="popover" data-bs-content="Help text" aria-label="Help with Element name">?</button>';
        const leadingFields = '<input type="hidden" name="sesskey" value="x" />'
            + '<input type="text" aria-label="Disabled" disabled />'
            + '<div style="display: none"><input type="text" aria-label="Collapsed" /></div>';

        const forms: Record<string, string> = {
            'a help icon before the first field': `${helpIcon}<input type="text" aria-label="Name" />`,
            'hidden and disabled fields before the first field': `${leadingFields}<input type="text" aria-label="Name" />`,
            'a plain textarea': '<textarea aria-label="Plain"></textarea>',
            'a plain textarea in an editor field':
                '<div class="felement" data-fieldtype="editor"><textarea aria-label="Plain"></textarea></div>',
            'a frame before the first field':
                '<iframe title="Rich text" srcdoc="<p>Text</p>"></iframe><input type="text" aria-label="Name" />',
            'an editable area': '<div contenteditable="true" tabindex="0" role="textbox" aria-label="Rich text"></div>',
            'an editable area without a tabindex': '<div contenteditable="true" role="textbox" aria-label="Rich text"></div>',
            'an editable area nested in another': '<div contenteditable="true" role="textbox" aria-label="Outer">'
                + '<div contenteditable="true" aria-label="Inner"></div></div>',
        };

        describe.each(Object.entries(forms))('with %s', (_description, fields) => {
            const form = `<form id="editelementform">${fields}`
                + '<button type="submit" id="id_saveandcontinue">Save and continue</button></form>';

            it('focuses the dialogue, and the first Escape closes it', async() => {
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValueOnce({html: form, javascript: ''});
                const onClose = jest.fn();
                renderModal(onClose);
                await screen.findByRole('button', {name: 'Save and continue'});

                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'Escape'});

                expect(onClose).toHaveBeenCalledTimes(1);
            });

            it('focuses the dialogue again after Save and continue reloads the form', async() => {
                jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
                const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
                loadFragment.mockResolvedValueOnce({html: form, javascript: ''});
                let finishReload: (value: {html: string; javascript: string}) => void = () => undefined;
                loadFragment.mockReturnValueOnce(new Promise((resolve) => {
                    finishReload = resolve;
                }));
                const onClose = jest.fn();
                renderModal(onClose);
                await clickSaveAndContinue();
                await waitFor(() => {
                    expect(loadFragment).toHaveBeenCalledTimes(2);
                });
                // Focus is lost to the page while the form reloads, as an editor of the old form can do.
                (document.activeElement as HTMLElement).blur();
                expect(document.body).toHaveFocus();

                await act(async() => {
                    finishReload({html: form, javascript: ''});
                });

                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'Escape'});
                expect(onClose).toHaveBeenCalledTimes(1);
            });

            it('focuses the dialogue again after Retry reloads the form', async() => {
                jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
                jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
                const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
                loadFragment.mockResolvedValueOnce({html: form, javascript: ''});
                loadFragment.mockRejectedValueOnce(new Error('reload failed'));
                let finishReload: (value: {html: string; javascript: string}) => void = () => undefined;
                loadFragment.mockReturnValueOnce(new Promise((resolve) => {
                    finishReload = resolve;
                }));
                const onClose = jest.fn();
                renderModal(onClose);
                await clickSaveAndContinue();
                const retry = await screen.findByRole('button', {name: 'Retry'});
                await act(async() => {
                    fireEvent.click(retry);
                });
                (document.activeElement as HTMLElement).blur();
                expect(document.body).toHaveFocus();

                await act(async() => {
                    finishReload({html: form, javascript: ''});
                });

                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'Escape'});
                expect(onClose).toHaveBeenCalledTimes(1);
            });
        });

        it('keeps a frame in the tab order, so Tab reaches it', async() => {
            jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValueOnce({
                html: '<form id="editelementform"><iframe title="Rich text" srcdoc="<p>Text</p>"></iframe></form>',
                javascript: '',
            });
            renderModal();
            const frame = await screen.findByTitle('Rich text');
            await waitFor(() => {
                expect(screen.getByRole('dialog')).toHaveFocus();
            });
            const close = screen.getByRole('button', {name: 'Close'});
            close.focus();

            expect(fireEvent.keyDown(close, {key: 'Tab'})).toBe(true);
            frame.focus();
            // Tab from the last control wraps to the first, and Shift+Tab from the first reaches the frame.
            expect(fireEvent.keyDown(frame, {key: 'Tab'})).toBe(false);
            expect(close).toHaveFocus();
            expect(fireEvent.keyDown(close, {key: 'Tab', shiftKey: true})).toBe(false);
            expect(frame).toHaveFocus();
        });

        it('keeps controls with a negative tabindex out of the Tab order', async() => {
            jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValueOnce({
                html: '<form id="editelementform"><input type="text" aria-label="First" />'
                    + '<div contenteditable="true" tabindex="-1" role="textbox" aria-label="Skipped"></div></form>',
                javascript: '',
            });
            renderModal();
            const first = await screen.findByRole('textbox', {name: 'First'});
            await waitFor(() => {
                expect(screen.getByRole('dialog')).toHaveFocus();
            });

            first.focus();

            // The field is the last control that Tab reaches, so Tab wraps to the first one.
            expect(fireEvent.keyDown(first, {key: 'Tab'})).toBe(false);
            expect(screen.getByRole('button', {name: 'Close'})).toHaveFocus();
        });

        it('does not close a replacement editor when the first load fails late', async() => {
            let notify: () => void = () => undefined;
            jest.spyOn(repository, 'notifyException').mockImplementation(
                () => new Promise<void>((resolve) => {
                    notify = resolve;
                }),
            );
            jest.spyOn(repository, 'loadEditElementFragment').mockRejectedValueOnce(new Error('load failed'));
            const onClose = jest.fn();
            const view = render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={element}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={onClose}
                    onSaved={jest.fn()}
                />,
            );
            await waitFor(() => {
                expect(repository.notifyException).toHaveBeenCalledTimes(1);
            });

            view.rerender(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={{...element, id: 13}}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={onClose}
                    onSaved={jest.fn()}
                />,
            );
            await act(async() => {
                notify();
            });

            expect(onClose).not.toHaveBeenCalled();
        });

        it('keeps the form and does not reload it when the save fails', async() => {
            jest.spyOn(repository, 'saveElement').mockRejectedValue(new Error('save failed'));
            const onSaved = jest.fn();
            renderModal(jest.fn(), onSaved);

            await clickSaveAndContinue();

            expect(onSaved).not.toHaveBeenCalled();
            expect(resetAllFormDirtyStates).not.toHaveBeenCalled();
            expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(1);
        });

        it('stays open and offers a retry when reloading the form fails after the save', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const notifyException = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            loadFragment.mockRejectedValueOnce(new Error('reload failed'));
            const onClose = jest.fn();
            const onSaved = jest.fn();
            renderModal(onClose, onSaved);

            await clickSaveAndContinue();

            const retry = await screen.findByRole('button', {name: 'Retry'});
            expect(notifyException).toHaveBeenCalledTimes(1);
            expect(onSaved).toHaveBeenCalledTimes(1);
            expect(onClose).not.toHaveBeenCalled();
            expect(document.getElementById('editelementform')).toBeNull();

            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            await act(async() => {
                fireEvent.click(retry);
            });

            expect(await screen.findByRole('button', {name: 'Save and continue'})).toBeInTheDocument();
            expect(screen.queryByRole('button', {name: 'Retry'})).toBeNull();
            expect(onClose).not.toHaveBeenCalled();
        });

        it('offers a retry even when displaying the reload failure fails', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            jest.spyOn(repository, 'notifyException').mockRejectedValue(new Error('notification failed'));
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            loadFragment.mockRejectedValueOnce(new Error('reload failed'));
            const onClose = jest.fn();
            renderModal(onClose);

            await clickSaveAndContinue();

            expect(await screen.findByRole('button', {name: 'Retry'})).toBeInTheDocument();
            expect(onClose).not.toHaveBeenCalled();
        });

        it('still updates and reloads when clearing the form dirty state fails after the save', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            resetAllFormDirtyStates.mockImplementation(() => {
                throw new Error('reset failed');
            });
            const notifyException = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            const onSaved = jest.fn();
            renderModal(jest.fn(), onSaved);

            await clickSaveAndContinue();

            await waitFor(() => {
                expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(2);
            });
            expect(onSaved).toHaveBeenCalledWith(expect.objectContaining({id: 12}), true);
            expect(notifyException).not.toHaveBeenCalled();
        });

        it('closes when the first load fails', async() => {
            jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            jest.spyOn(repository, 'loadEditElementFragment').mockRejectedValue(new Error('load failed'));
            const onClose = jest.fn();
            renderModal(onClose);

            await waitFor(() => {
                expect(onClose).toHaveBeenCalledTimes(1);
            });
        });

        /**
         * Renders the modal in a Profiler, which reports every commit once its DOM changes are applied, and records
         * what state the form container is in after each, so no committed render can be missed.
         *
         * @returns Records of the container state, one per commit.
         */
        function renderRecordingCommits() {
            const commits: {hidden: boolean; inert: boolean; spinner: boolean; retry: boolean}[] = [];
            render(
                <Profiler
                    id="modal"
                    onRender={() => {
                        const content = document.querySelector<HTMLElement>('.modal-body > div:not([role])');
                        commits.push({
                            hidden: content?.hidden ?? false,
                            inert: content?.hasAttribute('inert') ?? false,
                            spinner: document.querySelector('[role="status"]') !== null,
                            retry: screen.queryByRole('button', {name: 'Retry'}) !== null,
                        });
                    }}
                >
                    <EditElementModal
                        templateid={7}
                        contextid={42}
                        element={element}
                        currentPosx={40}
                        currentPosy={60}
                        onClose={jest.fn()}
                        onSaved={jest.fn()}
                    />
                </Profiler>,
            );
            return commits;
        }

        it('never shows the old form usable between starting a save and showing the reloaded form', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            let finishReload: () => void = () => undefined;
            let atFetch: {hidden: boolean; inert: boolean} | null = null;
            loadFragment.mockImplementationOnce(() => {
                const content = document.querySelector<HTMLElement>('.modal-body > div:not([role])')!;
                atFetch = {hidden: content.hidden, inert: content.hasAttribute('inert')};

                return new Promise((resolve) => {
                    finishReload = () => resolve({html: formWithContinue, javascript: ''});
                });
            });
            const commits = renderRecordingCommits();
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            const first = commits.length;

            await act(async() => {
                fireEvent.click(button);
            });
            await waitFor(() => {
                expect(loadFragment).toHaveBeenCalledTimes(2);
            });

            // At the moment the reload is requested, and in every render since the save started, the old form is
            // either hidden or inert.
            expect(atFetch).toEqual({hidden: true, inert: true});
            const during = commits.slice(first);
            expect(during.length).toBeGreaterThan(1);
            expect(during.every(({hidden, inert}) => hidden || inert)).toBe(true);
            expect(during[during.length - 1]).toMatchObject({hidden: true, inert: true, spinner: true});

            await act(async() => {
                finishReload();
            });
            await waitFor(() => {
                expect(commits[commits.length - 1]).toMatchObject({hidden: false, inert: false});
            });
        });

        it('never shows the failed form usable when the reload is retried', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            loadFragment.mockRejectedValueOnce(new Error('reload failed'));
            let finishRetry: () => void = () => undefined;
            const commits = renderRecordingCommits();
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await act(async() => {
                fireEvent.click(button);
            });
            const retry = await screen.findByRole('button', {name: 'Retry'});
            loadFragment.mockImplementationOnce(() => new Promise((resolve) => {
                finishRetry = () => resolve({html: formWithContinue, javascript: ''});
            }));
            const first = commits.length;

            await act(async() => {
                fireEvent.click(retry);
            });
            await waitFor(() => {
                expect(loadFragment).toHaveBeenCalledTimes(3);
            });

            // From the click on Retry until the form is back, every render shows the loading state, with the
            // retry button gone, so there is no render in which the content area could be used.
            const during = commits.slice(first);
            expect(during.length).toBeGreaterThan(0);
            expect(during.every(({hidden, inert, spinner, retry: retryShown}) => hidden && inert && spinner && !retryShown))
                .toBe(true);
            expect(screen.getByRole('dialog')).toHaveFocus();

            await act(async() => {
                finishRetry();
            });
            expect(await screen.findByRole('button', {name: 'Save and continue'})).toBeInTheDocument();
        });

        it('ignores a click on the old form while the reload is pending', async() => {
            const saveElement = jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            loadFragment.mockImplementationOnce(() => new Promise(() => undefined));
            renderModal();
            const button = await screen.findByRole('button', {name: 'Save and continue'});

            await act(async() => {
                fireEvent.click(button);
            });
            await waitFor(() => {
                expect(loadFragment).toHaveBeenCalledTimes(2);
            });
            // A script could still click the old controls, which a person cannot, as they are inert.
            let notPrevented = true;
            await act(async() => {
                notPrevented = fireEvent.click(button);
            });

            expect(notPrevented).toBe(false);
            expect(saveElement).toHaveBeenCalledTimes(1);
        });

        it('closes on Escape while the reload is pending, without applying the reload afterwards', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            let finishReload: () => void = () => undefined;
            loadFragment.mockImplementationOnce(() => new Promise((resolve) => {
                finishReload = () => resolve({html: formWithContinue, javascript: ''});
            }));
            const onClose = jest.fn();
            const view = render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={element}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={onClose}
                    onSaved={jest.fn()}
                />,
            );
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await act(async() => {
                fireEvent.click(button);
            });
            await waitFor(() => {
                expect(loadFragment).toHaveBeenCalledTimes(2);
            });

            fireEvent.keyDown(document, {key: 'Escape'});
            expect(onClose).toHaveBeenCalledTimes(1);

            view.unmount();
            await act(async() => {
                finishReload();
            });
            expect(document.getElementById('editelementform')).toBeNull();
        });

        it('can be used again after a successful save', async() => {
            const saveElement = jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            renderModal();

            for (let attempt = 1; attempt <= 2; attempt++) {
                await clickSaveAndContinue();
                await waitFor(() => {
                    expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(attempt + 1);
                });
            }

            expect(saveElement).toHaveBeenCalledTimes(2);
        });
    });
});

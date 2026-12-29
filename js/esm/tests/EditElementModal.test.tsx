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
    name: 'Student name',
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
        mockString('addelement', 'mod_customcert', 'Add element');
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

        /** jsdom has no layout, so a dialogue counts as visible only when it reports a client rectangle. */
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

        it('leaves Escape pressed inside the file picker to the picker', async() => {
            const {onClose} = await renderModal();
            showPicker();

            fireEvent.keyDown(picker.querySelector('button') as HTMLElement, {key: 'Escape'});

            expect(onClose).not.toHaveBeenCalled();
        });

        it('leaves Escape to the file picker when focus is on the body, as after clicking its backdrop', async() => {
            const {onClose} = await renderModal();
            showPicker();

            fireEvent.keyDown(document.body, {key: 'Escape'});
            fireEvent.keyDown(document, {key: 'Escape'});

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

        it('is not closed by an Escape that an outside element handles and stops, like a date selector calendar', async() => {
            const {onClose} = await renderModal();
            const calendar = document.createElement('div');
            const day = document.createElement('button');
            calendar.appendChild(day);
            document.body.appendChild(calendar);
            calendar.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    event.stopPropagation();
                }
            });

            fireEvent.keyDown(day, {key: 'Escape'});

            expect(onClose).not.toHaveBeenCalled();
            calendar.remove();
        });

        it('leaves Tab pressed on an outside element that is not a dialogue alone', async() => {
            await renderModal();
            const calendar = document.createElement('button');
            document.body.appendChild(calendar);
            calendar.focus();

            const notPrevented = fireEvent.keyDown(calendar, {key: 'Tab'});

            expect(notPrevented).toBe(true);
            expect(calendar).toHaveFocus();
            calendar.remove();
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
            await act(async() => {
                fireEvent.click(button);
            });
        }

        it('saves through the web service, keeps the editor open and reloads the form', async() => {
            const saveElement = jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const onClose = jest.fn();
            const onSaved = jest.fn();
            const submitted = jest.fn();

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
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            button.closest('form')?.addEventListener('submit', submitted);
            expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(1);

            await act(async() => {
                fireEvent.click(button);
            });

            await waitFor(() => {
                expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(2);
            });
            expect(saveElement).toHaveBeenCalledWith(7, 12, [{name: 'name', value: 'Student name'}]);
            expect(onSaved).toHaveBeenCalledWith(expect.objectContaining({id: 12}), true);
            expect(resetAllFormDirtyStates).toHaveBeenCalledTimes(1);
            expect(onClose).not.toHaveBeenCalled();
            expect(screen.getByRole('dialog')).toBeInTheDocument();
            // The click is prevented, so the browser never submits the form natively.
            expect(screen.getByRole('button', {name: 'Save and continue'}).closest('form')).not.toBeNull();
        });

        it('prevents native submission of the form', async() => {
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
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            let notPrevented = true;
            await act(async() => {
                notPrevented = fireEvent.click(button);
            });

            expect(notPrevented).toBe(false);
        });

        it('keeps the form and does not reload it when the save fails', async() => {
            jest.spyOn(repository, 'saveElement').mockRejectedValue(new Error('save failed'));
            const onSaved = jest.fn();

            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={element}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={jest.fn()}
                    onSaved={onSaved}
                />,
            );
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await act(async() => {
                fireEvent.click(button);
            });

            expect(onSaved).not.toHaveBeenCalled();
            expect(resetAllFormDirtyStates).not.toHaveBeenCalled();
            expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(1);
        });

        it('stays open and offers a retry when reloading the form fails after the save', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            const onClose = jest.fn();
            const onSaved = jest.fn();
            const notifyException = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
            loadFragment.mockResolvedValueOnce({html: formWithContinue, javascript: ''});
            loadFragment.mockRejectedValueOnce(new Error('reload failed'));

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
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await act(async() => {
                fireEvent.click(button);
            });

            const retry = await screen.findByRole('button', {name: 'Retry'});
            expect(notifyException).toHaveBeenCalledTimes(1);
            expect(onSaved).toHaveBeenCalledTimes(1);
            expect(onClose).not.toHaveBeenCalled();
            expect(screen.getByRole('dialog')).toBeInTheDocument();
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
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await act(async() => {
                fireEvent.click(button);
            });

            expect(await screen.findByRole('button', {name: 'Retry'})).toBeInTheDocument();
            expect(onClose).not.toHaveBeenCalled();
        });

        it('still updates and reloads when clearing the form dirty state fails after the save', async() => {
            jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
            resetAllFormDirtyStates.mockImplementation(() => {
                throw new Error('reset failed');
            });
            const onSaved = jest.fn();
            const notifyException = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);

            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    element={element}
                    currentPosx={40}
                    currentPosy={60}
                    onClose={jest.fn()}
                    onSaved={onSaved}
                />,
            );
            const button = await screen.findByRole('button', {name: 'Save and continue'});
            await act(async() => {
                fireEvent.click(button);
            });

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
            for (let attempt = 1; attempt <= 2; attempt++) {
                const button = await screen.findByRole('button', {name: 'Save and continue'});
                await act(async() => {
                    fireEvent.click(button);
                });
                await waitFor(() => {
                    expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(attempt + 1);
                });
            }

            expect(saveElement).toHaveBeenCalledTimes(2);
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

        describe('Tab from an element in the dialogue that is not one of the controls', () => {
            async function renderWith(controls: string) {
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({
                    html: `<form id="editelementform">${controls}</form>`,
                    javascript: '',
                });
                renderModal();
                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                await screen.findByRole('textbox', {name: 'Name'});
            }

            const editable = '<div contenteditable="true" role="textbox" aria-label="Rich"></div>';
            const nested = '<div contenteditable="true" tabindex="-1" role="group" aria-label="Root">'
                + '<span contenteditable="true" role="textbox" aria-label="Rich">x</span></div>';

            it.each([
                ['a bare editable area', editable],
                ['a nested editable area', nested],
            ])('is left to the browser from %s with controls on both sides', async(name, markup) => {
                await renderWith(`<input type="text" aria-label="Name" />${markup}<button type="button">Last</button>`);
                const rich = screen.getByRole('textbox', {name: 'Rich'});
                rich.focus();

                expect(fireEvent.keyDown(rich, {key: 'Tab'})).toBe(true);
                expect(fireEvent.keyDown(rich, {key: 'Tab', shiftKey: true})).toBe(true);
            });

            it('is left to the browser from an editable area first in the form, so Tab can go on', async() => {
                await renderWith(`${editable}<input type="text" aria-label="Name" /><button type="button">Last</button>`);
                const rich = screen.getByRole('textbox', {name: 'Rich'});
                rich.focus();

                expect(fireEvent.keyDown(rich, {key: 'Tab'})).toBe(true);
                expect(fireEvent.keyDown(rich, {key: 'Tab', shiftKey: true})).toBe(true);
            });

            it('wraps to the first control from an editable area that is last, as moving on would leave the dialogue', async() => {
                await renderWith(`<input type="text" aria-label="Name" /><button type="button">Mid</button>${editable}`);
                const rich = screen.getByRole('textbox', {name: 'Rich'});
                rich.focus();

                expect(fireEvent.keyDown(rich, {key: 'Tab'})).toBe(false);
                expect(screen.getByRole('button', {name: 'Close'})).toHaveFocus();
            });

            it('still wraps from the last and the first control, and from the dialogue itself', async() => {
                await renderWith(`<input type="text" aria-label="Name" />${editable}<button type="button">Last</button>`);
                const close = screen.getByRole('button', {name: 'Close'});
                const last = screen.getByRole('button', {name: 'Last'});

                last.focus();
                expect(fireEvent.keyDown(last, {key: 'Tab'})).toBe(false);
                expect(close).toHaveFocus();

                expect(fireEvent.keyDown(close, {key: 'Tab', shiftKey: true})).toBe(false);
                expect(last).toHaveFocus();

                const dialog = screen.getByRole('dialog');
                dialog.focus();
                expect(fireEvent.keyDown(dialog, {key: 'Tab'})).toBe(false);
                expect(close).toHaveFocus();
                dialog.focus();
                expect(fireEvent.keyDown(dialog, {key: 'Tab', shiftKey: true})).toBe(false);
                expect(last).toHaveFocus();
            });

            it('does not intercept Tab from a control in the middle', async() => {
                await renderWith(`<input type="text" aria-label="Name" /><button type="button">Last</button>`);
                const name = screen.getByRole('textbox', {name: 'Name'});
                name.focus();

                expect(fireEvent.keyDown(name, {key: 'Tab'})).toBe(true);
                expect(fireEvent.keyDown(name, {key: 'Tab', shiftKey: true})).toBe(true);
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

        // Forms whose first control would be a poor place for focus: a help icon, whose popover opens when it is
        // focused, an editor, a frame or an editable area, and hidden or disabled fields before the first field.
        const helpIcon = '<button type="button" class="btn btn-link p-0 me-2 help-icon" data-bs-toggle="popover" '
            + 'data-bs-content="Help text" aria-label="Help with Element name">?</button>';
        const lastControl = '<button type="button" id="id_last">Last</button>';
        const formShapes: Array<[string, string]> = [
            ['a help icon and a field', `${helpIcon}<input type="text" aria-label="Name" />`],
            ['hidden and disabled fields first', '<input type="hidden" name="sesskey" value="x" />'
                + '<input type="text" aria-label="Disabled" disabled /><input type="text" aria-label="Name" />'],
            ['an editor or plain textarea field first', `${helpIcon}<div data-fieldtype="editor"><textarea aria-label="Text"></textarea></div>`
                + '<select aria-label="Later"><option>One</option></select>'],
            ['a frame first', `${helpIcon}<iframe title="Editor frame" srcdoc="<p>Text</p>"></iframe>`
                + '<select aria-label="Later"><option>One</option></select>'],
            ['an editable area first', `${helpIcon}<div contenteditable="true" role="textbox" aria-label="Rich text"></div>`],
            ['a nested editable area first', '<div contenteditable="true" tabindex="-1" role="group" aria-label="Root">'
                + '<span contenteditable="true">x</span></div><input type="text" aria-label="Name" />'],
            ['nothing focusable', '<input type="hidden" name="sesskey" value="x" />'],
        ];
        const shapeForm = (controls: string) => '<form id="editelementform">' + controls + lastControl
            + '<button type="submit" id="id_saveandcontinue">Save and continue</button></form>';

        describe.each(formShapes)('with %s', (name, controls) => {
            const form = shapeForm(controls);

            it('focuses the dialogue after loading, and the first Escape closes it', async() => {
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({html: form, javascript: ''});
                const onClose = jest.fn();
                renderModal(onClose);

                await screen.findByRole('button', {name: 'Last'});

                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                expect(document.querySelectorAll('.popover')).toHaveLength(0);
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'Escape'});
                expect(onClose).toHaveBeenCalledTimes(1);
            });

            it('keeps Tab and Shift+Tab inside, moving in from the dialogue to Close and to the last control', async() => {
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({html: form, javascript: ''});
                renderModal();
                await screen.findByRole('button', {name: 'Last'});
                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                const dialog = screen.getByRole('dialog');

                expect(fireEvent.keyDown(dialog, {key: 'Tab'})).toBe(false);
                expect(screen.getByRole('button', {name: 'Close'})).toHaveFocus();

                dialog.focus();
                expect(fireEvent.keyDown(dialog, {key: 'Tab', shiftKey: true})).toBe(false);
                expect(screen.getByRole('button', {name: 'Save and continue'})).toHaveFocus();
            });

            it('focuses the dialogue again after Save and continue reloads the form', async() => {
                jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
                jest.spyOn(repository, 'loadEditElementFragment').mockResolvedValue({html: form, javascript: ''});
                const onClose = jest.fn();
                renderModal(onClose);
                await clickSaveAndContinue();

                await waitFor(() => {
                    expect(repository.loadEditElementFragment).toHaveBeenCalledTimes(2);
                });
                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'Escape'});
                expect(onClose).toHaveBeenCalledTimes(1);
            });

            it('focuses the dialogue after Retry reloads the form', async() => {
                jest.spyOn(repository, 'saveElement').mockResolvedValue(savedElement);
                const loadFragment = jest.spyOn(repository, 'loadEditElementFragment');
                loadFragment.mockResolvedValueOnce({html: form, javascript: ''});
                loadFragment.mockRejectedValueOnce(new Error('reload failed'));
                loadFragment.mockResolvedValue({html: form, javascript: ''});
                const onClose = jest.fn();
                renderModal(onClose);
                await clickSaveAndContinue();

                await act(async() => {
                    fireEvent.click(await screen.findByRole('button', {name: 'Retry'}));
                });
                await waitFor(() => {
                    expect(loadFragment).toHaveBeenCalledTimes(3);
                });
                await screen.findByRole('button', {name: 'Last'});

                await waitFor(() => {
                    expect(screen.getByRole('dialog')).toHaveFocus();
                });
                fireEvent.keyDown(document.activeElement as HTMLElement, {key: 'Escape'});
                expect(onClose).toHaveBeenCalledTimes(1);
            });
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
    });

    describe('adding an element', () => {
        const newElement = {pageid: 3, type: 'text'};

        it('loads the add form and reports the created element', async() => {
            const created: SaveElementResult = {...savedElement, id: 21};
            const addElement = jest.spyOn(repository, 'addElement').mockResolvedValue(created);
            const saveElement = jest.spyOn(repository, 'saveElement');
            const loadAdd = jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><input name="name" value="New" />'
                    + '<button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            const onAdded = jest.fn();
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={onAdded}
                />,
            );

            const save = await screen.findByRole('button', {name: 'Save'});
            await act(async() => {
                fireEvent.click(save);
            });

            expect(loadAdd).toHaveBeenCalledWith(42, 7, 3, 'text');
            expect(addElement).toHaveBeenCalledWith(7, 3, 'text', [{name: 'name', value: 'New'}]);
            expect(saveElement).not.toHaveBeenCalled();
            expect(resetAllFormDirtyStates).toHaveBeenCalledTimes(1);
            expect(onAdded).toHaveBeenCalledWith(created);
        });

        it('prevents native submission of the form, also while a creation is pending', async() => {
            let finish: (element: SaveElementResult) => void = () => undefined;
            const addElement = jest.spyOn(repository, 'addElement').mockImplementation(
                () => new Promise<SaveElementResult>((resolve) => {
                    finish = resolve;
                }),
            );
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            const submitted = jest.fn((event: Event) => event.preventDefault());
            document.addEventListener('submit', submitted);
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={jest.fn()}
                />,
            );
            const save = await screen.findByRole('button', {name: 'Save'});

            // fireEvent returns false when the default action, a native form submission, was prevented.
            let notPrevented: boolean[] = [];
            await act(async() => {
                notPrevented = [fireEvent.click(save), fireEvent.click(save), fireEvent.click(save)];
            });

            expect(notPrevented).toEqual([false, false, false]);
            expect(addElement).toHaveBeenCalledTimes(1);
            expect(submitted).not.toHaveBeenCalled();

            await act(async() => {
                finish({...savedElement, id: 21});
            });
            document.removeEventListener('submit', submitted);
        });

        it('does not offer Save and continue, which would bypass the creation request', async() => {
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><input name="name" value="New" />'
                    + '<button type="submit" id="id_savechanges">Save</button>'
                    + '<button type="submit" id="id_saveandcontinue">Save and continue</button></form>',
                javascript: '',
            });
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={jest.fn()}
                />,
            );

            await screen.findByRole('button', {name: 'Save'});

            expect(document.getElementById('id_saveandcontinue')).toBeNull();
        });

        it('moves focus to the dialogue rather than a control', async() => {
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><input type="hidden" name="sesskey" value="abc" />'
                    + '<input type="text" name="name" id="id_name" />'
                    + '<button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={jest.fn()}
                />,
            );

            await screen.findByRole('button', {name: 'Save'});

            await waitFor(() => {
                expect(screen.getByRole('dialog')).toHaveFocus();
            });
        });

        it('moves focus to the dialogue when the form has nothing focusable', async() => {
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><input type="hidden" name="sesskey" value="abc" /></form>',
                javascript: '',
            });
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={jest.fn()}
                />,
            );

            await waitFor(() => {
                expect(screen.getByRole('dialog')).toHaveFocus();
            });
        });

        it('completes the creation when clearing the form dirty state fails afterwards', async() => {
            const created: SaveElementResult = {...savedElement, id: 21};
            const addElement = jest.spyOn(repository, 'addElement').mockResolvedValue(created);
            jest.spyOn(repository, 'resetFormDirtyStates').mockRejectedValue(new Error('changechecker unavailable'));
            const notify = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            const onAdded = jest.fn();
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={onAdded}
                />,
            );
            const save = await screen.findByRole('button', {name: 'Save'});

            await act(async() => {
                fireEvent.click(save);
            });

            expect(onAdded).toHaveBeenCalledWith(created);
            expect(notify).not.toHaveBeenCalled();
            expect(addElement).toHaveBeenCalledTimes(1);
        });

        it('keeps the form dirty and reusable when creation fails', async() => {
            jest.spyOn(repository, 'addElement').mockRejectedValue(new Error('Invalid element values'));
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            const notify = jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            const onAdded = jest.fn();
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={onAdded}
                />,
            );

            const save = await screen.findByRole('button', {name: 'Save'});
            await act(async() => {
                fireEvent.click(save);
            });

            expect(notify).toHaveBeenCalledTimes(1);
            expect(onAdded).not.toHaveBeenCalled();
            expect(resetAllFormDirtyStates).not.toHaveBeenCalled();
            expect(screen.getByRole('button', {name: 'Close'})).toBeEnabled();
        });

        it('makes the form inert while the creation is pending and restores it, with focus, when it fails', async() => {
            let rejectAdd: (reason: Error) => void = () => undefined;
            jest.spyOn(repository, 'addElement').mockImplementation(
                () => new Promise<SaveElementResult>((resolve, reject) => {
                    rejectAdd = reject;
                }),
            );
            jest.spyOn(repository, 'loadAddElementFragment').mockResolvedValue({
                html: '<form id="editelementform"><button type="submit" id="id_savechanges">Save</button></form>',
                javascript: '',
            });
            jest.spyOn(repository, 'notifyException').mockResolvedValue(undefined);
            render(
                <EditElementModal
                    templateid={7}
                    contextid={42}
                    newElement={newElement}
                    onClose={jest.fn()}
                    onAdded={jest.fn()}
                />,
            );
            const save = await screen.findByRole('button', {name: 'Save'});
            const content = document.getElementById('editelementform')!.parentElement!;

            await act(async() => {
                fireEvent.click(save);
            });
            expect(content).toHaveAttribute('inert');
            expect(screen.getByRole('dialog')).toHaveFocus();

            await act(async() => {
                rejectAdd(new Error('Invalid element values'));
            });
            expect(content).not.toHaveAttribute('inert');
            expect(save).toHaveFocus();
        });
    });
});

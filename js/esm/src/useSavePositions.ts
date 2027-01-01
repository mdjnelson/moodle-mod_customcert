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
 * Save lifecycle of the certificate rearranger.
 *
 * A save sends a snapshot of the element positions, and a successful response only confirms that
 * snapshot. Elements can keep moving while the request is in flight, so the editor is told exactly
 * which positions and moves were saved and decides for itself what that leaves unsaved.
 *
 * @module     mod_customcert/useSavePositions
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useRef, useState} from 'react';
import {notifyException, savePositions} from './repository';
import type {CertificateElement, ElementPositionValue} from './types';
import {redirect} from '@moodle/lms/core/location';

/** Outcome of the latest save, null before one is attempted and while one is under way. */
export type SaveResult = 'saved' | 'failed' | null;

/** What the save lifecycle needs from the editor. */
export type SavePositionsOptions = {
    templateid: number;
    /** Page to go to after Save and close. */
    editurl: string;
    /** The latest elements, including moves made since the last render. */
    getElements: () => CertificateElement[];
    /** Sequence number of the latest recorded move. */
    getMoveSequence: () => number;
    /** Whether a typed coordinate or a drag is still waiting to be applied or released. */
    hasPendingInput: () => boolean;
    /** Called once the snapshot is persisted, with the positions saved and the last move they include. */
    onPersisted: (positions: ElementPositionValue[], savedThrough: number) => void;
    /** Called just before leaving the page, so the leave-page prompt stays quiet. */
    onLeave: () => void;
};

/**
 * Coordinates saving element positions: one request at a time, a snapshot taken after pending input
 * is applied, and a retry left open when the request fails.
 *
 * @param options Editor hooks, see SavePositionsOptions.
 * @returns The save state and the save action.
 */
export function useSavePositions(options: SavePositionsOptions) {
    const {templateid, editurl, getElements, getMoveSequence, hasPendingInput, onPersisted, onLeave} = options;
    const [saving, setSaving] = useState(false);
    const [saveResult, setSaveResult] = useState<SaveResult>(null);
    // Ref guards against duplicate saves before React re-renders disabled buttons.
    const savingReference = useRef(false);

    const isSaving = useCallback(() => savingReference.current, []);
    const clearFailure = useCallback(() => {
        setSaveResult(null);
    }, []);

    /**
     * Save the positions, leaving the editor afterwards when asked and nothing else needs attention.
     *
     * @param closeAfterSave Whether to go to the edit page once everything is saved.
     * @param commitPending Applies a typed coordinate that was not confirmed yet; returns false when it was rejected.
     */
    const save = useCallback(async(closeAfterSave: boolean, commitPending: () => boolean) => {
        if (savingReference.current || !commitPending()) {
            return;
        }

        // The snapshot and the last move it covers are taken together, so they describe the same state.
        const positions: ElementPositionValue[] = getElements().map(({id, posx, posy}) => ({id, posx, posy}));
        const savedThrough = getMoveSequence();
        savingReference.current = true;
        setSaving(true);
        setSaveResult(null);
        try {
            await savePositions(templateid, positions);
        } catch (error) {
            // The unsaved changes stay in the editor, so the save can be retried.
            savingReference.current = false;
            setSaving(false);
            setSaveResult('failed');
            await notifyException(error);

            return;
        }

        // What was sent is now persisted. Anything moved while the request was in flight is not, so it
        // stays unsaved rather than being lost or reported as saved.
        onPersisted(positions, savedThrough);
        setSaveResult('saved');
        const movedWhileSaving = getElements().some(element => {
            const sent = positions.find(({id}) => id === element.id);

            return sent !== undefined && (sent.posx !== element.posx || sent.posy !== element.posy);
        });
        if (closeAfterSave && !movedWhileSaving && !hasPendingInput()) {
            onLeave();
            redirect(editurl);

            return;
        }

        savingReference.current = false;
        setSaving(false);
    }, [editurl, getElements, getMoveSequence, hasPendingInput, onLeave, onPersisted, templateid]);

    return {
        saving, saveResult, clearFailure, isSaving, save,
    };
}

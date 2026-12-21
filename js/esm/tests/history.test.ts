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
 * Tests for the position history of the certificate rearranger.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {HISTORY_LIMIT} from '../src/constants';
import {
    EMPTY_HISTORY,
    forgetSavedMoves,
    recordMove,
    redoMove,
    settlePersistedCoordinates,
    undoMove,
    type PositionHistory,
    type PositionMove,
} from '../src/history';

/**
 * A move of one element along X.
 *
 * @param sequence Move sequence.
 * @param id Element id.
 * @param from Starting X.
 * @param to Resulting X.
 * @returns The move.
 */
function move(sequence: number, id: number, from: number, to: number): PositionMove {
    return {sequence, id, from: {posx: from, posy: 0}, to: {posx: to, posy: 0}};
}

/**
 * A history made by recording the given moves in order.
 *
 * @param moves Moves to record.
 * @returns The history.
 */
function recorded(...moves: PositionMove[]): PositionHistory {
    return moves.reduce(recordMove, EMPTY_HISTORY);
}

describe('position history', () => {
    it('records one entry per move and ignores moves that change nothing', () => {
        const history = recorded(move(1, 11, 0, 1), move(2, 11, 1, 1), move(3, 11, 1, 2));

        expect(history.past.map(({sequence}) => sequence)).toEqual([1, 3]);
        expect(history.future).toEqual([]);
    });

    it('treats a change on one axis as a change', () => {
        const history = recordMove(EMPTY_HISTORY, {sequence: 1, id: 11, from: {posx: 5, posy: 5}, to: {posx: 5, posy: 6}});

        expect(history.past).toHaveLength(1);
    });

    it('undoes and redoes moves in order', () => {
        const first = move(1, 11, 0, 1);
        const second = move(2, 12, 5, 6);
        let history = recorded(first, second);

        const undone = undoMove(history);
        expect(undone?.move).toBe(second);
        history = undone?.history ?? history;
        expect(undoMove(history)?.move).toBe(first);

        const redone = redoMove(history);
        expect(redone?.move).toBe(second);
        expect(redone?.history.past).toEqual([first, second]);
        expect(redone?.history.future).toEqual([]);
    });

    it('has nothing to undo or redo when empty', () => {
        expect(undoMove(EMPTY_HISTORY)).toBeNull();
        expect(redoMove(EMPTY_HISTORY)).toBeNull();
    });

    it('drops the redo chain when a new move is recorded', () => {
        const undone = undoMove(recorded(move(1, 11, 0, 1), move(2, 11, 1, 2)));

        const history = recordMove(undone?.history ?? EMPTY_HISTORY, move(3, 11, 1, 5));

        expect(history.future).toEqual([]);
        expect(history.past.map(({sequence}) => sequence)).toEqual([1, 3]);
    });

    it('keeps only the most recent moves beyond the limit', () => {
        const moves = Array.from({length: HISTORY_LIMIT + 5}, (_unused, index) => move(index + 1, 11, index, index + 1));

        const history = recorded(...moves);

        expect(history.past).toHaveLength(HISTORY_LIMIT);
        expect(history.past[0].sequence).toBe(6);
        expect(history.past[HISTORY_LIMIT - 1].sequence).toBe(HISTORY_LIMIT + 5);
    });

    it('forgets the moves a save covered, but not later ones, and the redo chain', () => {
        const undone = undoMove(recorded(move(1, 11, 0, 1), move(2, 11, 1, 2), move(3, 12, 5, 6)));
        const history = recordMove(undone?.history ?? EMPTY_HISTORY, move(4, 12, 5, 7));
        const withRedo = undoMove(history)?.history ?? history;

        const saved = forgetSavedMoves(history, 2);

        expect(saved.past.map(({sequence}) => sequence)).toEqual([4]);
        expect(saved.future).toEqual([]);
        expect(forgetSavedMoves(withRedo, 4)).toEqual(EMPTY_HISTORY);
    });

    it('drops the moves of an element whose coordinates were both persisted, but not other elements', () => {
        const undone = undoMove(recorded(move(1, 11, 0, 1), move(2, 12, 5, 6), move(3, 11, 1, 2)));

        const history = settlePersistedCoordinates(undone?.history ?? EMPTY_HISTORY, 11, {posx: 9, posy: 0});

        expect(history.past.map(({sequence}) => sequence)).toEqual([2]);
        expect(history.future).toEqual([]);
    });

    it('fixes a persisted coordinate in every move and keeps the other one undoable', () => {
        const both = (sequence: number, from: [number, number], to: [number, number]): PositionMove => ({
            sequence,
            id: 11,
            from: {posx: from[0], posy: from[1]},
            to: {posx: to[0], posy: to[1]},
        });
        const undone = undoMove(recorded(both(1, [0, 0], [1, 0]), both(2, [1, 0], [1, 5]), both(3, [1, 5], [4, 8])));
        const history = undone?.history ?? EMPTY_HISTORY;

        const xSaved = settlePersistedCoordinates(history, 11, {posx: 9});
        expect(xSaved.past).toEqual([both(2, [9, 0], [9, 5])]);
        expect(xSaved.future).toEqual([both(3, [9, 5], [9, 8])]);

        const ySaved = settlePersistedCoordinates(history, 11, {posy: 7});
        expect(ySaved.past).toEqual([both(1, [0, 7], [1, 7])]);
        expect(ySaved.future).toEqual([both(3, [1, 7], [4, 7])]);
    });

    it('leaves the history alone when the form saved no coordinates', () => {
        const history = recorded(move(1, 11, 0, 1));

        expect(settlePersistedCoordinates(history, 11, {})).toBe(history);
    });
});

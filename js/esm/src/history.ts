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
 * Undo/redo history of unsaved position changes for the certificate rearranger.
 *
 * Each entry is one completed move of one element (a finished drag, a nudge or a committed
 * coordinate), so undoing never touches other elements. The history only covers positions that
 * have not been saved: a save, or saving from the Edit element form, discards the changes it makes
 * permanent, and the persisted baseline is never part of the history.
 *
 * @module     mod_customcert/history
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {HISTORY_LIMIT} from './constants';
import type {PositionMm} from './position';

/** One completed move of one element. */
export type PositionMove = {
    /** Increasing number in the order moves were made, used to tell which moves a save covered. */
    sequence: number;
    /** Element id. */
    id: number;
    /** Position before the move. */
    from: PositionMm;
    /** Position after the move. */
    to: PositionMm;
};

/** Moves that can be undone (oldest first) and moves that were undone and can be redone (next redo last). */
export type PositionHistory = {
    past: PositionMove[];
    future: PositionMove[];
};

/** A history with nothing to undo or redo. */
export const EMPTY_HISTORY: PositionHistory = {past: [], future: []};

/**
 * Record a move. A move to the same position is not a change and is not recorded. A new move
 * ends any redo chain, and the oldest moves are dropped beyond the history limit.
 *
 * @param history Current history.
 * @param move Move to record.
 * @returns The new history.
 */
export function recordMove(history: PositionHistory, move: PositionMove): PositionHistory {
    if (move.from.posx === move.to.posx && move.from.posy === move.to.posy) {
        return history;
    }

    return {past: [...history.past, move].slice(-HISTORY_LIMIT), future: []};
}

/**
 * Take the latest move off the undo stack.
 *
 * @param history Current history.
 * @returns The move to reverse and the new history, or null when there is nothing to undo.
 */
export function undoMove(history: PositionHistory): {move: PositionMove; history: PositionHistory} | null {
    const move = history.past[history.past.length - 1] as PositionMove | undefined;

    return move === undefined
        ? null
        : {move, history: {past: history.past.slice(0, -1), future: [...history.future, move]}};
}

/**
 * Take the latest undone move off the redo stack.
 *
 * @param history Current history.
 * @returns The move to apply again and the new history, or null when there is nothing to redo.
 */
export function redoMove(history: PositionHistory): {move: PositionMove; history: PositionHistory} | null {
    const move = history.future[history.future.length - 1] as PositionMove | undefined;

    return move === undefined
        ? null
        : {move, history: {past: [...history.past, move], future: history.future.slice(0, -1)}};
}

/**
 * Discard the history of positions that have just been persisted by a save. Moves made after the
 * save began are not covered by it and stay undoable; anything that could be redone is dropped.
 *
 * @param history Current history.
 * @param savedThrough Sequence of the last move included in the save.
 * @returns The new history.
 */
export function forgetSavedMoves(history: PositionHistory, savedThrough: number): PositionHistory {
    return {past: history.past.filter(move => move.sequence > savedThrough), future: []};
}

/**
 * Settle the history of one element after the Edit element form persisted some of its coordinates
 * on its own. An undo or redo must never change a persisted coordinate, so that axis is fixed at the
 * saved value in every move of the element, and moves left with no change are dropped. Coordinates the form
 * did not save keep their history.
 *
 * @param history Current history.
 * @param id Element whose coordinates were persisted.
 * @param persisted The coordinates the form saved; an axis the form did not submit is left out.
 * @returns The new history.
 */
export function settlePersistedCoordinates(
    history: PositionHistory,
    id: number,
    persisted: Partial<PositionMm>,
): PositionHistory {
    if (persisted.posx === undefined && persisted.posy === undefined) {
        return history;
    }

    const fix = (position: PositionMm): PositionMm => ({
        posx: persisted.posx ?? position.posx,
        posy: persisted.posy ?? position.posy,
    });
    const settle = (moves: PositionMove[]) => moves
        .map(move => (move.id === id ? {...move, from: fix(move.from), to: fix(move.to)} : move))
        .filter(move => move.from.posx !== move.to.posx || move.from.posy !== move.to.posy);

    return {past: settle(history.past), future: settle(history.future)};
}

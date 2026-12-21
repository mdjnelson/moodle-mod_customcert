var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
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
import { HISTORY_LIMIT } from "./constants";
const EMPTY_HISTORY = { past: [], future: [] };
function recordMove(history, move) {
  if (move.from.posx === move.to.posx && move.from.posy === move.to.posy) {
    return history;
  }
  return { past: [...history.past, move].slice(-HISTORY_LIMIT), future: [] };
}
__name(recordMove, "recordMove");
function undoMove(history) {
  const move = history.past[history.past.length - 1];
  return move === void 0 ? null : { move, history: { past: history.past.slice(0, -1), future: [...history.future, move] } };
}
__name(undoMove, "undoMove");
function redoMove(history) {
  const move = history.future[history.future.length - 1];
  return move === void 0 ? null : { move, history: { past: [...history.past, move], future: history.future.slice(0, -1) } };
}
__name(redoMove, "redoMove");
function forgetSavedMoves(history, savedThrough) {
  return { past: history.past.filter((move) => move.sequence > savedThrough), future: [] };
}
__name(forgetSavedMoves, "forgetSavedMoves");
function settlePersistedCoordinates(history, id, persisted) {
  if (persisted.posx === void 0 && persisted.posy === void 0) {
    return history;
  }
  const fix = /* @__PURE__ */ __name((position) => ({
    posx: persisted.posx ?? position.posx,
    posy: persisted.posy ?? position.posy
  }), "fix");
  const settle = /* @__PURE__ */ __name((moves) => moves.map((move) => move.id === id ? { ...move, from: fix(move.from), to: fix(move.to) } : move).filter((move) => move.from.posx !== move.to.posx || move.from.posy !== move.to.posy), "settle");
  return { past: settle(history.past), future: settle(history.future) };
}
__name(settlePersistedCoordinates, "settlePersistedCoordinates");
export {
  EMPTY_HISTORY,
  forgetSavedMoves,
  recordMove,
  redoMove,
  settlePersistedCoordinates,
  undoMove
};
//# sourceMappingURL=history.dev.js.map

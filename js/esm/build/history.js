import{HISTORY_LIMIT as u}from"./constants";/**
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
 */const f={past:[],future:[]};function P(o,t){return t.from.posx===t.to.posx&&t.from.posy===t.to.posy?o:{past:[...o.past,t].slice(-u),future:[]}}function a(o){const t=o.past[o.past.length-1];return t===void 0?null:{move:t,history:{past:o.past.slice(0,-1),future:[...o.future,t]}}}function M(o){const t=o.future[o.future.length-1];return t===void 0?null:{move:t,history:{past:[...o.past,t],future:o.future.slice(0,-1)}}}function l(o,t){return{past:o.past.filter(s=>s.sequence>t),future:[]}}function y(o,t,s){if(s.posx===void 0&&s.posy===void 0)return o;const e=n=>({posx:s.posx??n.posx,posy:s.posy??n.posy}),r=n=>n.map(i=>i.id===t?{...i,from:e(i.from),to:e(i.to)}:i).filter(i=>i.from.posx!==i.to.posx||i.from.posy!==i.to.posy);return{past:r(o.past),future:r(o.future)}}export{f as EMPTY_HISTORY,l as forgetSavedMoves,P as recordMove,M as redoMove,y as settlePersistedCoordinates,a as undoMove};

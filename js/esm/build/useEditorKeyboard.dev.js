var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Keyboard handling for the certificate rearranger.
 *
 * Owns the document-level shortcuts (undo, redo, arrow nudging and Escape), the checks for which part of the
 * page a key press belongs to, and the listeners that carry them. Movement limits stay in ./position and
 * the undo history in ./history; the editor supplies what to do with each result.
 *
 * @module     mod_customcert/useEditorKeyboard
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useEffect, useRef } from "react";
import { KEYBOARD_NUDGE_MM, KEYBOARD_NUDGE_MM_LARGE } from "./constants";
import { constrainPosition } from "./position";
const OWN_KEYS_SELECTOR = 'input, textarea, select, [contenteditable]:not([contenteditable="false"]), dialog, [role="dialog"], [aria-modal="true"], [role="menu"], .dropdown-menu';
function hasOwnKeys(target) {
  return target instanceof Element && target.closest(OWN_KEYS_SELECTOR) !== null;
}
__name(hasOwnKeys, "hasOwnKeys");
function isEditorTarget(target, editorActive, regions) {
  if (!(target instanceof Element) || target === document.body || target === document.documentElement) {
    return editorActive;
  }
  return target.closest(regions) !== null && !hasOwnKeys(target);
}
__name(isEditorTarget, "isEditorTarget");
function isEditorShortcutTarget(target, editorActive) {
  return isEditorTarget(target, editorActive, ".rearrange-header, .rearrange-workspace");
}
__name(isEditorShortcutTarget, "isEditorShortcutTarget");
function isComposingKey(event) {
  return event.isComposing || event.keyCode === 229;
}
__name(isComposingKey, "isComposingKey");
const NUDGE_DIRECTIONS = /* @__PURE__ */ new Map([
  ["ArrowLeft", { x: -1, y: 0 }],
  ["ArrowRight", { x: 1, y: 0 }],
  ["ArrowUp", { x: 0, y: -1 }],
  ["ArrowDown", { x: 0, y: 1 }]
]);
function isNudgeTarget(target, editorActive) {
  return isEditorTarget(target, editorActive, ".rearrange-canvas-wrap, .rearrange-elements-list");
}
__name(isNudgeTarget, "isNudgeTarget");
function isPlainKey(event) {
  return !event.defaultPrevented && !isComposingKey(event) && !event.ctrlKey && !event.metaKey && !event.altKey;
}
__name(isPlainKey, "isPlainKey");
function useEditorKeyboard(options) {
  const {
    editorReference,
    elements,
    page,
    sizes,
    selectedId,
    shortcutsEnabled,
    isDragging,
    onMove,
    onSelect,
    onUndo,
    onRedo
  } = options;
  const editorActiveReference = useRef(true);
  useEffect(() => {
    const handleShortcut = /* @__PURE__ */ __name((event) => {
      if (event.defaultPrevented || isComposingKey(event) || event.altKey || !(event.ctrlKey || event.metaKey) || !shortcutsEnabled || !isEditorShortcutTarget(event.target, editorActiveReference.current)) {
        return;
      }
      const key = event.key.toLowerCase();
      let handled = false;
      if (key === "z") {
        handled = event.shiftKey ? onRedo() : onUndo();
      } else if (key === "y" && event.ctrlKey && !event.metaKey && !event.shiftKey) {
        handled = onRedo();
      }
      if (handled) {
        event.preventDefault();
      }
    }, "handleShortcut");
    document.addEventListener("keydown", handleShortcut);
    return () => {
      document.removeEventListener("keydown", handleShortcut);
    };
  }, [onRedo, onUndo, shortcutsEnabled]);
  const clearedReference = useRef(false);
  const previousSelectedReference = useRef(selectedId);
  useEffect(() => {
    if (selectedId === null && previousSelectedReference.current !== null) {
      clearedReference.current = true;
    }
    previousSelectedReference.current = selectedId;
  }, [selectedId]);
  useEffect(() => {
    const track = /* @__PURE__ */ __name((event) => {
      if (event.type === "focusin") {
        clearedReference.current = false;
      }
      editorActiveReference.current = event.target instanceof Node && editorReference.current?.contains(event.target) === true;
    }, "track");
    document.addEventListener("pointerdown", track, { capture: true });
    document.addEventListener("focusin", track, { capture: true });
    return () => {
      document.removeEventListener("pointerdown", track, { capture: true });
      document.removeEventListener("focusin", track, { capture: true });
    };
  }, [editorReference]);
  useEffect(() => {
    const handleNudge = /* @__PURE__ */ __name((event) => {
      const direction = NUDGE_DIRECTIONS.get(event.key);
      if (!direction && event.key !== "Escape" || !isPlainKey(event) || !shortcutsEnabled || isDragging() || !isNudgeTarget(event.target, editorActiveReference.current)) {
        return;
      }
      if (!direction) {
        onSelect(null);
        return;
      }
      const focused = event.target instanceof Element ? event.target.closest(".element") : null;
      if (focused && selectedId === null && clearedReference.current) {
        return;
      }
      const id = focused ? elements.find((element2) => `element-${element2.id}` === focused.id)?.id : selectedId;
      const element = elements.find((candidate) => candidate.id === id);
      if (!element) {
        return;
      }
      const step = event.shiftKey ? KEYBOARD_NUDGE_MM_LARGE : KEYBOARD_NUDGE_MM;
      const size = sizes[element.id] ?? { width: 0, height: 0 };
      const target = constrainPosition(
        { posx: element.posx + direction.x * step, posy: element.posy + direction.y * step },
        { posx: element.posx, posy: element.posy },
        element.refpoint,
        size.width,
        size.height,
        page
      );
      event.preventDefault();
      onSelect(element.id);
      onMove(element.id, target.posx, target.posy, target.constrained);
    }, "handleNudge");
    document.addEventListener("keydown", handleNudge);
    return () => {
      document.removeEventListener("keydown", handleNudge);
    };
  }, [elements, isDragging, onMove, onSelect, page, selectedId, shortcutsEnabled, sizes]);
}
__name(useEditorKeyboard, "useEditorKeyboard");
export {
  hasOwnKeys,
  isPlainKey,
  useEditorKeyboard
};
//# sourceMappingURL=useEditorKeyboard.dev.js.map

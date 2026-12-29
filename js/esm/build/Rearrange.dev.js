var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * React certificate rearranger.
 *
 * Owns the interactive PDF preview: drag/keyboard positioning, element
 * selection (canvas and elements panel) and explicit editing of the selection.
 * Element preview HTML and edit forms remain server-rendered so third-party
 * customcertelement_* plugins keep working without frontend changes.
 *
 * @module     mod_customcert/Rearrange
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {
  Fragment,
  useCallback,
  useEffect,
  useId,
  useMemo,
  useRef,
  useState
} from "react";
import { getString, getStrings } from "@moodle/lms/core/stringUtils";
import { redirect } from "@moodle/lms/core/location";
import CertificateElement from "./CertificateElement";
import {
  KEYBOARD_NUDGE_MM,
  KEYBOARD_NUDGE_MM_LARGE,
  REF_POINT_TOPLEFT,
  ZOOM_STEPS
} from "./constants";
import EditElementModal from "./EditElementModal";
import {
  EMPTY_HISTORY,
  forgetSavedMoves,
  recordMove,
  redoMove,
  settlePersistedCoordinates,
  undoMove
} from "./history";
import PositionInspector from "./PositionInspector";
import {
  constrainPosition,
  fitZoom,
  isPositionOutOfBounds,
  isRectVisibleWithin,
  leftPxFromPosxMm,
  mmToPx,
  stepZoom,
  topPxFromPosyMm
} from "./position";
import { confirmDiscard, notifyException, savePositions } from "./repository";
function cssPixels(value) {
  const pixels = Number(value.replace("px", ""));
  return Number.isNaN(pixels) ? 0 : pixels;
}
__name(cssPixels, "cssPixels");
function horizontalPadding(element) {
  const style = getComputedStyle(element);
  return cssPixels(style.paddingLeft) + cssPixels(style.paddingRight);
}
__name(horizontalPadding, "horizontalPadding");
function verticalPadding(element) {
  const style = getComputedStyle(element);
  return cssPixels(style.paddingTop) + cssPixels(style.paddingBottom);
}
__name(verticalPadding, "verticalPadding");
function isBeyondPage(element, size, page) {
  const left = leftPxFromPosxMm(element.posx, element.refpoint, size.width);
  const top = topPxFromPosyMm(element.posy);
  return left >= mmToPx(page.width) || left + size.width < 0 || top >= mmToPx(page.height) || top + size.height < 0;
}
__name(isBeyondPage, "isBeyondPage");
const PDF_FALLBACK_COLOUR = "#808080";
function pdfBorderColour(html) {
  const preview = new DOMParser().parseFromString(html, "text/html").body.firstElementChild;
  const declared = /(?:^|;)\s*color\s*:(?<value>[^;]*)/iu.exec(preview?.getAttribute("style") ?? "")?.groups?.value ?? "";
  const colour = declared.trim().toLowerCase();
  return /^#(?:[\da-f]{3}){1,2}$/u.test(colour) ? colour : PDF_FALLBACK_COLOUR;
}
__name(pdfBorderColour, "pdfBorderColour");
function pageBorderStyle(element, zoom) {
  const widthPx = (element.width ?? 0) > 0 ? mmToPx((element.width ?? 0) / 2) : 1 / zoom;
  return {
    boxShadow: `inset 0 0 0 ${widthPx}px ${pdfBorderColour(element.html)}`,
    "--rearrange-border-width": `${widthPx}px`
  };
}
__name(pageBorderStyle, "pageBorderStyle");
function isEditorShortcutTarget(target) {
  if (!(target instanceof Element)) {
    return true;
  }
  if (target === document.body || target === document.documentElement) {
    return true;
  }
  return target.closest(".rearrange-header, .rearrange-workspace") !== null && target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="dialog"], [aria-modal="true"]') === null;
}
__name(isEditorShortcutTarget, "isEditorShortcutTarget");
const NUDGE_DIRECTIONS = /* @__PURE__ */ new Map([
  ["ArrowLeft", { x: -1, y: 0 }],
  ["ArrowRight", { x: 1, y: 0 }],
  ["ArrowUp", { x: 0, y: -1 }],
  ["ArrowDown", { x: 0, y: 1 }]
]);
function isNudgeTarget(target, editorActive) {
  if (!(target instanceof Element)) {
    return false;
  }
  if (target === document.body || target === document.documentElement) {
    return editorActive;
  }
  return target.closest(".rearrange-canvas-wrap, .rearrange-elements-list") !== null;
}
__name(isNudgeTarget, "isNudgeTarget");
function hasUnsavedPositions(elements, saved) {
  return elements.some((element) => {
    const persisted = saved[element.id];
    return persisted !== void 0 && (persisted.posx !== element.posx || persisted.posy !== element.posy);
  });
}
__name(hasUnsavedPositions, "hasUnsavedPositions");
function Rearrange(props) {
  const {
    templateid,
    contextid,
    pageid,
    page,
    elements: initialElements,
    elementtypes,
    editurl
  } = props;
  const [elements, setElements] = useState(initialElements);
  const [savedPositions, setSavedPositions] = useState(() => Object.fromEntries(
    initialElements.map((element) => [element.id, { posx: element.posx, posy: element.posy }])
  ));
  const [saveResult, setSaveResult] = useState(null);
  const [history, setHistory] = useState(EMPTY_HISTORY);
  const historyReference = useRef(EMPTY_HISTORY);
  const updateHistory = useCallback((update) => {
    historyReference.current = update(historyReference.current);
    setHistory(historyReference.current);
  }, []);
  const moveSequenceReference = useRef(0);
  const [typedPending, setTypedPending] = useState(false);
  const typedPendingReference = useRef(false);
  const handleTypedPending = useCallback((pending) => {
    typedPendingReference.current = pending;
    setTypedPending(pending);
  }, []);
  const unsaved = hasUnsavedPositions(elements, savedPositions) || typedPending;
  if (!unsaved && saveResult === "failed") {
    setSaveResult(null);
  }
  const elementsReference = useRef(elements);
  const leavingReference = useRef(false);
  useEffect(() => {
    elementsReference.current = elements;
  }, [elements]);
  const [editingId, setEditingId] = useState(null);
  const [addingType, setAddingType] = useState(null);
  const [pickerOpen, setPickerOpen] = useState(false);
  const [selectedId, setSelectedId] = useState(null);
  const [saving, setSaving] = useState(false);
  const savingRef = useRef(false);
  const [saveAndCloseLabel, setSaveAndCloseLabel] = useState("Save and close");
  const [saveAndContinueLabel, setSaveAndContinueLabel] = useState("Save and continue");
  const [cancelLabel, setCancelLabel] = useState("Cancel");
  const [pageLabel, setPageLabel] = useState("Certificate page");
  const [elementsLabel, setElementsLabel] = useState("Elements");
  const [noElementsLabel, setNoElementsLabel] = useState("There are no elements on this page.");
  const [newElementLabels, setNewElementLabels] = useState({ add: "Add element", type: "Element type" });
  const [saveLabels, setSaveLabels] = useState({
    unsaved: "Unsaved changes",
    saving: "Saving...",
    saved: "Saved",
    failed: "Your changes could not be saved. They have been kept, so you can try again.",
    discardTitle: "Discard unsaved changes?",
    discardQuestion: "The new element positions have not been saved and will be lost. Changes already saved from the Edit element form are not undone.",
    discard: "Discard changes"
  });
  const [historyLabels, setHistoryLabels] = useState({ undo: "Undo", redo: "Redo" });
  const [toolLabels, setToolLabels] = useState({
    tools: "Canvas tools",
    guides: "Show margin guides",
    size: `${page.width} \xD7 ${page.height} mm`
  });
  const [selectionLabels, setSelectionLabels] = useState({ none: "No element selected.", selected: "Selected element: {$a}" });
  const [zoomLabels, setZoomLabels] = useState({
    group: "Zoom",
    level: "Zoom level",
    zoomIn: "Zoom in",
    zoomOut: "Zoom out",
    fitPage: "Fit to page ({$a}%)",
    fitWidth: "Fit to width ({$a}%)",
    actual: "{$a}% (Actual size)",
    percent: "{$a}%"
  });
  const [zoomMode, setZoomMode] = useState("page");
  const [fitScales, setFitScales] = useState({ page: 1, width: 1 });
  const zoom = zoomMode === "page" || zoomMode === "width" ? fitScales[zoomMode] : zoomMode;
  const [showGuides, setShowGuides] = useState(true);
  const [fallbackNames, setFallbackNames] = useState({});
  const [selectionLayer, setSelectionLayer] = useState(null);
  const [sizes, setSizes] = useState({});
  const [dragPreview, setDragPreview] = useState(null);
  const activeDragsReference = useRef(/* @__PURE__ */ new Set());
  const [positionFeedback, setPositionFeedback] = useState(null);
  const [feedbackSelectionId, setFeedbackSelectionId] = useState(null);
  if (feedbackSelectionId !== selectedId) {
    setFeedbackSelectionId(selectedId);
    if (positionFeedback?.feedback === "invalid") {
      setPositionFeedback(null);
    }
  }
  const canvasWrapReference = useRef(null);
  const pickerReference = useRef(null);
  const pickerToggleReference = useRef(null);
  const inspectorReference = useRef(null);
  const panelHeadingId = useId();
  const pickerId = useId();
  const guidesId = useId();
  const selectionStatusId = useId();
  useEffect(() => {
    let cancelled = false;
    getString("saveandclose", "mod_customcert").then((value) => {
      if (!cancelled) {
        setSaveAndCloseLabel(value);
      }
      return void 0;
    }).catch(() => {
    });
    getString("saveandcontinue", "mod_customcert").then((value) => {
      if (!cancelled) {
        setSaveAndContinueLabel(value);
      }
      return void 0;
    }).catch(() => {
    });
    getString("cancel", "core").then((value) => {
      if (!cancelled) {
        setCancelLabel(value);
      }
      return void 0;
    }).catch(() => {
    });
    getString("certificatepage", "mod_customcert").then((value) => {
      if (!cancelled) {
        setPageLabel(value);
      }
      return void 0;
    }).catch(() => {
    });
    getStrings([
      { key: "elements", component: "mod_customcert" },
      { key: "noelementsonpage", component: "mod_customcert" },
      { key: "zoom", component: "mod_customcert" },
      { key: "zoomin", component: "mod_customcert" },
      { key: "zoomout", component: "mod_customcert" },
      { key: "zoomfitwidth", component: "mod_customcert", param: "{$a}" },
      { key: "zoompercent", component: "mod_customcert", param: "{$a}" },
      { key: "addelement", component: "mod_customcert" },
      { key: "elementtype", component: "mod_customcert" }
    ]).then(([list, empty, group, zoomIn, zoomOut, fitWidth, percent, add, type]) => {
      if (!cancelled) {
        setElementsLabel(list);
        setNoElementsLabel(empty);
        setNewElementLabels({ add, type });
        setZoomLabels((current) => ({
          ...current,
          group,
          zoomIn,
          zoomOut,
          fitWidth,
          percent
        }));
      }
      return void 0;
    }).catch(() => {
    });
    getStrings([
      { key: "zoomlevel", component: "mod_customcert" },
      { key: "zoomfitpage", component: "mod_customcert", param: "{$a}" },
      { key: "zoomactualsize", component: "mod_customcert", param: "{$a}" },
      { key: "canvastools", component: "mod_customcert" },
      { key: "showmarginguides", component: "mod_customcert" },
      { key: "noelementselected", component: "mod_customcert" },
      // The placeholder is kept and substituted in render so the status follows the selection.
      { key: "selectedelement", component: "mod_customcert", param: "{$a}" },
      { key: "pagesize", component: "mod_customcert", param: { width: page.width, height: page.height } }
    ]).then(([level, fitPage, actual, tools, guides, noneSelected, selected, size]) => {
      if (!cancelled) {
        setToolLabels({ tools, guides, size });
        setSelectionLabels({ none: noneSelected, selected });
        setZoomLabels((current) => ({
          ...current,
          level,
          fitPage,
          actual
        }));
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, [page.height, page.width]);
  useEffect(() => {
    let cancelled = false;
    getStrings([
      { key: "positionsunsaved", component: "mod_customcert" },
      { key: "positionssaving", component: "mod_customcert" },
      { key: "positionssaved", component: "mod_customcert" },
      { key: "positionssavefailed", component: "mod_customcert" },
      { key: "discardpositionchanges", component: "mod_customcert" },
      { key: "discardpositionchangesconfirm", component: "mod_customcert" },
      { key: "discardchanges", component: "mod_customcert" },
      { key: "undo", component: "mod_customcert" },
      { key: "redo", component: "mod_customcert" }
    ]).then(([unsavedLabel, savingLabel, saved, failed, discardTitle, discardQuestion, discard, undo, redo]) => {
      if (!cancelled) {
        setHistoryLabels({ undo, redo });
        setSaveLabels({
          unsaved: unsavedLabel,
          saving: savingLabel,
          saved,
          failed,
          discardTitle,
          discardQuestion,
          discard
        });
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, []);
  const protectLeaving = unsaved || saving;
  useEffect(() => {
    if (!protectLeaving) {
      return void 0;
    }
    const warn = /* @__PURE__ */ __name((event) => {
      if (!leavingReference.current) {
        event.preventDefault();
      }
    }, "warn");
    window.addEventListener("beforeunload", warn);
    return () => {
      window.removeEventListener("beforeunload", warn);
    };
  }, [protectLeaving]);
  const unnamedIds = elements.filter((element) => element.name === "").map((element) => element.id).join(",");
  useEffect(() => {
    if (unnamedIds === "") {
      return void 0;
    }
    let cancelled = false;
    const ids = unnamedIds.split(",").map(Number);
    getStrings(ids.map((id) => ({ key: "elementdefaultname", component: "mod_customcert", param: id }))).then((names) => {
      if (!cancelled) {
        setFallbackNames(Object.fromEntries(ids.map((id, index) => [id, names[index]])));
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, [unnamedIds]);
  const elementLabel = useCallback((element) => {
    if (element.name !== "") {
      return element.name;
    }
    return fallbackNames[element.id] ?? `Element ${element.id}`;
  }, [fallbackNames]);
  const pageStyle = useMemo(() => ({
    width: `${page.width}mm`,
    height: `${page.height}mm`,
    position: "absolute",
    top: 0,
    left: 0,
    transform: zoom === 1 ? void 0 : `scale(${zoom})`,
    transformOrigin: "top left"
  }), [page.height, page.width, zoom]);
  const sizerStyle = useMemo(() => ({
    width: mmToPx(page.width) * zoom,
    height: mmToPx(page.height) * zoom
  }), [page.height, page.width, zoom]);
  useEffect(() => {
    const wrap = canvasWrapReference.current;
    if (!wrap) {
      return void 0;
    }
    const update = /* @__PURE__ */ __name(() => {
      const width = wrap.clientWidth - horizontalPadding(wrap);
      const height = wrap.clientHeight - verticalPadding(wrap);
      const next = { page: fitZoom(width, page, height), width: fitZoom(width, page) };
      setFitScales((current) => current.page === next.page && current.width === next.width ? current : next);
    }, "update");
    update();
    if (typeof ResizeObserver === "undefined") {
      return void 0;
    }
    const observer = new ResizeObserver(update);
    observer.observe(wrap);
    return () => {
      observer.disconnect();
    };
  }, [page]);
  const zoomButtonClass = "btn btn-outline-secondary btn-sm";
  const zoomInTo = stepZoom(zoom, 1);
  const zoomOutTo = stepZoom(zoom, -1);
  const withPercent = /* @__PURE__ */ __name((label, scale) => label.replace("{$a}", () => String(Math.round(scale * 100))), "withPercent");
  const namedZoomLabel = /* @__PURE__ */ __name((name, scale) => name.includes("{$a}") ? withPercent(name, scale) : `${name} (${withPercent(zoomLabels.percent, scale)})`, "namedZoomLabel");
  const zoomOptionLabel = /* @__PURE__ */ __name((mode) => {
    if (mode === "page" || mode === "width") {
      return namedZoomLabel(mode === "page" ? zoomLabels.fitPage : zoomLabels.fitWidth, fitScales[mode]);
    }
    return mode === 1 ? namedZoomLabel(zoomLabels.actual, 1) : withPercent(zoomLabels.percent, mode);
  }, "zoomOptionLabel");
  const editingElement = editingId === null ? null : elements.find((element) => element.id === editingId) ?? null;
  const setElementPosition = useCallback((id, posx, posy) => {
    elementsReference.current = elementsReference.current.map((element) => element.id === id ? { ...element, posx, posy } : element);
    setElements((current) => current.map((element) => element.id === id ? { ...element, posx, posy } : element));
  }, []);
  const handlePositionChange = useCallback((id, posx, posy, constrained) => {
    const previous = elementsReference.current.find((element) => element.id === id);
    if (previous) {
      moveSequenceReference.current += 1;
      const move = {
        sequence: moveSequenceReference.current,
        id,
        from: { posx: previous.posx, posy: previous.posy },
        to: { posx, posy }
      };
      updateHistory((current) => recordMove(current, move));
    }
    setElementPosition(id, posx, posy);
    setPositionFeedback(constrained ? { id, feedback: "constrained" } : null);
  }, [setElementPosition, updateHistory]);
  const historyAvailable = !saving && editingId === null && addingType === null;
  const canUndo = historyAvailable && (history.past.length > 0 || typedPending);
  const canRedo = historyAvailable && history.future.length > 0;
  const handleDragPreview = useCallback((id, position) => {
    if (position === null) {
      activeDragsReference.current.delete(id);
    } else {
      activeDragsReference.current.add(id);
    }
    setDragPreview((current) => {
      if (position === null) {
        return null;
      }
      if (current?.id === id && current.posx === position.posx && current.posy === position.posy && current.constrained === position.constrained) {
        return current;
      }
      return { ...position, id };
    });
    setPositionFeedback((current) => {
      if (!position?.constrained) {
        return null;
      }
      return current?.id === id && current.feedback === "constrained" ? current : { id, feedback: "constrained" };
    });
  }, []);
  const handleSizeChange = useCallback((id, width, height) => {
    setSizes((current) => {
      const size = current[id];
      if (size?.width === width && size.height === height) {
        return current;
      }
      return { ...current, [id]: { width, height } };
    });
  }, []);
  const selectedElement = selectedId === null ? null : elements.find((element) => element.id === selectedId) ?? null;
  const handlePositionInput = useCallback((posx, posy) => {
    if (!selectedElement) {
      return elements;
    }
    const size = sizes[selectedElement.id] ?? { width: 0, height: 0 };
    const target = constrainPosition(
      { posx, posy },
      { posx: selectedElement.posx, posy: selectedElement.posy },
      selectedElement.refpoint,
      size.width,
      size.height,
      page
    );
    handlePositionChange(selectedElement.id, target.posx, target.posy, target.constrained);
    return elements.map((element) => element.id === selectedElement.id ? { ...element, posx: target.posx, posy: target.posy } : element);
  }, [elements, handlePositionChange, page, selectedElement, sizes]);
  const commitPendingPosition = useCallback(() => {
    const pending = inspectorReference.current?.commitPending() ?? null;
    if (pending === "invalid") {
      return null;
    }
    return pending === null ? elements : handlePositionInput(pending.posx, pending.posy);
  }, [elements, handlePositionInput]);
  const applyHistoryMove = useCallback((id, position) => {
    setElementPosition(id, position.posx, position.posy);
    setPositionFeedback(null);
    setSelectedId(id);
  }, [setElementPosition]);
  const handleUndo = useCallback(() => {
    if (!historyAvailable || activeDragsReference.current.size > 0 || commitPendingPosition() === null) {
      return false;
    }
    const result = undoMove(historyReference.current);
    if (result === null) {
      return false;
    }
    updateHistory(() => result.history);
    applyHistoryMove(result.move.id, result.move.from);
    return true;
  }, [applyHistoryMove, commitPendingPosition, historyAvailable, updateHistory]);
  const handleRedo = useCallback(() => {
    if (!historyAvailable || activeDragsReference.current.size > 0 || commitPendingPosition() === null) {
      return false;
    }
    const result = redoMove(historyReference.current);
    if (result === null) {
      return false;
    }
    updateHistory(() => result.history);
    applyHistoryMove(result.move.id, result.move.to);
    return true;
  }, [applyHistoryMove, commitPendingPosition, historyAvailable, updateHistory]);
  useEffect(() => {
    const handleShortcut = /* @__PURE__ */ __name((event) => {
      if (event.defaultPrevented || event.isComposing || event.altKey || !(event.ctrlKey || event.metaKey) || !isEditorShortcutTarget(event.target)) {
        return;
      }
      const key = event.key.toLowerCase();
      let handled = false;
      if (key === "z") {
        handled = event.shiftKey ? handleRedo() : handleUndo();
      } else if (key === "y" && event.ctrlKey && !event.metaKey && !event.shiftKey) {
        handled = handleRedo();
      }
      if (handled) {
        event.preventDefault();
      }
    }, "handleShortcut");
    document.addEventListener("keydown", handleShortcut);
    return () => {
      document.removeEventListener("keydown", handleShortcut);
    };
  }, [handleRedo, handleUndo]);
  const editorReference = useRef(null);
  const editorActiveReference = useRef(true);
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
    document.addEventListener("focusin", track);
    return () => {
      document.removeEventListener("pointerdown", track, { capture: true });
      document.removeEventListener("focusin", track);
    };
  }, []);
  const nudgeEditable = editingId === null && addingType === null && !pickerOpen;
  useEffect(() => {
    const handleNudge = /* @__PURE__ */ __name((event) => {
      const direction = NUDGE_DIRECTIONS.get(event.key);
      if (!direction && event.key !== "Escape" || event.defaultPrevented || event.isComposing || event.ctrlKey || event.metaKey || event.altKey || !nudgeEditable || activeDragsReference.current.size > 0 || !isNudgeTarget(event.target, editorActiveReference.current)) {
        return;
      }
      if (!direction) {
        setSelectedId(null);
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
      setSelectedId(element.id);
      handlePositionChange(element.id, target.posx, target.posy, target.constrained);
    }, "handleNudge");
    document.addEventListener("keydown", handleNudge);
    return () => {
      document.removeEventListener("keydown", handleNudge);
    };
  }, [elements, handlePositionChange, nudgeEditable, page, selectedId, sizes]);
  const handleInvalidPosition = useCallback(() => {
    if (selectedId !== null) {
      setPositionFeedback({ id: selectedId, feedback: "invalid" });
    }
  }, [selectedId]);
  const selectedSize = selectedElement ? sizes[selectedElement.id] ?? { width: 0, height: 0 } : null;
  const selectedPosition = dragPreview !== null && dragPreview.id === selectedId ? dragPreview : selectedElement;
  const inspected = selectedElement && selectedPosition && selectedSize ? { element: selectedElement, position: selectedPosition, size: selectedSize } : null;
  const handleSelect = useCallback((id) => {
    setSelectedId(id);
  }, []);
  const handleDeselect = useCallback(() => {
    setSelectedId(null);
  }, []);
  const handleListSelect = useCallback((id) => {
    if (selectedId === id) {
      setSelectedId(null);
      return;
    }
    setSelectedId(id);
    const wrap = canvasWrapReference.current;
    const node = wrap?.querySelector(`#element-${id}`);
    const element = elements.find((candidate) => candidate.id === id);
    if (!wrap || !node || !element || typeof node.scrollIntoView !== "function" || zoomMode === "page" && isBeyondPage(element, sizes[id] ?? { width: 0, height: 0 }, page)) {
      return;
    }
    const viewport = {
      top: 0,
      left: 0,
      bottom: window.innerHeight,
      right: window.innerWidth
    };
    if (!isRectVisibleWithin(node.getBoundingClientRect(), [viewport, wrap.getBoundingClientRect()])) {
      node.scrollIntoView({ block: "nearest", inline: "nearest" });
    }
  }, [elements, page, selectedId, sizes, zoomMode]);
  const handleListKeyDown = useCallback((event) => {
    if (event.key !== "Escape") {
      return;
    }
    event.preventDefault();
    setSelectedId(null);
  }, []);
  const handleCanvasClick = useCallback((event) => {
    if (event.target !== event.currentTarget) {
      return;
    }
    setSelectedId(null);
  }, []);
  const handleEditSelected = useCallback(() => {
    if (selectedId === null || commitPendingPosition() === null) {
      return;
    }
    setEditingId(selectedId);
  }, [commitPendingPosition, selectedId]);
  const handleCloseEdit = useCallback(() => {
    setEditingId(null);
  }, []);
  const handleAddElement = useCallback((type) => {
    if (savingRef.current || commitPendingPosition() === null) {
      return;
    }
    pickerToggleReference.current?.focus();
    setPickerOpen(false);
    setAddingType(type);
  }, [commitPendingPosition]);
  const handlePickerKeyDown = useCallback((event) => {
    if (event.key !== "Escape" || !pickerOpen) {
      return;
    }
    event.preventDefault();
    event.stopPropagation();
    pickerToggleReference.current?.focus();
    setPickerOpen(false);
  }, [pickerOpen]);
  const handlePickerBlur = useCallback((event) => {
    if (event.relatedTarget !== null && !event.currentTarget.contains(event.relatedTarget)) {
      setPickerOpen(false);
    }
  }, []);
  useEffect(() => {
    if (!pickerOpen) {
      return void 0;
    }
    const dismiss = /* @__PURE__ */ __name((event) => {
      if (!(event.target instanceof Node && pickerReference.current?.contains(event.target))) {
        setPickerOpen(false);
      }
    }, "dismiss");
    const dismissOnEscape = /* @__PURE__ */ __name((event) => {
      if (event.key === "Escape") {
        dismiss(event);
      }
    }, "dismissOnEscape");
    document.addEventListener("pointerdown", dismiss);
    document.addEventListener("keydown", dismissOnEscape);
    return () => {
      document.removeEventListener("pointerdown", dismiss);
      document.removeEventListener("keydown", dismissOnEscape);
    };
  }, [pickerOpen]);
  const handleCloseAdd = useCallback(() => {
    setAddingType(null);
  }, []);
  const handleAdded = useCallback((result) => {
    const added = { ...result, type: addingType ?? void 0 };
    elementsReference.current = [...elementsReference.current.filter((element) => element.id !== added.id), added];
    setElements(elementsReference.current);
    setSavedPositions((current) => ({ ...current, [added.id]: { posx: added.posx, posy: added.posy } }));
    setPositionFeedback(null);
    setSelectedId(added.id);
    setAddingType(null);
  }, [addingType]);
  const handleSaved = useCallback((update, continueEditing) => {
    setElements((current) => current.map((element) => element.id === update.id ? { ...element, ...update } : element));
    setSavedPositions((current) => {
      const saved = current[update.id];
      return saved === void 0 ? current : { ...current, [update.id]: { posx: update.posx ?? saved.posx, posy: update.posy ?? saved.posy } };
    });
    updateHistory((current) => settlePersistedCoordinates(current, update.id, { posx: update.posx, posy: update.posy }));
    if (!continueEditing) {
      setEditingId(null);
    }
  }, [updateHistory]);
  const handleSavePositions = useCallback(async (closeAfterSave) => {
    if (savingRef.current) {
      return;
    }
    const current = commitPendingPosition();
    if (current === null) {
      return;
    }
    const positions = current.map((element) => ({
      id: element.id,
      posx: element.posx,
      posy: element.posy
    }));
    const savedThrough = moveSequenceReference.current;
    savingRef.current = true;
    setSaving(true);
    setSaveResult(null);
    try {
      await savePositions(templateid, positions);
    } catch (error) {
      savingRef.current = false;
      setSaving(false);
      setSaveResult("failed");
      await notifyException(error);
      return;
    }
    setSavedPositions(Object.fromEntries(positions.map(({ id, posx, posy }) => [id, { posx, posy }])));
    updateHistory((existing) => forgetSavedMoves(existing, savedThrough));
    setSaveResult("saved");
    const movedWhileSaving = elementsReference.current.some((element) => {
      const sent = positions.find(({ id }) => id === element.id);
      return sent !== void 0 && (sent.posx !== element.posx || sent.posy !== element.posy);
    });
    if (closeAfterSave && !movedWhileSaving && !typedPendingReference.current && activeDragsReference.current.size === 0) {
      leavingReference.current = true;
      redirect(editurl);
      return;
    }
    savingRef.current = false;
    setSaving(false);
  }, [commitPendingPosition, editurl, templateid, updateHistory]);
  const handleSaveAndClose = useCallback(() => {
    void handleSavePositions(true);
  }, [handleSavePositions]);
  const handleSaveAndContinue = useCallback(() => {
    void handleSavePositions(false);
  }, [handleSavePositions]);
  const handleCancel = useCallback(async () => {
    if (unsaved && !await confirmDiscard(saveLabels.discardTitle, saveLabels.discardQuestion, saveLabels.discard)) {
      return;
    }
    leavingReference.current = true;
    redirect(editurl);
  }, [editurl, saveLabels, unsaved]);
  let saveStatus = "";
  if (saving) {
    saveStatus = saveLabels.saving;
  } else if (unsaved) {
    saveStatus = saveResult === "failed" ? saveLabels.failed : saveLabels.unsaved;
  } else if (saveResult === "saved") {
    saveStatus = saveLabels.saved;
  }
  const hasMarginGuides = page.leftmargin > 0 || page.rightmargin > 0;
  const leftGuide = mmToPx(page.leftmargin || 0);
  const rightGuide = mmToPx(page.width) - mmToPx(page.rightmargin || 0);
  const handleCanvasScroll = /* @__PURE__ */ __name((event) => {
    const wrap = event.currentTarget;
    if (zoomMode === "page" && (wrap.scrollTop !== 0 || wrap.scrollLeft !== 0)) {
      wrap.scrollTop = 0;
      wrap.scrollLeft = 0;
    }
  }, "handleCanvasScroll");
  const isCanvasFocusable = /* @__PURE__ */ __name((element) => zoomMode !== "page" || !isBeyondPage(element, sizes[element.id] ?? { width: 0, height: 0 }, page), "isCanvasFocusable");
  const handleZoomSelect = /* @__PURE__ */ __name((value) => {
    if (value === "page") {
      const wrap = canvasWrapReference.current;
      if (wrap) {
        wrap.scrollTop = 0;
        wrap.scrollLeft = 0;
      }
      setZoomMode("page");
    } else if (value === "width") {
      setZoomMode("width");
    } else {
      const step = ZOOM_STEPS.find((candidate) => String(candidate) === value);
      if (step !== void 0) {
        setZoomMode(step);
      }
    }
  }, "handleZoomSelect");
  return /* @__PURE__ */ jsxDEV("div", { ref: editorReference, className: "rearrange-editor", children: [
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-header", children: [
      /* @__PURE__ */ jsxDEV("div", { className: "buttons rearrange-actions", children: [
        /* @__PURE__ */ jsxDEV(
          "span",
          {
            className: `rearrange-save-status small${saveResult === "failed" && !saving ? " text-danger" : ""}`,
            "aria-live": "polite",
            children: [
              /* @__PURE__ */ jsxDEV("span", { className: "rearrange-save-status-reserve", "aria-hidden": "true", children: saveLabels.failed }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 1195,
                columnNumber: 25
              }, this),
              /* @__PURE__ */ jsxDEV("span", { className: "rearrange-save-status-text", children: saveStatus }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 1196,
                columnNumber: 25
              }, this)
            ]
          },
          void 0,
          true,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1190,
            columnNumber: 21
          },
          this
        ),
        /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: "btn btn-link cancelbtn",
            onClick: () => {
              void handleCancel();
            },
            disabled: saving,
            children: cancelLabel
          },
          void 0,
          false,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1198,
            columnNumber: 21
          },
          this
        ),
        /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: `btn btn-secondary applypositionsbtn${saving ? " disabled" : ""}`,
            onClick: handleSaveAndContinue,
            "aria-disabled": saving,
            children: saveAndContinueLabel
          },
          void 0,
          false,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1209,
            columnNumber: 21
          },
          this
        ),
        /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: `btn btn-primary savepositionsbtn${saving ? " disabled" : ""}`,
            onClick: handleSaveAndClose,
            "aria-disabled": saving,
            children: saveAndCloseLabel
          },
          void 0,
          false,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1217,
            columnNumber: 21
          },
          this
        )
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1189,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV("div", { className: "rearrange-toolbar", role: "toolbar", "aria-label": toolLabels.tools, children: [
        /* @__PURE__ */ jsxDEV("div", { className: "btn-group", role: "group", children: [
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: `${zoomButtonClass} rearrange-undo${canUndo ? "" : " disabled"}`,
              "aria-disabled": !canUndo,
              "aria-keyshortcuts": "Control+Z Meta+Z",
              onClick: () => {
                handleUndo();
              },
              children: historyLabels.undo
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1229,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: `${zoomButtonClass} rearrange-redo${canRedo ? "" : " disabled"}`,
              "aria-disabled": !canRedo,
              "aria-keyshortcuts": "Control+Shift+Z Meta+Shift+Z Control+Y",
              onClick: () => {
                handleRedo();
              },
              children: historyLabels.redo
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1240,
              columnNumber: 25
            },
            this
          )
        ] }, void 0, true, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1228,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("div", { className: "rearrange-zoom-controls", role: "group", "aria-label": zoomLabels.group, children: [
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: `${zoomButtonClass} rearrange-zoom-out${zoomOutTo === null ? " disabled" : ""}`,
              "aria-label": zoomLabels.zoomOut,
              title: zoomLabels.zoomOut,
              "aria-disabled": zoomOutTo === null,
              onClick: () => {
                if (zoomOutTo !== null) {
                  setZoomMode(zoomOutTo);
                }
              },
              children: /* @__PURE__ */ jsxDEV("span", { "aria-hidden": "true", children: "\u2212" }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 1265,
                columnNumber: 29
              }, this)
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1253,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV(
            "select",
            {
              className: "form-select form-select-sm rearrange-zoom-select",
              "aria-label": zoomLabels.level,
              value: typeof zoomMode === "number" ? String(zoomMode) : zoomMode,
              onChange: (event) => {
                handleZoomSelect(event.target.value);
              },
              children: [
                /* @__PURE__ */ jsxDEV("option", { value: "page", children: zoomOptionLabel("page") }, void 0, false, {
                  fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                  lineNumber: 1275,
                  columnNumber: 29
                }, this),
                /* @__PURE__ */ jsxDEV("option", { value: "width", children: zoomOptionLabel("width") }, void 0, false, {
                  fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                  lineNumber: 1276,
                  columnNumber: 29
                }, this),
                ZOOM_STEPS.map((step) => /* @__PURE__ */ jsxDEV("option", { value: String(step), children: zoomOptionLabel(step) }, step, false, {
                  fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                  lineNumber: 1278,
                  columnNumber: 33
                }, this))
              ]
            },
            void 0,
            true,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1267,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV("span", { className: "visually-hidden", "aria-live": "polite", "aria-atomic": "true", children: zoomOptionLabel(zoomMode) }, void 0, false, {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1282,
            columnNumber: 25
          }, this),
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: `${zoomButtonClass} rearrange-zoom-in${zoomInTo === null ? " disabled" : ""}`,
              "aria-label": zoomLabels.zoomIn,
              title: zoomLabels.zoomIn,
              "aria-disabled": zoomInTo === null,
              onClick: () => {
                if (zoomInTo !== null) {
                  setZoomMode(zoomInTo);
                }
              },
              children: /* @__PURE__ */ jsxDEV("span", { "aria-hidden": "true", children: "+" }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 1295,
                columnNumber: 29
              }, this)
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1283,
              columnNumber: 25
            },
            this
          )
        ] }, void 0, true, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1252,
          columnNumber: 21
        }, this),
        hasMarginGuides && /* @__PURE__ */ jsxDEV("div", { className: "form-check form-switch rearrange-guides-toggle", children: [
          /* @__PURE__ */ jsxDEV(
            "input",
            {
              id: guidesId,
              type: "checkbox",
              role: "switch",
              className: "form-check-input",
              checked: showGuides,
              onChange: (event) => {
                setShowGuides(event.target.checked);
              }
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1300,
              columnNumber: 29
            },
            this
          ),
          /* @__PURE__ */ jsxDEV("label", { htmlFor: guidesId, className: "form-check-label small", children: toolLabels.guides }, void 0, false, {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1310,
            columnNumber: 29
          }, this)
        ] }, void 0, true, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1299,
          columnNumber: 25
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1227,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 1188,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("p", { id: selectionStatusId, className: "visually-hidden", "aria-live": "polite", children: selectedElement ? selectionLabels.selected.replace("{$a}", () => elementLabel(selectedElement)) : selectionLabels.none }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 1316,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-workspace", children: [
      /* @__PURE__ */ jsxDEV("section", { className: "rearrange-elements-panel", "aria-labelledby": panelHeadingId, children: [
        /* @__PURE__ */ jsxDEV("div", { className: "rearrange-panel-header", children: [
          /* @__PURE__ */ jsxDEV("h4", { id: panelHeadingId, className: "rearrange-panel-heading", children: elementsLabel }, void 0, false, {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1324,
            columnNumber: 25
          }, this),
          /* @__PURE__ */ jsxDEV(
            "div",
            {
              ref: pickerReference,
              className: "rearrange-add-element",
              onKeyDown: handlePickerKeyDown,
              onBlur: handlePickerBlur,
              children: [
                /* @__PURE__ */ jsxDEV(
                  "button",
                  {
                    ref: pickerToggleReference,
                    type: "button",
                    className: "btn btn-outline-secondary btn-sm rearrange-add-element-btn",
                    "aria-expanded": pickerOpen,
                    "aria-controls": pickerOpen ? pickerId : void 0,
                    onClick: () => {
                      setPickerOpen((open) => !open);
                    },
                    disabled: saving || elementtypes.length === 0,
                    children: [
                      /* @__PURE__ */ jsxDEV("span", { "aria-hidden": "true", children: "+" }, void 0, false, {
                        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                        lineNumber: 1342,
                        columnNumber: 33
                      }, this),
                      " ",
                      newElementLabels.add
                    ]
                  },
                  void 0,
                  true,
                  {
                    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                    lineNumber: 1331,
                    columnNumber: 29
                  },
                  this
                ),
                pickerOpen && /* @__PURE__ */ jsxDEV(
                  "ul",
                  {
                    id: pickerId,
                    className: "dropdown-menu show rearrange-add-menu",
                    "aria-label": newElementLabels.type,
                    children: elementtypes.map(({ type, label }) => /* @__PURE__ */ jsxDEV("li", { children: /* @__PURE__ */ jsxDEV(
                      "button",
                      {
                        type: "button",
                        className: "dropdown-item rearrange-add-menu-item",
                        "data-elementtype": type,
                        onClick: () => {
                          handleAddElement(type);
                        },
                        children: label
                      },
                      void 0,
                      false,
                      {
                        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                        lineNumber: 1352,
                        columnNumber: 45
                      },
                      this
                    ) }, type, false, {
                      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                      lineNumber: 1351,
                      columnNumber: 41
                    }, this))
                  },
                  void 0,
                  false,
                  {
                    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                    lineNumber: 1345,
                    columnNumber: 33
                  },
                  this
                )
              ]
            },
            void 0,
            true,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1325,
              columnNumber: 25
            },
            this
          )
        ] }, void 0, true, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1323,
          columnNumber: 21
        }, this),
        elements.length === 0 ? /* @__PURE__ */ jsxDEV("p", { className: "rearrange-elements-empty", children: noElementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1369,
          columnNumber: 27
        }, this) : /* @__PURE__ */ jsxDEV("ul", { className: "rearrange-elements-list list-unstyled", children: elements.map((element) => /* @__PURE__ */ jsxDEV("li", { children: /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: [
              "rearrange-elements-item",
              element.id === selectedId ? "is-selected" : ""
            ].filter(Boolean).join(" "),
            "data-elementid": element.id,
            "aria-pressed": element.id === selectedId,
            onClick: () => {
              handleListSelect(element.id);
            },
            onKeyDown: handleListKeyDown,
            children: elementLabel(element)
          },
          void 0,
          false,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1374,
            columnNumber: 41
          },
          this
        ) }, element.id, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1373,
          columnNumber: 37
        }, this)) }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1371,
          columnNumber: 29
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1322,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV(
        PositionInspector,
        {
          ref: inspectorReference,
          elementId: inspected?.element.id ?? null,
          position: inspected && { posx: inspected.position.posx, posy: inspected.position.posy },
          refpoint: inspected?.element.refpoint ?? REF_POINT_TOPLEFT,
          name: inspected ? elementLabel(inspected.element) : null,
          statusId: selectionStatusId,
          disabled: saving,
          outOfBounds: inspected !== null && isPositionOutOfBounds(
            inspected.position,
            inspected.element.refpoint,
            inspected.size.width,
            inspected.size.height,
            page
          ),
          feedback: inspected && positionFeedback?.id === inspected.element.id ? positionFeedback.feedback : null,
          onEdit: handleEditSelected,
          onChange: (posx, posy) => {
            handlePositionInput(posx, posy);
          },
          onInvalid: handleInvalidPosition,
          onPendingChange: handleTypedPending
        },
        void 0,
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1399,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV("div", { className: "rearrange-canvas-column", children: [
        /* @__PURE__ */ jsxDEV(
          "div",
          {
            ref: canvasWrapReference,
            className: `rearrange-canvas-wrap${zoomMode === "page" ? " is-fit-page" : ""}`,
            onScroll: handleCanvasScroll,
            children: /* @__PURE__ */ jsxDEV("div", { className: "rearrange-zoom-sizer", style: sizerStyle, children: /* @__PURE__ */ jsxDEV(
              "div",
              {
                id: "pdf",
                className: "rearrange-pdf",
                "data-templateid": templateid,
                "data-contextid": contextid,
                style: pageStyle,
                role: "group",
                "aria-label": pageLabel,
                onClick: handleCanvasClick,
                children: [
                  showGuides && page.leftmargin > 0 && /* @__PURE__ */ jsxDEV(
                    "div",
                    {
                      className: "rearrange-margin-guide rearrange-margin-guide-left",
                      style: { left: leftGuide },
                      "aria-hidden": "true"
                    },
                    void 0,
                    false,
                    {
                      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                      lineNumber: 1442,
                      columnNumber: 37
                    },
                    this
                  ),
                  showGuides && page.rightmargin > 0 && /* @__PURE__ */ jsxDEV(
                    "div",
                    {
                      className: "rearrange-margin-guide rearrange-margin-guide-right",
                      style: { left: rightGuide },
                      "aria-hidden": "true"
                    },
                    void 0,
                    false,
                    {
                      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                      lineNumber: 1449,
                      columnNumber: 37
                    },
                    this
                  ),
                  elements.map((element) => /* @__PURE__ */ jsxDEV(Fragment, { children: [
                    /* @__PURE__ */ jsxDEV(
                      CertificateElement,
                      {
                        element,
                        page,
                        onPositionChange: handlePositionChange,
                        selected: element.id === selectedId,
                        selectionLayer,
                        onSelect: handleSelect,
                        onDeselect: handleDeselect,
                        onDragPreview: handleDragPreview,
                        onSizeChange: handleSizeChange,
                        scale: zoom,
                        focusable: isCanvasFocusable(element)
                      },
                      void 0,
                      false,
                      {
                        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                        lineNumber: 1457,
                        columnNumber: 41
                      },
                      this
                    ),
                    element.type === "border" && /* @__PURE__ */ jsxDEV(
                      "div",
                      {
                        className: "rearrange-page-border",
                        style: pageBorderStyle(element, zoom),
                        "aria-hidden": "true"
                      },
                      void 0,
                      false,
                      {
                        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                        lineNumber: 1475,
                        columnNumber: 45
                      },
                      this
                    )
                  ] }, element.id, true, {
                    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                    lineNumber: 1456,
                    columnNumber: 37
                  }, this)),
                  /* @__PURE__ */ jsxDEV("div", { ref: setSelectionLayer, className: "rearrange-selection-layer", "aria-hidden": "true" }, void 0, false, {
                    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                    lineNumber: 1483,
                    columnNumber: 33
                  }, this)
                ]
              },
              void 0,
              true,
              {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 1431,
                columnNumber: 29
              },
              this
            ) }, void 0, false, {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1430,
              columnNumber: 25
            }, this)
          },
          void 0,
          false,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1425,
            columnNumber: 21
          },
          this
        ),
        /* @__PURE__ */ jsxDEV("p", { className: "rearrange-page-size small text-body-secondary", children: toolLabels.size }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1487,
          columnNumber: 21
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1424,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 1321,
      columnNumber: 13
    }, this),
    editingElement && /* @__PURE__ */ jsxDEV(
      EditElementModal,
      {
        templateid,
        contextid,
        element: editingElement,
        currentPosx: editingElement.posx,
        currentPosy: editingElement.posy,
        onClose: handleCloseEdit,
        onSaved: handleSaved
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1491,
        columnNumber: 17
      },
      this
    ),
    addingType !== null && /* @__PURE__ */ jsxDEV(
      EditElementModal,
      {
        templateid,
        contextid,
        newElement: { pageid, type: addingType },
        onClose: handleCloseAdd,
        onAdded: handleAdded
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1502,
        columnNumber: 17
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
    lineNumber: 1187,
    columnNumber: 9
  }, this);
}
__name(Rearrange, "Rearrange");
export {
  Rearrange as default
};
//# sourceMappingURL=Rearrange.dev.js.map

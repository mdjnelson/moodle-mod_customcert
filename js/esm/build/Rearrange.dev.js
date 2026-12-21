var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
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
import { REF_POINT_TOPLEFT } from "./constants";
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
  mmToPx,
  stepZoom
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
function isEditorShortcutTarget(target) {
  if (!(target instanceof Element)) {
    return true;
  }
  if (target === document.body || target === document.documentElement) {
    return true;
  }
  return target.closest(".rearrange-actions, .rearrange-workspace") !== null && target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="dialog"], [aria-modal="true"]') === null;
}
__name(isEditorShortcutTarget, "isEditorShortcutTarget");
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
  const [newType, setNewType] = useState(elementtypes[0]?.type ?? "");
  const [selectedId, setSelectedId] = useState(null);
  const [saving, setSaving] = useState(false);
  const savingRef = useRef(false);
  const [saveAndCloseLabel, setSaveAndCloseLabel] = useState("Save and close");
  const [saveAndContinueLabel, setSaveAndContinueLabel] = useState("Save and continue");
  const [cancelLabel, setCancelLabel] = useState("Cancel");
  const [pageLabel, setPageLabel] = useState("Certificate page");
  const [editLabel, setEditLabel] = useState("Edit element");
  const [elementsLabel, setElementsLabel] = useState("Elements");
  const [noElementsLabel, setNoElementsLabel] = useState("There are no elements on this page.");
  const [newElementLabels, setNewElementLabels] = useState({ add: "Add element", type: "Element type" });
  const [noSelectionLabel, setNoSelectionLabel] = useState("No element selected.");
  const [selectedTemplate, setSelectedTemplate] = useState("Selected element: {$a}");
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
  const [zoomLabels, setZoomLabels] = useState({
    group: "Zoom",
    zoomIn: "Zoom in",
    zoomOut: "Zoom out",
    fit: "Fit to width",
    percent: "{$a}%"
  });
  const [zoomMode, setZoomMode] = useState("fit");
  const [fitScale, setFitScale] = useState(1);
  const zoom = zoomMode === "fit" ? fitScale : zoomMode;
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
  const inspectorReference = useRef(null);
  const panelHeadingId = useId();
  const elementTypeId = useId();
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
      { key: "editelement", component: "mod_customcert" },
      { key: "elements", component: "mod_customcert" },
      { key: "noelementsonpage", component: "mod_customcert" },
      { key: "noelementselected", component: "mod_customcert" },
      { key: "selectedelement", component: "mod_customcert", param: "{$a}" },
      { key: "zoom", component: "mod_customcert" },
      { key: "zoomin", component: "mod_customcert" },
      { key: "zoomout", component: "mod_customcert" },
      { key: "zoomfitwidth", component: "mod_customcert" },
      { key: "zoompercent", component: "mod_customcert", param: "{$a}" },
      { key: "addelement", component: "mod_customcert" },
      { key: "elementtype", component: "mod_customcert" }
    ]).then(([edit, list, empty, none, selection, group, zoomIn, zoomOut, fit, percent, add, type]) => {
      if (!cancelled) {
        setEditLabel(edit);
        setElementsLabel(list);
        setNoElementsLabel(empty);
        setNoSelectionLabel(none);
        setSelectedTemplate(selection);
        setNewElementLabels({ add, type });
        setZoomLabels({
          group,
          zoomIn,
          zoomOut,
          fit,
          percent
        });
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, []);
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
      setFitScale(fitZoom(wrap.clientWidth - horizontalPadding(wrap), page));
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
  const zoomPercent = /* @__PURE__ */ __name((scale) => zoomLabels.percent.replace("{$a}", () => String(Math.round(scale * 100))), "zoomPercent");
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
    if (!wrap || !node || typeof node.scrollIntoView !== "function") {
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
  }, [selectedId]);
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
  const handleAddElement = useCallback(() => {
    if (newType === "" || savingRef.current || commitPendingPosition() === null) {
      return;
    }
    setAddingType(newType);
  }, [commitPendingPosition, newType]);
  const handleCloseAdd = useCallback(() => {
    setAddingType(null);
  }, []);
  const handleAdded = useCallback((added) => {
    elementsReference.current = [...elementsReference.current.filter((element) => element.id !== added.id), added];
    setElements(elementsReference.current);
    setSavedPositions((current) => ({ ...current, [added.id]: { posx: added.posx, posy: added.posy } }));
    setPositionFeedback(null);
    setSelectedId(added.id);
    setAddingType(null);
  }, []);
  const handleSaved = useCallback((update) => {
    setElements((current) => current.map((element) => element.id === update.id ? { ...element, ...update } : element));
    setSavedPositions((current) => {
      const saved = current[update.id];
      return saved === void 0 ? current : { ...current, [update.id]: { posx: update.posx ?? saved.posx, posy: update.posy ?? saved.posy } };
    });
    updateHistory((current) => settlePersistedCoordinates(current, update.id, { posx: update.posx, posy: update.posy }));
    setEditingId(null);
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
  const leftGuide = mmToPx(page.leftmargin || 0);
  const rightGuide = mmToPx(page.width) - mmToPx(page.rightmargin || 0);
  return /* @__PURE__ */ jsxDEV(Fragment, { children: [
    /* @__PURE__ */ jsxDEV("div", { className: "buttons rearrange-actions", children: [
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
          lineNumber: 853,
          columnNumber: 17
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
          lineNumber: 861,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: "btn btn-outline-secondary editelementbtn",
          onClick: handleEditSelected,
          disabled: saving || selectedElement === null,
          "aria-describedby": selectionStatusId,
          children: editLabel
        },
        void 0,
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 869,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: `btn btn-outline-secondary rearrange-undo${canUndo ? "" : " disabled"}`,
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
          lineNumber: 879,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: `btn btn-outline-secondary rearrange-redo${canRedo ? "" : " disabled"}`,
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
          lineNumber: 890,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV(
        "span",
        {
          className: `rearrange-save-status small${saveResult === "failed" && !saving ? " text-danger" : ""}`,
          "aria-live": "polite",
          children: [
            /* @__PURE__ */ jsxDEV("span", { className: "rearrange-save-status-reserve", "aria-hidden": "true", children: saveLabels.failed }, void 0, false, {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 906,
              columnNumber: 21
            }, this),
            /* @__PURE__ */ jsxDEV("span", { className: "rearrange-save-status-text", children: saveStatus }, void 0, false, {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 907,
              columnNumber: 21
            }, this)
          ]
        },
        void 0,
        true,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 901,
          columnNumber: 17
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
          lineNumber: 909,
          columnNumber: 17
        },
        this
      )
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 851,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-workspace", children: [
      /* @__PURE__ */ jsxDEV("section", { className: "rearrange-elements-panel", "aria-labelledby": panelHeadingId, children: [
        /* @__PURE__ */ jsxDEV("h4", { id: panelHeadingId, className: "h6 rearrange-elements-heading", children: elementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 922,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("p", { id: selectionStatusId, className: "rearrange-selection-status small", "aria-live": "polite", children: selectedElement ? selectedTemplate.replace("{$a}", () => elementLabel(selectedElement)) : noSelectionLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 923,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("div", { className: "rearrange-add-element mb-3", children: [
          /* @__PURE__ */ jsxDEV("label", { htmlFor: elementTypeId, className: "form-label small mb-1", children: newElementLabels.type }, void 0, false, {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 929,
            columnNumber: 25
          }, this),
          /* @__PURE__ */ jsxDEV(
            "select",
            {
              id: elementTypeId,
              className: "form-select form-select-sm mb-2",
              value: newType,
              onChange: (event) => {
                setNewType(event.target.value);
              },
              children: elementtypes.map(({ type, label }) => /* @__PURE__ */ jsxDEV("option", { value: type, children: label }, type, false, {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 939,
                columnNumber: 33
              }, this))
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 930,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: "btn btn-outline-secondary btn-sm rearrange-add-element-btn",
              onClick: handleAddElement,
              disabled: saving || newType === "",
              children: newElementLabels.add
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 942,
              columnNumber: 25
            },
            this
          )
        ] }, void 0, true, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 928,
          columnNumber: 21
        }, this),
        elements.length === 0 ? /* @__PURE__ */ jsxDEV("p", { className: "rearrange-elements-empty", children: noElementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 952,
          columnNumber: 27
        }, this) : /* @__PURE__ */ jsxDEV("ul", { className: "rearrange-elements-list list-unstyled", children: elements.map((element) => /* @__PURE__ */ jsxDEV("li", { children: /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: [
              "btn",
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
            lineNumber: 957,
            columnNumber: 41
          },
          this
        ) }, element.id, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 956,
          columnNumber: 37
        }, this)) }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 954,
          columnNumber: 29
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 921,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV(
        PositionInspector,
        {
          ref: inspectorReference,
          position: inspected && { posx: inspected.position.posx, posy: inspected.position.posy },
          refpoint: inspected?.element.refpoint ?? REF_POINT_TOPLEFT,
          outOfBounds: inspected !== null && isPositionOutOfBounds(
            inspected.position,
            inspected.element.refpoint,
            inspected.size.width,
            inspected.size.height,
            page
          ),
          feedback: inspected && positionFeedback?.id === inspected.element.id ? positionFeedback.feedback : null,
          onChange: (posx, posy) => {
            handlePositionInput(posx, posy);
          },
          onInvalid: handleInvalidPosition,
          onPendingChange: handleTypedPending
        },
        inspected?.element.id ?? "none",
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 984,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV("div", { className: "rearrange-canvas-column", children: [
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
                lineNumber: 1020,
                columnNumber: 29
              }, this)
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1008,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV("span", { className: "rearrange-zoom-level", "aria-live": "polite", "aria-atomic": "true", children: zoomPercent(zoom) }, void 0, false, {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1022,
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
                lineNumber: 1035,
                columnNumber: 29
              }, this)
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1023,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: `${zoomButtonClass} rearrange-zoom-reset`,
              onClick: () => {
                setZoomMode(1);
              },
              children: zoomPercent(1)
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1037,
              columnNumber: 25
            },
            this
          ),
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              className: `${zoomButtonClass} rearrange-zoom-fit`,
              "aria-pressed": zoomMode === "fit",
              onClick: () => {
                setZoomMode("fit");
              },
              children: zoomLabels.fit
            },
            void 0,
            false,
            {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 1046,
              columnNumber: 25
            },
            this
          )
        ] }, void 0, true, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1007,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("div", { ref: canvasWrapReference, className: "rearrange-canvas-wrap", children: /* @__PURE__ */ jsxDEV("div", { className: "rearrange-zoom-sizer", style: sizerStyle, children: /* @__PURE__ */ jsxDEV(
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
              page.leftmargin > 0 && /* @__PURE__ */ jsxDEV(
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
                  lineNumber: 1070,
                  columnNumber: 37
                },
                this
              ),
              page.rightmargin > 0 && /* @__PURE__ */ jsxDEV(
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
                  lineNumber: 1077,
                  columnNumber: 37
                },
                this
              ),
              elements.map((element) => /* @__PURE__ */ jsxDEV(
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
                  scale: zoom
                },
                element.id,
                false,
                {
                  fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                  lineNumber: 1084,
                  columnNumber: 37
                },
                this
              )),
              /* @__PURE__ */ jsxDEV("div", { ref: setSelectionLayer, className: "rearrange-selection-layer", "aria-hidden": "true" }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 1098,
                columnNumber: 33
              }, this)
            ]
          },
          void 0,
          true,
          {
            fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
            lineNumber: 1059,
            columnNumber: 29
          },
          this
        ) }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1058,
          columnNumber: 25
        }, this) }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 1057,
          columnNumber: 21
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 1005,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 920,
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
        lineNumber: 1105,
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
        lineNumber: 1116,
        columnNumber: 17
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
    lineNumber: 850,
    columnNumber: 9
  }, this);
}
__name(Rearrange, "Rearrange");
export {
  Rearrange as default
};
//# sourceMappingURL=Rearrange.dev.js.map

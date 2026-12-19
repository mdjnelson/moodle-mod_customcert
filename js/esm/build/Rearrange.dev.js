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
import EditElementModal from "./EditElementModal";
import PositionInspector from "./PositionInspector";
import {
  constrainPosition,
  isPositionOutOfBounds,
  isRectVisibleWithin,
  mmToPx
} from "./position";
import { notifyException, savePositions } from "./repository";
function Rearrange(props) {
  const {
    templateid,
    contextid,
    page,
    elements: initialElements,
    editurl,
    rearrangeurl
  } = props;
  const [elements, setElements] = useState(initialElements);
  const [editingId, setEditingId] = useState(null);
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
  const [noSelectionLabel, setNoSelectionLabel] = useState("No element selected.");
  const [selectedTemplate, setSelectedTemplate] = useState("Selected element: {$a}");
  const [fallbackNames, setFallbackNames] = useState({});
  const [selectionLayer, setSelectionLayer] = useState(null);
  const [sizes, setSizes] = useState({});
  const [dragPreview, setDragPreview] = useState(null);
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
      { key: "selectedelement", component: "mod_customcert", param: "{$a}" }
    ]).then(([edit, list, empty, none, selection]) => {
      if (!cancelled) {
        setEditLabel(edit);
        setElementsLabel(list);
        setNoElementsLabel(empty);
        setNoSelectionLabel(none);
        setSelectedTemplate(selection);
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, []);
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
    position: "relative"
  }), [page.height, page.width]);
  const editingElement = editingId === null ? null : elements.find((element) => element.id === editingId) ?? null;
  const handlePositionChange = useCallback((id, posx, posy, constrained) => {
    setElements((current) => current.map((element) => element.id === id ? { ...element, posx, posy } : element));
    setPositionFeedback(constrained ? { id, feedback: "constrained" } : null);
  }, []);
  const handleDragPreview = useCallback((id, position) => {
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
  const handleInvalidPosition = useCallback(() => {
    if (selectedId !== null) {
      setPositionFeedback({ id: selectedId, feedback: "invalid" });
    }
  }, [selectedId]);
  const selectedSize = selectedElement ? sizes[selectedElement.id] ?? { width: 0, height: 0 } : null;
  const selectedPosition = dragPreview !== null && dragPreview.id === selectedId ? dragPreview : selectedElement;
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
  const handleSaved = useCallback((update) => {
    setElements((current) => current.map((element) => element.id === update.id ? { ...element, ...update } : element));
    setEditingId(null);
  }, []);
  const handleSavePositions = useCallback(async (redirectUrl) => {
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
    savingRef.current = true;
    setSaving(true);
    try {
      await savePositions(templateid, positions);
      redirect(redirectUrl);
    } catch (error) {
      savingRef.current = false;
      setSaving(false);
      await notifyException(error);
    }
  }, [commitPendingPosition, templateid]);
  const handleSaveAndClose = useCallback(() => {
    void handleSavePositions(editurl);
  }, [editurl, handleSavePositions]);
  const handleSaveAndContinue = useCallback(() => {
    void handleSavePositions(rearrangeurl);
  }, [handleSavePositions, rearrangeurl]);
  const handleCancel = useCallback(() => {
    redirect(editurl);
  }, [editurl]);
  const leftGuide = mmToPx(page.leftmargin || 0);
  const rightGuide = mmToPx(page.width) - mmToPx(page.rightmargin || 0);
  return /* @__PURE__ */ jsxDEV(Fragment, { children: [
    /* @__PURE__ */ jsxDEV("div", { className: "buttons rearrange-actions", children: [
      /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: "btn btn-primary savepositionsbtn",
          onClick: handleSaveAndClose,
          disabled: saving,
          children: saveAndCloseLabel
        },
        void 0,
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 418,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: "btn btn-secondary applypositionsbtn",
          onClick: handleSaveAndContinue,
          disabled: saving,
          children: saveAndContinueLabel
        },
        void 0,
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 426,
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
          lineNumber: 434,
          columnNumber: 17
        },
        this
      ),
      /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: "btn btn-link cancelbtn",
          onClick: handleCancel,
          disabled: saving,
          children: cancelLabel
        },
        void 0,
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 443,
          columnNumber: 17
        },
        this
      )
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 417,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-workspace", children: [
      /* @__PURE__ */ jsxDEV("section", { className: "rearrange-elements-panel", "aria-labelledby": panelHeadingId, children: [
        /* @__PURE__ */ jsxDEV("h4", { id: panelHeadingId, className: "h6 rearrange-elements-heading", children: elementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 454,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("p", { id: selectionStatusId, className: "rearrange-selection-status small", "aria-live": "polite", children: selectedElement ? selectedTemplate.replace("{$a}", () => elementLabel(selectedElement)) : noSelectionLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 455,
          columnNumber: 21
        }, this),
        elements.length === 0 ? /* @__PURE__ */ jsxDEV("p", { className: "rearrange-elements-empty", children: noElementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 461,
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
            lineNumber: 466,
            columnNumber: 41
          },
          this
        ) }, element.id, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 465,
          columnNumber: 37
        }, this)) }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 463,
          columnNumber: 29
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 453,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV("div", { ref: canvasWrapReference, className: "rearrange-canvas-wrap", children: /* @__PURE__ */ jsxDEV(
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
                lineNumber: 499,
                columnNumber: 29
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
                lineNumber: 506,
                columnNumber: 29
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
                onSizeChange: handleSizeChange
              },
              element.id,
              false,
              {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 513,
                columnNumber: 29
              },
              this
            )),
            /* @__PURE__ */ jsxDEV("div", { ref: setSelectionLayer, className: "rearrange-selection-layer", "aria-hidden": "true" }, void 0, false, {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 526,
              columnNumber: 25
            }, this)
          ]
        },
        void 0,
        true,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 488,
          columnNumber: 21
        },
        this
      ) }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 487,
        columnNumber: 17
      }, this),
      selectedElement && selectedPosition && selectedSize && /* @__PURE__ */ jsxDEV(
        PositionInspector,
        {
          ref: inspectorReference,
          position: { posx: selectedPosition.posx, posy: selectedPosition.posy },
          refpoint: selectedElement.refpoint,
          outOfBounds: isPositionOutOfBounds(
            selectedPosition,
            selectedElement.refpoint,
            selectedSize.width,
            selectedSize.height,
            page
          ),
          feedback: positionFeedback?.id === selectedElement.id ? positionFeedback.feedback : null,
          disabled: saving,
          onChange: (posx, posy) => {
            handlePositionInput(posx, posy);
          },
          onInvalid: handleInvalidPosition
        },
        selectedElement.id,
        false,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 531,
          columnNumber: 21
        },
        this
      )
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 452,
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
        lineNumber: 553,
        columnNumber: 17
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
    lineNumber: 416,
    columnNumber: 9
  }, this);
}
__name(Rearrange, "Rearrange");
export {
  Rearrange as default
};
//# sourceMappingURL=Rearrange.dev.js.map

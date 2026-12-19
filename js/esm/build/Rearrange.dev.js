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
import { isRectVisibleWithin, mmToPx } from "./position";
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
  const canvasWrapReference = useRef(null);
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
  const handlePositionChange = useCallback((id, posx, posy) => {
    setElements((current) => current.map((element) => element.id === id ? { ...element, posx, posy } : element));
  }, []);
  const selectedElement = selectedId === null ? null : elements.find((element) => element.id === selectedId) ?? null;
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
    if (selectedId === null) {
      return;
    }
    setEditingId(selectedId);
  }, [selectedId]);
  const handleCloseEdit = useCallback(() => {
    setEditingId(null);
  }, []);
  const handleSaved = useCallback((update) => {
    setElements((current) => current.map((element) => element.id === update.id ? { ...element, ...update } : element));
    setEditingId(null);
  }, []);
  const collectPositions = useCallback(() => {
    return elements.map((element) => ({
      id: element.id,
      posx: element.posx,
      posy: element.posy
    }));
  }, [elements]);
  const handleSavePositions = useCallback(async (redirectUrl) => {
    if (savingRef.current) {
      return;
    }
    savingRef.current = true;
    setSaving(true);
    try {
      await savePositions(templateid, collectPositions());
      redirect(redirectUrl);
    } catch (error) {
      savingRef.current = false;
      setSaving(false);
      await notifyException(error);
    }
  }, [collectPositions, templateid]);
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
          lineNumber: 315,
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
          lineNumber: 323,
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
          lineNumber: 331,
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
          lineNumber: 340,
          columnNumber: 17
        },
        this
      )
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 314,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-workspace", children: [
      /* @__PURE__ */ jsxDEV("section", { className: "rearrange-elements-panel", "aria-labelledby": panelHeadingId, children: [
        /* @__PURE__ */ jsxDEV("h4", { id: panelHeadingId, className: "h6 rearrange-elements-heading", children: elementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 351,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("p", { id: selectionStatusId, className: "rearrange-selection-status small", "aria-live": "polite", children: selectedElement ? selectedTemplate.replace("{$a}", () => elementLabel(selectedElement)) : noSelectionLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 352,
          columnNumber: 21
        }, this),
        elements.length === 0 ? /* @__PURE__ */ jsxDEV("p", { className: "rearrange-elements-empty", children: noElementsLabel }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 358,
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
            lineNumber: 363,
            columnNumber: 41
          },
          this
        ) }, element.id, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 362,
          columnNumber: 37
        }, this)) }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 360,
          columnNumber: 29
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 350,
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
                lineNumber: 396,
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
                lineNumber: 403,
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
                onDeselect: handleDeselect
              },
              element.id,
              false,
              {
                fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
                lineNumber: 410,
                columnNumber: 29
              },
              this
            )),
            /* @__PURE__ */ jsxDEV("div", { ref: setSelectionLayer, className: "rearrange-selection-layer", "aria-hidden": "true" }, void 0, false, {
              fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
              lineNumber: 421,
              columnNumber: 25
            }, this)
          ]
        },
        void 0,
        true,
        {
          fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
          lineNumber: 385,
          columnNumber: 21
        },
        this
      ) }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
        lineNumber: 384,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
      lineNumber: 349,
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
        lineNumber: 426,
        columnNumber: 17
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/Rearrange.tsx",
    lineNumber: 313,
    columnNumber: 9
  }, this);
}
__name(Rearrange, "Rearrange");
export {
  Rearrange as default
};
//# sourceMappingURL=Rearrange.dev.js.map

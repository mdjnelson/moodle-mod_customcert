var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * Position inspector for the selected certificate element: its name, X/Y coordinates, reference point and
 * the Edit element action.
 *
 * It stays on screen with disabled fields while nothing is selected, so the layout does not change on selection.
 *
 * @module     mod_customcert/PositionInspector
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {
  useEffect,
  useId,
  useImperativeHandle,
  useRef,
  useState
} from "react";
import {
  KEYBOARD_NUDGE_MM,
  KEYBOARD_NUDGE_MM_LARGE,
  REF_POINT_TOPCENTER,
  REF_POINT_TOPRIGHT
} from "./constants";
import { getStrings } from "@moodle/lms/core/stringUtils";
function RefpointIcon({ refpoint, hidden }) {
  let pointX = 3;
  let boxX = 3;
  if (refpoint === REF_POINT_TOPCENTER) {
    pointX = 12;
    boxX = 7.5;
  } else if (refpoint === REF_POINT_TOPRIGHT) {
    pointX = 21;
    boxX = 12;
  }
  return /* @__PURE__ */ jsxDEV(
    "svg",
    {
      className: `rearrange-refpoint-icon${hidden ? " is-hidden" : ""}`,
      viewBox: "0 0 24 16",
      "aria-hidden": "true",
      focusable: "false",
      children: [
        /* @__PURE__ */ jsxDEV("rect", { className: "rearrange-refpoint-page", x: "0.5", y: "0.5", width: "23", height: "15" }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
          lineNumber: 118,
          columnNumber: 13
        }, this),
        /* @__PURE__ */ jsxDEV("rect", { className: "rearrange-refpoint-box", x: boxX, y: "3", width: "9", height: "6" }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
          lineNumber: 119,
          columnNumber: 13
        }, this),
        /* @__PURE__ */ jsxDEV("circle", { className: "rearrange-refpoint-dot", cx: pointX, cy: "3", r: "2" }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
          lineNumber: 120,
          columnNumber: 13
        }, this)
      ]
    },
    void 0,
    true,
    {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 112,
      columnNumber: 9
    },
    this
  );
}
__name(RefpointIcon, "RefpointIcon");
const WHOLE_NUMBER = /^-?\d+$/u;
function PositionInspector({
  ref,
  position,
  refpoint,
  outOfBounds,
  feedback,
  name,
  statusId,
  elementId,
  disabled = false,
  onEdit,
  onChange,
  onInvalid,
  onPendingChange
}) {
  const [drafts, setDrafts] = useState({ x: null, y: null });
  const inputReferences = useRef({ x: null, y: null });
  const [shownPosition, setShownPosition] = useState(position);
  const [shownElementId, setShownElementId] = useState(elementId);
  const noSelection = position === null;
  const [committing, setCommitting] = useState(false);
  if (shownElementId !== elementId) {
    setShownElementId(elementId);
    setDrafts({ x: null, y: null });
  }
  if (shownPosition?.posx !== position?.posx || shownPosition?.posy !== position?.posy) {
    setShownPosition(position);
    if (!committing) {
      setDrafts({ x: null, y: null });
    }
  }
  useEffect(() => {
    if (committing) {
      setCommitting(false);
    }
  }, [committing]);
  const [labels, setLabels] = useState({
    heading: "Position",
    x: "X (mm)",
    y: "Y (mm)",
    measured: "X and Y are measured in mm from the top-left corner of the page to the reference point.",
    topleft: "Measured in mm from the top-left corner of the page to the top-left corner of the element.",
    topcenter: "Measured in mm from the top-left corner of the page to the centre of the top edge of the element.",
    topright: "Measured in mm from the top-left corner of the page to the top-right corner of the element.",
    constrained: "The position was limited to keep the element within the page margins.",
    invalid: "Enter a whole number of millimetres.",
    outofbounds: "This element extends beyond the page margins.",
    noselection: "Select an element to set its position."
  });
  const [panelLabels, setPanelLabels] = useState({
    refpoint: "Reference point",
    pointtopleft: "Top left",
    pointtopcenter: "Top centre",
    pointtopright: "Top right",
    edit: "Edit element",
    nudge: `Arrow keys: move ${KEYBOARD_NUDGE_MM} mm`,
    nudgelarge: `Shift + arrow keys: move ${KEYBOARD_NUDGE_MM_LARGE} mm`
  });
  const headingId = useId();
  const xId = useId();
  const yId = useId();
  const measuredId = useId();
  const refpointHelpId = useId();
  const feedbackId = useId();
  useEffect(() => {
    let cancelled = false;
    getStrings([
      { key: "position", component: "mod_customcert" },
      { key: "positionxmm", component: "mod_customcert" },
      { key: "positionymm", component: "mod_customcert" },
      { key: "positionmeasured", component: "mod_customcert" },
      { key: "positionreftopleft", component: "mod_customcert" },
      { key: "positionreftopcenter", component: "mod_customcert" },
      { key: "positionreftopright", component: "mod_customcert" },
      { key: "positionconstrained", component: "mod_customcert" },
      { key: "positioninvalid", component: "mod_customcert" },
      { key: "positionoutofbounds", component: "mod_customcert" },
      { key: "positionnoselection", component: "mod_customcert" }
    ]).then(([heading, x, y, measured, topleft, topcenter, topright, constrained, invalid, outofbounds, noselection]) => {
      if (!cancelled) {
        setLabels({
          heading,
          x,
          y,
          measured,
          topleft,
          topcenter,
          topright,
          constrained,
          invalid,
          outofbounds,
          noselection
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
      { key: "positionrefpoint", component: "mod_customcert" },
      { key: "positionpointtopleft", component: "mod_customcert" },
      { key: "positionpointtopcenter", component: "mod_customcert" },
      { key: "positionpointtopright", component: "mod_customcert" },
      { key: "editelement", component: "mod_customcert" },
      { key: "positionhintnudge", component: "mod_customcert", param: KEYBOARD_NUDGE_MM },
      { key: "positionhintnudgelarge", component: "mod_customcert", param: KEYBOARD_NUDGE_MM_LARGE }
    ]).then(([refpointLabel, pointtopleft, pointtopcenter, pointtopright, edit, nudge, nudgelarge]) => {
      if (!cancelled) {
        setPanelLabels({
          refpoint: refpointLabel,
          pointtopleft,
          pointtopcenter,
          pointtopright,
          edit,
          nudge,
          nudgelarge
        });
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, []);
  const pending = ["x", "y"].some((axis) => {
    const draft = drafts[axis];
    return draft !== null && draft.trim() !== String(axis === "x" ? position?.posx : position?.posy);
  });
  useEffect(() => {
    onPendingChange?.(pending);
    return () => {
      onPendingChange?.(false);
    };
  }, [onPendingChange, pending]);
  const isInvalid = /* @__PURE__ */ __name((axis) => drafts[axis] !== null && !WHOLE_NUMBER.test((drafts[axis] ?? "").trim()), "isInvalid");
  useImperativeHandle(ref, () => ({
    commitPending() {
      if (drafts.x === null && drafts.y === null) {
        return null;
      }
      const invalidAxis = ["x", "y"].find((axis) => isInvalid(axis));
      if (invalidAxis !== void 0) {
        onInvalid();
        inputReferences.current[invalidAxis]?.focus();
        return "invalid";
      }
      setDrafts({ x: null, y: null });
      return {
        posx: drafts.x === null ? position?.posx ?? 0 : Number(drafts.x.trim()),
        posy: drafts.y === null ? position?.posy ?? 0 : Number(drafts.y.trim())
      };
    }
  }));
  const commit = /* @__PURE__ */ __name((axis) => {
    const draft = drafts[axis];
    if (draft === null) {
      return;
    }
    if (isInvalid(axis)) {
      onInvalid();
      return;
    }
    setDrafts((current) => ({ ...current, [axis]: null }));
    setCommitting(true);
    const value = Number(draft.trim());
    onChange(axis === "x" ? value : position?.posx ?? 0, axis === "y" ? value : position?.posy ?? 0);
    if (isInvalid(axis === "x" ? "y" : "x")) {
      onInvalid();
    }
  }, "commit");
  const handleKeyDown = /* @__PURE__ */ __name((axis, event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      commit(axis);
    } else if (event.key === "Escape" && drafts[axis] !== null) {
      event.preventDefault();
      setDrafts((current) => ({ ...current, [axis]: null }));
      const other = axis === "x" ? "y" : "x";
      if (feedback === "invalid" && !isInvalid(other)) {
        onChange(position?.posx ?? 0, position?.posy ?? 0);
      }
    }
  }, "handleKeyDown");
  let refpointName = panelLabels.pointtopleft;
  let refpointHelp = labels.topleft;
  if (refpoint === REF_POINT_TOPCENTER) {
    refpointName = panelLabels.pointtopcenter;
    refpointHelp = labels.topcenter;
  } else if (refpoint === REF_POINT_TOPRIGHT) {
    refpointName = panelLabels.pointtopright;
    refpointHelp = labels.topright;
  }
  let message = "";
  if (feedback === "invalid") {
    message = labels.invalid;
  } else if (feedback === "constrained") {
    message = labels.constrained;
  } else if (outOfBounds) {
    message = labels.outofbounds;
  }
  const field = /* @__PURE__ */ __name((axis, id, label, value) => /* @__PURE__ */ jsxDEV("div", { className: "rearrange-position-field", children: [
    /* @__PURE__ */ jsxDEV("label", { htmlFor: id, className: "form-label small mb-1", children: label }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 381,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV(
      "input",
      {
        ref: (node) => {
          inputReferences.current[axis] = node;
        },
        id,
        type: "number",
        inputMode: "numeric",
        step: 1,
        className: `form-control form-control-sm${feedback === "invalid" && isInvalid(axis) ? " is-invalid" : ""}`,
        "data-axis": axis,
        value: drafts[axis] ?? (value === void 0 ? "" : String(value)),
        disabled: noSelection,
        "aria-invalid": feedback === "invalid" && isInvalid(axis) ? true : void 0,
        "aria-describedby": `${measuredId} ${refpointHelpId} ${feedbackId}`,
        onChange: (event) => {
          const { value: draft } = event.target;
          setDrafts((current) => ({ ...current, [axis]: draft }));
        },
        onBlur: () => {
          commit(axis);
        },
        onKeyDown: (event) => {
          handleKeyDown(axis, event);
        }
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 382,
        columnNumber: 13
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
    lineNumber: 380,
    columnNumber: 9
  }, this), "field");
  return /* @__PURE__ */ jsxDEV("section", { className: "rearrange-position-inspector", "aria-labelledby": headingId, children: [
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-panel-header", children: /* @__PURE__ */ jsxDEV("h4", { id: headingId, className: "rearrange-panel-heading", children: labels.heading }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 413,
      columnNumber: 17
    }, this) }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 412,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("p", { className: `rearrange-position-name${noSelection ? " text-body-secondary" : ""}`, title: name ?? void 0, children: name ?? labels.noselection }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 415,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-position-fields", children: [
      field("x", xId, labels.x, position?.posx),
      field("y", yId, labels.y, position?.posy)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 418,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("p", { id: measuredId, className: "rearrange-position-measured small text-body-secondary", children: labels.measured }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 422,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("p", { className: "rearrange-position-refpoint small", children: [
      /* @__PURE__ */ jsxDEV(RefpointIcon, { refpoint, hidden: noSelection }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 424,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV("span", { className: "rearrange-position-refpoint-text", children: [
        /* @__PURE__ */ jsxDEV("span", { className: "text-body-secondary", children: panelLabels.refpoint }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
          lineNumber: 426,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("span", { className: "rearrange-position-refpoint-name", title: noSelection ? void 0 : refpointHelp, children: noSelection ? "\u2013" : refpointName }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
          lineNumber: 427,
          columnNumber: 21
        }, this),
        /* @__PURE__ */ jsxDEV("span", { id: refpointHelpId, className: "visually-hidden", children: noSelection ? "" : refpointHelp }, void 0, false, {
          fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
          lineNumber: 430,
          columnNumber: 21
        }, this)
      ] }, void 0, true, {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 425,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 423,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV(
      "button",
      {
        type: "button",
        className: "btn btn-outline-secondary btn-sm rearrange-position-edit editelementbtn",
        onClick: onEdit,
        disabled: disabled || noSelection,
        "aria-describedby": statusId,
        children: panelLabels.edit
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 434,
        columnNumber: 13
      },
      this
    ),
    /* @__PURE__ */ jsxDEV("p", { className: "rearrange-position-hint small text-body-secondary", children: [
      /* @__PURE__ */ jsxDEV("span", { children: panelLabels.nudge }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 444,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV("span", { children: panelLabels.nudgelarge }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 445,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 443,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV(
      "p",
      {
        id: feedbackId,
        className: [
          "rearrange-position-feedback",
          "small",
          feedback === "invalid" ? "text-danger" : "text-warning-emphasis"
        ].join(" "),
        role: "status",
        children: message
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 447,
        columnNumber: 13
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
    lineNumber: 411,
    columnNumber: 9
  }, this);
}
__name(PositionInspector, "PositionInspector");
export {
  PositionInspector as default
};
//# sourceMappingURL=PositionInspector.dev.js.map

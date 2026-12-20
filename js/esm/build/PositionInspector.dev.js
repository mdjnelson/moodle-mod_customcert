var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * Inline X/Y position inspector for the selected certificate element.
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
import { REF_POINT_TOPCENTER, REF_POINT_TOPRIGHT } from "./constants";
import { getStrings } from "@moodle/lms/core/stringUtils";
const WHOLE_NUMBER = /^-?\d+$/u;
function PositionInspector({
  ref,
  position,
  refpoint,
  outOfBounds,
  feedback,
  disabled = false,
  onChange,
  onInvalid,
  onPendingChange
}) {
  const [drafts, setDrafts] = useState({ x: null, y: null });
  const inputReferences = useRef({ x: null, y: null });
  const [shownPosition, setShownPosition] = useState(position);
  const noSelection = position === null;
  const [committing, setCommitting] = useState(false);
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
    topleft: "Measured in mm from the top-left corner of the page to the top-left corner of the element.",
    topcenter: "Measured in mm from the top-left corner of the page to the centre of the top edge of the element.",
    topright: "Measured in mm from the top-left corner of the page to the top-right corner of the element.",
    constrained: "The position was limited to keep the element within the page margins.",
    invalid: "Enter a whole number of millimetres.",
    outofbounds: "This element extends beyond the page margins.",
    noselection: "Select an element to set its position."
  });
  const headingId = useId();
  const xId = useId();
  const yId = useId();
  const refpointId = useId();
  const feedbackId = useId();
  useEffect(() => {
    let cancelled = false;
    getStrings([
      { key: "position", component: "mod_customcert" },
      { key: "positionxmm", component: "mod_customcert" },
      { key: "positionymm", component: "mod_customcert" },
      { key: "positionreftopleft", component: "mod_customcert" },
      { key: "positionreftopcenter", component: "mod_customcert" },
      { key: "positionreftopright", component: "mod_customcert" },
      { key: "positionconstrained", component: "mod_customcert" },
      { key: "positioninvalid", component: "mod_customcert" },
      { key: "positionoutofbounds", component: "mod_customcert" },
      { key: "positionnoselection", component: "mod_customcert" }
    ]).then(([heading, x, y, topleft, topcenter, topright, constrained, invalid, outofbounds, noselection]) => {
      if (!cancelled) {
        setLabels({
          heading,
          x,
          y,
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
  let refpointLabel = labels.topleft;
  if (noSelection) {
    refpointLabel = labels.noselection;
  } else if (refpoint === REF_POINT_TOPCENTER) {
    refpointLabel = labels.topcenter;
  } else if (refpoint === REF_POINT_TOPRIGHT) {
    refpointLabel = labels.topright;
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
      lineNumber: 272,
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
        className: "form-control form-control-sm",
        "data-axis": axis,
        value: drafts[axis] ?? (value === void 0 ? "" : String(value)),
        disabled: disabled || noSelection,
        "aria-invalid": feedback === "invalid" && isInvalid(axis) ? true : void 0,
        "aria-describedby": `${refpointId} ${feedbackId}`,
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
        lineNumber: 273,
        columnNumber: 13
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
    lineNumber: 271,
    columnNumber: 9
  }, this), "field");
  return /* @__PURE__ */ jsxDEV("section", { className: "rearrange-position-inspector", "aria-labelledby": headingId, children: [
    /* @__PURE__ */ jsxDEV("h5", { id: headingId, className: "h6 rearrange-position-heading", children: labels.heading }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 303,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("div", { className: "rearrange-position-fields", children: [
      field("x", xId, labels.x, position?.posx),
      field("y", yId, labels.y, position?.posy)
    ] }, void 0, true, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 304,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("p", { id: refpointId, className: "rearrange-position-refpoint small text-body-secondary", children: refpointLabel }, void 0, false, {
      fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
      lineNumber: 308,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV(
      "p",
      {
        id: feedbackId,
        className: [
          "rearrange-position-feedback",
          "small",
          "mb-0",
          feedback === "invalid" ? "text-danger" : "text-warning-emphasis"
        ].join(" "),
        role: "status",
        children: message
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
        lineNumber: 309,
        columnNumber: 13
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/PositionInspector.tsx",
    lineNumber: 302,
    columnNumber: 9
  }, this);
}
__name(PositionInspector, "PositionInspector");
export {
  PositionInspector as default
};
//# sourceMappingURL=PositionInspector.dev.js.map

var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
/**
 * Draggable / keyboard-operable certificate element preview.
 *
 * @module     mod_customcert/CertificateElement
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {
  useCallback,
  useEffect,
  useLayoutEffect,
  useRef,
  useState
} from "react";
import { createPortal } from "react-dom";
import { getString } from "@moodle/lms/core/stringUtils";
import {
  DRAG_THRESHOLD_PX,
  KEYBOARD_NUDGE_MM,
  KEYBOARD_NUDGE_MM_LARGE
} from "./constants";
import {
  alignmentClassName,
  clientToPagePoint,
  clientToPagePx,
  pxToMm,
  constrainPosition,
  effectiveNodeWidthPx,
  leftPxFromPosxMm,
  refpointClassName,
  topPxFromPosyMm
} from "./position";
function pagePoint(node, clientX, clientY, scale) {
  const origin = node?.parentElement?.getBoundingClientRect();
  return {
    x: clientToPagePoint(clientX, origin?.left ?? 0, scale),
    y: clientToPagePoint(clientY, origin?.top ?? 0, scale)
  };
}
__name(pagePoint, "pagePoint");
function CertificateElement({
  element,
  page,
  onPositionChange,
  selected,
  selectionLayer = null,
  onSelect,
  onDeselect,
  onDragPreview,
  onSizeChange,
  scale = 1,
  focusable = true
}) {
  const nodeRef = useRef(null);
  const dragRef = useRef(null);
  const skipClickRef = useRef(false);
  const [nodeSize, setNodeSize] = useState({ width: 0, height: 0 });
  const [dragOffset, setDragOffset] = useState(null);
  const [draggableLabel, setDraggableLabel] = useState("draggable element");
  const [defaultName, setDefaultName] = useState(`Element ${element.id}`);
  useEffect(() => {
    let cancelled = false;
    getString("draggableelement", "mod_customcert").then((value) => {
      if (!cancelled) {
        setDraggableLabel(value);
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
    getString("elementdefaultname", "mod_customcert", element.id).then((value) => {
      if (!cancelled) {
        setDefaultName(value);
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, [element.id]);
  const measure = useCallback(() => {
    const node = nodeRef.current;
    if (!node) {
      return;
    }
    const rect = node.getBoundingClientRect();
    const width = clientToPagePx(rect.width, scale);
    const height = clientToPagePx(rect.height, scale);
    setNodeSize({ width, height });
    onSizeChange?.(element.id, effectiveNodeWidthPx(width, element.width), height);
  }, [element.id, element.width, onSizeChange, scale]);
  useLayoutEffect(() => {
    measure();
  }, [measure, element.html, element.width, element.refpoint]);
  useEffect(() => {
    const node = nodeRef.current;
    if (!node || typeof ResizeObserver === "undefined") {
      return void 0;
    }
    const observer = new ResizeObserver(() => measure());
    observer.observe(node);
    return () => observer.disconnect();
  }, [measure]);
  const widthPx = effectiveNodeWidthPx(nodeSize.width, element.width);
  const baseLeft = leftPxFromPosxMm(element.posx, element.refpoint, widthPx || nodeSize.width);
  const baseTop = topPxFromPosyMm(element.posy);
  const left = dragOffset ? dragOffset.left : baseLeft;
  const top = dragOffset ? dragOffset.top : baseTop;
  const dragTarget = useCallback((drag, clientX, clientY) => {
    if (!drag.started && Math.abs(clientX - drag.startClientX) <= DRAG_THRESHOLD_PX && Math.abs(clientY - drag.startClientY) <= DRAG_THRESHOLD_PX) {
      return null;
    }
    if (!drag.started && drag.startScale !== scale) {
      const press = pagePoint(nodeRef.current, drag.startClientX, drag.startClientY, scale);
      drag.startPageX = press.x;
      drag.startPageY = press.y;
      drag.startScale = scale;
    }
    drag.started = true;
    const point = pagePoint(nodeRef.current, clientX, clientY, scale);
    const deltaX = point.x - drag.startPageX;
    const deltaY = point.y - drag.startPageY;
    return constrainPosition(
      {
        posx: element.posx + pxToMm(deltaX),
        posy: element.posy + pxToMm(deltaY)
      },
      { posx: element.posx, posy: element.posy },
      element.refpoint,
      drag.width,
      drag.height,
      page
    );
  }, [element.posx, element.posy, element.refpoint, page, scale]);
  const handlePointerDown = useCallback((event) => {
    if (event.button !== 0) {
      return;
    }
    const node = nodeRef.current;
    if (!node) {
      return;
    }
    event.preventDefault();
    node.setPointerCapture(event.pointerId);
    const rect = node.getBoundingClientRect();
    const start = pagePoint(node, event.clientX, event.clientY, scale);
    dragRef.current = {
      pointerId: event.pointerId,
      startClientX: event.clientX,
      startClientY: event.clientY,
      startPageX: start.x,
      startPageY: start.y,
      startScale: scale,
      started: false,
      originLeft: left,
      originTop: top,
      width: effectiveNodeWidthPx(clientToPagePx(rect.width, scale), element.width),
      height: clientToPagePx(rect.height, scale)
    };
    skipClickRef.current = true;
    setDragOffset({ left, top });
    onSelect(element.id);
  }, [element.id, element.width, left, onSelect, scale, top]);
  const handlePointerMove = useCallback((event) => {
    const drag = dragRef.current;
    if (!drag || drag.pointerId !== event.pointerId) {
      return;
    }
    const target = dragTarget(drag, event.clientX, event.clientY);
    if (!target) {
      setDragOffset({ left: drag.originLeft, top: drag.originTop });
      onDragPreview?.(element.id, null);
      return;
    }
    setDragOffset({
      left: leftPxFromPosxMm(target.posx, element.refpoint, drag.width),
      top: topPxFromPosyMm(target.posy)
    });
    onDragPreview?.(element.id, target);
  }, [dragTarget, element.id, element.refpoint, onDragPreview]);
  const handlePointerUp = useCallback((event) => {
    const drag = dragRef.current;
    if (!drag || drag.pointerId !== event.pointerId) {
      return;
    }
    dragRef.current = null;
    const node = nodeRef.current;
    if (node?.hasPointerCapture(event.pointerId)) {
      node.releasePointerCapture(event.pointerId);
    }
    const target = dragTarget(drag, event.clientX, event.clientY);
    setDragOffset(null);
    onDragPreview?.(element.id, null);
    if (target) {
      onPositionChange(element.id, target.posx, target.posy, target.constrained);
    }
  }, [dragTarget, element.id, onDragPreview, onPositionChange]);
  const handlePointerCancel = useCallback((event) => {
    const drag = dragRef.current;
    if (!drag || drag.pointerId !== event.pointerId) {
      return;
    }
    dragRef.current = null;
    skipClickRef.current = false;
    const node = nodeRef.current;
    if (node?.hasPointerCapture(event.pointerId)) {
      node.releasePointerCapture(event.pointerId);
    }
    setDragOffset(null);
    onDragPreview?.(element.id, null);
  }, [element.id, onDragPreview]);
  const handleClick = useCallback(() => {
    if (skipClickRef.current) {
      skipClickRef.current = false;
      return;
    }
    onSelect(element.id);
  }, [element.id, onSelect]);
  const handleKeyDown = useCallback((event) => {
    if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      onSelect(element.id);
      return;
    }
    if (event.key === "Escape" && selected) {
      event.preventDefault();
      onDeselect();
      return;
    }
    const nudgeMm = event.shiftKey ? KEYBOARD_NUDGE_MM_LARGE : KEYBOARD_NUDGE_MM;
    let { posx, posy } = element;
    let handled = false;
    switch (event.key) {
      case "ArrowLeft":
        posx -= nudgeMm;
        handled = true;
        break;
      case "ArrowRight":
        posx += nudgeMm;
        handled = true;
        break;
      case "ArrowUp":
        posy -= nudgeMm;
        handled = true;
        break;
      case "ArrowDown":
        posy += nudgeMm;
        handled = true;
        break;
      default:
        break;
    }
    if (!handled) {
      return;
    }
    event.preventDefault();
    onSelect(element.id);
    const target = constrainPosition(
      { posx, posy },
      { posx: element.posx, posy: element.posy },
      element.refpoint,
      widthPx,
      nodeSize.height,
      page
    );
    onPositionChange(element.id, target.posx, target.posy, target.constrained);
  }, [
    element.id,
    element.posx,
    element.posy,
    element.refpoint,
    nodeSize.height,
    onDeselect,
    onPositionChange,
    onSelect,
    page,
    selected,
    widthPx
  ]);
  const className = [
    "element",
    refpointClassName(element.refpoint),
    alignmentClassName(element.alignment),
    dragOffset ? "is-dragging" : "",
    selected ? "is-selected" : ""
  ].filter(Boolean).join(" ");
  const label = element.name ? `${element.name}` : defaultName;
  const indicator = selected && selectionLayer ? createPortal(
    /* @__PURE__ */ jsxDEV(
      "div",
      {
        className: `rearrange-selection-indicator ${refpointClassName(element.refpoint)}`,
        "data-elementid": element.id,
        style: {
          left,
          top,
          width: nodeSize.width,
          height: nodeSize.height
        }
      },
      void 0,
      false,
      {
        fileName: "public/mod/customcert/js/esm/src/CertificateElement.tsx",
        lineNumber: 426,
        columnNumber: 13
      },
      this
    ),
    selectionLayer
  ) : null;
  const preview = /* @__PURE__ */ jsxDEV(
    "div",
    {
      ref: nodeRef,
      id: `element-${element.id}`,
      className,
      "data-refpoint": element.refpoint,
      role: "button",
      tabIndex: focusable ? 0 : -1,
      "aria-label": label,
      "aria-roledescription": draggableLabel,
      "aria-pressed": selected,
      "aria-grabbed": dragOffset ? true : void 0,
      style: {
        left,
        top,
        position: "absolute",
        maxWidth: element.width ? `${element.width}mm` : void 0,
        touchAction: "none",
        cursor: dragOffset ? "grabbing" : "move"
      },
      onPointerDown: handlePointerDown,
      onPointerMove: handlePointerMove,
      onPointerUp: handlePointerUp,
      onPointerCancel: handlePointerCancel,
      onLostPointerCapture: handlePointerCancel,
      onClick: handleClick,
      onKeyDown: handleKeyDown,
      dangerouslySetInnerHTML: { __html: element.html }
    },
    void 0,
    false,
    {
      fileName: "public/mod/customcert/js/esm/src/CertificateElement.tsx",
      lineNumber: 441,
      columnNumber: 9
    },
    this
  );
  return /* @__PURE__ */ jsxDEV(Fragment, { children: [
    preview,
    indicator
  ] }, void 0, true, {
    fileName: "public/mod/customcert/js/esm/src/CertificateElement.tsx",
    lineNumber: 478,
    columnNumber: 9
  }, this);
}
__name(CertificateElement, "CertificateElement");
export {
  CertificateElement as default
};
//# sourceMappingURL=CertificateElement.dev.js.map

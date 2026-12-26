var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Position and refpoint math helpers for the certificate rearranger.
 *
 * Pure functions ported from the legacy YUI/AMD rearranger so drag, keyboard
 * nudging, and save/load round-trips stay consistent with existing certificates.
 *
 * @module     mod_customcert/position
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {
  ALIGN_CENTER,
  ALIGN_LEFT,
  ALIGN_RIGHT,
  PIXELSINMM,
  REF_POINT_TOPCENTER,
  REF_POINT_TOPLEFT,
  REF_POINT_TOPRIGHT,
  ZOOM_FIT_MIN,
  ZOOM_STEPS
} from "./constants";
function mmToPx(mm) {
  return mm * PIXELSINMM;
}
__name(mmToPx, "mmToPx");
function pxToMm(px) {
  return Math.round(px / PIXELSINMM);
}
__name(pxToMm, "pxToMm");
function clientToPagePx(clientPx, scale) {
  return scale > 0 ? clientPx / scale : clientPx;
}
__name(clientToPagePx, "clientToPagePx");
function clientToPagePoint(clientPx, originClientPx, scale) {
  return clientToPagePx(clientPx - originClientPx, scale);
}
__name(clientToPagePoint, "clientToPagePoint");
function fitZoom(availableWidthPx, page, availableHeightPx = 0) {
  const pageWidthPx = mmToPx(page.width);
  if (availableWidthPx <= 0 || pageWidthPx <= 0) {
    return 1;
  }
  const pageHeightPx = mmToPx(page.height);
  let ratio = availableWidthPx / pageWidthPx;
  if (availableHeightPx > 0 && pageHeightPx > 0) {
    ratio = Math.min(ratio, availableHeightPx / pageHeightPx);
  }
  return Math.max(ZOOM_FIT_MIN, Math.min(1, Math.floor(ratio * 100) / 100));
}
__name(fitZoom, "fitZoom");
function stepZoom(scale, direction) {
  const epsilon = 1e-6;
  if (direction > 0) {
    return ZOOM_STEPS.find((step) => step > scale + epsilon) ?? null;
  }
  const lower = ZOOM_STEPS.filter((step) => step < scale - epsilon);
  return lower.length > 0 ? lower[lower.length - 1] : null;
}
__name(stepZoom, "stepZoom");
function refpointClassName(refpoint) {
  switch (refpoint) {
    case REF_POINT_TOPCENTER:
      return "refpoint-center";
    case REF_POINT_TOPRIGHT:
      return "refpoint-right";
    case REF_POINT_TOPLEFT:
    default:
      return "refpoint-left";
  }
}
__name(refpointClassName, "refpointClassName");
function alignmentClassName(alignment) {
  switch (alignment) {
    case ALIGN_CENTER:
      return "align-center";
    case ALIGN_RIGHT:
      return "align-right";
    case ALIGN_LEFT:
    default:
      return "align-left";
  }
}
__name(alignmentClassName, "alignmentClassName");
function effectiveNodeWidthPx(measuredWidthPx, maxWidthMm) {
  const maxWidthPx = maxWidthMm ? mmToPx(maxWidthMm) : 0;
  if (maxWidthPx && measuredWidthPx > maxWidthPx) {
    return maxWidthPx;
  }
  return measuredWidthPx;
}
__name(effectiveNodeWidthPx, "effectiveNodeWidthPx");
function leftPxFromPosxMm(posxMm, refpoint, nodeWidthPx) {
  let posx = mmToPx(posxMm);
  switch (refpoint) {
    case REF_POINT_TOPCENTER:
      posx -= nodeWidthPx / 2;
      break;
    case REF_POINT_TOPRIGHT:
      posx = posx - nodeWidthPx + 2;
      break;
    default:
      break;
  }
  return posx;
}
__name(leftPxFromPosxMm, "leftPxFromPosxMm");
function topPxFromPosyMm(posyMm) {
  return mmToPx(posyMm);
}
__name(topPxFromPosyMm, "topPxFromPosyMm");
function pageBoundariesPx(page) {
  const widthPx = mmToPx(page.width);
  const heightPx = mmToPx(page.height);
  const left = mmToPx(page.leftmargin || 0);
  const right = widthPx - mmToPx(page.rightmargin || 0);
  return {
    left,
    right,
    top: 0,
    bottom: heightPx
  };
}
__name(pageBoundariesPx, "pageBoundariesPx");
const LIMIT_EPSILON_MM = 1e-6;
function positionLimitsMm(refpoint, widthPx, heightPx, page) {
  const bounds = pageBoundariesPx(page);
  let offset = 0;
  if (refpoint === REF_POINT_TOPCENTER) {
    offset = widthPx / 2;
  } else if (refpoint === REF_POINT_TOPRIGHT) {
    offset = widthPx;
  }
  const ceilMm = /* @__PURE__ */ __name((px) => Math.ceil(px / PIXELSINMM - LIMIT_EPSILON_MM) + 0, "ceilMm");
  const floorMm = /* @__PURE__ */ __name((px) => Math.floor(px / PIXELSINMM + LIMIT_EPSILON_MM), "floorMm");
  return {
    minx: ceilMm(bounds.left + offset),
    maxx: floorMm(bounds.right - widthPx + offset),
    miny: ceilMm(bounds.top),
    maxy: floorMm(bounds.bottom - heightPx)
  };
}
__name(positionLimitsMm, "positionLimitsMm");
function constrainAxis(value, current, min, max) {
  const low = Math.min(min, max, current);
  const high = Math.max(min, max, current);
  return Math.min(Math.max(value, low), high);
}
__name(constrainAxis, "constrainAxis");
function constrainPosition(target, current, refpoint, widthPx, heightPx, page) {
  const limits = positionLimitsMm(refpoint, widthPx, heightPx, page);
  const posx = constrainAxis(target.posx, current.posx, limits.minx, limits.maxx);
  const posy = constrainAxis(target.posy, current.posy, limits.miny, limits.maxy);
  return { posx, posy, constrained: posx !== target.posx || posy !== target.posy };
}
__name(constrainPosition, "constrainPosition");
function isPositionOutOfBounds(position, refpoint, widthPx, heightPx, page) {
  const limits = positionLimitsMm(refpoint, widthPx, heightPx, page);
  return position.posx < limits.minx || position.posx > limits.maxx || position.posy < limits.miny || position.posy > limits.maxy;
}
__name(isPositionOutOfBounds, "isPositionOutOfBounds");
function isAxisVisible(start, end, clipStart, clipEnd) {
  if (start >= clipStart && end <= clipEnd) {
    return true;
  }
  return end - start > clipEnd - clipStart && start < clipEnd && end > clipStart;
}
__name(isAxisVisible, "isAxisVisible");
function isRectVisibleWithin(rect, clips) {
  return clips.every((clip) => isAxisVisible(rect.left, rect.right, clip.left, clip.right) && isAxisVisible(rect.top, rect.bottom, clip.top, clip.bottom));
}
__name(isRectVisibleWithin, "isRectVisibleWithin");
export {
  alignmentClassName,
  clientToPagePoint,
  clientToPagePx,
  constrainPosition,
  effectiveNodeWidthPx,
  fitZoom,
  isPositionOutOfBounds,
  isRectVisibleWithin,
  leftPxFromPosxMm,
  mmToPx,
  pageBoundariesPx,
  positionLimitsMm,
  pxToMm,
  refpointClassName,
  stepZoom,
  topPxFromPosyMm
};
//# sourceMappingURL=position.dev.js.map

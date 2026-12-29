var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * Accessible edit dialogue for a certificate element.
 *
 * Loads the server-rendered editelement fragment and keeps the frontend
 * agnostic of concrete customcertelement_* types.
 *
 * @module     mod_customcert/EditElementModal
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {
  useCallback,
  useEffect,
  useId,
  useRef,
  useState
} from "react";
import { getString } from "@moodle/lms/core/stringUtils";
import {
  loadEditElementFragment,
  notifyException,
  replaceNodeContents,
  resetFormDirtyStates,
  saveElement,
  serializeForm
} from "./repository";
const FOCUSABLE_SELECTOR = 'button, [href], input, select, textarea, iframe, [contenteditable]:not([contenteditable="false"]), [tabindex]:not([tabindex="-1"])';
function isShown(node) {
  return node.getClientRects().length > 0 && window.getComputedStyle(node).visibility !== "hidden";
}
__name(isShown, "isShown");
function canTakeFocus(node) {
  if (node.matches(":disabled") || node instanceof HTMLInputElement && node.type === "hidden") {
    return false;
  }
  if (node.closest("[inert]") || window.getComputedStyle(node).visibility === "hidden") {
    return false;
  }
  for (let ancestor = node; ancestor; ancestor = ancestor.parentElement) {
    if (ancestor.hidden || window.getComputedStyle(ancestor).display === "none") {
      return false;
    }
  }
  return true;
}
__name(canTakeFocus, "canTakeFocus");
function EditElementModal({
  templateid,
  contextid,
  element,
  currentPosx,
  currentPosy,
  onClose,
  onSaved
}) {
  const titleId = useId();
  const contentId = useId();
  const dialogRef = useRef(null);
  const contentRef = useRef(null);
  const previousFocusRef = useRef(null);
  const [title, setTitle] = useState("Edit element");
  const [closeLabel, setCloseLabel] = useState("Close");
  const [retryLabel, setRetryLabel] = useState("Retry");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [reloadCount, setReloadCount] = useState(0);
  const [reloadFailed, setReloadFailed] = useState(false);
  const savingRef = useRef(false);
  const [loadedCount, setLoadedCount] = useState(0);
  const restoreFocusRef = useRef(null);
  useEffect(() => {
    savingRef.current = saving;
  }, [saving]);
  useEffect(() => {
    if (loadedCount > 0) {
      dialogRef.current?.focus();
    }
  }, [loadedCount]);
  useEffect(() => {
    if (!saving && restoreFocusRef.current) {
      restoreFocusRef.current.focus();
      restoreFocusRef.current = null;
    }
  }, [saving]);
  useEffect(() => {
    let cancelled = false;
    getString("editelement", "mod_customcert").then((value) => {
      if (!cancelled) {
        setTitle(value);
      }
      return void 0;
    }).catch(() => {
    });
    getString("close", "core").then((value) => {
      if (!cancelled) {
        setCloseLabel(value);
      }
      return void 0;
    }).catch(() => {
    });
    getString("retry", "core").then((value) => {
      if (!cancelled) {
        setRetryLabel(value);
      }
      return void 0;
    }).catch(() => {
    });
    return () => {
      cancelled = true;
    };
  }, []);
  useEffect(() => {
    previousFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    let otherDialogueOpen = false;
    const recordDialogues = /* @__PURE__ */ __name(() => {
      otherDialogueOpen = [...document.querySelectorAll('[role="dialog"]')].some((node) => !dialogRef.current?.contains(node) && isShown(node));
    }, "recordDialogues");
    const handleKeyDown = /* @__PURE__ */ __name((event) => {
      if (event.key === "Escape" && !otherDialogueOpen) {
        event.preventDefault();
        if (!savingRef.current) {
          onClose();
        }
      }
      const active = document.activeElement;
      const focusLost = !active || active === document.body || active === document.documentElement;
      if (event.key === "Tab" && !otherDialogueOpen && focusLost) {
        event.preventDefault();
        dialogRef.current?.focus();
      }
    }, "handleKeyDown");
    document.addEventListener("keydown", recordDialogues, true);
    document.addEventListener("keydown", handleKeyDown);
    return () => {
      document.removeEventListener("keydown", recordDialogues, true);
      document.removeEventListener("keydown", handleKeyDown);
      previousFocusRef.current?.focus();
    };
  }, [onClose]);
  useEffect(() => {
    let cancelled = false;
    const load = /* @__PURE__ */ __name(async () => {
      setLoading(true);
      try {
        const fragment = await loadEditElementFragment(contextid, templateid, element.id);
        if (cancelled || !contentRef.current) {
          return;
        }
        await replaceNodeContents(contentRef.current, fragment.html, fragment.javascript);
        if (cancelled || !contentRef.current) {
          return;
        }
        const posxInput = contentRef.current.querySelector("#id_posx");
        const posyInput = contentRef.current.querySelector("#id_posy");
        if (posxInput) {
          posxInput.value = String(currentPosx);
        }
        if (posyInput) {
          posyInput.value = String(currentPosy);
        }
        setLoading(false);
        setLoadedCount((count) => count + 1);
      } catch (error) {
        if (!cancelled) {
          if (reloadCount > 0) {
            contentRef.current?.replaceChildren();
            setReloadFailed(true);
            setLoading(false);
          }
          try {
            await notifyException(error);
          } catch {
          }
          if (reloadCount === 0 && !cancelled) {
            onClose();
          }
        }
      }
    }, "load");
    void load();
    return () => {
      cancelled = true;
    };
  }, [contextid, templateid, element.id, currentPosx, currentPosy, onClose, reloadCount]);
  const handleBackdropClick = useCallback((event) => {
    if (event.target === event.currentTarget && !savingRef.current) {
      onClose();
    }
  }, [onClose]);
  const handleDialogKeyDown = useCallback((event) => {
    if (event.key !== "Tab" || !dialogRef.current) {
      return;
    }
    const focusable = Array.from(dialogRef.current.querySelectorAll(FOCUSABLE_SELECTOR)).filter((node) => node.tabIndex !== -1 && canTakeFocus(node));
    if (focusable.length === 0) {
      event.preventDefault();
      dialogRef.current.focus();
      return;
    }
    const active = document.activeElement;
    const position = focusable.indexOf(active);
    const unlisted = position === -1 && active !== null && active !== dialogRef.current && dialogRef.current.contains(active) && canTakeFocus(active);
    if (unlisted && active) {
      const elements = Array.from(dialogRef.current.querySelectorAll("*"));
      const from = elements.indexOf(active);
      if (focusable.some((node) => event.shiftKey ? elements.indexOf(node) < from : elements.indexOf(node) > from)) {
        return;
      }
    }
    if (event.shiftKey && position <= 0) {
      event.preventDefault();
      focusable[focusable.length - 1].focus();
    } else if (!event.shiftKey && (position === -1 || position === focusable.length - 1)) {
      event.preventDefault();
      focusable[0].focus();
    }
  }, []);
  const handleContentClick = useCallback(async (event) => {
    const target = event.target;
    if (!target) {
      return;
    }
    const cancelButton = target.closest("#id_cancel");
    if (cancelButton) {
      event.preventDefault();
      if (!savingRef.current) {
        onClose();
      }
      return;
    }
    const saveButton = target.closest("#id_savechanges, #id_saveandcontinue");
    if (!saveButton) {
      return;
    }
    const continueEditing = saveButton.id === "id_saveandcontinue";
    event.preventDefault();
    if (saving || savingRef.current || loading) {
      return;
    }
    const form = contentRef.current?.querySelector("#editelementform");
    if (!form) {
      return;
    }
    savingRef.current = true;
    setSaving(true);
    try {
      const values = serializeForm(form);
      dialogRef.current?.focus();
      const xSubmitted = values.some(({ name }) => name === "posx");
      const ySubmitted = values.some(({ name }) => name === "posy");
      const saved = await saveElement(templateid, element.id, values);
      try {
        await resetFormDirtyStates();
      } catch {
      }
      onSaved({
        id: saved.id,
        html: saved.html,
        width: saved.width,
        refpoint: saved.refpoint,
        ...xSubmitted && { posx: saved.posx },
        ...ySubmitted && { posy: saved.posy },
        alignment: saved.alignment
      }, continueEditing);
      if (continueEditing) {
        savingRef.current = false;
        setLoading(true);
        setSaving(false);
        setReloadCount((count) => count + 1);
      }
    } catch (error) {
      savingRef.current = false;
      restoreFocusRef.current = saveButton;
      setSaving(false);
      try {
        await notifyException(error);
      } catch {
      }
    }
  }, [element.id, loading, onSaved, saving, templateid]);
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "modal show d-block moodle-has-zindex",
      tabIndex: -1,
      role: "presentation",
      style: { backgroundColor: "rgba(0, 0, 0, 0.5)" },
      onClick: handleBackdropClick,
      children: /* @__PURE__ */ jsxDEV("div", { className: "modal-dialog modal-dialog-scrollable modal-lg", role: "presentation", children: /* @__PURE__ */ jsxDEV(
        "div",
        {
          ref: dialogRef,
          className: "modal-content",
          role: "dialog",
          "aria-modal": "true",
          "aria-labelledby": titleId,
          tabIndex: -1,
          onKeyDown: handleDialogKeyDown,
          children: [
            /* @__PURE__ */ jsxDEV("div", { className: "modal-header", children: [
              /* @__PURE__ */ jsxDEV("h2", { id: titleId, className: "modal-title h5 mb-0", children: title }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                lineNumber: 443,
                columnNumber: 25
              }, this),
              /* @__PURE__ */ jsxDEV(
                "button",
                {
                  type: "button",
                  className: "btn-close",
                  "aria-label": closeLabel,
                  onClick: onClose,
                  disabled: saving
                },
                void 0,
                false,
                {
                  fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                  lineNumber: 444,
                  columnNumber: 25
                },
                this
              )
            ] }, void 0, true, {
              fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
              lineNumber: 442,
              columnNumber: 21
            }, this),
            /* @__PURE__ */ jsxDEV("div", { className: "modal-body", children: [
              loading && /* @__PURE__ */ jsxDEV("div", { className: "text-center p-3", role: "status", children: /* @__PURE__ */ jsxDEV("div", { className: "spinner-border", "aria-hidden": "true" }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                lineNumber: 455,
                columnNumber: 33
              }, this) }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                lineNumber: 454,
                columnNumber: 29
              }, this),
              reloadFailed && /* @__PURE__ */ jsxDEV(
                "button",
                {
                  type: "button",
                  className: "btn btn-secondary",
                  onClick: () => {
                    dialogRef.current?.focus();
                    setLoading(true);
                    setReloadFailed(false);
                    setReloadCount((count) => count + 1);
                  },
                  children: retryLabel
                },
                void 0,
                false,
                {
                  fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                  lineNumber: 459,
                  columnNumber: 29
                },
                this
              ),
              /* @__PURE__ */ jsxDEV(
                "div",
                {
                  id: contentId,
                  ref: contentRef,
                  onClick: handleContentClick,
                  hidden: loading,
                  inert: saving || loading
                },
                void 0,
                false,
                {
                  fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                  lineNumber: 474,
                  columnNumber: 25
                },
                this
              )
            ] }, void 0, true, {
              fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
              lineNumber: 452,
              columnNumber: 21
            }, this)
          ]
        },
        void 0,
        true,
        {
          fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
          lineNumber: 433,
          columnNumber: 17
        },
        this
      ) }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
        lineNumber: 432,
        columnNumber: 13
      }, this)
    },
    void 0,
    false,
    {
      fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
      lineNumber: 423,
      columnNumber: 9
    },
    this
  );
}
__name(EditElementModal, "EditElementModal");
export {
  EditElementModal as default
};
//# sourceMappingURL=EditElementModal.dev.js.map

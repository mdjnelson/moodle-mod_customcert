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
  addElement,
  loadAddElementFragment,
  loadEditElementFragment,
  notifyException,
  replaceNodeContents,
  resetFormDirtyStates,
  saveElement,
  serializeForm
} from "./repository";
const FOCUSABLE_SELECTOR = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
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
function EditElementModal(props) {
  const { templateid, contextid, onClose, element } = props;
  const currentPosx = props.element ? props.currentPosx : void 0;
  const currentPosy = props.element ? props.currentPosy : void 0;
  const newPageId = props.newElement?.pageid;
  const newType = props.newElement?.type;
  const onSaved = props.newElement === void 0 ? props.onSaved : void 0;
  const onAdded = props.newElement === void 0 ? void 0 : props.onAdded;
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
  const otherDialogueOpenAtKeydownRef = useRef(false);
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
    getString(newType === void 0 ? "editelement" : "addelement", "mod_customcert").then((value) => {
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
  }, [newType]);
  useEffect(() => {
    previousFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const handleKeyDownCapture = /* @__PURE__ */ __name((event) => {
      const otherDialogueOpen = [...document.querySelectorAll('[role="dialog"]')].some((node) => !dialogRef.current?.contains(node) && isShown(node));
      otherDialogueOpenAtKeydownRef.current = otherDialogueOpen;
      const active = document.activeElement;
      const focusLost = active === null || active === document.body || active === document.documentElement;
      if (event.key === "Tab" && !otherDialogueOpen && focusLost) {
        event.preventDefault();
        dialogRef.current?.focus();
      }
    }, "handleKeyDownCapture");
    const handleKeyDown = /* @__PURE__ */ __name((event) => {
      if (event.key === "Escape" && !otherDialogueOpenAtKeydownRef.current) {
        event.preventDefault();
        if (!savingRef.current) {
          onClose();
        }
      }
    }, "handleKeyDown");
    document.addEventListener("keydown", handleKeyDownCapture, true);
    document.addEventListener("keydown", handleKeyDown);
    return () => {
      document.removeEventListener("keydown", handleKeyDownCapture, true);
      document.removeEventListener("keydown", handleKeyDown);
      previousFocusRef.current?.focus();
    };
  }, [onClose]);
  useEffect(() => {
    let cancelled = false;
    const load = /* @__PURE__ */ __name(async () => {
      setLoading(true);
      try {
        const fragment = newType === void 0 || newPageId === void 0 ? await loadEditElementFragment(contextid, templateid, element?.id ?? 0) : await loadAddElementFragment(contextid, templateid, newPageId, newType);
        if (cancelled || !contentRef.current) {
          return;
        }
        await replaceNodeContents(contentRef.current, fragment.html, fragment.javascript);
        if (cancelled || !contentRef.current) {
          return;
        }
        const posxInput = contentRef.current.querySelector("#id_posx");
        const posyInput = contentRef.current.querySelector("#id_posy");
        if (posxInput && currentPosx !== void 0) {
          posxInput.value = String(currentPosx);
        }
        if (posyInput && currentPosy !== void 0) {
          posyInput.value = String(currentPosy);
        }
        if (newType !== void 0) {
          contentRef.current.querySelector("#id_saveandcontinue")?.remove();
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
  }, [contextid, templateid, element?.id, newPageId, newType, currentPosx, currentPosy, onClose, reloadCount]);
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
    const position = active ? focusable.indexOf(active) : -1;
    let atEdge;
    if (position !== -1) {
      atEdge = event.shiftKey ? position === 0 : position === focusable.length - 1;
    } else if (!active || active === dialogRef.current || !dialogRef.current.contains(active)) {
      atEdge = true;
    } else {
      const follows = /* @__PURE__ */ __name((node) => Boolean(active.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING), "follows");
      atEdge = !focusable.some((node) => follows(node) !== event.shiftKey);
    }
    if (atEdge) {
      event.preventDefault();
      focusable[event.shiftKey ? focusable.length - 1 : 0].focus();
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
      if (newType !== void 0 && newPageId !== void 0) {
        const added = await addElement(templateid, newPageId, newType, values);
        try {
          await resetFormDirtyStates();
        } catch {
        }
        onAdded?.(added);
        return;
      }
      const xSubmitted = values.some(({ name }) => name === "posx");
      const ySubmitted = values.some(({ name }) => name === "posy");
      const saved = await saveElement(templateid, element?.id ?? 0, values);
      try {
        await resetFormDirtyStates();
      } catch {
      }
      onSaved?.({
        id: saved.id,
        name: saved.name,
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
  }, [element?.id, loading, newPageId, newType, onAdded, onSaved, saving, templateid]);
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
                lineNumber: 479,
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
                  lineNumber: 480,
                  columnNumber: 25
                },
                this
              )
            ] }, void 0, true, {
              fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
              lineNumber: 478,
              columnNumber: 21
            }, this),
            /* @__PURE__ */ jsxDEV("div", { className: "modal-body", children: [
              loading && /* @__PURE__ */ jsxDEV("div", { className: "text-center p-3", role: "status", children: /* @__PURE__ */ jsxDEV("div", { className: "spinner-border", "aria-hidden": "true" }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                lineNumber: 491,
                columnNumber: 33
              }, this) }, void 0, false, {
                fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
                lineNumber: 490,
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
                  lineNumber: 495,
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
                  lineNumber: 510,
                  columnNumber: 25
                },
                this
              )
            ] }, void 0, true, {
              fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
              lineNumber: 488,
              columnNumber: 21
            }, this)
          ]
        },
        void 0,
        true,
        {
          fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
          lineNumber: 469,
          columnNumber: 17
        },
        this
      ) }, void 0, false, {
        fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
        lineNumber: 468,
        columnNumber: 13
      }, this)
    },
    void 0,
    false,
    {
      fileName: "public/mod/customcert/js/esm/src/EditElementModal.tsx",
      lineNumber: 459,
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

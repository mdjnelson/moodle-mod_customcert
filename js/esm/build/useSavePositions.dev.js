var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Save lifecycle of the certificate rearranger.
 *
 * A save sends a snapshot of the element positions, and a successful response only confirms that
 * snapshot. Elements can keep moving while the request is in flight, so the editor is told exactly
 * which positions and moves were saved and decides for itself what that leaves unsaved.
 *
 * @module     mod_customcert/useSavePositions
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useCallback, useRef, useState } from "react";
import { notifyException, savePositions } from "./repository";
import { redirect } from "@moodle/lms/core/location";
function useSavePositions(options) {
  const { templateid, editurl, getElements, getMoveSequence, hasPendingInput, onPersisted, onLeave } = options;
  const [saving, setSaving] = useState(false);
  const [saveResult, setSaveResult] = useState(null);
  const savingReference = useRef(false);
  const isSaving = useCallback(() => savingReference.current, []);
  const clearFailure = useCallback(() => {
    setSaveResult(null);
  }, []);
  const save = useCallback(async (closeAfterSave, commitPending) => {
    if (savingReference.current || !commitPending()) {
      return;
    }
    const positions = getElements().map(({ id, posx, posy }) => ({ id, posx, posy }));
    const savedThrough = getMoveSequence();
    savingReference.current = true;
    setSaving(true);
    setSaveResult(null);
    try {
      await savePositions(templateid, positions);
    } catch (error) {
      savingReference.current = false;
      setSaving(false);
      setSaveResult("failed");
      await notifyException(error);
      return;
    }
    onPersisted(positions, savedThrough);
    setSaveResult("saved");
    const movedWhileSaving = getElements().some((element) => {
      const sent = positions.find(({ id }) => id === element.id);
      return sent !== void 0 && (sent.posx !== element.posx || sent.posy !== element.posy);
    });
    if (closeAfterSave && !movedWhileSaving && !hasPendingInput()) {
      onLeave();
      redirect(editurl);
      return;
    }
    savingReference.current = false;
    setSaving(false);
  }, [editurl, getElements, getMoveSequence, hasPendingInput, onLeave, onPersisted, templateid]);
  return {
    saving,
    saveResult,
    clearFailure,
    isSaving,
    save
  };
}
__name(useSavePositions, "useSavePositions");
export {
  useSavePositions
};
//# sourceMappingURL=useSavePositions.dev.js.map

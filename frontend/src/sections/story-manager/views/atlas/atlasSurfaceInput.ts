import type { MutableRefObject, Dispatch, SetStateAction } from "react";
import { nextOpId, type SculptOp } from "./worldSculpt";

export interface AtlasWheelCtx {
  sculptMode: boolean;
  canEditMap: boolean;
  editMode: string;
  selectedOp: SculptOp | null;
  updateSelectedOp: (patch: Partial<SculptOp>) => void;
  setSculptRotation: Dispatch<SetStateAction<number>>;
  setSculptRadius: Dispatch<SetStateAction<number>>;
  setPreviewOp: Dispatch<SetStateAction<SculptOp | null>>;
  zoomBy: (dir: -1 | 1, anchor?: { x: number; y: number }) => void;
}

export function runAtlasWheelAction(event: WheelEvent, rect: DOMRect, ctx: AtlasWheelCtx): void {
  const {
    sculptMode, canEditMap, editMode, selectedOp, updateSelectedOp,
    setSculptRotation, setSculptRadius, setPreviewOp, zoomBy,
  } = ctx;
    if (!event.deltaY) return;
    event.preventDefault();
    const dir = event.deltaY < 0 ? 1 : -1;

    // Mouse wheel controls in Edit mode:
    // Shift/Alt + Wheel = Rotate active asset preview or selected object (15° steps, clamped 0°..360°)
    // Ctrl + Wheel = Resize active asset/brush or selected object
    if (sculptMode && canEditMap && (event.shiftKey || event.altKey)) {
      const stepDeg = dir * 15;
      if (editMode === "select_obj" && selectedOp) {
        const nextRot = Math.max(0, Math.min(360, (selectedOp.rot || 0) + stepDeg));
        updateSelectedOp({ rot: nextRot });
      } else {
        setSculptRotation((prev) => {
          const next = Math.max(0, Math.min(360, prev + stepDeg));
          setPreviewOp((p) => (p ? { ...p, rot: next } : p));
          return next;
        });
      }
      return;
    }
    if (sculptMode && canEditMap && (event.ctrlKey || event.metaKey)) {
      const stepR = dir * 0.005;
      if (editMode === "select_obj" && selectedOp) {
        const nextR = Math.max(0.01, Math.min(0.16, selectedOp.r + stepR));
        updateSelectedOp({ r: nextR });
      } else {
        setSculptRadius((prev) => {
          const next = Math.max(0.008, Math.min(0.14, prev + stepR));
          setPreviewOp((p) => (p ? { ...p, r: next } : p));
          return next;
        });
      }
      return;
    }

    zoomBy(dir, {
      x: event.clientX - rect.left,
      y: event.clientY - rect.top,
    });
}

export interface AtlasEditKeyDownCtx {
  sculptMode: boolean;
  canEditMap: boolean;
  viewMode: "2d" | "2.5d" | "3d" | "street";
  editMode: string;
  selectedOp: SculptOp | null;
  selectedOpId: string | null;
  spaceHeldRef: MutableRefObject<boolean>;
  setSpacePanning: Dispatch<SetStateAction<boolean>>;
  clipboardOpRef: MutableRefObject<SculptOp | null>;
  lastCursorNormRef: MutableRefObject<{ x: number; y: number }>;
  sculptOpsRef: MutableRefObject<SculptOp[]>;
  activePathRef: MutableRefObject<Array<[number, number]>>;
  roomAnchorRef: MutableRefObject<{ x: number; y: number } | null>;
  undoSculpt: () => void;
  redoSculpt: () => void;
  deleteOpById: (id: string) => void;
  duplicateSelectedOp: () => void;
  snapCoord: (pt: { x: number; y: number }) => { x: number; y: number };
  setEditMode: (mode: "select_obj") => void;
  setSelectedOpId: Dispatch<SetStateAction<string | null>>;
  setPreviewOp: Dispatch<SetStateAction<SculptOp | null>>;
  setSculptRotation: Dispatch<SetStateAction<number>>;
  setSculptRadius: Dispatch<SetStateAction<number>>;
  commitOps: (ops: SculptOp[]) => void;
  updateSelectedOp: (patch: Partial<SculptOp>) => void;
}

export function runAtlasEditKeyDown(event: KeyboardEvent, ctx: AtlasEditKeyDownCtx): void {
  const {
    sculptMode, canEditMap, viewMode, editMode, selectedOp, selectedOpId,
    spaceHeldRef, setSpacePanning, clipboardOpRef, lastCursorNormRef,
    sculptOpsRef, activePathRef, roomAnchorRef, undoSculpt, redoSculpt,
    deleteOpById, duplicateSelectedOp, snapCoord, setEditMode, setSelectedOpId,
    setPreviewOp, setSculptRotation, setSculptRadius, commitOps, updateSelectedOp,
  } = ctx;
    if (!sculptMode || !canEditMap || viewMode !== "2d") return;
    const tag = (event.target as HTMLElement | null)?.tagName;
    if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT" || (event.target as HTMLElement | null)?.isContentEditable) {
      return;
    }
    const mod = event.ctrlKey || event.metaKey;
    const k = event.key.toLowerCase();

    if (event.code === "Space") {
      event.preventDefault();
      spaceHeldRef.current = true;
      setSpacePanning(true);
      return;
    }
    if (mod && k === "z" && !event.shiftKey) {
      event.preventDefault();
      undoSculpt();
      return;
    }
    if ((mod && k === "z" && event.shiftKey) || (mod && k === "y")) {
      event.preventDefault();
      redoSculpt();
      return;
    }
    if (mod && k === "c" && selectedOp) {
      event.preventDefault();
      clipboardOpRef.current = { ...selectedOp, pts: selectedOp.pts ? selectedOp.pts.map(([px, py]) => [px, py]) : undefined };
      return;
    }
    if (mod && k === "x" && selectedOp && selectedOpId) {
      event.preventDefault();
      clipboardOpRef.current = { ...selectedOp, pts: selectedOp.pts ? selectedOp.pts.map(([px, py]) => [px, py]) : undefined };
      deleteOpById(selectedOpId);
      return;
    }
    if (mod && k === "v" && clipboardOpRef.current) {
      event.preventDefault();
      const src = clipboardOpRef.current;
      const target = snapCoord(lastCursorNormRef.current);
      const dx = target.x - src.x;
      const dy = target.y - src.y;
      const pasted: SculptOp = {
        ...src,
        id: nextOpId("paste"),
        x: target.x,
        y: target.y,
        pts: src.pts ? src.pts.map(([px, py]) => [Math.max(0, Math.min(1, px + dx)), Math.max(0, Math.min(1, py + dy))]) : undefined,
      };
      setEditMode("select_obj");
      setSelectedOpId(pasted.id ?? null);
      commitOps([...sculptOpsRef.current, pasted]);
      return;
    }
    if (mod && k === "d" && selectedOp) {
      event.preventDefault();
      duplicateSelectedOp();
      return;
    }
    if ((k === "delete" || k === "backspace") && selectedOpId) {
      event.preventDefault();
      deleteOpById(selectedOpId);
      return;
    }
    if (k === "escape") {
      setSelectedOpId(null);
      setPreviewOp(null);
      activePathRef.current = [];
      roomAnchorRef.current = null;
      return;
    }
    if (k === "r" || k === "e" || k === "q") {
      event.preventDefault();
      const step = k === "q" ? -15 : 15;
      if (editMode === "select_obj" && selectedOp) {
        const nextRot = Math.max(0, Math.min(360, (selectedOp.rot || 0) + step));
        updateSelectedOp({ rot: nextRot });
      } else {
        setSculptRotation((prev) => {
          const next = Math.max(0, Math.min(360, prev + step));
          setPreviewOp((p) => (p ? { ...p, rot: next } : p));
          return next;
        });
      }
      return;
    }
    if (k === "[" || k === "]") {
      event.preventDefault();
      const step = k === "[" ? -0.006 : 0.006;
      if (editMode === "select_obj" && selectedOp) {
        updateSelectedOp({ r: Math.max(0.01, Math.min(0.16, selectedOp.r + step)) });
      } else {
        setSculptRadius((prev) => {
          const next = Math.max(0.008, Math.min(0.14, prev + step));
          setPreviewOp((p) => (p ? { ...p, r: next } : p));
          return next;
        });
      }
    }
}

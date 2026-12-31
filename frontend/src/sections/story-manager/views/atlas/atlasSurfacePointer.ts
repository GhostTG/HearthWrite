import type { Dispatch, MutableRefObject, PointerEvent as ReactPointerEvent, SetStateAction } from "react";
import type { useCanvasFrame } from "../../../../shared/h3/useCanvasFrame";
import type { AtlasBase } from "./presets";
import type { EditMode } from "./AtlasWorkstationPanels";
import type { StampKind } from "./worldStamps";
import {
  hitTestSculptOp,
  nextOpId,
  resamplePath,
  type BuilderToolDef,
  type SculptBrush,
  type SculptOp,
} from "./worldSculpt";
import { isProceduralOpId } from "./atlasPresetExtract";

export interface AtlasSculptPointerCtx {
  preset: AtlasBase;
  sculptMode: boolean;
  activeToolKind: "builder" | "atlas";
  canEditMap: boolean;
  editMode: EditMode;
  effectiveBrush: SculptBrush;
  activeDef: BuilderToolDef;
  sculptRadius: number;
  sculptRotation: number;
  sculptStamp: StampKind;
  sculptPicking: boolean;
  activeVariant?: { id: string };
  activeVariantsCount: number;
  autoCycleVariants: boolean;
  previewOp: SculptOp | null;
  hoveredOpId: string | null;
  frame: ReturnType<typeof useCanvasFrame>;
  sculptOpsRef: MutableRefObject<SculptOp[]>;
  canvasOpsRef: MutableRefObject<SculptOp[]>;
  sculptingRef: MutableRefObject<boolean>;
  lastSculptPt: MutableRefObject<{ x: number; y: number } | null>;
  lastCursorNormRef: MutableRefObject<{ x: number; y: number }>;
  activeStrokeGidRef: MutableRefObject<string | null>;
  activePathRef: MutableRefObject<Array<[number, number]>>;
  roomAnchorRef: MutableRefObject<{ x: number; y: number } | null>;
  dragObjRef: MutableRefObject<{
    id: string;
    startX: number;
    startY: number;
    origX: number;
    origY: number;
    origPts?: Array<[number, number]>;
  } | null>;
  sculptRafRef: MutableRefObject<number>;
  pointerRafRef: MutableRefObject<number>;
  pendingPreviewRef: MutableRefObject<SculptOp | null | undefined>;
  pendingHoverRef: MutableRefObject<string | null | undefined>;
  pendingDragOpsRef: MutableRefObject<SculptOp[] | null>;
  mapNormCoords: (event: React.MouseEvent, forceRefresh?: boolean) => { x: number; y: number } | null;
  snapCoord: (pt: { x: number; y: number }) => { x: number; y: number };
  pickTerrainAt: (x: number, y: number) => Promise<void>;
  applyAreaBrushAt: (x: number, y: number) => void;
  materializeProceduralOp: (
    procOp: SculptOp,
    action: "modify" | "delete",
    patch?: Partial<SculptOp>,
    persistNow?: boolean,
  ) => SculptOp | null;
  commitOps: (next: SculptOp[], clearRedo?: boolean) => void;
  schedulePointerFlush: () => void;
  setSculptOps: Dispatch<SetStateAction<SculptOp[]>>;
  setSculptRedo: Dispatch<SetStateAction<SculptOp[][]>>;
  setSelectedOpId: Dispatch<SetStateAction<string | null>>;
  setPreviewOp: Dispatch<SetStateAction<SculptOp | null>>;
  setIsSculpting: Dispatch<SetStateAction<boolean>>;
  setSelectedVariantIdx: Dispatch<SetStateAction<number>>;
  startPanDrag: (x: number, y: number) => void;
}

export function handleBuilderPointerDown(
  event: ReactPointerEvent<HTMLDivElement>,
  c: AtlasSculptPointerCtx,
): void {
  const rawPt = c.mapNormCoords(event, true);
  if (!rawPt) return;
  c.lastCursorNormRef.current = rawPt;
  const pt = c.snapCoord(rawPt);
  event.preventDefault();

  if (c.preset === "world" && (c.sculptPicking || event.altKey)) {
    void c.pickTerrainAt(rawPt.x, rawPt.y);
    return;
  }

  if (c.editMode === "select_obj") {
    const hitIdx = hitTestSculptOp(c.canvasOpsRef.current, rawPt.x, rawPt.y, c.frame.scale);
    if (hitIdx >= 0) {
      const hit = c.canvasOpsRef.current[hitIdx];
      c.setSelectedOpId(hit.id ?? null);
      event.currentTarget.setPointerCapture(event.pointerId);
      c.sculptingRef.current = true;
      c.setIsSculpting(true);
      c.dragObjRef.current = {
        id: hit.id ?? "",
        startX: rawPt.x,
        startY: rawPt.y,
        origX: hit.x,
        origY: hit.y,
        origPts: hit.pts ? hit.pts.map(([px, py]) => [px, py]) : undefined,
      };
      return;
    }
    c.setSelectedOpId(null);
    event.currentTarget.setPointerCapture(event.pointerId);
    c.frame.invalidateBounds();
    c.startPanDrag(event.clientX, event.clientY);
    return;
  }

  if (c.editMode === "erase") {
    event.currentTarget.setPointerCapture(event.pointerId);
    c.sculptingRef.current = true;
    c.setIsSculpting(true);
    const hitIdx = hitTestSculptOp(c.canvasOpsRef.current, rawPt.x, rawPt.y, c.frame.scale);
    if (hitIdx >= 0) {
      const hit = c.canvasOpsRef.current[hitIdx];
      if (isProceduralOpId(hit.id)) {
        c.materializeProceduralOp(hit, "delete", undefined, false);
      } else {
        const next = c.sculptOpsRef.current.filter((o) => o.id !== hit.id);
        c.sculptOpsRef.current = next;
        c.setSculptOps(next);
        c.setSculptRedo([]);
      }
    }
    return;
  }

  if (c.activeDef.mode === "asset") {
    const op: SculptOp = {
      id: nextOpId("asset"),
      k: c.effectiveBrush,
      x: pt.x,
      y: pt.y,
      r: c.sculptRadius,
      s: 1,
      ...(c.sculptRotation !== 0 ? { rot: c.sculptRotation } : {}),
      ...(c.effectiveBrush === "stamp" ? { st: c.sculptStamp } : {}),
      ...(c.activeVariant ? { a: c.activeVariant.id } : {}),
    };
    c.commitOps([...c.sculptOpsRef.current, op]);
    if (c.autoCycleVariants && c.activeVariantsCount > 1) {
      c.setSelectedVariantIdx((idx) => (idx + 1) % c.activeVariantsCount);
    }
    return;
  }

  if (c.activeDef.mode === "path") {
    event.currentTarget.setPointerCapture(event.pointerId);
    c.sculptingRef.current = true;
    c.setIsSculpting(true);
    c.activePathRef.current = [[pt.x, pt.y]];
    c.setPreviewOp({ k: c.effectiveBrush, x: pt.x, y: pt.y, r: c.sculptRadius, s: 1, pts: [[pt.x, pt.y], [pt.x, pt.y]] });
    return;
  }

  if (c.activeDef.mode === "room") {
    event.currentTarget.setPointerCapture(event.pointerId);
    c.sculptingRef.current = true;
    c.setIsSculpting(true);
    c.roomAnchorRef.current = pt;
    c.setPreviewOp({ k: c.effectiveBrush, x: pt.x, y: pt.y, r: c.sculptRadius, s: 1, w: 0.08, h: 0.08 });
    return;
  }

  event.currentTarget.setPointerCapture(event.pointerId);
  c.sculptingRef.current = true;
  c.setIsSculpting(true);
  c.activeStrokeGidRef.current = nextOpId("grp");
  c.applyAreaBrushAt(pt.x, pt.y);
}

export function handleBuilderPointerMove(
  event: ReactPointerEvent<HTMLDivElement>,
  c: AtlasSculptPointerCtx,
): void {
  const rawPt = c.mapNormCoords(event);
  if (!rawPt) return;
  c.lastCursorNormRef.current = rawPt;
  const pt = c.snapCoord(rawPt);

  if (!c.sculptingRef.current) {
    if (c.editMode === "place" && c.activeDef.mode === "asset") {
      c.pendingHoverRef.current = null;
      c.pendingPreviewRef.current = {
        k: c.effectiveBrush,
        x: pt.x,
        y: pt.y,
        r: c.sculptRadius,
        s: 1,
        ...(c.sculptRotation !== 0 ? { rot: c.sculptRotation } : {}),
        ...(c.effectiveBrush === "stamp" ? { st: c.sculptStamp } : {}),
        ...(c.activeVariant ? { a: c.activeVariant.id } : {}),
      };
      c.schedulePointerFlush();
    } else if (c.editMode === "select_obj" || c.editMode === "erase") {
      if (c.previewOp) c.pendingPreviewRef.current = null;
      const hitIdx = hitTestSculptOp(c.canvasOpsRef.current, rawPt.x, rawPt.y, c.frame.scale);
      c.pendingHoverRef.current = hitIdx >= 0 ? (c.canvasOpsRef.current[hitIdx].id ?? null) : null;
      c.schedulePointerFlush();
    } else {
      if (c.hoveredOpId) c.pendingHoverRef.current = null;
      if (c.previewOp) c.pendingPreviewRef.current = null;
      if (c.pendingHoverRef.current !== undefined || c.pendingPreviewRef.current !== undefined) {
        c.schedulePointerFlush();
      }
    }
    return;
  }

  if (c.editMode === "select_obj" && c.dragObjRef.current) {
    const d = c.dragObjRef.current;
    const dx = rawPt.x - d.startX;
    const dy = rawPt.y - d.startY;
    if (isProceduralOpId(d.id)) {
      if (Math.hypot(dx, dy) < 0.003) return;
      const proc = c.canvasOpsRef.current.find((o) => o.id === d.id);
      if (!proc) return;
      const lifted = c.materializeProceduralOp(proc, "modify", undefined, false);
      if (!lifted || !lifted.id) return;
      c.dragObjRef.current = { ...d, id: lifted.id };
    }
    const activeDragId = c.dragObjRef.current.id;
    const next = c.sculptOpsRef.current.map((o) => {
      if (o.id !== activeDragId) return o;
      if (d.origPts) {
        return {
          ...o,
          x: Math.max(0, Math.min(1, d.origX + dx)),
          y: Math.max(0, Math.min(1, d.origY + dy)),
          pts: d.origPts.map(([px, py]) => [Math.max(0, Math.min(1, px + dx)), Math.max(0, Math.min(1, py + dy))] as [number, number]),
        };
      }
      const moved = c.snapCoord({ x: Math.max(0, Math.min(1, d.origX + dx)), y: Math.max(0, Math.min(1, d.origY + dy)) });
      return { ...o, x: moved.x, y: moved.y };
    });
    c.sculptOpsRef.current = next;
    c.pendingDragOpsRef.current = next;
    c.schedulePointerFlush();
    return;
  }

  if (c.editMode === "erase") {
    const hitIdx = hitTestSculptOp(c.canvasOpsRef.current, rawPt.x, rawPt.y, c.frame.scale);
    if (hitIdx >= 0) {
      const hit = c.canvasOpsRef.current[hitIdx];
      if (isProceduralOpId(hit.id)) {
        c.materializeProceduralOp(hit, "delete", undefined, false);
      } else {
        const next = c.sculptOpsRef.current.filter((o) => o.id !== hit.id);
        c.sculptOpsRef.current = next;
        c.setSculptOps(next);
        c.setSculptRedo([]);
      }
    }
    return;
  }

  if (c.activeDef.mode === "path") {
    const pts = c.activePathRef.current;
    const prev = pts[pts.length - 1];
    if (!prev || Math.hypot(pt.x - prev[0], pt.y - prev[1]) >= 0.006) {
      pts.push([pt.x, pt.y]);
      c.pendingPreviewRef.current = { k: c.effectiveBrush, x: pts[0][0], y: pts[0][1], r: c.sculptRadius, s: 1, pts: pts.slice() };
      c.schedulePointerFlush();
    }
    return;
  }

  if (c.activeDef.mode === "room" && c.roomAnchorRef.current) {
    const a = c.roomAnchorRef.current;
    const w = Math.max(0.04, Math.abs(pt.x - a.x));
    const h = Math.max(0.04, Math.abs(pt.y - a.y));
    c.pendingPreviewRef.current = { k: c.effectiveBrush, x: (a.x + pt.x) * 0.5, y: (a.y + pt.y) * 0.5, r: c.sculptRadius, s: 1, w, h };
    c.schedulePointerFlush();
    return;
  }

  if (c.activeDef.mode === "area") {
    const step = Math.max(0.014, c.sculptRadius * 0.35);
    if (!c.lastSculptPt.current || Math.hypot(pt.x - c.lastSculptPt.current.x, pt.y - c.lastSculptPt.current.y) >= step) {
      c.applyAreaBrushAt(pt.x, pt.y);
    }
  }
}

export function handleBuilderPointerUp(c: AtlasSculptPointerCtx): void {
  c.sculptingRef.current = false;
  c.lastSculptPt.current = null;
  c.activeStrokeGidRef.current = null;
  if (c.sculptRafRef.current) {
    cancelAnimationFrame(c.sculptRafRef.current);
    c.sculptRafRef.current = 0;
  }
  if (c.pointerRafRef.current) {
    cancelAnimationFrame(c.pointerRafRef.current);
    c.pointerRafRef.current = 0;
  }
  c.pendingPreviewRef.current = undefined;
  c.pendingDragOpsRef.current = null;
  c.setIsSculpting(false);

  if (c.editMode === "select_obj" && c.dragObjRef.current) {
    const movedId = c.dragObjRef.current.id;
    c.dragObjRef.current = null;
    if (!isProceduralOpId(movedId)) {
      c.commitOps(c.sculptOpsRef.current, false);
    }
    return;
  }

  if (c.editMode === "erase") {
    c.commitOps(c.sculptOpsRef.current, false);
    return;
  }

  if (c.activeDef.mode === "path" && c.activePathRef.current.length > 0) {
    const raw = c.activePathRef.current;
    c.activePathRef.current = [];
    c.setPreviewOp(null);
    const pts = resamplePath(raw, 0.008);
    if (pts.length >= 2) {
      const mid = pts[Math.floor(pts.length / 2)];
      c.commitOps([...c.sculptOpsRef.current, { id: nextOpId("path"), k: c.effectiveBrush, x: mid[0], y: mid[1], r: c.sculptRadius, s: 1, pts }]);
    }
    return;
  }

  if (c.activeDef.mode === "room" && c.roomAnchorRef.current) {
    const a = c.roomAnchorRef.current;
    c.roomAnchorRef.current = null;
    const p = c.previewOp;
    c.setPreviewOp(null);
    const w = p?.w && p.w > 0.045 ? p.w : Math.max(0.09, c.sculptRadius * 2.0);
    const h = p?.h && p.h > 0.045 ? p.h : Math.max(0.08, c.sculptRadius * 1.6);
    c.commitOps([...c.sculptOpsRef.current, { id: nextOpId("room"), k: c.effectiveBrush, x: p?.x ?? a.x, y: p?.y ?? a.y, r: c.sculptRadius, s: 1, w, h }]);
    return;
  }

  c.commitOps(c.sculptOpsRef.current);
}

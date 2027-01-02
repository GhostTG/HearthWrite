import type { PointerEvent as ReactPointerEvent } from "react";
import type { Camera3D } from "./atlas3dMath";
import type { AtlasBase } from "./presets";

export type ProjectedPinHit = { id: number; x: number; y: number; r: number };

export type PinchSnapshot = { dist: number; cx: number; cy: number };

export type Atlas3DPointerState = {
  drag: { mode: "orbit" | "pan"; x: number; y: number } | null;
  activePointers: Map<number, { x: number; y: number }>;
  pinch: PinchSnapshot | null;
};

export function createAtlas3DPointerState(): Atlas3DPointerState {
  return {
    drag: null,
    activePointers: new Map(),
    pinch: null,
  };
}

export function distanceBoundsForView(viewMode: "2.5d" | "3d" | "street"): [number, number] {
  return viewMode === "street" ? [0.14, 0.95] : [0.65, 3.4];
}

export function pitchBoundsForView(viewMode: "2.5d" | "3d" | "street", preset: AtlasBase): [number, number] {
  if (preset === "planet" || preset === "orbital") return [-1.48, 1.48];
  return viewMode === "street" ? [0.06, 0.55] : [0.22, 1.42];
}

export function readPinchSnapshot(pointers: Map<number, { x: number; y: number }>): PinchSnapshot | null {
  const pts = Array.from(pointers.values());
  if (pts.length < 2) return null;
  const [a, b] = pts;
  return {
    dist: Math.max(1, Math.hypot(b.x - a.x, b.y - a.y)),
    cx: (a.x + b.x) * 0.5,
    cy: (a.y + b.y) * 0.5,
  };
}

export function applyCameraPanDelta(tgt: Camera3D, dx: number, dy: number): void {
  const panScale = tgt.distance * 0.0014;
  const cosY = Math.cos(tgt.yaw);
  const sinY = Math.sin(tgt.yaw);
  tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - (dx * cosY + dy * sinY) * panScale));
  tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + (dx * sinY - dy * cosY) * panScale));
}

export function applyCameraWheelZoom(
  tgt: Camera3D,
  deltaY: number,
  viewMode: "2.5d" | "3d" | "street",
): void {
  const [minDist, maxDist] = distanceBoundsForView(viewMode);
  tgt.distance = Math.max(minDist, Math.min(maxDist, tgt.distance * (1 + Math.sign(deltaY) * 0.10)));
}

export function stepKeyboardCameraPan(
  tgt: Camera3D,
  keys: Set<string>,
  viewMode: "2.5d" | "3d" | "street",
  dt: number,
): boolean {
  let moveF = 0;
  let moveR = 0;
  if (keys.has("w") || keys.has("arrowup")) moveF += 1;
  if (keys.has("s") || keys.has("arrowdown")) moveF -= 1;
  if (keys.has("d") || keys.has("arrowright")) moveR += 1;
  if (keys.has("a") || keys.has("arrowleft")) moveR -= 1;
  if (moveF === 0 && moveR === 0) return false;

  const len = Math.hypot(moveF, moveR);
  moveF /= len;
  moveR /= len;
  const baseSpeed = viewMode === "street" ? 0.22 : 0.36;
  const distScale = Math.max(0.35, Math.min(1.35, tgt.distance / 1.5));
  const delta = baseSpeed * distScale * dt;
  const fwdX = -Math.sin(tgt.yaw);
  const fwdZ = -Math.cos(tgt.yaw);
  const rightX = Math.cos(tgt.yaw);
  const rightZ = -Math.sin(tgt.yaw);
  tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] + (fwdX * moveF + rightX * moveR) * delta));
  tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + (fwdZ * moveF + rightZ * moveR) * delta));
  return true;
}

export function handleAtlasPointerDown(
  e: ReactPointerEvent<HTMLDivElement>,
  state: Atlas3DPointerState,
  projectedPins: ProjectedPinHit[],
  onSelectPin: (id: number) => void,
  onStopFlythrough: () => void,
  scheduleFrame: (markHud?: boolean) => void,
  blocked: boolean,
): void {
  if (blocked) return;
  if ((e.target as HTMLElement | null)?.closest("button, input, .atlas-3d-popover, .atlas-3d-context-overlay")) return;
  if (state.activePointers.size === 0) {
    const rect = e.currentTarget.getBoundingClientRect();
    const lx = e.clientX - rect.left;
    const ly = e.clientY - rect.top;
    const hit = projectedPins.find((p) => Math.hypot(p.x - lx, p.y - ly) <= p.r);
    if (hit) {
      onSelectPin(hit.id);
      return;
    }
  }
  onStopFlythrough();
  try { e.currentTarget.setPointerCapture(e.pointerId); } catch { /* noop */ }
  state.activePointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
  if (state.activePointers.size >= 2) {
    state.drag = null;
    state.pinch = readPinchSnapshot(state.activePointers);
  } else {
    state.pinch = null;
    state.drag = { mode: e.button === 2 || e.shiftKey ? "pan" : "orbit", x: e.clientX, y: e.clientY };
  }
  scheduleFrame();
}

export function handleAtlasPointerMove(
  e: ReactPointerEvent<HTMLDivElement>,
  state: Atlas3DPointerState,
  tgt: Camera3D,
  viewMode: "2.5d" | "3d" | "street",
  preset: AtlasBase,
  scheduleFrame: (markHud?: boolean) => void,
): void {
  if (state.activePointers.has(e.pointerId)) {
    state.activePointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
  }
  if (state.activePointers.size >= 2 && state.pinch) {
    const next = readPinchSnapshot(state.activePointers);
    if (next) {
      const [minDist, maxDist] = distanceBoundsForView(viewMode);
      tgt.distance = Math.max(minDist, Math.min(maxDist, tgt.distance * (state.pinch.dist / next.dist)));
      applyCameraPanDelta(tgt, next.cx - state.pinch.cx, next.cy - state.pinch.cy);
      state.pinch = next;
      scheduleFrame(true);
    }
    return;
  }
  if (!state.drag) return;
  const dx = e.clientX - state.drag.x;
  const dy = e.clientY - state.drag.y;
  state.drag.x = e.clientX;
  state.drag.y = e.clientY;
  if (state.drag.mode === "orbit") {
    tgt.yaw -= dx * 0.0065;
    const [minPitch, maxPitch] = pitchBoundsForView(viewMode, preset);
    tgt.pitch = Math.max(minPitch, Math.min(maxPitch, tgt.pitch + dy * 0.0055));
  } else {
    applyCameraPanDelta(tgt, dx, dy);
  }
  scheduleFrame(true);
}

export function handleAtlasPointerUp(
  e: ReactPointerEvent<HTMLDivElement>,
  state: Atlas3DPointerState,
  scheduleFrame: (markHud?: boolean) => void,
): void {
  try { e.currentTarget.releasePointerCapture(e.pointerId); } catch { /* noop */ }
  const hadActive = state.activePointers.delete(e.pointerId) || state.drag !== null || state.pinch !== null;
  if (!hadActive) return;
  if (state.activePointers.size >= 2) {
    state.pinch = readPinchSnapshot(state.activePointers);
    state.drag = null;
  } else if (state.activePointers.size === 1) {
    state.pinch = null;
    const remaining = state.activePointers.values().next().value;
    state.drag = remaining ? { mode: "orbit", x: remaining.x, y: remaining.y } : null;
  } else {
    state.pinch = null;
    state.drag = null;
  }
  scheduleFrame();
}

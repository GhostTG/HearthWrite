import type { PointerEvent as ReactPointerEvent } from "react";
import * as THREE from "three";
import { createDefaultCamera, type Camera3D, type Vec3 } from "./atlas3dMath";
import { PLANET_GLOBE_RADIUS } from "./atlas3dOverlays";
import type { Atlas3DCameraSnapshot } from "./Atlas3DHud";
import type { AtlasBase } from "./presets";

export function prefersReducedMotion(): boolean {
  return (
    typeof window !== "undefined" &&
    Boolean(window.matchMedia?.("(prefers-reduced-motion: reduce)").matches)
  );
}

export function cameraDelta(a: Camera3D, b: Camera3D): number {
  return (
    Math.abs(b.target[0] - a.target[0]) +
    Math.abs(b.target[1] - a.target[1]) +
    Math.abs(b.target[2] - a.target[2]) +
    Math.abs(b.yaw - a.yaw) +
    Math.abs(b.pitch - a.pitch) +
    Math.abs(b.distance - a.distance) +
    Math.abs(b.fov - a.fov)
  );
}

export function stepDampedCamera(cam: Camera3D, tgt: Camera3D, damp: number, eps: number): boolean {
  const delta = cameraDelta(cam, tgt);
  if (delta > eps) {
    cam.target[0] += (tgt.target[0] - cam.target[0]) * damp;
    cam.target[1] += (tgt.target[1] - cam.target[1]) * damp;
    cam.target[2] += (tgt.target[2] - cam.target[2]) * damp;
    cam.yaw += (tgt.yaw - cam.yaw) * damp;
    cam.pitch += (tgt.pitch - cam.pitch) * damp;
    cam.distance += (tgt.distance - cam.distance) * damp;
    cam.fov += (tgt.fov - cam.fov) * damp;
    return true;
  }
  if (delta > 0) {
    cam.target[0] = tgt.target[0];
    cam.target[1] = tgt.target[1];
    cam.target[2] = tgt.target[2];
    cam.yaw = tgt.yaw;
    cam.pitch = tgt.pitch;
    cam.distance = tgt.distance;
    cam.fov = tgt.fov;
    return true;
  }
  return false;
}

export function resolveInitialCamera(preset: AtlasBase, initial?: Partial<Atlas3DCameraSnapshot>): Camera3D {
  const def = createDefaultCamera(preset);
  if (!initial) return def;
  const [minPitch, maxPitch] = pitchBoundsForView("3d", preset);
  const [minDist, maxDist] = distanceBoundsForView("3d");
  return {
    ...def,
    yaw: typeof initial.yaw === "number" && Number.isFinite(initial.yaw) ? initial.yaw : def.yaw,
    pitch:
      typeof initial.pitch === "number" && Number.isFinite(initial.pitch)
        ? Math.max(minPitch, Math.min(maxPitch, initial.pitch))
        : def.pitch,
    distance:
      typeof initial.dist === "number" && Number.isFinite(initial.dist)
        ? Math.max(minDist, Math.min(maxDist, initial.dist))
        : def.distance,
  };
}

export type ProjectedPinHit = { id: number; x: number; y: number; r: number };

export type PinchSnapshot = { dist: number; cx: number; cy: number };

export type Atlas3DPointerState = {
  drag: { mode: "orbit" | "pan"; x: number; y: number } | null;
  activePointers: Map<number, { x: number; y: number }>;
  pinch: PinchSnapshot | null;
  downX: number;
  downY: number;
  downButton: number;
  downShift: boolean;
  moved: boolean;
};

export type Atlas3DRaycastHit = {
  mapX: number; // [0..100]
  mapY: number; // [0..100]
  worldPoint: Vec3;
  hitObject?: THREE.Object3D;
};

export type Atlas3DClickInfo = {
  clientX: number;
  clientY: number;
  rect: DOMRect;
  shiftKey: boolean;
};

const CLICK_MOVE_THRESHOLD_PX = 6;
const _raycaster = new THREE.Raycaster();
const _ndc = new THREE.Vector2();
const _hitVec = new THREE.Vector3();
const _planetSphere = new THREE.Sphere(new THREE.Vector3(0, 0, 0), PLANET_GLOBE_RADIUS);
const _groundPlane = new THREE.Plane(new THREE.Vector3(0, 1, 0), 0);

function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

export function createAtlas3DPointerState(): Atlas3DPointerState {
  return {
    drag: null,
    activePointers: new Map(),
    pinch: null,
    downX: 0,
    downY: 0,
    downButton: 0,
    downShift: false,
    moved: false,
  };
}

/**
 * Exact inverse of atlasPercentToSphere: converts a 3D surface point on the
 * planet globe centered at (0,0,0) back into equirectangular [0..100, 0..100].
 */
export function spherePointToAtlasPercent(x: number, y: number, z: number): [number, number] {
  const len = Math.hypot(x, y, z);
  if (len < 1e-6) return [50, 50];
  const nx = x / len;
  const ny = clamp(y / len, -1, 1);
  const nz = z / len;
  const lat = Math.asin(ny);
  const lon = Math.atan2(nx, nz);
  const u = lon / (Math.PI * 2) + 0.5;
  const v = 0.5 - lat / Math.PI;
  return [clamp(u * 100, 0, 100), clamp(v * 100, 0, 100)];
}

/**
 * Exact inverse of atlasPercentToWorld: converts world (x, z) in [-1..1, -0.625..0.625]
 * back into Atlas [0..100, 0..100] map coordinates. Returns null when far outside the map.
 */
export function worldXZToAtlasPercent(wx: number, wz: number): [number, number] | null {
  const u = wx / 2.0 + 0.5;
  const v = wz / 1.25 + 0.5;
  if (u < -0.02 || u > 1.02 || v < -0.02 || v > 1.02) return null;
  return [clamp(u * 100, 0, 100), clamp(v * 100, 0, 100)];
}

/**
 * Raycast a pointer position onto the active 3D Atlas surface:
 * - planet: analytical sphere intersection (r = 0.48) -> equirectangular [0..100]
 * - world / city / floorplan / dungeon: live 3D terrain/scene mesh raycast with XZ plane fallback
 * - orbital: ecliptic plane (y = 0.04) -> [0..100]
 */
export function raycastAtlas3D(
  clientX: number,
  clientY: number,
  rect: DOMRect,
  camera: THREE.PerspectiveCamera,
  preset: AtlasBase,
  contentRoot: THREE.Object3D | null,
): Atlas3DRaycastHit | null {
  if (rect.width <= 0 || rect.height <= 0) return null;
  _ndc.set(
    ((clientX - rect.left) / rect.width) * 2 - 1,
    -(((clientY - rect.top) / rect.height) * 2 - 1),
  );
  _raycaster.setFromCamera(_ndc, camera);

  if (preset === "planet") {
    const hit = _raycaster.ray.intersectSphere(_planetSphere, _hitVec);
    if (!hit) return null;
    const [mapX, mapY] = spherePointToAtlasPercent(hit.x, hit.y, hit.z);
    return {
      mapX,
      mapY,
      worldPoint: [hit.x, hit.y, hit.z],
    };
  }

  if (preset !== "orbital" && contentRoot) {
    const hits = _raycaster.intersectObjects(contentRoot.children, true);
    for (const h of hits) {
      const p = h.point;
      if (!Number.isFinite(p.x) || !Number.isFinite(p.y) || !Number.isFinite(p.z)) continue;
      // Ignore distant skybox shells or far-out ocean skirts outside the map footprint
      if (Math.abs(p.x) > 1.05 || Math.abs(p.z) > 0.66) continue;
      const pct = worldXZToAtlasPercent(p.x, p.z);
      if (pct) {
        return {
          mapX: pct[0],
          mapY: pct[1],
          worldPoint: [p.x, p.y, p.z],
          hitObject: h.object,
        };
      }
    }
  }

  _groundPlane.constant = preset === "orbital" ? -0.04 : 0;
  const planeHit = _raycaster.ray.intersectPlane(_groundPlane, _hitVec);
  if (!planeHit) return null;
  const pct = worldXZToAtlasPercent(planeHit.x, planeHit.z);
  if (!pct) return null;
  return {
    mapX: pct[0],
    mapY: pct[1],
    worldPoint: [planeHit.x, planeHit.y, planeHit.z],
  };
}

/**
 * Raycast a pointer click against 3D bodies (e.g. planets/moons/stars in orbital or planet view)
 * so single-clicking a 3D body smoothly focuses the camera on it.
 */
export function raycastAtlas3DBody(
  clientX: number,
  clientY: number,
  rect: DOMRect,
  camera: THREE.PerspectiveCamera,
  contentRoot: THREE.Object3D | null,
): Vec3 | null {
  if (!contentRoot || rect.width <= 0 || rect.height <= 0) return null;
  _ndc.set(
    ((clientX - rect.left) / rect.width) * 2 - 1,
    -(((clientY - rect.top) / rect.height) * 2 - 1),
  );
  _raycaster.setFromCamera(_ndc, camera);
  const hits = _raycaster.intersectObjects(contentRoot.children, true);
  const worldPos = new THREE.Vector3();
  for (const h of hits) {
    const obj = h.object;
    if (!(obj instanceof THREE.Mesh)) continue;
    // Skip giant background skyboxes or flat full-scene ocean planes
    const box = obj.geometry.boundingSphere ?? (obj.geometry.computeBoundingSphere(), obj.geometry.boundingSphere);
    if (box && box.radius > 4.0) continue;
    obj.getWorldPosition(worldPos);
    if (worldPos.length() > 3.5) continue;
    return [worldPos.x, worldPos.y, worldPos.z];
  }
  return null;
}

/**
 * Compute a smooth target camera state focusing on a 3D world point (pin, globe point, or body),
 * taking the shortest yaw arc on spherical globes.
 */
export function computeCameraFocusOnPoint(
  current: Camera3D,
  preset: AtlasBase,
  worldPoint: Vec3,
): Camera3D {
  const [minDist, maxDist] = distanceBoundsForView("3d");
  const [minPitch, maxPitch] = pitchBoundsForView("3d", preset);
  if (preset === "planet") {
    const r = Math.hypot(worldPoint[0], worldPoint[1], worldPoint[2]);
    if (r < 1e-5) return { ...current, target: [0, 0, 0] };
    const rawYaw = Math.atan2(worldPoint[0], worldPoint[2]);
    // Shortest angular path from current.yaw
    const twoPi = Math.PI * 2;
    let deltaYaw = (rawYaw - current.yaw) % twoPi;
    if (deltaYaw > Math.PI) deltaYaw -= twoPi;
    if (deltaYaw < -Math.PI) deltaYaw += twoPi;
    const nextYaw = current.yaw + deltaYaw;
    const nextPitch = clamp(Math.asin(clamp(worldPoint[1] / r, -1, 1)), minPitch, maxPitch);
    return {
      ...current,
      target: [0, 0, 0],
      yaw: nextYaw,
      pitch: nextPitch,
      distance: clamp(Math.min(current.distance, 1.32), minDist, maxDist),
    };
  }
  const target: Vec3 = [
    clamp(worldPoint[0], -0.95, 0.95),
    clamp(worldPoint[1], 0, 0.42),
    clamp(worldPoint[2], -0.62, 0.62),
  ];
  const focusDist = preset === "orbital" ? 1.05 : 1.18;
  return {
    ...current,
    target,
    distance: clamp(Math.min(current.distance, focusDist), minDist, maxDist),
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
  placePinMode = false,
): void {
  if (blocked) return;
  if ((e.target as HTMLElement | null)?.closest("button, input, .atlas-3d-popover, .atlas-3d-context-overlay")) return;
  if (state.activePointers.size === 0 && !placePinMode && !e.shiftKey && e.button === 0) {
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
    state.moved = true;
  } else {
    state.pinch = null;
    state.downX = e.clientX;
    state.downY = e.clientY;
    state.downButton = e.button;
    state.downShift = e.shiftKey;
    state.moved = false;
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
): boolean {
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
      state.moved = true;
      scheduleFrame(true);
      return true;
    }
    return false;
  }
  if (!state.drag) return false;
  const dx = e.clientX - state.drag.x;
  const dy = e.clientY - state.drag.y;
  if (!state.moved && Math.hypot(e.clientX - state.downX, e.clientY - state.downY) >= CLICK_MOVE_THRESHOLD_PX) {
    state.moved = true;
  }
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
  return state.moved;
}

export function handleAtlasPointerUp(
  e: ReactPointerEvent<HTMLDivElement>,
  state: Atlas3DPointerState,
  scheduleFrame: (markHud?: boolean) => void,
  onClickSurface?: (info: Atlas3DClickInfo) => void,
): void {
  try { e.currentTarget.releasePointerCapture(e.pointerId); } catch { /* noop */ }
  const wasSingleClick =
    state.activePointers.size === 1 &&
    state.activePointers.has(e.pointerId) &&
    !state.moved &&
    state.downButton === 0 &&
    e.type !== "pointercancel";
  const clickShift = state.downShift;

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

  if (wasSingleClick && onClickSurface) {
    onClickSurface({
      clientX: e.clientX,
      clientY: e.clientY,
      rect: e.currentTarget.getBoundingClientRect(),
      shiftKey: clickShift,
    });
  }
  scheduleFrame();
}

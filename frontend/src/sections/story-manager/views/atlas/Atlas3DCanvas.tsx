import "./atlas-3d.css";
import { Atlas3DContextOverlay, Atlas3DHud } from "./Atlas3DHud";
import { ATLAS_PIN_COLORS } from "../../../../tokens/palettes/atlas";
import { memo, useCallback, useEffect, useEffectEvent, useRef, useState } from "react";
import * as THREE from "three";
import { color, H, readPalette, W, type Scene } from "./engine";
import { readFeatures, readLayers, type CityStyle, type WorldClimate, type WorldSeaLevel, type WorldStyle } from "./presets";
import { hasBlankOp } from "./worldSculpt";
import type { FloorplanStyle } from "./floorplanSim";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough, type Camera3D,
} from "./atlas3dMath";
import { createAtlasPbrTextures, type PbrTextureSet } from "./three/atlasPbrTextures";
import type { WorldSceneResult } from "./three/buildThreeWorld";
import type { ThreeSceneResult } from "./three/buildThreeCity";
import type { SpaceBloomComposer } from "./three/spaceBloom";

import type { Atlas3DCanvasProps } from "./Atlas3DHud";
export type { Atlas3DPin, Atlas3DCanvasProps } from "./Atlas3DHud";

const CAM_EPS = 1e-4;

function cameraDelta(a: Camera3D, b: Camera3D): number {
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

const Atlas3DCanvas = memo(function Atlas3DCanvas({
  viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, pins, onSelectPin, onReturn2D,
}: Atlas3DCanvasProps) {
  const viewportRef = useRef<HTMLDivElement>(null);
  const glCanvasRef = useRef<HTMLCanvasElement>(null);
  const hudCanvasRef = useRef<HTMLCanvasElement>(null);

  const [exaggeration, setExaggeration] = useState(1.1);
  const [debouncedExaggeration, setDebouncedExaggeration] = useState(1.1);
  const [sunElevation, setSunElevation] = useState(32);
  const [sunAzimuth, setSunAzimuth] = useState(30);
  const [sunOverrideKey, setSunOverrideKey] = useState<string | null>(null);
  const currentSunKey = `${preset}:${seed}:${lighting ?? ""}`;
  const sunOverride = sunOverrideKey === currentSunKey;
  const [haze, setHaze] = useState(0.32);
  const [controlsOpen, setControlsOpen] = useState(false);
  const [flythroughKey, setFlythroughKey] = useState<string | null>(null);
  const currentFlyKey = `${viewMode}:${preset}`;
  const flythroughActive = flythroughKey === currentFlyKey;
  const setFlythroughActive = (next: boolean) => setFlythroughKey(next ? currentFlyKey : null);
  const [webglError, setWebglError] = useState<null | "init" | "lost">(null);
  const [rendererEpoch, setRendererEpoch] = useState(0);
  const [sceneEpoch, setSceneEpoch] = useState(0);
  const [hudAngles, setHudAngles] = useState({ pitch: 42, yaw: 329 });

  const hazeRef = useRef(haze);
  const exaggerationRef = useRef(exaggeration);
  hazeRef.current = haze;
  exaggerationRef.current = exaggeration;

  const camRef = useRef<Camera3D>(createDefaultCamera(viewMode, preset));
  const targetCamRef = useRef<Camera3D>(createDefaultCamera(viewMode, preset));
  const dragRef = useRef<{ mode: "orbit" | "pan"; x: number; y: number } | null>(null);
  const activePointersRef = useRef<Map<number, { x: number; y: number }>>(new Map());
  const pinchRef = useRef<{ dist: number; cx: number; cy: number } | null>(null);
  const contextLostRef = useRef(false);
  const flyStartRef = useRef<number>(0);
  const projectedPinsRef = useRef<Array<{ id: number; x: number; y: number; r: number }>>([]);
  const worldResultRef = useRef<WorldSceneResult | null>(null);
  const activeSceneRef = useRef<ThreeSceneResult | null>(null);

  // On-demand rendering state & hoisted per-frame scratch objects
  const dirtyRef = useRef<boolean>(true);
  const hudDirtyRef = useRef<boolean>(true);
  const rafIdRef = useRef<number>(0);
  const tickRef = useRef<number>(0);
  const sizeRef = useRef<{ cssW: number; cssH: number; dpr: number }>({ cssW: 0, cssH: 0, dpr: 1 });
  const lastFovRef = useRef<number>(-1);
  const lastAspectRef = useRef<number>(-1);
  const liveSunDirRef = useRef<THREE.Vector3>(new THREE.Vector3());
  const projVecRef = useRef<THREE.Vector3>(new THREE.Vector3());

  const threeRef = useRef<{
    renderer: THREE.WebGLRenderer;
    scene: THREE.Scene;
    camera: THREE.PerspectiveCamera;
    sunLight: THREE.DirectionalLight;
    hemiLight: THREE.HemisphereLight;
    pbr: PbrTextureSet;
    contentRoot: THREE.Group;
    bloom: SpaceBloomComposer | null;
  } | null>(null);
  const heldKeysRef = useRef<Set<string>>(new Set());
  const lastFrameMsRef = useRef<number>(0);

  const samplePinY = useCallback((px: number, py: number): number => {
    const wr = worldResultRef.current;
    if (preset === "world" && wr) {
      const col = Math.min(wr.cols - 1, Math.max(0, Math.round((px / 100) * (wr.cols - 1))));
      const row = Math.min(wr.rows - 1, Math.max(0, Math.round((py / 100) * (wr.rows - 1))));
      const h = Math.max(0, wr.heights[row * wr.cols + col] ?? 0);
      const coastalEase = Math.min(1, h / 0.055);
      return coastalEase * Math.pow(h, 1.12) * 0.14 * exaggeration;
    }
    if (preset === "city") return 0.048 * exaggeration;
    if (preset === "floorplan") return 0.065 * exaggeration;
    if (preset === "orbital" || preset === "planet") return 0.06;
    return 0.015;
  }, [preset, exaggeration]);

  // 3. On-demand Three.js + aligned 2D Pin/Arc HUD render callback
  const renderFrame = useEffectEvent((nowMs: number) => {
    rafIdRef.current = 0;
    const tr = threeRef.current;
    const glCanvas = glCanvasRef.current;
    const hudCanvas = hudCanvasRef.current;
    if (!tr || !glCanvas || !hudCanvas || contextLostRef.current) return;
    if (document.hidden) return;

    const { cssW, cssH, dpr } = sizeRef.current;
    if (cssW < 1 || cssH < 1) return;

    const cw = Math.round(cssW * dpr);
    const ch = Math.round(cssH * dpr);
    let resized = false;
    if (hudCanvas.width !== cw || hudCanvas.height !== ch) {
      tr.renderer.setPixelRatio(dpr);
      tr.renderer.setSize(cssW, cssH, false);
      hudCanvas.width = cw;
      hudCanvas.height = ch;
      resized = true;
      dirtyRef.current = true;
      hudDirtyRef.current = true;
    }

    const isSpace = preset === "orbital" || preset === "planet";
    const isAnimated = isSpace || (flythroughActive && pins.length >= 2);

    if (flythroughActive && pins.length >= 2) {
      const elapsed = (nowMs - flyStartRef.current) / 1000;
      const duration = Math.max(6, pins.length * 3.5);
      const progress = (elapsed % duration) / duration;
      const waypoints = pins.map((p) => ({
        pos: atlasPercentToWorld(p.x, p.y, samplePinY(p.x, p.y)),
        label: p.name,
      }));
      const flyCam = interpolateFlythrough(waypoints, progress, viewMode === "street");
      if (flyCam) targetCamRef.current = flyCam;
    }

    const dt = lastFrameMsRef.current > 0
      ? Math.min(0.05, Math.max(0.001, (nowMs - lastFrameMsRef.current) / 1000))
      : 1 / 60;
    lastFrameMsRef.current = nowMs;

    const cam = camRef.current;
    const tgt = targetCamRef.current;

    // Continuous 60fps WASD / Arrow camera pan (zero OS key-repeat delay, controlled speed)
    const keys = heldKeysRef.current;
    let moveF = 0;
    let moveR = 0;
    if (keys.has("w") || keys.has("arrowup")) moveF += 1;
    if (keys.has("s") || keys.has("arrowdown")) moveF -= 1;
    if (keys.has("d") || keys.has("arrowright")) moveR += 1;
    if (keys.has("a") || keys.has("arrowleft")) moveR -= 1;
    const hasKeyMove = moveF !== 0 || moveR !== 0;
    if (hasKeyMove) {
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
    }

    const deltaBefore = cameraDelta(cam, tgt);
    let camMoved = hasKeyMove;
    if (deltaBefore > CAM_EPS) {
      const damp = hasKeyMove ? 0.24 : 0.16;
      cam.target[0] += (tgt.target[0] - cam.target[0]) * damp;
      cam.target[1] += (tgt.target[1] - cam.target[1]) * damp;
      cam.target[2] += (tgt.target[2] - cam.target[2]) * damp;
      cam.yaw += (tgt.yaw - cam.yaw) * damp;
      cam.pitch += (tgt.pitch - cam.pitch) * damp;
      cam.distance += (tgt.distance - cam.distance) * damp;
      cam.fov += (tgt.fov - cam.fov) * damp;
      camMoved = true;
    } else if (deltaBefore > 0) {
      cam.target[0] = tgt.target[0];
      cam.target[1] = tgt.target[1];
      cam.target[2] = tgt.target[2];
      cam.yaw = tgt.yaw;
      cam.pitch = tgt.pitch;
      cam.distance = tgt.distance;
      cam.fov = tgt.fov;
      camMoved = true;
    }

    if (camMoved) {
      dirtyRef.current = true;
      hudDirtyRef.current = true;
    }

    const shouldRender3D = isAnimated || dirtyRef.current;
    const shouldRenderHud = hudDirtyRef.current || resized;
    if (!shouldRender3D && !shouldRenderHud) {
      lastFrameMsRef.current = 0;
      return;
    }

    if (shouldRender3D) {
      const eye = cameraPosition(cam);
      if (preset === "world") {
        const eyeU = (eye[0] / 2.0 + 0.5) * 100;
        const eyeV = (eye[2] / 1.25 + 0.5) * 100;
        const groundY = samplePinY(eyeU, eyeV);
        if (eye[1] < groundY + 0.085) eye[1] = groundY + 0.085;
      } else if (!isSpace && eye[1] < 0.045) {
        eye[1] = 0.045;
      }

      const nextFov = (cam.fov * 180) / Math.PI;
      const nextAspect = cssW / cssH;
      if (Math.abs(nextFov - lastFovRef.current) > 1e-5 || Math.abs(nextAspect - lastAspectRef.current) > 1e-5) {
        tr.camera.fov = nextFov;
        tr.camera.aspect = nextAspect;
        tr.camera.updateProjectionMatrix();
        lastFovRef.current = nextFov;
        lastAspectRef.current = nextAspect;
      }
      tr.camera.position.set(eye[0], eye[1], eye[2]);
      tr.camera.lookAt(cam.target[0], cam.target[1], cam.target[2]);
      tr.camera.updateMatrixWorld();

      // Update directional sun position & animated scene elements
      const sunRad = (sunElevation * Math.PI) / 180;
      const azRad = (sunAzimuth * Math.PI) / 180;
      let liveSunDir: THREE.Vector3 | undefined;
      if (preset === "planet" && sunOverride) {
        liveSunDir = liveSunDirRef.current
          .set(
            Math.cos(sunRad) * Math.cos(azRad),
            Math.sin(sunRad) * 0.72,
            Math.cos(sunRad) * Math.sin(azRad),
          )
          .normalize();
        tr.sunLight.position.copy(liveSunDir).multiplyScalar(5.0);
      } else {
        tr.sunLight.position.set(Math.cos(sunRad) * 2.2, Math.sin(sunRad) * 2.4 + 0.4, -Math.cos(sunRad) * 1.6);
      }

      const timeSec = nowMs * 0.001;
      worldResultRef.current?.update(timeSec, exaggerationRef.current);
      activeSceneRef.current?.update?.(timeSec, tr.camera, liveSunDir);

      if (isSpace && tr.bloom) {
        tr.bloom.resize(cw, ch);
        const isSingularity = preset === "orbital" && style === "singularity";
        tr.bloom.render(tr.scene, tr.camera, {
          threshold: isSingularity ? 0.88 : 0.82,
          bloomStrength: isSingularity ? 0.64 : preset === "orbital" ? 0.74 : 0.70,
          exposure: 1.05,
        });
      } else {
        tr.renderer.render(tr.scene, tr.camera);
      }
      dirtyRef.current = false;
    }

    // Aligned 2D Pin & Story Journey Arc HUD Overlay (redrawn only when camera, resize, or pins changed)
    if (shouldRenderHud) {
      const hctx = hudCanvas.getContext("2d");
      if (hctx) {
        hctx.clearRect(0, 0, cw, ch);
        const v3 = projVecRef.current;
        const proj = (x: number, y: number, z: number) => {
          v3.set(x, y, z).project(tr.camera);
          return {
            x: (v3.x * 0.5 + 0.5) * cw,
            y: (0.5 - v3.y * 0.5) * ch,
            visible: v3.z >= -1 && v3.z <= 1 && v3.x >= -1.2 && v3.x <= 1.2 && v3.y >= -1.2 && v3.y <= 1.2,
          };
        };

        if (pins.length >= 2) {
          hctx.save();
          hctx.strokeStyle = "rgba(205, 138, 110, 0.88)";
          hctx.lineWidth = 2.4 * dpr;
          hctx.setLineDash([8 * dpr, 6 * dpr]);
          hctx.beginPath();
          let started = false;
          for (let s = 0; s < pins.length - 1; s++) {
            const a = pins[s], b = pins[s + 1];
            for (let step = 0; step <= 18; step++) {
              const f = step / 18;
              const px = a.x + (b.x - a.x) * f;
              const py = a.y + (b.y - a.y) * f;
              const elev = samplePinY(px, py) + 0.04 + Math.sin(f * Math.PI) * 0.11;
              const [wx, wy, wz] = atlasPercentToWorld(px, py, elev);
              const pt = proj(wx, wy, wz);
              if (!pt.visible) { started = false; continue; }
              if (!started) { hctx.moveTo(pt.x, pt.y); started = true; }
              else hctx.lineTo(pt.x, pt.y);
            }
          }
          hctx.stroke();
          hctx.restore();
        }

        const hitList: Array<{ id: number; x: number; y: number; r: number }> = [];
        for (const pin of pins) {
          const baseY = samplePinY(pin.x, pin.y);
          const [bx, by, bz] = atlasPercentToWorld(pin.x, pin.y, baseY);
          const baseP = proj(bx, by, bz);
          const headP = proj(bx, by + 0.12, bz);
          if (!headP.visible) continue;

          if (baseP.visible) {
            hctx.strokeStyle = "rgba(243, 232, 220, 0.65)";
            hctx.lineWidth = 1.5 * dpr;
            hctx.beginPath();
            hctx.moveTo(baseP.x, baseP.y);
            hctx.lineTo(headP.x, headP.y);
            hctx.stroke();
          }
          const radius = (pin.selected ? 8 : 6.5) * dpr;
          hctx.fillStyle = pin.selected ? ATLAS_PIN_COLORS.selected : ATLAS_PIN_COLORS.normal;
          hctx.strokeStyle = ATLAS_PIN_COLORS.outline;
          hctx.lineWidth = 2 * dpr;
          hctx.beginPath();
          hctx.arc(headP.x, headP.y, radius, 0, Math.PI * 2);
          hctx.fill();
          hctx.stroke();

          hctx.font = `600 ${Math.round(13.5 * dpr)}px "Cormorant Garamond", Georgia, serif`;
          const tw = hctx.measureText(pin.name).width;
          const padX = 10 * dpr;
          const pillH = 22 * dpr;
          const pillY = headP.y - radius - pillH - 6 * dpr;
          hctx.fillStyle = "rgba(29, 21, 17, 0.88)";
          hctx.strokeStyle = pin.selected ? "rgba(205, 138, 110, 0.78)" : "rgba(196, 162, 128, 0.34)";
          hctx.lineWidth = 1 * dpr;
          hctx.beginPath();
          hctx.roundRect(headP.x - tw / 2 - padX, pillY, tw + padX * 2, pillH, 6 * dpr);
          hctx.fill();
          hctx.stroke();
          hctx.fillStyle = ATLAS_PIN_COLORS.outline;
          hctx.textAlign = "center";
          hctx.textBaseline = "middle";
          hctx.fillText(pin.name, headP.x, pillY + pillH / 2);

          hitList.push({ id: pin.id, x: headP.x / dpr, y: headP.y / dpr, r: 22 });
        }
        projectedPinsRef.current = hitList;
      }
      hudDirtyRef.current = false;
    }

    const remainingDelta = cameraDelta(cam, tgt);
    if (camMoved) {
      tickRef.current++;
      if (tickRef.current % 12 === 0 || remainingDelta <= CAM_EPS) {
        const p = Math.round((cam.pitch * 180) / Math.PI);
        const y = ((Math.round((cam.yaw * 180) / Math.PI) % 360) + 360) % 360;
        setHudAngles((prev) => (prev.pitch === p && prev.yaw === y ? prev : { pitch: p, yaw: y }));
      }
    }

    if (isAnimated || hasKeyMove || remainingDelta > CAM_EPS || dirtyRef.current || hudDirtyRef.current) {
      rafIdRef.current = requestAnimationFrame(renderFrame);
    } else {
      lastFrameMsRef.current = 0;
    }
  });

  const scheduleFrame = useCallback((markHud = false) => {
    dirtyRef.current = true;
    if (markHud) hudDirtyRef.current = true;
    if (!rafIdRef.current) {
      rafIdRef.current = requestAnimationFrame(renderFrame);
    }
  }, []);

  useEffect(() => {
    const clearKeys = () => heldKeysRef.current.clear();
    const onVisChange = () => {
      if (!document.hidden) scheduleFrame();
    };
    window.addEventListener("blur", clearKeys);
    document.addEventListener("visibilitychange", onVisChange);
    return () => {
      window.removeEventListener("blur", clearKeys);
      document.removeEventListener("visibilitychange", onVisChange);
    };
  }, [scheduleFrame]);

  useEffect(() => {
    targetCamRef.current = createDefaultCamera(viewMode, preset);
    scheduleFrame(true);
  }, [viewMode, preset, scheduleFrame]);

  // 1. Initialize Three.js WebGLRenderer, shadow map, ACES Filmic, PBR textures & ResizeObserver once
  useEffect(() => {
    const canvas = glCanvasRef.current;
    if (!canvas) return;

    let renderer: THREE.WebGLRenderer;
    try {
      renderer = new THREE.WebGLRenderer({
        canvas,
        antialias: true,
        alpha: false,
        powerPreference: "high-performance",
      });
    } catch {
      contextLostRef.current = false;
      queueMicrotask(() => setWebglError("init"));
      return;
    }

    const initialLost = renderer.getContext().isContextLost();
    contextLostRef.current = initialLost;
    queueMicrotask(() => setWebglError(initialLost ? "lost" : null));

    renderer.shadowMap.enabled = true;
    renderer.shadowMap.autoUpdate = false;
    renderer.shadowMap.needsUpdate = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.08;
    renderer.outputColorSpace = THREE.SRGBColorSpace;

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(0x131d26);
    scene.fog = new THREE.FogExp2(0x131d26, 0.14);

    const camera = new THREE.PerspectiveCamera(42, 16 / 10, 0.02, 36);

    const hemiLight = new THREE.HemisphereLight(0xf6dfc6, 0x2a2420, 0.72);
    scene.add(hemiLight);

    const sunLight = new THREE.DirectionalLight(0xffdcb8, 1.95);
    sunLight.position.set(1.8, 1.4, -1.3);
    sunLight.castShadow = true;
    sunLight.shadow.mapSize.set(2048, 2048);
    sunLight.shadow.camera.near = 0.2;
    sunLight.shadow.camera.far = 8.0;
    sunLight.shadow.camera.left = -1.6;
    sunLight.shadow.camera.right = 1.6;
    sunLight.shadow.camera.top = 1.4;
    sunLight.shadow.camera.bottom = -1.4;
    sunLight.shadow.bias = -0.0006;
    sunLight.shadow.normalBias = 0.012;
    scene.add(sunLight);

    const contentRoot = new THREE.Group();
    scene.add(contentRoot);
    const pbr = createAtlasPbrTextures();

    const updateSize = (w: number, h: number) => {
      const nextW = Math.max(0, Math.round(w));
      const nextH = Math.max(0, Math.round(h));
      const nextDpr = Math.min(1.5, window.devicePixelRatio || 1);
      if (
        sizeRef.current.cssW !== nextW ||
        sizeRef.current.cssH !== nextH ||
        sizeRef.current.dpr !== nextDpr
      ) {
        sizeRef.current = { cssW: nextW, cssH: nextH, dpr: nextDpr };
        scheduleFrame(true);
      }
    };
    updateSize(canvas.clientWidth, canvas.clientHeight);
    const ro = new ResizeObserver((entries) => {
      const entry = entries[0];
      if (!entry) return;
      updateSize(entry.contentRect.width, entry.contentRect.height);
    });
    ro.observe(canvas);

    const onContextLost = (event: Event) => {
      event.preventDefault();
      contextLostRef.current = true;
      if (rafIdRef.current) {
        cancelAnimationFrame(rafIdRef.current);
        rafIdRef.current = 0;
      }
      setWebglError("lost");
    };
    const onContextRestored = () => {
      const cur = threeRef.current;
      if (!cur) return;
      contextLostRef.current = false;
      while (cur.contentRoot.children.length > 0) {
        cur.contentRoot.remove(cur.contentRoot.children[0]);
      }
      if (worldResultRef.current) { worldResultRef.current.dispose(); worldResultRef.current = null; }
      if (activeSceneRef.current) { activeSceneRef.current.dispose(); activeSceneRef.current = null; }
      cur.bloom?.dispose();
      cur.bloom = null;
      cur.pbr.dispose();
      cur.pbr = createAtlasPbrTextures();
      cur.renderer.shadowMap.needsUpdate = true;
      lastFovRef.current = -1;
      lastAspectRef.current = -1;
      setWebglError(null);
      setSceneEpoch((n) => n + 1);
      scheduleFrame(true);
    };
    canvas.addEventListener("webglcontextlost", onContextLost);
    canvas.addEventListener("webglcontextrestored", onContextRestored);

    threeRef.current = { renderer, scene, camera, sunLight, hemiLight, pbr, contentRoot, bloom: null };
    if (!initialLost) scheduleFrame(true);

    return () => {
      if (rafIdRef.current) {
        cancelAnimationFrame(rafIdRef.current);
        rafIdRef.current = 0;
      }
      ro.disconnect();
      canvas.removeEventListener("webglcontextlost", onContextLost);
      canvas.removeEventListener("webglcontextrestored", onContextRestored);
      if (worldResultRef.current) { worldResultRef.current.dispose(); worldResultRef.current = null; }
      if (activeSceneRef.current) { activeSceneRef.current.dispose(); activeSceneRef.current = null; }
      threeRef.current?.bloom?.dispose();
      threeRef.current?.pbr.dispose();
      renderer.dispose();
      threeRef.current = null;
    };
  }, [rendererEpoch, scheduleFrame]);

  // 2A. Lightweight haze slider update (no full scene rebuild!)
  useEffect(() => {
    const tr = threeRef.current;
    if (!tr) return;
    if (tr.scene.fog instanceof THREE.FogExp2) {
      tr.scene.fog.density = 0.14 * (0.4 + haze);
    }
    scheduleFrame();
  }, [haze, scheduleFrame]);

  // 2B. Lightweight world exaggeration update (no full scene rebuild!)
  useEffect(() => {
    if (preset === "world" && worldResultRef.current && threeRef.current) {
      worldResultRef.current.update(performance.now() * 0.001, exaggeration);
      threeRef.current.renderer.shadowMap.needsUpdate = true;
      scheduleFrame(true);
    }
  }, [preset, exaggeration, scheduleFrame]);

  // 2C. Sun & pins & flythrough updates mark dirty (and shadowMap dirty for sun changes)
  useEffect(() => {
    const tr = threeRef.current;
    if (tr && preset !== "orbital" && preset !== "planet") {
      tr.renderer.shadowMap.needsUpdate = true;
    }
    scheduleFrame();
  }, [sunElevation, sunAzimuth, sunOverride, preset, scheduleFrame]);

  useEffect(() => {
    scheduleFrame(true);
  }, [pins, flythroughActive, scheduleFrame]);

  // 2. Rebuild active 3D scene whenever structural inputs change (dynamic-imported per preset)
  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedExaggeration(exaggeration);
    }, preset === "world" || preset === "planet" ? 0 : 180);
    return () => window.clearTimeout(timer);
  }, [preset, exaggeration]);

  const rebuildExaggeration = preset === "world" || preset === "planet" ? 0 : debouncedExaggeration;
  useEffect(() => {
    const tr = threeRef.current;
    const hostCanvas = glCanvasRef.current;
    if (!tr || !hostCanvas || contextLostRef.current) return;

    let cancelled = false;
    const clearCurrent = () => {
      while (tr.contentRoot.children.length > 0) {
        tr.contentRoot.remove(tr.contentRoot.children[0]);
      }
      if (worldResultRef.current) { worldResultRef.current.dispose(); worldResultRef.current = null; }
      if (activeSceneRef.current) { activeSceneRef.current.dispose(); activeSceneRef.current = null; }
    };

    const rebuild = async () => {
      if (cancelled || !threeRef.current) return;
      clearCurrent();

      const isWorld = preset === "world";
      const isOrbital = preset === "orbital";
      const isPlanet = preset === "planet";
      const isSpace = isOrbital || isPlanet;
      const curExag = exaggerationRef.current;
      const curHaze = hazeRef.current;

      tr.renderer.shadowMap.enabled = !isSpace;
      if (!isSpace && tr.bloom) {
        tr.bloom.dispose();
        tr.bloom = null;
      }
      if (isSpace && !tr.bloom) {
        const { SpaceBloomComposer } = await import("./three/spaceBloom");
        if (cancelled || !threeRef.current) return;
        const { cssW, cssH, dpr } = sizeRef.current;
        tr.bloom = new SpaceBloomComposer(
          tr.renderer,
          Math.max(1, Math.round(cssW * dpr)),
          Math.max(1, Math.round(cssH * dpr)),
        );
      }

      const bgHex = isSpace ? 0x03050a : isWorld ? 0x111d28 : 0x161210;
      tr.scene.background = new THREE.Color(bgHex);
      tr.scene.fog = isSpace ? null : new THREE.FogExp2(bgHex, 0.14 * (0.4 + curHaze));
      tr.sunLight.visible = !isOrbital;
      tr.sunLight.intensity = isPlanet ? 3.2 : preset === "city" ? 2.25 : 1.95;
      tr.hemiLight.intensity = isSpace ? 0.12 : preset === "city" ? 1.12 : preset === "floorplan" ? 0.64 : 0.84;

      if (isOrbital) {
        const [{ buildThreeOrbital }, builderOpsMod] = await Promise.all([
          import("./three/buildThreeOrbital"),
          sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
        ]);
        if (cancelled || !threeRef.current) return;
        const res = buildThreeOrbital(seed, style, curExag, tr.renderer);
        if (res.background) tr.scene.background = res.background;
        if (sculptOps?.length && builderOpsMod) {
          const userBuilt = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr);
          res.group.add(userBuilt.group);
          const origDispose = res.dispose;
          res.dispose = () => { origDispose(); userBuilt.dispose(); };
        }
        activeSceneRef.current = res;
        tr.contentRoot.add(res.group);
        scheduleFrame(true);
        return;
      }

      if (isPlanet) {
        const [{ buildThreePlanet }, builderOpsMod] = await Promise.all([
          import("./three/buildThreePlanet"),
          sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
        ]);
        if (cancelled || !threeRef.current) return;
        const res = buildThreePlanet(seed, style, setting, lighting);
        if (res.background) tr.scene.background = res.background;
        if (sculptOps?.length && builderOpsMod) {
          const userBuilt = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr);
          res.group.add(userBuilt.group);
          const origDispose = res.dispose;
          res.dispose = () => { origDispose(); userBuilt.dispose(); };
        }
        activeSceneRef.current = res;
        tr.contentRoot.add(res.group);
        scheduleFrame(true);
        return;
      }

      const is25D = viewMode === "2.5d";
      const isBlank = hasBlankOp(sculptOps);

      // Skip creating & rendering full 2D canvas when native 3D city ignores it
      if (preset === "city" && !is25D && !isBlank) {
        const [{ simulateCity }, { buildThreeCity }, builderOpsMod] = await Promise.all([
          import("./citySim"),
          import("./three/buildThreeCity"),
          sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
        ]);
        if (cancelled || !threeRef.current) return;
        const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
        const dummyCanvas = document.createElement("canvas");
        const res = buildThreeCity(sim, dummyCanvas, tr.pbr, curExag, sculptOps);
        if (sculptOps?.length && builderOpsMod) {
          const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
          res.group.add(extra.group);
          const orig = res.dispose;
          res.dispose = () => { orig(); extra.dispose(); };
        }
        activeSceneRef.current = res;
        tr.contentRoot.add(res.group);
        tr.renderer.shadowMap.needsUpdate = true;
        scheduleFrame(true);
        return;
      }

      // Render offscreen 2D canvas for albedo/ground texture
      const off = document.createElement("canvas");
      off.width = W;
      off.height = H;
      const ctx = off.getContext("2d");
      const sampler = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
      if (!ctx || !sampler) return;

      const palette = readPalette(sampler, hostCanvas);
      const scene2d: Scene = {
        ctx,
        palette,
        seed,
        style,
        setting,
        lighting,
        theme,
        climate,
        seaLevel,
        floor: floor ?? 0,
        layers: readLayers(layers, preset),
        features: readFeatures(features),
        sculptOps,
        preview: false,
        albedo3D: !is25D,
        // Preserve full illustrated 2D furniture & lighting in 2.5D mode; skip only for full 3D boxes
        interactive: !is25D && (preset === "world" || preset === "floorplan"),
      };
      ctx.fillStyle = color(palette.ground);
      ctx.fillRect(0, 0, W, H);

      const buildBlankGroundPlane = (albedoCanvas: HTMLCanvasElement): { mesh: THREE.Mesh; dispose: () => void } => {
        const tex = new THREE.CanvasTexture(albedoCanvas);
        tex.colorSpace = THREE.SRGBColorSpace;
        tex.anisotropy = 4;
        const geo = new THREE.PlaneGeometry(2.0, 1.25);
        geo.rotateX(-Math.PI / 2);
        const mat = new THREE.MeshStandardMaterial({ map: tex, roughness: 0.92, metalness: 0.02 });
        const mesh = new THREE.Mesh(geo, mat);
        mesh.position.y = 0;
        mesh.receiveShadow = true;
        return { mesh, dispose: () => { geo.dispose(); mat.dispose(); tex.dispose(); } };
      };

      if (preset === "world") {
        const [
          { renderWorld },
          { renderBuilderOps2D },
          { getCachedHiResWorld },
          { simulateWorld },
          { applySculptOps },
          { buildThreeWorld },
          builderOpsMod,
        ] = await Promise.all([
          import("./renderWorld"),
          import("./atlasBuilderOps"),
          import("./worldWorkerClient"),
          import("./worldSim"),
          import("./worldSculpt"),
          import("./three/buildThreeWorld"),
          sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
        ]);
        if (cancelled || !threeRef.current) return;

        const ws = (style || "continents") as WorldStyle;
        const wc = (climate || "temperate") as WorldClimate;
        const wsl = (seaLevel || "balanced") as WorldSeaLevel;
        const cached = getCachedHiResWorld(seed, ws, wc, wsl);
        renderWorld(scene2d, cached);
        renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        const baseSim = cached ?? simulateWorld(seed, ws, 320, 200, W, H, wc, wsl);
        const finalSim = sculptOps?.length ? applySculptOps(baseSim, sculptOps) : baseSim;
        const wr = buildThreeWorld(finalSim, off, seed, curExag, sculptOps);
        if (sculptOps?.length && builderOpsMod) {
          const sampleWorldY = (u: number, v: number) => {
            const col = Math.min(wr.cols - 1, Math.max(0, Math.round(u * (wr.cols - 1))));
            const row = Math.min(wr.rows - 1, Math.max(0, Math.round(v * (wr.rows - 1))));
            const h = Math.max(0, wr.heights[row * wr.cols + col] ?? 0);
            const coastalEase = Math.min(1, h / 0.055);
            return coastalEase * Math.pow(h, 1.12) * 0.14 * exaggerationRef.current;
          };
          const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleWorldY);
          wr.group.add(extra.group);
          const origDispose = wr.dispose;
          wr.dispose = () => { origDispose(); extra.dispose(); };
        }
        worldResultRef.current = wr;
        tr.contentRoot.add(wr.group);
      } else if (preset === "city") {
        // Only reached for isBlank or is25D
        const [{ renderBlankBase2D, renderBuilderOps2D }, { simulateCity }] = await Promise.all([
          import("./atlasBuilderOps"),
          import("./citySim"),
        ]);
        if (cancelled || !threeRef.current) return;
        const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
        if (isBlank) {
          const { buildBuilderOpsThree } = await import("./three/buildThreeBuilderOps");
          if (cancelled || !threeRef.current) return;
          renderBlankBase2D(ctx, preset);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
          const ground = buildBlankGroundPlane(off);
          const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
          const root = new THREE.Group();
          root.add(ground.mesh, extra.group);
          activeSceneRef.current = { group: root, dispose: () => { ground.dispose(); extra.dispose(); } };
          tr.contentRoot.add(root);
        } else {
          const [{ renderCity }, { buildIllustrated25D }] = await Promise.all([
            import("./renderCity"),
            import("./three/buildIllustrated25D"),
          ]);
          if (cancelled || !threeRef.current) return;
          renderCity(scene2d);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
          const res = buildIllustrated25D({
            preset: "city",
            illustratedCanvas: off,
            setting,
            lighting,
            exaggeration: curExag,
            citySim: sim,
          });
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        }
      } else if (preset === "floorplan") {
        const [
          { renderBlankBase2D, renderBuilderOps2D },
          { simulateFloorplan },
          renderFpMod,
          builderOpsMod,
        ] = await Promise.all([
          import("./atlasBuilderOps"),
          import("./floorplanSim"),
          isBlank ? Promise.resolve(null) : import("./renderFloorplan"),
          sculptOps?.length || isBlank ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
        ]);
        if (cancelled || !threeRef.current) return;

        if (isBlank) {
          renderBlankBase2D(ctx, preset);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        } else {
          renderFpMod?.renderFloorplan(scene2d);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        }
        const layout = simulateFloorplan(seed, (style || "tavern") as FloorplanStyle, floor ?? 0);
        const sampleFlat = () => 0;
        if (isBlank && builderOpsMod) {
          const ground = buildBlankGroundPlane(off);
          const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
          const root = new THREE.Group();
          root.add(ground.mesh, extra.group);
          activeSceneRef.current = { group: root, dispose: () => { ground.dispose(); extra.dispose(); } };
          tr.contentRoot.add(root);
        } else if (is25D) {
          const { buildIllustrated25D } = await import("./three/buildIllustrated25D");
          if (cancelled || !threeRef.current) return;
          const res = buildIllustrated25D({
            preset: "floorplan",
            illustratedCanvas: off,
            setting,
            lighting,
            exaggeration: curExag,
            fpLayout: layout,
          });
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        } else {
          const { buildThreeFloorplan } = await import("./three/buildThreeFloorplan");
          if (cancelled || !threeRef.current) return;
          const res = buildThreeFloorplan(layout, off, tr.pbr, curExag, sculptOps);
          if (sculptOps?.length && builderOpsMod) {
            const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
            res.group.add(extra.group);
            const orig = res.dispose;
            res.dispose = () => { orig(); extra.dispose(); };
          }
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        }
      } else if (preset === "dungeon") {
        const [
          { renderBlankBase2D, renderBuilderOps2D },
          { environmentStyleOf, simulateEnvironment },
          renderEnvMod,
          builderOpsMod,
        ] = await Promise.all([
          import("./atlasBuilderOps"),
          import("./environmentSim"),
          isBlank ? Promise.resolve(null) : import("./renderEnvironment"),
          sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
        ]);
        if (cancelled || !threeRef.current) return;

        const envStyle = environmentStyleOf(style);
        const envSim = simulateEnvironment(seed, envStyle, setting ?? "fantasy", false);
        if (isBlank) {
          renderBlankBase2D(ctx, preset);
        } else {
          renderEnvMod?.renderEnvironment(scene2d);
        }
        renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });

        let res: ThreeSceneResult;
        if (is25D) {
          const { buildIllustrated25D } = await import("./three/buildIllustrated25D");
          if (cancelled || !threeRef.current) return;
          res = buildIllustrated25D({
            preset: "dungeon",
            illustratedCanvas: off,
            setting,
            lighting,
            exaggeration: curExag,
            envSim,
          });
        } else {
          const { buildThreeCave } = await import("./three/buildThreeCave");
          if (cancelled || !threeRef.current) return;
          res = buildThreeCave(seed, off, tr.pbr, curExag);
        }
        if (sculptOps?.length && builderOpsMod) {
          const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
          res.group.add(extra.group);
          const orig = res.dispose;
          res.dispose = () => { orig(); extra.dispose(); };
        }
        activeSceneRef.current = res;
        tr.contentRoot.add(res.group);
      } else {
        // Fallback 3D shadowed plane for uploaded image / sketch
        const tex = new THREE.CanvasTexture(off);
        tex.colorSpace = THREE.SRGBColorSpace;
        const geo = new THREE.PlaneGeometry(2.0, 1.25);
        geo.rotateX(-Math.PI / 2);
        const mat = new THREE.MeshStandardMaterial({ map: tex, roughness: 0.84 });
        const mesh = new THREE.Mesh(geo, mat);
        mesh.receiveShadow = true;
        const grp = new THREE.Group();
        grp.add(mesh);
        activeSceneRef.current = { group: grp, dispose: () => { tex.dispose(); geo.dispose(); mat.dispose(); } };
        tr.contentRoot.add(grp);

        if (preset === "image" && imageUrl) {
          const img = new Image();
          img.crossOrigin = "anonymous";
          img.onload = () => {
            if (cancelled) return;
            ctx.drawImage(img, 0, 0, W, H);
            tex.needsUpdate = true;
            scheduleFrame();
          };
          img.src = imageUrl;
        }
      }

      tr.renderer.shadowMap.needsUpdate = true;
      scheduleFrame(true);
    };

    void rebuild();
    if (preset === "world") {
      const ws = (style || "continents") as WorldStyle;
      const wc = (climate || "temperate") as WorldClimate;
      const wsl = (seaLevel || "balanced") as WorldSeaLevel;
      void import("./worldWorkerClient").then(({ getCachedHiResWorld, requestHiResWorld }) => {
        if (cancelled || getCachedHiResWorld(seed, ws, wc, wsl)) return;
        void requestHiResWorld(seed, ws, wc, wsl).then((sim) => {
          if (!cancelled && sim) void rebuild();
        });
      });
    }

    return () => { cancelled = true; };
  }, [viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, rebuildExaggeration, rendererEpoch, sceneEpoch, scheduleFrame]);

  const readPinch = () => {
    const pts = Array.from(activePointersRef.current.values());
    if (pts.length < 2) return null;
    const [a, b] = pts;
    return {
      dist: Math.max(1, Math.hypot(b.x - a.x, b.y - a.y)),
      cx: (a.x + b.x) * 0.5,
      cy: (a.y + b.y) * 0.5,
    };
  };

  const onNativeWheel = useEffectEvent((e: WheelEvent) => {
    if (e.deltaY === 0 || contextLostRef.current) return;
    e.preventDefault();
    setFlythroughKey(null);
    const tgt = targetCamRef.current;
    const minDist = viewMode === "street" ? 0.14 : 0.65;
    const maxDist = viewMode === "street" ? 0.95 : 3.4;
    tgt.distance = Math.max(minDist, Math.min(maxDist, tgt.distance * (1 + Math.sign(e.deltaY) * 0.10)));
    scheduleFrame(true);
  });

  useEffect(() => {
    const el = viewportRef.current;
    if (!el) return;
    const handler = (e: WheelEvent) => onNativeWheel(e);
    el.addEventListener("wheel", handler, { passive: false });
    return () => el.removeEventListener("wheel", handler);
  }, []);

  const handleRetryWebgl = useCallback(() => {
    const cur = threeRef.current;
    if (webglError === "lost" && cur) {
      const gl = cur.renderer.getContext();
      if (!gl.isContextLost()) {
        contextLostRef.current = false;
        cur.bloom?.dispose();
        cur.bloom = null;
        cur.pbr.dispose();
        cur.pbr = createAtlasPbrTextures();
        cur.renderer.shadowMap.needsUpdate = true;
        lastFovRef.current = -1;
        lastAspectRef.current = -1;
        setWebglError(null);
        setSceneEpoch((n) => n + 1);
        scheduleFrame(true);
        return;
      }
      try {
        gl.getExtension("WEBGL_lose_context")?.restoreContext();
      } catch { /* browser manages hardware context restore */ }
      if (!gl.isContextLost()) return;
    }
    contextLostRef.current = false;
    setWebglError(null);
    setRendererEpoch((n) => n + 1);
  }, [webglError, scheduleFrame]);

  const onPointerDown = (e: React.PointerEvent<HTMLDivElement>) => {
    if (webglError) return;
    if ((e.target as HTMLElement | null)?.closest("button, input, .atlas-3d-popover, .atlas-3d-context-overlay")) return;
    if (activePointersRef.current.size === 0) {
      const rect = e.currentTarget.getBoundingClientRect();
      const lx = e.clientX - rect.left;
      const ly = e.clientY - rect.top;
      const hit = projectedPinsRef.current.find((p) => Math.hypot(p.x - lx, p.y - ly) <= p.r);
      if (hit) { onSelectPin(hit.id); return; }
    }
    setFlythroughKey(null);
    try { e.currentTarget.setPointerCapture(e.pointerId); } catch { /* noop */ }
    activePointersRef.current.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (activePointersRef.current.size >= 2) {
      dragRef.current = null;
      pinchRef.current = readPinch();
    } else {
      pinchRef.current = null;
      dragRef.current = { mode: e.button === 2 || e.shiftKey ? "pan" : "orbit", x: e.clientX, y: e.clientY };
    }
    scheduleFrame();
  };

  const onPointerMove = (e: React.PointerEvent<HTMLDivElement>) => {
    if (activePointersRef.current.has(e.pointerId)) {
      activePointersRef.current.set(e.pointerId, { x: e.clientX, y: e.clientY });
    }
    if (activePointersRef.current.size >= 2 && pinchRef.current) {
      const next = readPinch();
      if (next) {
        const tgt = targetCamRef.current;
        const minDist = viewMode === "street" ? 0.14 : 0.65;
        const maxDist = viewMode === "street" ? 0.95 : 3.4;
        tgt.distance = Math.max(minDist, Math.min(maxDist, tgt.distance * (pinchRef.current.dist / next.dist)));
        const dx = next.cx - pinchRef.current.cx;
        const dy = next.cy - pinchRef.current.cy;
        const panScale = tgt.distance * 0.0014;
        const cosY = Math.cos(tgt.yaw);
        const sinY = Math.sin(tgt.yaw);
        tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - (dx * cosY + dy * sinY) * panScale));
        tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + (dx * sinY - dy * cosY) * panScale));
        pinchRef.current = next;
        scheduleFrame(true);
      }
      return;
    }
    if (!dragRef.current) return;
    const dx = e.clientX - dragRef.current.x;
    const dy = e.clientY - dragRef.current.y;
    dragRef.current.x = e.clientX;
    dragRef.current.y = e.clientY;
    const tgt = targetCamRef.current;
    if (dragRef.current.mode === "orbit") {
      tgt.yaw -= dx * 0.0065;
      const isSpacePreset = preset === "planet" || preset === "orbital";
      const minPitch = isSpacePreset ? -1.48 : viewMode === "street" ? 0.06 : 0.22;
      const maxPitch = isSpacePreset ? 1.48 : viewMode === "street" ? 0.55 : 1.42;
      tgt.pitch = Math.max(minPitch, Math.min(maxPitch, tgt.pitch + dy * 0.0055));
    } else {
      const panScale = tgt.distance * 0.0014;
      const cosY = Math.cos(tgt.yaw);
      const sinY = Math.sin(tgt.yaw);
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - (dx * cosY + dy * sinY) * panScale));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + (dx * sinY - dy * cosY) * panScale));
    }
    scheduleFrame(true);
  };

  const onPointerUp = (e: React.PointerEvent<HTMLDivElement>) => {
    try { e.currentTarget.releasePointerCapture(e.pointerId); } catch { /* noop */ }
    const hadActive = activePointersRef.current.delete(e.pointerId) || dragRef.current !== null || pinchRef.current !== null;
    if (!hadActive) return;
    if (activePointersRef.current.size >= 2) {
      pinchRef.current = readPinch();
      dragRef.current = null;
    } else if (activePointersRef.current.size === 1) {
      pinchRef.current = null;
      const remaining = activePointersRef.current.values().next().value;
      dragRef.current = remaining ? { mode: "orbit", x: remaining.x, y: remaining.y } : null;
    } else {
      pinchRef.current = null;
      dragRef.current = null;
    }
    scheduleFrame();
  };

  const onKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
    const k = e.key.toLowerCase();
    if (k === "w" || k === "a" || k === "s" || k === "d" || k === "arrowup" || k === "arrowdown" || k === "arrowleft" || k === "arrowright") {
      e.preventDefault();
      setFlythroughActive(false);
      heldKeysRef.current.add(k);
      scheduleFrame(true);
    }
  };

  const onKeyUp = (e: React.KeyboardEvent<HTMLDivElement>) => {
    heldKeysRef.current.delete(e.key.toLowerCase());
  };

  const onBlur = () => {
    heldKeysRef.current.clear();
  };

  return (
    <div
      ref={viewportRef}
      className="atlas-3d-viewport"
      tabIndex={0}
      aria-label={viewMode === "street" ? "Street 3D map view" : "3D map view"}
      onPointerDown={onPointerDown}
      onPointerMove={onPointerMove}
      onPointerUp={onPointerUp}
      onPointerCancel={onPointerUp}
      onKeyDown={onKeyDown}
      onKeyUp={onKeyUp}
      onBlur={onBlur}
      onContextMenu={(e) => e.preventDefault()}
    >
      <canvas ref={glCanvasRef} className="atlas-3d-gl" />
      <canvas ref={hudCanvasRef} className="atlas-3d-hud" />

      {webglError ? (
        <Atlas3DContextOverlay
          kind={webglError}
          onRetry={handleRetryWebgl}
          onReturn2D={onReturn2D}
        />
      ) : (
        <Atlas3DHud
          viewMode={viewMode}
          preset={preset}
          hudAngles={hudAngles}
          pinCount={pins.length}
          flythroughActive={flythroughActive}
          onToggleFlythrough={() => {
            if (!flythroughActive) flyStartRef.current = performance.now();
            setFlythroughActive(!flythroughActive);
            scheduleFrame(true);
          }}
          controlsOpen={controlsOpen}
          onToggleControls={() => setControlsOpen(!controlsOpen)}
          onResetCamera={() => {
            setFlythroughActive(false);
            targetCamRef.current = createDefaultCamera(viewMode, preset);
            scheduleFrame(true);
          }}
          exaggeration={exaggeration}
          onExaggerationChange={setExaggeration}
          sunElevation={sunElevation}
          onSunElevationChange={(v) => { setSunElevation(v); if (preset === "planet") setSunOverrideKey(currentSunKey); }}
          sunAzimuth={sunAzimuth}
          onSunAzimuthChange={(v) => { setSunAzimuth(v); setSunOverrideKey(currentSunKey); }}
          haze={haze}
          onHazeChange={setHaze}
        />
      )}
    </div>
  );
});

export default Atlas3DCanvas;

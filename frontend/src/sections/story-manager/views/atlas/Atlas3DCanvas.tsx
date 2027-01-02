import "./atlas-3d.css";
import { Atlas3DContextOverlay, Atlas3DHud } from "./Atlas3DHud";
import { ATLAS_PIN_COLORS } from "../../../../tokens/palettes/atlas";
import { memo, useCallback, useEffect, useEffectEvent, useRef, useState } from "react";
import * as THREE from "three";
import type { WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough, type Camera3D,
} from "./atlas3dMath";
import {
  applyCameraWheelZoom,
  createAtlas3DPointerState,
  handleAtlasPointerDown,
  handleAtlasPointerMove,
  handleAtlasPointerUp,
  stepKeyboardCameraPan,
  type Atlas3DPointerState,
  type ProjectedPinHit,
} from "./atlas3dInput";
import {
  clearAtlas3DScene,
  rebuildAtlas3DScene,
  type Atlas3DSceneHandles,
  type ThreeRig,
} from "./atlas3dScene";
import { createAtlasPbrTextures } from "./three/atlasPbrTextures";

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
  const pointerStateRef = useRef<Atlas3DPointerState>(createAtlas3DPointerState());
  const contextLostRef = useRef(false);
  const flyStartRef = useRef<number>(0);
  const projectedPinsRef = useRef<ProjectedPinHit[]>([]);
  const handlesRef = useRef<Atlas3DSceneHandles>({ world: null, active: null });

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
  const threeRef = useRef<ThreeRig | null>(null);
  const heldKeysRef = useRef<Set<string>>(new Set());
  const lastFrameMsRef = useRef<number>(0);

  const samplePinY = useCallback((px: number, py: number): number => {
    const wr = handlesRef.current.world;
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

  // On-demand Three.js + aligned 2D Pin/Arc HUD render callback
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
    const hasKeyMove = stepKeyboardCameraPan(tgt, heldKeysRef.current, viewMode, dt);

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
      handlesRef.current.world?.update(timeSec, exaggerationRef.current);
      handlesRef.current.active?.update?.(timeSec, tr.camera, liveSunDir);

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

        const hitList: ProjectedPinHit[] = [];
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

  // 1. Initialize Three.js WebGLRenderer, shadow map, ACES Filmic, PBR textures & ResizeObserver
  useEffect(() => {
    const canvas = glCanvasRef.current;
    if (!canvas) return;
    const handles = handlesRef.current;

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
      if (sizeRef.current.cssW !== nextW || sizeRef.current.cssH !== nextH || sizeRef.current.dpr !== nextDpr) {
        sizeRef.current = { cssW: nextW, cssH: nextH, dpr: nextDpr };
        scheduleFrame(true);
      }
    };
    updateSize(canvas.clientWidth, canvas.clientHeight);
    const ro = new ResizeObserver((entries) => {
      const entry = entries[0];
      if (entry) updateSize(entry.contentRect.width, entry.contentRect.height);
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
      clearAtlas3DScene(cur, handles);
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
      if (threeRef.current) {
        clearAtlas3DScene(threeRef.current, handles);
        threeRef.current.bloom?.dispose();
        threeRef.current.pbr.dispose();
      }
      renderer.dispose();
      threeRef.current = null;
    };
  }, [rendererEpoch, scheduleFrame]);

  // 2A. Lightweight haze slider update (no full scene rebuild)
  useEffect(() => {
    const tr = threeRef.current;
    if (!tr) return;
    if (tr.scene.fog instanceof THREE.FogExp2) {
      tr.scene.fog.density = 0.14 * (0.4 + haze);
    }
    scheduleFrame();
  }, [haze, scheduleFrame]);

  // 2B. Lightweight world exaggeration update (no full scene rebuild)
  useEffect(() => {
    if (preset === "world" && handlesRef.current.world && threeRef.current) {
      handlesRef.current.world.update(performance.now() * 0.001, exaggeration);
      threeRef.current.renderer.shadowMap.needsUpdate = true;
      scheduleFrame(true);
    }
  }, [preset, exaggeration, scheduleFrame]);

  // 2C. Sun & pins & flythrough updates mark dirty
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

  // 2. Rebuild active 3D scene whenever structural inputs change (debounced exaggeration on non-world presets)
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
    const runBuild = () => rebuildAtlas3DScene({
      tr,
      hostCanvas,
      handles: handlesRef.current,
      isCancelled: () => cancelled || !threeRef.current,
      getSize: () => sizeRef.current,
      getExaggeration: () => exaggerationRef.current,
      getHaze: () => hazeRef.current,
      scheduleFrame,
      viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl,
    });

    void runBuild();
    if (preset === "world") {
      const ws = (style || "continents") as WorldStyle;
      const wc = (climate || "temperate") as WorldClimate;
      const wsl = (seaLevel || "balanced") as WorldSeaLevel;
      void import("./worldWorkerClient").then(({ getCachedHiResWorld, requestHiResWorld }) => {
        if (cancelled || getCachedHiResWorld(seed, ws, wc, wsl)) return;
        void requestHiResWorld(seed, ws, wc, wsl).then((sim) => {
          if (!cancelled && sim) void runBuild();
        });
      });
    }

    return () => { cancelled = true; };
  }, [viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, rebuildExaggeration, rendererEpoch, sceneEpoch, scheduleFrame]);

  const onNativeWheel = useEffectEvent((e: WheelEvent) => {
    if (e.deltaY === 0 || contextLostRef.current) return;
    e.preventDefault();
    setFlythroughKey(null);
    applyCameraWheelZoom(targetCamRef.current, e.deltaY, viewMode);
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
        clearAtlas3DScene(cur, handlesRef.current);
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
      try { gl.getExtension("WEBGL_lose_context")?.restoreContext(); } catch { /* noop */ }
      if (!gl.isContextLost()) return;
    }
    contextLostRef.current = false;
    setWebglError(null);
    setRendererEpoch((n) => n + 1);
  }, [webglError, scheduleFrame]);

  const onKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
    const k = e.key.toLowerCase();
    if (k === "w" || k === "a" || k === "s" || k === "d" || k === "arrowup" || k === "arrowdown" || k === "arrowleft" || k === "arrowright") {
      e.preventDefault();
      setFlythroughActive(false);
      heldKeysRef.current.add(k);
      scheduleFrame(true);
    }
  };

  return (
    <div
      ref={viewportRef}
      className="atlas-3d-viewport"
      tabIndex={0}
      aria-label={viewMode === "street" ? "Street 3D map view" : "3D map view"}
      onPointerDown={(e) => handleAtlasPointerDown(
        e, pointerStateRef.current, projectedPinsRef.current, onSelectPin, () => setFlythroughKey(null), scheduleFrame, Boolean(webglError),
      )}
      onPointerMove={(e) => handleAtlasPointerMove(
        e, pointerStateRef.current, targetCamRef.current, viewMode, preset, scheduleFrame,
      )}
      onPointerUp={(e) => handleAtlasPointerUp(e, pointerStateRef.current, scheduleFrame)}
      onPointerCancel={(e) => handleAtlasPointerUp(e, pointerStateRef.current, scheduleFrame)}
      onKeyDown={onKeyDown}
      onKeyUp={(e) => heldKeysRef.current.delete(e.key.toLowerCase())}
      onBlur={() => heldKeysRef.current.clear()}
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

import "./atlas-3d.css";
import { Atlas3DContextOverlay, Atlas3DHud } from "./Atlas3DHud";
import { memo, useCallback, useEffect, useEffectEvent, useRef, useState } from "react";
import * as THREE from "three";
import type { AtlasBase, WorldClimate, WorldSeaLevel, WorldStyle } from "./presets";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough, type Camera3D, type Vec3,
} from "./atlas3dMath";
import {
  atlasPercentToSphere,
  PLANET_GLOBE_RADIUS,
  renderAtlas3DOverlays,
} from "./atlas3dOverlays";
import {
  applyCameraWheelZoom,
  cameraDelta,
  computeCameraFocusOnPoint,
  createAtlas3DPointerState,
  handleAtlasPointerDown,
  handleAtlasPointerMove,
  handleAtlasPointerUp,
  prefersReducedMotion,
  raycastAtlas3D,
  raycastAtlas3DBody,
  resolveInitialCamera,
  stepDampedCamera,
  stepKeyboardCameraPan,
  type Atlas3DClickInfo,
  type Atlas3DPointerState,
  type ProjectedPinHit,
} from "./atlas3dInput";
import {
  captureAtlas3DSnapshot,
  clearAtlas3DScene,
  createAtlas3DRig,
  rebuildAtlas3DScene,
  type Atlas3DSceneHandles,
  type ThreeRig,
} from "./atlas3dScene";

import type { Atlas3DCanvasProps } from "./Atlas3DHud";
export type {
  Atlas3DCameraSnapshot,
  Atlas3DCanvasProps,
  Atlas3DLabel,
  Atlas3DPin,
  Atlas3DRegion,
  Atlas3DRoute,
} from "./Atlas3DHud";

type Atlas3DGLCanvas = HTMLCanvasElement & {
  __hwCapture3D?: (w?: number, h?: number) => HTMLCanvasElement | null;
};

const CAM_EPS = 1e-4;

const Atlas3DCanvas = memo(function Atlas3DCanvas({
  viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, pins, routes, regions, labels, onSelectPin, onPlacePin3D, onSaveCamera, initialCamera, onReturn2D,
}: Atlas3DCanvasProps) {
  const viewportRef = useRef<HTMLDivElement>(null);
  const glCanvasRef = useRef<HTMLCanvasElement>(null);
  const hudCanvasRef = useRef<HTMLCanvasElement>(null);

  const [exaggeration, setExaggeration] = useState(1.1);
  const [debouncedExaggeration, setDebouncedExaggeration] = useState(1.1);
  const [sunElevation, setSunElevation] = useState(() =>
    typeof initialCamera?.sunEl === "number" && Number.isFinite(initialCamera.sunEl) ? initialCamera.sunEl : 32,
  );
  const [sunAzimuth, setSunAzimuth] = useState(() =>
    typeof initialCamera?.sunAz === "number" && Number.isFinite(initialCamera.sunAz) ? initialCamera.sunAz : 30,
  );
  const currentSunKey = `${preset}:${seed}:${lighting ?? ""}`;
  const [sunOverrideKey, setSunOverrideKey] = useState<string | null>(() =>
    preset === "planet" && (typeof initialCamera?.sunEl === "number" || typeof initialCamera?.sunAz === "number")
      ? currentSunKey
      : null,
  );
  const sunOverride = sunOverrideKey === currentSunKey;
  const [haze, setHaze] = useState(0.32);
  const [controlsOpen, setControlsOpen] = useState(false);
  const [placePinMode, setPlacePinMode] = useState(false);
  const [orbitsPlaying, setOrbitsPlaying] = useState(() => !prefersReducedMotion());
  const [flythroughKey, setFlythroughKey] = useState<string | null>(null);
  const currentFlyKey = preset;
  const flythroughActive = flythroughKey === currentFlyKey;
  const setFlythroughActive = (next: boolean) => setFlythroughKey(next ? currentFlyKey : null);
  const [webglError, setWebglError] = useState<null | "init" | "lost">(null);
  const [rendererEpoch, setRendererEpoch] = useState(0);
  const [sceneEpoch, setSceneEpoch] = useState(0);
  const [hudAngles, setHudAngles] = useState({ pitch: 42, yaw: 329 });

  const hazeRef = useRef(haze);
  const exaggerationRef = useRef(exaggeration);
  const sunElRef = useRef(sunElevation);
  const sunAzRef = useRef(sunAzimuth);
  const onSaveCameraRef = useRef(onSaveCamera);
  hazeRef.current = haze;
  exaggerationRef.current = exaggeration;
  sunElRef.current = sunElevation;
  sunAzRef.current = sunAzimuth;
  onSaveCameraRef.current = onSaveCamera;

  const camRef = useRef<Camera3D>(resolveInitialCamera(preset, initialCamera));
  const targetCamRef = useRef<Camera3D>(resolveInitialCamera(preset, initialCamera));
  const initialPresetRef = useRef<AtlasBase>(preset);
  const pointerStateRef = useRef<Atlas3DPointerState>(createAtlas3DPointerState());
  const contextLostRef = useRef(false);
  const flyStartRef = useRef<number>(0);
  const projectedPinsRef = useRef<ProjectedPinHit[]>([]);
  const handlesRef = useRef<Atlas3DSceneHandles>({ world: null, active: null, hasAnimatedOps: false });
  const simTimeRef = useRef<number>(0);
  const saveTimerRef = useRef<number>(0);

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

  const queueSaveCamera = useCallback(() => {
    if (!onSaveCameraRef.current) return;
    if (saveTimerRef.current) window.clearTimeout(saveTimerRef.current);
    saveTimerRef.current = window.setTimeout(() => {
      saveTimerRef.current = 0;
      const saveFn = onSaveCameraRef.current;
      if (!saveFn) return;
      const t = targetCamRef.current;
      saveFn({
        yaw: Math.round(t.yaw * 10000) / 10000,
        pitch: Math.round(t.pitch * 10000) / 10000,
        dist: Math.round(t.distance * 10000) / 10000,
        sunAz: sunAzRef.current,
        sunEl: sunElRef.current,
      });
    }, 360);
  }, []);

  useEffect(() => () => {
    if (saveTimerRef.current) window.clearTimeout(saveTimerRef.current);
  }, []);

  const syncSceneCameraAndSun = useEffectEvent((tr: ThreeRig, cam: Camera3D, aspect: number, timeSec: number) => {
    const isSpace = preset === "orbital" || preset === "planet";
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
    if (Math.abs(nextFov - lastFovRef.current) > 1e-5 || Math.abs(aspect - lastAspectRef.current) > 1e-5) {
      tr.camera.fov = nextFov;
      tr.camera.aspect = aspect;
      tr.camera.updateProjectionMatrix();
      lastFovRef.current = nextFov;
      lastAspectRef.current = aspect;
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

    handlesRef.current.world?.update(timeSec, exaggerationRef.current);
    handlesRef.current.active?.update?.(timeSec, tr.camera, liveSunDir);
  });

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
    const orbitsActive = preset === "orbital" ? orbitsPlaying : true;
    const isAnimated =
      (preset === "planet" && !prefersReducedMotion()) ||
      (preset === "orbital" && orbitsPlaying) ||
      Boolean(handlesRef.current.hasAnimatedOps && orbitsActive) ||
      (flythroughActive && pins.length >= 2);

    if (flythroughActive && pins.length >= 2) {
      const elapsed = (nowMs - flyStartRef.current) / 1000;
      const duration = Math.max(6, pins.length * 3.5);
      const progress = (elapsed % duration) / duration;
      const waypoints = pins.map((p) => ({
        pos:
          preset === "planet"
            ? atlasPercentToSphere(p.x, p.y, PLANET_GLOBE_RADIUS + 0.02)
            : atlasPercentToWorld(p.x, p.y, samplePinY(p.x, p.y)),
        label: p.name,
      }));
      const flyCam = interpolateFlythrough(waypoints, progress);
      if (flyCam) targetCamRef.current = flyCam;
    }

    const dt = lastFrameMsRef.current > 0
      ? Math.min(0.05, Math.max(0.001, (nowMs - lastFrameMsRef.current) / 1000))
      : 1 / 60;
    lastFrameMsRef.current = nowMs;
    if (orbitsActive) {
      simTimeRef.current += dt;
    }

    const cam = camRef.current;
    const tgt = targetCamRef.current;
    const hasKeyMove = stepKeyboardCameraPan(tgt, heldKeysRef.current, "3d", dt);
    if (hasKeyMove) queueSaveCamera();

    const camMoved = stepDampedCamera(cam, tgt, hasKeyMove ? 0.24 : 0.16, CAM_EPS) || hasKeyMove;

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
      const timeSec = isSpace || handlesRef.current.hasAnimatedOps ? simTimeRef.current : nowMs * 0.001;
      syncSceneCameraAndSun(tr, cam, cssW / cssH, timeSec);

      if (isSpace && tr.bloom) {
        const bScale = tr.gpuQuality.bloomScale;
        tr.bloom.resize(Math.max(2, Math.round(cw * bScale)), Math.max(2, Math.round(ch * bScale)));
        const isSingularity = preset === "orbital" && style === "singularity";
        const baseStrength = isSingularity ? 0.64 : preset === "orbital" ? 0.74 : 0.70;
        tr.bloom.render(tr.scene, tr.camera, {
          threshold: isSingularity ? 0.88 : 0.82,
          bloomStrength: baseStrength * tr.gpuQuality.bloomStrengthMult,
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
        projectedPinsRef.current = renderAtlas3DOverlays({
          hctx,
          cw,
          ch,
          dpr,
          preset,
          camera: tr.camera,
          projVec: projVecRef.current,
          samplePinY,
          pins,
          routes,
          regions,
          labels,
        });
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

  // Shared 3D Capture Contract: synchronous high-res snapshot without permanent preserveDrawingBuffer
  const capture3DSnapshot = useEffectEvent((reqW?: number, reqH?: number): HTMLCanvasElement | null => {
    const tr = threeRef.current;
    const glCanvas = glCanvasRef.current;
    if (!tr || !glCanvas || contextLostRef.current) return null;
    const { cssW, cssH, dpr } = sizeRef.current;
    const isSpace = preset === "orbital" || preset === "planet";
    return captureAtlas3DSnapshot({
      tr,
      glCanvas,
      hudCanvas: hudCanvasRef.current,
      cssW,
      cssH,
      dpr,
      reqW,
      reqH,
      preset,
      style,
      projVec: projVecRef.current,
      samplePinY,
      pins,
      routes,
      regions,
      labels,
      syncCameraAndSun: (aspect) => {
        const timeSec = isSpace || handlesRef.current.hasAnimatedOps ? simTimeRef.current : performance.now() * 0.001;
        syncSceneCameraAndSun(tr, camRef.current, aspect, timeSec);
      },
      restoreLiveViewport: () => {
        lastAspectRef.current = -1;
        scheduleFrame(true);
      },
    });
  });

  useEffect(() => {
    const glCanvas = glCanvasRef.current as Atlas3DGLCanvas | null;
    if (!glCanvas) return;
    glCanvas.__hwCapture3D = (w?: number, h?: number) => capture3DSnapshot(w, h);
    return () => {
      delete glCanvas.__hwCapture3D;
    };
  }, [rendererEpoch]);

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
    if (initialPresetRef.current !== preset) {
      initialPresetRef.current = preset;
      targetCamRef.current = createDefaultCamera(preset);
      scheduleFrame(true);
    }
  }, [preset, scheduleFrame]);

  // 1. Initialize Three.js WebGLRenderer with GPU Quality Tiering & lazy PBR (ZERO synchronous PBR on init!)
  useEffect(() => {
    const canvas = glCanvasRef.current;
    if (!canvas) return;
    const handles = handlesRef.current;

    const created = createAtlas3DRig(canvas);
    if (!created) {
      contextLostRef.current = false;
      queueMicrotask(() => setWebglError("init"));
      return;
    }
    const { rig, initialLost } = created;
    const { renderer, gpuQuality } = rig;
    contextLostRef.current = initialLost;
    queueMicrotask(() => setWebglError(initialLost ? "lost" : null));

    const updateSize = (w: number, h: number) => {
      const nextW = Math.max(0, Math.round(w));
      const nextH = Math.max(0, Math.round(h));
      const nextDpr = Math.min(gpuQuality.maxDpr, window.devicePixelRatio || 1);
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
      cur.pbr?.dispose();
      cur.pbr = null;
      cur.pbrSetting = null;
      cur.renderer.shadowMap.needsUpdate = true;
      lastFovRef.current = -1;
      lastAspectRef.current = -1;
      setWebglError(null);
      setSceneEpoch((n) => n + 1);
      scheduleFrame(true);
    };
    canvas.addEventListener("webglcontextlost", onContextLost);
    canvas.addEventListener("webglcontextrestored", onContextRestored);

    threeRef.current = rig;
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
        threeRef.current.pbr?.dispose();
      }
      renderer.dispose();
      threeRef.current = null;
    };
  }, [rendererEpoch, scheduleFrame]);

  // 2A. Lightweight haze slider update
  useEffect(() => {
    const tr = threeRef.current;
    if (!tr) return;
    if (tr.scene.fog instanceof THREE.FogExp2) {
      tr.scene.fog.density = 0.14 * (0.4 + haze);
    }
    scheduleFrame();
  }, [haze, scheduleFrame]);

  // 2B. Lightweight world exaggeration update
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
  }, [pins, routes, regions, labels, flythroughActive, orbitsPlaying, scheduleFrame]);

  // 2. Rebuild active 3D scene whenever structural inputs change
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
      preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl,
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
  }, [preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, rebuildExaggeration, rendererEpoch, sceneEpoch, scheduleFrame]);

  const onNativeWheel = useEffectEvent((e: WheelEvent) => {
    if (e.deltaY === 0 || contextLostRef.current) return;
    e.preventDefault();
    setFlythroughKey(null);
    applyCameraWheelZoom(targetCamRef.current, e.deltaY, "3d");
    queueSaveCamera();
    scheduleFrame(true);
  });

  useEffect(() => {
    const el = viewportRef.current;
    if (!el) return;
    const handler = (e: WheelEvent) => onNativeWheel(e);
    el.addEventListener("wheel", handler, { passive: false });
    return () => el.removeEventListener("wheel", handler);
  }, []);

  const focusCameraOnPoint = useCallback((worldPoint: Vec3) => {
    setFlythroughKey(null);
    const nextCam = computeCameraFocusOnPoint(targetCamRef.current, preset, worldPoint);
    targetCamRef.current = nextCam;
    if (prefersReducedMotion()) {
      camRef.current = { ...nextCam, target: [...nextCam.target] };
    }
    queueSaveCamera();
    scheduleFrame(true);
  }, [preset, queueSaveCamera, scheduleFrame]);

  const handleSelectPinWithFocus = useCallback((id: number) => {
    onSelectPin(id);
    const pin = pins.find((p) => p.id === id);
    if (pin) {
      const pt = preset === "planet"
        ? atlasPercentToSphere(pin.x, pin.y, PLANET_GLOBE_RADIUS)
        : atlasPercentToWorld(pin.x, pin.y, samplePinY(pin.x, pin.y));
      focusCameraOnPoint(pt);
    }
  }, [onSelectPin, pins, preset, samplePinY, focusCameraOnPoint]);

  const handleSurfaceClick = useCallback((info: Atlas3DClickInfo) => {
    const tr = threeRef.current;
    if (!tr || contextLostRef.current) return;

    if (onPlacePin3D && (placePinMode || info.shiftKey)) {
      const hit = raycastAtlas3D(info.clientX, info.clientY, info.rect, tr.camera, preset, tr.contentRoot);
      if (hit) {
        onPlacePin3D(Math.round(hit.mapX * 10) / 10, Math.round(hit.mapY * 10) / 10);
        scheduleFrame(true);
      }
      return;
    }

    if (preset === "orbital" || preset === "planet") {
      const bodyPos = raycastAtlas3DBody(info.clientX, info.clientY, info.rect, tr.camera, tr.contentRoot);
      if (bodyPos) {
        focusCameraOnPoint(bodyPos);
      }
    }
  }, [onPlacePin3D, placePinMode, preset, focusCameraOnPoint, scheduleFrame]);

  const handleDoubleClick = useCallback((e: React.MouseEvent<HTMLDivElement>) => {
    const tr = threeRef.current;
    if (!tr || contextLostRef.current || webglError) return;
    if ((e.target as HTMLElement | null)?.closest("button, input, .atlas-3d-popover, .atlas-3d-context-overlay")) return;
    const rect = e.currentTarget.getBoundingClientRect();
    const hit = raycastAtlas3D(e.clientX, e.clientY, rect, tr.camera, preset, tr.contentRoot);
    if (!hit) return;
    if (placePinMode && onPlacePin3D) {
      onPlacePin3D(Math.round(hit.mapX * 10) / 10, Math.round(hit.mapY * 10) / 10);
      scheduleFrame(true);
    } else {
      focusCameraOnPoint(hit.worldPoint);
    }
  }, [webglError, preset, placePinMode, onPlacePin3D, focusCameraOnPoint, scheduleFrame]);

  const handleRetryWebgl = useCallback(() => {
    const cur = threeRef.current;
    if (webglError === "lost" && cur) {
      const gl = cur.renderer.getContext();
      if (!gl.isContextLost()) {
        contextLostRef.current = false;
        clearAtlas3DScene(cur, handlesRef.current);
        cur.bloom?.dispose();
        cur.bloom = null;
        cur.pbr?.dispose();
        cur.pbr = null;
        cur.pbrSetting = null;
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

  const activePlacePin = Boolean(onPlacePin3D && placePinMode);

  return (
    <div
      ref={viewportRef}
      className="atlas-3d-viewport"
      style={activePlacePin ? { cursor: "crosshair" } : undefined}
      tabIndex={0}
      aria-label="3D map view"
      onPointerDown={(e) => handleAtlasPointerDown(
        e, pointerStateRef.current, projectedPinsRef.current, handleSelectPinWithFocus, () => setFlythroughKey(null), scheduleFrame, Boolean(webglError), activePlacePin,
      )}
      onPointerMove={(e) => {
        const moved = handleAtlasPointerMove(
          e, pointerStateRef.current, targetCamRef.current, "3d", preset, scheduleFrame,
        );
        if (moved) queueSaveCamera();
      }}
      onPointerUp={(e) => handleAtlasPointerUp(e, pointerStateRef.current, scheduleFrame, handleSurfaceClick)}
      onPointerCancel={(e) => handleAtlasPointerUp(e, pointerStateRef.current, scheduleFrame)}
      onDoubleClick={handleDoubleClick}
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
          canPlacePin={Boolean(onPlacePin3D)}
          placePinActive={activePlacePin}
          onTogglePlacePin={onPlacePin3D ? () => setPlacePinMode((prev) => !prev) : undefined}
          flythroughActive={flythroughActive}
          onToggleFlythrough={() => {
            if (!flythroughActive) flyStartRef.current = performance.now();
            setFlythroughActive(!flythroughActive);
            scheduleFrame(true);
          }}
          orbitsPlaying={orbitsPlaying}
          onToggleOrbits={() => {
            setOrbitsPlaying((prev) => !prev);
            scheduleFrame();
          }}
          controlsOpen={controlsOpen}
          onToggleControls={() => setControlsOpen(!controlsOpen)}
          onResetCamera={() => {
            setFlythroughActive(false);
            targetCamRef.current = createDefaultCamera(preset);
            queueSaveCamera();
            scheduleFrame(true);
          }}
          exaggeration={exaggeration}
          onExaggerationChange={setExaggeration}
          sunElevation={sunElevation}
          onSunElevationChange={(v) => {
            setSunElevation(v);
            if (preset === "planet") setSunOverrideKey(currentSunKey);
            queueSaveCamera();
          }}
          sunAzimuth={sunAzimuth}
          onSunAzimuthChange={(v) => {
            setSunAzimuth(v);
            setSunOverrideKey(currentSunKey);
            queueSaveCamera();
          }}
          haze={haze}
          onHazeChange={setHaze}
        />
      )}
    </div>
  );
});

export default Atlas3DCanvas;

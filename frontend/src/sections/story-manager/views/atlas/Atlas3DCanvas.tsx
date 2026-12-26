import { ATLAS_PIN_COLORS } from "../../../../tokens/palettes/atlas";
import { useCallback, useEffect, useEffectEvent, useRef, useState } from "react";
import * as THREE from "three";
import { color, H, readPalette, W, type Scene } from "./engine";
import { readFeatures, readLayers, type AtlasBase, type CityStyle, type WorldClimate, type WorldSeaLevel, type WorldStyle, type WorldTheme } from "./presets";
import { applySculptOps, hasBlankOp, type SculptOp } from "./worldSculpt";
import { renderBlankBase2D, renderBuilderOps2D } from "./atlasBuilderOps";
import { buildBuilderOpsThree } from "./three/buildThreeBuilderOps";
import { renderWorld } from "./renderWorld";
import { renderCity } from "./renderCity";
import { renderFloorplan } from "./renderFloorplan";
import { renderEnvironment } from "./renderEnvironment";
import { environmentStyleOf, simulateEnvironment } from "./environmentSim";
import type { LightingMood, WorldSetting } from "./mapModel";
import { getCachedHiResWorld, requestHiResWorld } from "./worldWorkerClient";
import { simulateWorld } from "./worldSim";
import { simulateCity } from "./citySim";
import { simulateFloorplan, type FloorplanStyle } from "./floorplanSim";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough, type Camera3D,
} from "./atlas3dMath";
import { createAtlasPbrTextures, type PbrTextureSet } from "./three/atlasPbrTextures";
import { buildThreeWorld, type WorldSceneResult } from "./three/buildThreeWorld";
import { buildThreeCity, type ThreeSceneResult } from "./three/buildThreeCity";
import { buildThreeFloorplan } from "./three/buildThreeFloorplan";
import { buildThreeOrbital } from "./three/buildThreeOrbital";
import { buildThreePlanet } from "./three/buildThreePlanet";
import { buildThreeCave } from "./three/buildThreeCave";
import { buildIllustrated25D } from "./three/buildIllustrated25D";
import { SpaceBloomComposer } from "./three/spaceBloom";

export type Atlas3DPin = {
  id: number;
  name: string;
  x: number; // [0..100]
  y: number; // [0..100]
  selected?: boolean;
};

export type Atlas3DCanvasProps = {
  viewMode: "2.5d" | "3d" | "street";
  preset: AtlasBase;
  seed: string;
  style?: string;
  setting?: WorldSetting;
  lighting?: LightingMood;
  theme?: WorldTheme;
  climate?: WorldClimate;
  seaLevel?: WorldSeaLevel;
  floor?: number;
  layers?: string;
  features?: string;
  sculptOps?: SculptOp[];
  imageUrl?: string;
  pins: Atlas3DPin[];
  onSelectPin: (id: number) => void;
};

export default function Atlas3DCanvas({
  viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, pins, onSelectPin,
}: Atlas3DCanvasProps) {
  const glCanvasRef = useRef<HTMLCanvasElement>(null);
  const hudCanvasRef = useRef<HTMLCanvasElement>(null);

  const [exaggeration, setExaggeration] = useState(1.1);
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
  const [webglError, setWebglError] = useState(false);
  const [hudAngles, setHudAngles] = useState({ pitch: 42, yaw: 329 });

  const camRef = useRef<Camera3D>(createDefaultCamera(viewMode, preset));
  const targetCamRef = useRef<Camera3D>(createDefaultCamera(viewMode, preset));
  const dragRef = useRef<{ mode: "orbit" | "pan"; x: number; y: number } | null>(null);
  const flyStartRef = useRef<number>(0);
  const projectedPinsRef = useRef<Array<{ id: number; x: number; y: number; r: number }>>([]);
  const worldResultRef = useRef<WorldSceneResult | null>(null);
  const activeSceneRef = useRef<ThreeSceneResult | null>(null);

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

  useEffect(() => {
    const clearKeys = () => heldKeysRef.current.clear();
    window.addEventListener("blur", clearKeys);
    return () => window.removeEventListener("blur", clearKeys);
  }, []);

  useEffect(() => {
    targetCamRef.current = createDefaultCamera(viewMode, preset);
  }, [viewMode, preset]);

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

  // 1. Initialize Three.js WebGLRenderer, PCFSoftShadowMap, ACES Filmic & PBR textures once
  useEffect(() => {
    const canvas = glCanvasRef.current;
    if (!canvas) return;

    let renderer: THREE.WebGLRenderer;
    try {
      renderer = new THREE.WebGLRenderer({
        canvas,
        antialias: true,
        alpha: false,
        preserveDrawingBuffer: true,
        powerPreference: "high-performance",
      });
    } catch {
      queueMicrotask(() => setWebglError(true));
      return;
    }

    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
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

    threeRef.current = { renderer, scene, camera, sunLight, hemiLight, pbr, contentRoot, bloom: null };

    return () => {
      if (worldResultRef.current) { worldResultRef.current.dispose(); worldResultRef.current = null; }
      if (activeSceneRef.current) { activeSceneRef.current.dispose(); activeSceneRef.current = null; }
      threeRef.current?.bloom?.dispose();
      pbr.dispose();
      renderer.dispose();
      threeRef.current = null;
    };
  }, []);

  // 2. Rebuild active 3D scene whenever preset/seed/style/floor/sculptOps change
  useEffect(() => {
    const tr = threeRef.current;
    const hostCanvas = glCanvasRef.current;
    if (!tr || !hostCanvas) return;

    let cancelled = false;
    const clearCurrent = () => {
      while (tr.contentRoot.children.length > 0) {
        tr.contentRoot.remove(tr.contentRoot.children[0]);
      }
      if (worldResultRef.current) { worldResultRef.current.dispose(); worldResultRef.current = null; }
      if (activeSceneRef.current) { activeSceneRef.current.dispose(); activeSceneRef.current = null; }
    };

    const rebuild = () => {
      if (cancelled || !threeRef.current) return;
      clearCurrent();

      const isWorld = preset === "world";
      const isOrbital = preset === "orbital";
      const isPlanet = preset === "planet";
      const isSpace = isOrbital || isPlanet;
      if (!isSpace && tr.bloom) {
        tr.bloom.dispose();
        tr.bloom = null;
      }
      const bgHex = isSpace ? 0x03050a : isWorld ? 0x111d28 : 0x161210;
      tr.scene.background = new THREE.Color(bgHex);
      tr.scene.fog = isSpace ? null : new THREE.FogExp2(bgHex, 0.14 * (0.4 + haze));
      tr.sunLight.visible = !isOrbital;
      tr.sunLight.intensity = isPlanet ? 3.2 : preset === "city" ? 2.25 : 1.95;
      tr.hemiLight.intensity = isSpace ? 0.12 : preset === "city" ? 1.12 : preset === "floorplan" ? 0.64 : 0.84;

      if (isOrbital) {
        const res = buildThreeOrbital(seed, style, exaggeration);
        if (sculptOps?.length) {
          const userBuilt = buildBuilderOpsThree(preset, sculptOps, tr.pbr);
          res.group.add(userBuilt.group);
          const origDispose = res.dispose;
          res.dispose = () => { origDispose(); userBuilt.dispose(); };
        }
        activeSceneRef.current = res;
        tr.contentRoot.add(res.group);
        return;
      }

      if (isPlanet) {
        const res = buildThreePlanet(seed, style, setting, lighting);
        if (sculptOps?.length) {
          const userBuilt = buildBuilderOpsThree(preset, sculptOps, tr.pbr);
          res.group.add(userBuilt.group);
          const origDispose = res.dispose;
          res.dispose = () => { origDispose(); userBuilt.dispose(); };
        }
        activeSceneRef.current = res;
        tr.contentRoot.add(res.group);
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
      const is25D = viewMode === "2.5d";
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
        const ws = (style || "continents") as WorldStyle;
        const wc = (climate || "temperate") as WorldClimate;
        const wsl = (seaLevel || "balanced") as WorldSeaLevel;
        const cached = getCachedHiResWorld(seed, ws, wc, wsl);
        renderWorld(scene2d, cached);
        renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        const baseSim = cached ?? simulateWorld(seed, ws, 320, 200, W, H, wc, wsl);
        const finalSim = sculptOps?.length ? applySculptOps(baseSim, sculptOps) : baseSim;
        const wr = buildThreeWorld(finalSim, off, seed, exaggeration, sculptOps);
        if (sculptOps?.length) {
          const sampleWorldY = (u: number, v: number) => {
            const col = Math.min(wr.cols - 1, Math.max(0, Math.round(u * (wr.cols - 1))));
            const row = Math.min(wr.rows - 1, Math.max(0, Math.round(v * (wr.rows - 1))));
            const h = Math.max(0, wr.heights[row * wr.cols + col] ?? 0);
            const coastalEase = Math.min(1, h / 0.055);
            return coastalEase * Math.pow(h, 1.12) * 0.14 * exaggeration;
          };
          const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleWorldY);
          wr.group.add(extra.group);
          const origDispose = wr.dispose;
          wr.dispose = () => { origDispose(); extra.dispose(); };
        }
        worldResultRef.current = wr;
        tr.contentRoot.add(wr.group);
      } else if (preset === "city") {
        const isBlank = hasBlankOp(sculptOps);
        if (isBlank) {
          renderBlankBase2D(ctx, preset);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        } else {
          renderCity(scene2d);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        }
        const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
        const sampleFlat = () => 0;
        if (isBlank) {
          const ground = buildBlankGroundPlane(off);
          const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
          const root = new THREE.Group();
          root.add(ground.mesh, extra.group);
          activeSceneRef.current = { group: root, dispose: () => { ground.dispose(); extra.dispose(); } };
          tr.contentRoot.add(root);
        } else if (is25D) {
          const res = buildIllustrated25D({
            preset: "city",
            illustratedCanvas: off,
            setting,
            lighting,
            exaggeration,
            citySim: sim,
          });
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        } else {
          const res = buildThreeCity(sim, off, tr.pbr, exaggeration, sculptOps);
          if (sculptOps?.length) {
            const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
            res.group.add(extra.group);
            const orig = res.dispose;
            res.dispose = () => { orig(); extra.dispose(); };
          }
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        }
      } else if (preset === "floorplan") {
        const isBlank = hasBlankOp(sculptOps);
        if (isBlank) {
          renderBlankBase2D(ctx, preset);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        } else {
          renderFloorplan(scene2d);
          renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        }
        const layout = simulateFloorplan(seed, (style || "tavern") as FloorplanStyle, floor ?? 0);
        const sampleFlat = () => 0;
        if (isBlank) {
          const ground = buildBlankGroundPlane(off);
          const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
          const root = new THREE.Group();
          root.add(ground.mesh, extra.group);
          activeSceneRef.current = { group: root, dispose: () => { ground.dispose(); extra.dispose(); } };
          tr.contentRoot.add(root);
        } else if (is25D) {
          const res = buildIllustrated25D({
            preset: "floorplan",
            illustratedCanvas: off,
            setting,
            lighting,
            exaggeration,
            fpLayout: layout,
          });
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        } else {
          const res = buildThreeFloorplan(layout, off, tr.pbr, exaggeration, sculptOps);
          if (sculptOps?.length) {
            const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
            res.group.add(extra.group);
            const orig = res.dispose;
            res.dispose = () => { orig(); extra.dispose(); };
          }
          activeSceneRef.current = res;
          tr.contentRoot.add(res.group);
        }
      } else if (preset === "dungeon") {
        const envStyle = environmentStyleOf(style);
        const envSim = simulateEnvironment(seed, envStyle, setting ?? "fantasy", false);
        if (hasBlankOp(sculptOps)) {
          renderBlankBase2D(ctx, preset);
        } else {
          renderEnvironment(scene2d);
        }
        renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
        const res = is25D
          ? buildIllustrated25D({
              preset: "dungeon",
              illustratedCanvas: off,
              setting,
              lighting,
              exaggeration,
              envSim,
            })
          : buildThreeCave(seed, off, tr.pbr, exaggeration);
        if (sculptOps?.length) {
          const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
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
          };
          img.src = imageUrl;
        }
      }
    };

    rebuild();
    if (preset === "world") {
      const ws = (style || "continents") as WorldStyle;
      const wc = (climate || "temperate") as WorldClimate;
      const wsl = (seaLevel || "balanced") as WorldSeaLevel;
      if (!getCachedHiResWorld(seed, ws, wc, wsl)) {
        void requestHiResWorld(seed, ws, wc, wsl).then((sim) => {
          if (!cancelled && sim) rebuild();
        });
      }
    }

    return () => { cancelled = true; };
  }, [viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, exaggeration, haze]);

  // 3. Main 60fps Three.js + aligned 2D Pin/Arc HUD render loop
  const renderFrame = useEffectEvent((nowMs: number) => {
    const tr = threeRef.current;
    const glCanvas = glCanvasRef.current;
    const hudCanvas = hudCanvasRef.current;
    if (!tr || !glCanvas || !hudCanvas) return;

    const dpr = Math.min(1.5, window.devicePixelRatio || 1);
    const cssW = Math.max(1, glCanvas.clientWidth);
    const cssH = Math.max(1, glCanvas.clientHeight);
    const cw = Math.round(cssW * dpr);
    const ch = Math.round(cssH * dpr);

    if (hudCanvas.width !== cw || hudCanvas.height !== ch) {
      tr.renderer.setPixelRatio(dpr);
      tr.renderer.setSize(cssW, cssH, false);
      hudCanvas.width = cw;
      hudCanvas.height = ch;
    }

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

    const dt = lastFrameMsRef.current > 0 ? Math.min(0.05, Math.max(0.001, (nowMs - lastFrameMsRef.current) / 1000)) : 1 / 60;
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

    const damp = hasKeyMove ? 0.24 : 0.16;
    cam.target[0] += (tgt.target[0] - cam.target[0]) * damp;
    cam.target[1] += (tgt.target[1] - cam.target[1]) * damp;
    cam.target[2] += (tgt.target[2] - cam.target[2]) * damp;
    cam.yaw += (tgt.yaw - cam.yaw) * damp;
    cam.pitch += (tgt.pitch - cam.pitch) * damp;
    cam.distance += (tgt.distance - cam.distance) * damp;
    cam.fov += (tgt.fov - cam.fov) * damp;

    const eye = cameraPosition(cam);
    if (preset === "world") {
      const eyeU = (eye[0] / 2.0 + 0.5) * 100;
      const eyeV = (eye[2] / 1.25 + 0.5) * 100;
      const groundY = samplePinY(eyeU, eyeV);
      if (eye[1] < groundY + 0.085) eye[1] = groundY + 0.085;
    } else if (preset !== "orbital" && preset !== "planet" && eye[1] < 0.045) {
      eye[1] = 0.045;
    }

    tr.camera.fov = (cam.fov * 180) / Math.PI;
    tr.camera.aspect = cssW / cssH;
    tr.camera.position.set(eye[0], eye[1], eye[2]);
    tr.camera.lookAt(cam.target[0], cam.target[1], cam.target[2]);
    tr.camera.updateProjectionMatrix();
    tr.camera.updateMatrixWorld();

    // Update directional sun position & animated scene elements
    const sunRad = (sunElevation * Math.PI) / 180;
    const azRad = (sunAzimuth * Math.PI) / 180;
    const isSpace = preset === "orbital" || preset === "planet";
    let liveSunDir: THREE.Vector3 | undefined;
    if (preset === "planet" && sunOverride) {
      liveSunDir = new THREE.Vector3(
        Math.cos(sunRad) * Math.cos(azRad),
        Math.sin(sunRad) * 0.72,
        Math.cos(sunRad) * Math.sin(azRad),
      ).normalize();
      tr.sunLight.position.copy(liveSunDir).multiplyScalar(5.0);
    } else {
      tr.sunLight.position.set(Math.cos(sunRad) * 2.2, Math.sin(sunRad) * 2.4 + 0.4, -Math.cos(sunRad) * 1.6);
    }
    const timeSec = nowMs * 0.001;
    worldResultRef.current?.update(timeSec, exaggeration);
    activeSceneRef.current?.update?.(timeSec, tr.camera, liveSunDir);

    if (isSpace) {
      if (!tr.bloom) {
        tr.bloom = new SpaceBloomComposer(tr.renderer, cw, ch);
      } else {
        tr.bloom.resize(cw, ch);
      }
      const isSingularity = preset === "orbital" && style === "singularity";
      tr.bloom.render(tr.scene, tr.camera, {
        threshold: isSingularity ? 0.88 : 0.82,
        bloomStrength: isSingularity ? 0.64 : preset === "orbital" ? 0.74 : 0.70,
        exposure: 1.05,
      });
    } else {
      tr.renderer.render(tr.scene, tr.camera);
    }

    // Aligned 2D Pin & Story Journey Arc HUD Overlay
    const hctx = hudCanvas.getContext("2d");
    if (hctx) {
      hctx.clearRect(0, 0, cw, ch);
      const v3 = new THREE.Vector3();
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
  });

  useEffect(() => {
    let raf = 0;
    let tick = 0;
    const loop = (now: number) => {
      const host = glCanvasRef.current;
      if (!document.hidden && host && host.offsetParent !== null) {
        renderFrame(now);
        tick++;
        if (tick % 12 === 0) {
          const p = Math.round((camRef.current.pitch * 180) / Math.PI);
          const y = ((Math.round((camRef.current.yaw * 180) / Math.PI) % 360) + 360) % 360;
          setHudAngles((prev) => (prev.pitch === p && prev.yaw === y ? prev : { pitch: p, yaw: y }));
        }
      }
      raf = requestAnimationFrame(loop);
    };
    raf = requestAnimationFrame(loop);
    return () => cancelAnimationFrame(raf);
  }, []);

  const onPointerDown = (e: React.PointerEvent<HTMLDivElement>) => {
    const rect = e.currentTarget.getBoundingClientRect();
    const lx = e.clientX - rect.left;
    const ly = e.clientY - rect.top;
    const hit = projectedPinsRef.current.find((p) => Math.hypot(p.x - lx, p.y - ly) <= p.r);
    if (hit) { onSelectPin(hit.id); return; }
    setFlythroughActive(false);
    e.currentTarget.setPointerCapture(e.pointerId);
    dragRef.current = { mode: e.button === 2 || e.shiftKey ? "pan" : "orbit", x: e.clientX, y: e.clientY };
  };

  const onPointerMove = (e: React.PointerEvent<HTMLDivElement>) => {
    if (!dragRef.current) return;
    const dx = e.clientX - dragRef.current.x;
    const dy = e.clientY - dragRef.current.y;
    dragRef.current.x = e.clientX;
    dragRef.current.y = e.clientY;
    const tgt = targetCamRef.current;
    if (dragRef.current.mode === "orbit") {
      tgt.yaw -= dx * 0.0065;
      const minPitch = viewMode === "street" ? 0.06 : 0.22;
      const maxPitch = viewMode === "street" ? 0.55 : 1.42;
      tgt.pitch = Math.max(minPitch, Math.min(maxPitch, tgt.pitch + dy * 0.0055));
    } else {
      const panScale = tgt.distance * 0.0014;
      const cosY = Math.cos(tgt.yaw);
      const sinY = Math.sin(tgt.yaw);
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - (dx * cosY + dy * sinY) * panScale));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + (dx * sinY - dy * cosY) * panScale));
    }
  };

  const onPointerUp = (e: React.PointerEvent<HTMLDivElement>) => {
    if (dragRef.current) {
      try { e.currentTarget.releasePointerCapture(e.pointerId); } catch { /* noop */ }
      dragRef.current = null;
    }
  };

  const onWheel = (e: React.WheelEvent<HTMLDivElement>) => {
    e.preventDefault();
    setFlythroughActive(false);
    const tgt = targetCamRef.current;
    const minDist = viewMode === "street" ? 0.14 : 0.65;
    const maxDist = viewMode === "street" ? 0.95 : 3.4;
    tgt.distance = Math.max(minDist, Math.min(maxDist, tgt.distance * (1 + Math.sign(e.deltaY) * 0.10)));
  };

  const onKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
    const k = e.key.toLowerCase();
    if (k === "w" || k === "a" || k === "s" || k === "d" || k === "arrowup" || k === "arrowdown" || k === "arrowleft" || k === "arrowright") {
      e.preventDefault();
      setFlythroughActive(false);
      heldKeysRef.current.add(k);
    }
  };

  const onKeyUp = (e: React.KeyboardEvent<HTMLDivElement>) => {
    heldKeysRef.current.delete(e.key.toLowerCase());
  };

  const onBlur = () => {
    heldKeysRef.current.clear();
  };

  if (webglError) {
    return (
      <div className="atlas-3d-fallback">
        <p>3D WebGL view is unavailable in this browser context.</p>
      </div>
    );
  }

  return (
    <div
      className="atlas-3d-viewport"
      tabIndex={0}
      aria-label={viewMode === "street" ? "Street 3D map view" : "3D map view"}
      onPointerDown={onPointerDown}
      onPointerMove={onPointerMove}
      onPointerUp={onPointerUp}
      onPointerCancel={onPointerUp}
      onWheel={onWheel}
      onKeyDown={onKeyDown}
      onKeyUp={onKeyUp}
      onBlur={onBlur}
      onContextMenu={(e) => e.preventDefault()}
    >
      <canvas ref={glCanvasRef} className="atlas-3d-gl" />
      <canvas ref={hudCanvasRef} className="atlas-3d-hud" />

      <div className="atlas-3d-bottom-left">
        <strong>{viewMode === "street" ? "Street" : viewMode === "2.5d" ? "2.5D" : "3D"}</strong>
        <span>Pitch {hudAngles.pitch}°</span>
        <span>Azimuth {hudAngles.yaw}°</span>
      </div>

      <div className="atlas-3d-bottom-right">
        {pins.length >= 2 ? (
          <button
            type="button"
            className={`btn sm${flythroughActive ? " pri" : ""}`}
            aria-pressed={flythroughActive}
            onClick={(e) => {
              e.stopPropagation();
              if (!flythroughActive) flyStartRef.current = performance.now();
              setFlythroughActive(!flythroughActive);
            }}
          >
            {flythroughActive ? "Stop Flythrough" : "Flythrough"}
          </button>
        ) : null}
        <button
          type="button"
          className={`btn sm${controlsOpen ? " pri" : ""}`}
          aria-pressed={controlsOpen}
          onClick={(e) => {
            e.stopPropagation();
            setControlsOpen(!controlsOpen);
          }}
        >
          Lighting
        </button>
        <button
          type="button"
          className="btn sm"
          onClick={(e) => {
            e.stopPropagation();
            setFlythroughActive(false);
            targetCamRef.current = createDefaultCamera(viewMode, preset);
          }}
        >
          Reset
        </button>
      </div>

      {controlsOpen ? (
        <div
          className="atlas-3d-popover"
          role="dialog"
          aria-label="3D Camera and Lighting"
          onPointerDown={(e) => e.stopPropagation()}
        >
          <label className="atlas-3d-slider">
            <span>{preset === "world" ? "Vertical Relief" : "Extrusion Height"}</span>
            <strong>{exaggeration.toFixed(1)}×</strong>
            <input
              type="range"
              min={6}
              max={24}
              value={Math.round(exaggeration * 10)}
              onChange={(e) => setExaggeration(Number(e.target.value) / 10)}
            />
          </label>
          <label className="atlas-3d-slider">
            <span>Sun Elevation</span>
            <strong>{sunElevation}°</strong>
            <input
              type="range"
              min={preset === "planet" ? -45 : 12}
              max={75}
              value={sunElevation}
              onChange={(e) => {
                setSunElevation(Number(e.target.value));
                if (preset === "planet") setSunOverrideKey(currentSunKey);
              }}
            />
          </label>
          {preset === "planet" ? (
            <label className="atlas-3d-slider">
              <span>Sun Azimuth</span>
              <strong>{sunAzimuth}°</strong>
              <input
                type="range"
                min={-180}
                max={180}
                value={sunAzimuth}
                onChange={(e) => {
                  setSunAzimuth(Number(e.target.value));
                  setSunOverrideKey(currentSunKey);
                }}
              />
            </label>
          ) : null}
          <label className="atlas-3d-slider">
            <span>Atmospheric Haze</span>
            <strong>{Math.round(haze * 100)}%</strong>
            <input
              type="range"
              min={0}
              max={100}
              value={Math.round(haze * 100)}
              onChange={(e) => setHaze(Number(e.target.value) / 100)}
            />
          </label>
        </div>
      ) : null}
    </div>
  );
}

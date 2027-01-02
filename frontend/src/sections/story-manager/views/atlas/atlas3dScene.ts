import * as THREE from "three";
import { color, H, readPalette, W, type Scene } from "./engine";
import {
  readFeatures,
  readLayers,
  type AtlasBase,
  type CityStyle,
  type WorldClimate,
  type WorldSeaLevel,
  type WorldStyle,
  type WorldTheme,
} from "./presets";
import type { LightingMood, WorldSetting } from "./mapModel";
import { hasBlankOp, type SculptOp } from "./worldSculpt";
import type { FloorplanStyle } from "./floorplanSim";
import {
  createAtlasPbrTextures,
  normalizePbrGenre,
  type PbrGenre,
  type PbrTextureSet,
} from "./three/atlasPbrTextures";
import type { WorldSceneResult } from "./three/buildThreeWorld";
import type { ThreeSceneResult } from "./three/buildThreeCity";
import type { SpaceBloomComposer } from "./three/spaceBloom";
import type { Atlas3DLabel, Atlas3DPin, Atlas3DRegion, Atlas3DRoute } from "./Atlas3DHud";
import { renderAtlas3DOverlays } from "./atlas3dOverlays";

export type GpuQualityTier = "low" | "medium" | "high";

export type GpuQualityProfile = {
  tier: GpuQualityTier;
  shadowMapSize: number;
  maxDpr: number;
  antialias: boolean;
  bloomScale: number;
  bloomStrengthMult: number;
  anisotropy: number;
  cityDetailScale: number;
};

export type GpuDetectionInput = {
  isMobileViewport?: boolean;
  hardwareConcurrency?: number;
  maxTextureSize?: number;
  devicePixelRatio?: number;
};

export const GPU_QUALITY_PROFILES: Record<GpuQualityTier, GpuQualityProfile> = {
  low: {
    tier: "low",
    shadowMapSize: 1024,
    maxDpr: 1.25,
    antialias: false,
    bloomScale: 0.55,
    bloomStrengthMult: 0.78,
    anisotropy: 1,
    cityDetailScale: 0.65,
  },
  medium: {
    tier: "medium",
    shadowMapSize: 1536,
    maxDpr: 1.5,
    antialias: true,
    bloomScale: 0.85,
    bloomStrengthMult: 0.92,
    anisotropy: 2,
    cityDetailScale: 0.85,
  },
  high: {
    tier: "high",
    shadowMapSize: 2048,
    maxDpr: 2.0,
    antialias: true,
    bloomScale: 1.0,
    bloomStrengthMult: 1.0,
    anisotropy: 4,
    cityDetailScale: 1.0,
  },
};

export function detectGpuQualityTier(input?: GpuDetectionInput): GpuQualityTier {
  const isMobileViewport =
    input?.isMobileViewport ??
    (typeof window !== "undefined" &&
      (Boolean(window.matchMedia?.("(pointer: coarse)").matches) ||
        Math.min(window.innerWidth || 1024, window.innerHeight || 768) <= 768));

  const hardwareConcurrency =
    input?.hardwareConcurrency ??
    (typeof navigator !== "undefined" && typeof navigator.hardwareConcurrency === "number"
      ? navigator.hardwareConcurrency
      : 4);

  const maxTextureSize = input?.maxTextureSize;
  const devicePixelRatio =
    input?.devicePixelRatio ??
    (typeof window !== "undefined" ? window.devicePixelRatio || 1 : 1);

  if (typeof maxTextureSize === "number" && Number.isFinite(maxTextureSize) && maxTextureSize <= 4096) {
    return "low";
  }
  if (hardwareConcurrency <= 2) {
    return "low";
  }
  if (isMobileViewport) {
    if (hardwareConcurrency >= 8 && (maxTextureSize ?? 8192) >= 8192 && devicePixelRatio <= 2.5) {
      return "medium";
    }
    return "low";
  }
  if (hardwareConcurrency >= 6 && (maxTextureSize ?? 8192) >= 8192) {
    return "high";
  }
  if (hardwareConcurrency >= 4 && (maxTextureSize ?? 8192) > 4096) {
    return "medium";
  }
  return "low";
}

export function getGpuQualityProfile(tier: GpuQualityTier): GpuQualityProfile {
  return GPU_QUALITY_PROFILES[tier];
}

/** Initialize Three.js WebGLRenderer, lighting rig, and GPU quality profile with lazy PBR (null until needed). */
export function createAtlas3DRig(canvas: HTMLCanvasElement): { rig: ThreeRig; initialLost: boolean } | null {
  const initialProfile = getGpuQualityProfile(detectGpuQualityTier());
  let renderer: THREE.WebGLRenderer;
  try {
    renderer = new THREE.WebGLRenderer({
      canvas,
      antialias: initialProfile.antialias,
      alpha: false,
      powerPreference: "high-performance",
    });
  } catch {
    return null;
  }

  const gl = renderer.getContext();
  const initialLost = gl.isContextLost();
  const maxTexParam = !initialLost ? (gl.getParameter(gl.MAX_TEXTURE_SIZE) as number) : undefined;
  const gpuQuality = getGpuQualityProfile(detectGpuQualityTier({ maxTextureSize: maxTexParam }));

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
  sunLight.shadow.mapSize.set(gpuQuality.shadowMapSize, gpuQuality.shadowMapSize);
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

  return {
    initialLost,
    rig: {
      renderer,
      scene,
      camera,
      sunLight,
      hemiLight,
      pbr: null,
      pbrSetting: null,
      gpuQuality,
      contentRoot,
      bloom: null,
    },
  };
}

export type ThreeRig = {
  renderer: THREE.WebGLRenderer;
  scene: THREE.Scene;
  camera: THREE.PerspectiveCamera;
  sunLight: THREE.DirectionalLight;
  hemiLight: THREE.HemisphereLight;
  pbr: PbrTextureSet | null;
  pbrSetting: PbrGenre | null;
  gpuQuality: GpuQualityProfile;
  contentRoot: THREE.Group;
  bloom: SpaceBloomComposer | null;
};

export type Atlas3DSceneHandles = {
  world: WorldSceneResult | null;
  active: ThreeSceneResult | null;
  hasAnimatedOps?: boolean;
};

export type Atlas3DSceneBuildParams = {
  tr: ThreeRig;
  hostCanvas: HTMLCanvasElement;
  handles: Atlas3DSceneHandles;
  isCancelled: () => boolean;
  getSize: () => { cssW: number; cssH: number; dpr: number };
  getExaggeration: () => number;
  getHaze: () => number;
  scheduleFrame: (markHud?: boolean) => void;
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
};

/** Lazily create or swap setting-specific PBR textures only when a non-space scene (or builder ops) needs them. */
export function ensureAtlasPbrTextures(tr: ThreeRig, setting?: WorldSetting): PbrTextureSet {
  const genre = normalizePbrGenre(setting);
  if (tr.pbr && tr.pbrSetting === genre) {
    return tr.pbr;
  }
  if (tr.pbr) {
    tr.pbr.dispose();
  }
  const next = createAtlasPbrTextures(genre, tr.gpuQuality.anisotropy);
  tr.pbr = next;
  tr.pbrSetting = genre;
  return next;
}

export function clearAtlas3DScene(tr: ThreeRig, handles: Atlas3DSceneHandles): void {
  while (tr.contentRoot.children.length > 0) {
    tr.contentRoot.remove(tr.contentRoot.children[0]);
  }
  if (handles.world) {
    handles.world.dispose();
    handles.world = null;
  }
  if (handles.active) {
    handles.active.dispose();
    handles.active = null;
  }
  handles.hasAnimatedOps = false;
}

function buildBlankGroundPlane(albedoCanvas: HTMLCanvasElement, anisotropy = 4): { mesh: THREE.Mesh; dispose: () => void } {
  const tex = new THREE.CanvasTexture(albedoCanvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.anisotropy = anisotropy;
  const geo = new THREE.PlaneGeometry(2.0, 1.25);
  geo.rotateX(-Math.PI / 2);
  const mat = new THREE.MeshStandardMaterial({ map: tex, roughness: 0.92, metalness: 0.02 });
  const mesh = new THREE.Mesh(geo, mat);
  mesh.position.y = 0;
  mesh.receiveShadow = true;
  return { mesh, dispose: () => { geo.dispose(); mat.dispose(); tex.dispose(); } };
}

export async function rebuildAtlas3DScene(params: Atlas3DSceneBuildParams): Promise<void> {
  const {
    tr, hostCanvas, handles, isCancelled, getSize, getExaggeration, getHaze, scheduleFrame,
    preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl,
  } = params;
  if (isCancelled()) return;
  clearAtlas3DScene(tr, handles);

  const isWorld = preset === "world";
  const isOrbital = preset === "orbital";
  const isPlanet = preset === "planet";
  const isSpace = isOrbital || isPlanet;
  const curExag = getExaggeration();
  const curHaze = getHaze();

  tr.renderer.shadowMap.enabled = !isSpace;
  if (!isSpace && tr.bloom) {
    tr.bloom.dispose();
    tr.bloom = null;
  }
  if (isSpace && !tr.bloom) {
    const { SpaceBloomComposer } = await import("./three/spaceBloom");
    if (isCancelled()) return;
    const { cssW, cssH, dpr } = getSize();
    const scale = tr.gpuQuality.bloomScale;
    tr.bloom = new SpaceBloomComposer(
      tr.renderer,
      Math.max(1, Math.round(cssW * dpr * scale)),
      Math.max(1, Math.round(cssH * dpr * scale)),
    );
  }

  const bgHex = isSpace ? 0x03050a : isWorld ? 0x111d28 : 0x161210;
  tr.scene.background = new THREE.Color(bgHex);
  tr.scene.fog = isSpace ? null : new THREE.FogExp2(bgHex, 0.14 * (0.4 + curHaze));
  tr.sunLight.visible = !isOrbital;
  tr.sunLight.intensity = isPlanet ? 3.2 : preset === "city" ? 2.25 : 1.95;
  tr.hemiLight.intensity = isSpace ? 0.12 : preset === "city" ? 1.12 : preset === "floorplan" ? 0.64 : 0.84;

  // Space presets: ZERO synchronous PBR Canvas2D texture generation unless author placed builder ops!
  if (isOrbital) {
    const [{ buildThreeOrbital }, builderOpsMod] = await Promise.all([
      import("./three/buildThreeOrbital"),
      sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
    ]);
    if (isCancelled()) return;
    const res = buildThreeOrbital(seed, style, curExag, tr.renderer);
    if (res.background) tr.scene.background = res.background;
    if (sculptOps?.length && builderOpsMod) {
      const pbr = ensureAtlasPbrTextures(tr, setting);
      const userBuilt = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, pbr);
      res.group.add(userBuilt.group);
      const origUpdate = res.update;
      res.update = (timeSec, camera, sunDir) => {
        origUpdate?.(timeSec, camera, sunDir);
        userBuilt.update(timeSec);
      };
      const origDispose = res.dispose;
      res.dispose = () => { origDispose(); userBuilt.dispose(); };
      handles.hasAnimatedOps = userBuilt.hasAnimated;
    }
    handles.active = res;
    tr.contentRoot.add(res.group);
    scheduleFrame(true);
    return;
  }

  if (isPlanet) {
    const [{ buildThreePlanet }, builderOpsMod] = await Promise.all([
      import("./three/buildThreePlanet"),
      sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
    ]);
    if (isCancelled()) return;
    const res = buildThreePlanet(seed, style, setting, lighting, tr.renderer);
    if (res.background) tr.scene.background = res.background;
    if (sculptOps?.length && builderOpsMod) {
      const pbr = ensureAtlasPbrTextures(tr, setting);
      const userBuilt = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, pbr);
      res.group.add(userBuilt.group);
      const origUpdate = res.update;
      res.update = (timeSec, camera, sunDir) => {
        origUpdate?.(timeSec, camera, sunDir);
        userBuilt.update(timeSec);
      };
      const origDispose = res.dispose;
      res.dispose = () => { origDispose(); userBuilt.dispose(); };
      handles.hasAnimatedOps = userBuilt.hasAnimated;
    }
    handles.active = res;
    tr.contentRoot.add(res.group);
    scheduleFrame(true);
    return;
  }

  const isBlank = hasBlankOp(sculptOps);

  // Skip creating & rendering full 2D canvas when native 3D city ignores it
  if (preset === "city" && !isBlank) {
    const [{ simulateCity }, { buildThreeCity }, builderOpsMod] = await Promise.all([
      import("./citySim"),
      import("./three/buildThreeCity"),
      sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
    ]);
    if (isCancelled()) return;
    const pbr = ensureAtlasPbrTextures(tr, setting);
    const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
    const dummyCanvas = document.createElement("canvas");
    const res = buildThreeCity(
      sim,
      dummyCanvas,
      pbr,
      curExag,
      sculptOps,
      setting,
      tr.gpuQuality.cityDetailScale,
    );
    if (sculptOps?.length && builderOpsMod) {
      const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, pbr, () => 0);
      res.group.add(extra.group);
      const origUpdate = res.update;
      res.update = (timeSec, camera, sunDir) => {
        origUpdate?.(timeSec, camera, sunDir);
        extra.update(timeSec);
      };
      const orig = res.dispose;
      res.dispose = () => { orig(); extra.dispose(); };
      handles.hasAnimatedOps = extra.hasAnimated;
    }
    handles.active = res;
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
    albedo3D: true,
    interactive: preset === "world" || preset === "floorplan",
  };
  ctx.fillStyle = color(palette.ground);
  ctx.fillRect(0, 0, W, H);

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
    if (isCancelled()) return;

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
      const pbr = ensureAtlasPbrTextures(tr, setting);
      const initialExag = getExaggeration();
      const extra = builderOpsMod.buildBuilderOpsThree(
        preset,
        sculptOps,
        pbr,
        (u, v) => wr.sampleHeight(u, v, initialExag),
      );
      wr.group.add(extra.group);
      wr.onExaggerationChange((nextExag) => {
        extra.syncGroundY((u, v) => wr.sampleHeight(u, v, nextExag));
      });
      const origUpdate = wr.update;
      wr.update = (timeSec, nextExag) => {
        origUpdate(timeSec, nextExag);
        extra.update(timeSec);
      };
      const origDispose = wr.dispose;
      wr.dispose = () => { origDispose(); extra.dispose(); };
      handles.hasAnimatedOps = extra.hasAnimated;
    }
    handles.world = wr;
    tr.contentRoot.add(wr.group);
  } else if (preset === "city") {
    // Only reached when isBlank is true
    const [{ renderBlankBase2D, renderBuilderOps2D }, { buildBuilderOpsThree }] = await Promise.all([
      import("./atlasBuilderOps"),
      import("./three/buildThreeBuilderOps"),
    ]);
    if (isCancelled()) return;
    const pbr = ensureAtlasPbrTextures(tr, setting);
    renderBlankBase2D(ctx, preset);
    renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
    const ground = buildBlankGroundPlane(off, tr.gpuQuality.anisotropy);
    const extra = buildBuilderOpsThree(preset, sculptOps, pbr, () => 0);
    const root = new THREE.Group();
    root.add(ground.mesh, extra.group);
    handles.active = {
      group: root,
      update: (timeSec) => extra.update(timeSec),
      dispose: () => { ground.dispose(); extra.dispose(); },
    };
    handles.hasAnimatedOps = extra.hasAnimated;
    tr.contentRoot.add(root);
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
    if (isCancelled()) return;
    const pbr = ensureAtlasPbrTextures(tr, setting);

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
      const ground = buildBlankGroundPlane(off, tr.gpuQuality.anisotropy);
      const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, pbr, sampleFlat);
      const root = new THREE.Group();
      root.add(ground.mesh, extra.group);
      handles.active = {
        group: root,
        update: (timeSec) => extra.update(timeSec),
        dispose: () => { ground.dispose(); extra.dispose(); },
      };
      handles.hasAnimatedOps = extra.hasAnimated;
      tr.contentRoot.add(root);
    } else {
      const { buildThreeFloorplan } = await import("./three/buildThreeFloorplan");
      if (isCancelled()) return;
      const res = buildThreeFloorplan(layout, off, pbr, curExag, sculptOps);
      if (sculptOps?.length && builderOpsMod) {
        const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, pbr, sampleFlat);
        res.group.add(extra.group);
        const origUpdate = res.update;
        res.update = (timeSec, camera, sunDir) => {
          origUpdate?.(timeSec, camera, sunDir);
          extra.update(timeSec);
        };
        const orig = res.dispose;
        res.dispose = () => { orig(); extra.dispose(); };
        handles.hasAnimatedOps = extra.hasAnimated;
      }
      handles.active = res;
      tr.contentRoot.add(res.group);
    }
  } else if (preset === "dungeon") {
    const [
      { renderBlankBase2D, renderBuilderOps2D },
      renderEnvMod,
      { buildThreeCave },
      builderOpsMod,
    ] = await Promise.all([
      import("./atlasBuilderOps"),
      isBlank ? Promise.resolve(null) : import("./renderEnvironment"),
      import("./three/buildThreeCave"),
      sculptOps?.length ? import("./three/buildThreeBuilderOps") : Promise.resolve(null),
    ]);
    if (isCancelled()) return;
    const pbr = ensureAtlasPbrTextures(tr, setting);

    if (isBlank) {
      renderBlankBase2D(ctx, preset);
    } else {
      renderEnvMod?.renderEnvironment(scene2d);
    }
    renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });

    const res: ThreeSceneResult = buildThreeCave(seed, off, pbr, curExag);
    if (sculptOps?.length && builderOpsMod) {
      const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, pbr, () => 0);
      res.group.add(extra.group);
      const origUpdate = res.update;
      res.update = (timeSec, camera, sunDir) => {
        origUpdate?.(timeSec, camera, sunDir);
        extra.update(timeSec);
      };
      const orig = res.dispose;
      res.dispose = () => { orig(); extra.dispose(); };
      handles.hasAnimatedOps = extra.hasAnimated;
    }
    handles.active = res;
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
    handles.active = { group: grp, dispose: () => { tex.dispose(); geo.dispose(); mat.dispose(); } };
    tr.contentRoot.add(grp);

    if (preset === "image" && imageUrl) {
      const img = new Image();
      img.crossOrigin = "anonymous";
      img.onload = () => {
        if (isCancelled()) return;
        ctx.drawImage(img, 0, 0, W, H);
        tex.needsUpdate = true;
        scheduleFrame();
      };
      img.src = imageUrl;
    }
  }

  tr.renderer.shadowMap.needsUpdate = true;
  scheduleFrame(true);
}

export type CaptureAtlas3DParams = {
  tr: ThreeRig;
  glCanvas: HTMLCanvasElement;
  hudCanvas: HTMLCanvasElement | null;
  cssW: number;
  cssH: number;
  dpr: number;
  reqW?: number;
  reqH?: number;
  preset: AtlasBase;
  style?: string;
  projVec: THREE.Vector3;
  samplePinY: (px: number, py: number) => number;
  pins: readonly Atlas3DPin[];
  routes?: readonly Atlas3DRoute[];
  regions?: readonly Atlas3DRegion[];
  labels?: readonly Atlas3DLabel[];
  syncCameraAndSun: (aspect: number) => void;
  restoreLiveViewport: () => void;
};

/** Render a synchronous high-res WebGL + 2D HUD overlay snapshot without permanent preserveDrawingBuffer. */
export function captureAtlas3DSnapshot(p: CaptureAtlas3DParams): HTMLCanvasElement | null {
  const { tr, glCanvas, hudCanvas, cssW, cssH, dpr, reqW, reqH, preset, style } = p;
  const curW = Math.max(1, Math.round(cssW * dpr));
  const curH = Math.max(1, Math.round(cssH * dpr));
  const maxCap = Math.min(4096, tr.renderer.capabilities.maxTextureSize || 4096);
  const outW = typeof reqW === "number" && Number.isFinite(reqW) && reqW > 0
    ? Math.max(1, Math.min(maxCap, Math.round(reqW)))
    : curW;
  const outH = typeof reqH === "number" && Number.isFinite(reqH) && reqH > 0
    ? Math.max(1, Math.min(maxCap, Math.round(reqH)))
    : curH;

  const snap = document.createElement("canvas");
  snap.width = outW;
  snap.height = outH;
  const sctx = snap.getContext("2d");
  if (!sctx) return null;

  const prevDpr = tr.renderer.getPixelRatio();
  const isSpace = preset === "orbital" || preset === "planet";
  const resizedForSnap = outW !== glCanvas.width || outH !== glCanvas.height;

  try {
    if (resizedForSnap) {
      tr.renderer.setPixelRatio(1);
      tr.renderer.setSize(outW, outH, false);
    }
    p.syncCameraAndSun(outW / outH);
    if (isSpace && tr.bloom) {
      tr.bloom.resize(outW, outH);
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
    sctx.drawImage(glCanvas, 0, 0, outW, outH);

    if (p.pins.length || p.routes?.length || p.regions?.length || p.labels?.length) {
      const overlayCanvas = document.createElement("canvas");
      overlayCanvas.width = outW;
      overlayCanvas.height = outH;
      const octx = overlayCanvas.getContext("2d");
      if (octx) {
        renderAtlas3DOverlays({
          hctx: octx,
          cw: outW,
          ch: outH,
          dpr: cssW > 0 ? outW / cssW : dpr,
          preset,
          camera: tr.camera,
          projVec: p.projVec,
          samplePinY: p.samplePinY,
          pins: p.pins,
          routes: p.routes,
          regions: p.regions,
          labels: p.labels,
        });
        sctx.drawImage(overlayCanvas, 0, 0, outW, outH);
      } else if (hudCanvas && hudCanvas.width > 0) {
        sctx.drawImage(hudCanvas, 0, 0, outW, outH);
      }
    }
  } finally {
    if (resizedForSnap && cssW > 0 && cssH > 0) {
      tr.renderer.setPixelRatio(prevDpr);
      tr.renderer.setSize(cssW, cssH, false);
      const bScale = tr.gpuQuality.bloomScale;
      if (isSpace && tr.bloom) {
        tr.bloom.resize(Math.max(2, Math.round(curW * bScale)), Math.max(2, Math.round(curH * bScale)));
      }
    }
    p.restoreLiveViewport();
  }
  return snap;
}

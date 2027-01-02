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
import type { PbrTextureSet } from "./three/atlasPbrTextures";
import type { WorldSceneResult } from "./three/buildThreeWorld";
import type { ThreeSceneResult } from "./three/buildThreeCity";
import type { SpaceBloomComposer } from "./three/spaceBloom";

export type ThreeRig = {
  renderer: THREE.WebGLRenderer;
  scene: THREE.Scene;
  camera: THREE.PerspectiveCamera;
  sunLight: THREE.DirectionalLight;
  hemiLight: THREE.HemisphereLight;
  pbr: PbrTextureSet;
  contentRoot: THREE.Group;
  bloom: SpaceBloomComposer | null;
};

export type Atlas3DSceneHandles = {
  world: WorldSceneResult | null;
  active: ThreeSceneResult | null;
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
};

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
}

function buildBlankGroundPlane(albedoCanvas: HTMLCanvasElement): { mesh: THREE.Mesh; dispose: () => void } {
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
}

export async function rebuildAtlas3DScene(params: Atlas3DSceneBuildParams): Promise<void> {
  const {
    tr, hostCanvas, handles, isCancelled, getSize, getExaggeration, getHaze, scheduleFrame,
    viewMode, preset, seed, style, setting, lighting, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl,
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
    if (isCancelled()) return;
    const res = buildThreeOrbital(seed, style, curExag, tr.renderer);
    if (res.background) tr.scene.background = res.background;
    if (sculptOps?.length && builderOpsMod) {
      const userBuilt = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr);
      res.group.add(userBuilt.group);
      const origDispose = res.dispose;
      res.dispose = () => { origDispose(); userBuilt.dispose(); };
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
    const res = buildThreePlanet(seed, style, setting, lighting);
    if (res.background) tr.scene.background = res.background;
    if (sculptOps?.length && builderOpsMod) {
      const userBuilt = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr);
      res.group.add(userBuilt.group);
      const origDispose = res.dispose;
      res.dispose = () => { origDispose(); userBuilt.dispose(); };
    }
    handles.active = res;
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
    if (isCancelled()) return;
    const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
    const dummyCanvas = document.createElement("canvas");
    const res = buildThreeCity(sim, dummyCanvas, tr.pbr, curExag, sculptOps);
    if (sculptOps?.length && builderOpsMod) {
      const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
      res.group.add(extra.group);
      const orig = res.dispose;
      res.dispose = () => { orig(); extra.dispose(); };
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
    albedo3D: !is25D,
    // Preserve full illustrated 2D furniture & lighting in 2.5D mode; skip only for full 3D boxes
    interactive: !is25D && (preset === "world" || preset === "floorplan"),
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
      const sampleWorldY = (u: number, v: number) => {
        const col = Math.min(wr.cols - 1, Math.max(0, Math.round(u * (wr.cols - 1))));
        const row = Math.min(wr.rows - 1, Math.max(0, Math.round(v * (wr.rows - 1))));
        const h = Math.max(0, wr.heights[row * wr.cols + col] ?? 0);
        const coastalEase = Math.min(1, h / 0.055);
        return coastalEase * Math.pow(h, 1.12) * 0.14 * getExaggeration();
      };
      const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleWorldY);
      wr.group.add(extra.group);
      const origDispose = wr.dispose;
      wr.dispose = () => { origDispose(); extra.dispose(); };
    }
    handles.world = wr;
    tr.contentRoot.add(wr.group);
  } else if (preset === "city") {
    // Only reached for isBlank or is25D
    const [{ renderBlankBase2D, renderBuilderOps2D }, { simulateCity }] = await Promise.all([
      import("./atlasBuilderOps"),
      import("./citySim"),
    ]);
    if (isCancelled()) return;
    const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
    if (isBlank) {
      const { buildBuilderOpsThree } = await import("./three/buildThreeBuilderOps");
      if (isCancelled()) return;
      renderBlankBase2D(ctx, preset);
      renderBuilderOps2D(ctx, preset, sculptOps, null, { groundOnly: true });
      const ground = buildBlankGroundPlane(off);
      const extra = buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
      const root = new THREE.Group();
      root.add(ground.mesh, extra.group);
      handles.active = { group: root, dispose: () => { ground.dispose(); extra.dispose(); } };
      tr.contentRoot.add(root);
    } else {
      const [{ renderCity }, { buildIllustrated25D }] = await Promise.all([
        import("./renderCity"),
        import("./three/buildIllustrated25D"),
      ]);
      if (isCancelled()) return;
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
      handles.active = res;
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
    if (isCancelled()) return;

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
      handles.active = { group: root, dispose: () => { ground.dispose(); extra.dispose(); } };
      tr.contentRoot.add(root);
    } else if (is25D) {
      const { buildIllustrated25D } = await import("./three/buildIllustrated25D");
      if (isCancelled()) return;
      const res = buildIllustrated25D({
        preset: "floorplan",
        illustratedCanvas: off,
        setting,
        lighting,
        exaggeration: curExag,
        fpLayout: layout,
      });
      handles.active = res;
      tr.contentRoot.add(res.group);
    } else {
      const { buildThreeFloorplan } = await import("./three/buildThreeFloorplan");
      if (isCancelled()) return;
      const res = buildThreeFloorplan(layout, off, tr.pbr, curExag, sculptOps);
      if (sculptOps?.length && builderOpsMod) {
        const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, sampleFlat);
        res.group.add(extra.group);
        const orig = res.dispose;
        res.dispose = () => { orig(); extra.dispose(); };
      }
      handles.active = res;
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
    if (isCancelled()) return;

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
      if (isCancelled()) return;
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
      if (isCancelled()) return;
      res = buildThreeCave(seed, off, tr.pbr, curExag);
    }
    if (sculptOps?.length && builderOpsMod) {
      const extra = builderOpsMod.buildBuilderOpsThree(preset, sculptOps, tr.pbr, () => 0);
      res.group.add(extra.group);
      const orig = res.dispose;
      res.dispose = () => { orig(); extra.dispose(); };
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

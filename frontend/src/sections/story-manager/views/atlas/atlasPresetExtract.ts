import { H, random, W } from "./engine";
import { environmentStyleOf } from "./environmentSim";
import { simulateFloorplan, type FloorplanStyle } from "./floorplanSim";
import { settingToPixelGenre } from "./atlasPixelAtlasLoader";
import { extractPixelCityFeatures, extractPixelEnvFeatures } from "./pixelTileMapGenerator";
import { extractPixelCavernFeatures } from "./pixelTileMapCavern";
import type { AtlasBase } from "./presets";
import { hasBlankOp, hitTestSculptOp, nextOpId, type SculptOp } from "./worldSculpt";

/**
 * Non-destructively hit-test a single procedural feature on the generated map (when not blank).
 * Returns the matched procedural feature as an editable SculptOp (excluding roads/canals/rooms
 * unless no foreground structure was hit), skipping any spot already cleared by a `clear_zone`.
 */
export function hitTestProceduralFeature(
  preset: AtlasBase,
  seed: string,
  style: string,
  floor: number,
  existingOps: SculptOp[],
  nx: number,
  ny: number,
  zoomScale = 1,
  setting?: string,
): SculptOp | null {
  if (preset === "world" || preset === "image" || preset === "sketch") return null;
  if (hasBlankOp(existingOps)) return null;

  // Skip areas already cleared by the author
  for (const op of existingOps) {
    if (op.k === "clear_zone" && Math.hypot(nx - op.x, ny - op.y) <= op.r * 0.9) {
      return null;
    }
  }

  const candidates = extractPresetOps(preset, seed, style, floor, setting, existingOps).filter(
    (c) => c.k !== "blank" && c.k !== "city_canal" && c.k !== "city_road" && c.k !== "cave_carve",
  );
  const idx = hitTestSculptOp(candidates, nx, ny, zoomScale);
  if (idx < 0) return null;
  const hit = candidates[idx];
  for (const op of existingOps) {
    if (op.k === "clear_zone" && Math.hypot(hit.x - op.x, hit.y - op.y) <= Math.max(0.025, op.r * 0.8)) {
      return null;
    }
  }
  return { ...hit, id: nextOpId("lifted") };
}

/**
 * Extracts procedurally-generated map features (City, Floorplan, Environment/Cavern,
 * Orbital, Planet) directly from the active pixel tilemap / floorplan generators so Edit Mode
 * matches the rendered map 1:1 with zero split-brain coordinates.
 */
export function extractPresetOps(
  preset: AtlasBase,
  seed: string,
  style: string,
  floor = 0,
  setting?: string,
  sculptOps?: readonly SculptOp[],
): SculptOp[] {
  const genre = settingToPixelGenre(setting);

  if (preset === "city") {
    return extractPixelCityFeatures(seed, style || "walled_radial", genre, sculptOps);
  }

  if (preset === "dungeon") {
    const envStyle = environmentStyleOf(style);
    if (envStyle === "crystal_grotto" || envStyle === "mine_network") {
      return extractPixelCavernFeatures(seed, envStyle, sculptOps);
    }
    return extractPixelEnvFeatures(seed, envStyle, genre, sculptOps);
  }

  let seq = 0;
  const pid = (tag: string) => `proc_${preset}_${tag}_${seq++}`;
  const ops: SculptOp[] = [{ id: "proc_blank", k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 }];

  if (preset === "floorplan") {
    const layout = simulateFloorplan(seed, (style || "tavern") as FloorplanStyle, floor);
    for (const rm of layout.rooms) {
      ops.push({
        id: pid("room"),
        k: "fp_room",
        x: (rm.x + rm.w * 0.5) / W,
        y: (rm.y + rm.h * 0.5) / H,
        r: 0.06,
        s: 1,
        w: rm.w / W,
        h: rm.h / H,
      });
    }
    for (const dr of layout.doors) {
      ops.push({
        id: pid("door"),
        k: "fp_door",
        x: dr.x / W,
        y: dr.y / H,
        r: Math.max(0.028, dr.w / W),
        s: 1,
        rot: dr.orientation === "v" ? 90 : 0,
      });
    }
    for (const st of layout.stairs) {
      ops.push({
        id: pid("stairs"),
        k: "fp_stairs",
        x: (st.x + st.w * 0.5) / W,
        y: (st.y + st.h * 0.5) / H,
        r: Math.max(0.038, st.w / W),
        s: 1,
      });
    }
    for (const hr of layout.hearths) {
      ops.push({
        id: pid("hearth"),
        k: "fp_hearth",
        x: (hr.x + hr.w * 0.5) / W,
        y: (hr.y + hr.h * 0.5) / H,
        r: 0.042,
        s: 1,
        rot: hr.wall === "e" || hr.wall === "w" ? 90 : 0,
      });
    }
    for (const tr of layout.turrets) {
      ops.push({
        id: pid("pillar"),
        k: "fp_pillar",
        x: tr.x / W,
        y: tr.y / H,
        r: Math.max(0.026, tr.r / W),
        s: 1,
      });
    }
    return ops;
  }

  if (preset === "orbital") {
    const rand = random(`${seed}:extract-orb`);
    ops.push({ id: pid("star"), k: "orb_star", x: 0.5, y: 0.5, r: 0.056, s: 1 });
    const radii = [0.14, 0.24, 0.34, 0.42];
    radii.forEach((rad, i) => {
      const a = rand() * Math.PI * 2;
      const px = Math.max(0.08, Math.min(0.92, 0.5 + Math.cos(a) * rad));
      const py = Math.max(0.1, Math.min(0.9, 0.5 + Math.sin(a) * rad * 0.72));
      ops.push({
        id: pid("orb"),
        k: i === 2 ? "orb_ringed" : "orb_planet",
        x: px,
        y: py,
        r: i === 2 ? 0.052 : 0.036,
        s: 1,
      });
    });
    return ops;
  }

  if (preset === "planet") {
    ops.push({ id: pid("globe"), k: "orb_planet", x: 0.5, y: 0.5, r: 0.22, s: 1 });
    ops.push({ id: pid("moon"), k: "orb_moon", x: 0.78, y: 0.34, r: 0.036, s: 1 });
    ops.push({ id: pid("sta"), k: "orb_station", x: 0.26, y: 0.42, r: 0.032, s: 1 });
    return ops;
  }

  return ops;
}

export function isProceduralOpId(id: string | undefined | null): boolean {
  return Boolean(id && id.startsWith("proc_"));
}

/**
 * Build the temporary Edit-Mode schematic object list:
 * - While in Edit mode (`sculptMode === true`), materializes every procedural feature into
 *   uniform configurable builder objects on the clean builder base (`proc_blank`), skipping any
 *   procedural feature already masked by a user `clear_zone`, and layering user ops on top.
 * - Never mutates saved `sculpt_ops`; leaving Edit mode switches right back to `userOps`
 *   so the full generated map visual style returns automatically!
 */
export function buildEditSchematicOps(
  preset: AtlasBase,
  seed: string,
  style: string,
  floor: number,
  userOps: SculptOp[],
  setting?: string,
): SculptOp[] {
  if (preset === "world" || preset === "image" || preset === "sketch") return userOps;
  if (hasBlankOp(userOps)) return userOps;

  const clearZones = userOps.filter((o) => o.k === "clear_zone");
  const procOps = extractPresetOps(preset, seed, style, floor, setting, userOps).filter((p) => {
    if (p.k === "blank") return true;
    return !clearZones.some((cz) => Math.hypot(p.x - cz.x, p.y - cz.y) <= Math.max(0.018, cz.r * 0.75));
  });
  return [...procOps, ...userOps];
}

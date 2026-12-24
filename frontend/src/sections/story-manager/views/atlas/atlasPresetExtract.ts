import { H, random, W } from "./engine";
import { simulateCity } from "./citySim";
import { simulateFloorplan, type FloorplanStyle } from "./floorplanSim";
import type { AtlasBase, CityStyle } from "./presets";
import { hasBlankOp, hitTestSculptOp, nextOpId, resamplePath, type SculptOp } from "./worldSculpt";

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
): SculptOp | null {
  if (preset === "world" || preset === "image" || preset === "sketch") return null;
  if (hasBlankOp(existingOps)) return null;

  // Skip areas already cleared by the author
  for (const op of existingOps) {
    if (op.k === "clear_zone" && Math.hypot(nx - op.x, ny - op.y) <= op.r * 0.9) {
      return null;
    }
  }

  const candidates = extractPresetOps(preset, seed, style, floor).filter(
    (c) => c.k !== "blank" && c.k !== "city_canal" && c.k !== "city_road",
  );
  const idx = hitTestSculptOp(candidates, nx, ny, zoomScale);
  if (idx < 0) return null;
  const hit = candidates[idx];
  // Don't double-lift if already cleared right at the feature's center
  for (const op of existingOps) {
    if (op.k === "clear_zone" && Math.hypot(hit.x - op.x, hit.y - op.y) <= Math.max(0.025, op.r * 0.8)) {
      return null;
    }
  }
  return { ...hit, id: nextOpId("lifted") };
}

/**
 * Extracts procedurally-generated map features (City, Floorplan, Dungeon, Orbital)
 * into real editable SculptOp objects so authors can select, move, rotate, resize,
 * duplicate, or delete EVERY existing feature on the map — not just newly placed ones.
 */
export function extractPresetOps(
  preset: AtlasBase,
  seed: string,
  style: string,
  floor = 0,
): SculptOp[] {
  let seq = 0;
  const pid = (tag: string) => `proc_${preset}_${tag}_${seq++}`;
  const ops: SculptOp[] = [{ id: "proc_blank", k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 }];

  if (preset === "city") {
    const sim = simulateCity(seed, (style || "walled") as CityStyle, false);

    // 1. River / Canal centerline
    if (sim.riverWidth > 0) {
      const riverPts: Array<[number, number]> = [];
      for (let t = -0.1; t <= 1.1; t += 0.06) {
        const lx = t * W - W * 0.5;
        const pt = sim.riverWorld(lx, sim.riverCurveY(lx));
        const nx = Math.max(0, Math.min(1, pt[0] / W));
        const ny = Math.max(0, Math.min(1, pt[1] / H));
        riverPts.push([nx, ny]);
      }
      if (riverPts.length >= 2) {
        const mid = riverPts[Math.floor(riverPts.length / 2)];
        ops.push({
          id: pid("canal"),
          k: "city_canal",
          x: mid[0],
          y: mid[1],
          r: Math.max(0.022, Math.min(0.055, (sim.riverWidth / W) * 1.1)),
          s: 1,
          pts: resamplePath(riverPts, 0.02),
        });
      }
    }

    // 2. Arterial roads
    for (const art of sim.arterials) {
      if (art.points.length < 2) continue;
      const pts = resamplePath(
        art.points.map(([px, py]) => [Math.max(0, Math.min(1, px / W)), Math.max(0, Math.min(1, py / H))] as [number, number]),
        0.015,
      );
      if (pts.length >= 2) {
        const mid = pts[Math.floor(pts.length / 2)];
        ops.push({ id: pid("road"), k: "city_road", x: mid[0], y: mid[1], r: 0.018, s: 1, pts });
      }
      if (art.gatePoint) {
        ops.push({
          id: pid("gate"),
          k: "city_gate",
          x: Math.max(0.04, Math.min(0.96, art.gatePoint[0] / W)),
          y: Math.max(0.04, Math.min(0.96, art.gatePoint[1] / H)),
          r: 0.044,
          s: 1,
        });
      }
    }

    // 3. City walls
    for (const [a, b] of sim.wallEdges) {
      const pts: Array<[number, number]> = [
        [Math.max(0, Math.min(1, a[0] / W)), Math.max(0, Math.min(1, a[1] / H))],
        [Math.max(0, Math.min(1, b[0] / W)), Math.max(0, Math.min(1, b[1] / H))],
      ];
      ops.push({
        id: pid("wall"),
        k: "city_wall",
        x: (pts[0][0] + pts[1][0]) * 0.5,
        y: (pts[0][1] + pts[1][1]) * 0.5,
        r: 0.016,
        s: 1,
        pts,
      });
    }

    // 4. Bridges & Piers
    for (const br of sim.bridges) {
      ops.push({
        id: pid("bridge"),
        k: "city_bridge",
        x: Math.max(0.04, Math.min(0.96, br.p[0] / W)),
        y: Math.max(0.04, Math.min(0.96, br.p[1] / H)),
        r: 0.052,
        s: 1,
        rot: Math.round((br.angle * 180) / Math.PI),
      });
    }
    for (const pr of sim.piers) {
      const mx = ((pr.start[0] + pr.end[0]) * 0.5) / W;
      const my = ((pr.start[1] + pr.end[1]) * 0.5) / H;
      const ang = Math.atan2(pr.end[1] - pr.start[1], pr.end[0] - pr.start[0]);
      ops.push({
        id: pid("dock"),
        k: "city_dock",
        x: Math.max(0.04, Math.min(0.96, mx)),
        y: Math.max(0.04, Math.min(0.96, my)),
        r: 0.050,
        s: 1,
        rot: Math.round((ang * 180) / Math.PI),
      });
    }

    // 5. Ward structures (citadel, manors, market, parks, houses, towers)
    const rand = random(`${seed}:extract-city`);
    for (let i = 0; i < sim.sites.length; i++) {
      const role = sim.roles[i];
      const [sx, sy] = sim.sites[i];
      const nx = sx / W;
      const ny = sy / H;
      if (nx < 0.05 || nx > 0.95 || ny < 0.06 || ny > 0.94) continue;
      if (role === "citadel") {
        ops.push({ id: pid("keep"), k: "city_keep", x: nx, y: ny, r: 0.072, s: 1, rot: Math.round(rand() * 180) });
      } else if (role === "cathedral" || role === "noble") {
        ops.push({ id: pid("manor"), k: "city_manor", x: nx, y: ny, r: 0.058, s: 1, rot: Math.round(rand() * 180) });
      } else if (role === "market") {
        ops.push({ id: pid("plaza"), k: "city_plaza", x: nx, y: ny, r: 0.055, s: 1, w: 0.11, h: 0.10 });
        ops.push({ id: pid("market"), k: "city_market", x: nx - 0.02, y: ny - 0.01, r: 0.042, s: 1, rot: 15 });
        ops.push({ id: pid("market"), k: "city_market", x: nx + 0.022, y: ny + 0.015, r: 0.042, s: 1, rot: -15 });
      } else if (role === "park") {
        ops.push({ id: pid("park"), k: "city_park", x: nx, y: ny, r: 0.052, s: 1 });
        ops.push({ id: pid("tree"), k: "city_tree", x: nx + 0.015, y: ny - 0.012, r: 0.036, s: 1 });
      } else if (role === "artisan" || role === "suburb") {
        ops.push({ id: pid("house"), k: "city_house", x: nx, y: ny, r: 0.044, s: 1, rot: Math.round(rand() * 180) });
      } else if (role === "docks") {
        ops.push({ id: pid("house"), k: "city_house", x: nx, y: ny, r: 0.046, s: 1, rot: Math.round(rand() * 90) });
      }
    }
    return ops;
  }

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

  if (preset === "dungeon") {
    const rand = random(`${seed}:extract-cave`);
    const nodes: Array<[number, number]> = [
      [0.22, 0.52],
      [0.44, 0.34],
      [0.62, 0.62],
      [0.80, 0.42],
    ];
    ops.push({ id: pid("tun"), k: "cave_carve", x: 0.5, y: 0.5, r: 0.042, s: 1, pts: nodes });
    for (const [nx, ny] of nodes) {
      ops.push({ id: pid("chm"), k: "cave_chamber", x: nx, y: ny, r: 0.075 + rand() * 0.02, s: 1 });
      ops.push({ id: pid("torch"), k: "cave_torch", x: nx + 0.03, y: ny - 0.02, r: 0.028, s: 1 });
    }
    ops.push({ id: pid("pool"), k: "cave_pool", x: 0.62, y: 0.64, r: 0.048, s: 1 });
    ops.push({ id: pid("crys"), k: "cave_crystal", x: 0.46, y: 0.32, r: 0.032, s: 1 });
    return ops;
  }

  if (preset === "orbital") {
    const rand = random(`${seed}:extract-orb`);
    ops.push({ id: pid("star"), k: "orb_star", x: 0.5, y: 0.5, r: 0.056, s: 1 });
    const radii = [0.14, 0.24, 0.34, 0.42];
    radii.forEach((rad, i) => {
      const a = rand() * Math.PI * 2;
      const px = Math.max(0.08, Math.min(0.92, 0.5 + Math.cos(a) * rad));
      const py = Math.max(0.10, Math.min(0.90, 0.5 + Math.sin(a) * rad * 0.72));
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
): SculptOp[] {
  if (preset === "world" || preset === "image" || preset === "sketch") return userOps;
  if (hasBlankOp(userOps)) return userOps;

  const clearZones = userOps.filter((o) => o.k === "clear_zone");
  const procOps = extractPresetOps(preset, seed, style, floor).filter((p) => {
    if (p.k === "blank") return true;
    return !clearZones.some((cz) => Math.hypot(p.x - cz.x, p.y - cz.y) <= Math.max(0.018, cz.r * 0.75));
  });
  return [...procOps, ...userOps];
}

import { H, W } from "./engine";
import type { WorldSimulation } from "./worldSimTypes";
import type { CitySimulation } from "./citySim";
import type { FloorplanLayout } from "./floorplanSim";
import type { EnvironmentSimulation } from "./environmentSim";

/* ============================================================================
   HearthWrite Automated Geographic & Structural Validation
   Runs lightweight deterministic checks on generated simulations so rivers,
   biomes, road graphs, parcels, and architectural rooms stay coherent.
============================================================================ */

export type ValidationCheck = {
  id: string;
  label: string;
  passed: boolean;
  metric: string;
  detail?: string;
};

export type ValidationReport = {
  passed: boolean;
  score: number; // 0..100
  checks: ValidationCheck[];
};

function summarize(checks: ValidationCheck[]): ValidationReport {
  const passedCount = checks.filter((c) => c.passed).length;
  const score = checks.length ? Math.round((passedCount / checks.length) * 100) : 100;
  return {
    passed: passedCount === checks.length,
    score,
    checks,
  };
}

/** Validate World / Regional geographic simulation (hydrology, relief, land balance). */
export function validateWorldSimulation(sim: WorldSimulation): ValidationReport {
  const checks: ValidationCheck[] = [];
  const { cols, rows, heights, rivers } = sim;
  const total = cols * rows;

  // 1. Habitable land fraction (avoid all-ocean or all-land degenerate worlds)
  let landCells = 0;
  let peakCells = 0;
  for (let i = 0; i < total; i++) {
    if (heights[i] > 0) landCells++;
    if (heights[i] > 0.52) peakCells++;
  }
  const landPct = (landCells / Math.max(1, total)) * 100;
  const peakShareOfLand = landCells > 0 ? (peakCells / landCells) * 100 : 0;

  checks.push({
    id: "world_land_balance",
    label: "Land-to-ocean proportion",
    passed: landPct >= 14 && landPct <= 86,
    metric: `${landPct.toFixed(1)}% land`,
  });

  // 2. Mountain proportionality (mountains should form cordilleras, not engulf the landmass)
  checks.push({
    id: "world_mountain_proportion",
    label: "Mountain range proportion",
    passed: peakShareOfLand <= 42,
    metric: `${peakShareOfLand.toFixed(1)}% alpine relief`,
  });

  // 3. River downhill monotonicity
  let totalSegs = 0;
  let downhillSegs = 0;
  for (const r of rivers) {
    for (let i = 1; i < r.points.length; i++) {
      const [ax, ay] = r.points[i - 1];
      const [bx, by] = r.points[i];
      const ac = Math.max(0, Math.min(cols - 1, Math.floor((ax / W) * cols)));
      const ar = Math.max(0, Math.min(rows - 1, Math.floor((ay / H) * rows)));
      const bc = Math.max(0, Math.min(cols - 1, Math.floor((bx / W) * cols)));
      const br = Math.max(0, Math.min(rows - 1, Math.floor((by / H) * rows)));
      const ha = heights[ar * cols + ac];
      const hb = heights[br * cols + bc];
      totalSegs++;
      if (hb <= ha + 0.04) downhillSegs++;
    }
  }
  const downhillPct = totalSegs > 0 ? (downhillSegs / totalSegs) * 100 : 100;
  checks.push({
    id: "world_river_downhill",
    label: "Downhill river hydrology",
    passed: downhillPct >= 82,
    metric: `${downhillPct.toFixed(0)}% downhill (${rivers.length} rivers)`,
  });

  // 4. Habitable capitals on land
  const capitals = sim.capitals ?? [];
  const capitalsOnLand = capitals.filter((c) => {
    const col = Math.max(0, Math.min(cols - 1, Math.floor(c.x * cols)));
    const row = Math.max(0, Math.min(rows - 1, Math.floor(c.y * rows)));
    return heights[row * cols + col] > -0.01;
  }).length;
  checks.push({
    id: "world_settlements_on_land",
    label: "Settlements on dry land",
    passed: capitals.length === 0 || capitalsOnLand === capitals.length,
    metric: `${capitalsOnLand}/${capitals.length} on land`,
  });

  return summarize(checks);
}

/** Validate City simulation (district coherence, arterial roads, urban bounds). */
export function validateCitySimulation(sim: CitySimulation): ValidationReport {
  const checks: ValidationCheck[] = [];

  // 1. Urban center inside safe margins
  const coreInBounds = sim.coreX > W * 0.12 && sim.coreX < W * 0.88 && sim.coreY > H * 0.12 && sim.coreY < H * 0.88;
  checks.push({
    id: "city_core_bounds",
    label: "Urban core framing",
    passed: coreInBounds,
    metric: `(${Math.round(sim.coreX)}, ${Math.round(sim.coreY)})`,
  });

  // 2. District diversity (non-water built wards exist)
  const builtWards = sim.roles.filter((r) => r !== "none" && r !== "water" && r !== "field");
  const distinctRoles = new Set(builtWards);
  checks.push({
    id: "city_district_coherence",
    label: "District zoning diversity",
    passed: builtWards.length >= 12 && distinctRoles.size >= 3,
    metric: `${builtWards.length} wards across ${distinctRoles.size} roles`,
  });

  // 3. Arterial road connectivity (at least 2 arterials converging near core)
  const connectedArterials = sim.arterials.filter((a) => {
    if (a.points.length < 2) return false;
    const first = a.points[0];
    const last = a.points[a.points.length - 1];
    const d0 = Math.hypot(first[0] - sim.coreX, first[1] - sim.coreY);
    const d1 = Math.hypot(last[0] - sim.coreX, last[1] - sim.coreY);
    return Math.min(d0, d1) < 260;
  }).length;
  checks.push({
    id: "city_road_network",
    label: "Connected arterial road graph",
    passed: sim.arterials.length >= 2 && connectedArterials >= 2,
    metric: `${connectedArterials}/${sim.arterials.length} arterials linked`,
  });

  return summarize(checks);
}

/** Validate Architectural / Floorplan simulation (room reachability, non-overlap, egress). */
export function validateFloorplanSimulation(sim: FloorplanLayout): ValidationReport {
  const checks: ValidationCheck[] = [];
  const { rooms, doors } = sim;

  // 1. Rooms exist and have positive area
  const validRooms = rooms.filter((r) => r.w >= 24 && r.h >= 24);
  checks.push({
    id: "arch_room_geometry",
    label: "Room footprints valid",
    passed: rooms.length >= 2 && validRooms.length === rooms.length,
    metric: `${validRooms.length}/${rooms.length} rooms`,
  });

  // 2. No significant room-to-room interior overlap
  let overlaps = 0;
  for (let i = 0; i < rooms.length; i++) {
    for (let j = i + 1; j < rooms.length; j++) {
      const a = rooms[i];
      const b = rooms[j];
      const ox = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
      const oy = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
      if (ox > 4 && oy > 4) overlaps++;
    }
  }
  checks.push({
    id: "arch_no_overlap",
    label: "Non-overlapping room layout",
    passed: overlaps === 0,
    metric: `${overlaps} overlaps`,
  });

  // 3. Doors / passages present for circulation
  checks.push({
    id: "arch_circulation",
    label: "Doorway circulation",
    passed: doors.length >= Math.max(1, rooms.length - 2),
    metric: `${doors.length} openings`,
  });

  return summarize(checks);
}

/** Validate Environment simulation (chambers, connected paths, lighting). */
export function validateEnvironmentSimulation(sim: EnvironmentSimulation): ValidationReport {
  const checks: ValidationCheck[] = [];

  checks.push({
    id: "env_zones",
    label: "Explorable zones generated",
    passed: sim.chambers.length >= 3,
    metric: `${sim.chambers.length} zones`,
  });

  checks.push({
    id: "env_path_connectivity",
    label: "Connected traversal paths",
    passed: sim.paths.length >= Math.max(1, sim.chambers.length - 1),
    metric: `${sim.paths.length} paths`,
  });

  checks.push({
    id: "env_composition_props",
    label: "Environmental dressing & lights",
    passed: sim.props.length >= 6 && sim.lights.length >= 2,
    metric: `${sim.props.length} props, ${sim.lights.length} lights`,
  });

  return summarize(checks);
}

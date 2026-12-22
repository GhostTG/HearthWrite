import { describe, expect, it } from "vitest";
import { simulateWorld } from "./worldSim";
import type { WorldSeaLevel, WorldStyle } from "./presets";

describe("Regional World geometry invariants (no wall-hugging, no circular blobs)", () => {
  const styles: WorldStyle[] = ["continents", "single", "archipelago", "inland_sea"];
  const seaLevels: WorldSeaLevel[] = ["low", "balanced", "high"];
  const seeds = ["651027177", "1225786361", "987478248", "3407278639"];

  it("keeps landmasses off the map walls and non-circular across 48 style/sea-level/seed combinations", () => {
    const cols = 160;
    const rows = 100;
    const edgePadX = Math.max(2, Math.floor(cols * 0.03));
    const edgePadY = Math.max(2, Math.floor(rows * 0.03));

    const failures: string[] = [];

    for (const style of styles) {
      for (const seaLevel of seaLevels) {
        for (const seed of seeds) {
          const sim = simulateWorld(seed, style, cols, rows, 960, 600, "temperate", seaLevel);
          const { heights } = sim;

          // 1. Strict outer 3% border ring must have 0 land pixels (no clipping into walls)
          let borderLand = 0;
          for (let j = 0; j < rows; j++) {
            for (let i = 0; i < cols; i++) {
              if (i < edgePadX || i >= cols - edgePadX || j < edgePadY || j >= rows - edgePadY) {
                if (heights[j * cols + i] >= 0) borderLand++;
              }
            }
          }
          if (borderLand > 0) {
            failures.push(`${style}/${seaLevel}/${seed}: ${borderLand} land pixels in outer 3% border`);
          }

          // 2. Straight-line / wall-hugging detector: check the outer 14% along every wall for
          //    unnaturally straight coastline runs parallel to the map edge (guillotine bug!)
          const bandY = Math.floor(rows * 0.14);
          const bandX = Math.floor(cols * 0.14);
          let maxFlatHoriz = 0;
          for (const yRange of [[0, bandY], [rows - bandY, rows]] as const) {
            for (let j = yRange[0] + 1; j < yRange[1] - 1; j++) {
              let run = 0;
              for (let i = 1; i < cols - 1; i++) {
                const isCoast =
                  heights[j * cols + i] >= 0 &&
                  (heights[(j - 1) * cols + i] < 0 || heights[(j + 1) * cols + i] < 0);
                if (isCoast) {
                  run++;
                  if (run > maxFlatHoriz) maxFlatHoriz = run;
                } else {
                  run = 0;
                }
              }
            }
          }
          let maxFlatVert = 0;
          for (const xRange of [[0, bandX], [cols - bandX, cols]] as const) {
            for (let i = xRange[0] + 1; i < xRange[1] - 1; i++) {
              let run = 0;
              for (let j = 1; j < rows - 1; j++) {
                const isCoast =
                  heights[j * cols + i] >= 0 &&
                  (heights[j * cols + (i - 1)] < 0 || heights[j * cols + (i + 1)] < 0);
                if (isCoast) {
                  run++;
                  if (run > maxFlatVert) maxFlatVert = run;
                } else {
                  run = 0;
                }
              }
            }
          }
          if (maxFlatHoriz / cols > 0.12 || maxFlatVert / rows > 0.14) {
            failures.push(
              `${style}/${seaLevel}/${seed}: straight wall-hugging coastline run (H=${((maxFlatHoriz / cols) * 100).toFixed(1)}%, V=${((maxFlatVert / rows) * 100).toFixed(1)}%)`,
            );
          }

          // 3. Non-circular organic silhouette check: measure outer radius variance across 36 angles
          let sumX = 0;
          let sumY = 0;
          let landCount = 0;
          for (let j = 0; j < rows; j++) {
            for (let i = 0; i < cols; i++) {
              if (heights[j * cols + i] >= 0) {
                sumX += i / cols;
                sumY += j / rows;
                landCount++;
              }
            }
          }
          const cx = sumX / Math.max(1, landCount);
          const cy = sumY / Math.max(1, landCount);
          const maxR = new Float32Array(36);
          for (let j = 0; j < rows; j++) {
            for (let i = 0; i < cols; i++) {
              if (heights[j * cols + i] < 0) continue;
              const dx = i / cols - cx;
              const dy = j / rows - cy;
              const r = Math.hypot(dx, dy);
              const bin = Math.floor(((Math.atan2(dy, dx) + Math.PI) / (Math.PI * 2)) * 36) % 36;
              if (r > maxR[bin]) maxR[bin] = r;
            }
          }
          const rays = Array.from(maxR);
          const mean = rays.reduce((a, b) => a + b, 0) / rays.length;
          const variance = rays.reduce((a, b) => a + (b - mean) * (b - mean), 0) / rays.length;
          const cv = Math.sqrt(variance) / Math.max(0.001, mean);
          const cvMin = seaLevel === "low" || style === "inland_sea" ? 0.13 : 0.15;
          if (cv < cvMin) {
            failures.push(`${style}/${seaLevel}/${seed}: silhouette too circular (CV=${cv.toFixed(3)} < ${cvMin})`);
          }

          // 4. Inland Sea must actually have open water in the interior basin (even on Low sea level!)
          if (style === "inland_sea") {
            let centerWater = 0;
            const c0x = Math.floor(cols * 0.35);
            const c1x = Math.floor(cols * 0.65);
            const c0y = Math.floor(rows * 0.35);
            const c1y = Math.floor(rows * 0.65);
            for (let j = c0y; j < c1y; j++) {
              for (let i = c0x; i < c1x; i++) {
                if (heights[j * cols + i] < 0) centerWater++;
              }
            }
            if (centerWater < 25) {
              failures.push(`${style}/${seaLevel}/${seed}: inland sea filled in (only ${centerWater} water cells in center)`);
            }
          }
        }
      }
    }

    expect(failures).toEqual([]);
  }, 20000);

  it("produces diverse, jagged non-oblong silhouettes across Single Continent seeds", () => {
    const singleSeeds = [
      "hearth-alpha",
      "hearth-beta",
      "hearth-gamma",
      "hearth-delta",
      "hearth-epsilon",
      "hearth-zeta",
      "hearth-eta",
      "hearth-theta",
      "651027177",
      "1225786361",
    ];
    const cols = 160;
    const rows = 100;
    const aspects: number[] = [];
    const compactnessScores: number[] = [];

    for (const seed of singleSeeds) {
      const sim = simulateWorld(seed, "single", cols, rows, 960, 600, "temperate", "balanced");
      let minX = cols;
      let maxX = 0;
      let minY = rows;
      let maxY = 0;
      let area = 0;
      let coastEdges = 0;

      for (let j = 1; j < rows - 1; j++) {
        for (let i = 1; i < cols - 1; i++) {
          const k = j * cols + i;
          if (sim.heights[k] >= 0) {
            area++;
            if (i < minX) minX = i;
            if (i > maxX) maxX = i;
            if (j < minY) minY = j;
            if (j > maxY) maxY = j;
            if (sim.heights[k - 1] < 0) coastEdges++;
            if (sim.heights[k + 1] < 0) coastEdges++;
            if (sim.heights[k - cols] < 0) coastEdges++;
            if (sim.heights[k + cols] < 0) coastEdges++;
          }
        }
      }
      // Physical pixel bounding-box aspect on 960x600 canvas
      const spanW = ((maxX - minX) / cols) * 960;
      const spanH = ((maxY - minY) / rows) * 600;
      aspects.push(spanW / Math.max(1, spanH));
      // Isoperimetric coastline complexity: perimeter / sqrt(area) (circle ~ 3.54; jagged peninsular continent > 7.5)
      compactnessScores.push(coastEdges / Math.sqrt(Math.max(1, area)));
    }

    const minAspect = Math.min(...aspects);
    const maxAspect = Math.max(...aspects);
    // Single continent seeds must span genuine orientation/proportion variety (not locked to a fixed horizontal oblong)
    expect(maxAspect - minAspect).toBeGreaterThan(0.32);
    for (const score of compactnessScores) {
      expect(score).toBeGreaterThan(7.5);
    }
  });

  it("maintains spatially coherent regional biomes with zero impossible climate adjacencies", () => {
    const cols = 192;
    const rows = 120;
    for (const style of ["single", "continents"] as const) {
      const sim = simulateWorld("climate-coherence-seed", style, cols, rows, 960, 600, "temperate", "balanced");
      let impossibleEdges = 0;
      let sameBiomeNeighbors = 0;
      let totalLandEdges = 0;

      for (let j = 1; j < rows - 1; j++) {
        for (let i = 1; i < cols - 1; i++) {
          const k = j * cols + i;
          if (sim.heights[k] < 0) continue;
          const b0 = sim.biome[k];
          for (const nk of [k + 1, k + cols]) {
            if (sim.heights[nk] < 0) continue;
            const b1 = sim.biome[nk];
            totalLandEdges++;
            if (b0 === b1) sameBiomeNeighbors++;
            // Polar Glacier (0) must never directly touch Sand Desert (9) or Rainforest (5)
            const pairMin = Math.min(b0, b1);
            const pairMax = Math.max(b0, b1);
            if (pairMin === 0 && (pairMax === 5 || pairMax === 9)) {
              impossibleEdges++;
            }
          }
        }
      }

      expect(impossibleEdges).toBe(0);
      // Coherent regions rather than noisy per-cell confetti (>82% of adjacent land cells share the same regional biome)
      expect(sameBiomeNeighbors / Math.max(1, totalLandEdges)).toBeGreaterThan(0.82);
    }
  });
});

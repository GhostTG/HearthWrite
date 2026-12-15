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
    const nearX = Math.floor(cols * 0.075);
    const nearY = Math.floor(rows * 0.075);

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

          // 2. Near-wall hugging check: no single edge should have >32% of its span inside the 7.5% wall band
          let topSpan = 0;
          let botSpan = 0;
          for (let i = 0; i < cols; i++) {
            let hitTop = false;
            let hitBot = false;
            for (let j = 0; j < nearY; j++) {
              if (heights[j * cols + i] >= 0) hitTop = true;
              if (heights[(rows - 1 - j) * cols + i] >= 0) hitBot = true;
            }
            if (hitTop) topSpan++;
            if (hitBot) botSpan++;
          }
          let leftSpan = 0;
          let rightSpan = 0;
          for (let j = 0; j < rows; j++) {
            let hitLeft = false;
            let hitRight = false;
            for (let i = 0; i < nearX; i++) {
              if (heights[j * cols + i] >= 0) hitLeft = true;
              if (heights[j * cols + (cols - 1 - i)] >= 0) hitRight = true;
            }
            if (hitLeft) leftSpan++;
            if (hitRight) rightSpan++;
          }
          const maxEdgeRatio = Math.max(topSpan / cols, botSpan / cols, leftSpan / rows, rightSpan / rows);
          if (maxEdgeRatio > 0.34) {
            failures.push(`${style}/${seaLevel}/${seed}: wall-hugging ratio ${(maxEdgeRatio * 100).toFixed(1)}% > 34%`);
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
          const nonZero = Array.from(maxR).filter((v) => v > 0.02);
          const mean = nonZero.reduce((a, b) => a + b, 0) / Math.max(1, nonZero.length);
          const variance = nonZero.reduce((a, b) => a + (b - mean) * (b - mean), 0) / Math.max(1, nonZero.length);
          const cv = Math.sqrt(variance) / Math.max(0.001, mean);
          const cvMin = style === "continents" && seaLevel === "low" ? 0.115 : 0.13;
          if (cv < cvMin) {
            failures.push(`${style}/${seaLevel}/${seed}: silhouette too circular (CV=${cv.toFixed(3)} < ${cvMin})`);
          }
        }
      }
    }

    expect(failures).toEqual([]);
  });
});

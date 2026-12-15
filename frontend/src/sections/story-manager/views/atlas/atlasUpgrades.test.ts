import { describe, expect, it } from "vitest";
import { parseSculptOps, serializeSculptOps, snapVertexToGeography, type SculptOp } from "./worldSculpt";
import { simulateWorld } from "./worldSim";
import { curvedLabelSvgPath } from "./worldTypography";

describe("Atlas Upgrades A & B invariants", () => {
  it("serializes and parses stamp brush ops cleanly without data loss", () => {
    const ops: SculptOp[] = [
      { k: "stamp", x: 0.42123, y: 0.55345, r: 0.055, s: 0.65, st: "citadel" },
      { k: "stamp", x: 0.612, y: 0.388, r: 0.048, s: 0.65, st: "volcano" },
    ];
    const raw = serializeSculptOps(ops);
    const parsed = parseSculptOps(raw);
    expect(parsed).toHaveLength(2);
    expect(parsed[0].k).toBe("stamp");
    expect(parsed[0].st).toBe("citadel");
    expect(parsed[1].st).toBe("volcano");
  });

  it("snaps region vertices near a coastline onto the actual land/sea boundary", () => {
    const sim = simulateWorld("snap-test-seed", "single", 200, 125, 960, 600);
    // Find a coastal cell
    let coastX = -1;
    let coastY = -1;
    for (let j = 10; j < sim.rows - 10 && coastX < 0; j++) {
      for (let i = 10; i < sim.cols - 10; i++) {
        const k = j * sim.cols + i;
        if (sim.heights[k] >= 0 && sim.heights[k - 1] < 0) {
          coastX = (i / (sim.cols - 1)) * 100;
          coastY = (j / (sim.rows - 1)) * 100;
          break;
        }
      }
    }
    expect(coastX).toBeGreaterThan(0);
    // Offset slightly into water by 1.5% and verify snap pulls it onto a genuine coastline cell
    const [sx, sy] = snapVertexToGeography(sim, coastX - 1.5, coastY, 4.5);
    const si = Math.round((sx / 100) * (sim.cols - 1));
    const sj = Math.round((sy / 100) * (sim.rows - 1));
    const sk = sj * sim.cols + si;
    expect(sim.heights[sk]).toBeGreaterThanOrEqual(0);
    const touchesSea =
      sim.heights[sk - 1] < 0 ||
      sim.heights[sk + 1] < 0 ||
      sim.heights[sk - sim.cols] < 0 ||
      sim.heights[sk + sim.cols] < 0;
    expect(touchesSea).toBe(true);
    expect(Math.hypot(sx - (coastX - 1.5), sy - coastY)).toBeLessThanOrEqual(4.5);
  });

  it("generates symmetric quadratic Bezier SVG paths for curved labels", () => {
    const up = curvedLabelSvgPath("The Whispering Sea", 0.75, 16);
    const down = curvedLabelSvgPath("The Whispering Sea", -0.75, 16);
    expect(up.d).toContain("Q 0 -");
    expect(down.d).toContain("Q 0 ");
    expect(up.width).toBeGreaterThan(100);
  });
});

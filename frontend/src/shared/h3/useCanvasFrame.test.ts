import { describe, expect, it } from "vitest";
import { clampFrameOrigin } from "./useCanvasFrame";

describe("clampFrameOrigin", () => {
  const viewport = { width: 800, height: 600 };

  it("locks origin to 0,0 when scale is at or below 1", () => {
    expect(clampFrameOrigin({ x: 120, y: -80 }, 1, viewport)).toEqual({ x: 0, y: 0 });
    expect(clampFrameOrigin({ x: -50, y: 40 }, 0.5, viewport)).toEqual({ x: 0, y: 0 });
  });

  it("clamps pan inside scaled map edges when zoomed in", () => {
    // At 2x scale on 800x600, valid x is [-800, 0] and valid y is [-600, 0]
    expect(clampFrameOrigin({ x: 50, y: 20 }, 2, viewport)).toEqual({ x: 0, y: 0 });
    expect(clampFrameOrigin({ x: -1200, y: -900 }, 2, viewport)).toEqual({ x: -800, y: -600 });
    expect(clampFrameOrigin({ x: -240, y: -150 }, 2, viewport)).toEqual({ x: -240, y: -150 });
  });

  it("passes origin through unchanged when bounds are unavailable", () => {
    expect(clampFrameOrigin({ x: -40, y: 15 }, 1.5, null)).toEqual({ x: -40, y: 15 });
  });
});

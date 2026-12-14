import { describe, expect, it } from "vitest";
import { hexToHsv, hsvToHex, parsePinPresets, routeDistanceKm, travelEstimates, validHexColor } from "./atlasMeasure";

describe("atlasMeasure", () => {
  it("validates 6-digit hex colors and deduplicates presets", () => {
    expect(validHexColor("#B85C3A")).toBe("#b85c3a");
    expect(validHexColor("red")).toBe("");
    expect(parsePinPresets("#b85c3a, #4A90E2, invalid, #B85C3A")).toEqual(["#b85c3a", "#4a90e2"]);
  });

  it("computes route distance and travel estimates", () => {
    const km = routeDistanceKm([[0, 50], [50, 50]], 1000);
    expect(km).toBe(500);
    expect(travelEstimates(km)).toEqual({ footDays: 16.7, horseDays: 8.3, shipDays: 2.8 });
  });

  it("round-trips HSV and hex colors for the full colour wheel", () => {
    const [h, s, v] = hexToHsv("#b85c3a");
    expect(h).toBeGreaterThanOrEqual(14);
    expect(h).toBeLessThanOrEqual(18);
    expect(hsvToHex(h, s, v)).toBe("#b85c3a");
    expect(hsvToHex(120, 1, 1)).toBe("#00ff00");
  });
});

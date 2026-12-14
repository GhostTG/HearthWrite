import { describe, expect, it } from "vitest";
import { parsePinPresets, routeDistanceKm, travelEstimates, validHexColor } from "./atlasMeasure";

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
});

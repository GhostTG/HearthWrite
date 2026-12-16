import { describe, expect, it } from "vitest";
import colorFixtures from "../../../../tokens/palettes/colorFixtures.json";
import {
  labelFontSizeOf, labelFontStyleOf, labelRotationOf, PIN_ICONS, pinIconOf,
  routeCurvedOf, routeLineStyleOf, routeMidpoint, smoothRoutePath, straightRoutePath,
} from "../mapMarkers";
import { hexToHsv, hsvToHex, parsePinPresets, routeDistanceKm, travelEstimates, validHexColor } from "./atlasMeasure";

const { clayAccent, uppercaseClayAccent, blue, uppercaseBlue, green } = colorFixtures.atlas;

describe("atlasMeasure", () => {
  it("validates 6-digit hex colors and deduplicates presets", () => {
    expect(validHexColor(uppercaseClayAccent)).toBe(clayAccent);
    expect(validHexColor("red")).toBe("");
    expect(parsePinPresets(`${clayAccent}, ${uppercaseBlue}, invalid, ${uppercaseClayAccent}`)).toEqual([clayAccent, blue]);
  });

  it("computes route distance and travel estimates", () => {
    const km = routeDistanceKm([[0, 50], [50, 50]], 1000);
    expect(km).toBe(500);
    expect(travelEstimates(km)).toEqual({ footDays: 16.7, horseDays: 8.3, shipDays: 2.8 });
  });

  it("round-trips HSV and hex colors for the full colour wheel", () => {
    const [h, s, v] = hexToHsv(clayAccent);
    expect(h).toBeGreaterThanOrEqual(14);
    expect(h).toBeLessThanOrEqual(18);
    expect(hsvToHex(h, s, v)).toBe(clayAccent);
    expect(hsvToHex(120, 1, 1)).toBe(green);
  });

  it("validates cartography pin icons, route curves/styles, and label typography attrs", () => {
    expect(PIN_ICONS.map((p) => p.id)).toEqual(["city", "keep", "port", "ruin", "camp", "peak", "shrine", "hazard"]);
    expect(pinIconOf("keep")).toBe("keep");
    expect(pinIconOf("unknown")).toBe("city");

    expect(routeCurvedOf({})).toBe(true);
    expect(routeCurvedOf({ curve: "0" })).toBe(false);
    expect(routeLineStyleOf({ line_style: "dotted" })).toBe("dotted");
    expect(routeLineStyleOf({ style: "dashed" })).toBe("dashed");
    expect(routeLineStyleOf({})).toBe("solid");
    expect(straightRoutePath([[10, 20], [50, 40]])).toBe("M 10 20 L 50 40");
    expect(smoothRoutePath([[10, 20], [40, 50], [80, 20]])).toContain("C ");
    expect(routeMidpoint([[10, 50], [90, 50]])).toEqual([50, 50]);

    expect(labelFontSizeOf("lg")).toBe("lg");
    expect(labelFontSizeOf("xl")).toBe("md");
    expect(labelFontStyleOf("caps")).toBe("caps");
    expect(labelFontStyleOf("bold")).toBe("serif");
    expect(labelRotationOf("-60")).toBe(-45);
    expect(labelRotationOf("18.4")).toBe(18);
    expect(labelRotationOf("bad")).toBe(0);
  });
});

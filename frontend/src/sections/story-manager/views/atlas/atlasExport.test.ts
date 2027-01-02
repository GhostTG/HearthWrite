import fs from "node:fs";
import path from "node:path";
import { afterEach, describe, expect, it, vi } from "vitest";
import {
  capture3DCanvasSnapshot,
  computeCalibratedScaleBar,
  computeExportMapRect,
  exportAtlasPrintPng,
  truncateTextToWidth,
  type AtlasExportMarker,
} from "./atlasExport";
import { buildAtlasSvgMarkup, exportAtlasSvg } from "./atlasExportSvg";
import { DEFAULT_ATLAS_PACKS, normalizeAtlasEntitlements } from "./atlasPacks";
import { resolveStarterTemplateConfig, STARTER_WORLD_TEMPLATES } from "./atlasTemplates";
import { groupOutlinerOps, removeOutlinerEntry } from "./AtlasWorkstationPanels";
import type { SculptOp } from "./worldSculpt";

const SAMPLE_MARKERS: AtlasExportMarker[] = [
  {
    id: 1,
    name: "Kingdom of Solmere",
    kind: "region",
    x: 30,
    y: 35,
    points: [[15, 20], [45, 20], [45, 50], [15, 50]],
    swatch: "gold",
    shown: true,
  },
  {
    id: 2,
    name: "King’s Highroad",
    kind: "route",
    x: 50,
    y: 45,
    points: [[20, 40], [50, 30], [80, 55]],
    swatch: "accent",
    curve: true,
    lineStyle: "dashed",
    shown: true,
  },
  {
    id: 3,
    name: "Sunspire Citadel",
    kind: "pin",
    x: 24,
    y: 38,
    points: [],
    swatch: "gold",
    icon: "keep",
    shown: true,
  },
  {
    id: 4,
    name: "Whispering Sea",
    kind: "label",
    x: 62,
    y: 72,
    points: [],
    swatch: "info",
    fontSize: "lg",
    fontStyle: "italic",
    rotation: -6,
    labelCurve: 0.65,
    shown: true,
  },
];

describe("Atlas Commercial Export & Scale Calibration", () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it("calibrates scale bar accurately across sub-km floorplans, cities, and world maps", () => {
    const mapRect = computeExportMapRect(3840, 2160, 52);

    const smallRoom = computeCalibratedScaleBar(0.5, mapRect.w, 320);
    expect(smallRoom.label).toBe("50 m");
    expect(smallRoom.distanceKm).toBeCloseTo(0.05, 4);
    expect(smallRoom.barPx).toBeCloseTo((0.05 / 0.5) * mapRect.w, 0);

    const campus = computeCalibratedScaleBar(1, mapRect.w, 320);
    expect(campus.label).toBe("100 m");
    expect(campus.distanceKm).toBeCloseTo(0.1, 4);

    const town = computeCalibratedScaleBar(2.5, mapRect.w, 320);
    expect(town.label).toBe("250 m");

    const city = computeCalibratedScaleBar(5, mapRect.w, 320);
    expect(city.label).toBe("500 m");

    const valley = computeCalibratedScaleBar(10, mapRect.w, 320);
    expect(valley.label).toBe("1 km");

    const duchy = computeCalibratedScaleBar(50, mapRect.w, 320);
    expect(duchy.label).toBe("5 km");

    const realm = computeCalibratedScaleBar(100, mapRect.w, 320);
    expect(realm.label).toBe("10 km");

    const world = computeCalibratedScaleBar(2400, mapRect.w, 320);
    expect(world.label).toBe("250 km");
    expect(world.barPx).toBeCloseTo((250 / 2400) * mapRect.w, 0);
  });

  it("truncates long cartouche titles cleanly with ellipsis without overflowing maxWidth", () => {
    const measure = (s: string) => s.length * 20;
    expect(truncateTextToWidth("Solmere", 400, measure)).toBe("Solmere");
    const longTitle = "The Grand Imperial Cartographic Atlas of the Seven Northern Kingdoms & Outer Isles";
    const fitted = truncateTextToWidth(longTitle, 320, measure);
    expect(fitted.endsWith("…")).toBe(true);
    expect(measure(fitted)).toBeLessThanOrEqual(320);
  });

  it("generates print-ready vector SVG with embedded base plate, regions, Catmull-Rom routes, curved textPath labels, pins, compass, cartouche, and calibrated scale bar", () => {
    const svg = buildAtlasSvgMarkup({
      width: 3840,
      height: 2160,
      title: "Chronicles of Solmere & the Endless Whispering Coastlines of the High Realm",
      mapWidthKm: 1,
      grayscale: false,
      cartouche: true,
      bookGutter: true,
      markers: SAMPLE_MARKERS,
      baseImageHref: "data:image/png;base64,iVBORw0KGgo=",
    });

    expect(svg).toContain('xmlns="http://www.w3.org/2000/svg"');
    expect(svg).toContain('<image href="data:image/png;base64,iVBORw0KGgo="');
    expect(svg).toContain('<g id="atlas-regions"><polygon ');
    expect(svg).toContain('<g id="atlas-routes"><path d="M ');
    expect(svg).toContain(" C "); // smooth Catmull-Rom cubic Bezier segments
    expect(svg).toContain("stroke-dasharray=");
    expect(svg).toContain('<g id="atlas-pins">');
    expect(svg).toContain('<path id="atlas-svg-curve-4"');
    expect(svg).toContain('<textPath href="#atlas-svg-curve-4" startOffset="50%">Whispering Sea</textPath>');
    expect(svg).toContain('<g id="atlas-compass-rose"');
    expect(svg).toContain('<g id="atlas-cartouche">');
    expect(svg).toContain('<g id="atlas-scale-bar">');
    expect(svg).toContain(">100 m</text>");
    // Preview-only book gutter is NEVER burned into downloaded SVG print files
    expect(svg).not.toContain("gutter");
    expect(svg).not.toContain("184, 92, 58");
  });

  it("excludes book gutter from exported PNG and downloads via async toBlob + createObjectURL", async () => {
    const recordedStyles: string[] = [];
    const fillTextCalls: Array<{ text: string; maxWidth?: number }> = [];
    const mockCtx = {
      fillStyle: "",
      strokeStyle: "",
      lineWidth: 1,
      lineCap: "butt",
      lineJoin: "miter",
      globalAlpha: 1,
      font: "",
      textAlign: "left",
      textBaseline: "alphabetic",
      filter: "none",
      imageSmoothingEnabled: true,
      imageSmoothingQuality: "high",
      shadowColor: "",
      shadowBlur: 0,
      shadowOffsetY: 0,
      save: vi.fn(),
      restore: vi.fn(),
      beginPath: vi.fn(),
      closePath: vi.fn(),
      moveTo: vi.fn(),
      lineTo: vi.fn(),
      bezierCurveTo: vi.fn(),
      arc: vi.fn(),
      rect: vi.fn(),
      roundRect: vi.fn(),
      clip: vi.fn(),
      fill: vi.fn(),
      stroke: vi.fn(),
      fillRect: vi.fn(() => { recordedStyles.push(String(mockCtx.fillStyle)); }),
      strokeRect: vi.fn(() => { recordedStyles.push(String(mockCtx.strokeStyle)); }),
      drawImage: vi.fn(),
      translate: vi.fn(),
      rotate: vi.fn(),
      scale: vi.fn(),
      setLineDash: vi.fn(),
      measureText: (t: string) => ({ width: t.length * 36 }),
      fillText: vi.fn((text: string, _x: number, _y: number, maxWidth?: number) => {
        fillTextCalls.push({ text, maxWidth });
      }),
      strokeText: vi.fn(),
    };

    const clickedLinks: Array<{ href: string; download: string }> = [];
    const toBlobSpy = vi.fn((cb: BlobCallback) => cb(new Blob(["png"], { type: "image/png" })));
    const toDataUrlSpy = vi.fn(() => "data:image/png;base64,fallback");

    vi.stubGlobal("document", {
      createElement: (tag: string) => {
        if (tag === "canvas") {
          return {
            width: 0,
            height: 0,
            getContext: () => mockCtx,
            toBlob: toBlobSpy,
            toDataURL: toDataUrlSpy,
          };
        }
        const link = { href: "", download: "", click: () => clickedLinks.push({ href: link.href, download: link.download }) };
        return link;
      },
      querySelector: () => null,
    });

    const createUrlSpy = vi.spyOn(URL, "createObjectURL").mockReturnValue("blob:hw-atlas-test");
    const revokeUrlSpy = vi.spyOn(URL, "revokeObjectURL").mockImplementation(() => {});
    vi.useFakeTimers();

    try {
      const result = await exportAtlasPrintPng({
        title: "A Very Long Imperial Atlas Title That Must Be Truncated Inside The Print Cartouche Box",
        mapWidthKm: 1,
        grayscale: false,
        cartouche: true,
        bookGutter: true,
        markers: SAMPLE_MARKERS,
        download: true,
      });

      expect(result).toBe("blob:hw-atlas-test");
      expect(toBlobSpy).toHaveBeenCalledTimes(1);
      expect(toDataUrlSpy).not.toHaveBeenCalled();
      expect(createUrlSpy).toHaveBeenCalledTimes(1);
      expect(clickedLinks).toHaveLength(1);
      expect(clickedLinks[0].download).toContain("-4k-print.png");

      // Cartouche title received explicit maxWidth and ellipsis truncation
      const cartoucheCall = fillTextCalls.find((c) => c.maxWidth !== undefined);
      expect(cartoucheCall).toBeDefined();
      expect(cartoucheCall!.text.endsWith("…")).toBe(true);

      // Calibrated scale bar shows "100 m" instead of clamping 1 km maps to "10 km"
      expect(fillTextCalls.some((c) => c.text === "100 m")).toBe(true);
      expect(fillTextCalls.some((c) => c.text === "10 km")).toBe(false);

      // Book gutter red stripe was NEVER painted onto the print PNG
      expect(recordedStyles.some((s) => s.includes("184, 92, 58"))).toBe(false);

      // SVG download also uses Blob + object URL + revokeObjectURL
      await exportAtlasSvg({
        title: "Solmere",
        mapWidthKm: 5,
        grayscale: false,
        cartouche: true,
        markers: SAMPLE_MARKERS,
        baseImageHref: "data:image/png;base64,abc",
        download: true,
      });
      expect(clickedLinks[1].download).toBe("solmere-print-vector.svg");

      vi.advanceTimersByTime(1100);
      expect(revokeUrlSpy).toHaveBeenCalledWith("blob:hw-atlas-test");
    } finally {
      vi.useRealTimers();
    }
  });

  it("honors the shared __hwCapture3D snapshot contract in 3D view mode", () => {
    const hiResCanvas = { width: 3840, height: 2160 } as HTMLCanvasElement;
    const captureFn = vi.fn(() => hiResCanvas);
    const glCanvas = { __hwCapture3D: captureFn } as unknown as HTMLCanvasElement;
    const host = {
      querySelector: (sel: string) => (sel === "canvas.atlas-3d-gl" ? glCanvas : null),
    } as unknown as HTMLElement;

    const snap = capture3DCanvasSnapshot(host, 3840, 2160);
    expect(captureFn).toHaveBeenCalledWith(3840, 2160);
    expect(snap).toBe(hiResCanvas);
  });

  it("keeps zero raw rgba() color literals in atlasExport*.ts files", () => {
    for (const file of ["atlasExport.ts", "atlasExportOverlay.ts", "atlasExportSvg.ts"]) {
      const src = fs.readFileSync(path.resolve(__dirname, file), "utf8");
      expect(src, `${file} must use ATLAS_EXPORT_COLORS tokens instead of raw rgba()`).not.toMatch(/rgba?\s*\(/);
    }
  });
});

describe("Atlas Workstation Polish, Outliner Grouping & Pack/Template Hygiene", () => {
  it("groups multi-dab terrain brush strokes by gid in the Outliner and deletes full strokes cleanly", () => {
    const ops: SculptOp[] = [
      { id: "b0", k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 },
      { id: "h1", k: "city_house", x: 0.2, y: 0.2, r: 0.04, s: 1 },
      { id: "d1", gid: "stk_1", k: "raise", x: 0.3, y: 0.4, r: 0.05, s: 0.65 },
      { id: "d2", gid: "stk_1", k: "raise", x: 0.35, y: 0.42, r: 0.05, s: 0.65 },
      { id: "d3", gid: "stk_1", k: "raise", x: 0.4, y: 0.44, r: 0.05, s: 0.65 },
      { id: "clr1", gid: "procmod_1", k: "clear_zone", x: 0.6, y: 0.6, r: 0.04, s: 1 },
      { id: "lift1", gid: "procmod_1", k: "city_tower", x: 0.62, y: 0.61, r: 0.04, s: 1 },
    ];

    const grouped = groupOutlinerOps(ops);
    expect(grouped).toHaveLength(3);
    // Newest first: lifted tower, grouped raise stroke (3 dabs), single house
    expect(grouped[0]).toMatchObject({ selectId: "lift1", count: 1 });
    expect(grouped[1]).toMatchObject({ gid: "stk_1", count: 3, opIds: ["d3", "d2", "d1"] });
    expect(grouped[2]).toMatchObject({ selectId: "h1", count: 1 });

    // Deleting the grouped stroke removes all 3 dabs while leaving other ops untouched
    const afterStrokeDelete = removeOutlinerEntry(ops, grouped[1]);
    expect(afterStrokeDelete.some((o) => o.gid === "stk_1")).toBe(false);
    expect(afterStrokeDelete.some((o) => o.id === "h1")).toBe(true);
    expect(afterStrokeDelete.some((o) => o.id === "lift1")).toBe(true);
  });

  it("normalizes stale solar/planetary preset IDs to orbital/planet and aligns pack copy", () => {
    const standalone = normalizeAtlasEntitlements(null);
    expect(standalone.unlockedPresets).toContain("orbital");
    expect(standalone.unlockedPresets).toContain("planet");
    expect(standalone.unlockedPresets).not.toContain("solar");
    expect(standalone.unlockedPresets).not.toContain("planetary");

    const fromLegacy = normalizeAtlasEntitlements({
      authorPremium: false,
      unlockedPresets: ["world", "solar", "planetary", "orbital"],
    });
    expect(fromLegacy.unlockedPresets).toEqual(["world", "orbital", "planet"]);

    const printPack = DEFAULT_ATLAS_PACKS.find((p) => p.id === "atlas-print-lore");
    expect(printPack?.summary).toContain("SVG");
    expect(printPack?.summary).not.toContain("chapter embeds");
  });

  it("surfaces requiresUnlock and coherent keep fallback for Dungeon Delve on free accounts", () => {
    const freeUser = normalizeAtlasEntitlements({
      authorPremium: false,
      unlockedSettings: ["fantasy", "custom"],
      unlockedPresets: ["world", "city", "floorplan", "orbital", "planet", "image"],
    });
    const dungeonTpl = STARTER_WORLD_TEMPLATES.find((t) => t.id === "dungeon-delve")!;
    const resolved = resolveStarterTemplateConfig(dungeonTpl, freeUser);

    expect(resolved.requiresUnlock).toBe(true);
    expect(resolved.requiredPackId).toBe("atlas-dungeon");
    expect(resolved.isFallback).toBe(true);
    expect(resolved.preset).toBe("floorplan");
    expect(resolved.style).toBe("keep");
    expect(resolved.style).not.toBe("bunker");
    expect(resolved.name).toBe("Sunken Keep Vault");
    expect(resolved.markers.every((m) => !/cavern/i.test(m.summary))).toBe(true);
  });
});

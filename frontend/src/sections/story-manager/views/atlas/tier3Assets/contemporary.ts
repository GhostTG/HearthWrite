import type { Tier3AssetSpec } from "../tier3Cartography";
import {
  l4Box34,
  l4BroadleafTree,
  l4CastShadowRect,
  l4ContactShadow,
  l4Cylinder34,
  l4Dome34,
  l4GlowBloom,
  l4MetalPanel,
  l4OctagonFountain34,
  l4PitchedBuilding34,
  l4WoodPlanks,
} from "./level4Primitives";

/* ============================================================================
   Level 4 Contemporary Urban & Suburban Procedural Library — 40 Distinct Assets
   3/4 building elevations with lit/reflective glass facades, rooftop HVAC &
   skylight details, painterly park trees, octagonal plaza fountains, and
   grounded cast shadows.
============================================================================ */

const CON_OUTLINE = "#1a2028";

function drawUrbanBlock34(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  wallH: number,
  roofLight: string,
  roofDark: string,
  facadeColor: string,
  opts: {
    glassFacade?: boolean;
    hvac?: boolean;
    skylight?: boolean;
    windowRows?: number;
    rng?: () => number;
  } = {},
): void {
  l4Box34(ctx, x, y, w, h, wallH, roofLight, roofDark, facadeColor, CON_OUTLINE, 1.5);

  // Recessed parapet roof edge
  if (w > 16 && h > 14) {
    ctx.strokeStyle = "rgba(255, 255, 255, 0.22)";
    ctx.lineWidth = 1.0;
    ctx.strokeRect(x + 3, y + 3, w - 6, h - 6);
  }

  // Facade glass windows (reflective blue-slate + warm lit interior panes)
  const fy = y + h;
  const rows = opts.windowRows ?? (wallH >= 14 ? 2 : 1);
  const cols = Math.max(2, Math.min(8, Math.floor(w / 9)));
  const padX = w * 0.08;
  const usableW = w - padX * 2;
  const cellW = usableW / cols;
  const ww = Math.max(2.4, cellW * 0.64);
  const wh = Math.max(2.2, (wallH * 0.66) / rows);
  const rowGap = (wallH - wh * rows) / (rows + 1);
  const rng = opts.rng;

  for (let r = 0; r < rows; r++) {
    const wy = fy + rowGap + r * (wh + rowGap);
    for (let c = 0; c < cols; c++) {
      const wx = x + padX + c * cellW + (cellW - ww) * 0.5;
      const lit = rng ? rng() > 0.62 : (r + c) % 3 === 0;
      if (opts.glassFacade) {
        ctx.fillStyle = lit ? "#ffe09a" : "#74b2cc";
      } else {
        ctx.fillStyle = lit ? "#ffd884" : "#3a566a";
      }
      ctx.fillRect(wx, wy, ww, wh);
      ctx.strokeStyle = "rgba(18, 26, 34, 0.45)";
      ctx.lineWidth = 0.6;
      ctx.strokeRect(wx, wy, ww, wh);
    }
  }

  // Rooftop HVAC & mechanical penthouse
  if (opts.hvac && w > 18 && h > 14) {
    const hw = Math.max(5, w * 0.2);
    const hh = Math.max(4.5, h * 0.24);
    l4MetalPanel(ctx, x + w * 0.14, y + h * 0.18, hw, hh, "#a8b4be", "#6c7884");
    // Cooling fan grille
    ctx.fillStyle = "#2b343e";
    ctx.beginPath();
    ctx.arc(x + w * 0.14 + hw * 0.5, y + h * 0.18 + hh * 0.5, Math.min(hw, hh) * 0.28, 0, Math.PI * 2);
    ctx.fill();
  }

  // Rooftop glass skylight
  if (opts.skylight && w > 20 && h > 16) {
    const sw = w * 0.34;
    const sh = h * 0.26;
    l4MetalPanel(ctx, x + w * 0.52, y + h * 0.36, sw, sh, "#92d4e8", "#4886a0");
  }
}

export const TIER3_CONTEMPORARY_ASSETS: readonly Tier3AssetSpec[] = [
  {
    id: "con_midrise_block",
    name: "Urban Midrise Block",
    category: "contemporary",
    domain: "building",
    footprintM: [24, 18],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.54, s * 0.22, "#c6ccd0", "#969ea6", "#7a848e", {
        hvac: true,
        skylight: true,
        windowRows: 2,
        rng,
      });
    },
  },
  {
    id: "con_apartment_lwing",
    name: "L-Wing Apartment Complex",
    category: "contemporary",
    domain: "building",
    footprintM: [28, 22],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.28, s * 0.18, "#d2c4b2", "#a89886", "#8c7a68", {
        hvac: true,
        windowRows: 2,
        rng,
      });
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.1, s * 0.36, s * 0.36, s * 0.18, "#d2c4b2", "#a89886", "#8c7a68", {
        hvac: false,
        skylight: true,
        windowRows: 2,
        rng,
      });
      // Landscaped courtyard pocket tree
      l4BroadleafTree(ctx, s * 0.18, s * 0.14, s * 0.14, "oak", rng, false);
    },
  },
  {
    id: "con_glass_tower",
    name: "Glass Office Highrise",
    category: "contemporary",
    domain: "building",
    footprintM: [22, 22],
    draw: (ctx, s, rng) => {
      // Lower podium
      drawUrbanBlock34(ctx, -s * 0.38, -s * 0.34, s * 0.76, s * 0.5, s * 0.22, "#8ca8ba", "#5d7a8e", "#3c627a", {
        glassFacade: true,
        windowRows: 3,
        rng,
      });
      // Upper stepped glass tower
      drawUrbanBlock34(ctx, -s * 0.24, -s * 0.42, s * 0.48, s * 0.36, s * 0.2, "#a8c8da", "#6c92aa", "#4a7894", {
        glassFacade: true,
        hvac: true,
        windowRows: 2,
        rng,
      });
    },
  },
  {
    id: "con_suburban_house",
    name: "Suburban Pitched Home",
    category: "contemporary",
    domain: "building",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      // Concrete driveway apron
      ctx.fillStyle = "#b4b8bc";
      ctx.fillRect(s * 0.08, s * 0.18, s * 0.26, s * 0.24);
      l4PitchedBuilding34(ctx, -s * 0.38, -s * 0.3, s * 0.76, s * 0.44, s * 0.18, "slate", true, {
        facadeColor: "#ded8cc",
        timberFrame: false,
        litWindows: true,
        chimney: true,
        rng,
      });
    },
  },
  {
    id: "con_courtyard_school",
    name: "Courtyard School Campus",
    category: "contemporary",
    domain: "civic",
    footprintM: [34, 24],
    draw: (ctx, s, rng) => {
      // Central green quad
      ctx.fillStyle = "#6e9858";
      ctx.fillRect(-s * 0.3, -s * 0.22, s * 0.62, s * 0.44);
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.38, s * 0.92, s * 0.18, s * 0.12, "#d0c0aa", "#a6947e", "#8c7a64", {
        windowRows: 1,
        rng,
      });
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.2, s * 0.2, s * 0.34, s * 0.12, "#d0c0aa", "#a6947e", "#8c7a64", {
        windowRows: 1,
        rng,
      });
      drawUrbanBlock34(ctx, -s * 0.46, s * 0.14, s * 0.92, s * 0.18, s * 0.12, "#d0c0aa", "#a6947e", "#8c7a64", {
        hvac: true,
        windowRows: 1,
        rng,
      });
      l4BroadleafTree(ctx, s * 0.12, -s * 0.02, s * 0.12, "oak", rng, false);
    },
  },
  {
    id: "con_shopping_plaza",
    name: "Commercial Strip Plaza",
    category: "contemporary",
    domain: "building",
    footprintM: [30, 14],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.28, s * 0.92, s * 0.42, s * 0.16, "#d2cec6", "#a8a298", "#888278", {
        hvac: true,
        skylight: true,
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Colored storefront awnings along south edge
      const awningCols = ["#b84e3c", "#3d768e", "#c6903c", "#4b825e"];
      const aw = (s * 0.88) / 4;
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = awningCols[i];
        ctx.fillRect(-s * 0.44 + i * aw + 1, s * 0.14, aw - 2, s * 0.055);
      }
    },
  },
  {
    id: "con_parking_lot",
    name: "Striped Parking Lot",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [24, 16],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.62;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.03, "#686e74", "#545a60", "#3a4046", CON_OUTLINE, 2);
      // Stall markings
      ctx.strokeStyle = "rgba(242, 244, 240, 0.7)";
      ctx.lineWidth = 1.0;
      for (let x = -w * 0.36; x <= w * 0.38; x += w * 0.14) {
        ctx.beginPath();
        ctx.moveTo(x, -h * 0.42);
        ctx.lineTo(x, -h * 0.14);
        ctx.moveTo(x, h * 0.14);
        ctx.lineTo(x, h * 0.42);
        ctx.stroke();
      }
      // Parked cars in a few stalls
      const carCols = ["#4a6e86", "#b84e3e", "#d4d8dc"];
      for (let i = 0; i < 3; i++) {
        const cx = -w * 0.32 + i * w * 0.28;
        l4Box34(ctx, cx, -h * 0.36, w * 0.1, h * 0.2, s * 0.03, carCols[i], carCols[i], "#2a343e", CON_OUTLINE, 2);
      }
      // Landscaped corner island tree
      l4BroadleafTree(ctx, w * 0.38, h * 0.28, s * 0.1, "oak", rng, false);
    },
  },
  {
    id: "con_steel_bridge",
    name: "Steel Truss Bridge",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [24, 8],
    draw: (ctx, s) => {
      const w = s * 0.92;
      const h = s * 0.34;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.08, 4, 8, 0.44);
      // Asphalt deck
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#7c848c", "#5d646c", "#3e464e", CON_OUTLINE, 1);
      // Dashed yellow road centerline
      ctx.strokeStyle = "#e6bc4a";
      ctx.lineWidth = 1.4;
      ctx.setLineDash([5, 5]);
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, 0);
      ctx.lineTo(w * 0.46, 0);
      ctx.stroke();
      ctx.setLineDash([]);
      // Overhead steel truss chords & X-bracing
      ctx.strokeStyle = "#2b3642";
      ctx.lineWidth = 2.0;
      ctx.strokeRect(-w * 0.46, -h * 0.48, w * 0.92, h * 0.96);
      ctx.lineWidth = 1.1;
      for (let i = 0; i < 4; i++) {
        const x0 = -w * 0.46 + (i / 4) * w * 0.92;
        const x1 = x0 + (w * 0.92) / 4;
        ctx.beginPath();
        ctx.moveTo(x0, -h * 0.48);
        ctx.lineTo(x1, h * 0.48);
        ctx.moveTo(x1, -h * 0.48);
        ctx.lineTo(x0, h * 0.48);
        ctx.stroke();
      }
    },
  },
  {
    id: "con_highway_overpass",
    name: "Concrete Highway Overpass",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [28, 12],
    draw: (ctx, s) => {
      const w = s * 0.92;
      const h = s * 0.36;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.12, 6, 10, 0.44);
      // Concrete support piers visible below south edge
      for (const px of [-w * 0.3, w * 0.3]) {
        l4Box34(ctx, px - w * 0.06, h * 0.48, w * 0.12, s * 0.04, s * 0.1, "#9aa0a6", "#7a8086", "#585e64", CON_OUTLINE, 1);
      }
      // Elevated deck
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#949aa0", "#767c82", "#52585e", CON_OUTLINE, 1);
      // Dual lane stripes + center barrier
      ctx.fillStyle = "#b8bec4";
      ctx.fillRect(-w * 0.48, -h * 0.06, w * 0.96, h * 0.12);
      ctx.strokeStyle = "rgba(245, 245, 240, 0.72)";
      ctx.lineWidth = 1.0;
      ctx.setLineDash([5, 5]);
      for (const ly of [-h * 0.28, h * 0.28]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.46, ly);
        ctx.lineTo(w * 0.46, ly);
        ctx.stroke();
      }
      ctx.setLineDash([]);
    },
  },
  {
    id: "con_rail_station",
    name: "Commuter Rail Station",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [28, 14],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.28, s * 0.92, s * 0.44, s * 0.16, "#b8c2ca", "#86929c", "#586672", {
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Arched glass concourse roof skylight
      l4MetalPanel(ctx, -s * 0.38, -s * 0.18, s * 0.76, s * 0.24, "#8ad0e4", "#46829c", "#d8f4fc");
    },
  },
  {
    id: "con_city_park",
    name: "Urban Park & Pond",
    category: "contemporary",
    domain: "civic",
    footprintM: [26, 20],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.7;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.03, "#7ea664", "#5c8248", "#426034", CON_OUTLINE, 3);
      // Curved gravel walking path
      ctx.strokeStyle = "#cfc4ae";
      ctx.lineWidth = Math.max(3, s * 0.055);
      ctx.beginPath();
      ctx.moveTo(-w * 0.48, h * 0.26);
      ctx.quadraticCurveTo(0, -h * 0.22, w * 0.48, h * 0.18);
      ctx.stroke();
      // Shaded park pond
      const pg = ctx.createRadialGradient(s * 0.06, -s * 0.02, 2, s * 0.1, 0, s * 0.22);
      pg.addColorStop(0, "#6cc4d4");
      pg.addColorStop(1, "#2a6476");
      ctx.fillStyle = pg;
      ctx.beginPath();
      ctx.ellipse(s * 0.1, 0, s * 0.22, s * 0.15, 0.15, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = "#264a54";
      ctx.lineWidth = 1.0;
      ctx.stroke();
      // Painterly park trees
      l4BroadleafTree(ctx, -s * 0.24, -s * 0.16, s * 0.16, "oak", rng, false);
      l4BroadleafTree(ctx, -s * 0.18, s * 0.18, s * 0.13, "birch", rng, false);
      l4BroadleafTree(ctx, s * 0.28, -s * 0.18, s * 0.12, "cherry", rng, false);
    },
  },
  {
    id: "con_stadium_arena",
    name: "Oval Sports Stadium",
    category: "contemporary",
    domain: "civic",
    footprintM: [40, 32],
    draw: (ctx, s) => {
      const rx = s * 0.45;
      const ry = s * 0.34;
      l4ContactShadow(ctx, s * 0.05, s * 0.1, rx * 1.06, ry * 1.02, 0.44);
      // 3/4 outer concrete bowl elevation
      ctx.fillStyle = "#767e86";
      ctx.strokeStyle = CON_OUTLINE;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.08, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Upper stadium roof ring
      const rg = ctx.createLinearGradient(-rx, -ry, rx, ry);
      rg.addColorStop(0, "#e2e6ea");
      rg.addColorStop(1, "#a4acb4");
      ctx.fillStyle = rg;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.02, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Recessed turf field
      ctx.fillStyle = "#4d8e4a";
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.02, rx * 0.6, ry * 0.56, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Pitch center line & circle
      ctx.strokeStyle = "rgba(244, 248, 244, 0.72)";
      ctx.lineWidth = 1.0;
      ctx.beginPath();
      ctx.moveTo(0, -ry * 0.54);
      ctx.lineTo(0, ry * 0.5);
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(0, -s * 0.02, rx * 0.12, 0, Math.PI * 2);
      ctx.stroke();
    },
  },
  {
    id: "con_water_tower",
    name: "Municipal Water Tower",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const r = s * 0.28;
      // Steel lattice legs
      ctx.strokeStyle = "#36404a";
      ctx.lineWidth = 1.8;
      for (const lx of [-r * 0.65, 0, r * 0.65]) {
        ctx.beginPath();
        ctx.moveTo(lx * 0.7, 0);
        ctx.lineTo(lx, s * 0.32);
        ctx.stroke();
      }
      // Elevated water tank
      l4Cylinder34(
        ctx,
        0,
        -s * 0.06,
        r,
        s * 0.22,
        ["#7c8a96", "#d2dce2", "#96a4b0"],
        "#e0e8ee",
        "#6898b0",
        [0.35, 0.7],
        "#485664",
        CON_OUTLINE,
      );
      l4Dome34(ctx, 0, -s * 0.18, r * 0.88, 0, ["#e6eef2", "#b4c2cc", "#7a8a96"], 0, CON_OUTLINE);
    },
  },
  {
    id: "con_marina_pier",
    name: "Marina Finger Pier",
    category: "contemporary",
    domain: "maritime",
    footprintM: [8, 18],
    draw: (ctx, s) => {
      const w = s * 0.38;
      const h = s * 0.86;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.07, "#c6b298", "#9a866e", "#645444", CON_OUTLINE, 1);
      l4WoodPlanks(ctx, -w * 0.46, -h * 0.46, w * 0.92, h * 0.92, false, "#b8a082", 9);
      // Mooring cleats
      ctx.fillStyle = "#343e48";
      for (const py of [-h * 0.34, 0, h * 0.34]) {
        ctx.fillRect(-w * 0.42, py - 2, 4, 4);
        ctx.fillRect(w * 0.42 - 4, py - 2, 4, 4);
      }
    },
  },
  {
    id: "con_container_yard",
    name: "Shipping Container Stack",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [20, 12],
    draw: (ctx, s) => {
      const specs: ReadonlyArray<readonly [number, number, string, string, string]> = [
        [-s * 0.42, -s * 0.28, "#cc5a46", "#9a3e2e", "#68281e"],
        [s * 0.02, -s * 0.28, "#4c84a4", "#32607c", "#204054"],
        [-s * 0.42, s * 0.04, "#dca442", "#a87828", "#704e18"],
        [s * 0.02, s * 0.04, "#5a9268", "#3c6c4a", "#264830"],
      ];
      for (const [rx, ry, light, dark, front] of specs) {
        l4Box34(ctx, rx, ry, s * 0.4, s * 0.2, s * 0.1, light, dark, front, CON_OUTLINE, 1);
        ctx.strokeStyle = "rgba(18, 22, 28, 0.28)";
        ctx.lineWidth = 0.85;
        for (let k = 1; k < 5; k++) {
          const px = rx + (k / 5) * s * 0.4;
          ctx.beginPath();
          ctx.moveTo(px, ry);
          ctx.lineTo(px, ry + s * 0.2);
          ctx.stroke();
        }
      }
    },
  },
  {
    id: "con_helipad",
    name: "Rooftop Helipad",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      const r = s * 0.39;
      l4Cylinder34(
        ctx,
        0,
        s * 0.03,
        r,
        s * 0.08,
        ["#464e56", "#788088", "#586068"],
        "#828a92",
        "#687078",
        [],
        "#323a42",
        CON_OUTLINE,
      );
      ctx.strokeStyle = "#e8c44e";
      ctx.lineWidth = Math.max(2, s * 0.032);
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.01, r * 0.74, r * 0.31, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.beginPath();
      ctx.moveTo(-r * 0.26, -r * 0.16);
      ctx.lineTo(-r * 0.26, r * 0.14);
      ctx.moveTo(r * 0.26, -r * 0.16);
      ctx.lineTo(r * 0.26, r * 0.14);
      ctx.moveTo(-r * 0.26, -r * 0.01);
      ctx.lineTo(r * 0.26, -r * 0.01);
      ctx.stroke();
    },
  },
  {
    id: "con_hospital_wing",
    name: "City Hospital Center",
    category: "contemporary",
    domain: "civic",
    footprintM: [30, 22],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.54, s * 0.2, "#e8ecee", "#c4ccd0", "#8e9aa2", {
        hvac: true,
        glassFacade: true,
        windowRows: 2,
        rng,
      });
      // Red medical cross emblem on roof
      ctx.fillStyle = "#cc4238";
      ctx.fillRect(-s * 0.055, -s * 0.24, s * 0.11, s * 0.3);
      ctx.fillRect(-s * 0.15, -s * 0.145, s * 0.3, s * 0.11);
    },
  },
  {
    id: "con_gas_station",
    name: "Fuel Canopy Station",
    category: "contemporary",
    domain: "building",
    footprintM: [16, 12],
    draw: (ctx, s, rng) => {
      // Convenience store behind canopy
      drawUrbanBlock34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.24, s * 0.12, "#dcded8", "#b4b8b2", "#888e94", {
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Red/white fuel canopy over pump islands
      l4Box34(ctx, -s * 0.36, s * 0.02, s * 0.72, s * 0.26, s * 0.08, "#e6ecf0", "#c4ccd2", "#c84638", CON_OUTLINE, 2);
      ctx.fillStyle = "#c84638";
      ctx.fillRect(-s * 0.36, s * 0.24, s * 0.72, s * 0.04);
    },
  },
  {
    id: "con_warehouse_dist",
    name: "Logistics Distribution Hub",
    category: "contemporary",
    domain: "building",
    footprintM: [32, 20],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.34, s * 0.92, s * 0.54, s * 0.16, "#c6ccd0", "#9aa2aa", "#6c747e", {
        hvac: true,
        skylight: true,
        windowRows: 1,
        rng,
      });
      // Roof corrugation lines
      ctx.strokeStyle = "rgba(26, 32, 40, 0.22)";
      ctx.lineWidth = 0.85;
      for (let i = 1; i < 8; i++) {
        const px = -s * 0.46 + (i / 8) * s * 0.92;
        ctx.beginPath();
        ctx.moveTo(px, -s * 0.34);
        ctx.lineTo(px, s * 0.2);
        ctx.stroke();
      }
      // Loading dock roll-up doors
      for (const dx of [-s * 0.32, -s * 0.12, s * 0.08, s * 0.28]) {
        l4MetalPanel(ctx, dx - s * 0.06, s * 0.22, s * 0.12, s * 0.12, "#4e5862", "#2c343c");
      }
    },
  },
  {
    id: "con_tennis_court",
    name: "Park Tennis Courts",
    category: "contemporary",
    domain: "civic",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.56;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.03, "#4c8468", "#3a6852", "#264838", CON_OUTLINE, 2);
      ctx.strokeStyle = "#f2f6f0";
      ctx.lineWidth = 1.25;
      ctx.strokeRect(-w * 0.38, -h * 0.36, w * 0.76, h * 0.72);
      ctx.beginPath();
      ctx.moveTo(-w * 0.2, -h * 0.36);
      ctx.lineTo(-w * 0.2, h * 0.36);
      ctx.moveTo(w * 0.2, -h * 0.36);
      ctx.lineTo(w * 0.2, h * 0.36);
      ctx.moveTo(-w * 0.2, 0);
      ctx.lineTo(w * 0.2, 0);
      ctx.stroke();
      // Center net shadow & tape
      ctx.strokeStyle = "#1c2620";
      ctx.lineWidth = 2.0;
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.42);
      ctx.lineTo(0, h * 0.42);
      ctx.stroke();
    },
  },
  {
    id: "con_swimming_pool",
    name: "Community Pool Deck",
    category: "contemporary",
    domain: "civic",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.56;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.04, "#e0dcd2", "#c2bcb0", "#8e887e", CON_OUTLINE, 2);
      const wg = ctx.createLinearGradient(-w * 0.38, -h * 0.34, w * 0.38, h * 0.34);
      wg.addColorStop(0, "#6ed8ea");
      wg.addColorStop(1, "#2c8da8");
      ctx.fillStyle = wg;
      ctx.fillRect(-w * 0.38, -h * 0.34, w * 0.76, h * 0.68);
      ctx.strokeStyle = "#24586a";
      ctx.lineWidth = 1.1;
      ctx.strokeRect(-w * 0.38, -h * 0.34, w * 0.76, h * 0.68);
      // Swim lane ropes
      ctx.strokeStyle = "rgba(255, 255, 255, 0.5)";
      ctx.lineWidth = 0.85;
      for (const ly of [-h * 0.12, h * 0.12]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.36, ly);
        ctx.lineTo(w * 0.36, ly);
        ctx.stroke();
      }
    },
  },
  {
    id: "con_power_substation",
    name: "Electrical Substation",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [18, 14],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.6;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.04, "#a8aca8", "#888c88", "#5c605e", CON_OUTLINE, 1);
      // 3 transformer units with cooling fins
      for (const ox of [-w * 0.26, 0, w * 0.26]) {
        l4Box34(ctx, ox - w * 0.09, -h * 0.28, w * 0.18, h * 0.44, s * 0.1, "#7c8a96", "#54626e", "#38444e", CON_OUTLINE, 1);
      }
      // Overhead busbar conductors
      ctx.strokeStyle = "#2b3640";
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      ctx.moveTo(-w * 0.32, -h * 0.1);
      ctx.lineTo(w * 0.32, -h * 0.1);
      ctx.moveTo(-w * 0.32, h * 0.08);
      ctx.lineTo(w * 0.32, h * 0.08);
      ctx.stroke();
    },
  },
  {
    id: "con_civic_library",
    name: "Modern Civic Library",
    category: "contemporary",
    domain: "civic",
    footprintM: [24, 18],
    draw: (ctx, s, rng) => {
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.34, s * 0.88, s * 0.52, s * 0.18, "#dad2c4", "#b2a898", "#847c70", {
        glassFacade: true,
        windowRows: 2,
        rng,
      });
      // Circular glass rotunda skylight
      l4Dome34(ctx, 0, -s * 0.08, s * 0.17, 0, ["#c6eef8", "#68aec4", "#32687e"], 8, CON_OUTLINE);
    },
  },
  {
    id: "con_fuel_depot",
    name: "Industrial Storage Tanks",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [20, 14],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.62, s * 0.04, "#92989c", "#747a7e", "#4e5458", CON_OUTLINE, 2);
      for (const [ox, oy] of [[-s * 0.21, -s * 0.12], [s * 0.21, -s * 0.12], [0, s * 0.14]]) {
        l4Cylinder34(
          ctx,
          ox,
          oy,
          s * 0.16,
          s * 0.16,
          ["#7a848e", "#dce2e6", "#9aa4ae"],
          "#eaeeef",
          "#c2cad0",
          [0.5],
          "#c4483a",
          CON_OUTLINE,
        );
      }
    },
  },
  {
    id: "con_cell_tower",
    name: "Telecom Lattice Mast",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [8, 8],
    draw: (ctx, s) => {
      const r = s * 0.26;
      l4ContactShadow(ctx, s * 0.08, s * 0.12, r * 1.1, r * 0.72, 0.36);
      // Base equipment pad
      l4Box34(ctx, -r, -r * 0.7, r * 2, r * 1.4, s * 0.05, "#a6acb2", "#7e848a", "#545a60", CON_OUTLINE, 1);
      // Red/white lattice cross-bracing
      ctx.strokeStyle = "#2b343e";
      ctx.lineWidth = 1.6;
      ctx.strokeRect(-r * 0.72, -r * 0.72, r * 1.44, r * 1.44);
      ctx.beginPath();
      ctx.moveTo(-r * 0.72, -r * 0.72);
      ctx.lineTo(r * 0.72, r * 0.72);
      ctx.moveTo(r * 0.72, -r * 0.72);
      ctx.lineTo(-r * 0.72, r * 0.72);
      ctx.stroke();
      // Aviation warning beacon
      ctx.fillStyle = "#e8483c";
      ctx.beginPath();
      ctx.arc(0, -s * 0.04, Math.max(2.6, s * 0.055), 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, -s * 0.04, s * 0.22, "rgba(255, 120, 96, 0.85)", "rgba(232, 60, 44, 0.32)");
    },
  },
  {
    id: "con_sedan_car",
    name: "City Sedan",
    category: "contemporary",
    domain: "vehicle",
    footprintM: [5, 2],
    draw: (ctx, s) => {
      const w = s * 0.58;
      const h = s * 0.26;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.06, "#6a8ca2", "#466478", "#2d4454", CON_OUTLINE, 4);
      // Windshield & cabin roof
      l4MetalPanel(ctx, -w * 0.2, -h * 0.36, w * 0.42, h * 0.72, "#b8d8e6", "#6492a8");
      // Headlights
      ctx.fillStyle = "#fff2b2";
      ctx.fillRect(w * 0.46, -h * 0.36, 2.5, h * 0.22);
      ctx.fillRect(w * 0.46, h * 0.14, 2.5, h * 0.22);
    },
  },
  {
    id: "con_city_bus",
    name: "Transit City Bus",
    category: "contemporary",
    domain: "vehicle",
    footprintM: [12, 3],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.26;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.09, "#e8b048", "#c2882c", "#8e601e", CON_OUTLINE, 3);
      // Rooftop AC units
      l4MetalPanel(ctx, -w * 0.22, -h * 0.34, w * 0.32, h * 0.68, "#d4dce0", "#9aa4ac");
      // Side passenger windows on front elevation
      ctx.fillStyle = "#76b8d0";
      ctx.fillRect(-w * 0.42, h * 0.5 + s * 0.02, w * 0.84, s * 0.045);
    },
  },
  {
    id: "con_semi_truck",
    name: "Freight Semi-Trailer",
    category: "contemporary",
    domain: "vehicle",
    footprintM: [16, 3],
    draw: (ctx, s) => {
      const w = s * 0.86;
      const h = s * 0.26;
      // White freight trailer
      l4Box34(ctx, -w * 0.5, -h * 0.5, w * 0.72, h, s * 0.1, "#eceee8", "#c4c8c4", "#92989c", CON_OUTLINE, 2);
      // Tractor cab
      l4Box34(ctx, w * 0.26, -h * 0.46, w * 0.24, h * 0.92, s * 0.09, "#547c98", "#365870", "#243e50", CON_OUTLINE, 3);
      ctx.fillStyle = "#a8d4e6";
      ctx.fillRect(w * 0.4, -h * 0.32, w * 0.08, h * 0.64);
    },
  },
  {
    id: "con_marina_yacht",
    name: "Motor Cabin Yacht",
    category: "contemporary",
    domain: "vehicle",
    footprintM: [14, 5],
    draw: (ctx, s) => {
      const rx = s * 0.44;
      const ry = s * 0.17;
      l4ContactShadow(ctx, 2, 5, rx * 0.92, ry * 0.95, 0.34);
      ctx.fillStyle = "#f4f6f4";
      ctx.strokeStyle = CON_OUTLINE;
      ctx.lineWidth = 1.35;
      ctx.beginPath();
      ctx.moveTo(-rx, -ry * 0.72);
      ctx.lineTo(rx * 0.32, -ry);
      ctx.quadraticCurveTo(rx, 0, rx * 0.32, ry);
      ctx.lineTo(-rx, ry * 0.72);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Aft teak deck
      ctx.fillStyle = "#b88e5e";
      ctx.fillRect(-rx * 0.88, -ry * 0.54, rx * 0.54, ry * 1.08);
      // Tinted cabin superstructure
      l4MetalPanel(ctx, -rx * 0.24, -ry * 0.5, rx * 0.58, ry, "#68a8c2", "#34647a");
    },
  },
  {
    id: "con_plaza_fountain",
    name: "Modern Reflecting Pool",
    category: "contemporary",
    domain: "civic",
    footprintM: [14, 8],
    draw: (ctx, s) => {
      l4OctagonFountain34(ctx, 0, 0, s * 0.38);
    },
  },
  {
    id: "con_helipad_roof",
    name: "Rooftop Helipad",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [14, 14],
    draw: (ctx, s) => {
      const r = s * 0.4;
      l4Box34(ctx, -r, -r * 0.84, r * 2, r * 1.68, s * 0.08, "#6c7278", "#50565c", "#343a40", CON_OUTLINE, 3);
      ctx.strokeStyle = "#f0c84c";
      ctx.lineWidth = 1.8;
      ctx.beginPath();
      ctx.arc(0, 0, r * 0.72, 0, Math.PI * 2);
      ctx.stroke();
      ctx.beginPath();
      ctx.moveTo(-r * 0.26, -r * 0.34);
      ctx.lineTo(-r * 0.26, r * 0.34);
      ctx.moveTo(r * 0.26, -r * 0.34);
      ctx.lineTo(r * 0.26, r * 0.34);
      ctx.moveTo(-r * 0.26, 0);
      ctx.lineTo(r * 0.26, 0);
      ctx.stroke();
    },
  },
  {
    id: "con_silo_tank",
    name: "Municipal Silo Tank",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [9, 9],
    draw: (ctx, s) => {
      l4Cylinder34(
        ctx,
        0,
        0,
        s * 0.32,
        s * 0.28,
        ["#6e7882", "#c8d0d8", "#8e98a2"],
        "#dce2e8",
        "#86929c",
        [0.35, 0.7],
        "#48525c",
        CON_OUTLINE,
      );
    },
  },
  {
    id: "con_radar_array",
    name: "Weather Radar Array",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [6, 6],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.24, -s * 0.14, s * 0.48, s * 0.36, s * 0.14, "#9ca4ac", "#727a82", "#4e565e", CON_OUTLINE, 2);
      // Geodesic white Doppler radome
      l4Dome34(ctx, 0, -s * 0.14, s * 0.26, 0, ["#f6f8fa", "#ccd4dc", "#8c96a0"], 8, CON_OUTLINE);
    },
  },
  {
    id: "con_skate_park",
    name: "Concrete Skate Bowl",
    category: "contemporary",
    domain: "civic",
    footprintM: [16, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.6;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.04, "#cfd2ce", "#b2b6b2", "#808482", CON_OUTLINE, 3);
      // Recessed shaded bowls
      for (const [bx, rx, ry] of [[-w * 0.15, w * 0.22, h * 0.33], [w * 0.19, w * 0.18, h * 0.25]] as const) {
        const bg = ctx.createRadialGradient(bx + rx * 0.2, ry * 0.2, 2, bx, 0, rx);
        bg.addColorStop(0, "#aeb2ae");
        bg.addColorStop(1, "#7c807e");
        ctx.fillStyle = bg;
        ctx.beginPath();
        ctx.ellipse(bx, 0, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = "#484e52";
        ctx.lineWidth = 1.1;
        ctx.stroke();
      }
    },
  },
  {
    id: "con_bus_depot",
    name: "Transit Bus Depot",
    category: "contemporary",
    domain: "vehicle",
    footprintM: [18, 10],
    draw: (ctx, s) => {
      const w = s * 0.86;
      const h = s * 0.5;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, "#8c949c", "#687078", "#444c54", CON_OUTLINE, 2);
      // 2 parked transit buses under open canopy
      l4Box34(ctx, -w * 0.38, -h * 0.3, w * 0.3, h * 0.58, s * 0.06, "#e8b048", "#be8428", "#885c1c", CON_OUTLINE, 2);
      l4Box34(ctx, w * 0.08, -h * 0.3, w * 0.3, h * 0.58, s * 0.06, "#e8b048", "#be8428", "#885c1c", CON_OUTLINE, 2);
    },
  },
  {
    id: "con_solar_canopy",
    name: "Solar Parking Canopy",
    category: "contemporary",
    domain: "building",
    footprintM: [16, 9],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.48;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.09, "#2e5478", "#1c3854", "#122436", CON_OUTLINE, 2);
      ctx.strokeStyle = "rgba(176, 220, 248, 0.46)";
      ctx.lineWidth = 0.9;
      for (let i = 1; i < 6; i++) {
        const px = -w * 0.5 + (i / 6) * w;
        ctx.beginPath();
        ctx.moveTo(px, -h * 0.48);
        ctx.lineTo(px, h * 0.48);
        ctx.stroke();
      }
      ctx.beginPath();
      ctx.moveTo(-w * 0.48, 0);
      ctx.lineTo(w * 0.48, 0);
      ctx.stroke();
    },
  },
  /* --------------------------------------------------------------------------
     4 New Level 4 Contemporary Assets (37–40)
  -------------------------------------------------------------------------- */
  {
    id: "con_coffee_corner",
    name: "Corner Cafe & Patio",
    category: "contemporary",
    domain: "building",
    footprintM: [14, 12],
    draw: (ctx, s, rng) => {
      // Flagstone sidewalk patio
      l4Box34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.64, s * 0.03, "#ccc4b8", "#aba296", "#7c746a", CON_OUTLINE, 2);
      // Brick corner cafe building
      drawUrbanBlock34(ctx, -s * 0.4, -s * 0.3, s * 0.52, s * 0.42, s * 0.16, "#b86850", "#8e4a38", "#743a2a", {
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Striped cafe awning
      ctx.fillStyle = "#2f6e54";
      ctx.fillRect(-s * 0.4, s * 0.12, s * 0.52, s * 0.06);
      // 2 patio umbrellas
      for (const [ux, uy, col] of [[s * 0.26, -s * 0.1, "#d86448"], [s * 0.26, s * 0.16, "#e0b04c"]] as const) {
        l4ContactShadow(ctx, ux + 2, uy + 3, s * 0.11, s * 0.09, 0.32);
        ctx.fillStyle = col;
        ctx.strokeStyle = CON_OUTLINE;
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.arc(ux, uy, s * 0.1, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "con_pedestrian_bridge",
    name: "Cable-Stayed Footbridge",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [24, 6],
    draw: (ctx, s) => {
      const w = s * 0.92;
      const h = s * 0.26;
      l4CastShadowRect(ctx, -w * 0.5, -h * 0.5, w, h + s * 0.06, 4, 8, 0.4);
      // Timber/concrete pedestrian walkway
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.06, "#d2c8b8", "#aba090", "#6c6458", CON_OUTLINE, 2);
      // Twin white architectural mast pylons + fan cables
      for (const px of [-w * 0.2, w * 0.2]) {
        ctx.strokeStyle = "rgba(232, 240, 246, 0.85)";
        ctx.lineWidth = 1.0;
        for (const tx of [px - w * 0.24, px - w * 0.12, px + w * 0.12, px + w * 0.24]) {
          ctx.beginPath();
          ctx.moveTo(px, -h * 0.72);
          ctx.lineTo(tx, -h * 0.42);
          ctx.moveTo(px, -h * 0.72);
          ctx.lineTo(tx, h * 0.42);
          ctx.stroke();
        }
        l4Cylinder34(
          ctx,
          px,
          -h * 0.52,
          s * 0.045,
          s * 0.18,
          ["#98a4ae", "#f0f4f8", "#b8c4cc"],
          "#ffffff",
          "#dce4ea",
          [],
          "#68747e",
          CON_OUTLINE,
        );
      }
    },
  },
  {
    id: "con_fire_station",
    name: "Civic Fire Station",
    category: "contemporary",
    domain: "civic",
    footprintM: [22, 16],
    draw: (ctx, s, rng) => {
      // Concrete apron pad
      ctx.fillStyle = "#b4b8bc";
      ctx.fillRect(-s * 0.44, s * 0.14, s * 0.88, s * 0.24);
      // Brick firehouse main block
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.48, s * 0.2, "#b45444", "#863a2e", "#6e2e24", {
        hvac: true,
        windowRows: 1,
        rng,
      });
      // 2 bright red apparatus bay doors on south elevation
      for (const dx of [-s * 0.22, s * 0.12]) {
        l4MetalPanel(ctx, dx - s * 0.12, s * 0.14, s * 0.24, s * 0.16, "#dc483a", "#9c2c22", "#f0d468");
      }
      // Rooftop hose drying tower
      l4Box34(ctx, s * 0.2, -s * 0.34, s * 0.2, s * 0.2, s * 0.12, "#c66250", "#964234", "#763024", CON_OUTLINE, 1);
    },
  },
  {
    id: "con_metro_entrance",
    name: "Subway Plaza Entrance",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [14, 10],
    draw: (ctx, s, rng) => {
      // Paved transit plaza
      l4Box34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.64, s * 0.03, "#c4c8cc", "#9ea4aa", "#70767c", CON_OUTLINE, 2);
      // Recessed descending stairwell
      ctx.fillStyle = "#222a32";
      ctx.fillRect(-s * 0.34, -s * 0.14, s * 0.48, s * 0.28);
      ctx.strokeStyle = "#6c7680";
      ctx.lineWidth = 1.0;
      for (let i = 1; i < 6; i++) {
        const sx = -s * 0.34 + (i / 6) * s * 0.48;
        ctx.beginPath();
        ctx.moveTo(sx, -s * 0.14);
        ctx.lineTo(sx, s * 0.14);
        ctx.stroke();
      }
      // Glass & steel transit canopy over stairwell
      l4Box34(ctx, -s * 0.36, -s * 0.18, s * 0.52, s * 0.34, s * 0.08, "#88cde2", "#4e92ac", "#2d6076", CON_OUTLINE, 3);
      // Glowing metro 'M' totem pylon
      l4Cylinder34(
        ctx,
        s * 0.28,
        -s * 0.04,
        s * 0.08,
        s * 0.16,
        ["#244668", "#3e78b0", "#22466a"],
        "#68b4f4",
        "#e6f4ff",
        [],
        "#182c42",
        CON_OUTLINE,
      );
      l4GlowBloom(ctx, s * 0.28, -s * 0.12, s * 0.16, "rgba(130, 212, 255, 0.82)", "rgba(56, 146, 224, 0.32)");
      l4BroadleafTree(ctx, s * 0.3, s * 0.18, s * 0.11, "birch", rng, false);
    },
  },
];

import { TIER3_CONTEMPORARY_ASSETS_EXTRA } from "./contemporaryExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4BroadleafTree, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4MetalPanel, l4PitchedBuilding34, l4WoodPlanks } from "./level4Primitives";

/* ============================================================================
   Level 4 Contemporary Urban & Suburban Procedural Library — 40 Distinct Assets
   3/4 building elevations with lit/reflective glass facades, rooftop HVAC &
   skylight details, painterly park trees, octagonal plaza fountains, and
   grounded cast shadows.
============================================================================ */

export const CON_OUTLINE = AP.c472;

export function drawUrbanBlock34(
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
        ctx.fillStyle = lit ? AP.c473 : AP.c474;
      } else {
        ctx.fillStyle = lit ? AP.c475 : AP.c476;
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
    l4MetalPanel(ctx, x + w * 0.14, y + h * 0.18, hw, hh, AP.c477, AP.c478);
    // Cooling fan grille
    ctx.fillStyle = AP.c479;
    ctx.beginPath();
    ctx.arc(x + w * 0.14 + hw * 0.5, y + h * 0.18 + hh * 0.5, Math.min(hw, hh) * 0.28, 0, Math.PI * 2);
    ctx.fill();
  }

  // Rooftop glass skylight
  if (opts.skylight && w > 20 && h > 16) {
    const sw = w * 0.34;
    const sh = h * 0.26;
    l4MetalPanel(ctx, x + w * 0.52, y + h * 0.36, sw, sh, AP.c480, AP.c481);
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
      drawUrbanBlock34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.54, s * 0.22, AP.c482, AP.c483, AP.c484, {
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
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.28, s * 0.18, AP.c485, AP.c486, AP.c487, {
        hvac: true,
        windowRows: 2,
        rng,
      });
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.1, s * 0.36, s * 0.36, s * 0.18, AP.c485, AP.c486, AP.c487, {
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
      drawUrbanBlock34(ctx, -s * 0.38, -s * 0.34, s * 0.76, s * 0.5, s * 0.22, AP.c488, AP.c489, AP.c490, {
        glassFacade: true,
        windowRows: 3,
        rng,
      });
      // Upper stepped glass tower
      drawUrbanBlock34(ctx, -s * 0.24, -s * 0.42, s * 0.48, s * 0.36, s * 0.2, AP.c491, AP.c492, AP.c493, {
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
      ctx.fillStyle = AP.c494;
      ctx.fillRect(s * 0.08, s * 0.18, s * 0.26, s * 0.24);
      l4PitchedBuilding34(ctx, -s * 0.38, -s * 0.3, s * 0.76, s * 0.44, s * 0.18, "slate", true, {
        facadeColor: AP.c495,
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
      ctx.fillStyle = AP.c496;
      ctx.fillRect(-s * 0.3, -s * 0.22, s * 0.62, s * 0.44);
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.38, s * 0.92, s * 0.18, s * 0.12, AP.c497, AP.c498, AP.c499, {
        windowRows: 1,
        rng,
      });
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.2, s * 0.2, s * 0.34, s * 0.12, AP.c497, AP.c498, AP.c499, {
        windowRows: 1,
        rng,
      });
      drawUrbanBlock34(ctx, -s * 0.46, s * 0.14, s * 0.92, s * 0.18, s * 0.12, AP.c497, AP.c498, AP.c499, {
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
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.28, s * 0.92, s * 0.42, s * 0.16, AP.c500, AP.c501, AP.c502, {
        hvac: true,
        skylight: true,
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Colored storefront awnings along south edge
      const awningCols = [AP.c503, AP.c504, AP.c505, AP.c506];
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.03, AP.c507, AP.c508, AP.c509, CON_OUTLINE, 2);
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
      const carCols = [AP.c510, AP.c511, AP.c512];
      for (let i = 0; i < 3; i++) {
        const cx = -w * 0.32 + i * w * 0.28;
        l4Box34(ctx, cx, -h * 0.36, w * 0.1, h * 0.2, s * 0.03, carCols[i], carCols[i], AP.c513, CON_OUTLINE, 2);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c514, AP.c515, AP.c516, CON_OUTLINE, 1);
      // Dashed yellow road centerline
      ctx.strokeStyle = AP.c517;
      ctx.lineWidth = 1.4;
      ctx.setLineDash([5, 5]);
      ctx.beginPath();
      ctx.moveTo(-w * 0.46, 0);
      ctx.lineTo(w * 0.46, 0);
      ctx.stroke();
      ctx.setLineDash([]);
      // Overhead steel truss chords & X-bracing
      ctx.strokeStyle = AP.c518;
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
        l4Box34(ctx, px - w * 0.06, h * 0.48, w * 0.12, s * 0.04, s * 0.1, AP.c519, AP.c520, AP.c521, CON_OUTLINE, 1);
      }
      // Elevated deck
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c522, AP.c523, AP.c524, CON_OUTLINE, 1);
      // Dual lane stripes + center barrier
      ctx.fillStyle = AP.c525;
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
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.28, s * 0.92, s * 0.44, s * 0.16, AP.c526, AP.c527, AP.c528, {
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Arched glass concourse roof skylight
      l4MetalPanel(ctx, -s * 0.38, -s * 0.18, s * 0.76, s * 0.24, AP.c529, AP.c530, AP.c531);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.03, AP.c532, AP.c533, AP.c534, CON_OUTLINE, 3);
      // Curved gravel walking path
      ctx.strokeStyle = AP.c535;
      ctx.lineWidth = Math.max(3, s * 0.055);
      ctx.beginPath();
      ctx.moveTo(-w * 0.48, h * 0.26);
      ctx.quadraticCurveTo(0, -h * 0.22, w * 0.48, h * 0.18);
      ctx.stroke();
      // Shaded park pond
      const pg = ctx.createRadialGradient(s * 0.06, -s * 0.02, 2, s * 0.1, 0, s * 0.22);
      pg.addColorStop(0, AP.c536);
      pg.addColorStop(1, AP.c537);
      ctx.fillStyle = pg;
      ctx.beginPath();
      ctx.ellipse(s * 0.1, 0, s * 0.22, s * 0.15, 0.15, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = AP.c538;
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
      ctx.fillStyle = AP.c539;
      ctx.strokeStyle = CON_OUTLINE;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.08, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Upper stadium roof ring
      const rg = ctx.createLinearGradient(-rx, -ry, rx, ry);
      rg.addColorStop(0, AP.c540);
      rg.addColorStop(1, AP.c541);
      ctx.fillStyle = rg;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.02, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Recessed turf field
      ctx.fillStyle = AP.c542;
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
      ctx.strokeStyle = AP.c119;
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
        [AP.c215, AP.c543, AP.c544],
        AP.c545,
        AP.c546,
        [0.35, 0.7],
        AP.c547,
        CON_OUTLINE,
      );
      l4Dome34(ctx, 0, -s * 0.18, r * 0.88, 0, [AP.c548, AP.c549, AP.c550], 0, CON_OUTLINE);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.07, AP.c551, AP.c552, AP.c553, CON_OUTLINE, 1);
      l4WoodPlanks(ctx, -w * 0.46, -h * 0.46, w * 0.92, h * 0.92, false, AP.c554, 9);
      // Mooring cleats
      ctx.fillStyle = AP.c555;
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
        [-s * 0.42, -s * 0.28, AP.c556, AP.c557, AP.c558],
        [s * 0.02, -s * 0.28, AP.c559, AP.c560, AP.c561],
        [-s * 0.42, s * 0.04, AP.c562, AP.c563, AP.c564],
        [s * 0.02, s * 0.04, AP.c565, AP.c566, AP.c567],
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
        [AP.c568, AP.c569, AP.c570],
        AP.c571,
        AP.c572,
        [],
        AP.c573,
        CON_OUTLINE,
      );
      ctx.strokeStyle = AP.c574;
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
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.54, s * 0.2, AP.c575, AP.c576, AP.c577, {
        hvac: true,
        glassFacade: true,
        windowRows: 2,
        rng,
      });
      // Red medical cross emblem on roof
      ctx.fillStyle = AP.c578;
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
      drawUrbanBlock34(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.24, s * 0.12, AP.c579, AP.c580, AP.c581, {
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Red/white fuel canopy over pump islands
      l4Box34(ctx, -s * 0.36, s * 0.02, s * 0.72, s * 0.26, s * 0.08, AP.c582, AP.c583, AP.c584, CON_OUTLINE, 2);
      ctx.fillStyle = AP.c584;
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
      drawUrbanBlock34(ctx, -s * 0.46, -s * 0.34, s * 0.92, s * 0.54, s * 0.16, AP.c482, AP.c585, AP.c586, {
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
        l4MetalPanel(ctx, dx - s * 0.06, s * 0.22, s * 0.12, s * 0.12, AP.c587, AP.c588);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.03, AP.c589, AP.c590, AP.c591, CON_OUTLINE, 2);
      ctx.strokeStyle = AP.c592;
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
      ctx.strokeStyle = AP.c593;
      ctx.lineWidth = 2.0;
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.42);
      ctx.lineTo(0, h * 0.42);
      ctx.stroke();
    },
  },
  ...TIER3_CONTEMPORARY_ASSETS_EXTRA,
];

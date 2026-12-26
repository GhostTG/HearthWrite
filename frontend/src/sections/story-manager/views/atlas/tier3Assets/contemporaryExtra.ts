import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4BroadleafTree, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4MetalPanel, l4OctagonFountain34 } from "./level4Primitives";
import { CON_OUTLINE, drawUrbanBlock34 } from "./contemporary";

export const TIER3_CONTEMPORARY_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
{
    id: "con_swimming_pool",
    name: "Community Pool Deck",
    category: "contemporary",
    domain: "civic",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const w = s * 0.84;
      const h = s * 0.56;
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.04, AP.c594, AP.c595, AP.c596, CON_OUTLINE, 2);
      const wg = ctx.createLinearGradient(-w * 0.38, -h * 0.34, w * 0.38, h * 0.34);
      wg.addColorStop(0, AP.c597);
      wg.addColorStop(1, AP.c598);
      ctx.fillStyle = wg;
      ctx.fillRect(-w * 0.38, -h * 0.34, w * 0.76, h * 0.68);
      ctx.strokeStyle = AP.c599;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.04, AP.c600, AP.c601, AP.c602, CON_OUTLINE, 1);
      // 3 transformer units with cooling fins
      for (const ox of [-w * 0.26, 0, w * 0.26]) {
        l4Box34(ctx, ox - w * 0.09, -h * 0.28, w * 0.18, h * 0.44, s * 0.1, AP.c215, AP.c603, AP.c604, CON_OUTLINE, 1);
      }
      // Overhead busbar conductors
      ctx.strokeStyle = AP.c605;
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
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.34, s * 0.88, s * 0.52, s * 0.18, AP.c606, AP.c607, AP.c608, {
        glassFacade: true,
        windowRows: 2,
        rng,
      });
      // Circular glass rotunda skylight
      l4Dome34(ctx, 0, -s * 0.08, s * 0.17, 0, [AP.c609, AP.c610, AP.c611], 8, CON_OUTLINE);
    },
  },
  {
    id: "con_fuel_depot",
    name: "Industrial Storage Tanks",
    category: "contemporary",
    domain: "infrastructure",
    footprintM: [20, 14],
    draw: (ctx, s) => {
      l4Box34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.62, s * 0.04, AP.c612, AP.c613, AP.c614, CON_OUTLINE, 2);
      for (const [ox, oy] of [[-s * 0.21, -s * 0.12], [s * 0.21, -s * 0.12], [0, s * 0.14]]) {
        l4Cylinder34(
          ctx,
          ox,
          oy,
          s * 0.16,
          s * 0.16,
          [AP.c484, AP.c615, AP.c616],
          AP.c617,
          AP.c618,
          [0.5],
          AP.c619,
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
      l4Box34(ctx, -r, -r * 0.7, r * 2, r * 1.4, s * 0.05, AP.c620, AP.c621, AP.c508, CON_OUTLINE, 1);
      // Red/white lattice cross-bracing
      ctx.strokeStyle = AP.c479;
      ctx.lineWidth = 1.6;
      ctx.strokeRect(-r * 0.72, -r * 0.72, r * 1.44, r * 1.44);
      ctx.beginPath();
      ctx.moveTo(-r * 0.72, -r * 0.72);
      ctx.lineTo(r * 0.72, r * 0.72);
      ctx.moveTo(r * 0.72, -r * 0.72);
      ctx.lineTo(-r * 0.72, r * 0.72);
      ctx.stroke();
      // Aviation warning beacon
      ctx.fillStyle = AP.c622;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.06, AP.c623, AP.c624, AP.c625, CON_OUTLINE, 4);
      // Windshield & cabin roof
      l4MetalPanel(ctx, -w * 0.2, -h * 0.36, w * 0.42, h * 0.72, AP.c626, AP.c627);
      // Headlights
      ctx.fillStyle = AP.c628;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.09, AP.c629, AP.c630, AP.c631, CON_OUTLINE, 3);
      // Rooftop AC units
      l4MetalPanel(ctx, -w * 0.22, -h * 0.34, w * 0.32, h * 0.68, AP.c632, AP.c633);
      // Side passenger windows on front elevation
      ctx.fillStyle = AP.c634;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w * 0.72, h, s * 0.1, AP.c635, AP.c636, AP.c612, CON_OUTLINE, 2);
      // Tractor cab
      l4Box34(ctx, w * 0.26, -h * 0.46, w * 0.24, h * 0.92, s * 0.09, AP.c637, AP.c638, AP.c639, CON_OUTLINE, 3);
      ctx.fillStyle = AP.c640;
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
      ctx.fillStyle = AP.c641;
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
      ctx.fillStyle = AP.c642;
      ctx.fillRect(-rx * 0.88, -ry * 0.54, rx * 0.54, ry * 1.08);
      // Tinted cabin superstructure
      l4MetalPanel(ctx, -rx * 0.24, -ry * 0.5, rx * 0.58, ry, AP.c643, AP.c644);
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
      l4Box34(ctx, -r, -r * 0.84, r * 2, r * 1.68, s * 0.08, AP.c645, AP.c646, AP.c647, CON_OUTLINE, 3);
      ctx.strokeStyle = AP.c648;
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
        [AP.c649, AP.c650, AP.c651],
        AP.c652,
        AP.c527,
        [0.35, 0.7],
        AP.c653,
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
      l4Box34(ctx, -s * 0.24, -s * 0.14, s * 0.48, s * 0.36, s * 0.14, AP.c654, AP.c655, AP.c656, CON_OUTLINE, 2);
      // Geodesic white Doppler radome
      l4Dome34(ctx, 0, -s * 0.14, s * 0.26, 0, [AP.c657, AP.c658, AP.c659], 8, CON_OUTLINE);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.04, AP.c660, AP.c661, AP.c662, CON_OUTLINE, 3);
      // Recessed shaded bowls
      for (const [bx, rx, ry] of [[-w * 0.15, w * 0.22, h * 0.33], [w * 0.19, w * 0.18, h * 0.25]] as const) {
        const bg = ctx.createRadialGradient(bx + rx * 0.2, ry * 0.2, 2, bx, 0, rx);
        bg.addColorStop(0, AP.c663);
        bg.addColorStop(1, AP.c664);
        ctx.fillStyle = bg;
        ctx.beginPath();
        ctx.ellipse(bx, 0, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = AP.c665;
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.08, AP.c666, AP.c572, AP.c667, CON_OUTLINE, 2);
      // 2 parked transit buses under open canopy
      l4Box34(ctx, -w * 0.38, -h * 0.3, w * 0.3, h * 0.58, s * 0.06, AP.c629, AP.c668, AP.c669, CON_OUTLINE, 2);
      l4Box34(ctx, w * 0.08, -h * 0.3, w * 0.3, h * 0.58, s * 0.06, AP.c629, AP.c668, AP.c669, CON_OUTLINE, 2);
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.09, AP.c670, AP.c671, AP.c672, CON_OUTLINE, 2);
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
      l4Box34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.64, s * 0.03, AP.c673, AP.c674, AP.c675, CON_OUTLINE, 2);
      // Brick corner cafe building
      drawUrbanBlock34(ctx, -s * 0.4, -s * 0.3, s * 0.52, s * 0.42, s * 0.16, AP.c676, AP.c677, AP.c678, {
        glassFacade: true,
        windowRows: 1,
        rng,
      });
      // Striped cafe awning
      ctx.fillStyle = AP.c679;
      ctx.fillRect(-s * 0.4, s * 0.12, s * 0.52, s * 0.06);
      // 2 patio umbrellas
      for (const [ux, uy, col] of [[s * 0.26, -s * 0.1, AP.c680], [s * 0.26, s * 0.16, AP.c681]] as const) {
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
      l4Box34(ctx, -w * 0.5, -h * 0.5, w, h, s * 0.06, AP.c682, AP.c683, AP.c684, CON_OUTLINE, 2);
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
          [AP.c685, AP.c686, AP.c687],
          AP.c688,
          AP.c689,
          [],
          AP.c690,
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
      ctx.fillStyle = AP.c494;
      ctx.fillRect(-s * 0.44, s * 0.14, s * 0.88, s * 0.24);
      // Brick firehouse main block
      drawUrbanBlock34(ctx, -s * 0.44, -s * 0.36, s * 0.88, s * 0.48, s * 0.2, AP.c691, AP.c692, AP.c693, {
        hvac: true,
        windowRows: 1,
        rng,
      });
      // 2 bright red apparatus bay doors on south elevation
      for (const dx of [-s * 0.22, s * 0.12]) {
        l4MetalPanel(ctx, dx - s * 0.12, s * 0.14, s * 0.24, s * 0.16, AP.c694, AP.c695, AP.c696);
      }
      // Rooftop hose drying tower
      l4Box34(ctx, s * 0.2, -s * 0.34, s * 0.2, s * 0.2, s * 0.12, AP.c697, AP.c698, AP.c699, CON_OUTLINE, 1);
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
      l4Box34(ctx, -s * 0.44, -s * 0.32, s * 0.88, s * 0.64, s * 0.03, AP.c700, AP.c701, AP.c702, CON_OUTLINE, 2);
      // Recessed descending stairwell
      ctx.fillStyle = AP.c703;
      ctx.fillRect(-s * 0.34, -s * 0.14, s * 0.48, s * 0.28);
      ctx.strokeStyle = AP.c704;
      ctx.lineWidth = 1.0;
      for (let i = 1; i < 6; i++) {
        const sx = -s * 0.34 + (i / 6) * s * 0.48;
        ctx.beginPath();
        ctx.moveTo(sx, -s * 0.14);
        ctx.lineTo(sx, s * 0.14);
        ctx.stroke();
      }
      // Glass & steel transit canopy over stairwell
      l4Box34(ctx, -s * 0.36, -s * 0.18, s * 0.52, s * 0.34, s * 0.08, AP.c705, AP.c706, AP.c707, CON_OUTLINE, 3);
      // Glowing metro 'M' totem pylon
      l4Cylinder34(
        ctx,
        s * 0.28,
        -s * 0.04,
        s * 0.08,
        s * 0.16,
        [AP.c708, AP.c709, AP.c710],
        AP.c711,
        AP.c712,
        [],
        AP.c713,
        CON_OUTLINE,
      );
      l4GlowBloom(ctx, s * 0.28, -s * 0.12, s * 0.16, "rgba(130, 212, 255, 0.82)", "rgba(56, 146, 224, 0.32)");
      l4BroadleafTree(ctx, s * 0.3, s * 0.18, s * 0.11, "birch", rng, false);
    },
  },
];

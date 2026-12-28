import { TIER3_POST_APOC_ASSETS_EXTRA } from "./postApocExtra";
import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import type { Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4BroadleafTree, l4CastShadowRect, l4ContactShadow, l4Cylinder34, l4Dome34, l4GlowBloom, l4MetalPanel, l4PitchedBuilding34, l4RockCluster, l4WoodPlanks } from "./level4Primitives";

/* ============================================================================
   Level 4 Post-Apocalyptic Wasteland Procedural Library — 40 Distinct Assets
   100% pure Canvas 2D 3/4 procedural art:
   - Weathered corrugated rust roofs, cracked 3/4 concrete shells, rebar
   - Rusted cylindrical silos/barrels, faceted rubble, overgrown moss & vines
   - Emissive bonfires, toxic green pools, irradiated craters & mutant spores
============================================================================ */

export const RUST_CYL: readonly [string, string, string] = [AP.c1809, AP.c1810, AP.c1811];
export const STEEL_CYL: readonly [string, string, string] = [AP.c1812, AP.c1813, AP.c1814];
export const CONCRETE_ROCK: readonly [string, string, string] = [AP.c1724, AP.c1815, AP.c1816];
export const RUST_ROCK: readonly [string, string, string] = [AP.c1817, AP.c1818, AP.c1819];

export function drawConcreteCracks(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  rng: () => number,
  count = 3,
): void {
  ctx.save();
  ctx.strokeStyle = "rgba(22, 18, 14, 0.72)";
  ctx.lineWidth = 1.1;
  for (let i = 0; i < count; i++) {
    let px = x + w * (0.15 + rng() * 0.7);
    let py = y + h * (0.15 + rng() * 0.7);
    ctx.beginPath();
    ctx.moveTo(px, py);
    for (let seg = 0; seg < 3; seg++) {
      px += (rng() - 0.5) * w * 0.28;
      py += (rng() - 0.5) * h * 0.28;
      ctx.lineTo(px, py);
    }
    ctx.stroke();
  }
  ctx.restore();
}

export function drawCorrugation(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  vertical = true,
  step = 4,
): void {
  ctx.save();
  ctx.strokeStyle = "rgba(24, 14, 9, 0.28)";
  ctx.lineWidth = 0.85;
  if (vertical) {
    for (let px = x + step; px < x + w - 1; px += step) {
      ctx.beginPath();
      ctx.moveTo(px, y + 1);
      ctx.lineTo(px, y + h - 1);
      ctx.stroke();
    }
  } else {
    for (let py = y + step; py < y + h - 1; py += step) {
      ctx.beginPath();
      ctx.moveTo(x + 1, py);
      ctx.lineTo(x + w - 1, py);
      ctx.stroke();
    }
  }
  ctx.restore();
}

export function drawMossVines(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  rx: number,
  ry: number,
  rng: () => number,
  count = 5,
): void {
  ctx.save();
  for (let i = 0; i < count; i++) {
    const px = cx + (rng() - 0.5) * rx * 1.4;
    const py = cy + (rng() - 0.5) * ry * 1.4;
    const r = Math.max(2, Math.min(rx, ry) * (0.14 + rng() * 0.16));
    ctx.fillStyle = i % 2 === 0 ? "rgba(74, 108, 52, 0.78)" : "rgba(104, 138, 66, 0.72)";
    ctx.beginPath();
    ctx.ellipse(px, py, r * 1.25, r * 0.82, rng() * Math.PI, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

export function drawWheelPairs(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  xs: readonly number[],
  wheelW: number,
  wheelH: number,
): void {
  ctx.save();
  for (const frac of xs) {
    const wx = x + w * frac - wheelW * 0.5;
    for (const wy of [y - wheelH * 0.45, y + h - wheelH * 0.55]) {
      ctx.fillStyle = AP.c1820;
      ctx.strokeStyle = AP.c1821;
      ctx.lineWidth = 0.9;
      ctx.beginPath();
      ctx.roundRect(wx, wy, wheelW, wheelH, 1.5);
      ctx.fill();
      ctx.stroke();
    }
  }
  ctx.restore();
}

export const TIER3_POST_APOC_ASSETS: readonly Tier3AssetSpec[] = [
  /* 1. Collapsed Roof Shell */
  {
    id: "pa_ruined_shell",
    name: "Collapsed Roof Shell",
    category: "post_apoc",
    domain: "building",
    footprintM: [20, 14],
    draw: (ctx, s, rng) => {
      const w = s * 0.82;
      const h = s * 0.52;
      const wallH = s * 0.14;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.35;
      l4Box34(ctx, x, y, w, h, wallH, AP.c1822, AP.c1823, AP.c097, AP.c070);
      // Jagged collapsed interior pit
      ctx.fillStyle = AP.c1824;
      ctx.beginPath();
      ctx.moveTo(x + w * 0.12, y + h * 0.14);
      ctx.lineTo(x + w * 0.68, y + h * 0.18);
      ctx.lineTo(x + w * 0.56, y + h * 0.82);
      ctx.lineTo(x + w * 0.14, y + h * 0.78);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = AP.c1825;
      ctx.lineWidth = 1.2;
      ctx.stroke();
      // Exposed rusted rebar beams across pit
      ctx.strokeStyle = AP.c1826;
      ctx.lineWidth = 1.3;
      for (let i = 0; i < 3; i++) {
        const by = y + h * (0.28 + i * 0.22);
        ctx.beginPath();
        ctx.moveTo(x + w * 0.12, by);
        ctx.lineTo(x + w * 0.46 + (rng() - 0.5) * w * 0.14, by + (rng() - 0.5) * 4);
        ctx.stroke();
      }
      l4RockCluster(ctx, x + w * 0.32, y + h * 0.54, s * 0.14, CONCRETE_ROCK, rng, true);
      drawConcreteCracks(ctx, x, y, w, h, rng, 3);
      drawMossVines(ctx, x + w * 0.78, y + h * 0.32, w * 0.18, h * 0.25, rng, 4);
    },
  },

  /* 2. Rusted Steel Bunker */
  {
    id: "pa_rusted_bunker",
    name: "Rusted Steel Bunker",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [18, 14],
    draw: (ctx, s, rng) => {
      const w = s * 0.8;
      const h = s * 0.48;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.3;
      l4Box34(ctx, x, y, w, h, wallH, AP.c1827, AP.c1828, AP.c1829, AP.c1830, 3);
      drawCorrugation(ctx, x + 2, y + 2, w - 4, h - 4, true, Math.max(3.5, w * 0.08));
      // Armored firing slit on south facade
      ctx.fillStyle = AP.c1831;
      ctx.fillRect(x + w * 0.22, y + h + wallH * 0.32, w * 0.56, wallH * 0.3);
      ctx.strokeStyle = AP.c1832;
      ctx.lineWidth = 1;
      ctx.strokeRect(x + w * 0.22, y + h + wallH * 0.32, w * 0.56, wallH * 0.3);
      // Roof hatch & vent pipe
      l4Cylinder34(ctx, -w * 0.16, y + h * 0.48, s * 0.11, s * 0.06, RUST_CYL, AP.c1833, AP.c1834);
      l4Cylinder34(ctx, w * 0.24, y + h * 0.42, s * 0.055, s * 0.12, STEEL_CYL, AP.c1835, AP.c1836);
      drawMossVines(ctx, x + w * 0.14, y + h * 0.8, w * 0.16, h * 0.18, rng, 3);
    },
  },

  /* 3. Scrap-Walled Gatehouse */
  {
    id: "pa_scrap_gate",
    name: "Scrap-Walled Gatehouse",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [18, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.24;
      const wallH = s * 0.14;
      // Central barred scrap gate lintel
      l4Box34(ctx, -w * 0.28, -h * 0.45, w * 0.56, h * 0.86, wallH * 0.85, AP.c1837, AP.c1838, AP.c1839, AP.c1840);
      drawCorrugation(ctx, -w * 0.26, -h * 0.42, w * 0.52, h * 0.8, true, 4);
      // Twin flanking scrap bastions
      for (const bx of [-w * 0.5, w * 0.24]) {
        l4Box34(ctx, bx, -h * 0.72, w * 0.26, h * 1.38, wallH * 1.15, AP.c1841, AP.c1842, AP.c1843, AP.c1840, 2);
        l4MetalPanel(ctx, bx + 3, -h * 0.56, w * 0.26 - 6, h * 0.42, AP.c1844, AP.c1845);
      }
      // Spiked steel barricade teeth across south lip
      ctx.strokeStyle = AP.c1846;
      ctx.lineWidth = 1.4;
      for (let i = -3; i <= 3; i++) {
        const sx = i * (w * 0.07);
        ctx.beginPath();
        ctx.moveTo(sx, h * 0.55);
        ctx.lineTo(sx + (rng() - 0.5) * 3, h * 0.92);
        ctx.stroke();
      }
    },
  },

  /* 4. Scaffold Watchtower */
  {
    id: "pa_scaffold_tower",
    name: "Scaffold Watchtower",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [8, 8],
    draw: (ctx, s, rng) => {
      const b = s * 0.48;
      const wallH = s * 0.22;
      l4ContactShadow(ctx, s * 0.08, s * 0.26, b * 0.82, b * 0.46, 0.48);
      // Cross-braced steel scaffold stilts
      ctx.strokeStyle = AP.c1847;
      ctx.lineWidth = 2.2;
      ctx.beginPath();
      ctx.moveTo(-b * 0.44, -b * 0.1); ctx.lineTo(-b * 0.48, b * 0.62);
      ctx.moveTo(b * 0.44, -b * 0.1); ctx.lineTo(b * 0.48, b * 0.62);
      ctx.moveTo(-b * 0.46, b * 0.18); ctx.lineTo(b * 0.46, b * 0.54);
      ctx.moveTo(b * 0.46, b * 0.18); ctx.lineTo(-b * 0.46, b * 0.54);
      ctx.stroke();
      // Elevated planked deck & rusted tin roof
      l4Box34(ctx, -b * 0.5, -b * 0.52, b, b * 0.72, wallH * 0.5, AP.c1848, AP.c1849, AP.c1850, AP.c1647);
      l4WoodPlanks(ctx, -b * 0.46, -b * 0.48, b * 0.92, b * 0.64, false, AP.c1851, 4);
      l4PitchedBuilding34(ctx, -b * 0.44, -b * 0.56, b * 0.88, b * 0.56, wallH * 0.34, "rust", true, {
        facadeColor: AP.c1852,
        timberFrame: false,
        litWindows: false,
        rng,
      });
    },
  },

  /* 5. Fractured Highway Span */
  {
    id: "pa_cracked_overpass",
    name: "Fractured Highway Span",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [26, 10],
    draw: (ctx, s, rng) => {
      const w = s * 0.88;
      const h = s * 0.34;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.35;
      // Support piers beneath deck
      for (const px of [-w * 0.34, w * 0.24]) {
        l4Box34(ctx, px, y + h * 0.6, w * 0.12, h * 0.36, wallH * 0.9, AP.c1853, AP.c1854, AP.c1855, AP.c1856);
      }
      // Left intact concrete slab
      l4Box34(ctx, x, y, w * 0.52, h, wallH * 0.48, AP.c1857, AP.c1858, AP.c1859, AP.c1856);
      // Right tilted/fractured slab
      ctx.save();
      ctx.translate(w * 0.04, 2);
      ctx.rotate(0.06);
      l4Box34(ctx, 0, y, w * 0.46, h, wallH * 0.48, AP.c1860, AP.c375, AP.c1861, AP.c1856);
      ctx.restore();
      // Faded yellow lane dashes & jagged rebar gap
      ctx.strokeStyle = "rgba(210, 174, 86, 0.56)";
      ctx.lineWidth = 1.6;
      ctx.setLineDash([5, 4]);
      ctx.beginPath();
      ctx.moveTo(x + 6, y + h * 0.5);
      ctx.lineTo(x + w * 0.48, y + h * 0.5);
      ctx.stroke();
      ctx.setLineDash([]);
      drawConcreteCracks(ctx, x, y, w, h, rng, 4);
      drawMossVines(ctx, x + w * 0.5, y + h * 0.5, w * 0.16, h * 0.4, rng, 4);
    },
  },

  /* 6. Overgrown Glasshouse */
  {
    id: "pa_overgrown_greenhouse",
    name: "Overgrown Glasshouse",
    category: "post_apoc",
    domain: "building",
    footprintM: [18, 12],
    draw: (ctx, s, rng) => {
      const w = s * 0.8;
      const h = s * 0.5;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.3;
      l4PitchedBuilding34(ctx, x, y, w, h, wallH, "moss", true, {
        facadeColor: AP.c1862,
        timberFrame: false,
        litWindows: false,
        rng,
      });
      // Shattered glass skylight ribs
      ctx.fillStyle = "rgba(164, 210, 198, 0.34)";
      ctx.fillRect(x + 2, y + 2, w * 0.62, h - 4);
      ctx.strokeStyle = "rgba(38, 48, 42, 0.72)";
      ctx.lineWidth = 1.0;
      for (let i = 1; i <= 4; i++) {
        const gx = x + (i / 5) * w;
        ctx.beginPath();
        ctx.moveTo(gx, y);
        ctx.lineTo(gx, y + h);
        ctx.stroke();
      }
      // Lush wild canopy bursting through roof
      l4BroadleafTree(ctx, x + w * 0.74, y + h * 0.46, s * 0.19, "olive", rng, false);
      drawMossVines(ctx, x + w * 0.3, y + h * 0.6, w * 0.4, h * 0.35, rng, 5);
    },
  },

  /* 7. Scrap Wind Generator */
  {
    id: "pa_jury_rig_wind",
    name: "Scrap Wind Generator",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [8, 8],
    draw: (ctx, s, rng) => {
      const r = s * 0.38;
      l4ContactShadow(ctx, s * 0.08, s * 0.24, r * 0.82, r * 0.42, 0.45);
      // Rusted mast tower
      l4Cylinder34(ctx, 0, s * 0.12, s * 0.08, s * 0.28, RUST_CYL, AP.c1863, AP.c1864, [0.35, 0.72]);
      // Welded hub & 4 salvaged sheet-metal turbine blades
      ctx.save();
      ctx.translate(0, -s * 0.06);
      for (let i = 0; i < 4; i++) {
        ctx.save();
        ctx.rotate((i / 4) * Math.PI * 2 + 0.35);
        l4MetalPanel(ctx, 2, -s * 0.045, r * 0.92, s * 0.09, i % 2 === 0 ? AP.c1865 : AP.c1866, AP.c1867);
        ctx.restore();
      }
      l4Cylinder34(ctx, 0, 0, s * 0.09, s * 0.05, STEEL_CYL, AP.c1868, AP.c1869);
      ctx.restore();
      drawMossVines(ctx, 0, s * 0.24, s * 0.14, s * 0.08, rng, 2);
    },
  },

  /* 8. Rusted Fuel Silos */
  {
    id: "pa_fuel_silos",
    name: "Rusted Fuel Silos",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [18, 12],
    draw: (ctx, s) => {
      const r = s * 0.21;
      const h = s * 0.26;
      // Overhead pipe bridge linking the two tanks
      l4Cylinder34(ctx, -s * 0.22, 0, r, h, RUST_CYL, AP.c1870, AP.c1871, [0.32, 0.68], AP.c1872);
      l4Cylinder34(ctx, s * 0.22, 0, r, h, RUST_CYL, AP.c1873, AP.c1874, [0.32, 0.68], AP.c1872);
      // Connecting rust conduit
      l4Box34(ctx, -s * 0.2, -h * 0.56, s * 0.4, s * 0.07, s * 0.04, AP.c1875, AP.c646, AP.c1876, AP.c1877);
      // Top valve wheels
      for (const ox of [-s * 0.22, s * 0.22]) {
        ctx.strokeStyle = AP.c1878;
        ctx.lineWidth = 1.6;
        ctx.beginPath();
        ctx.arc(ox, -h * 0.5, r * 0.28, 0, Math.PI * 2);
        ctx.stroke();
      }
    },
  },

  /* 9. Beached Cargo Ship Hulk */
  {
    id: "pa_rusted_hulk",
    name: "Beached Cargo Ship Hulk",
    category: "post_apoc",
    domain: "maritime",
    footprintM: [26, 9],
    draw: (ctx, s, rng) => {
      const rx = s * 0.46;
      const ry = s * 0.2;
      l4ContactShadow(ctx, 4, ry * 0.65, rx * 1.05, ry * 1.08, 0.48);
      // 3/4 rusted steel hull side
      ctx.fillStyle = AP.c1809;
      ctx.strokeStyle = AP.c717;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.moveTo(-rx, -ry * 0.5);
      ctx.lineTo(-rx, ry * 0.95);
      ctx.lineTo(rx * 0.38, ry * 1.25);
      ctx.lineTo(rx, ry * 0.35);
      ctx.lineTo(rx, 0);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Main deck hull silhouette
      const hg = ctx.createLinearGradient(-rx, -ry, rx, ry);
      hg.addColorStop(0, AP.c1879);
      hg.addColorStop(1, AP.c1880);
      ctx.fillStyle = hg;
      ctx.beginPath();
      ctx.moveTo(-rx, -ry * 0.72);
      ctx.lineTo(rx * 0.42, -ry);
      ctx.lineTo(rx, 0);
      ctx.lineTo(rx * 0.42, ry);
      ctx.lineTo(-rx, ry * 0.72);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Open flooded cargo hold & aft bridge superstructure
      l4Box34(ctx, -rx * 0.32, -ry * 0.5, rx * 0.76, ry * 0.92, s * 0.04, AP.c1881, AP.c1882, AP.c1883);
      l4Box34(ctx, -rx * 0.88, -ry * 0.56, rx * 0.42, ry * 1.06, s * 0.14, AP.c1884, AP.c1885, AP.c1886, AP.c1840);
      drawMossVines(ctx, rx * 0.25, ry * 0.2, rx * 0.3, ry * 0.5, rng, 3);
    },
  },

  /* 10. Junkyard Barricade */
  {
    id: "pa_junk_barricade",
    name: "Junkyard Barricade",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [14, 4],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.2;
      const wallH = s * 0.11;
      const segs = 4;
      const sw = w / segs;
      for (let i = 0; i < segs; i++) {
        const sx = -w * 0.5 + i * sw;
        const sy = -h * 0.5 + (rng() - 0.5) * 4;
        const rust = i % 2 === 0;
        l4Box34(
          ctx,
          sx,
          sy,
          sw - 1,
          h,
          wallH,
          rust ? AP.c1887 : AP.c1888,
          rust ? AP.c1889 : AP.c1890,
          rust ? AP.c1891 : AP.c1892,
          AP.c1893,
        );
      }
      // Tangled barbed-wire coil along top
      ctx.strokeStyle = AP.c844;
      ctx.lineWidth = 1.0;
      for (let i = 0; i < 7; i++) {
        ctx.beginPath();
        ctx.arc(-w * 0.42 + i * (w * 0.14), -h * 0.35, s * 0.055, 0, Math.PI * 2);
        ctx.stroke();
      }
    },
  },

  /* 11. Blast-Cratered Plaza */
  {
    id: "pa_crater_plaza",
    name: "Blast-Cratered Plaza",
    category: "post_apoc",
    domain: "terrain",
    footprintM: [20, 20],
    draw: (ctx, s, rng) => {
      const r = s * 0.44;
      l4ContactShadow(ctx, 2, 3, r * 1.04, r * 0.88, 0.35);
      // Cracked outer concrete apron
      const og = ctx.createRadialGradient(-r * 0.2, -r * 0.2, r * 0.1, 0, 0, r);
      og.addColorStop(0, AP.c1894);
      og.addColorStop(0.72, AP.c1895);
      og.addColorStop(1, AP.c1896);
      ctx.fillStyle = og;
      ctx.strokeStyle = AP.c1735;
      ctx.lineWidth = 1.4;
      ctx.beginPath();
      ctx.ellipse(0, 0, r, r * 0.84, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Recessed terraced blast pit
      const ig = ctx.createRadialGradient(r * 0.1, r * 0.1, r * 0.06, 0, 0, r * 0.58);
      ig.addColorStop(0, AP.c1897);
      ig.addColorStop(0.7, AP.c1898);
      ig.addColorStop(1, AP.c1899);
      ctx.fillStyle = ig;
      ctx.beginPath();
      ctx.ellipse(0, 0, r * 0.58, r * 0.48, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Shattered concrete chunks around rim
      l4RockCluster(ctx, -r * 0.58, -r * 0.22, s * 0.12, CONCRETE_ROCK, rng, true);
      l4RockCluster(ctx, r * 0.54, r * 0.26, s * 0.11, CONCRETE_ROCK, rng, false);
      drawConcreteCracks(ctx, -r * 0.8, -r * 0.65, r * 1.6, r * 1.3, rng, 5);
    },
  },

  /* 12. Patchwork Tarp Stall */
  {
    id: "pa_tarp_market",
    name: "Patchwork Tarp Stall",
    category: "post_apoc",
    domain: "prop",
    footprintM: [7, 5],
    draw: (ctx, s, rng) => {
      const w = s * 0.74;
      const h = s * 0.44;
      const wallH = s * 0.12;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.25;
      l4CastShadowRect(ctx, x, y, w, h + wallH, 5, 6, 0.38);
      // Wooden counter beneath canopy
      l4Box34(ctx, x + 3, y + h * 0.55, w - 6, h * 0.42, wallH * 0.75, AP.c1900, AP.c1901, AP.c1902);
      // Stitched two-tone canvas tarp canopy
      ctx.fillStyle = AP.c1903;
      ctx.fillRect(x, y, w * 0.56, h);
      ctx.fillStyle = AP.c1904;
      ctx.fillRect(x + w * 0.56, y, w * 0.44, h);
      // Patchwork seam & sag folds
      ctx.strokeStyle = AP.c1175;
      ctx.lineWidth = 1.3;
      ctx.strokeRect(x, y, w, h);
      ctx.beginPath();
      ctx.moveTo(x + w * 0.56, y);
      ctx.lineTo(x + w * 0.56, y + h);
      ctx.stroke();
      // Corner support poles
      ctx.fillStyle = AP.c1905;
      for (const [px, py] of [[x, y], [x + w - 3, y], [x, y + h - 3], [x + w - 3, y + h - 3]]) {
        ctx.fillRect(px, py, 3, 3);
      }
      drawMossVines(ctx, x + w * 0.18, y + h * 0.22, w * 0.15, h * 0.15, rng, 2);
    },
  },

  /* 13. Leaning Radio Tower */
  {
    id: "pa_radio_mast",
    name: "Leaning Radio Tower",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [10, 10],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4ContactShadow(ctx, s * 0.14, s * 0.16, r * 1.05, r * 0.52, 0.42);
      // Concrete foundation pad
      l4Box34(ctx, -r * 0.52, -r * 0.42, r * 1.04, r * 0.84, s * 0.08, AP.c1787, AP.c1906, AP.c1773);
      // Leaning steel lattice truss legs
      ctx.strokeStyle = AP.c1907;
      ctx.lineWidth = 1.8;
      ctx.beginPath();
      ctx.moveTo(-r * 0.44, -r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.moveTo(r * 0.44, -r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.moveTo(-r * 0.44, r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.moveTo(r * 0.44, r * 0.34); ctx.lineTo(r * 0.18, -r * 0.12);
      ctx.stroke();
      // Guy wires
      ctx.strokeStyle = "rgba(42, 34, 28, 0.55)";
      ctx.lineWidth = 0.9;
      for (const [gx, gy] of [[-r, -r * 0.6], [r, -r * 0.6], [-r, r * 0.7], [r, r * 0.7]]) {
        ctx.beginPath();
        ctx.moveTo(r * 0.18, -r * 0.12);
        ctx.lineTo(gx, gy);
        ctx.stroke();
      }
      // Red warning beacon at apex
      ctx.fillStyle = AP.c1908;
      ctx.beginPath();
      ctx.arc(r * 0.18, -r * 0.12, s * 0.045, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, r * 0.18, -r * 0.12, s * 0.18, "rgba(255, 110, 80, 0.72)", "rgba(220, 48, 28, 0.22)");
    },
  },

  /* 14. Corrugated Tin Shanty */
  {
    id: "pa_shanty_shack",
    name: "Corrugated Tin Shanty",
    category: "post_apoc",
    domain: "building",
    footprintM: [10, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.72;
      const h = s * 0.44;
      const wallH = s * 0.16;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.3;
      l4PitchedBuilding34(ctx, x, y, w, h, wallH, "rust", true, {
        facadeColor: AP.c487,
        timberFrame: true,
        litWindows: true,
        chimney: true,
        rng,
      });
      // Patched corrugated sheet overlay
      l4MetalPanel(ctx, x + w * 0.08, y + h * 0.12, w * 0.36, h * 0.34, AP.c1909, AP.c1910);
      drawCorrugation(ctx, x + 2, y + h * 0.52, w - 4, h * 0.44, true, 4);
    },
  },

  /* 15. Container Compound */
  {
    id: "pa_shipping_fort",
    name: "Container Compound",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [24, 18],
    draw: (ctx, s, rng) => {
      const wallH = s * 0.11;
      // North rusted red container
      l4Box34(ctx, -s * 0.44, -s * 0.38, s * 0.88, s * 0.2, wallH, AP.c1911, AP.c1912, AP.c1913);
      drawCorrugation(ctx, -s * 0.42, -s * 0.36, s * 0.84, s * 0.16, true, 4);
      // West ochre container
      l4Box34(ctx, -s * 0.44, -s * 0.16, s * 0.2, s * 0.32, wallH, AP.c1914, AP.c1915, AP.c1916);
      drawCorrugation(ctx, -s * 0.42, -s * 0.14, s * 0.16, s * 0.28, false, 4);
      // South weathered teal container
      l4Box34(ctx, -s * 0.44, s * 0.16, s * 0.88, s * 0.2, wallH, AP.c1917, AP.c1918, AP.c1919);
      drawCorrugation(ctx, -s * 0.42, s * 0.18, s * 0.84, s * 0.16, true, 4);
      // Courtyard drum & campfire
      l4Cylinder34(ctx, s * 0.16, 0, s * 0.06, s * 0.09, RUST_CYL, AP.c1920, AP.c1921);
      drawMossVines(ctx, s * 0.28, -s * 0.26, s * 0.12, s * 0.1, rng, 3);
    },
  },

  /* 16. Patched Water Cistern */
  {
    id: "pa_water_cistern",
    name: "Patched Water Cistern",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.34;
      const h = s * 0.22;
      l4Cylinder34(ctx, 0, 0, r, h, STEEL_CYL, AP.c1922, AP.c1923, [0.28, 0.64], AP.c1924);
      // Shimmering stored water surface inside open rim
      const wg = ctx.createRadialGradient(-r * 0.14, -h * 0.54, r * 0.06, 0, -h * 0.5, r * 0.72);
      wg.addColorStop(0, AP.c1925);
      wg.addColorStop(0.65, AP.c1926);
      wg.addColorStop(1, AP.c1927);
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, -h * 0.5 + 0.5, r * 0.74, r * 0.3, 0, 0, Math.PI * 2);
      ctx.fill();
      // Welded rust patch plate on front cylinder wall
      l4MetalPanel(ctx, -r * 0.34, -h * 0.1, r * 0.52, h * 0.46, AP.c1928, AP.c1929);
    },
  },

  /* 17. Salvaged Solar Rig */
  {
    id: "pa_solar_scav",
    name: "Salvaged Solar Rig",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [12, 8],
    draw: (ctx, s, rng) => {
      const w = s * 0.78;
      const h = s * 0.42;
      const x = -w * 0.5;
      const y = -h * 0.5 - s * 0.04;
      l4Box34(ctx, x, y, w, h, s * 0.09, AP.c1930, AP.c1931, AP.c1932, AP.c1933);
      // Photovoltaic grid cells
      ctx.strokeStyle = "rgba(168, 214, 236, 0.38)";
      ctx.lineWidth = 0.9;
      for (let i = 1; i < 4; i++) {
        const px = x + (i / 4) * w;
        ctx.beginPath(); ctx.moveTo(px, y + 1); ctx.lineTo(px, y + h - 1); ctx.stroke();
      }
      ctx.beginPath(); ctx.moveTo(x + 1, y + h * 0.5); ctx.lineTo(x + w - 1, y + h * 0.5); ctx.stroke();
      // Cracked dead cell & jury-rigged battery box
      ctx.fillStyle = "rgba(26, 22, 20, 0.7)";
      ctx.fillRect(x + w * 0.5, y + h * 0.5, w * 0.25, h * 0.5);
      drawConcreteCracks(ctx, x + w * 0.5, y + h * 0.5, w * 0.25, h * 0.5, rng, 2);
      l4Box34(ctx, x + w * 0.76, y + h * 0.14, w * 0.2, h * 0.56, s * 0.07, AP.c1934, AP.c1935, AP.c1936);
    },
  },

  /* 18. Subterranean Vault Door */
  {
    id: "pa_vault_hatch",
    name: "Subterranean Vault Door",
    category: "post_apoc",
    domain: "fortification",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.38;
      // Heavy concrete collar & armored steel blast door
      l4Cylinder34(ctx, 0, s * 0.04, r, s * 0.14, STEEL_CYL, AP.c1937, AP.c1938, [0.5], AP.c1939);
      l4Dome34(ctx, 0, -s * 0.03, r * 0.74, 0, [AP.c1940, AP.c1941, AP.c509], 6, AP.c1942);
      // Hazard yellow gear ring & central locking wheel
      ctx.strokeStyle = AP.c1943;
      ctx.lineWidth = 2.4;
      ctx.beginPath();
      ctx.arc(0, -s * 0.03, r * 0.52, 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = AP.c1944;
      ctx.lineWidth = 1.6;
      for (let i = 0; i < 4; i++) {
        const a = (i / 4) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.03);
        ctx.lineTo(Math.cos(a) * r * 0.44, -s * 0.03 + Math.sin(a) * r * 0.44);
        ctx.stroke();
      }
    },
  },

  /* 19. Bio-Fuel Refinery Still */
  {
    id: "pa_refinery_still",
    name: "Bio-Fuel Refinery Still",
    category: "post_apoc",
    domain: "infrastructure",
    footprintM: [18, 12],
    draw: (ctx, s, rng) => {
      const w = s * 0.5;
      const h = s * 0.44;
      const wallH = s * 0.14;
      l4Box34(ctx, -s * 0.42, -h * 0.5 - wallH * 0.25, w, h, wallH, AP.c1945, AP.c1946, AP.c1947);
      drawCorrugation(ctx, -s * 0.4, -h * 0.5 - wallH * 0.2, w - 4, h - 4, false, 4);
      // Distillation column cylinder & copper condenser dome
      l4Cylinder34(ctx, s * 0.24, 0, s * 0.17, s * 0.28, RUST_CYL, AP.c1948, AP.c1949, [0.28, 0.66]);
      l4Dome34(ctx, s * 0.24, -s * 0.14, s * 0.13, 0, [AP.c1950, AP.c1951, AP.c1952], 4);
      // Overhead pipe & firebox ember glow
      l4Box34(ctx, -s * 0.04, -s * 0.12, s * 0.24, s * 0.06, s * 0.03, AP.c569, AP.c1938, AP.c1953);
      l4GlowBloom(ctx, -s * 0.18, h * 0.48, s * 0.16, "rgba(255, 196, 98, 0.7)", "rgba(255, 110, 36, 0.24)");
      drawMossVines(ctx, -s * 0.36, -h * 0.35, s * 0.12, s * 0.1, rng, 2);
    },
  },

  /* 20. Toppled Concrete Tower */
  {
    id: "pa_collapsed_tower",
    name: "Toppled Concrete Tower",
    category: "post_apoc",
    domain: "building",
    footprintM: [24, 10],
    draw: (ctx, s, rng) => {
      const w = s * 0.86;
      const h = s * 0.3;
      const wallH = s * 0.14;
      const x = -w * 0.5;
      const y = -h * 0.5 - wallH * 0.25;
      l4Box34(ctx, x, y, w, h, wallH, AP.c1954, AP.c1955, AP.c1956);
      // Shattered window bays along fallen tower shaft
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = AP.c1957;
        ctx.fillRect(x + w * (0.1 + i * 0.2), y + h * 0.22, w * 0.12, h * 0.52);
      }
      drawConcreteCracks(ctx, x, y, w, h, rng, 5);
      l4RockCluster(ctx, x + w * 0.88, y + h * 0.55, s * 0.14, CONCRETE_ROCK, rng, true);
      drawMossVines(ctx, x + w * 0.24, y + h * 0.72, w * 0.24, h * 0.28, rng, 4);
    },
  },
  ...TIER3_POST_APOC_ASSETS_EXTRA,
];

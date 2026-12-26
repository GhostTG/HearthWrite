import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import { type Tier3AssetSpec } from "../tier3Cartography";
import { l4Box34, l4BroadleafTree, l4ContactShadow, l4CrystalCluster, l4Cylinder34, l4GlowBloom, l4RockCluster, l4StoneBridge34, l4TimberBridge34 } from "./level4Primitives";

export const TIER3_NATURE_ASSETS_EXTRA: readonly Tier3AssetSpec[] = [
{
    id: "nat_crystal_cluster",
    name: "Bioluminescent Crystals",
    category: "nature",
    domain: "terrain",
    footprintM: [5, 5],
    draw: (ctx, s) => {
      l4CrystalCluster(ctx, 0, s * 0.08, s * 0.42, "cyan");
    },
  },
  {
    id: "nat_crater_pit",
    name: "Impact Crater",
    category: "nature",
    domain: "terrain",
    footprintM: [14, 14],
    draw: (ctx, s, rng) => {
      const r = s * 0.45;
      // Outer raised sunlit ejecta rim
      const rim = ctx.createLinearGradient(-r, -r, r, r);
      rim.addColorStop(0, AP.c1707);
      rim.addColorStop(0.5, AP.c1708);
      rim.addColorStop(1, AP.c1709);
      ctx.fillStyle = rim;
      ctx.strokeStyle = AP.c1710;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, 0, r, r * 0.84, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Recessed concave basin (inverted light: dark top-left, sunlit bottom-right)
      const pit = ctx.createLinearGradient(-r * 0.6, -r * 0.5, r * 0.6, r * 0.5);
      pit.addColorStop(0, AP.c1711);
      pit.addColorStop(0.55, AP.c1712);
      pit.addColorStop(1, AP.c1713);
      ctx.fillStyle = pit;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.03, r * 0.74, r * 0.6, 0, 0, Math.PI * 2);
      ctx.fill();
      // Radial erosion hachures & rim stones
      ctx.strokeStyle = "rgba(38, 30, 22, 0.36)";
      ctx.lineWidth = 0.85;
      for (let i = 0; i < 12; i++) {
        const a = (i / 12) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(Math.cos(a) * r * 0.76, Math.sin(a) * r * 0.62);
        ctx.lineTo(Math.cos(a) * r * 0.96, Math.sin(a) * r * 0.8);
        ctx.stroke();
      }
      l4RockCluster(ctx, -r * 0.56, r * 0.32, r * 0.2, [AP.c1714, AP.c1715, AP.c1716], rng, false);
    },
  },
  {
    id: "nat_garden_plot",
    name: "Cultivated Garden Plot",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 7],
    draw: (ctx, s, rng) => {
      const w = s * 0.84;
      const h = s * 0.54;
      // 3/4 timber raised-bed frame
      l4Box34(ctx, -w * 0.5, -h * 0.5 - 3, w, h, 7, AP.c1717, AP.c1718, AP.c1250, AP.c1215, 2);
      // Dark tilled soil interior
      ctx.fillStyle = AP.c1719;
      ctx.fillRect(-w * 0.44, -h * 0.42 - 3, w * 0.88, h * 0.82);
      // Lush leafy crop rows with occasional produce dots
      for (let row = 0; row < 4; row++) {
        const ry = -h * 0.32 - 3 + row * (h * 0.21);
        ctx.strokeStyle = AP.c1720;
        ctx.lineWidth = 1.4;
        ctx.beginPath();
        ctx.moveTo(-w * 0.4, ry + 2);
        ctx.lineTo(w * 0.4, ry + 2);
        ctx.stroke();
        for (let col = 0; col < 6; col++) {
          const cx = -w * 0.34 + col * (w * 0.136) + (rng() - 0.5) * 2;
          ctx.fillStyle = (row + col) % 2 === 0 ? AP.c1721 : AP.c1722;
          ctx.beginPath();
          ctx.arc(cx, ry, Math.max(2.6, s * 0.055), 0, Math.PI * 2);
          ctx.fill();
          if (row === 1 && col % 2 === 0) {
            ctx.fillStyle = AP.c1723;
            ctx.beginPath();
            ctx.arc(cx + 1, ry - 1, 1.5, 0, Math.PI * 2);
            ctx.fill();
          }
        }
      }
    },
  },
  {
    id: "nat_campfire",
    name: "Lit Campfire Ring",
    category: "nature",
    domain: "prop",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const r = s * 0.36;
      l4ContactShadow(ctx, 2, r * 0.22, r * 1.15, r * 0.85, 0.42);
      // Ring of 3/4 shaded hearth stones
      for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        const sx = Math.cos(a) * r * 0.78;
        const sy = Math.sin(a) * r * 0.64;
        ctx.fillStyle = i % 2 === 0 ? AP.c1724 : AP.c1725;
        ctx.strokeStyle = AP.c1726;
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.ellipse(sx, sy, r * 0.25, r * 0.19, a, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      // Crossed charred firewood logs
      ctx.strokeStyle = AP.c398;
      ctx.lineWidth = Math.max(3, r * 0.22);
      ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(-r * 0.42, -r * 0.26); ctx.lineTo(r * 0.42, r * 0.26);
      ctx.moveTo(r * 0.42, -r * 0.26); ctx.lineTo(-r * 0.42, r * 0.26);
      ctx.stroke();
      // Warm roaring fire core + bloom
      l4GlowBloom(ctx, 0, -r * 0.08, r * 1.65, "rgba(255, 224, 128, 0.86)", "rgba(255, 128, 36, 0.42)");
      ctx.fillStyle = AP.c062;
      ctx.beginPath();
      ctx.moveTo(-r * 0.34, r * 0.14);
      ctx.quadraticCurveTo(-r * 0.22, -r * 0.52, 0, -r * 0.68);
      ctx.quadraticCurveTo(r * 0.24, -r * 0.48, r * 0.34, r * 0.14);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = AP.c1727;
      ctx.beginPath();
      ctx.arc(0, -r * 0.04, r * 0.22, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_camp_tent",
    name: "Canvas Ridge Tent",
    category: "nature",
    domain: "prop",
    footprintM: [5, 4],
    draw: (ctx, s) => {
      const w = s * 0.76;
      const h = s * 0.46;
      l4ContactShadow(ctx, 4, h * 0.38, w * 0.56, h * 0.52, 0.42);
      // 3/4 pitched canvas roof slopes
      ctx.fillStyle = AP.c1728;
      ctx.beginPath();
      ctx.moveTo(-w * 0.44, -h * 0.42);
      ctx.lineTo(w * 0.44, -h * 0.42);
      ctx.lineTo(w * 0.5, h * 0.08);
      ctx.lineTo(-w * 0.5, h * 0.08);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = AP.c1729;
      ctx.beginPath();
      ctx.moveTo(-w * 0.5, h * 0.08);
      ctx.lineTo(w * 0.5, h * 0.08);
      ctx.lineTo(w * 0.44, h * 0.48);
      ctx.lineTo(-w * 0.44, h * 0.48);
      ctx.closePath();
      ctx.fill();
      // Front triangular gable + dark tent opening
      ctx.fillStyle = AP.c1730;
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.42);
      ctx.lineTo(w * 0.24, h * 0.48);
      ctx.lineTo(-w * 0.24, h * 0.48);
      ctx.closePath();
      ctx.fill();
      ctx.fillStyle = AP.c1731;
      ctx.beginPath();
      ctx.moveTo(0, -h * 0.08);
      ctx.lineTo(w * 0.13, h * 0.48);
      ctx.lineTo(-w * 0.13, h * 0.48);
      ctx.closePath();
      ctx.fill();
      // Outline & ridge beam
      ctx.strokeStyle = AP.c1732;
      ctx.lineWidth = 1.3;
      ctx.strokeRect(-w * 0.46, -h * 0.42, w * 0.92, h * 0.9);
      ctx.lineWidth = 1.8;
      ctx.beginPath();
      ctx.moveTo(-w * 0.48, -h * 0.42);
      ctx.lineTo(w * 0.48, -h * 0.42);
      ctx.stroke();
    },
  },
  {
    id: "nat_standing_stones",
    name: "Ancient Standing Stones",
    category: "nature",
    domain: "terrain",
    footprintM: [12, 12],
    draw: (ctx, s) => {
      const r = s * 0.34;
      l4ContactShadow(ctx, 0, r * 0.12, r * 1.12, r * 0.88, 0.22);
      l4GlowBloom(ctx, 0, 0, r * 0.72, "rgba(110, 224, 240, 0.34)", "rgba(56, 152, 180, 0.1)");
      for (let i = 0; i < 6; i++) {
        const a = (i / 6) * Math.PI * 2 - Math.PI * 0.5;
        const sx = Math.cos(a) * r;
        const sy = Math.sin(a) * r * 0.82;
        const sw = s * 0.12;
        const sh = s * 0.09;
        const wallH = s * 0.16;
        l4Box34(ctx, sx - sw * 0.5, sy - sh * 0.5 - wallH * 0.5, sw, sh, wallH, AP.c1733, AP.c1734, AP.c1184, AP.c1735, 1.5);
        // Glowing carved rune dot on monolith face
        ctx.fillStyle = AP.c1736;
        ctx.beginPath();
        ctx.arc(sx, sy + wallH * 0.1, Math.max(1.2, s * 0.018), 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_stone_well",
    name: "Village Stone Well",
    category: "nature",
    domain: "prop",
    footprintM: [4, 4],
    draw: (ctx, s) => {
      const r = s * 0.3;
      // 3/4 cylindrical dressed-stone well drum with deep water interior
      l4Cylinder34(
        ctx,
        0,
        s * 0.1,
        r,
        s * 0.24,
        [AP.c1737, AP.c1738, AP.c1739],
        AP.c1740,
        AP.c1741,
        [0.48],
        AP.c1742,
        AP.c1430,
      );
      // Timber roof support posts
      ctx.fillStyle = AP.c1743;
      ctx.strokeStyle = AP.c1215;
      ctx.lineWidth = 1.0;
      ctx.fillRect(-r * 0.82, -s * 0.24, r * 0.2, s * 0.32);
      ctx.strokeRect(-r * 0.82, -s * 0.24, r * 0.2, s * 0.32);
      ctx.fillRect(r * 0.62, -s * 0.24, r * 0.2, s * 0.32);
      ctx.strokeRect(r * 0.62, -s * 0.24, r * 0.2, s * 0.32);
      // Small pitched shingle well canopy
      l4Box34(ctx, -r * 1.05, -s * 0.36, r * 2.1, s * 0.16, s * 0.08, AP.c1744, AP.c1745, AP.c1746, AP.c1747, 1);
    },
  },
  {
    id: "nat_wood_bridge",
    name: "Timber Footbridge",
    category: "nature",
    domain: "infrastructure",
    footprintM: [12, 4],
    draw: (ctx, s, rng) => {
      l4TimberBridge34(ctx, s * 0.9, s * 0.4, rng);
    },
  },
  {
    id: "nat_stone_bridge",
    name: "Arched Stone Bridge",
    category: "nature",
    domain: "infrastructure",
    footprintM: [16, 6],
    draw: (ctx, s, rng) => {
      l4StoneBridge34(ctx, s * 0.92, s * 0.42, true, rng);
    },
  },
  {
    id: "nat_ruin_pillars",
    name: "Overgrown Ruin Pillars",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 8],
    draw: (ctx, s, rng) => {
      const r = s * 0.1;
      // 4 broken 3/4 stone columns at varied heights
      const cols: ReadonlyArray<readonly [number, number, number]> = [
        [-s * 0.26, -s * 0.16, s * 0.28],
        [s * 0.24, -s * 0.14, s * 0.2],
        [-s * 0.22, s * 0.18, s * 0.14],
        [s * 0.22, s * 0.16, s * 0.24],
      ];
      for (const [px, py, ph] of cols) {
        l4Cylinder34(ctx, px, py, r, ph, [AP.c1748, AP.c1749, AP.c1242], AP.c1308, AP.c1750, [], AP.c1751, AP.c1735);
      }
      // Overgrown moss & rubble rocks
      l4RockCluster(ctx, 0, s * 0.04, s * 0.18, [AP.c1752, AP.c325, AP.c1753], rng, true);
    },
  },
  {
    id: "nat_mushroom_ring",
    name: "Bioluminescent Fairy Ring",
    category: "nature",
    domain: "vegetation",
    footprintM: [7, 7],
    draw: (ctx, s, rng) => {
      const r = s * 0.35;
      l4GlowBloom(ctx, 0, 0, r * 1.48, "rgba(130, 244, 198, 0.56)", "rgba(62, 196, 152, 0.22)");
      for (let i = 0; i < 9; i++) {
        const a = (i / 9) * Math.PI * 2 + (rng() - 0.5) * 0.14;
        const mx = Math.cos(a) * r * (0.86 + rng() * 0.14);
        const my = Math.sin(a) * r * 0.78 * (0.86 + rng() * 0.14);
        const capR = s * (0.075 + rng() * 0.025);
        l4ContactShadow(ctx, mx + 1.5, my + capR * 0.75, capR * 0.95, capR * 0.5, 0.38);
        // Stem
        ctx.fillStyle = AP.c1754;
        ctx.strokeStyle = AP.c1755;
        ctx.lineWidth = 0.8;
        ctx.fillRect(mx - capR * 0.26, my, capR * 0.52, capR * 0.72);
        ctx.strokeRect(mx - capR * 0.26, my, capR * 0.52, capR * 0.72);
        // Shaded 3/4 mushroom cap dome
        const cg = ctx.createRadialGradient(mx - capR * 0.3, my - capR * 0.35, 1, mx, my, capR);
        if (i % 2 === 0) {
          cg.addColorStop(0, AP.c1756);
          cg.addColorStop(0.55, AP.c1757);
          cg.addColorStop(1, AP.c1758);
        } else {
          cg.addColorStop(0, AP.c1759);
          cg.addColorStop(0.55, AP.c1760);
          cg.addColorStop(1, AP.c1761);
        }
        ctx.fillStyle = cg;
        ctx.beginPath();
        ctx.ellipse(mx, my - capR * 0.05, capR, capR * 0.72, 0, Math.PI, 0);
        ctx.quadraticCurveTo(mx, my + capR * 0.26, mx - capR, my - capR * 0.05);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_ancient_stump",
    name: "Hollow Ancient Stump",
    category: "nature",
    domain: "vegetation",
    footprintM: [5, 5],
    draw: (ctx, s) => {
      const r = s * 0.34;
      // Buttressed roots
      l4ContactShadow(ctx, 3, r * 0.52, r * 1.25, r * 0.78, 0.44);
      ctx.fillStyle = AP.c1762;
      ctx.strokeStyle = AP.c1225;
      ctx.lineWidth = 1.1;
      for (const ang of [0.3, 1.4, 2.5, 3.6, 5.1]) {
        ctx.beginPath();
        ctx.ellipse(Math.cos(ang) * r * 0.88, r * 0.26 + Math.sin(ang) * r * 0.44, r * 0.34, r * 0.16, ang, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      // 3/4 gnarled bark cylinder with heartwood top
      l4Cylinder34(ctx, 0, 0, r * 0.88, s * 0.26, [AP.c1705, AP.c1763, AP.c1764], AP.c1765, AP.c1766, [], AP.c1767, AP.c1225);
      // Growth rings & dark hollow center
      ctx.strokeStyle = "rgba(74, 48, 24, 0.46)";
      ctx.lineWidth = 0.85;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.13, r * 0.56, r * 0.24, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.fillStyle = AP.c1215;
      ctx.beginPath();
      ctx.ellipse(0, -s * 0.13, r * 0.26, r * 0.11, 0, 0, Math.PI * 2);
      ctx.fill();
    },
  },
  {
    id: "nat_waterfall_pool",
    name: "Cascade Plunge Pool",
    category: "nature",
    domain: "terrain",
    footprintM: [12, 10],
    draw: (ctx, s, rng) => {
      const rx = s * 0.44;
      const ry = s * 0.3;
      // Deep plunge pool
      const wg = ctx.createRadialGradient(0, s * 0.12, 2, 0, s * 0.12, rx);
      wg.addColorStop(0, AP.c1768);
      wg.addColorStop(0.55, AP.c1769);
      wg.addColorStop(1, AP.c1770);
      ctx.fillStyle = wg;
      ctx.strokeStyle = AP.c1771;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.14, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Cliff rocks flanking the cascade
      l4RockCluster(ctx, -rx * 0.62, -ry * 0.72, s * 0.22, [AP.c1772, AP.c1725, AP.c1773], rng, true);
      l4RockCluster(ctx, rx * 0.62, -ry * 0.72, s * 0.22, [AP.c1772, AP.c1725, AP.c1773], rng, true);
      // Plunging whitewater cascade
      const cg = ctx.createLinearGradient(0, -ry * 1.35, 0, s * 0.12);
      cg.addColorStop(0, AP.c1774);
      cg.addColorStop(0.6, AP.c1775);
      cg.addColorStop(1, AP.c688);
      ctx.fillStyle = cg;
      ctx.fillRect(-rx * 0.28, -ry * 1.28, rx * 0.56, ry * 1.48);
      // Foam splash mist & concentric ripples
      l4GlowBloom(ctx, 0, s * 0.06, rx * 0.52, "rgba(235, 252, 255, 0.85)", "rgba(140, 224, 240, 0.28)");
      ctx.strokeStyle = "rgba(232, 250, 254, 0.65)";
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.ellipse(0, s * 0.14, rx * 0.56, ry * 0.38, 0, 0, Math.PI * 2);
      ctx.stroke();
    },
  },
  {
    id: "nat_rope_bridge",
    name: "Suspension Rope Bridge",
    category: "nature",
    domain: "infrastructure",
    footprintM: [14, 5],
    draw: (ctx, s) => {
      const w = s * 0.88;
      const h = s * 0.3;
      l4ContactShadow(ctx, 0, h * 0.36, w * 0.48, h * 0.45, 0.36);
      // Anchor posts at both ends
      for (const px of [-w * 0.48, w * 0.44]) {
        for (const py of [-h * 0.56, h * 0.32]) {
          l4Box34(ctx, px, py, s * 0.06, s * 0.06, s * 0.08, AP.c1227, AP.c1776, AP.c1444, AP.c1225);
        }
      }
      // Spaced weathered oak slats with slight catenary dip
      const slats = 9;
      for (let i = 0; i < slats; i++) {
        const t = (i + 0.5) / slats;
        const x = -w * 0.42 + t * w * 0.84;
        const sag = Math.sin(t * Math.PI) * h * 0.14;
        l4Box34(ctx, x - w * 0.036, -h * 0.34 + sag, w * 0.072, h * 0.68, 2.5, AP.c1777, AP.c1778, AP.c1779, AP.c1215);
      }
      // Braided catenary suspension ropes
      ctx.strokeStyle = AP.c1780;
      ctx.lineWidth = 1.6;
      for (const sy of [-h * 0.44, h * 0.44]) {
        ctx.beginPath();
        ctx.moveTo(-w * 0.46, sy);
        ctx.quadraticCurveTo(0, sy + h * 0.22, w * 0.46, sy);
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_cairn_marker",
    name: "Trailhead Stone Cairn",
    category: "nature",
    domain: "prop",
    footprintM: [3, 3],
    draw: (ctx, s) => {
      const r = s * 0.32;
      l4ContactShadow(ctx, 2, r * 0.56, r * 1.12, r * 0.64, 0.44);
      const stones: ReadonlyArray<readonly [number, number, number, string, string]> = [
        [0, r * 0.32, r * 0.96, AP.c1781, AP.c1782],
        [-r * 0.04, r * 0.04, r * 0.74, AP.c1783, AP.c123],
        [r * 0.03, -r * 0.22, r * 0.52, AP.c1784, AP.c1785],
        [0, -r * 0.44, r * 0.32, AP.c1786, AP.c1787],
      ];
      for (const [cx, cy, rr, hi, lo] of stones) {
        const g = ctx.createLinearGradient(cx - rr, cy - rr * 0.5, cx + rr, cy + rr * 0.5);
        g.addColorStop(0, hi);
        g.addColorStop(1, lo);
        ctx.fillStyle = g;
        ctx.strokeStyle = AP.c1726;
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        ctx.ellipse(cx, cy, rr, rr * 0.56, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_geyser_vent",
    name: "Geothermal Steam Vent",
    category: "nature",
    domain: "terrain",
    footprintM: [8, 8],
    draw: (ctx, s, rng) => {
      const r = s * 0.4;
      l4ContactShadow(ctx, 2, r * 0.16, r * 1.05, r * 0.82, 0.38);
      // Travertine mineral sinter terrace
      const tg = ctx.createRadialGradient(-r * 0.15, -r * 0.15, r * 0.15, 0, 0, r);
      tg.addColorStop(0, AP.c1788);
      tg.addColorStop(0.6, AP.c1789);
      tg.addColorStop(1, AP.c1790);
      ctx.fillStyle = tg;
      ctx.strokeStyle = AP.c1791;
      ctx.lineWidth = 1.25;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.06, r, r * 0.78, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Boiling turquoise vent core
      const vg = ctx.createRadialGradient(0, r * 0.04, 1, 0, r * 0.04, r * 0.48);
      vg.addColorStop(0, AP.c1792);
      vg.addColorStop(0.5, AP.c1793);
      vg.addColorStop(1, AP.c1794);
      ctx.fillStyle = vg;
      ctx.beginPath();
      ctx.ellipse(0, r * 0.06, r * 0.48, r * 0.36, 0, 0, Math.PI * 2);
      ctx.fill();
      l4GlowBloom(ctx, 0, -r * 0.08, r * 1.1, "rgba(220, 252, 255, 0.72)", "rgba(110, 220, 232, 0.28)");
      // Rising steam puffs
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = `rgba(242, 252, 255, ${0.46 - i * 0.08})`;
        ctx.beginPath();
        ctx.arc((rng() - 0.5) * r * 0.34, -r * (0.14 + i * 0.2), r * (0.18 + i * 0.07), 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  // --- 4 Brand-New Level 4 Nature Assets ---
  {
    id: "nat_cherry_blossom",
    name: "Cherry Blossom Tree",
    category: "nature",
    domain: "vegetation",
    footprintM: [9, 9],
    draw: (ctx, s, rng) => {
      const r = s * 0.43;
      // Scattered fallen sakura petals around ground shadow
      for (let i = 0; i < 12; i++) {
        const a = rng() * Math.PI * 2;
        const d = r * (0.72 + rng() * 0.38);
        ctx.fillStyle = i % 2 === 0 ? "rgba(248, 196, 212, 0.85)" : "rgba(232, 148, 174, 0.78)";
        ctx.beginPath();
        ctx.ellipse(Math.cos(a) * d, r * 0.32 + Math.sin(a) * d * 0.65, 2.0, 1.2, a, 0, Math.PI * 2);
        ctx.fill();
      }
      l4BroadleafTree(ctx, 0, -s * 0.04, r, "cherry", rng, true);
    },
  },
  {
    id: "nat_stepping_ford",
    name: "Stepping-Stone Ford",
    category: "nature",
    domain: "infrastructure",
    footprintM: [12, 5],
    draw: (ctx, s, rng) => {
      const w = s * 0.9;
      const h = s * 0.36;
      // Shallow sparkling ford riffle strip
      const wg = ctx.createLinearGradient(-w * 0.5, 0, w * 0.5, 0);
      wg.addColorStop(0, "rgba(56, 134, 154, 0.16)");
      wg.addColorStop(0.5, "rgba(104, 188, 204, 0.52)");
      wg.addColorStop(1, "rgba(56, 134, 154, 0.16)");
      ctx.fillStyle = wg;
      ctx.beginPath();
      ctx.ellipse(0, 0, w * 0.5, h * 0.56, 0, 0, Math.PI * 2);
      ctx.fill();
      // 5 flat-topped 3/4 river stepping stones with foam wakes
      for (let i = 0; i < 5; i++) {
        const sx = -w * 0.36 + i * (w * 0.18);
        const sy = ((i % 2) * 2 - 1) * h * 0.14 + (rng() - 0.5) * 2;
        const sr = s * (0.072 + (i % 2) * 0.014);
        // Foam wake ring
        ctx.strokeStyle = "rgba(232, 250, 254, 0.65)";
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.ellipse(sx, sy + sr * 0.35, sr * 1.24, sr * 0.66, 0, 0, Math.PI * 2);
        ctx.stroke();
        // Submerged shaded stone flank + sunlit flat top
        ctx.fillStyle = AP.c1795;
        ctx.strokeStyle = AP.c1796;
        ctx.lineWidth = 1.0;
        ctx.beginPath();
        ctx.ellipse(sx, sy + sr * 0.24, sr, sr * 0.64, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = AP.c1797;
        ctx.beginPath();
        ctx.ellipse(sx, sy, sr * 0.94, sr * 0.56, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
    },
  },
  {
    id: "nat_hot_spring",
    name: "Steaming Hot Spring",
    category: "nature",
    domain: "terrain",
    footprintM: [10, 9],
    draw: (ctx, s, rng) => {
      const rx = s * 0.42;
      const ry = s * 0.32;
      l4ContactShadow(ctx, 2, ry * 0.24, rx * 1.08, ry * 1.05, 0.36);
      // Luminous turquoise-jade thermal pool
      const wg = ctx.createRadialGradient(-rx * 0.12, -ry * 0.1, 2, 0, 0, rx);
      wg.addColorStop(0, AP.c1798);
      wg.addColorStop(0.5, AP.c1799);
      wg.addColorStop(1, AP.c1800);
      ctx.fillStyle = wg;
      ctx.strokeStyle = AP.c1801;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.ellipse(0, 0, rx, ry, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
      // Natural mossy boulders ringing the spring
      l4RockCluster(ctx, -rx * 0.72, -ry * 0.42, s * 0.17, [AP.c1802, AP.c1803, AP.c1804], rng, true);
      l4RockCluster(ctx, rx * 0.7, -ry * 0.38, s * 0.16, [AP.c1802, AP.c1803, AP.c1804], rng, true);
      l4RockCluster(ctx, rx * 0.58, ry * 0.56, s * 0.15, [AP.c1805, AP.c1806, AP.c1807], rng, true);
      l4RockCluster(ctx, -rx * 0.58, ry * 0.58, s * 0.14, [AP.c1805, AP.c1806, AP.c1807], rng, true);
      // Warm geothermal glow & translucent steam curls
      l4GlowBloom(ctx, 0, -ry * 0.08, rx * 0.95, "rgba(210, 255, 250, 0.56)", "rgba(86, 218, 212, 0.22)");
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = `rgba(244, 252, 255, ${0.4 - i * 0.07})`;
        ctx.beginPath();
        ctx.ellipse((i - 1.5) * rx * 0.24, -ry * (0.18 + i * 0.16), rx * 0.24, ry * 0.16, -0.15, 0, Math.PI * 2);
        ctx.fill();
      }
    },
  },
  {
    id: "nat_hollow_oak",
    name: "Ancient Hollow Oak",
    category: "nature",
    domain: "vegetation",
    footprintM: [11, 11],
    draw: (ctx, s, rng) => {
      const r = s * 0.43;
      l4ContactShadow(ctx, r * 0.24, r * 0.56, r * 1.06, r * 0.68, 0.42);
      // Massive buttressed gnarled trunk with warm-lit hollow archway
      const tg = ctx.createLinearGradient(-r * 0.32, 0, r * 0.32, 0);
      tg.addColorStop(0, AP.c1763);
      tg.addColorStop(0.55, AP.c1764);
      tg.addColorStop(1, AP.c1808);
      ctx.fillStyle = tg;
      ctx.strokeStyle = AP.c878;
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(-r * 0.4, r * 0.78);
      ctx.quadraticCurveTo(-r * 0.24, r * 0.42, -r * 0.22, r * 0.1);
      ctx.lineTo(r * 0.22, r * 0.1);
      ctx.quadraticCurveTo(r * 0.24, r * 0.42, r * 0.4, r * 0.78);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      // Arched dark hollow entrance + warm lantern glow within
      ctx.fillStyle = AP.c016;
      ctx.beginPath();
      ctx.moveTo(-r * 0.13, r * 0.74);
      ctx.lineTo(-r * 0.13, r * 0.44);
      ctx.arc(0, r * 0.44, r * 0.13, Math.PI, 0);
      ctx.lineTo(r * 0.13, r * 0.74);
      ctx.closePath();
      ctx.fill();
      l4GlowBloom(ctx, 0, r * 0.52, r * 0.42, "rgba(255, 220, 128, 0.78)", "rgba(255, 138, 42, 0.32)");
      // Grand overarching oak canopy
      l4BroadleafTree(ctx, 0, -r * 0.16, r * 0.96, "oak", rng, false);
    },
  },
];

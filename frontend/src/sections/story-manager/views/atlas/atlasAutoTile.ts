import { AP } from "../../../../tokens/palettes/atlasPixelColors";
/* ============================================================================
   HearthWrite Atlas — RimWorld-Style 4-Neighbor Bitmask Auto-Tiling Engine
   Renders seamless connected 3/4 walls, mountain cliffs, doors, fences, and
   sandbags on a uniform tile grid with exposed-edge ink strokes and wall-base AO.
============================================================================ */

export type AutoTileCell =
  | 0 // empty / walkable
  | 1 // natural granite / mountain rock cliff
  | 2 // cut-stone masonry wall
  | 3 // doorway
  | 4 // burlap sandbag barricade
  | 5 // split-rail timber fence
  | 6; // armored sci-fi bulkhead wall

export type AutoTileGrid = {
  cols: number;
  rows: number;
  tileSize: number;
  cells: Uint8Array;
};

function hash2(ix: number, iy: number, seed = 1401): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(seed, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

export function createAutoTileGrid(cols: number, rows: number, tileSize: number): AutoTileGrid {
  return { cols, rows, tileSize, cells: new Uint8Array(cols * rows) };
}

export function getAutoTile(g: AutoTileGrid, c: number, r: number): AutoTileCell {
  if (c < 0 || c >= g.cols || r < 0 || r >= g.rows) return 0;
  return g.cells[r * g.cols + c] as AutoTileCell;
}

export function setAutoTile(g: AutoTileGrid, c: number, r: number, v: AutoTileCell): void {
  if (c < 0 || c >= g.cols || r < 0 || r >= g.rows) return;
  g.cells[r * g.cols + c] = v;
}

/**
 * Renders all auto-tiled walls, cliffs, doors, fences, and sandbags in `grid`
 * onto `ctx` with RimWorld-style 3/4 south elevations, exposed-edge ink outlines,
 * and automatic wall-base Ambient Occlusion.
 */
export function renderAutoTileGrid(
  ctx: CanvasRenderingContext2D,
  grid: AutoTileGrid,
  originX = 0,
  originY = 0,
  seed = 1401,
): void {
  const { cols, rows, tileSize: T } = grid;
  const elevH = Math.round(T * 0.44);

  const isStructural = (c: number, r: number): boolean => {
    const v = getAutoTile(grid, c, r);
    return v === 1 || v === 2 || v === 3 || v === 6;
  };

  ctx.save();

  // Pass 1: Wall-Base Ambient Occlusion along exposed southern edges
  for (let r = 0; r < rows; r++) {
    for (let c = 0; c < cols; c++) {
      const v = getAutoTile(grid, c, r);
      if (v !== 1 && v !== 2 && v !== 6) continue;
      if (!isStructural(c, r + 1)) {
        const x = originX + c * T;
        const y = originY + (r + 1) * T;
        const ao = ctx.createLinearGradient(0, y, 0, y + T * 0.52);
        ao.addColorStop(0, "rgba(10, 7, 5, 0.52)");
        ao.addColorStop(1, "rgba(10, 7, 5, 0)");
        ctx.fillStyle = ao;
        ctx.fillRect(x, y, T, T * 0.52);
      }
    }
  }

  // Pass 2: Auto-Tiled Cells
  for (let r = 0; r < rows; r++) {
    for (let c = 0; c < cols; c++) {
      const v = getAutoTile(grid, c, r);
      if (v === 0) continue;
      const x = originX + c * T;
      const y = originY + r * T;

      if (v === 1) {
        // Natural Granite Mountain Cliff
        const sOpen = getAutoTile(grid, c, r + 1) !== 1;
        const nOpen = getAutoTile(grid, c, r - 1) !== 1;
        const wOpen = getAutoTile(grid, c - 1, r) !== 1;
        const eOpen = getAutoTile(grid, c + 1, r) !== 1;
        const capH = sOpen ? T - elevH : T;

        if (sOpen) {
          const fg = ctx.createLinearGradient(0, y + capH, 0, y + T);
          fg.addColorStop(0, AP.c001);
          fg.addColorStop(1, AP.c002);
          ctx.fillStyle = fg;
          ctx.fillRect(x, y + capH, T, elevH);
          ctx.strokeStyle = "rgba(20, 16, 14, 0.48)";
          ctx.lineWidth = 1;
          ctx.beginPath();
          ctx.moveTo(x, y + capH + elevH * 0.5);
          ctx.lineTo(x + T, y + capH + elevH * 0.5);
          ctx.stroke();
        }
        const tone = 82 + (hash2(c, r, seed) - 0.5) * 20;
        ctx.fillStyle = `rgb(${tone}, ${tone - 5}, ${tone - 10})`;
        ctx.fillRect(x, y, T, capH);

        // Occasional copper/iron mineral vein flecks
        if (hash2(c, r, seed + 77) > 0.94) {
          ctx.fillStyle = AP.c003;
          ctx.fillRect(x + T * 0.22, y + T * 0.18, T * 0.25, T * 0.14);
        }

        ctx.strokeStyle = AP.c004;
        ctx.lineWidth = 1.8;
        ctx.beginPath();
        if (nOpen) { ctx.moveTo(x, y); ctx.lineTo(x + T, y); }
        if (sOpen) { ctx.moveTo(x, y + T); ctx.lineTo(x + T, y + T); ctx.moveTo(x, y + capH); ctx.lineTo(x + T, y + capH); }
        if (wOpen) { ctx.moveTo(x, y); ctx.lineTo(x, y + T); }
        if (eOpen) { ctx.moveTo(x + T, y); ctx.lineTo(x + T, y + T); }
        ctx.stroke();
      } else if (v === 2 || v === 6) {
        // Cut-Stone Masonry Wall (2) or Sci-Fi Armored Bulkhead (6)
        const sOpen = !isStructural(c, r + 1);
        const nOpen = !isStructural(c, r - 1);
        const wOpen = !isStructural(c - 1, r);
        const eOpen = !isStructural(c + 1, r);
        const capH = sOpen ? T - elevH : T;
        const isSciFi = v === 6;

        if (sOpen) {
          const wg = ctx.createLinearGradient(0, y + capH, 0, y + T);
          wg.addColorStop(0, isSciFi ? AP.c005 : AP.c006);
          wg.addColorStop(1, isSciFi ? AP.c007 : AP.c008);
          ctx.fillStyle = wg;
          ctx.fillRect(x, y + capH, T, elevH);
          if (isSciFi) {
            ctx.fillStyle = "rgba(78, 232, 255, 0.72)";
            ctx.fillRect(x + 2, y + T - 3, T - 4, 1.8);
          } else {
            ctx.strokeStyle = "rgba(24, 18, 14, 0.45)";
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(x, y + capH + elevH * 0.5);
            ctx.lineTo(x + T, y + capH + elevH * 0.5);
            ctx.moveTo(x + T * 0.5, y + capH);
            ctx.lineTo(x + T * 0.5, y + capH + elevH * 0.5);
            ctx.stroke();
          }
        }

        ctx.fillStyle = isSciFi ? AP.c009 : AP.c010;
        ctx.fillRect(x, y, T, capH);
        ctx.fillStyle = isSciFi ? AP.c011 : AP.c012;
        ctx.fillRect(x + 2, y + 2, T - 4, Math.max(2, capH - 4));

        ctx.strokeStyle = isSciFi ? AP.c013 : AP.c014;
        ctx.lineWidth = 1.6;
        ctx.beginPath();
        if (nOpen) { ctx.moveTo(x, y + 0.5); ctx.lineTo(x + T, y + 0.5); }
        if (sOpen) { ctx.moveTo(x, y + T - 0.5); ctx.lineTo(x + T, y + T - 0.5); ctx.moveTo(x, y + capH); ctx.lineTo(x + T, y + capH); }
        if (wOpen) { ctx.moveTo(x + 0.5, y); ctx.lineTo(x + 0.5, y + T); }
        if (eOpen) { ctx.moveTo(x + T - 0.5, y); ctx.lineTo(x + T - 0.5, y + T); }
        ctx.stroke();
      } else if (v === 3) {
        // Heavy Timber & Iron Doorway
        const horiz = isStructural(c - 1, r) || isStructural(c + 1, r);
        ctx.fillStyle = AP.c015;
        ctx.strokeStyle = AP.c016;
        ctx.lineWidth = 1.5;
        if (horiz) {
          ctx.fillRect(x, y + T * 0.28, T, T * 0.38);
          ctx.strokeRect(x, y + T * 0.28, T, T * 0.38);
          ctx.fillStyle = AP.c017;
          ctx.fillRect(x + 4, y + T * 0.44, T - 8, 2.8);
        } else {
          ctx.fillRect(x + T * 0.31, y, T * 0.38, T);
          ctx.strokeRect(x + T * 0.31, y, T * 0.38, T);
          ctx.fillStyle = AP.c017;
          ctx.fillRect(x + T * 0.46, y + 4, 2.8, T - 8);
        }
      } else if (v === 4) {
        // Burlap Sandbag Barricade
        ctx.fillStyle = "rgba(10, 7, 5, 0.42)";
        ctx.fillRect(x + 3, y + 7, T - 4, T - 8);
        const bg = ctx.createLinearGradient(x, y, x, y + T);
        bg.addColorStop(0, AP.c018);
        bg.addColorStop(1, AP.c019);
        ctx.fillStyle = bg;
        ctx.strokeStyle = AP.c020;
        ctx.lineWidth = 1.4;
        ctx.beginPath();
        ctx.roundRect(x + 2, y + 4, T - 4, T - 9, 7);
        ctx.fill();
        ctx.stroke();
      } else if (v === 5) {
        // Split-Rail Wooden Fence
        ctx.fillStyle = AP.c021;
        ctx.strokeStyle = AP.c022;
        ctx.lineWidth = 1.1;
        if (getAutoTile(grid, c + 1, r) === 5) {
          ctx.fillRect(x + T * 0.5, y + T * 0.44, T, 4.5);
          ctx.strokeRect(x + T * 0.5, y + T * 0.44, T, 4.5);
        }
        if (getAutoTile(grid, c, r + 1) === 5) {
          ctx.fillRect(x + T * 0.44, y + T * 0.5, 4.5, T);
          ctx.strokeRect(x + T * 0.44, y + T * 0.5, 4.5, T);
        }
        ctx.fillStyle = AP.c023;
        ctx.fillRect(x + T * 0.5 - 3.5, y + T * 0.5 - 4.5, 7, 9);
        ctx.strokeRect(x + T * 0.5 - 3.5, y + T * 0.5 - 4.5, 7, 9);
      }
    }
  }

  ctx.restore();
}

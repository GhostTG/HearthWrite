/** Squarified treemap: tile area is proportional to `value`. Output is in percent of the box. */
export type TreemapRect<T> = { item: T; x: number; y: number; w: number; h: number };

type Box = { x: number; y: number; w: number; h: number };

function worst(row: number[], side: number): number {
  const sum = row.reduce((a, b) => a + b, 0);
  const max = Math.max(...row);
  const min = Math.min(...row);
  const s2 = side * side;
  const sum2 = sum * sum;
  return Math.max((s2 * max) / sum2, sum2 / (s2 * min));
}

/**
 * @param items  already filtered to value > 0
 * @param aspect box width / height, so tiles come out near-square on screen
 */
export function squarify<T>(items: T[], value: (item: T) => number, aspect = 1.6): TreemapRect<T>[] {
  const sorted = [...items].sort((a, b) => value(b) - value(a));
  const total = sorted.reduce((sum, item) => sum + value(item), 0);
  if (!sorted.length || total <= 0) return [];

  // Work in a W x H box with W/H = aspect, then convert to percent.
  const W = aspect * 100;
  const H = 100;
  const scale = (W * H) / total;
  const areas = sorted.map((item) => value(item) * scale);
  const out: TreemapRect<T>[] = [];
  let box: Box = { x: 0, y: 0, w: W, h: H };
  let row: number[] = [];
  let start = 0;

  const layoutRow = (rowAreas: number[], from: number) => {
    const sum = rowAreas.reduce((a, b) => a + b, 0);
    if (box.w >= box.h) {
      const colW = sum / box.h;
      let y = box.y;
      rowAreas.forEach((area, i) => {
        const h = area / colW;
        out.push({ item: sorted[from + i] as T, x: box.x, y, w: colW, h });
        y += h;
      });
      box = { x: box.x + colW, y: box.y, w: box.w - colW, h: box.h };
    } else {
      const rowH = sum / box.w;
      let x = box.x;
      rowAreas.forEach((area, i) => {
        const w = area / rowH;
        out.push({ item: sorted[from + i] as T, x, y: box.y, w, h: rowH });
        x += w;
      });
      box = { x: box.x, y: box.y + rowH, w: box.w, h: box.h - rowH };
    }
  };

  for (let i = 0; i < areas.length; i += 1) {
    const area = areas[i] as number;
    const side = Math.min(box.w, box.h);
    if (!row.length || worst([...row, area], side) <= worst(row, side)) {
      row.push(area);
    } else {
      layoutRow(row, start);
      start = i;
      row = [area];
    }
  }
  if (row.length) layoutRow(row, start);

  return out.map((r) => ({ item: r.item, x: (r.x / W) * 100, y: (r.y / H) * 100, w: (r.w / W) * 100, h: (r.h / H) * 100 }));
}

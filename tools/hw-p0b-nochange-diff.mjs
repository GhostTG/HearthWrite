/**
 * Pixel diff develop vs p0b under C:\Users\Tre\hw-p0b\nochange
 */
import fs from "node:fs";
import path from "node:path";
import { PNG } from "pngjs";

const ROOT = "C:/Users/Tre/hw-p0b/nochange";
const DEV = path.join(ROOT, "develop");
const P0B = path.join(ROOT, "p0b");

function diff(aPath, bPath) {
  const a = PNG.sync.read(fs.readFileSync(aPath));
  const b = PNG.sync.read(fs.readFileSync(bPath));
  const w = Math.min(a.width, b.width);
  const h = Math.min(a.height, b.height);
  let diffPx = 0;
  for (let y = 0; y < h; y++) {
    for (let x = 0; x < w; x++) {
      const i1 = (a.width * y + x) * 4;
      const i2 = (b.width * y + x) * 4;
      if (a.data[i1] !== b.data[i2] || a.data[i1 + 1] !== b.data[i2 + 1] || a.data[i1 + 2] !== b.data[i2 + 2]) {
        diffPx++;
      }
    }
  }
  const total = w * h;
  return { file: path.basename(aPath), width: w, height: h, pixels_different: diffPx, pixels_total: total, pct_different: +(100 * diffPx / total).toFixed(4) };
}

const rows = [];
for (const file of fs.readdirSync(DEV).filter((f) => f.endsWith(".png")).sort()) {
  rows.push(diff(path.join(DEV, file), path.join(P0B, file)));
}
const summary = { pairs: rows.length, max_pct_different: Math.max(...rows.map((r) => r.pct_different)), results: rows };
fs.writeFileSync(path.join(ROOT, "pixeldiff.json"), JSON.stringify(summary, null, 2));
console.log(JSON.stringify(summary, null, 2));
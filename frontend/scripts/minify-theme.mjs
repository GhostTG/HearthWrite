/**
 * Minify the child theme's standalone CSS/JS assets in place.
 *
 * Writes `Foo.css` -> `Foo.min.css` and `Foo.js` -> `Foo.min.js` in the same
 * directory (so relative `url(../...)` references keep resolving). At runtime
 * the child theme's `style_loader_src` / `script_loader_src` filter serves the
 * `.min` variant when it exists and `SCRIPT_DEBUG` is not enabled.
 *
 * Usage (from the repo root):
 *   node frontend/scripts/minify-theme.mjs
 *
 * Re-run after editing any file under wp-content/themes/kadence-child/CSS/ or
 * JS/. The `.min.*` files are generated artifacts; do not hand-edit them.
 */
import { readdirSync, readFileSync, writeFileSync } from "node:fs";
import { dirname, join, extname } from "node:path";
import { fileURLToPath } from "node:url";
import { transform } from "esbuild";

const __dirname = dirname(fileURLToPath(import.meta.url));
const themeRoot = join(__dirname, "..", "..", "wp-content", "themes", "kadence-child");

const jobs = [
  { dir: join(themeRoot, "CSS"), loader: "css" },
  { dir: join(themeRoot, "JS"), loader: "js" },
];

let written = 0;

for (const { dir, loader } of jobs) {
  for (const name of readdirSync(dir).sort()) {
    const ext = extname(name).toLowerCase();
    if ((loader === "css" && ext !== ".css") || (loader === "js" && ext !== ".js")) continue;
    if (name.endsWith(".min.css") || name.endsWith(".min.js")) continue;

    const srcPath = join(dir, name);
    const outName = name.slice(0, -ext.length) + ".min" + ext;
    const outPath = join(dir, outName);
    const code = readFileSync(srcPath, "utf8");

    const result = await transform(code, {
      loader,
      minify: true,
      legalComments: "none",
      charset: "utf8",
      logLevel: "silent",
    });

    writeFileSync(outPath, result.code, "utf8");
    written += 1;
    console.log(`${name} -> ${outName} (${(code.length / 1024).toFixed(1)}KB -> ${(result.code.length / 1024).toFixed(1)}KB)`);
  }
}

console.log(`\nMinified ${written} asset${written === 1 ? "" : "s"} under wp-content/themes/kadence-child/.`);

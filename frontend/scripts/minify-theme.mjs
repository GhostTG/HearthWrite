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
import { readdirSync, readFileSync, realpathSync, writeFileSync } from "node:fs";
import { dirname, join, extname } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import { transform } from "esbuild";

const __dirname = dirname(fileURLToPath(import.meta.url));
const themeRoot = join(__dirname, "..", "..", "wp-content", "themes", "kadence-child");

const jobs = [
  { dir: join(themeRoot, "CSS"), loader: "css" },
  { dir: join(themeRoot, "JS"), loader: "js" },
];

/** Shared with check-room-guards.mjs. Keep in sync with the CLI loop below. */
export const themeMinifyOptions = {
  minify: true,
  legalComments: "none",
  charset: "utf8",
  logLevel: "silent",
};

export async function minifyThemeSource(code, loader) {
  const result = await transform(code, { ...themeMinifyOptions, loader });
  return result.code;
}

async function runCli() {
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
      const minified = await minifyThemeSource(code, loader);

      writeFileSync(outPath, minified, "utf8");
      written += 1;
      console.log(`${name} -> ${outName} (${(code.length / 1024).toFixed(1)}KB -> ${(minified.length / 1024).toFixed(1)}KB)`);
    }
  }

  console.log(`\nMinified ${written} asset${written === 1 ? "" : "s"} under wp-content/themes/kadence-child/.`);
}

function isDirectRun() {
  const entry = process.argv[1];
  if (!entry) return false;
  try {
    return import.meta.url === pathToFileURL(realpathSync(entry)).href;
  } catch {
    return false;
  }
}

if (isDirectRun()) {
  await runCli();
}

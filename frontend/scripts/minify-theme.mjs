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
import { readdirSync, readFileSync, realpathSync, statSync, writeFileSync } from "node:fs";
import { dirname, join, extname, resolve } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import { transform } from "esbuild";

const __dirname = dirname(fileURLToPath(import.meta.url));
const themeRoot = join(__dirname, "..", "..", "wp-content", "themes", "kadence-child");

const jobs = [
  { dir: join(themeRoot, "CSS"), loader: "css" },
  { dir: join(themeRoot, "JS"), loader: "js" },
];

/** Keep in sync with the CLI loop below. */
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

/**
 * Rewrite local CSS @import URLs to carry `?v=<mtime>` of the imported file.
 * Hand-typed `?v=41` versions never change, so browsers kept serving stale
 * token files (hw-clay.css, hw-clay-components.css, …) after every edit.
 */
export function bustCssImports(code, cssDir) {
  return code.replace(
    /@import\s+(?:url\(\s*)?(["'])([^"'?)]+\.css)(?:\?[^"')]*)?\1\s*\)?/g,
    (match, quote, rel) => {
      if (/^(?:https?:)?\/\//.test(rel) || rel.startsWith("data:")) return match;
      try {
        const mtime = Math.floor(statSync(resolve(cssDir, rel)).mtimeMs);
        return `@import url(${quote}${rel}?v=${mtime}${quote})`;
      } catch {
        return match;
      }
    },
  );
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
      const raw = readFileSync(srcPath, "utf8");
      const code = loader === "css" ? bustCssImports(raw, dir) : raw;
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

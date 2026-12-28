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
import { existsSync, readdirSync, readFileSync, realpathSync, statSync, writeFileSync } from "node:fs";
import { dirname, join, extname, relative, resolve } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import { build, transform } from "esbuild";

const __dirname = dirname(fileURLToPath(import.meta.url));
const themeRoot = join(__dirname, "..", "..", "wp-content", "themes", "kadence-child");

const jobs = [
  { dir: join(themeRoot, "CSS"), loader: "css" },
  { dir: join(themeRoot, "JS"), loader: "js" },
];

/** Directly-enqueued subdirectory assets that need sibling `.min` builds. */
const extraEntries = [
  { path: join(themeRoot, "CSS", "tokens", "hw-laptop.css"), loader: "css" },
];

/** Keep in sync with the CLI loop below. */
export const themeMinifyOptions = {
  minify: true,
  legalComments: "none",
  charset: "utf8",
  logLevel: "silent",
};

/**
 * Resolve local CSS @imports (stripping cache-busting `?v=...` query strings)
 * so esbuild bundles and minifies imported `CSS/tokens/*` and split sheets
 * directly into each top-level `.min.css`, while leaving fonts/images/external
 * URLs intact with paths rewritten relative to the output `CSS/` directory.
 */
function createThemeCssBundlePlugin(entryDir) {
  return {
    name: "hw-theme-css-bundle",
    setup(buildApi) {
      buildApi.onResolve({ filter: /.*/ }, (args) => {
        if (!args.path || args.path.startsWith("data:")) return null;

        if (args.kind === "import-rule") {
          if (/^(?:https?:)?\/\//.test(args.path)) {
            return { path: args.path, external: true };
          }
          const clean = args.path.split(/[?#]/)[0];
          if (clean.toLowerCase().endsWith(".css")) {
            return { path: resolve(args.resolveDir, clean) };
          }
          return { path: args.path, external: true };
        }

        if (args.kind === "url-token") {
          if (
            /^(?:https?:)?\/\//.test(args.path) ||
            args.path.startsWith("/") ||
            args.path.startsWith("#")
          ) {
            return { path: args.path, external: true };
          }
          const match = args.path.match(/^([^?#]+)(.*)$/);
          if (!match) return { path: args.path, external: true };
          const abs = resolve(args.resolveDir, match[1]);
          let rel = relative(entryDir, abs).replaceAll("\\", "/");
          if (!rel.startsWith(".")) rel = `./${rel}`;
          return { path: `${rel}${match[2]}`, external: true };
        }

        return null;
      });
    },
  };
}

export async function bundleAndMinifyCssFile(entryPath) {
  const entryDir = dirname(resolve(entryPath));
  const result = await build({
    entryPoints: [entryPath],
    bundle: true,
    write: false,
    ...themeMinifyOptions,
    plugins: [createThemeCssBundlePlugin(entryDir)],
  });
  return result.outputFiles[0].text;
}

export async function minifyThemeSource(code, loader) {
  const result = await transform(code, { ...themeMinifyOptions, loader });
  return result.code;
}

/**
 * Rewrite local CSS @import URLs to carry `?v=<mtime>` of the imported file.
 * Kept exported for callers/tests; CLI CSS minification now bundles local
 * `@import`s directly into `.min.css` via `bundleAndMinifyCssFile`.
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

  const minifyOne = async (srcPath, loader, label) => {
    const ext = extname(srcPath).toLowerCase();
    const outPath = srcPath.slice(0, -ext.length) + ".min" + ext;
    const outLabel = label.slice(0, -ext.length) + ".min" + ext;
    const raw = readFileSync(srcPath, "utf8");
    const minified =
      loader === "css"
        ? await bundleAndMinifyCssFile(srcPath)
        : await minifyThemeSource(raw, loader);

    writeFileSync(outPath, minified, "utf8");
    written += 1;
    console.log(`${label} -> ${outLabel} (${(raw.length / 1024).toFixed(1)}KB -> ${(minified.length / 1024).toFixed(1)}KB)`);
  };

  for (const { dir, loader } of jobs) {
    for (const name of readdirSync(dir).sort()) {
      const ext = extname(name).toLowerCase();
      if ((loader === "css" && ext !== ".css") || (loader === "js" && ext !== ".js")) continue;
      if (name.endsWith(".min.css") || name.endsWith(".min.js")) continue;

      await minifyOne(join(dir, name), loader, name);
    }
  }

  for (const { path: srcPath, loader } of extraEntries) {
    if (!existsSync(srcPath)) continue;
    await minifyOne(srcPath, loader, relative(themeRoot, srcPath).replaceAll("\\", "/"));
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

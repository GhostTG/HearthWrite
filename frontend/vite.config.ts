/// <reference types="vitest/config" />
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";
import fs from "node:fs";
import path from "node:path";
import { transform as esbuildTransform } from "esbuild";
import { storybookTest } from "@storybook/addon-vitest/vitest-plugin";
import { playwright } from "@vitest/browser-playwright";

const dirname = import.meta.dirname;
const themeAppDir = path.resolve(dirname, "../wp-content/themes/kadence-child/app");

function minifyPackSvg(svg: string): string {
  let out = svg.replace(/\r?\n\s*/g, "").replace(/>\s+</g, "><").trim();
  const bySignature = new Map<string, string>();
  const re = /<radialGradient\s+id="([^"]+)"([^>]*)>([\s\S]*?)<\/radialGradient>/g;
  const dupes: Array<[string, string, string]> = [];
  for (const match of out.matchAll(re)) {
    const [full, id, attrs, body] = match;
    const sig = `${attrs}|${body}`;
    const canon = bySignature.get(sig);
    if (!canon) {
      bySignature.set(sig, id);
    } else {
      dupes.push([full, id, canon]);
    }
  }
  for (const [full, id, canon] of dupes) {
    out = out.replace(full, "").replaceAll(`url(#${id})`, `url(#${canon})`);
  }
  return out;
}

export default defineConfig({
  plugins: [
    {
      // studio-shelf imports the shared kit (shelf.tsx → story-modal → HwPackIcon,
      // plus HwPackIcon and icons directly). Those icon modules are in the same
      // Rollup chunk as registryAjax on every other island, because those
      // islands import both. This entry imports the icons and not registryAjax,
      // so Rollup splits registryAjax into its own chunk and each of those
      // islands pays an extra import (~76 gzip bytes: collections, explore,
      // feed, home, library). Sharing the kit outright also pulls extra shelf
      // CSS into studio-shelf and puts that island over its own cap.
      // A narrower import does not avoid it: Book/CoverFace live in shelf.tsx
      // with the modal, and any share of HwPackIcon is enough to split the chunk.
      // Query-tagging this island's relative imports (`studio-copy`) gives them
      // private module ids so they stay out of that shared graph.
      name: "hw-studio-shelf-isolate",
      apply: "build",
      enforce: "pre",
      async resolveId(source, importer, options) {
        if (!importer || !source.startsWith(".")) return null;
        const mark = "studio-copy";
        if (!importer.includes("/islands/studio-shelf/") && !importer.includes(mark)) return null;
        if (source.includes("story-modal")) {
          const stub = path.resolve(dirname, "src/islands/studio-shelf/storyModalStub.ts");
          return `${stub}?${mark}`;
        }
        if (source.endsWith("/packNames") || source === "./packNames") {
          const stub = path.resolve(dirname, "src/islands/studio-shelf/packNamesStub.ts");
          return `${stub}?${mark}`;
        }
        if (source.includes("wantToReadKit")) {
          const stub = path.resolve(dirname, "src/islands/studio-shelf/wantToReadStub.ts");
          return `${stub}?${mark}`;
        }
        if (source === "./packAssets" || source.endsWith("/hw-icons/packAssets")) {
          const studioPack = path.resolve(dirname, "src/shared/hw-icons/packAssetsStudio.ts");
          return `${studioPack}?${mark}`;
        }
        const resolved = await this.resolve(source, importer.split("?")[0], { ...options, skipSelf: true });
        if (!resolved || resolved.external) return null;
        const id = resolved.id;
        if (id.includes("node_modules") || id.includes("/islands/studio-shelf/") || id.includes(mark)) return null;
        return id.includes("?") ? `${id}&${mark}` : `${id}?${mark}`;
      },
    },
    {
      // Minify inlined hw-icons SVGs at build time (collapse inter-tag whitespace and
      // deduplicate identical radialGradient defs) without mutating source art files.
      name: "hw-minify-raw-svg",
      apply: "build",
      enforce: "pre",
      load(id) {
        if (!/\/shared\/hw-icons\/svg\/[^/]+\.svg\?(?:.*&)?raw(?:&|$)/.test(id)) return null;
        const filePath = id.split("?")[0];
        const raw = fs.readFileSync(filePath, "utf8");
        return `export default ${JSON.stringify(minifyPackSvg(raw))};`;
      },
    },
    {
      name: "hw-copy-three-vendor",
      apply: "build",
      async writeBundle() {
        const threeBuildDir = path.resolve(dirname, "node_modules/three/build");
        const destDir = path.join(themeAppDir, "assets/vendor");
        fs.mkdirSync(destDir, { recursive: true });
        for (const file of ["three.module.js", "three.core.js"]) {
          const minFile = file.replace(/\.js$/, ".min.js");
          const minPath = path.join(threeBuildDir, minFile);
          const destPath = path.join(destDir, file);
          if (fs.existsSync(minPath)) {
            fs.copyFileSync(minPath, destPath);
          } else {
            const raw = fs.readFileSync(path.join(threeBuildDir, file), "utf8");
            const { code } = await esbuildTransform(raw, {
              loader: "js",
              format: "esm",
              minify: true,
              target: "es2020",
              legalComments: "none",
            });
            fs.writeFileSync(destPath, code, "utf8");
          }
        }
      },
    },
    react(),
    {
      // Vite leaves a padded "/* empty css */" where an island imported a CSS-only
      // chunk. No source maps ship, so the padding is dead bytes on every island.
      name: "hw-drop-empty-css-markers",
      apply: "build",
      enforce: "post",
      generateBundle(_options, bundle) {
        for (const file of Object.values(bundle)) {
          if (file.type === "chunk") file.code = file.code.replace(/\/\* empty css\s*\*\//g, "");
        }
      },
    },
  ],
  resolve: {
    alias: {
      "@": path.resolve(dirname, "src"),
    },
  },
  base: "./",
  server: {
    // Theme CSS/assets are imported from outside this Vite root.
    fs: {
      allow: [dirname, path.resolve(dirname, "..")],
    },
    proxy: {
      "/wp-json": {
        target: "http://localhost/WordPressWebsite",
        changeOrigin: true,
      },
      "/wp-admin/admin-ajax.php": {
        target: "http://localhost/WordPressWebsite",
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: themeAppDir,
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      external: ["three"],
      input: {
        home: path.resolve(dirname, "src/islands/home/main.tsx"),
        collections: path.resolve(dirname, "src/islands/collections/main.tsx"),
        explore: path.resolve(dirname, "src/islands/explore/main.tsx"),
        communities: path.resolve(dirname, "src/islands/communities/main.tsx"),
        feed: path.resolve(dirname, "src/islands/feed/main.tsx"),
        messages: path.resolve(dirname, "src/islands/messages/main.tsx"),
        notifications: path.resolve(dirname, "src/islands/notifications/main.tsx"),
        library: path.resolve(dirname, "src/islands/library/main.tsx"),
        "story-manager": path.resolve(dirname, "src/islands/story-manager/main.tsx"),
        "studio-shelf": path.resolve(dirname, "src/islands/studio-shelf/main.tsx"),
        "craft-studies": path.resolve(dirname, "src/islands/craft-studies/main.tsx"),
        "solo-studio": path.resolve(dirname, "src/islands/solo-studio/main.tsx"),
        "reader-atlas": path.resolve(dirname, "src/islands/reader-atlas/main.tsx"),
        "weekly-prompt": path.resolve(dirname, "src/islands/weekly-prompt/main.ts"),
      },
      output: {
        paths: { three: "./vendor/three.module.js" },
        // Rolldown's helper chunk; a short name keeps every island's import line small.
        chunkFileNames: (chunk) => (chunk.name === "rolldown-runtime" ? "assets/rt-[hash].js" : "assets/[name]-[hash].js"),
        // Stable, cacheable vendor chunks. React/react-dom are shared across all
        // nine islands; tiptap (and its ProseMirror core) is heavy and only used
        // by story-manager, so isolating it keeps editor edits from re-downloading
        // the rest of the shared runtime.
        manualChunks(id) {
          // Vite's dynamic-import helper is only needed by islands that lazy-load;
          // left alone it lands in the shared react chunk and every island pays for it.
          if (id.includes("vite/preload-helper")) return "preload-helper";
          if (!id.includes("node_modules")) return undefined;
          if (id.includes("@tiptap") || id.includes("prosemirror")) return "tiptap";
          if (id.includes("node_modules/react") || id.includes("node_modules/scheduler")) {
            return "react";
          }
          return "vendor";
        },
      },
    },
  },
  test: {
    projects: [
      {
        extends: true,
        plugins: [
          storybookTest({
            configDir: path.join(dirname, ".storybook"),
          }),
        ],
        test: {
          name: "storybook",
          browser: {
            enabled: true,
            headless: true,
            provider: playwright({}),
            instances: [{ browser: "chromium" }],
          },
        },
      },
      {
        extends: true,
        test: {
          name: "unit",
          environment: "node",
          include: ["src/**/*.test.ts"],
        },
      },
    ],
  },
});

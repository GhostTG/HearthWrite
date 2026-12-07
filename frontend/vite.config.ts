/// <reference types="vitest/config" />
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";
import path from "node:path";
import { storybookTest } from "@storybook/addon-vitest/vitest-plugin";
import { playwright } from "@vitest/browser-playwright";

const dirname = import.meta.dirname;
const themeAppDir = path.resolve(dirname, "../wp-content/themes/kadence-child/app");

export default defineConfig({
  plugins: [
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
    // RoomDefs imports hw-defs.svg?raw from the theme dist, outside this Vite root (A-04).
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
        "weekly-prompt": path.resolve(dirname, "src/islands/weekly-prompt/main.ts"),
      },
      output: {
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

/// <reference types="vitest/config" />
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";
import path from "node:path";
import { storybookTest } from "@storybook/addon-vitest/vitest-plugin";
import { playwright } from "@vitest/browser-playwright";

const dirname = import.meta.dirname;
const themeAppDir = path.resolve(dirname, "../wp-content/themes/kadence-child/app");

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: {
      "@": path.resolve(dirname, "src"),
    },
  },
  base: "./",
  server: {
    // Theme CSS lives outside this Vite root.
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
        chunkFileNames(chunkInfo) {
          // Rolldown's helper chunk is named from the shared CSS module, so its
          // content hash changes when CSS changes even though the helper bytes
          // do not. Islands then inline that filename and pick up a few gzip
          // bytes. Keep the helper at a fixed name; page CSS stays hashed.
          if (chunkInfo.name === "src") return "assets/rt.js";
          return "assets/[name]-[hash].js";
        },
        // Stable, cacheable vendor chunks. React/react-dom are shared across all
        // nine islands; tiptap (and its ProseMirror core) is heavy and only used
        // by story-manager, so isolating it keeps editor edits from re-downloading
        // the rest of the shared runtime.
        manualChunks(id) {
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

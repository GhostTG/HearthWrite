import "../../tokens/radius.css";
import "./reader-atlas.css";
import type { ReaderAtlasBootstrap, ReaderAtlasOpenIntent } from "./readerAtlasTypes";

declare global {
  interface Window {
    __hwMountReaderAtlas?: () => void;
    __hwReaderAtlasIntent?: ReaderAtlasOpenIntent;
  }
}

function parseNonNegInt(raw: string | null | undefined): number {
  const n = Number.parseInt(raw || "0", 10);
  return Number.isFinite(n) && n > 0 ? n : 0;
}

function parseOptionalBool(raw: string | null | undefined): boolean | undefined {
  if (raw === "1" || raw === "true") return true;
  if (raw === "0" || raw === "false") return false;
  return undefined;
}

function readUrlIntent(): ReaderAtlasOpenIntent | undefined {
  try {
    const params = new URLSearchParams(window.location.search);
    const mapId = parseNonNegInt(params.get("hw_map_id"));
    const spoilerSafe = parseOptionalBool(params.get("hw_spoiler_safe"));
    const chapterOrder = parseNonNegInt(params.get("hw_spoiler_ch"));
    const pinSlug = (params.get("hw_pin") || "").trim().toLowerCase() || undefined;
    if (!mapId && spoilerSafe === undefined && !chapterOrder && !pinSlug) return undefined;
    return {
      ...(mapId ? { mapId } : {}),
      ...(spoilerSafe !== undefined ? { spoilerSafe } : {}),
      ...(chapterOrder ? { chapterOrder } : {}),
      ...(pinSlug ? { pinSlug } : {}),
    };
  } catch {
    return undefined;
  }
}

function readNodeIntent(node: HTMLElement): ReaderAtlasOpenIntent | undefined {
  const mapId = parseNonNegInt(node.dataset.mapId);
  const spoilerSafe = parseOptionalBool(node.dataset.spoilerSafe);
  const chapterOrder = parseNonNegInt(node.dataset.chapterOrder);
  if (!mapId && spoilerSafe === undefined && !chapterOrder) return undefined;
  return {
    ...(mapId ? { mapId } : {}),
    ...(spoilerSafe !== undefined ? { spoilerSafe } : {}),
    ...(chapterOrder ? { chapterOrder } : {}),
  };
}

function readTriggerIntent(el: Element): ReaderAtlasOpenIntent | undefined {
  const card = el.closest<HTMLElement>("[data-hw-chapter-atlas-card]");
  const btn = el.closest<HTMLElement>("[data-hw-chapter-atlas-open], [data-hw-rd-open='atlas']");
  const chSec = el.closest<HTMLElement>("[data-chapter-index]");
  const mapId = parseNonNegInt(
    btn?.getAttribute("data-map-id") || card?.getAttribute("data-map-id"),
  );
  const spoilerSafe = parseOptionalBool(
    btn?.getAttribute("data-spoiler-safe") ?? card?.getAttribute("data-spoiler-safe"),
  );
  const chapterOrder = parseNonNegInt(
    btn?.getAttribute("data-chapter-order") ||
      card?.getAttribute("data-chapter-order") ||
      chSec?.getAttribute("data-chapter-index"),
  );
  if (!mapId && spoilerSafe === undefined && !chapterOrder) return undefined;
  return {
    ...(mapId ? { mapId } : {}),
    ...(spoilerSafe !== undefined ? { spoilerSafe } : {}),
    ...(chapterOrder ? { chapterOrder } : {}),
  };
}

let pendingIntent: ReaderAtlasOpenIntent | undefined =
  window.__hwReaderAtlasIntent ?? readUrlIntent();

function broadcastIntent(intent: ReaderAtlasOpenIntent | undefined) {
  if (!intent) return;
  pendingIntent = intent;
  window.__hwReaderAtlasIntent = intent;
  window.dispatchEvent(new CustomEvent<ReaderAtlasOpenIntent>("hw:reader-atlas:navigate", { detail: intent }));
}

let atlasModulePromise: Promise<
  [
    typeof import("react"),
    typeof import("react-dom/client"),
    typeof import("./ReaderAtlasApp"),
  ]
> | null = null;

function loadAtlasModules() {
  if (!atlasModulePromise) {
    atlasModulePromise = Promise.all([
      import("react"),
      import("react-dom/client"),
      import("./ReaderAtlasApp"),
    ]);
  }
  return atlasModulePromise;
}

async function mountNode(node: HTMLElement) {
  if (node.dataset.hwMounted === "1" || node.dataset.hwMounting === "1") return;
  const storyId = parseNonNegInt(node.dataset.storyId);
  const ajaxUrl = (node.dataset.ajaxUrl || "").trim();
  const nonce = (node.dataset.nonce || "").trim();
  if (!storyId || !ajaxUrl || !nonce) return;

  node.dataset.hwMounting = "1";
  try {
    const [React, ReactDOM, { ReaderAtlasApp }] = await loadAtlasModules();
    const initialIntent = pendingIntent ?? window.__hwReaderAtlasIntent ?? readNodeIntent(node);
    const boot: ReaderAtlasBootstrap = {
      storyId,
      ajaxUrl,
      nonce,
      maxPublished: parseNonNegInt(node.dataset.maxPublished),
      readerProgress: parseNonNegInt(node.dataset.readerProgress),
      initialIntent,
    };
    node.dataset.hwMounted = "1";
    ReactDOM.createRoot(node).render(
      React.createElement(
        React.StrictMode,
        null,
        React.createElement(ReaderAtlasApp, { boot }),
      ),
    );
  } finally {
    delete node.dataset.hwMounting;
  }
}

function mountVisibleNodes() {
  const nodes = document.querySelectorAll<HTMLElement>('[data-hw-island="reader-atlas"]');
  nodes.forEach((node) => {
    const lorePanel = node.closest<HTMLElement>('.hw-tab-panel[data-panel="lore"]');
    if (lorePanel && !lorePanel.classList.contains("is-active") && lorePanel.hidden) {
      return;
    }
    const sheet = node.closest<HTMLElement>('[data-hw-rd-sheet="atlas"]');
    if (sheet && sheet.hidden) {
      return;
    }
    void mountNode(node);
  });
}

function mountAllNodes() {
  document
    .querySelectorAll<HTMLElement>('[data-hw-island="reader-atlas"]')
    .forEach((node) => void mountNode(node));
}

function initLazyReaderAtlas() {
  const nodes = document.querySelectorAll<HTMLElement>('[data-hw-island="reader-atlas"]');
  nodes.forEach((node) => {
    const lorePanel = node.closest<HTMLElement>('.hw-tab-panel[data-panel="lore"]');
    const sheet = node.closest<HTMLElement>('[data-hw-rd-sheet="atlas"]');
    const isLoreActive = lorePanel ? lorePanel.classList.contains("is-active") : false;
    const isSheetOpen = sheet ? !sheet.hidden : false;
    if ((!lorePanel && !sheet) || isLoreActive || isSheetOpen) {
      void mountNode(node);
    }
  });

  // Lazy-load & forward data-map-id / data-spoiler-safe on Lore tab or Chapter Atlas embed click.
  document.addEventListener("click", (ev) => {
    const target = ev.target instanceof Element ? ev.target : null;
    if (!target) return;
    const trigger = target.closest(
      '[data-tab="lore"], [data-hw-rd-open="atlas"], [data-hw-chapter-atlas-open], [href="#lore"]',
    );
    if (!trigger) return;
    const intent = readTriggerIntent(trigger);
    if (intent) broadcastIntent(intent);
    mountAllNodes();
  });

  window.addEventListener("hw:reader-atlas:open", (ev) => {
    const custom = ev as CustomEvent<ReaderAtlasOpenIntent | undefined>;
    if (custom.detail && typeof custom.detail === "object") {
      broadcastIntent(custom.detail);
    }
    mountAllNodes();
  });

  window.addEventListener("hashchange", () => {
    if (window.location.hash === "#lore") mountVisibleNodes();
  });
}

export function mountReaderAtlasIslands() {
  mountAllNodes();
}

window.__hwMountReaderAtlas = mountReaderAtlasIslands;

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", initLazyReaderAtlas, { once: true });
} else {
  initLazyReaderAtlas();
}

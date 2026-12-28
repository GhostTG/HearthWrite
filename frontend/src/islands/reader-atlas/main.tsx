import "../../tokens/radius.css";
import "./reader-atlas.css";

interface ReaderAtlasBootstrap {
  storyId: number;
  ajaxUrl: string;
  nonce: string;
  maxPublished: number;
  readerProgress: number;
}

function parseNonNegInt(raw: string | undefined): number {
  const n = Number.parseInt(raw || "0", 10);
  return Number.isFinite(n) && n > 0 ? n : 0;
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
    const boot: ReaderAtlasBootstrap = {
      storyId,
      ajaxUrl,
      nonce,
      maxPublished: parseNonNegInt(node.dataset.maxPublished),
      readerProgress: parseNonNegInt(node.dataset.readerProgress),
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
  // Mount immediately only if Lore panel or Atlas sheet is already visible on initial load.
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

  // Lazy-load on Lore Map tab click or Reader Atlas drawer button click.
  document.addEventListener("click", (ev) => {
    const target = ev.target instanceof Element ? ev.target : null;
    if (!target) return;
    if (
      target.closest('[data-tab="lore"]') ||
      target.closest('[data-hw-rd-open="atlas"]') ||
      target.closest('[href="#lore"]')
    ) {
      mountAllNodes();
    }
  });

  window.addEventListener("hw:reader-atlas:open", () => mountAllNodes());
  window.addEventListener("hashchange", () => {
    if (window.location.hash === "#lore") mountVisibleNodes();
  });
}

export function mountReaderAtlasIslands() {
  mountAllNodes();
}

(window as unknown as { __hwMountReaderAtlas?: () => void }).__hwMountReaderAtlas = mountReaderAtlasIslands;

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", initLazyReaderAtlas, { once: true });
} else {
  initLazyReaderAtlas();
}

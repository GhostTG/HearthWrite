import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../tokens/radius.css";
import "./reader-atlas.css";
import { ReaderAtlasApp, type ReaderAtlasBootstrap } from "./ReaderAtlasApp";

function parseNonNegInt(raw: string | undefined): number {
  const n = Number.parseInt(raw || "0", 10);
  return Number.isFinite(n) && n > 0 ? n : 0;
}

export function mountReaderAtlasIslands() {
  const nodes = document.querySelectorAll<HTMLElement>('[data-hw-island="reader-atlas"]');
  nodes.forEach((node) => {
    if (node.dataset.hwMounted === "1") return;
    const storyId = parseNonNegInt(node.dataset.storyId);
    const ajaxUrl = (node.dataset.ajaxUrl || "").trim();
    const nonce = (node.dataset.nonce || "").trim();
    if (!storyId || !ajaxUrl || !nonce) return;

    const boot: ReaderAtlasBootstrap = {
      storyId,
      ajaxUrl,
      nonce,
      maxPublished: parseNonNegInt(node.dataset.maxPublished),
      readerProgress: parseNonNegInt(node.dataset.readerProgress),
    };

    node.dataset.hwMounted = "1";
    createRoot(node).render(
      <StrictMode>
        <ReaderAtlasApp boot={boot} />
      </StrictMode>,
    );
  });
}

(window as unknown as { __hwMountReaderAtlas?: () => void }).__hwMountReaderAtlas = mountReaderAtlasIslands;

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", mountReaderAtlasIslands, { once: true });
} else {
  mountReaderAtlasIslands();
}

import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import type { SoloStudioBootstrap } from "./SoloStudioApp";
import { SoloStudioRoot } from "./SoloStudioRoot";

declare global {
  interface Window {
    __HW_SOLO_STUDIO__?: SoloStudioBootstrap;
  }
}

const rootEl = document.getElementById("hw-solo-studio-root");
if (rootEl && window.__HW_SOLO_STUDIO__) {
  createRoot(rootEl).render(
    <StrictMode>
      <SoloStudioRoot studioBoot={window.__HW_SOLO_STUDIO__} />
    </StrictMode>,
  );
}

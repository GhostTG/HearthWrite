import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../tokens/clay.css";
import { SoloStudioApp, type SoloStudioBootstrap } from "./SoloStudioApp";

declare global {
  interface Window {
    __HW_SOLO_STUDIO__?: SoloStudioBootstrap;
  }
}

const rootEl = document.getElementById("hw-solo-studio-root");
if (rootEl && window.__HW_SOLO_STUDIO__) {
  createRoot(rootEl).render(
    <StrictMode>
      <SoloStudioApp boot={window.__HW_SOLO_STUDIO__} />
    </StrictMode>,
  );
}

import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import type { CraftStudiesBootstrap } from "./CraftStudiesApp";
import { CraftStudiesRoot } from "./CraftStudiesRoot";

declare global {
  interface Window {
    __HW_CRAFT_STUDIES__?: CraftStudiesBootstrap;
  }
}

const rootEl = document.getElementById("hw-craft-studies-root");
if (rootEl && window.__HW_CRAFT_STUDIES__) {
  createRoot(rootEl).render(
    <StrictMode>
      <CraftStudiesRoot craftBoot={window.__HW_CRAFT_STUDIES__} />
    </StrictMode>,
  );
}

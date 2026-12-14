import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../tokens/clay.css";
import { CraftStudiesApp, type CraftStudiesBootstrap } from "./CraftStudiesApp";

declare global {
  interface Window {
    __HW_CRAFT_STUDIES__?: CraftStudiesBootstrap;
  }
}

const rootEl = document.getElementById("hw-craft-studies-root");
if (rootEl && window.__HW_CRAFT_STUDIES__) {
  createRoot(rootEl).render(
    <StrictMode>
      <CraftStudiesApp boot={window.__HW_CRAFT_STUDIES__} />
    </StrictMode>,
  );
}

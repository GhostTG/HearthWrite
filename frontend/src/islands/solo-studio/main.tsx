import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../tokens/clay.css";
import type { CraftStudiesBootstrap } from "../craft-studies/CraftStudiesApp";
import { CraftStudioWorkspace } from "../craft-studies/CraftStudioWorkspace";
import type { SoloStudioBootstrap } from "./SoloStudioApp";

declare global {
  interface Window {
    __HW_SOLO_STUDIO__?: SoloStudioBootstrap;
  }
}

const rootEl = document.getElementById("hw-solo-studio-root");
if (rootEl && window.__HW_SOLO_STUDIO__) {
  const studioBoot = window.__HW_SOLO_STUDIO__;
  const craftBoot = studioBoot.craftStudies as CraftStudiesBootstrap | undefined;
  createRoot(rootEl).render(
    <StrictMode>
      <CraftStudioWorkspace
        initialTab={studioBoot.initialTab ?? "studio"}
        craftBoot={craftBoot}
        studioBoot={studioBoot}
      />
    </StrictMode>,
  );
}

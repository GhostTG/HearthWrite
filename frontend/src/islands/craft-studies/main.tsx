import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../tokens/clay.css";
import type { CraftStudiesBootstrap } from "./CraftStudiesApp";
import { CraftStudioWorkspace } from "./CraftStudioWorkspace";
import type { SoloStudioBootstrap } from "../solo-studio/SoloStudioApp";

declare global {
  interface Window {
    __HW_CRAFT_STUDIES__?: CraftStudiesBootstrap;
  }
}

const rootEl = document.getElementById("hw-craft-studies-root");
if (rootEl && window.__HW_CRAFT_STUDIES__) {
  const craftBoot = window.__HW_CRAFT_STUDIES__;
  const studioBoot = craftBoot.soloStudio as SoloStudioBootstrap | undefined;
  createRoot(rootEl).render(
    <StrictMode>
      <CraftStudioWorkspace
        initialTab={craftBoot.initialTab ?? "craft"}
        craftBoot={craftBoot}
        studioBoot={studioBoot}
      />
    </StrictMode>,
  );
}

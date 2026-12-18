import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { postManager } from "../../sections/story-manager/api";
import { normalizePayload } from "../../sections/story-manager/deskPatch";
import { StoryManagerApp } from "../../sections/story-manager/StoryManagerApp";
import type { StoryManagerPayload } from "../../sections/story-manager/types";
import { getStoryManagerBoot } from "./bootstrap";

function showBootFailure(rootEl: HTMLElement, message: string) {
  const hint = rootEl.querySelector<HTMLElement>(".hw-sm-boot-state__hint");
  const actions = rootEl.querySelector<HTMLElement>(".hw-sm-boot-state__actions");
  if (hint && actions) {
    hint.textContent = message;
    hint.hidden = false;
    actions.hidden = false;
    return;
  }
  rootEl.textContent = message;
}

function mount() {
  const rootEl = document.getElementById("hw-story-manager-root");
  if (!rootEl) return;
  const boot = getStoryManagerBoot(rootEl);
  const render = (payload: StoryManagerPayload) => {
    createRoot(rootEl).render(
      <StrictMode>
        <StoryManagerApp boot={boot} initial={normalizePayload(payload)} />
      </StrictMode>,
    );
  };
  if (boot.initialPayload) {
    render(boot.initialPayload);
    return;
  }
  void postManager(boot, "hw_story_manager_bootstrap", {})
    .then((payload) => render(payload as unknown as StoryManagerPayload))
    .catch((err) => {
      showBootFailure(rootEl, err instanceof Error ? err.message : "Could not open Story Manager.");
      console.error(err);
    });
}

if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", mount, { once: true });
else mount();

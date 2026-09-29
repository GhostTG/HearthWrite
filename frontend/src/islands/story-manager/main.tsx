import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { postManager } from "../../sections/story-manager/api";
import { StoryManagerApp } from "../../sections/story-manager/StoryManagerApp";
import type { StoryManagerPayload } from "../../sections/story-manager/types";
import { getStoryManagerBoot } from "./bootstrap";

const rootEl = document.getElementById("hw-story-manager-root");
if (rootEl) {
  const boot = getStoryManagerBoot(rootEl);
  void postManager(boot, "hw_story_manager_bootstrap", {})
    .then((payload) => {
      createRoot(rootEl).render(
        <StrictMode>
          <StoryManagerApp boot={boot} initial={payload as unknown as StoryManagerPayload} />
        </StrictMode>,
      );
    })
    .catch((err) => {
      rootEl.textContent = "Could not open Story Manager.";
      console.error(err);
    });
}

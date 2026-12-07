import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../shared/h3/h3-tokens.css";
import "../../shared/h3/h3-components.css";
import "./studio-shelf.css";
import { StudioShelf, type StudioShelfMode, type StudioShelfStory } from "./StudioShelf";

type Payload = {
  mode?: string;
  stories?: StudioShelfStory[];
};

function readPayload(root: HTMLElement): { mode: StudioShelfMode; stories: StudioShelfStory[] } | null {
  const node = root.querySelector(".hw-studio-shelf-data");
  if (!node?.textContent) return null;
  try {
    const data = JSON.parse(node.textContent) as Payload;
    const mode: StudioShelfMode = data.mode === "wall" ? "wall" : "top";
    const stories = Array.isArray(data.stories) ? data.stories.filter((story) => story && story.title) : [];
    return { mode, stories };
  } catch {
    return null;
  }
}

document.querySelectorAll<HTMLElement>("[data-hw-studio-shelf]").forEach((root) => {
  const payload = readPayload(root);
  if (!payload?.stories.length) return;
  createRoot(root).render(
    <StrictMode>
      <StudioShelf stories={payload.stories} mode={payload.mode} />
    </StrictMode>,
  );
});

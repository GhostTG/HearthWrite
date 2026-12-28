import { useState } from "react";
import { playStudioCue } from "../../shared/h3/studioCueEngine";
import { CraftStudioShell, type WorkspaceTab } from "../craft-studies/CraftStudioWorkspace";
import { navigateStudioPanel } from "../craft-studies/studioNav";
import { SoloStudioApp, type SoloStudioBootstrap } from "./SoloStudioApp";

export function SoloStudioRoot({ studioBoot }: { studioBoot: SoloStudioBootstrap }) {
  const [inActiveSession, setInActiveSession] = useState(false);
  const [selectedStoryId, setSelectedStoryId] = useState(studioBoot.stories[0]?.id ?? 0);
  const hasCraft = Boolean(studioBoot.craftStudies);

  function onSelectTab(next: WorkspaceTab) {
    if (next === "studio") return;
    playStudioCue("tick");
    if (next === "craft") {
      navigateStudioPanel("craft-studies");
      return;
    }
    const url = new URL(location.href);
    url.searchParams.set("hw_dashboard", "craft-studies");
    url.searchParams.set("tab", "stats");
    location.href = url.toString();
  }

  return (
    <CraftStudioShell
      activeTab="studio"
      showCraftTab={hasCraft}
      showStudioTab
      inActiveSession={inActiveSession}
      onSelectTab={onSelectTab}
      extraControls={
        studioBoot.stories.length > 0 ? (
          <select
            className="hw-csw__select"
            value={selectedStoryId}
            onChange={(e) => {
              playStudioCue("tick");
              setSelectedStoryId(Number(e.target.value));
            }}
            aria-label="Target story"
          >
            {studioBoot.stories.map((s) => (
              <option key={s.id} value={s.id}>
                {s.title}
              </option>
            ))}
          </select>
        ) : null
      }
    >
      <SoloStudioApp
        boot={studioBoot}
        selectedStoryId={selectedStoryId}
        onSelectStoryId={setSelectedStoryId}
        onSessionActiveChange={setInActiveSession}
      />
    </CraftStudioShell>
  );
}


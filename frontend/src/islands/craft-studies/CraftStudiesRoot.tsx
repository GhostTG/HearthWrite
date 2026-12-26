import type { SoloStudioBootstrap } from "../solo-studio/SoloStudioApp";
import { useState } from "react";
import { playStudioCue } from "../../shared/h3/studioCueEngine";
import { CraftStudiesApp, type CraftStudiesBootstrap } from "./CraftStudiesApp";
import { CraftStudioShell, type WorkspaceTab } from "./CraftStudioWorkspace";
import { navigateStudioPanel } from "./studioNav";
import { StatsLeaderboardTab } from "./StatsLeaderboardTab";

export function CraftStudiesRoot({ craftBoot }: { craftBoot: CraftStudiesBootstrap }) {
  const urlTab = typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("tab") : null;
  const [tab, setTab] = useState<WorkspaceTab>(urlTab === "stats" || craftBoot.initialTab === "stats" ? "stats" : "craft");
  const [inActiveSession, setInActiveSession] = useState(false);
  const [verifiedTotal, setVerifiedTotal] = useState(craftBoot.verifiedTotal ?? 0);
  const studioBoot = craftBoot.soloStudio as SoloStudioBootstrap | undefined;

  function onSelectTab(next: WorkspaceTab) {
    if (next === tab) return;
    playStudioCue("tick");
    if (next === "studio") {
      navigateStudioPanel("writing-studio");
      return;
    }
    setTab(next);
    setInActiveSession(false);
  }

  return (
    <CraftStudioShell
      activeTab={tab}
      showCraftTab
      showStudioTab={Boolean(studioBoot)}
      inActiveSession={inActiveSession}
      onSelectTab={onSelectTab}
      extraControls={
        tab === "craft" ? (
          <span className="hw-csw__pill">
            Verified Proofs <b>{verifiedTotal} / {craftBoot.verifiedMax}</b>
          </span>
        ) : null
      }
    >
      {tab === "craft" ? (
        <CraftStudiesApp
          boot={craftBoot}
          onSessionActiveChange={setInActiveSession}
          onVerifiedTotalChange={setVerifiedTotal}
        />
      ) : (
        <StatsLeaderboardTab
          craftStats={craftBoot.stats}
          craftLeaderboard={craftBoot.leaderboard}
          studioRecords={studioBoot?.records}
          studioLeaderboards={studioBoot?.leaderboards}
        />
      )}
    </CraftStudioShell>
  );
}


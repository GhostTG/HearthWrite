import { useState } from "react";
import {
  isStudioSoundEnabled,
  playStudioCue,
  setStudioSoundEnabled,
} from "../../shared/h3/studioCueEngine";
import { CraftStudiesApp, type CraftStudiesBootstrap } from "./CraftStudiesApp";
import { StatsLeaderboardTab } from "./StatsLeaderboardTab";
import { SoloStudioApp, type SoloStudioBootstrap } from "../solo-studio/SoloStudioApp";

type WorkspaceTab = "craft" | "studio" | "stats";

interface CraftStudioWorkspaceProps {
  initialTab: WorkspaceTab;
  craftBoot?: CraftStudiesBootstrap;
  studioBoot?: SoloStudioBootstrap;
}

export function CraftStudioWorkspace({
  initialTab,
  craftBoot,
  studioBoot,
}: CraftStudioWorkspaceProps) {
  const [tab, setTab] = useState<WorkspaceTab>(initialTab);
  const [soundOn, setSoundOn] = useState<boolean>(() => isStudioSoundEnabled());
  const [inActiveSession, setInActiveSession] = useState<boolean>(false);
  const [verifiedTotal, setVerifiedTotal] = useState<number>(craftBoot?.verifiedTotal ?? 0);
  const [selectedStoryId, setSelectedStoryId] = useState<number>(
    studioBoot?.stories[0]?.id ?? 0,
  );

  function toggleSound() {
    const next = !soundOn;
    setSoundOn(next);
    setStudioSoundEnabled(next);
    if (next) {
      playStudioCue("ok");
    }
  }

  function switchTab(next: WorkspaceTab) {
    if (next === tab) return;
    playStudioCue("tick");
    setTab(next);
    setInActiveSession(false);
  }

  return (
    <div className="hw-csw">
      {!inActiveSession && (
        <header className="hw-csw__topbar">
          <nav className="hw-csw__tabs" aria-label="Craft and Studio sections">
            {craftBoot && (
              <button
                type="button"
                className={`hw-csw__tab ${tab === "craft" ? "is-active" : ""}`}
                onClick={() => switchTab("craft")}
              >
                Craft Studies
              </button>
            )}
            {studioBoot && (
              <button
                type="button"
                className={`hw-csw__tab ${tab === "studio" ? "is-active" : ""}`}
                onClick={() => switchTab("studio")}
              >
                Solo Studio
              </button>
            )}
            <button
              type="button"
              className={`hw-csw__tab ${tab === "stats" ? "is-active" : ""}`}
              onClick={() => switchTab("stats")}
            >
              Stats &amp; Leaderboard
            </button>
          </nav>

          <div className="hw-csw__controls">
            {tab === "craft" && craftBoot && (
              <span className="hw-csw__pill">
                Verified Proofs <b>{verifiedTotal} / {craftBoot.verifiedMax}</b>
              </span>
            )}
            {tab === "studio" && studioBoot && studioBoot.stories.length > 0 && (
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
            )}
            <button
              type="button"
              className={`hw-csw__sound ${soundOn ? "is-on" : ""}`}
              onClick={toggleSound}
              aria-pressed={soundOn}
            >
              <span className="hw-csw__sound-dot" aria-hidden="true" />
              <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5" />
                {soundOn ? (
                  <>
                    <path d="M15.54 8.46a5 5 0 0 1 0 7.07" />
                    <path d="M19.07 4.93a10 10 0 0 1 0 14.14" />
                  </>
                ) : (
                  <>
                    <line x1="23" y1="9" x2="17" y2="15" />
                    <line x1="17" y1="9" x2="23" y2="15" />
                  </>
                )}
              </svg>
              <span>{soundOn ? "Sound On" : "Sound Off"}</span>
            </button>
          </div>
        </header>
      )}

      {tab === "craft" && craftBoot && (
        <CraftStudiesApp
          boot={craftBoot}
          onSessionActiveChange={setInActiveSession}
          onVerifiedTotalChange={setVerifiedTotal}
        />
      )}

      {tab === "studio" && studioBoot && (
        <SoloStudioApp
          boot={studioBoot}
          selectedStoryId={selectedStoryId}
          onSelectStoryId={setSelectedStoryId}
          onSessionActiveChange={setInActiveSession}
        />
      )}

      {tab === "stats" && (
        <StatsLeaderboardTab
          craftStats={craftBoot?.stats}
          craftLeaderboard={craftBoot?.leaderboard}
          studioRecords={studioBoot?.records}
          studioLeaderboards={studioBoot?.leaderboards}
        />
      )}
    </div>
  );
}

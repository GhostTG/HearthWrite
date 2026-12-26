import { useState, type ReactNode } from "react";
import {
  isStudioSoundEnabled,
  playStudioCue,
  setStudioSoundEnabled,
} from "../../shared/h3/studioCueEngine";

export type WorkspaceTab = "craft" | "studio" | "stats";

interface CraftStudioShellProps {
  activeTab: WorkspaceTab;
  showCraftTab: boolean;
  showStudioTab: boolean;
  inActiveSession: boolean;
  onSelectTab: (tab: WorkspaceTab) => void;
  extraControls?: ReactNode;
  children: ReactNode;
}

export function CraftStudioShell({
  activeTab,
  showCraftTab,
  showStudioTab,
  inActiveSession,
  onSelectTab,
  extraControls,
  children,
}: CraftStudioShellProps) {
  const [soundOn, setSoundOn] = useState<boolean>(() => isStudioSoundEnabled());

  function toggleSound() {
    const next = !soundOn;
    setSoundOn(next);
    setStudioSoundEnabled(next);
    if (next) playStudioCue("ok");
  }

  return (
    <div className="hw-csw">
      {!inActiveSession && (
        <header className="hw-csw__topbar">
          <nav className="hw-csw__tabs" aria-label="Craft and Studio sections">
            {showCraftTab && (
              <button
                type="button"
                className={`hw-csw__tab ${activeTab === "craft" ? "is-active" : ""}`}
                onClick={() => onSelectTab("craft")}
              >
                Craft Studies
              </button>
            )}
            {showStudioTab && (
              <button
                type="button"
                className={`hw-csw__tab ${activeTab === "studio" ? "is-active" : ""}`}
                onClick={() => onSelectTab("studio")}
              >
                Solo Studio
              </button>
            )}
            <button
              type="button"
              className={`hw-csw__tab ${activeTab === "stats" ? "is-active" : ""}`}
              onClick={() => onSelectTab("stats")}
            >
              Stats &amp; Leaderboard
            </button>
          </nav>

          <div className="hw-csw__controls">
            {extraControls}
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
      {children}
    </div>
  );
}

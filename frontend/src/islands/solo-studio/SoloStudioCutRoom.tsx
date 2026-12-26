import type { StudioInstrumentSlug } from "./StudioInstruments";
import { playStudioCue } from "../../shared/h3/studioCueEngine";
import type { StudioStory } from "./SoloStudioApp";
import { computeSimpleDiff, countWords, splitSentences } from "./soloStudioHelpers";

export interface SoloStudioCutRoomProps {
  stories: StudioStory[];
  selectedStoryId: number;
  onSelectStoryId: (id: number) => void;
  onBack: () => void;
  toast: string | null;
  cutPassage: { title: string; text: string; targetWords: number };
  cutDraft: string;
  onCutDraftChange: (v: string) => void;
  cutViewMode: "edit" | "diff";
  onCutViewModeChange: (m: "edit" | "diff") => void;
  importingExcerpt: boolean;
  onImportStoryExcerpt: () => Promise<void>;
  onSaveOutput: (slug: StudioInstrumentSlug, title: string, payload: Record<string, unknown>, exportTarget?: "note" | "chapter") => Promise<void>;
}

export function SoloStudioCutRoom({
  stories,
  selectedStoryId,
  onSelectStoryId,
  onBack,
  toast,
  cutPassage,
  cutDraft,
  onCutDraftChange,
  cutViewMode,
  onCutViewModeChange,
  importingExcerpt,
  onImportStoryExcerpt,
  onSaveOutput,
}: SoloStudioCutRoomProps) {
    const origWc = countWords(cutPassage.text);
    const wc = countWords(cutDraft);
    const minFloor = Math.max(15, Math.round(cutPassage.targetWords * 0.55));
    const isLocked = wc >= minFloor && wc <= cutPassage.targetWords;
    const wordsCut = Math.max(0, origWc - wc);
    const trimPct = origWc > 0 ? Math.round((wordsCut / origWc) * 100) : 0;

    const dialCirc = 2 * Math.PI * 76;
    const ratio = Math.min(1, wc / Math.max(1, cutPassage.targetWords));
    const dialDash = Math.max(14, dialCirc * ratio);

    const sentences = splitSentences(cutDraft);
    const maxSentW = Math.max(24, ...sentences.map((s) => countWords(s)));
    const diffTokens = cutViewMode === "diff" ? computeSimpleDiff(cutPassage.text, cutDraft) : [];

    return (
      <section className="hw-ss" aria-label="Tighten Up">
        <div className="hw-ss-stage__bar">
          <div className="hw-ss__row-actions">
            <button type="button" className="hw-ss__btn-clay" onClick={() => onBack()}>
              ← Solo Studio
            </button>
            {stories.length > 0 && (
              <select
                className="hw-ss__select"
                value={selectedStoryId}
                onChange={(e) => onSelectStoryId(Number(e.target.value))}
                aria-label="Target story"
              >
                {stories.map((s) => (
                  <option key={s.id} value={s.id}>{s.title}</option>
                ))}
              </select>
            )}
          </div>
          <div className="hw-ss__row-actions">
            {toast && <span className="hw-ss__toast">{toast}</span>}
            <button
              type="button"
              className="hw-ss__btn-pri"
              disabled={!isLocked}
              onClick={() =>
                void onSaveOutput(
                  "cut_room",
                  `Tighten Up — ${cutPassage.title}`,
                  {
                    target: cutPassage.targetWords,
                    originalWords: origWc,
                    finalWords: wc,
                    text: cutDraft,
                  },
                  selectedStoryId > 0 ? "chapter" : undefined,
                )
              }
            >
              Save Trim →
            </button>
          </div>
        </div>

        <div className="hw-ss-wb">
          <div className="hw-ss-wb__folio">
            <div className="hw-ss-wb__head">
              <h2 className="hw-ss-wb__title">{cutPassage.title}</h2>
              <div className="hw-ss__row-actions">
                <div className="hw-ss-wb__seg" role="tablist" aria-label="Editor view">
                  <button
                    type="button"
                    role="tab"
                    aria-selected={cutViewMode === "edit"}
                    className={cutViewMode === "edit" ? "is-active" : ""}
                    onClick={() => {
                      playStudioCue("tick");
                      onCutViewModeChange("edit");
                    }}
                  >
                    Edit
                  </button>
                  <button
                    type="button"
                    role="tab"
                    aria-selected={cutViewMode === "diff"}
                    className={cutViewMode === "diff" ? "is-active" : ""}
                    onClick={() => {
                      playStudioCue("tick");
                      onCutViewModeChange("diff");
                    }}
                  >
                    Diff
                  </button>
                </div>
                {selectedStoryId > 0 && (
                  <button
                    type="button"
                    className="hw-ss__btn-clay"
                    disabled={importingExcerpt}
                    onClick={() => void onImportStoryExcerpt()}
                  >
                    {importingExcerpt ? "Loading…" : "Import From Story ▾"}
                  </button>
                )}
              </div>
            </div>

            {cutViewMode === "edit" ? (
              <textarea
                className="hw-ss-stage__editor hw-ss-wb__editor"
                value={cutDraft}
                onChange={(e) => onCutDraftChange(e.target.value)}
                spellCheck
              />
            ) : (
              <div className="hw-ss-wb__diff" aria-label="Trim diff preview">
                {diffTokens.map((tok, i) =>
                  tok.removed ? (
                    <span key={i}>
                      <del>{tok.text}</del>{" "}
                    </span>
                  ) : (
                    <span key={i}>{tok.text} </span>
                  ),
                )}
              </div>
            )}

            <div className="hw-ss-wb__foot">
              <span>
                Tighten Up · Target {minFloor}–{cutPassage.targetWords} words
              </span>
              <span>
                {stories.find((s) => s.id === selectedStoryId)?.title
                  ? `Exports to ${stories.find((s) => s.id === selectedStoryId)?.title}`
                  : "Saves to Studio"}
              </span>
            </div>
          </div>

          <aside className="hw-ss-wb__rail">
            <div className="hw-ss-wb__dial">
              {isLocked && <div className="hw-ss-wb__dial-glow" />}
              <svg className="hw-ss-wb__dial-svg" viewBox="0 0 196 196" width="196" height="196" fill="none" aria-hidden="true">
                <circle cx="98" cy="98" r="88" stroke="var(--cline)" strokeWidth="1" strokeDasharray="3 7" />
                <circle cx="98" cy="98" r="76" stroke="var(--surface)" strokeWidth="8" />
                <circle
                  cx="98"
                  cy="98"
                  r="76"
                  stroke={isLocked ? "var(--ok)" : wc > cutPassage.targetWords ? "var(--cbtn-hi)" : "var(--gold)"}
                  strokeWidth="8"
                  strokeDasharray={`${dialDash.toFixed(1)} ${dialCirc.toFixed(1)}`}
                  strokeLinecap="round"
                  transform="rotate(-90 98 98)"
                />
              </svg>
              <div className="hw-ss-wb__dial-center">
                <span className={`hw-ss-wb__dial-num ${isLocked ? "is-ok" : ""}`}>{wc}</span>
                <span className="hw-ss-wb__dial-sub">of {cutPassage.targetWords} words</span>
              </div>
            </div>

            <div className={`hw-ss-wb__lock ${isLocked ? "is-ok" : ""}`}>
              <span>
                {isLocked
                  ? "✓ Target Locked"
                  : wc > cutPassage.targetWords
                    ? `Cut ${wc - cutPassage.targetWords} more words`
                    : `Keep at least ${minFloor} words`}
              </span>
              {isLocked && <AudioWaveIcon />}
            </div>

            <div className="hw-ss-wb__deltas">
              <div className="hw-ss-wb__delta">
                <span className="hw-ss-wb__delta-val">-{wordsCut}</span>
                <span className="hw-ss-wb__delta-lbl">Words Cut</span>
              </div>
              <div className="hw-ss-wb__delta">
                <span className={`hw-ss-wb__delta-val ${isLocked ? "is-ok" : ""}`}>-{trimPct}%</span>
                <span className="hw-ss-wb__delta-lbl">Trim Ratio</span>
              </div>
            </div>

            <div className="hw-ss-wb__cadence">
              <div className="hw-ss-wb__cad-head">
                <span>Sentence Cadence</span>
                <span>{sentences.length} lines</span>
              </div>
              <div className="hw-ss-wb__cad-bars">
                {sentences.slice(0, 6).map((s, idx) => {
                  const sw = countWords(s);
                  const wPct = Math.min(100, Math.round((sw / maxSentW) * 100));
                  return (
                    <div key={idx} className="hw-ss-wb__cad-row">
                      <span>S{idx + 1}</span>
                      <div className="hw-ss-wb__cad-track">
                        <div className={`hw-ss-wb__cad-fill ${sw <= 18 ? "is-ok" : ""}`} style={{ width: `${wPct}%` }} />
                      </div>
                      <span>{sw}w</span>
                    </div>
                  );
                })}
              </div>
            </div>
          </aside>
        </div>
      </section>
    );
}

function AudioWaveIcon() {
  return (
    <svg className="hw-ss__wave" viewBox="0 0 36 16" width="32" height="14" fill="none" aria-hidden="true">
      <rect x="2" y="6" width="2.5" height="4" rx="1.2" fill="currentColor" opacity="0.5" />
      <rect x="8" y="3" width="2.5" height="10" rx="1.2" fill="currentColor" opacity="0.85" />
      <rect x="14" y="1" width="2.5" height="14" rx="1.2" fill="currentColor" />
      <rect x="20" y="4" width="2.5" height="8" rx="1.2" fill="currentColor" opacity="0.8" />
      <rect x="26" y="6" width="2.5" height="4" rx="1.2" fill="currentColor" opacity="0.45" />
    </svg>
  );
}



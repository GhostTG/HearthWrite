import { SoloStudioCutRoom } from "./SoloStudioCutRoom";
import { useEffect, useMemo, useRef, useState } from "react";
import { BadgeSeal } from "../../shared/h3/BadgeSeal";
import { playStudioCue } from "../../shared/h3/studioCueEngine";
import type { LeaderboardBundle, StudioRecords } from "../craft-studies/StatsLeaderboardTab";
import { FlowSprintCanvas, type SprintResult } from "./FlowSprintCanvas";
import { StudioInstrument } from "./StudioInstruments";
import {
  CRUCIBLE_PRESSURES,
  CUT_ROOM_PASSAGES,
  DISTILLER_AXES,
  REMIX_CONSTRAINTS,
  dealFourTerms,
  type CutRoomPassage,
  type RemixConstraint,
} from "./lexicon";
import "./solo-studio.css";

export interface StudioStory {
  id: number;
  title: string;
}

export interface StudioComponent {
  id: number;
  storyId: number;
  storyTitle: string;
  type: string;
  name: string;
  summary: string;
}

export interface SoloStudioBootstrap {
  ajaxUrl: string;
  nonce: string;
  savedCount: number;
  stories: StudioStory[];
  components: StudioComponent[];
  records?: StudioRecords;
  leaderboards?: Record<string, LeaderboardBundle>;
  initialTab?: "craft" | "studio" | "stats";
  craftStudies?: unknown;
}

import { countWords, randomItem, resolveProgressTier, TOOL_TILES, type ActivitySlug } from "./soloStudioHelpers";

interface SoloStudioAppProps {
  boot: SoloStudioBootstrap;
  selectedStoryId?: number;
  onSelectStoryId?: (id: number) => void;
  onSessionActiveChange?: (active: boolean) => void;
}

export function SoloStudioApp({
  boot,
  selectedStoryId: controlledStoryId,
  onSelectStoryId,
  onSessionActiveChange,
}: SoloStudioAppProps) {
  const [localStoryId, setLocalStoryId] = useState<number>(boot.stories[0]?.id ?? 0);
  const selectedStoryId = controlledStoryId ?? localStoryId;
  const setSelectedStoryId = onSelectStoryId ?? setLocalStoryId;

  const [counts, setCounts] = useState<Record<string, number>>(
    boot.records?.counts ?? {
      piece_distiller: 0,
      remix_room: 0,
      character_crucible: 0,
      cut_room: 0,
      epistolary_desk: 0,
      flow_sprint: 0,
    },
  );
  const [toast, setToast] = useState("");
  const [selectedTool, setSelectedTool] = useState<ActivitySlug>("remix_room");
  const [activeActivity, setActiveActivity] = useState<ActivitySlug | null>(null);

  // 1. Word Match (Piece Distiller)
  const components = useMemo<StudioComponent[]>(() => {
    if (boot.components.length > 0) return boot.components;
    return [
      {
        id: 0,
        storyId: boot.stories[0]?.id ?? 0,
        storyTitle: boot.stories[0]?.title ?? "Draft Story",
        type: "Character",
        name: "Protagonist",
        summary: "Add characters or places in Story Manager Index to pull them into this deck.",
      },
    ];
  }, [boot.components, boot.stories]);
  const [compIndex, setCompIndex] = useState(0);
  const [axisIndex, setAxisIndex] = useState(0);
  const [distilled, setDistilled] = useState<Array<{ axis: string; term: string }>>([]);
  const [currentOptions, setCurrentOptions] = useState<string[]>(() =>
    dealFourTerms(DISTILLER_AXES[0], new Set()),
  );
  const [distillEnded, setDistillEnded] = useState(false);

  // 2. Scene Remix
  const [remixRule, setRemixRule] = useState<RemixConstraint>(() => randomItem(REMIX_CONSTRAINTS));
  const [remixRerolled, setRemixRerolled] = useState(false);
  const [remixDraft, setRemixDraft] = useState("");
  const remixWasOkRef = useRef(false);

  // 3. Tough Spot
  const [crucibleCard, setCrucibleCard] = useState(() => randomItem(CRUCIBLE_PRESSURES));
  const [crucibleRerolled, setCrucibleRerolled] = useState(false);
  const [crucibleDraft, setCrucibleDraft] = useState("");

  // 4. Tighten Up (Cut Room)
  const [cutPassage, setCutPassage] = useState<CutRoomPassage>(() => randomItem(CUT_ROOM_PASSAGES));
  const [cutDraft, setCutDraft] = useState(cutPassage.text);
  const [cutViewMode, setCutViewMode] = useState<"edit" | "diff">("edit");
  const [importingExcerpt, setImportingExcerpt] = useState(false);
  const cutWasLockedRef = useRef(false);

  // 5. Back & Forth (Epistolary Desk)
  const [speakerA, setSpeakerA] = useState(() => {
    const chars = components.filter((c) => c.type.toLowerCase().includes("char"));
    return chars[0]?.name ?? "Mara";
  });
  const [speakerB, setSpeakerB] = useState(() => {
    const chars = components.filter((c) => c.type.toLowerCase().includes("char"));
    return chars[1]?.name ?? "Julian";
  });
  const [activeSpeaker, setActiveSpeaker] = useState<"A" | "B">("A");
  const [chatInput, setChatInput] = useState("");
  const [messages, setMessages] = useState<Array<{ speaker: "A" | "B"; name: string; text: string }>>([]);

  // 6. Writing Sprint (Flow Sprint)
  const [sprintMinutes, setSprintMinutes] = useState(5);
  const [sprintForwardOnly, setSprintForwardOnly] = useState(false);
  const [sprintSummary, setSprintSummary] = useState<SprintResult | null>(null);

  useEffect(() => {
    onSessionActiveChange?.(activeActivity !== null);
  }, [activeActivity, onSessionActiveChange]);

  // Audio cue when Scene Remix crosses into "Rule met"
  useEffect(() => {
    if (activeActivity !== "remix_room") {
      remixWasOkRef.current = false;
      return;
    }
    const ok = remixRule.validate(remixDraft).ok;
    if (ok && !remixWasOkRef.current) {
      playStudioCue("ok");
    }
    remixWasOkRef.current = ok;
  }, [activeActivity, remixDraft, remixRule]);

  // Audio cue when Tighten Up crosses into "Target Locked"
  useEffect(() => {
    if (activeActivity !== "cut_room") {
      cutWasLockedRef.current = false;
      return;
    }
    const wc = countWords(cutDraft);
    const minFloor = Math.max(15, Math.round(cutPassage.targetWords * 0.55));
    const locked = wc >= minFloor && wc <= cutPassage.targetWords;
    if (locked && !cutWasLockedRef.current) {
      playStudioCue("ok");
    }
    cutWasLockedRef.current = locked;
  }, [activeActivity, cutDraft, cutPassage.targetWords]);

  function notify(msg: string) {
    setToast(msg);
    window.setTimeout(() => setToast(""), 3400);
  }

  async function saveOutput(
    slug: ActivitySlug,
    title: string,
    payload: Record<string, unknown>,
    exportTarget?: "note" | "chapter",
  ) {
    try {
      const fd = new FormData();
      fd.append("action", "hw_studio_activity_save");
      fd.append("activity_slug", slug);
      fd.append("title", title);
      fd.append("payload", JSON.stringify(payload));
      fd.append("nonce", boot.nonce);
      const res = await fetch(boot.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd });
      const json = (await res.json()) as { success?: boolean; data?: { id?: number; output_id?: number; xp_granted?: number } };
      if (!json.success || !json.data) {
        playStudioCue("bad");
        notify("Could not save output.");
        return;
      }
      playStudioCue("complete");
      setCounts((prev) => ({ ...prev, [slug]: (prev[slug] ?? 0) + 1 }));
      const outId = Number(json.data.id ?? json.data.output_id ?? 0);
      if (exportTarget && outId > 0 && selectedStoryId > 0) {
        const efd = new FormData();
        efd.append("action", "hw_studio_activity_export");
        efd.append("output_id", String(outId));
        efd.append("story_id", String(selectedStoryId));
        efd.append("mode", exportTarget);
        efd.append("nonce", boot.nonce);
        await fetch(boot.ajaxUrl, { method: "POST", credentials: "same-origin", body: efd });
        notify(exportTarget === "chapter" ? "Exported as draft chapter." : "Saved to Story Manager.");
      } else {
        const xp = Number(json.data.xp_granted ?? 0);
        notify(xp > 0 ? `Saved · +${xp} XP` : "Saved to studio.");
      }
    } catch {
      playStudioCue("bad");
      notify("Save failed.");
    }
  }

  async function importStoryExcerpt() {
    if (selectedStoryId <= 0 || importingExcerpt) return;
    setImportingExcerpt(true);
    try {
      const fd = new FormData();
      fd.append("action", "hw_studio_story_excerpt");
      fd.append("story_id", String(selectedStoryId));
      fd.append("nonce", boot.nonce);
      const res = await fetch(boot.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd });
      const json = (await res.json()) as {
        success?: boolean;
        data?: { id?: string; title?: string; text?: string; targetWords?: number; message?: string };
      };
      if (json.success && json.data?.text) {
        const nextP: CutRoomPassage = {
          id: json.data.id ?? `story_${selectedStoryId}`,
          title: json.data.title ?? "Story Excerpt",
          text: json.data.text,
          targetWords: Number(json.data.targetWords ?? 65),
        };
        setCutPassage(nextP);
        setCutDraft(nextP.text);
        setCutViewMode("edit");
        playStudioCue("deal");
        notify(`Loaded “${nextP.title}”`);
      } else {
        playStudioCue("bad");
        notify(json.data?.message ?? "No chapter prose found.");
      }
    } catch {
      playStudioCue("bad");
      notify("Import failed.");
    } finally {
      setImportingExcerpt(false);
    }
  }

  function launchActivity(slug: ActivitySlug) {
    playStudioCue("deal");
    if (slug === "piece_distiller") {
      setDistilled([]);
      setAxisIndex(0);
      setDistillEnded(false);
      setCurrentOptions(dealFourTerms(DISTILLER_AXES[0], new Set()));
    } else if (slug === "remix_room") {
      setRemixDraft("");
    } else if (slug === "character_crucible") {
      setCrucibleDraft("");
    } else if (slug === "cut_room") {
      setCutDraft(cutPassage.text);
      setCutViewMode("edit");
    } else if (slug === "epistolary_desk") {
      setActiveSpeaker("A");
      setMessages([]);
      setChatInput("");
    } else if (slug === "flow_sprint") {
      setSprintSummary(null);
    }
    setActiveActivity(slug);
  }

  /* ============================================================
     1. WORD MATCH (PIECE DISTILLER)
  ============================================================ */
  if (activeActivity === "piece_distiller") {
    const comp = components[compIndex % components.length];
    const axis = DISTILLER_AXES[axisIndex % DISTILLER_AXES.length];
    const usedSet = new Set(distilled.map((d) => d.term));

    const pickTerm = (term: string) => {
      playStudioCue("ok");
      const nextDistilled = [...distilled, { axis: axis.axis, term }];
      const nextAxisIdx = (axisIndex + 1) % DISTILLER_AXES.length;
      const nextUsed = new Set(nextDistilled.map((d) => d.term));
      setDistilled(nextDistilled);
      setAxisIndex(nextAxisIdx);
      setCurrentOptions(dealFourTerms(DISTILLER_AXES[nextAxisIdx], nextUsed));
    };

    if (distillEnded) {
      const picksMap: Record<string, string> = {};
      for (const d of distilled) picksMap[d.axis.toLowerCase()] = d.term;
      const summaryStr = distilled.map((d) => `${d.axis}: ${d.term}`).join(" · ");

      return (
        <section className="hw-ss" aria-label="Word Match Summary">
          <div className="hw-ss-distill">
            <div className="hw-ss-stage__bar">
              <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
                ← Solo Studio
              </button>
              <div className="hw-ss__row-actions">
                {toast && <span className="hw-ss__toast">{toast}</span>}
                <button type="button" className="hw-ss__btn-clay" onClick={() => setDistillEnded(false)}>
                  Keep Picking
                </button>
                <button
                  type="button"
                  className="hw-ss__btn-pri"
                  onClick={() =>
                    void saveOutput(
                      "piece_distiller",
                      `${comp.name} — Definition Card`,
                      { component: comp.name, type: comp.type, traits: distilled, picks: picksMap, summary: summaryStr },
                      selectedStoryId > 0 ? "note" : undefined,
                    )
                  }
                >
                  Save to {comp.name} →
                </button>
              </div>
            </div>

            <div className="hw-ss__well hw-ss__stack">
              <div className="hw-ss__slab hw-ss__split-head">
                <div>
                  <div className="hw-ss__meta-line">{comp.type} · {comp.storyTitle}</div>
                  <h2 className="hw-ss-distill__comp-name">{comp.name}</h2>
                </div>
                <div className="hw-ss__count-right">
                  <div className="hw-ss-sprint__end-val">{distilled.length}</div>
                  <div className="hw-ss-sprint__end-lbl">Terms Picked</div>
                </div>
              </div>
              <div className="hw-ss-distill__summary-grid">
                {distilled.map((item, i) => (
                  <div key={`${item.axis}-${item.term}-${i}`} className="hw-ss-distill__summary-card">
                    <span className="hw-ss-distill__summary-axis">{item.axis}</span>
                    <span className="hw-ss-distill__summary-term">{item.term}</span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </section>
      );
    }

    return (
      <section className="hw-ss" aria-label="Word Match">
        <div className="hw-ss-distill">
          <div className="hw-ss-stage__bar">
            <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
              ← Solo Studio
            </button>
            <div className="hw-ss__hud">
              <span>Round <b>{distilled.length + 1}</b></span>
              <span className="hw-ss__hud-sep" />
              <span><b>{distilled.length}</b> Picked</span>
              <button
                type="button"
                className="hw-ss__btn-pri"
                onClick={() => {
                  playStudioCue("complete");
                  setDistillEnded(true);
                }}
              >
                Finish &amp; Review
              </button>
            </div>
          </div>

          <div className="hw-ss__well">
            <div className="hw-ss__slab hw-ss-distill__comp">
              <div className="hw-ss-distill__comp-bar">
                <span className="hw-ss__meta-line">{comp.type} · {comp.storyTitle}</span>
                {components.length > 1 && (
                  <button
                    type="button"
                    className="hw-ss__btn-clay"
                    onClick={() => {
                      playStudioCue("tick");
                      setCompIndex((i) => (i + 1) % components.length);
                      setDistilled([]);
                    }}
                  >
                    Switch Item
                  </button>
                )}
              </div>
              <h2 className="hw-ss-distill__comp-name">{comp.name}</h2>
              {comp.summary && <p className="hw-ss-distill__comp-summary">{comp.summary}</p>}
              {distilled.length > 0 && (
                <div className="hw-ss-distill__traits">
                  {distilled.map((d, i) => (
                    <span key={`${d.term}-${i}`} className="hw-ss-distill__trait">{d.term}</span>
                  ))}
                </div>
              )}
            </div>
          </div>

          <div className="hw-ss__stack-sm">
            <div className="hw-ss-distill__axis-head">
              <h3 className="hw-ss-distill__axis-title">{axis.axis}</h3>
              <div className="hw-ss__row-actions">
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    playStudioCue("tick");
                    const nextIdx = (axisIndex + 1) % DISTILLER_AXES.length;
                    setAxisIndex(nextIdx);
                    setCurrentOptions(dealFourTerms(DISTILLER_AXES[nextIdx], usedSet));
                  }}
                >
                  Skip Category
                </button>
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    playStudioCue("deal");
                    setCurrentOptions(dealFourTerms(axis, usedSet));
                  }}
                >
                  New Words ↻
                </button>
              </div>
            </div>
            <div className="hw-ss__well">
              <div className="hw-ss-distill__options">
                {currentOptions.map((word) => (
                  <button key={word} type="button" className="hw-ss-distill__opt" onClick={() => pickTerm(word)}>
                    {word}
                  </button>
                ))}
              </div>
            </div>
          </div>
        </div>
      </section>
    );
  }

  /* ============================================================
     2. SCENE REMIX
  ============================================================ */
  if (activeActivity === "remix_room") {
    const check = remixRule.validate(remixDraft);
    return (
      <section className="hw-ss" aria-label="Scene Remix">
        <div className="hw-ss-stage">
          <div className="hw-ss-stage__bar">
            <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
              ← Solo Studio
            </button>
            <div className="hw-ss__hud">
              <span><b>{check.wordCount}</b> / {check.minWords} words</span>
              {toast && <span className="hw-ss__toast">{toast}</span>}
              <button
                type="button"
                className="hw-ss__btn-pri"
                disabled={!check.ok}
                onClick={() =>
                  void saveOutput(
                    "remix_room",
                    `Remix — ${remixRule.title}`,
                    { constraint: remixRule.title, text: remixDraft, words: check.wordCount },
                    selectedStoryId > 0 ? "chapter" : undefined,
                  )
                }
              >
                Save Scene →
              </button>
            </div>
          </div>

          <div className="hw-ss-stage__rule-banner">
            <div className="hw-ss-stage__rule-text">{remixRule.title}</div>
            <div className={`hw-ss-stage__status ${check.ok ? "is-ok" : ""}`}>
              {check.ok
                ? "✓ Rule met"
                : check.violations.length > 0
                  ? check.violations[0]
                  : `Write ${Math.max(0, check.minWords - check.wordCount)} more words`}
            </div>
          </div>

          <div className="hw-ss-stage__manuscript">
            <textarea
              className="hw-ss-stage__editor"
              value={remixDraft}
              onChange={(e) => setRemixDraft(e.target.value)}
              placeholder="Write your passage under the rule above…"
              spellCheck
            />
          </div>
        </div>
      </section>
    );
  }

  /* ============================================================
     3. TOUGH SPOT
  ============================================================ */
  if (activeActivity === "character_crucible") {
    const wc = countWords(crucibleDraft);
    return (
      <section className="hw-ss" aria-label="Tough Spot">
        <div className="hw-ss-stage">
          <div className="hw-ss-stage__bar">
            <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
              ← Solo Studio
            </button>
            <div className="hw-ss__hud">
              <span><b>{wc}</b> words</span>
              {toast && <span className="hw-ss__toast">{toast}</span>}
              <button
                type="button"
                className="hw-ss__btn-pri"
                disabled={wc < 20}
                onClick={() =>
                  void saveOutput(
                    "character_crucible",
                    `Tough Spot — ${crucibleCard.id}`,
                    { prompt: crucibleCard.title, constraint: crucibleCard.constraint, text: crucibleDraft },
                    selectedStoryId > 0 ? "note" : undefined,
                  )
                }
              >
                Save Scene →
              </button>
            </div>
          </div>

          <div className="hw-ss-stage__rule-banner">
            <div>
              <div className="hw-ss-stage__rule-text">{crucibleCard.title}</div>
              <div className="hw-ss__constraint-note">{crucibleCard.constraint}</div>
            </div>
          </div>

          <div className="hw-ss-stage__manuscript">
            <textarea
              className="hw-ss-stage__editor"
              value={crucibleDraft}
              onChange={(e) => setCrucibleDraft(e.target.value)}
              placeholder="Write how your character reacts under pressure…"
              spellCheck
            />
          </div>
        </div>
      </section>
    );
  }

  /* ============================================================
     4. TIGHTEN UP — DYNAMIC SPLIT FOLIO + INSTRUMENT RAIL (v2-05)
  ============================================================ */
  if (activeActivity === "cut_room") {
    return (
      <SoloStudioCutRoom
        stories={boot.stories}
        selectedStoryId={selectedStoryId}
        onSelectStoryId={setSelectedStoryId}
        onBack={() => setActiveActivity(null)}
        toast={toast}
        cutPassage={cutPassage}
        cutDraft={cutDraft}
        onCutDraftChange={setCutDraft}
        cutViewMode={cutViewMode}
        onCutViewModeChange={setCutViewMode}
        importingExcerpt={importingExcerpt}
        onImportStoryExcerpt={importStoryExcerpt}
        onSaveOutput={saveOutput}
      />
    );
  }

  /* ============================================================
     5. BACK & FORTH (EPISTOLARY DESK)
  ============================================================ */
  if (activeActivity === "epistolary_desk") {
    const sendMsg = () => {
      const clean = chatInput.trim();
      if (!clean) return;
      playStudioCue("tick");
      const name = activeSpeaker === "A" ? speakerA : speakerB;
      setMessages((prev) => [...prev, { speaker: activeSpeaker, name, text: clean }]);
      setChatInput("");
      setActiveSpeaker((s) => (s === "A" ? "B" : "A"));
    };

    return (
      <section className="hw-ss" aria-label="Back and Forth">
        <div className="hw-ss-chat">
          <div className="hw-ss-stage__bar">
            <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
              ← Solo Studio
            </button>
            <div className="hw-ss__hud">
              <span><b>{speakerA}</b> ↔ <b>{speakerB}</b></span>
              <span className="hw-ss__hud-sep" />
              <span><b>{messages.length}</b> lines</span>
              {toast && <span className="hw-ss__toast">{toast}</span>}
              <button
                type="button"
                className="hw-ss__btn-pri"
                disabled={messages.length === 0}
                onClick={() =>
                  void saveOutput(
                    "epistolary_desk",
                    `${speakerA} & ${speakerB} — Dialogue`,
                    { speakerA, speakerB, messages },
                    selectedStoryId > 0 ? "note" : undefined,
                  )
                }
              >
                Export to Story →
              </button>
            </div>
          </div>

          <div className="hw-ss-chat__stream">
            {messages.length === 0 ? (
              <div className="hw-ss-chat__empty">
                Write the first line below to start the exchange between {speakerA} and {speakerB}.
              </div>
            ) : (
              messages.map((m, idx) => (
                <div key={idx} className={`hw-ss-chat__row ${m.speaker === "B" ? "is-right" : ""}`}>
                  <div className="hw-ss-chat__avatar">{m.name.slice(0, 1).toUpperCase()}</div>
                  <div className="hw-ss-chat__bubble">
                    <div className="hw-ss-chat__speaker">{m.name}</div>
                    <p className="hw-ss-chat__text">{m.text}</p>
                  </div>
                </div>
              ))
            )}
          </div>

          <form
            className="hw-ss-chat__composer"
            onSubmit={(e) => {
              e.preventDefault();
              sendMsg();
            }}
          >
            <div className="hw-ss-chat__toggle">
              <button type="button" className={activeSpeaker === "A" ? "is-active" : ""} onClick={() => setActiveSpeaker("A")}>
                {speakerA}
              </button>
              <button type="button" className={activeSpeaker === "B" ? "is-active" : ""} onClick={() => setActiveSpeaker("B")}>
                {speakerB}
              </button>
            </div>
            <input
              type="text"
              className="hw-ss-chat__input"
              value={chatInput}
              onChange={(e) => setChatInput(e.target.value)}
              placeholder={`Write as ${activeSpeaker === "A" ? speakerA : speakerB}…`}
            />
            <button type="submit" className="hw-ss__btn-pri">Send →</button>
          </form>
        </div>
      </section>
    );
  }

  /* ============================================================
     6. WRITING SPRINT (FLOW SPRINT)
  ============================================================ */
  if (activeActivity === "flow_sprint") {
    if (sprintSummary) {
      const samples =
        sprintSummary.wpmSamples.length >= 2
          ? sprintSummary.wpmSamples
          : [
              { sec: 0, wpm: 0 },
              { sec: Math.max(1, sprintSummary.durationSeconds), wpm: sprintSummary.avgWpm },
            ];
      const maxWpm = Math.max(40, ...samples.map((s) => s.wpm));
      const maxSec = Math.max(1, samples[samples.length - 1].sec);
      const pts = samples.map((s) => {
        const x = 48 + (s.sec / maxSec) * 820;
        const y = 190 - (s.wpm / maxWpm) * 155;
        return [x, y] as const;
      });
      const lineD = pts.map(([x, y], i) => `${i === 0 ? "M" : "L"} ${x.toFixed(1)} ${y.toFixed(1)}`).join(" ");
      const areaD = `${lineD} L ${pts[pts.length - 1][0].toFixed(1)} 190 L ${pts[0][0].toFixed(1)} 190 Z`;

      return (
        <section className="hw-ss" aria-label="Writing Sprint Summary">
          <div className="hw-ss-sprint">
            <div className="hw-ss-stage__bar">
              <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
                ← Solo Studio
              </button>
              <div className="hw-ss__row-actions">
                {toast && <span className="hw-ss__toast">{toast}</span>}
                <button type="button" className="hw-ss__btn-clay" onClick={() => setSprintSummary(null)}>
                  Sprint Again
                </button>
                <button
                  type="button"
                  className="hw-ss__btn-pri"
                  onClick={() =>
                    void saveOutput(
                      "flow_sprint",
                      sprintSummary.title,
                      { ...sprintSummary, text: sprintSummary.body },
                      selectedStoryId > 0 ? "chapter" : undefined,
                    )
                  }
                >
                  Save as Draft Chapter →
                </button>
              </div>
            </div>

            <div className="hw-ss__well hw-ss__stack">
              <h2 className="hw-ss__modal-title">{sprintSummary.title}</h2>
              <div className="hw-ss-sprint__end-grid">
                <div className="hw-ss-sprint__end-slab">
                  <span className="hw-ss-sprint__end-val">{sprintSummary.totalWords}</span>
                  <span className="hw-ss-sprint__end-lbl">Total Words</span>
                </div>
                <div className="hw-ss-sprint__end-slab">
                  <span className="hw-ss-sprint__end-val">{sprintSummary.avgWpm}</span>
                  <span className="hw-ss-sprint__end-lbl">Average WPM</span>
                </div>
                <div className="hw-ss-sprint__end-slab">
                  <span className="hw-ss-sprint__end-val">{sprintSummary.peakWpm}</span>
                  <span className="hw-ss-sprint__end-lbl">Peak WPM</span>
                </div>
                <div className="hw-ss-sprint__end-slab">
                  <span className="hw-ss-sprint__end-val">{sprintSummary.longestStreak}</span>
                  <span className="hw-ss-sprint__end-lbl">Longest Streak</span>
                </div>
              </div>

              <div className="hw-ss__slab hw-ss__stack-sm">
                <div className="hw-ss__topbar">
                  <h3 className="hw-ss-distill__axis-title">Typing Speed Over Time</h3>
                  <span className="hw-ss__meta-line">Peak {sprintSummary.peakWpm} WPM</span>
                </div>
                <div className="hw-ss__well">
                  <svg className="hw-ss-sprint__graph-svg" viewBox="0 0 900 220" aria-hidden="true">
                    <defs>
                      <linearGradient id="hwSprintFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="var(--cbtn-hi)" stopOpacity="0.35" />
                        <stop offset="100%" stopColor="var(--cbtn)" stopOpacity="0.02" />
                      </linearGradient>
                    </defs>
                    <path d={areaD} fill="url(#hwSprintFill)" />
                    <path d={lineD} fill="none" stroke="var(--cbtn-hi)" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                  </svg>
                </div>
              </div>
            </div>
          </div>
        </section>
      );
    }

    return (
      <FlowSprintCanvas
        durationMinutes={sprintMinutes}
        forwardOnly={sprintForwardOnly}
        onExit={() => setActiveActivity(null)}
        onFinish={(result) => {
          playStudioCue("complete");
          setSprintSummary(result);
          void saveOutput("flow_sprint", result.title, { ...result, text: result.body });
        }}
      />
    );
  }

  /* ============================================================
     SOLO STUDIO DASHBOARD HUB (v8 / v10 LOCKED)
     Clean top focal container + 6 bottom tiles with Satin-Heirloom Seals & progress bars
  ============================================================ */
  const activeDef = TOOL_TILES.find((t) => t.slug === selectedTool) ?? TOOL_TILES[0];
  const currentComp = components[compIndex % components.length];

  return (
    <section className="hw-ss" aria-label="Solo Studio">
      <div className="hw-ss__focal">
        <div className="hw-ss__instrument">
          <StudioInstrument slug={selectedTool} sprintMinutes={sprintMinutes} />
        </div>

        <div className="hw-ss__focal-body">
          <h1 className="hw-ss__focal-title">{activeDef.name}</h1>

          <div className="hw-ss__config-box">
            {selectedTool === "piece_distiller" && (
              <>
                <div>
                  <div className="hw-ss__locked-text">{currentComp?.name}</div>
                  <div className="hw-ss__config-meta">
                    {currentComp?.type} · {currentComp?.storyTitle}
                  </div>
                </div>
                {components.length > 1 && (
                  <button
                    type="button"
                    className="hw-ss__btn-clay"
                    onClick={() => {
                      playStudioCue("tick");
                      setCompIndex((i) => (i + 1) % components.length);
                    }}
                  >
                    Switch Item ▾
                  </button>
                )}
              </>
            )}

            {selectedTool === "remix_room" && (
              <div className="hw-ss__locked-text">{remixRule.title}</div>
            )}

            {selectedTool === "character_crucible" && (
              <div className="hw-ss__locked-text">{crucibleCard.title}</div>
            )}

            {selectedTool === "cut_room" && (
              <>
                <div>
                  <div className="hw-ss__locked-text">{cutPassage.title}</div>
                  <div className="hw-ss__config-meta">
                    Target ≤ {cutPassage.targetWords} words · Start {countWords(cutPassage.text)} words
                  </div>
                </div>
                {selectedStoryId > 0 && (
                  <button
                    type="button"
                    className="hw-ss__btn-clay"
                    disabled={importingExcerpt}
                    onClick={() => void importStoryExcerpt()}
                  >
                    {importingExcerpt ? "Loading…" : "Import From Story ▾"}
                  </button>
                )}
              </>
            )}

            {selectedTool === "epistolary_desk" && (
              <div className="hw-ss__speaker-pair">
                <input
                  type="text"
                  className="hw-ss-chat__input"
                  value={speakerA}
                  onChange={(e) => setSpeakerA(e.target.value)}
                  aria-label="First speaker"
                />
                <span className="hw-ss__pair-sep" aria-hidden="true">↔</span>
                <input
                  type="text"
                  className="hw-ss-chat__input"
                  value={speakerB}
                  onChange={(e) => setSpeakerB(e.target.value)}
                  aria-label="Second speaker"
                />
              </div>
            )}

            {selectedTool === "flow_sprint" && (
              <div className="hw-ss__sprint-cfg">
                <div className="hw-ss__chip-row">
                  {[3, 5, 10, 15].map((m) => (
                    <button
                      key={m}
                      type="button"
                      className={`hw-ss__chip ${sprintMinutes === m ? "is-active" : ""}`}
                      onClick={() => {
                        playStudioCue("tick");
                        setSprintMinutes(m);
                      }}
                    >
                      {m} min
                    </button>
                  ))}
                </div>
                <label className="hw-ss__toggle-pill">
                  <input
                    type="checkbox"
                    checked={sprintForwardOnly}
                    onChange={(e) => {
                      playStudioCue("tick");
                      setSprintForwardOnly(e.target.checked);
                    }}
                  />
                  <span>Forward-Only</span>
                </label>
              </div>
            )}
          </div>

          <div className="hw-ss__launch-bar">
            <div className="hw-ss__row-actions">
              {selectedTool === "remix_room" && !remixRerolled && (
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    playStudioCue("deal");
                    setRemixRule((prev) => randomItem(REMIX_CONSTRAINTS, prev));
                    setRemixRerolled(true);
                  }}
                >
                  Reroll Once
                </button>
              )}
              {selectedTool === "character_crucible" && !crucibleRerolled && (
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    playStudioCue("deal");
                    setCrucibleCard((prev) => randomItem(CRUCIBLE_PRESSURES, prev));
                    setCrucibleRerolled(true);
                  }}
                >
                  Reroll Once
                </button>
              )}
              {selectedTool === "cut_room" && (
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    playStudioCue("deal");
                    const p = randomItem(CUT_ROOM_PASSAGES, cutPassage);
                    setCutPassage(p);
                    setCutDraft(p.text);
                  }}
                >
                  Another Passage
                </button>
              )}
              {toast && <span className="hw-ss__toast">{toast}</span>}
            </div>
            <button type="button" className="hw-ss__btn-pri" onClick={() => launchActivity(selectedTool)}>
              {activeDef.ctaLabel}
            </button>
          </div>
        </div>
      </div>

      <div className="hw-ss__tool-strip">
        {TOOL_TILES.map((tile) => {
          const cnt = counts[tile.slug] ?? 0;
          const prog = resolveProgressTier(cnt, tile.goalCount);
          const isSel = tile.slug === selectedTool;
          return (
            <button
              key={tile.slug}
              type="button"
              className={`hw-ss__tool-tile ${isSel ? "is-selected" : ""}`}
              onClick={() => {
                playStudioCue("tick");
                setSelectedTool(tile.slug);
              }}
            >
              <BadgeSeal
                symbol={tile.sealSymbol}
                shape="hex"
                tier={prog.tier}
                locked={prog.locked}
                size={64}
                fx={prog.tier === 4 ? "molten" : "none"}
              />
              <div className="hw-ss__tool-text">
                <h2 className="hw-ss__tool-name">{tile.name}</h2>
                <div className="hw-ss__tool-meta">
                  {prog.tierName} · {cnt} / {tile.goalCount}
                </div>
              </div>
              <div className="hw-ss__mini-bar">
                <div className="hw-ss__mini-fill" style={{ width: `${prog.pct}%` }} />
              </div>
            </button>
          );
        })}
      </div>
    </section>
  );
}

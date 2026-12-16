import { useMemo, useState } from "react";
import {
  CRUCIBLE_PRESSURES,
  CUT_ROOM_PASSAGES,
  DISTILLER_AXES,
  REMIX_CONSTRAINTS,
  dealFourTerms,
  type CutRoomPassage,
  type RemixConstraint,
} from "./lexicon";
import { FlowSprintCanvas, type SprintResult } from "./FlowSprintCanvas";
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
}

type ActivitySlug =
  | "piece_distiller"
  | "remix_room"
  | "character_crucible"
  | "cut_room"
  | "epistolary_desk"
  | "flow_sprint";

interface ActivityTileDef {
  slug: ActivitySlug;
  name: string;
  tag: string;
}

const TILES: ActivityTileDef[] = [
  { slug: "piece_distiller", name: "Word Match", tag: "Quick Pick" },
  { slug: "remix_room", name: "Scene Remix", tag: "Style Twist" },
  { slug: "character_crucible", name: "Tough Spot", tag: "Character Test" },
  { slug: "cut_room", name: "Tighten Up", tag: "Word Limit" },
  { slug: "epistolary_desk", name: "Back & Forth", tag: "Dialogue Chat" },
  { slug: "flow_sprint", name: "Writing Sprint", tag: "Timed Draft" },
];

function ActivityIcon({ slug }: { slug: ActivitySlug }) {
  switch (slug) {
    case "piece_distiller":
      // Stacked flash cards with a spark emblem
      return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <rect x="3" y="6" width="13" height="15" rx="2.5" />
          <path d="M8 6V4.5A2.5 2.5 0 0 1 10.5 2h8A2.5 2.5 0 0 1 21 4.5v12a2.5 2.5 0 0 1-2.5 2.5H16" />
          <path d="M9.5 10.5 11 13.5 9.5 16.5 8 13.5Z" fill="currentColor" fillOpacity="0.22" />
        </svg>
      );
    case "remix_room":
      // Overlapping twist / shuffle arrows
      return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M16 3h5v5" />
          <path d="M4 20 21 3" />
          <path d="M21 16v5h-5" />
          <path d="M15 15l6 6" />
          <path d="M4 4l5 5" />
        </svg>
      );
    case "character_crucible":
      // Forking crossroads with tension spark
      return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M12 21v-7" />
          <path d="M12 14c0-3.5-2.5-5.5-6.5-7.5" />
          <path d="M12 14c0-3.5 2.5-5.5 6.5-7.5" />
          <polyline points="8.5 5 5.5 6.5 6.5 9.8" />
          <polyline points="15.5 5 18.5 6.5 17.5 9.8" />
          <circle cx="12" cy="14" r="2" fill="currentColor" fillOpacity="0.25" />
        </svg>
      );
    case "cut_room":
      // Crisp shears trimming a line
      return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <circle cx="6.5" cy="6.5" r="2.75" />
          <circle cx="6.5" cy="17.5" r="2.75" />
          <line x1="20" y1="4.5" x2="8.6" y2="15.4" />
          <line x1="14.5" y1="14.5" x2="20" y2="19.5" />
          <line x1="8.6" y1="8.6" x2="12.2" y2="12.2" />
        </svg>
      );
    case "epistolary_desk":
      // Dual overlapping dialogue chat bubbles
      return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h7A2.5 2.5 0 0 1 16 5.5v4A2.5 2.5 0 0 1 13.5 12H8l-4 3V5.5Z" />
          <path d="M16 9h1.5A2.5 2.5 0 0 1 20 11.5v7.5l-3.5-2.5h-6A2.5 2.5 0 0 1 8 14v-2" fill="currentColor" fillOpacity="0.12" />
          <line x1="7.5" y1="7.5" x2="12.5" y2="7.5" />
        </svg>
      );
    case "flow_sprint":
      // Stopwatch / timed sprint dial with swift sweep
      return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <line x1="10" y1="2.5" x2="14" y2="2.5" />
          <line x1="12" y1="2.5" x2="12" y2="5.5" />
          <circle cx="12" cy="13.5" r="7.5" />
          <path d="M12 13.5 15.8 9.7" />
          <circle cx="12" cy="13.5" r="1.4" fill="currentColor" />
          <path d="M18.2 6.8 19.6 5.4" />
        </svg>
      );
  }
}

function randomItem<T>(arr: T[], exclude?: T): T {
  const pool = exclude && arr.length > 1 ? arr.filter((x) => x !== exclude) : arr;
  return pool[Math.floor(Math.random() * pool.length)];
}

function countWords(text: string): number {
  const t = text.trim();
  return t ? t.split(/\s+/).length : 0;
}

export function SoloStudioApp({ boot }: { boot: SoloStudioBootstrap }) {
  const [savedCount, setSavedCount] = useState(boot.savedCount);
  const [toast, setToast] = useState("");
  const [selectedStoryId, setSelectedStoryId] = useState<number>(boot.stories[0]?.id ?? 0);

  // Hub / Modal / Active Activity routing
  const [modalActivity, setModalActivity] = useState<ActivitySlug | null>(null);
  const [activeActivity, setActiveActivity] = useState<ActivitySlug | null>(null);

  // 1. Piece Distiller state
  const components = useMemo<StudioComponent[]>(() => {
    if (boot.components.length > 0) return boot.components;
    return [
      {
        id: 0,
        storyId: boot.stories[0]?.id ?? 0,
        storyTitle: boot.stories[0]?.title ?? "Draft Story",
        type: "Character",
        name: "Protagonist",
        summary: "Add characters or places in Story Manager Index to pull them directly into this deck.",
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

  // 2. Remix Room state (randomly rolled & locked!)
  const [remixRule, setRemixRule] = useState<RemixConstraint>(() => randomItem(REMIX_CONSTRAINTS));
  const [remixRerolled, setRemixRerolled] = useState(false);
  const [remixDraft, setRemixDraft] = useState("");

  // 3. Character Crucible state (randomly rolled pressure!)
  const [crucibleCard, setCrucibleCard] = useState(() => randomItem(CRUCIBLE_PRESSURES));
  const [crucibleRerolled, setCrucibleRerolled] = useState(false);
  const [crucibleDraft, setCrucibleDraft] = useState("");

  // 4. The Cut Room state
  const [cutPassage, setCutPassage] = useState<CutRoomPassage>(() => randomItem(CUT_ROOM_PASSAGES));
  const [cutDraft, setCutDraft] = useState(cutPassage.text);

  // 5. Epistolary Desk live chat state
  const [speakerA, setSpeakerA] = useState("Speaker A");
  const [speakerB, setSpeakerB] = useState("Speaker B");
  const [activeSpeaker, setActiveSpeaker] = useState<"A" | "B">("A");
  const [chatInput, setChatInput] = useState("");
  const [messages, setMessages] = useState<Array<{ speaker: "A" | "B"; name: string; text: string }>>([]);

  // 6. Flow Sprint state
  const [sprintMinutes, setSprintMinutes] = useState(5);
  const [sprintForwardOnly, setSprintForwardOnly] = useState(false);
  const [sprintSummary, setSprintSummary] = useState<SprintResult | null>(null);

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
      const json = (await res.json()) as { success?: boolean; data?: { output_id?: number; xp_granted?: number } };
      if (!json.success || !json.data) {
        notify("Could not save output.");
        return;
      }
      setSavedCount((c) => c + 1);
      const outId = Number(json.data.output_id ?? 0);
      if (exportTarget && outId > 0 && selectedStoryId > 0) {
        const efd = new FormData();
        efd.append("action", "hw_studio_activity_export");
        efd.append("output_id", String(outId));
        efd.append("story_id", String(selectedStoryId));
        efd.append("target", exportTarget);
        efd.append("nonce", boot.nonce);
        await fetch(boot.ajaxUrl, { method: "POST", credentials: "same-origin", body: efd });
        notify(exportTarget === "chapter" ? "Exported as draft chapter." : "Saved to Story Manager.");
      } else {
        const xp = Number(json.data.xp_granted ?? 0);
        notify(xp > 0 ? `Saved to archive · +${xp} XP` : "Saved to archive.");
      }
    } catch {
      notify("Save failed.");
    }
  }

  function openModal(slug: ActivitySlug) {
    if (slug === "remix_room") {
      setRemixRule(randomItem(REMIX_CONSTRAINTS));
      setRemixRerolled(false);
      setRemixDraft("");
    } else if (slug === "character_crucible") {
      setCrucibleCard(randomItem(CRUCIBLE_PRESSURES));
      setCrucibleRerolled(false);
      setCrucibleDraft("");
    } else if (slug === "cut_room") {
      const p = randomItem(CUT_ROOM_PASSAGES);
      setCutPassage(p);
      setCutDraft(p.text);
    } else if (slug === "epistolary_desk") {
      const chars = components.filter((c) => c.type.toLowerCase().includes("char"));
      setSpeakerA(chars[0]?.name ?? "Mara");
      setSpeakerB(chars[1]?.name ?? "Julian");
      setActiveSpeaker("A");
      setMessages([]);
      setChatInput("");
    } else if (slug === "piece_distiller") {
      setDistilled([]);
      setAxisIndex(0);
      setDistillEnded(false);
      setCurrentOptions(dealFourTerms(DISTILLER_AXES[0], new Set()));
    } else if (slug === "flow_sprint") {
      setSprintSummary(null);
    }
    setModalActivity(slug);
  }

  function launchActivity(slug: ActivitySlug) {
    setModalActivity(null);
    setActiveActivity(slug);
  }

  /* ============================================================
     1. PIECE DISTILLER — TOP COMPONENT CARD + 4 BOTTOM OPTIONS + END PAGE
  ============================================================ */
  if (activeActivity === "piece_distiller") {
    const comp = components[compIndex % components.length];
    const axis = DISTILLER_AXES[axisIndex % DISTILLER_AXES.length];
    const usedSet = new Set(distilled.map((d) => d.term));

    const pickTerm = (term: string) => {
      const nextDistilled = [...distilled, { axis: axis.axis, term }];
      const nextAxisIdx = (axisIndex + 1) % DISTILLER_AXES.length;
      const nextUsed = new Set(nextDistilled.map((d) => d.term));
      setDistilled(nextDistilled);
      setAxisIndex(nextAxisIdx);
      setCurrentOptions(dealFourTerms(DISTILLER_AXES[nextAxisIdx], nextUsed));
    };

    const dealFreshFour = () => {
      setCurrentOptions(dealFourTerms(axis, usedSet));
    };

    const skipAxis = () => {
      const nextIdx = (axisIndex + 1) % DISTILLER_AXES.length;
      setAxisIndex(nextIdx);
      setCurrentOptions(dealFourTerms(DISTILLER_AXES[nextIdx], usedSet));
    };

    const switchComponent = () => {
      setCompIndex((i) => (i + 1) % components.length);
      setDistilled([]);
      setAxisIndex(0);
      setDistillEnded(false);
      setCurrentOptions(dealFourTerms(DISTILLER_AXES[0], new Set()));
    };

    if (distillEnded) {
      return (
        <section className="hw-ss" aria-label="Piece Distiller Summary">
          <div className="hw-ss-distill">
            <div className="hw-ss-stage__bar">
              <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
                ← Solo Studio
              </button>
              <div style={{ display: "flex", gap: "10px", alignItems: "center" }}>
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
                      { component: comp.name, type: comp.type, traits: distilled },
                      selectedStoryId > 0 ? "note" : undefined,
                    )
                  }
                >
                  Save Terms to {comp.name} →
                </button>
              </div>
            </div>

            <div className="hw-ss__well" style={{ display: "grid", gap: "22px" }}>
              <div className="hw-ss__slab" style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: "18px" }}>
                <div>
                  <span className="hw-ss__tile-tag">{comp.type} · {comp.storyTitle}</span>
                  <h2 className="hw-ss-distill__comp-name" style={{ marginTop: "10px" }}>{comp.name}</h2>
                </div>
                <div style={{ textAlign: "right" }}>
                  <div className="hw-ss-sprint__end-val">{distilled.length}</div>
                  <div className="hw-ss-sprint__end-lbl">Associated Terms</div>
                </div>
              </div>

              {distilled.length > 0 ? (
                <div className="hw-ss-distill__summary-grid">
                  {distilled.map((item, i) => (
                    <div key={`${item.axis}-${item.term}-${i}`} className="hw-ss-distill__summary-card">
                      <span className="hw-ss-distill__summary-axis">{item.axis}</span>
                      <span className="hw-ss-distill__summary-term">{item.term}</span>
                    </div>
                  ))}
                </div>
              ) : (
                <div className="hw-ss__slab" style={{ textAlign: "center", color: "var(--muted)" }}>
                  No terms selected yet.
                </div>
              )}

              <div className="hw-ss__topbar">
                <button type="button" className="hw-ss__btn-clay" onClick={switchComponent}>
                  Pick Another Item
                </button>
                {boot.stories.length > 0 && (
                  <select
                    className="hw-ss__select"
                    value={selectedStoryId}
                    onChange={(e) => setSelectedStoryId(Number(e.target.value))}
                    aria-label="Target story"
                  >
                    {boot.stories.map((s) => (
                      <option key={s.id} value={s.id}>{s.title}</option>
                    ))}
                  </select>
                )}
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
              <button type="button" className="hw-ss__btn-pri" onClick={() => setDistillEnded(true)}>
                Finish &amp; Review
              </button>
            </div>
          </div>

          {/* Component Card ON TOP */}
          <div className="hw-ss__well">
            <div className="hw-ss__slab hw-ss-distill__comp">
              <div className="hw-ss-distill__comp-bar">
                <span className="hw-ss__tile-tag">{comp.type}</span>
                <span style={{ color: "var(--muted)", fontSize: "0.84rem", fontWeight: 600 }}>{comp.storyTitle}</span>
                {components.length > 1 && (
                  <button type="button" className="hw-ss__btn-clay" onClick={switchComponent}>
                    Switch Component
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

          {/* 4 Smaller Procedural Options ON BOTTOM */}
          <div style={{ display: "grid", gap: "14px" }}>
            <div className="hw-ss-distill__axis-head">
              <h3 className="hw-ss-distill__axis-title">{axis.axis}</h3>
              <div style={{ display: "flex", gap: "10px" }}>
                <button type="button" className="hw-ss__btn-clay" onClick={skipAxis}>Skip Category</button>
                <button type="button" className="hw-ss__btn-clay" onClick={dealFreshFour}>New Words ↻</button>
              </div>
            </div>
            <div className="hw-ss__well">
              <div className="hw-ss-distill__options">
                {currentOptions.map((word) => (
                  <button
                    key={word}
                    type="button"
                    className="hw-ss-distill__opt"
                    onClick={() => pickTerm(word)}
                  >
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
     2. REMIX ROOM — ENFORCED LOCKED CONSTRAINT + FULL MANUSCRIPT STAGE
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
                Save Scene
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
              placeholder="Write your passage under the locked rule above…"
              spellCheck
            />
          </div>
        </div>
      </section>
    );
  }

  /* ============================================================
     3. CHARACTER CRUCIBLE — LOCKED RANDOM PRESSURE + FULL MANUSCRIPT STAGE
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
                    `Crucible — ${crucibleCard.id}`,
                    { prompt: crucibleCard.title, constraint: crucibleCard.constraint, text: crucibleDraft },
                    selectedStoryId > 0 ? "note" : undefined,
                  )
                }
              >
                Save Scene
              </button>
            </div>
          </div>

          <div className="hw-ss-stage__rule-banner">
            <div>
              <div className="hw-ss-stage__rule-text">{crucibleCard.title}</div>
              <div style={{ marginTop: "6px", color: "var(--clink)", fontSize: "0.86rem", fontWeight: 600 }}>
                {crucibleCard.constraint}
              </div>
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
     4. THE CUT ROOM — ENFORCED WORD-CEILING RAZOR + FULL MANUSCRIPT STAGE
  ============================================================ */
  if (activeActivity === "cut_room") {
    const wc = countWords(cutDraft);
    const underTarget = wc > 0 && wc <= cutPassage.targetWords;
    return (
      <section className="hw-ss" aria-label="Tighten Up">
        <div className="hw-ss-stage">
          <div className="hw-ss-stage__bar">
            <button type="button" className="hw-ss__btn-clay" onClick={() => setActiveActivity(null)}>
              ← Solo Studio
            </button>
            <div className="hw-ss__hud">
              <span><b>{wc}</b> / ≤ {cutPassage.targetWords} words</span>
              {toast && <span className="hw-ss__toast">{toast}</span>}
              <button
                type="button"
                className="hw-ss__btn-pri"
                disabled={!underTarget}
                onClick={() =>
                  void saveOutput(
                    "cut_room",
                    `Cut Room — ${cutPassage.title}`,
                    { target: cutPassage.targetWords, finalWords: wc, text: cutDraft },
                    selectedStoryId > 0 ? "chapter" : undefined,
                  )
                }
              >
                Save Trim
              </button>
            </div>
          </div>

          <div className="hw-ss-stage__rule-banner">
            <div className="hw-ss-stage__rule-text">{cutPassage.title}</div>
            <div className={`hw-ss-stage__status ${underTarget ? "is-ok" : ""}`}>
              {underTarget
                ? `✓ Trimmed to ${wc} words`
                : `Cut ${Math.max(0, wc - cutPassage.targetWords)} more words to hit the limit`}
            </div>
          </div>

          <div className="hw-ss-stage__manuscript">
            <textarea
              className="hw-ss-stage__editor"
              value={cutDraft}
              onChange={(e) => setCutDraft(e.target.value)}
              spellCheck
            />
          </div>
        </div>
      </section>
    );
  }

  /* ============================================================
     5. EPISTOLARY DESK — LIVE TWO-SPEAKER CHAT INTERFACE
  ============================================================ */
  if (activeActivity === "epistolary_desk") {
    const sendMsg = () => {
      const clean = chatInput.trim();
      if (!clean) return;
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
              <span><b>{messages.length}</b> messages</span>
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
                Export to Story
              </button>
            </div>
          </div>

          <div className="hw-ss-chat__stream">
            {messages.length === 0 ? (
              <div style={{ margin: "auto", color: "var(--faint)", fontFamily: "var(--acc)", fontSize: "1.05rem" }}>
                Send the first line below to begin the exchange between {speakerA} and {speakerB}.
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
              <button
                type="button"
                className={activeSpeaker === "A" ? "is-active" : ""}
                onClick={() => setActiveSpeaker("A")}
              >
                {speakerA}
              </button>
              <button
                type="button"
                className={activeSpeaker === "B" ? "is-active" : ""}
                onClick={() => setActiveSpeaker("B")}
              >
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
     6. FLOW SPRINT — LIVE KINETIC CANVAS + END SCREEN WPM GRAPH
  ============================================================ */
  if (activeActivity === "flow_sprint") {
    if (sprintSummary) {
      const samples = sprintSummary.wpmSamples.length >= 2
        ? sprintSummary.wpmSamples
        : [{ sec: 0, wpm: 0 }, { sec: Math.max(1, sprintSummary.durationSeconds), wpm: sprintSummary.avgWpm }];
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
              <div style={{ display: "flex", gap: "10px", alignItems: "center" }}>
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
                      { ...sprintSummary },
                      selectedStoryId > 0 ? "chapter" : undefined,
                    )
                  }
                >
                  Save as Draft Chapter →
                </button>
              </div>
            </div>

            <div className="hw-ss__well" style={{ display: "grid", gap: "22px" }}>
              <h2 className="hw-ss__modal-title" style={{ textAlign: "left" }}>{sprintSummary.title}</h2>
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

              <div className="hw-ss__slab" style={{ display: "grid", gap: "14px" }}>
                <div className="hw-ss__topbar">
                  <h3 className="hw-ss-distill__axis-title" style={{ fontSize: "1.45rem" }}>Typing Speed Over Time</h3>
                  <span style={{ color: "var(--muted)", fontSize: "0.8rem", fontWeight: 600 }}>
                    Peak {sprintSummary.peakWpm} WPM
                  </span>
                </div>
                <div className="hw-ss__well">
                  <svg className="hw-ss-sprint__graph-svg" viewBox="0 0 900 220">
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
          setSprintSummary(result);
          void saveOutput("flow_sprint", result.title, { ...result });
        }}
      />
    );
  }

  /* ============================================================
     DEFAULT: 6-TILE SOLO STUDIO ARCADE + START MODALS
  ============================================================ */
  return (
    <section className="hw-ss" aria-label="Solo Studio">
      <div className="hw-ss__topbar">
        <div className="hw-ss__hud">
          <span>Saved Outputs <b>{savedCount}</b></span>
        </div>
        {boot.stories.length > 0 && (
          <select
            className="hw-ss__select"
            value={selectedStoryId}
            onChange={(e) => setSelectedStoryId(Number(e.target.value))}
            aria-label="Export story"
          >
            {boot.stories.map((s) => (
              <option key={s.id} value={s.id}>{s.title}</option>
            ))}
          </select>
        )}
      </div>

      <div className="hw-ss__well">
        <div className="hw-ss__grid">
          {TILES.map((tile) => (
            <div
              key={tile.slug}
              className="hw-ss__tile"
              role="button"
              tabIndex={0}
              onClick={() => openModal(tile.slug)}
              onKeyDown={(e) => {
                if (e.key === "Enter" || e.key === " ") {
                  e.preventDefault();
                  openModal(tile.slug);
                }
              }}
            >
              <div className="hw-ss__tile-top">
                <span className="hw-ss__tile-icon" aria-hidden="true">
                  <ActivityIcon slug={tile.slug} />
                </span>
                <span className="hw-ss__tile-tag">{tile.tag}</span>
              </div>
              <h3 className="hw-ss__tile-title">{tile.name}</h3>
              <span className="hw-ss__btn-clay">Start</span>
            </div>
          ))}
        </div>
      </div>

      {/* Activity Start Modals */}
      {modalActivity && (
        <div className="hw-ss__backdrop" onClick={() => setModalActivity(null)}>
          <div
            className="hw-ss__modal"
            role="dialog"
            aria-modal="true"
            onClick={(e) => e.stopPropagation()}
          >
            <h2 className="hw-ss__modal-title">
              {TILES.find((t) => t.slug === modalActivity)?.name}
            </h2>

            {modalActivity === "remix_room" && (
              <div className="hw-ss__locked-box">
                <span className="hw-ss__locked-kicker">Your Twist · Locked</span>
                <span className="hw-ss__locked-rule">{remixRule.title}</span>
              </div>
            )}

            {modalActivity === "character_crucible" && (
              <div className="hw-ss__locked-box">
                <span className="hw-ss__locked-kicker">The Situation · Locked</span>
                <span className="hw-ss__locked-rule">{crucibleCard.title}</span>
              </div>
            )}

            {modalActivity === "cut_room" && (
              <div className="hw-ss__locked-box">
                <span className="hw-ss__locked-kicker">Word Limit · ≤ {cutPassage.targetWords} Words</span>
                <span className="hw-ss__locked-rule">{cutPassage.title}</span>
              </div>
            )}

            {modalActivity === "piece_distiller" && (
              <div className="hw-ss__locked-box">
                <span className="hw-ss__locked-kicker">Selected Story Item</span>
                <span className="hw-ss__locked-rule">{components[compIndex % components.length]?.name}</span>
              </div>
            )}

            {modalActivity === "epistolary_desk" && (
              <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: "12px" }}>
                <input
                  type="text"
                  className="hw-ss-chat__input"
                  value={speakerA}
                  onChange={(e) => setSpeakerA(e.target.value)}
                  aria-label="First speaker"
                />
                <input
                  type="text"
                  className="hw-ss-chat__input"
                  value={speakerB}
                  onChange={(e) => setSpeakerB(e.target.value)}
                  aria-label="Second speaker"
                />
              </div>
            )}

            {modalActivity === "flow_sprint" && (
              <div style={{ display: "grid", gap: "14px" }}>
                <div className="hw-ss__chip-row">
                  {[3, 5, 10, 15].map((m) => (
                    <button
                      key={m}
                      type="button"
                      className={`hw-ss__chip ${sprintMinutes === m ? "is-active" : ""}`}
                      onClick={() => setSprintMinutes(m)}
                    >
                      {m} min
                    </button>
                  ))}
                </div>
                <label style={{ display: "inline-flex", alignItems: "center", justifyContent: "center", gap: "8px", color: "var(--muted)", cursor: "pointer" }}>
                  <input
                    type="checkbox"
                    checked={sprintForwardOnly}
                    onChange={(e) => setSprintForwardOnly(e.target.checked)}
                  />
                  <span>Forward-Only (no backspace)</span>
                </label>
              </div>
            )}

            <div className="hw-ss__modal-actions">
              <button type="button" className="hw-ss__btn-clay" onClick={() => setModalActivity(null)}>
                Cancel
              </button>
              {modalActivity === "remix_room" && !remixRerolled && (
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    setRemixRule((prev) => randomItem(REMIX_CONSTRAINTS, prev));
                    setRemixRerolled(true);
                  }}
                >
                  Reroll Once
                </button>
              )}
              {modalActivity === "character_crucible" && !crucibleRerolled && (
                <button
                  type="button"
                  className="hw-ss__btn-clay"
                  onClick={() => {
                    setCrucibleCard((prev) => randomItem(CRUCIBLE_PRESSURES, prev));
                    setCrucibleRerolled(true);
                  }}
                >
                  Reroll Once
                </button>
              )}
              <button type="button" className="hw-ss__btn-pri" onClick={() => launchActivity(modalActivity)}>
                Begin →
              </button>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}

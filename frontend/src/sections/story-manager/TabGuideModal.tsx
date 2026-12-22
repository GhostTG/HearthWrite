import { useCallback, useEffect, useState } from "react";
import type { DeskMode } from "./types";
import "./tab-guide-modal.css";

type AnchoredTip = {
  title: string;
  body: string;
  /** Comma-separated fallback CSS selectors for the live UI control to highlight. */
  selector: string;
};

const TAB_TIPS: Record<DeskMode, AnchoredTip[]> = {
  overview: [
    {
      title: "Story details & readiness",
      body: "Manage your cover, synopsis, content rating, and publishing checklist from this workspace.",
      selector: ".hw-sm-paper2-col",
    },
    {
      title: "Manuscript rail",
      body: "Add chapters, inspect drafts, and jump directly into writing from the left rail.",
      selector: ".hw-sm-rail",
    },
    {
      title: "Workspace tabs & help",
      body: "Switch between Write, Outline, Timeline, Map, and Pieces here—click ? anytime to replay numbered tips.",
      selector: ".hw-sm-topbar",
    },
  ],
  write: [
    {
      title: "Document formatting toolbar",
      body: "Use headings, alignment, indents, highlights, strikethrough, quotes, scene breaks, and literary punctuation (em-dash, ellipsis, guillemets).",
      selector: ".hw-sm-format-track",
    },
    {
      title: "Page typography (Aa)",
      body: "Open Aa to adjust font family, text size, line spacing, and book-style paragraph indents.",
      selector: ".hw-sm-typo-pop, .hw-sm-format-track",
    },
    {
      title: "Live @ story mentions",
      body: "Type @ in your prose or click here to link characters, locations, and lore directly into the chapter.",
      selector: ".hw-sm-format-mention, .hw-sm-format-track",
    },
    {
      title: "Reference & snapshots inspector",
      body: "Open Reference sheets or restore chapter Snapshots on the right without shrinking your page.",
      selector: ".hw-sm-insp, .hw-sm-inspector, .hw-sm-topbar-r",
    },
  ],
  outline: [
    {
      title: "Outline & Pacing board",
      body: "Drag chapters into volumes and arcs to restructure your manuscript. Switch to the Pacing tab to review chapter summaries and word rhythm.",
      selector: ".hw-sm-paper2-col",
    },
    {
      title: "Manuscript tree & chapter navigation",
      body: "Click any chapter in the left Manuscript tree to jump straight into writing it.",
      selector: ".hw-sm-rail",
    },
    {
      title: "Jump to any workspace",
      body: "Switch seamlessly between Outline, Write, Timeline, Map, and Pieces from the top bar.",
      selector: ".hw-sm-topbar",
    },
  ],
  timeline: [
    {
      title: "Chronology tracks (T0–T100)",
      body: "Click a lane to add a point event or duration span. Drag events across lanes or pull span handles to resize.",
      selector: ".hw-sm-tl-plot, .hw-sm-paper2-col",
    },
    {
      title: "Event details & causal links",
      body: "Anchor events to chapters and record Triggers / Follows links so Continuity Radar catches plot conflicts.",
      selector: ".hw-sm-insp, .hw-sm-inspector",
    },
    {
      title: "Split view with Map",
      body: "Click Split view in the top bar to pair Timeline and Atlas on one shared playhead.",
      selector: ".hw-sm-topbar-r, .hw-sm-topbar",
    },
  ],
  map: [
    {
      title: "Map family tree & submaps",
      body: "Organize worlds, regions, cities, and floorplans in a collapsible hierarchy on the left. Click + Submap on any map to nest a child map beneath it.",
      selector: ".hw-sm-rail",
    },
    {
      title: "Right-click or press M to place a submap",
      body: "Right-click any spot on the map canvas (or hover a spot and press M) to drop a linked portal pin and create a nested city or floorplan right there.",
      selector: ".hw-sm-paper2-col",
    },
    {
      title: "Pin, route & layer inspector",
      body: "Click any pin, route, or map element to edit its details, link a Story Piece, or open its nested submap.",
      selector: ".hw-sm-insp, .hw-sm-inspector",
    },
    {
      title: "Split view with Timeline",
      body: "Use Split view in the top bar to scrub the shared playhead and watch characters move across your map over time.",
      selector: ".hw-sm-topbar-r, .hw-sm-topbar",
    },
  ],
  pieces: [
    {
      title: "Story Pieces index",
      body: "Filter Characters, Places, Lore, and Notes or create new entries from the left rail.",
      selector: ".hw-sm-rail",
    },
    {
      title: "Finished reference sheets",
      body: "Selecting any entry opens a clean, finished sheet by default so you can read without editor clutter.",
      selector: ".hw-sm-comp-sheet, .hw-sm-paper2-col",
    },
    {
      title: "Edit sheet & link relationships",
      body: "Click Edit whenever you want to update portraits, traits, custom fields, or relationships.",
      selector: ".hw-sm-comp-top .hw-sm-btn--primary, .hw-sm-comp-sheet, .hw-sm-paper2-col",
    },
  ],
};

type BoxRect = { top: number; left: number; width: number; height: number };

function findTargetRect(selector: string): BoxRect | null {
  const parts = selector.split(",").map((s) => s.trim()).filter(Boolean);
  for (const part of parts) {
    const nodes = document.querySelectorAll(part);
    for (const node of nodes) {
      const rect = (node as HTMLElement).getBoundingClientRect();
      if (rect.width >= 20 && rect.height >= 20) {
        return {
          top: Math.max(8, rect.top),
          left: Math.max(8, rect.left),
          width: Math.min(rect.width, window.innerWidth - 16),
          height: Math.min(rect.height, window.innerHeight - 16),
        };
      }
    }
  }
  return null;
}

function computeCardPos(rect: BoxRect | null): { top: number; left: number } {
  const cardW = 340;
  const cardH = 210;
  const pad = 16;
  const vw = window.innerWidth;
  const vh = window.innerHeight;

  if (!rect) {
    return {
      top: Math.max(pad, Math.round((vh - cardH) / 2)),
      left: Math.max(pad, Math.round((vw - cardW) / 2)),
    };
  }

  // Prefer right of narrow left rails
  if (rect.left < 160 && rect.width < 360 && rect.left + rect.width + pad + cardW < vw) {
    return {
      top: Math.min(vh - cardH - pad, Math.max(pad, rect.top + 16)),
      left: rect.left + rect.width + pad,
    };
  }
  // Prefer left of right inspectors
  if (rect.left > vw * 0.55 && rect.left - pad - cardW > pad) {
    return {
      top: Math.min(vh - cardH - pad, Math.max(pad, rect.top + 16)),
      left: rect.left - pad - cardW,
    };
  }
  // Prefer below top toolbars
  if (rect.top + rect.height + pad + cardH < vh) {
    return {
      top: rect.top + rect.height + pad,
      left: Math.min(vw - cardW - pad, Math.max(pad, rect.left + Math.min(40, rect.width / 4))),
    };
  }
  // Fallback: docked cleanly inside top-right corner of large canvas regions
  return {
    top: Math.min(vh - cardH - pad, Math.max(pad, rect.top + 24)),
    left: Math.min(vw - cardW - pad, Math.max(pad, rect.left + rect.width - cardW - 24)),
  };
}

export function TabGuideModal({ mode, onClose }: { mode: DeskMode; onClose: () => void }) {
  const tips = TAB_TIPS[mode] || TAB_TIPS.write;
  const [stepState, setStepState] = useState<{ mode: DeskMode; step: number }>({ mode, step: 0 });
  const step = stepState.mode === mode ? stepState.step : 0;
  const setStep = useCallback((next: number | ((prev: number) => number)) => {
    setStepState((prev) => {
      const current = prev.mode === mode ? prev.step : 0;
      const resolved = typeof next === "function" ? next(current) : next;
      return { mode, step: resolved };
    });
  }, [mode]);
  const [rect, setRect] = useState<BoxRect | null>(null);

  const tip = tips[step] || tips[0];

  const measure = useCallback(() => {
    setRect(findTargetRect(tip.selector));
  }, [tip.selector]);

  useEffect(() => {
    const raf = window.requestAnimationFrame(measure);
    const t1 = window.setTimeout(measure, 180);
    const t2 = window.setTimeout(measure, 500);
    window.addEventListener("resize", measure);
    window.addEventListener("scroll", measure, true);
    return () => {
      window.cancelAnimationFrame(raf);
      window.clearTimeout(t1);
      window.clearTimeout(t2);
      window.removeEventListener("resize", measure);
      window.removeEventListener("scroll", measure, true);
    };
  }, [measure]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      } else if (event.key === "ArrowRight") {
        event.preventDefault();
        if (step < tips.length - 1) setStep((s) => s + 1);
        else onClose();
      } else if (event.key === "ArrowLeft" && step > 0) {
        event.preventDefault();
        setStep((s) => s - 1);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose, setStep, step, tips.length]);

  const cardPos = computeCardPos(rect);

  return (
    <div className="hw-sm-tip-layer" role="presentation">
      <div className="hw-sm-tip-scrim" onPointerDown={onClose} />

      {rect ? (
        <div
          className="hw-sm-tip-ring"
          style={{
            top: `${rect.top - 4}px`,
            left: `${rect.left - 4}px`,
            width: `${rect.width + 8}px`,
            height: `${rect.height + 8}px`,
          }}
          aria-hidden="true"
        >
          <span className="hw-sm-tip-pin">{step + 1}</span>
        </div>
      ) : null}

      <div
        className="hw-sm-tip-card"
        role="dialog"
        aria-modal="true"
        aria-label={`Tip ${step + 1} of ${tips.length}: ${tip.title}`}
        style={{ top: `${cardPos.top}px`, left: `${cardPos.left}px` }}
      >
        <header className="hw-sm-tip-head">
          <div className="hw-sm-tip-badge-row">
            <span className="hw-sm-tip-num">{step + 1}</span>
            <span className="hw-sm-tip-of">
              Tip {step + 1} of {tips.length}
            </span>
          </div>
          <button
            type="button"
            className="hw-sm-tip-close"
            aria-label="Close tips"
            onClick={onClose}
          >
            ×
          </button>
        </header>

        <h3 className="hw-sm-tip-title">{tip.title}</h3>
        <p className="hw-sm-tip-body">{tip.body}</p>

        <footer className="hw-sm-tip-foot">
          <div className="hw-sm-tip-dots" role="tablist" aria-label="Tips">
            {tips.map((t, idx) => (
              <button
                key={t.title}
                type="button"
                role="tab"
                aria-selected={idx === step}
                aria-label={`Tip ${idx + 1}: ${t.title}`}
                className={`hw-sm-tip-dot${idx === step ? " is-on" : ""}`}
                onClick={() => setStep(idx)}
              >
                {idx + 1}
              </button>
            ))}
          </div>

          <div className="hw-sm-tip-actions">
            {step > 0 ? (
              <button type="button" className="hw-sm-btn" onClick={() => setStep((s) => s - 1)}>
                Back
              </button>
            ) : null}
            {step < tips.length - 1 ? (
              <button
                type="button"
                className="hw-sm-btn hw-sm-btn--primary"
                onClick={() => setStep((s) => s + 1)}
              >
                Next
              </button>
            ) : (
              <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onClose}>
                Done
              </button>
            )}
          </div>
        </footer>
      </div>
    </div>
  );
}

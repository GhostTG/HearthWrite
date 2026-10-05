import { useEffect, useState } from "react";

const COACH_KEY = "hw-sm-coach-dismissed-v1";

const TIPS = [
  {
    title: "Overview",
    body: "Opening a story lands on Overview — cover, synopsis, publishing, and the full structure before you write.",
  },
  {
    title: "Structure",
    body: "Drag the grip to reorder chapters. Click a title to write. Click the date (or Unscheduled) to set a release.",
  },
  {
    title: "Write",
    body: "The page is a calm paper sheet. Autosave is quiet; notes open from the paper edge.",
  },
  {
    title: "Timeline",
    body: "Place story beats on a centered axis — above or below. Points mark a moment; spans mark a stretch.",
  },
  {
    title: "Records",
    body: "Characters, places, threads, and world notes live here, separate from the manuscript.",
  },
] as const;

export function SmCoach() {
  const [open, setOpen] = useState(false);
  const [step, setStep] = useState(0);

  useEffect(() => {
    try {
      if (window.localStorage.getItem(COACH_KEY) === "1") return;
    } catch {
      return;
    }
    setOpen(true);
  }, []);

  function dismiss() {
    try {
      window.localStorage.setItem(COACH_KEY, "1");
    } catch {
      /* private mode */
    }
    setOpen(false);
  }

  if (!open) return null;
  const tip = TIPS[step];
  const last = step >= TIPS.length - 1;

  return (
    <div className="hw-sm-coach" role="dialog" aria-label="Story Manager tips" aria-modal="false">
      <div className="hw-sm-coach-card">
        <p className="hw-sm-coach-kicker">
          Tip {step + 1} of {TIPS.length}
        </p>
        <h3>{tip.title}</h3>
        <p>{tip.body}</p>
        <div className="hw-sm-coach-actions">
          <button type="button" className="hw-sm-textbtn" onClick={dismiss}>
            Skip tips
          </button>
          {last ? (
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={dismiss}>
              Got it
            </button>
          ) : (
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setStep((n) => n + 1)}>
              Next
            </button>
          )}
        </div>
      </div>
    </div>
  );
}

type SelectionCaptureProps = {
  selection: { text: string; top: number; left: number };
  linkOpen: boolean;
  href: string;
  onHrefChange: (next: string) => void;
  onCapture: (name: string, type: "character" | "location") => void;
  onSetLink: () => void;
  onApplyLink: (address: string) => void;
};

export function SelectionCapturePopover({
  selection,
  linkOpen,
  href,
  onHrefChange,
  onCapture,
  onSetLink,
  onApplyLink,
}: SelectionCaptureProps) {
  return (
    <div className="pop anchor" role="dialog" aria-label="Add to Index" style={{ top: selection.top, left: selection.left }}>
      <h3>Add to Index</h3>
      <div className="row">
        <button type="button" className="btn" onMouseDown={(event) => event.preventDefault()} onClick={() => onCapture(selection.text, "character")}>Character</button>
        <button type="button" className="btn" onMouseDown={(event) => event.preventDefault()} onClick={() => onCapture(selection.text, "location")}>Place</button>
        <button type="button" className="btn" onMouseDown={(event) => event.preventDefault()} onClick={onSetLink}>Link</button>
      </div>
      {linkOpen ? (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            onApplyLink(href);
          }}
        >
          <label className="field">
            <span>Address</span>
            <input aria-label="Link address" value={href} onChange={(event) => onHrefChange(event.target.value)} />
          </label>
          <button type="submit" className="btn">Apply</button>
        </form>
      ) : null}
    </div>
  );
}

type ChapterEditorFooterProps = {
  zen: boolean;
  words: number;
  wordGoal: number;
  sessionDelta: number;
  ringCircumference: number;
  ringOffset: number;
  editingGoal: boolean;
  goalInput: string;
  onGoalInputChange: (next: string) => void;
  onOpenGoal: (toggle?: boolean) => void;
  onCloseGoal: () => void;
  onSaveGoal: (raw: string) => void;
  typewriter: boolean;
  saveLabel: string;
  linkOpen: boolean;
  hasSelection: boolean;
  href: string;
  onHrefChange: (next: string) => void;
  onApplyLink: (address: string) => void;
  published: boolean;
  onPreview: () => void;
  onPublish: () => void;
};

export function ChapterEditorFooter({
  zen,
  words,
  wordGoal,
  sessionDelta,
  ringCircumference,
  ringOffset,
  editingGoal,
  goalInput,
  onGoalInputChange,
  onOpenGoal,
  onCloseGoal,
  onSaveGoal,
  typewriter,
  saveLabel,
  linkOpen,
  hasSelection,
  href,
  onHrefChange,
  onApplyLink,
  published,
  onPreview,
  onPublish,
}: ChapterEditorFooterProps) {
  if (zen) {
    return (
      <div className="hw-sm-focus-dock" role="status" aria-label="Writing progress">
        <button
          type="button"
          className="hw-sm-goal-chip"
          onClick={() => onOpenGoal(true)}
        >
          <svg className={`hw-sm-goal-ring${wordGoal > 0 && words >= wordGoal ? " is-met" : ""}`} viewBox="0 0 24 24" aria-hidden="true">
            <circle className="track" cx="12" cy="12" r="9" />
            <circle className="fill" cx="12" cy="12" r="9" strokeDasharray={ringCircumference} strokeDashoffset={ringOffset} transform="rotate(-90 12 12)" />
          </svg>
          <span className="hw-sm-goal-nums">
            <strong>{words.toLocaleString()}</strong>
            {wordGoal > 0 ? <span>/ {wordGoal.toLocaleString()}</span> : <span>words</span>}
            {sessionDelta > 0 ? <em className="hw-sm-session-delta">+{sessionDelta.toLocaleString()} session</em> : null}
          </span>
        </button>
        {editingGoal ? (
          <form className="hw-sm-goal-pop" onSubmit={(event) => { event.preventDefault(); onSaveGoal(goalInput); }}>
            <input type="number" min={0} max={200000} step={100} aria-label="Chapter word target" placeholder="Target" value={goalInput} autoFocus onChange={(e) => onGoalInputChange(e.target.value)} />
            <button type="submit" className="hw-sm-btn">Set</button>
          </form>
        ) : (
          <>
            <span className="hw-sm-focus-dock-div" aria-hidden="true" />
            <span>{Math.ceil(words / 250)} min read</span>
            {typewriter ? <><span className="hw-sm-focus-dock-div" aria-hidden="true" /><span style={{ color: "var(--clink)" }}>Typewriter</span></> : null}
          </>
        )}
      </div>
    );
  }

  return (
    <div className="hw-sm-page-foot">
      <div className="hw-sm-page-stats">
        <span className="hw-sm-goal-wrap">
          {editingGoal ? (
            <form
              className="hw-sm-goal-pop"
              onSubmit={(event) => {
                event.preventDefault();
                onSaveGoal(goalInput);
              }}
            >
              <input
                type="number"
                min={0}
                max={200000}
                step={100}
                aria-label="Chapter word target"
                placeholder="Target"
                value={goalInput}
                autoFocus
                onChange={(event) => onGoalInputChange(event.target.value)}
              />
              <button type="submit" className="hw-sm-btn">Set</button>
              <button type="button" className="hw-sm-btn" onClick={onCloseGoal}>Cancel</button>
            </form>
          ) : (
            <button
              type="button"
              className="hw-sm-goal-chip"
              onClick={() => onOpenGoal(false)}
            >
              <svg className={`hw-sm-goal-ring${wordGoal > 0 && words >= wordGoal ? " is-met" : ""}`} viewBox="0 0 24 24" aria-hidden="true">
                <circle className="track" cx="12" cy="12" r="9" />
                <circle className="fill" cx="12" cy="12" r="9" strokeDasharray={ringCircumference} strokeDashoffset={ringOffset} transform="rotate(-90 12 12)" />
              </svg>
              <span className="hw-sm-goal-nums">
                <strong>{words.toLocaleString()}</strong>
                {wordGoal > 0 ? <span>/ {wordGoal.toLocaleString()}</span> : <span>{words === 1 ? "word" : "words"}</span>}
                {sessionDelta > 0 ? <em className="hw-sm-session-delta">+{sessionDelta.toLocaleString()} session</em> : null}
              </span>
            </button>
          )}
        </span>
        <span>{Math.ceil(words / 250)} min read</span>
        <span role="status">{saveLabel}</span>
      </div>
      <div className="hw-sm-page-actions">
        {linkOpen && !hasSelection ? (
          <form
            className="hw-sm-inline"
            onSubmit={(event) => {
              event.preventDefault();
              onApplyLink(href);
            }}
          >
            <input aria-label="Link address" value={href} onChange={(event) => onHrefChange(event.target.value)} />
            <button type="submit" className="hw-sm-btn">Apply</button>
          </form>
        ) : null}
        <button type="button" className="hw-sm-btn" onClick={onPreview}>Preview</button>
        {published ? null : (
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onPublish}>Publish</button>
        )}
      </div>
    </div>
  );
}

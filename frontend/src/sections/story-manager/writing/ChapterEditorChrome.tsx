import type { Editor } from "@tiptap/react";

type SelectionCaptureProps = {
  editor?: Editor | null;
  selection: { text: string; top: number; left: number };
  linkOpen: boolean;
  href: string;
  onHrefChange: (next: string) => void;
  onCapture: (name: string, type: "character" | "location") => void;
  onSetLink: () => void;
  onApplyLink: (address: string) => void;
};

export function SelectionCapturePopover({
  editor,
  selection,
  linkOpen,
  href,
  onHrefChange,
  onCapture,
  onSetLink,
  onApplyLink,
}: SelectionCaptureProps) {
  const keepSel = (event: React.MouseEvent) => event.preventDefault();
  return (
    <div className="hw-sm-sel-bubble" role="toolbar" aria-label="Quick formatting" style={{ top: selection.top, left: selection.left }}>
      <div className="hw-sm-sel-row">
        {editor ? (
          <>
            <button
              type="button"
              className={`hw-sm-sel-btn${editor.isActive("bold") ? " is-on" : ""}`}
              aria-label="Bold"
              aria-pressed={editor.isActive("bold")}
              onMouseDown={keepSel}
              onClick={() => editor.chain().focus().toggleBold().run()}
            >
              <strong>B</strong>
            </button>
            <button
              type="button"
              className={`hw-sm-sel-btn${editor.isActive("italic") ? " is-on" : ""}`}
              aria-label="Italic"
              aria-pressed={editor.isActive("italic")}
              onMouseDown={keepSel}
              onClick={() => editor.chain().focus().toggleItalic().run()}
            >
              <em>I</em>
            </button>
            <button
              type="button"
              className={`hw-sm-sel-btn${editor.isActive("underline") ? " is-on" : ""}`}
              aria-label="Underline"
              aria-pressed={editor.isActive("underline")}
              onMouseDown={keepSel}
              onClick={() => editor.chain().focus().toggleUnderline().run()}
            >
              <span style={{ textDecoration: "underline" }}>U</span>
            </button>
            <button
              type="button"
              className={`hw-sm-sel-btn${editor.isActive("strike") ? " is-on" : ""}`}
              aria-label="Strikethrough"
              aria-pressed={editor.isActive("strike")}
              onMouseDown={keepSel}
              onClick={() => editor.chain().focus().toggleStrike().run()}
            >
              <span style={{ textDecoration: "line-through" }}>S</span>
            </button>
            <span className="hw-sm-sel-div" aria-hidden="true" />
          </>
        ) : null}
        <button
          type="button"
          className={`hw-sm-sel-btn${editor?.isActive("link") ? " is-on" : ""}`}
          aria-label="Link"
          onMouseDown={keepSel}
          onClick={onSetLink}
        >
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" />
            <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />
          </svg>
        </button>
        <span className="hw-sm-sel-div" aria-hidden="true" />
        <button type="button" className="hw-sm-sel-btn hw-sm-sel-btn--at" onMouseDown={keepSel} onClick={() => onCapture(selection.text, "character")}>
          @ Character
        </button>
        <button type="button" className="hw-sm-sel-btn hw-sm-sel-btn--at" onMouseDown={keepSel} onClick={() => onCapture(selection.text, "location")}>
          @ Place
        </button>
      </div>
      {linkOpen ? (
        <form
          className="hw-sm-sel-link"
          onSubmit={(event) => {
            event.preventDefault();
            onApplyLink(href);
          }}
        >
          <input aria-label="Link address" placeholder="https://…" value={href} onChange={(event) => onHrefChange(event.target.value)} />
          <button type="submit" className="hw-sm-btn">Apply</button>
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
  readerBetaCount?: number;
  onOpenReaderBeta?: () => void;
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
  linkOpen,
  hasSelection,
  href,
  onHrefChange,
  onApplyLink,
  onPreview,
  readerBetaCount = 0,
  onOpenReaderBeta,
}: ChapterEditorFooterProps) {
  if (zen) {
    const zenRadius = 13;
    const zenCirc = 2 * Math.PI * zenRadius;
    const zenRatio = wordGoal > 0 ? Math.min(1, words / wordGoal) : 0;
    const zenOffset = zenCirc * (1 - zenRatio);
    const goalLabel = wordGoal > 0
      ? `${words.toLocaleString()} / ${wordGoal.toLocaleString()} words (${Math.round(zenRatio * 100)}%)`
      : `${words.toLocaleString()} ${words === 1 ? "word" : "words"}`;
    return (
      <div className="hw-sm-focus-ring-wrap" role="status" aria-label={goalLabel}>
        {editingGoal ? (
          <form className="hw-sm-goal-pop hw-sm-focus-goal-pop" onSubmit={(event) => { event.preventDefault(); onSaveGoal(goalInput); }}>
            <input type="number" min={0} max={200000} step={100} aria-label="Chapter word target" placeholder="Target" value={goalInput} autoFocus onChange={(e) => onGoalInputChange(e.target.value)} />
            <button type="submit" className="hw-sm-btn">Set</button>
            <button type="button" className="hw-sm-btn" onClick={onCloseGoal}>×</button>
          </form>
        ) : null}
        <button
          type="button"
          className="hw-sm-focus-ring-btn"
          title={goalLabel}
          aria-label={goalLabel}
          onClick={() => onOpenGoal(true)}
        >
          <svg className={`hw-sm-focus-ring${wordGoal > 0 && words >= wordGoal ? " is-met" : ""}`} viewBox="0 0 32 32" width="32" height="32" aria-hidden="true">
            <circle className="track" cx="16" cy="16" r={zenRadius} />
            <circle
              className="fill"
              cx="16"
              cy="16"
              r={zenRadius}
              strokeDasharray={zenCirc}
              strokeDashoffset={zenOffset}
              transform="rotate(-90 16 16)"
            />
          </svg>
        </button>
      </div>
    );
  }

  return (
    <div className="hw-sm-page-foot">
      <div className="hw-sm-page-foot-center">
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
                {sessionDelta > 0 ? <em className="hw-sm-session-delta">+{sessionDelta.toLocaleString()}</em> : null}
              </span>
            </button>
          )}
        </span>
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
        {onOpenReaderBeta ? (
          <button type="button" className="hw-sm-bar-ghost hw-sm-rb-trigger" onClick={onOpenReaderBeta}>
            <span>Reader &amp; Beta</span>
            {readerBetaCount > 0 ? <span className="hw-sm-rb-badge">{readerBetaCount}</span> : null}
          </button>
        ) : null}
        <button type="button" className="hw-sm-bar-ghost" onClick={onPreview}>Preview</button>
      </div>
    </div>
  );
}

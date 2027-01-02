import { useEffect, useMemo, useRef, useState } from "react";
import type { Editor } from "@tiptap/react";
import { TextAreaField, TextField } from "../../../shared/h3/FieldSet";
import type { EntityRow } from "../types";
import { markerMentionToken } from "../views/atlas/atlasReaderPreview";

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

export function InsertMapLinkPicker({
  editor,
  entities,
}: {
  editor: Editor | null;
  entities: EntityRow[];
}) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const wrapRef = useRef<HTMLDivElement | null>(null);

  const pins = useMemo(() => {
    const mapsById = new Map(
      entities.filter((e) => e.entity_type === "map").map((m) => [m.id, m.name || "Atlas"]),
    );
    return entities
      .filter((e) => e.entity_type === "map_marker" && mapsById.has(e.parent_id))
      .map((e) => {
        const label = (e.attrs.label || e.name || "Pin").trim();
        return {
          id: e.id,
          label,
          mapName: mapsById.get(e.parent_id) || "Atlas",
          token: markerMentionToken(label, e.id),
        };
      })
      .sort((a, b) => a.label.localeCompare(b.label));
  }, [entities]);

  const filtered = useMemo(() => {
    const needle = query.trim().toLowerCase();
    if (!needle) return pins;
    return pins.filter(
      (p) => p.label.toLowerCase().includes(needle) || p.mapName.toLowerCase().includes(needle),
    );
  }, [pins, query]);

  useEffect(() => {
    if (!open) return;
    const onPointerDown = (event: PointerEvent) => {
      if (wrapRef.current && !wrapRef.current.contains(event.target as Node)) setOpen(false);
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
    };
    window.addEventListener("pointerdown", onPointerDown);
    window.addEventListener("keydown", onKeyDown);
    return () => {
      window.removeEventListener("pointerdown", onPointerDown);
      window.removeEventListener("keydown", onKeyDown);
    };
  }, [open]);

  if (pins.length === 0) return null;

  return (
    <div ref={wrapRef} style={{ position: "relative", display: "inline-flex" }}>
      <button
        type="button"
        className={`hw-sm-tool${open ? " is-active" : ""}`}
        aria-label="Insert map link"
        aria-expanded={open}
        title="Insert map link"
        onMouseDown={(event) => event.preventDefault()}
        onClick={() => setOpen((v) => !v)}
      >
        <svg className="hw-sm-editor-ico" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.4" aria-hidden="true">
          <path d="M8 14s4.5-4.1 4.5-7.6A4.5 4.5 0 0 0 3.5 6.4C3.5 9.9 8 14 8 14Z" />
          <circle cx="8" cy="6.4" r="1.5" />
        </svg>
      </button>
      {open ? (
        <div
          role="dialog"
          aria-label="Insert map link"
          style={{
            position: "absolute",
            top: "calc(100% + 6px)",
            right: 0,
            zIndex: 40,
            width: "240px",
            maxHeight: "260px",
            display: "flex",
            flexDirection: "column",
            gap: "6px",
            padding: "8px",
            borderRadius: "var(--r-md)",
            border: "1px solid var(--cline)",
            background: "var(--surface)",
            boxShadow: "var(--sh-md, 0 8px 24px color-mix(in srgb, var(--well) 60%, transparent))",
          }}
        >
          <input
            type="search"
            aria-label="Filter map pins"
            placeholder="Filter map pins…"
            value={query}
            autoFocus
            onChange={(event) => setQuery(event.target.value)}
            style={{
              width: "100%",
              padding: "5px 8px",
              fontSize: "0.8rem",
              borderRadius: "var(--r-sm)",
              border: "1px solid var(--cline)",
              background: "var(--well)",
              color: "var(--text)",
            }}
          />
          <div style={{ overflowY: "auto", display: "grid", gap: "2px", maxHeight: "196px" }}>
            {filtered.length === 0 ? (
              <span style={{ padding: "6px", fontSize: "0.78rem", color: "var(--muted)" }}>No matching pins</span>
            ) : filtered.map((pin) => (
              <button
                key={pin.id}
                type="button"
                className="hw-sm-btn"
                style={{
                  display: "flex",
                  justifyContent: "space-between",
                  alignItems: "center",
                  gap: "6px",
                  width: "100%",
                  textAlign: "left",
                  padding: "5px 8px",
                }}
                onMouseDown={(event) => event.preventDefault()}
                onClick={() => {
                  editor?.chain().focus().insertContent(pin.token).run();
                  setOpen(false);
                  setQuery("");
                }}
              >
                <span style={{ overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>{pin.label}</span>
                <small style={{ color: "var(--muted)", fontSize: "0.72rem", flexShrink: 0 }}>{pin.mapName}</small>
              </button>
            ))}
          </div>
        </div>
      ) : null}
    </div>
  );
}

type ReaderBetaModalProps = {
  title: string;
  tab: "notes" | "poll" | "beta";
  onTabChange: (next: "notes" | "poll" | "beta") => void;
  preNote: string;
  postNote: string;
  pollQuestion: string;
  pollOptions: string;
  onPreNote: (v: string) => void;
  onPostNote: (v: string) => void;
  onPollQuestion: (v: string) => void;
  onPollOptions: (v: string) => void;
  metaSaving: boolean;
  metaSavedMsg: string;
  onSaveMeta: () => void;
  betaLabel: string;
  onBetaLabel: (v: string) => void;
  betaBusy: boolean;
  mintedUrl: string;
  betaLinks: Array<{ id: number; label: string; url?: string }>;
  openBetaNotes: Array<{ id: number; paragraph_index: number; reviewer_name: string; note_text: string; status: string }>;
  onMintBetaLink: () => void;
  onRevokeBetaLink: (id: number) => void;
  onResolveBetaNote: (id: number) => void;
  onClose: () => void;
};

export function ReaderBetaModal(p: ReaderBetaModalProps) {
  return (
    <div className="hw-sm-snap-modal-backdrop" role="dialog" aria-modal="true" aria-label="Reader and Beta" onClick={p.onClose}>
      <div className="hw-sm-snap-modal hw-sm-rb-modal" onClick={(event) => event.stopPropagation()}>
        <div className="hw-sm-snap-modal-head">
          <div className="hw-sm-snap-modal-title">
            <h4>Reader &amp; Beta</h4>
            <small>{p.title}</small>
          </div>
          <div className="hw-sm-snap-actions">
            {p.metaSavedMsg ? <span className="hw-sm-rb-status">{p.metaSavedMsg}</span> : null}
            {p.tab !== "beta" ? (
              <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={p.metaSaving} onClick={p.onSaveMeta}>
                {p.metaSaving ? "Saving…" : "Save"}
              </button>
            ) : null}
            <button type="button" className="hw-sm-btn" onClick={p.onClose}>Close</button>
          </div>
        </div>
        <div className="hw-sm-rb-tabs" role="tablist" aria-label="Reader and Beta sections">
          <button type="button" role="tab" aria-selected={p.tab === "notes"} className={p.tab === "notes" ? "is-on" : ""} onClick={() => p.onTabChange("notes")}>
            Author Notes
          </button>
          <button type="button" role="tab" aria-selected={p.tab === "poll"} className={p.tab === "poll" ? "is-on" : ""} onClick={() => p.onTabChange("poll")}>
            Reader Poll
          </button>
          <button type="button" role="tab" aria-selected={p.tab === "beta"} className={p.tab === "beta" ? "is-on" : ""} onClick={() => p.onTabChange("beta")}>
            Beta Preview{p.openBetaNotes.length > 0 ? ` (${p.openBetaNotes.length})` : ""}
          </button>
        </div>
        <div className="hw-sm-snap-modal-body hw-sm-rb-panel">
          {p.tab === "notes" ? (
            <div className="hw-sm-rb-fields">
              <TextAreaField label="Before chapter" value={p.preNote} onChange={p.onPreNote} />
              <TextAreaField label="After chapter" value={p.postNote} onChange={p.onPostNote} />
            </div>
          ) : null}
          {p.tab === "poll" ? (
            <div className="hw-sm-rb-fields">
              <TextField label="Question" value={p.pollQuestion} onChange={p.onPollQuestion} />
              <TextAreaField label="Options" value={p.pollOptions} onChange={p.onPollOptions} />
            </div>
          ) : null}
          {p.tab === "beta" ? (
            <div className="hw-sm-rb-fields">
              <TextField label="Link label" value={p.betaLabel} onChange={p.onBetaLabel} />
              <div className="hw-sm-snap-actions">
                <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={p.betaBusy} onClick={p.onMintBetaLink}>
                  {p.betaBusy ? "Creating…" : "Create link"}
                </button>
                {p.mintedUrl ? (
                  <button type="button" className="hw-sm-btn" onClick={() => void navigator.clipboard?.writeText(p.mintedUrl)}>
                    Copy link
                  </button>
                ) : null}
              </div>
              {p.mintedUrl ? <input className="hw-sm-rb-url" readOnly aria-label="Beta preview URL" value={p.mintedUrl} /> : null}
              {p.betaLinks.length > 0 ? (
                <ul className="hw-sm-rb-list">
                  {p.betaLinks.map((item) => (
                    <li key={item.id} className="hw-sm-rb-row">
                      <span>{item.label}</span>
                      <button type="button" className="hw-sm-btn" onClick={() => p.onRevokeBetaLink(item.id)}>Revoke</button>
                    </li>
                  ))}
                </ul>
              ) : null}
              {p.openBetaNotes.length > 0 ? (
                <ul className="hw-sm-rb-list">
                  {p.openBetaNotes.map((note) => (
                    <li key={note.id} className="hw-sm-rb-row">
                      <span>
                        {note.paragraph_index > 0 ? `¶${note.paragraph_index} ` : ""}
                        <strong>{note.reviewer_name}:</strong> {note.note_text}
                      </span>
                      <button type="button" className="hw-sm-btn" onClick={() => p.onResolveBetaNote(note.id)}>Resolve</button>
                    </li>
                  ))}
                </ul>
              ) : null}
            </div>
          ) : null}
        </div>
      </div>
    </div>
  );
}

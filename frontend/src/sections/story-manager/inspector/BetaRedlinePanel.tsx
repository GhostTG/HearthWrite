import { Fragment, useEffect, useMemo, useRef, useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";
import { relativeTime } from "../format";
import { diffWords } from "../writing/wordDiff";
import "../views/backlog-runway.css";

export type BetaRedlineItem = {
  id: number;
  story_id?: number;
  chapter_id?: number;
  reviewer_name?: string;
  source?: string;
  note_kind?: string;
  paragraph_index?: number;
  paragraph_quote?: string;
  original_text?: string;
  note_text?: string;
  suggested_text?: string;
  status?: string;
  created_at?: string;
};

export type BetaRedlineApplyPayload = {
  noteId: number;
  originalText: string;
  suggestedText: string;
  paragraphIndex?: number;
};

export type BetaRedlinePanelProps = {
  boot: StoryManagerBoot | null;
  storyId: number;
  chapterId: number;
  onApplySuggestion?: (payload: BetaRedlineApplyPayload) => void;
  onOpenCountChange?: (count: number) => void;
  onRecapLoaded?: (recap: string) => void;
};

function isOpenStatus(status: string | undefined): boolean {
  const norm = (status || "open").toLowerCase();
  return norm === "open" || norm === "pending";
}

function statusDisplay(status: string | undefined): string {
  const norm = (status || "").toLowerCase();
  if (norm === "accepted") return "Accepted";
  if (norm === "dismissed") return "Dismissed";
  return "Resolved";
}

function normalizeRow(raw: unknown, defaultSource?: string): BetaRedlineItem | null {
  if (!raw || typeof raw !== "object") return null;
  const row = raw as Record<string, unknown>;
  const id = Number(row.id || 0);
  if (!Number.isFinite(id) || id <= 0) return null;
  return {
    id,
    story_id: Number(row.story_id || 0) || undefined,
    chapter_id: Number(row.chapter_id || 0) || undefined,
    reviewer_name: typeof row.reviewer_name === "string" ? row.reviewer_name : typeof row.author_name === "string" ? row.author_name : undefined,
    source: typeof row.source === "string" ? row.source : defaultSource,
    note_kind: typeof row.note_kind === "string" ? row.note_kind : defaultSource === "jobs_board" ? "critique" : "comment",
    paragraph_index: Number(row.paragraph_index || 0) || undefined,
    paragraph_quote: typeof row.paragraph_quote === "string" ? row.paragraph_quote : undefined,
    original_text: typeof row.original_text === "string" ? row.original_text : undefined,
    note_text: typeof row.note_text === "string" ? row.note_text : typeof row.body === "string" ? row.body : undefined,
    suggested_text: typeof row.suggested_text === "string" ? row.suggested_text : undefined,
    status: typeof row.status === "string" ? row.status : "open",
    created_at: typeof row.created_at === "string" ? row.created_at : undefined,
  };
}

function extractRedlines(data: Record<string, unknown>): BetaRedlineItem[] {
  const primaryRaw = Array.isArray(data.items)
    ? data.items
    : Array.isArray(data.notes)
      ? data.notes
      : Array.isArray(data.redlines)
        ? data.redlines
        : [];
  const critiquesRaw = Array.isArray(data.critiques) ? data.critiques : [];

  const seen = new Set<string>();
  const out: BetaRedlineItem[] = [];

  for (const row of primaryRaw) {
    const item = normalizeRow(row);
    if (!item) continue;
    const key = `${item.source || "beta"}:${item.id}`;
    if (seen.has(key)) continue;
    seen.add(key);
    out.push(item);
  }
  for (const row of critiquesRaw) {
    const item = normalizeRow(row, "jobs_board");
    if (!item) continue;
    const key = `${item.source || "jobs_board"}:${item.id}`;
    if (seen.has(key)) continue;
    seen.add(key);
    out.push(item);
  }

  return out;
}

export function BetaRedlinePanel({
  boot,
  storyId,
  chapterId,
  onApplySuggestion,
  onOpenCountChange,
  onRecapLoaded,
}: BetaRedlinePanelProps) {
  const requestKey = boot && storyId > 0 && chapterId > 0 ? `${storyId}:${chapterId}` : "";
  const [loaded, setLoaded] = useState<{ key: string; items: BetaRedlineItem[] }>({
    key: "",
    items: [],
  });
  const [busyId, setBusyId] = useState<number | null>(null);
  const [errorState, setErrorState] = useState<{ key: string; message: string }>({
    key: "",
    message: "",
  });
  const [resolvedViewKey, setResolvedViewKey] = useState<string>("");
  const onRecapLoadedRef = useRef(onRecapLoaded);
  useEffect(() => {
    onRecapLoadedRef.current = onRecapLoaded;
  }, [onRecapLoaded]);

  useEffect(() => {
    if (!boot || !requestKey) return;
    let cancelled = false;

    void postManager(
      boot,
      "hw_beta_redline_list",
      {
        story_id: String(storyId),
        chapter_id: String(chapterId),
      },
      "story",
    )
      .then((data) => {
        if (cancelled) return;
        setLoaded({ key: requestKey, items: extractRedlines(data) });
        if (typeof data.recap === "string") {
          onRecapLoadedRef.current?.(data.recap);
        }
      })
      .catch(() => {
        if (cancelled) return;
        setLoaded({ key: requestKey, items: [] });
      });

    return () => {
      cancelled = true;
    };
  }, [boot, requestKey, storyId, chapterId]);

  const loading = Boolean(requestKey) && loaded.key !== requestKey;
  const items = useMemo(
    () => (loaded.key === requestKey ? loaded.items : []),
    [loaded, requestKey],
  );
  const errorMsg = errorState.key === requestKey ? errorState.message : "";
  const showResolved = resolvedViewKey === requestKey && Boolean(requestKey);

  const openItems = useMemo(() => items.filter((item) => isOpenStatus(item.status)), [items]);
  const resolvedItems = useMemo(() => items.filter((item) => !isOpenStatus(item.status)), [items]);

  useEffect(() => {
    onOpenCountChange?.(openItems.length);
  }, [openItems.length, onOpenCountChange]);

  async function resolveRedline(item: BetaRedlineItem, resolution: "accepted" | "dismissed") {
    if (!boot || busyId === item.id) return;
    setBusyId(item.id);
    setErrorState({ key: requestKey, message: "" });
    const originalText = item.original_text || item.paragraph_quote || "";
    const suggestedText = item.suggested_text || "";

    try {
      if (resolution === "accepted" && suggestedText) {
        const payload: BetaRedlineApplyPayload = {
          noteId: item.id,
          originalText,
          suggestedText,
          paragraphIndex: item.paragraph_index,
        };
        onApplySuggestion?.(payload);
        if (typeof window !== "undefined") {
          window.dispatchEvent(
            new CustomEvent("hw:beta-redline-accept", {
              detail: { chapterId, ...payload },
            }),
          );
        }
      }

      await postManager(
        boot,
        "hw_beta_note_resolve_redline",
        {
          story_id: String(storyId),
          chapter_id: String(chapterId),
          note_id: String(item.id),
          resolution,
          status: resolution === "accepted" ? "resolved" : "dismissed",
          ...(resolution === "accepted" && suggestedText ? { accepted_text: suggestedText } : {}),
        },
        "story",
      );

      setLoaded((prev) =>
        prev.key === requestKey
          ? {
              ...prev,
              items: prev.items.map((row) =>
                row.id === item.id ? { ...row, status: resolution } : row,
              ),
            }
          : prev,
      );
    } catch (err) {
      setErrorState({
        key: requestKey,
        message: err instanceof Error ? err.message : "Could not update note.",
      });
    } finally {
      setBusyId(null);
    }
  }

  const visibleItems = showResolved ? [...openItems, ...resolvedItems] : openItems;

  return (
    <div className="hw-sm-redline-panel">
      {errorMsg ? (
        <p className="hw-sm-redline-error" role="alert">
          {errorMsg}
        </p>
      ) : null}

      {loading ? (
        <p className="hw-sm-redline-empty" role="status">
          Loading…
        </p>
      ) : items.length === 0 ? (
        <p className="hw-sm-redline-empty">None yet</p>
      ) : (
        <>
          {visibleItems.length > 0 ? (
            <ul className="hw-sm-redline-list" aria-label="Beta redlines">
              {visibleItems.map((item) => {
                const open = isOpenStatus(item.status);
                const isSuggestion = item.note_kind === "suggestion" && Boolean(item.suggested_text?.trim());
                const isCritique =
                  item.source === "jobs_board" ||
                  item.source === "critique" ||
                  item.note_kind === "critique";
                const original = item.original_text || item.paragraph_quote || "";
                const suggested = item.suggested_text || "";
                const chunks = isSuggestion ? diffWords(original, suggested) : [];
                const busy = busyId === item.id;

                return (
                  <li
                    key={`${item.source || "beta"}-${item.id}`}
                    className={`hw-sm-redline-card${open ? "" : " is-resolved"}`}
                  >
                    <div className="hw-sm-redline-head">
                      <span className="hw-sm-redline-author">{item.reviewer_name || "Beta reader"}</span>
                      {item.paragraph_index && item.paragraph_index > 0 ? (
                        <span className="hw-sm-redline-tag">{`¶ ${item.paragraph_index}`}</span>
                      ) : null}
                      {isCritique ? (
                        <span className="hw-sm-redline-tag is-critique">Critique</span>
                      ) : isSuggestion ? (
                        <span className="hw-sm-redline-tag">Redline</span>
                      ) : null}
                      {item.created_at ? (
                        <span className="hw-sm-redline-time">{relativeTime(item.created_at)}</span>
                      ) : null}
                    </div>

                    {isSuggestion ? (
                      <div className="hw-sm-redline-diff" aria-label="Suggested edit">
                        {chunks.map((chunk, idx) => (
                          <Fragment key={idx}>
                            {idx > 0 ? " " : null}
                            {chunk.type === "add" ? (
                              <ins>{chunk.text}</ins>
                            ) : chunk.type === "del" ? (
                              <del>{chunk.text}</del>
                            ) : (
                              <span>{chunk.text}</span>
                            )}
                          </Fragment>
                        ))}
                      </div>
                    ) : item.paragraph_quote ? (
                      <blockquote className="hw-sm-redline-quote">{item.paragraph_quote}</blockquote>
                    ) : null}

                    {item.note_text?.trim() ? (
                      <p className="hw-sm-redline-body">{item.note_text}</p>
                    ) : null}

                    {open ? (
                      <div className="hw-sm-redline-actions">
                        {isSuggestion ? (
                          <button
                            type="button"
                            className="hw-sm-redline-btn hw-sm-redline-btn--accept"
                            disabled={busy}
                            onClick={() => void resolveRedline(item, "accepted")}
                          >
                            Accept
                          </button>
                        ) : null}
                        <button
                          type="button"
                          className="hw-sm-redline-btn"
                          disabled={busy}
                          onClick={() => void resolveRedline(item, "dismissed")}
                        >
                          Dismiss
                        </button>
                      </div>
                    ) : (
                      <span className="hw-sm-redline-status">{statusDisplay(item.status)}</span>
                    )}
                  </li>
                );
              })}
            </ul>
          ) : (
            <p className="hw-sm-redline-empty">All resolved</p>
          )}

          {resolvedItems.length > 0 ? (
            <button
              type="button"
              className="hw-sm-redline-toggle"
              onClick={() =>
                setResolvedViewKey((current) => (current === requestKey ? "" : requestKey))
              }
            >
              {showResolved ? "Hide resolved" : `Show resolved (${resolvedItems.length})`}
            </button>
          ) : null}
        </>
      )}
    </div>
  );
}

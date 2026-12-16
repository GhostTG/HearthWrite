import { useEffect, useMemo, useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";
import { relativeTime } from "../format";
import { diffWords, htmlToPlainText } from "./wordDiff";

export type ChapterSnapshot = {
  id: string;
  label: string;
  title: string;
  content?: string;
  word_count: number;
  created_gmt: string;
};

type SnapshotPanelProps = {
  boot: StoryManagerBoot;
  chapterId: number;
  currentTitle: string;
  currentHtml: string;
  onRestore: (title: string, html: string) => void;
  onWordGoalLoaded?: (goal: number) => void;
  onClose: () => void;
};

export function SnapshotPanel({
  boot,
  chapterId,
  currentTitle,
  currentHtml,
  onRestore,
  onWordGoalLoaded,
  onClose,
}: SnapshotPanelProps) {
  const [snapshots, setSnapshots] = useState<ChapterSnapshot[]>([]);
  const [selectedId, setSelectedId] = useState("");
  const [selectedBody, setSelectedBody] = useState<ChapterSnapshot | null>(null);
  const [label, setLabel] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [expanded, setExpanded] = useState(false);

  useEffect(() => {
    let cancelled = false;
    void postManager(boot, "hw_story_manager_snapshot_list", { chapter_id: String(chapterId) })
      .then((data) => {
        if (cancelled) return;
        setError("");
        const list = Array.isArray(data.snapshots) ? (data.snapshots as ChapterSnapshot[]) : [];
        setSnapshots(list);
        if (list[0]) setSelectedId(list[0].id);
        if (typeof data.word_goal === "number") onWordGoalLoaded?.(data.word_goal);
      })
      .catch(() => {
        if (!cancelled) setSnapshots([]);
      });
    return () => { cancelled = true; };
  }, [boot, chapterId, onWordGoalLoaded]);

  useEffect(() => {
    if (!selectedId) return;
    let cancelled = false;
    void postManager(boot, "hw_story_manager_snapshot_list", {
      chapter_id: String(chapterId),
      snapshot_id: selectedId,
    })
      .then((data) => {
        if (!cancelled && data.snapshot) setSelectedBody(data.snapshot as ChapterSnapshot);
      })
      .catch(() => {
        if (!cancelled) setSelectedBody(null);
      });
    return () => { cancelled = true; };
  }, [boot, chapterId, selectedId]);

  const activeBody = selectedId && selectedBody?.id === selectedId ? selectedBody : null;

  useEffect(() => {
    if (!expanded) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key !== "Escape") return;
      event.preventDefault();
      setExpanded(false);
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [expanded]);

  async function saveSnapshot() {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      const data = await postManager(boot, "hw_story_manager_snapshot_save", {
        chapter_id: String(chapterId),
        label: label.trim(),
        title: currentTitle,
        content: currentHtml,
      });
      const saved = data.snapshot as ChapterSnapshot | undefined;
      if (saved) {
        setSnapshots((prev) => [saved, ...prev].slice(0, 30));
        setSelectedId(saved.id);
        setSelectedBody({ ...saved, content: currentHtml });
        setLabel("");
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : "Snapshot could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function removeSnapshot(id: string) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await postManager(boot, "hw_story_manager_snapshot_delete", {
        chapter_id: String(chapterId),
        snapshot_id: id,
      });
      setSnapshots((prev) => {
        const next = prev.filter((item) => item.id !== id);
        if (selectedId === id) setSelectedId(next[0]?.id || "");
        return next;
      });
    } catch (err) {
      setError(err instanceof Error ? err.message : "Snapshot could not be deleted.");
    } finally {
      setBusy(false);
    }
  }

  const diffChunks = useMemo(() => {
    if (!activeBody?.content) return [];
    return diffWords(htmlToPlainText(activeBody.content), htmlToPlainText(currentHtml));
  }, [activeBody, currentHtml]);

  return (
    <section className="hw-sm-snap-panel" aria-label="Revision snapshots">
      <div className="hw-sm-snap-head">
        <h3>Snapshots</h3>
        <form
          className="hw-sm-snap-save"
          onSubmit={(event) => {
            event.preventDefault();
            void saveSnapshot();
          }}
        >
          <input
            aria-label="Snapshot label"
            placeholder="Snapshot label"
            maxLength={120}
            value={label}
            onChange={(event) => setLabel(event.target.value)}
          />
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={busy}>Save snapshot</button>
          <button type="button" className="hw-sm-btn" onClick={onClose}>Close</button>
        </form>
      </div>
      {error ? <p className="hw-sm-notice" role="alert">{error}</p> : null}
      {snapshots.length === 0 ? (
        <p className="hw-sm-meta">No snapshots saved for this chapter yet.</p>
      ) : (
        <div className="hw-sm-snap-grid">
          <ul className="hw-sm-snap-list" aria-label="Saved snapshots">
            {snapshots.map((item) => (
              <li key={item.id}>
                <button
                  type="button"
                  className={`hw-sm-snap-item${selectedId === item.id ? " is-on" : ""}`}
                  aria-pressed={selectedId === item.id}
                  onClick={() => setSelectedId(item.id)}
                >
                  <strong>{item.label || item.title || "Untitled snapshot"}</strong>
                  <small>{item.word_count.toLocaleString()}w · {relativeTime(item.created_gmt)}</small>
                </button>
              </li>
            ))}
          </ul>
          {activeBody ? (
            <div className="hw-sm-snap-preview">
              <div className="hw-sm-snap-actions">
                <button
                  type="button"
                  className="hw-sm-btn hw-sm-btn--primary"
                  disabled={busy}
                  onClick={() => onRestore(activeBody.title || currentTitle, activeBody.content || "<p></p>")}
                >
                  Restore snapshot
                </button>
                <button
                  type="button"
                  className="hw-sm-btn"
                  onClick={() => setExpanded(true)}
                >
                  Expand diff
                </button>
                <button
                  type="button"
                  className="hw-sm-btn"
                  disabled={busy}
                  onClick={() => void removeSnapshot(activeBody.id)}
                >
                  Delete
                </button>
              </div>
              <div className="hw-sm-diff" aria-label="Changes since snapshot">
                {diffChunks.map((chunk, i) => (
                  chunk.type === "add" ? <ins key={i}>{chunk.text} </ins>
                    : chunk.type === "del" ? <del key={i}>{chunk.text} </del>
                      : <span key={i}>{chunk.text} </span>
                ))}
              </div>
            </div>
          ) : null}
        </div>
      )}
      {expanded && activeBody ? (
        <div
          className="hw-sm-snap-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-label="Expanded snapshot diff"
          onClick={(event) => {
            if (event.target === event.currentTarget) setExpanded(false);
          }}
        >
          <div className="hw-sm-snap-modal">
            <header className="hw-sm-snap-modal-head">
              <div className="hw-sm-snap-modal-title">
                <h4>{activeBody.label || activeBody.title || "Untitled snapshot"}</h4>
                <small>{activeBody.word_count.toLocaleString()}w · {relativeTime(activeBody.created_gmt)}</small>
              </div>
              <div className="hw-sm-snap-actions">
                <button
                  type="button"
                  className="hw-sm-btn hw-sm-btn--primary"
                  disabled={busy}
                  onClick={() => {
                    onRestore(activeBody.title || currentTitle, activeBody.content || "<p></p>");
                    setExpanded(false);
                  }}
                >
                  Restore snapshot
                </button>
                <button
                  type="button"
                  className="hw-sm-btn"
                  onClick={() => setExpanded(false)}
                >
                  Close
                </button>
              </div>
            </header>
            <div className="hw-sm-snap-modal-body">
              <div className="hw-sm-diff is-expanded" aria-label="Changes since snapshot">
                {diffChunks.map((chunk, i) => (
                  chunk.type === "add" ? <ins key={i}>{chunk.text} </ins>
                    : chunk.type === "del" ? <del key={i}>{chunk.text} </del>
                      : <span key={i}>{chunk.text} </span>
                ))}
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </section>
  );
}

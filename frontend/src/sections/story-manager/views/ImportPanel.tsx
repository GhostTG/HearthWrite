import { useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";

type ImportChapter = {
  title: string;
  word_count: number;
};

type ImportPanelProps = {
  boot: StoryManagerBoot;
  onClose: () => void;
  onDone: () => Promise<void>;
};

export function ImportPanel({ boot, onClose, onDone }: ImportPanelProps) {
  const [text, setText] = useState("");
  const [url, setUrl] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [chapters, setChapters] = useState<ImportChapter[]>([]);
  const [token, setToken] = useState("");
  const [progress, setProgress] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function detect() {
    setBusy(true);
    setError("");
    setProgress("");
    try {
      const fields: Record<string, string | File> = {};
      if (/^https?:\/\//i.test(url.trim())) fields.url = url.trim();
      else if (file) fields.file = file;
      else fields.text = text;
      let data = await postManager(boot, "hw_ad_chapter_import_parse", fields, "chapters");
      const nextToken = String(data.token || "");
      let pending = Number(data.bodies_pending || 0);
      let guard = 0;
      while (pending > 0 && nextToken && guard < 40) {
        guard += 1;
        setProgress(`Fetching chapter text… ${Number(data.bodies_done || 0)} of ${Number(data.bodies_total || pending)}`);
        const chunk = await postManager(boot, "hw_ad_chapter_import_fetch_chunk", { token: nextToken }, "chapters");
        const nextPending = Number(chunk.bodies_pending || 0);
        if (nextPending >= pending && !chunk.complete) break;
        data = chunk;
        pending = nextPending;
        if (chunk.complete) break;
      }
      setToken(nextToken);
      setChapters((data.chapters as ImportChapter[]) || []);
      setProgress("");
    } catch (err) {
      setError(err instanceof Error ? err.message : "No chapters detected.");
      setChapters([]);
      setToken("");
    } finally {
      setBusy(false);
    }
  }

  async function commit() {
    if (!token) return;
    setBusy(true);
    setError("");
    try {
      await postManager(boot, "hw_ad_chapter_import_commit", { token }, "chapters");
      await onDone();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Import did not finish.");
      setBusy(false);
    }
  }

  return (
    <section className="hw-sm-panel" aria-label="Import chapters">
      <div className="hw-sm-group-head">
        <h2>Import chapters</h2>
        <button type="button" className="hw-sm-btn" onClick={onClose}>Close</button>
      </div>
      <p className="hw-sm-meta">Paste story text, upload a file, or paste a story URL. Detected chapters are added as drafts.</p>
      <label className="hw-sm-field">
        <span>Paste text</span>
        <textarea rows={8} value={text} onChange={(event) => setText(event.target.value)} placeholder={"Chapter 1: The Beginning\n\nOnce upon a time…"} />
      </label>
      <label className="hw-sm-field">
        <span>Or upload a file</span>
        <input type="file" accept=".txt,.docx,.epub,text/plain" onChange={(event) => setFile(event.target.files?.[0] || null)} />
      </label>
      <label className="hw-sm-field">
        <span>Or import from URL</span>
        <input type="url" value={url} onChange={(event) => setUrl(event.target.value)} placeholder="https://www.royalroad.com/fiction/…" />
      </label>
      {progress ? <p className="hw-sm-meta">{progress}</p> : null}
      {error ? <p className="hw-sm-notice" role="status">{error}</p> : null}
      {chapters.length ? (
        <div>
          <p className="hw-sm-meta">{chapters.length} chapter{chapters.length === 1 ? "" : "s"} detected</p>
          <ol className="hw-sm-plan">
            {chapters.map((chapter, index) => (
              <li key={`${chapter.title}-${index}`}>
                <strong>{chapter.title || "Untitled"}</strong>
                {chapter.word_count ? <small>{chapter.word_count.toLocaleString()} words</small> : null}
              </li>
            ))}
          </ol>
        </div>
      ) : null}
      <div className="hw-sm-inline">
        <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => void detect()}>Detect chapters</button>
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !token} onClick={() => void commit()}>Add as drafts</button>
      </div>
    </section>
  );
}

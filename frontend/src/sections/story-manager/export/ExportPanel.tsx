import { useMemo, useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";
import { auditStoryBible } from "../bible/bibleGraph";
import { checkContinuity } from "../views/atlas/continuity";
import type { ChapterRow, EntityRow, StoryDetails, StoryLink } from "../types";
import { compileManuscript, safeFilename, type ExportDocument, type ExportFormat } from "./manuscriptExport";
import "./export-panel.css";

type ExportPanelProps = {
  boot: StoryManagerBoot;
  details: StoryDetails;
  chapters: ChapterRow[];
  entities: EntityRow[];
  links: StoryLink[];
  onClose: () => void;
};

export function ExportPanel({ boot, details, chapters, entities, links, onClose }: ExportPanelProps) {
  const [format, setFormat] = useState<ExportFormat>("md");
  const [scope, setScope] = useState<"all" | "published" | "drafts">("all");
  const [titlePage, setTitlePage] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [status, setStatus] = useState("");

  const health = useMemo(() => {
    const emptyChapters = chapters.filter((ch) => (ch.word_count ?? 0) === 0);
    const missingSummaries = chapters.filter((ch) => !ch.summary?.trim());
    const continuity = checkContinuity(entities, links);
    const bible = auditStoryBible(entities, links);
    const orphans = bible.filter((f) => f.kind === "orphan");
    const unanchoredThreads = bible.filter((f) => f.kind === "thread");
    const checks = [
      { label: "Story cover uploaded", ok: Boolean(details.cover_url || details.cover_id) },
      { label: "Story synopsis written", ok: Boolean(details.synopsis?.trim()) },
      { label: "At least one genre selected", ok: details.genres.length > 0 },
      { label: "No empty chapters", ok: emptyChapters.length === 0, detail: emptyChapters.length ? `${emptyChapters.length} empty` : "" },
      { label: "Chapter summaries filled", ok: missingSummaries.length === 0, detail: missingSummaries.length ? `${missingSummaries.length} missing` : "" },
      { label: "Zero continuity alerts", ok: continuity.length === 0, detail: continuity.length ? `${continuity.length} alerts` : "" },
      { label: "No unlinked Story Bible entries", ok: orphans.length === 0, detail: orphans.length ? `${orphans.length} unlinked` : "" },
      { label: "All plot threads anchored", ok: unanchoredThreads.length === 0, detail: unanchoredThreads.length ? `${unanchoredThreads.length} unanchored` : "" },
    ];
    return {
      checks,
      passed: checks.filter((c) => c.ok).length,
      total: checks.length,
    };
  }, [details, chapters, entities, links]);

  async function download() {
    if (busy) return;
    setBusy(true);
    setError("");
    setStatus("");
    try {
      const data = await postManager(boot, "hw_story_manager_export_data", { scope });
      const doc: ExportDocument = {
        title: String(data.title || details.title || "Untitled Story"),
        author: String(data.author || ""),
        synopsis: String(data.synopsis || details.synopsis || ""),
        chapters: Array.isArray(data.chapters) ? (data.chapters as ExportDocument["chapters"]) : [],
      };
      if (doc.chapters.length === 0) {
        setError("No chapters match the selected scope.");
        return;
      }
      const output = compileManuscript(doc, format, titlePage);
      const mime = format === "html" ? "text/html;charset=utf-8" : format === "md" ? "text/markdown;charset=utf-8" : "text/plain;charset=utf-8";
      const blob = new Blob([output], { type: mime });
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = safeFilename(doc.title, format);
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(url);
      setStatus(`Exported ${doc.chapters.length} ${doc.chapters.length === 1 ? "chapter" : "chapters"} as .${format}.`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Export could not be completed.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="hw-sm-panel hw-sm-export" aria-label="Export and Story Health">
      <div className="hw-sm-group-head">
        <h2>Export &amp; Story Health</h2>
        <button type="button" className="hw-sm-btn" onClick={onClose}>Close</button>
      </div>

      <div className="hw-sm-export-grid">
        <div className="hw-sm-export-card">
          <h3>Manuscript Export</h3>
          <label className="hw-sm-field">
            <span>Format</span>
            <select aria-label="Export format" value={format} onChange={(e) => setFormat(e.target.value as ExportFormat)}>
              <option value="md">Markdown (.md)</option>
              <option value="txt">Plain Text (.txt)</option>
              <option value="html">Print-Ready Book (.html)</option>
            </select>
          </label>
          <label className="hw-sm-field">
            <span>Chapters</span>
            <select aria-label="Chapter scope" value={scope} onChange={(e) => setScope(e.target.value as typeof scope)}>
              <option value="all">All chapters ({chapters.length})</option>
              <option value="published">Published only</option>
              <option value="drafts">Drafts &amp; scheduled</option>
            </select>
          </label>
          <label className="hw-sm-export-check">
            <input type="checkbox" checked={titlePage} onChange={(e) => setTitlePage(e.target.checked)} />
            <span>Include title page &amp; synopsis</span>
          </label>
          {error ? <p className="hw-sm-notice" role="alert">{error}</p> : null}
          {status ? <p className="hw-sm-meta" role="status">{status}</p> : null}
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={busy} onClick={() => void download()}>
            {busy ? "Compiling…" : "Download manuscript"}
          </button>
        </div>

        <div className="hw-sm-export-card">
          <div className="hw-sm-pieces-line">
            <h3>Pre-Publish Health</h3>
            <small>{health.passed} / {health.total} ready</small>
          </div>
          <ul className="hw-sm-health-list">
            {health.checks.map((item) => (
              <li key={item.label} className={item.ok ? "is-ok" : "is-warn"}>
                <span aria-hidden="true">{item.ok ? "✓" : "•"}</span>
                <strong>{item.label}</strong>
                {item.detail ? <small>{item.detail}</small> : null}
              </li>
            ))}
          </ul>
        </div>
      </div>
    </section>
  );
}

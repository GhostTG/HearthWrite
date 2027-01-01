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

const FORMAT_CARDS: { id: ExportFormat; name: string; ext: string; note: string }[] = [
  { id: "md", name: "Markdown", ext: ".md", note: "Portable plain-text chapters" },
  { id: "txt", name: "Plain Text", ext: ".txt", note: "Clean manuscript copy" },
  { id: "html", name: "Print Book", ext: ".html", note: "Typeset print-ready HTML" },
];

export function ExportPanel({ boot, details, chapters, entities, links, onClose }: ExportPanelProps) {
  const [format, setFormat] = useState<ExportFormat>("md");
  const [scope, setScope] = useState<"all" | "published" | "drafts">("all");
  const [titlePage, setTitlePage] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [status, setStatus] = useState("");

  const scopedChapters = useMemo(() => {
    if (scope === "published") return chapters.filter((ch) => ch.status === "publish");
    if (scope === "drafts") return chapters.filter((ch) => ch.status !== "publish");
    return chapters;
  }, [chapters, scope]);

  const scopedWords = useMemo(
    () => scopedChapters.reduce((sum, ch) => sum + (ch.word_count ?? 0), 0),
    [scopedChapters],
  );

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

  const ringRadius = 21;
  const ringCirc = 2 * Math.PI * ringRadius;
  const healthRatio = health.total > 0 ? health.passed / health.total : 0;
  const ringOffset = ringCirc * (1 - healthRatio);

  function downloadServerEpub() {
    const params = new URLSearchParams({
      action: "hw_story_export_download",
      story_id: String(boot.storyId),
      format: "epub",
      scope,
      nonce: boot.storyNonce || boot.nonce,
    });
    window.location.href = `${boot.ajaxUrl}?${params.toString()}`;
    setStatus("Started server EPUB 3 download.");
  }

  function downloadServerDocx() {
    const params = new URLSearchParams({
      action: "hw_story_export_download",
      story_id: String(boot.storyId),
      format: "docx",
      scope,
      nonce: boot.storyNonce || boot.nonce,
    });
    window.location.href = `${boot.ajaxUrl}?${params.toString()}`;
    setStatus("Started server DOCX download.");
  }

  async function copyCrossPostHtml() {
    setError("");
    setStatus("");
    try {
      const data = await postManager(boot, "hw_story_manager_export_data", { scope: "published" });
      const title = String(data.title || details.title || "Untitled Story");
      const list = Array.isArray(data.chapters) ? (data.chapters as ExportDocument["chapters"]) : [];
      const latest = list[list.length - 1];
      if (!latest) {
        setError("Publish at least one chapter to copy cross-post HTML.");
        return;
      }
      const storyUrl = window.location.origin + "/story/" + encodeURIComponent(title.toLowerCase().replace(/[^a-z0-9]+/g, "-"));
      const html = `<h3>${latest.title || "Chapter"}</h3>\n${latest.html || ""}\n<hr><p><strong>Explore the Interactive Reader Atlas for ${title}:</strong> <a href="${storyUrl}">Read with spoiler-safe maps &amp; story bible on HearthWrite</a>.</p>`;
      await navigator.clipboard.writeText(html);
      setStatus("Copied clean RR/SH Cross-Post HTML + Reader Atlas callout.");
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not copy cross-post HTML.");
    }
  }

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
          <div className="hw-sm-export-formats" role="radiogroup" aria-label="Export format">
            {FORMAT_CARDS.map((card) => {
              const active = format === card.id;
              return (
                <button
                  key={card.id}
                  type="button"
                  role="radio"
                  aria-checked={active}
                  className={`hw-sm-format-card${active ? " is-active" : ""}`}
                  onClick={() => setFormat(card.id)}
                >
                  <span className="hw-sm-format-head">
                    <strong>{card.name}</strong>
                    <span className="hw-sm-format-ext">{card.ext}</span>
                  </span>
                  <small>{card.note}</small>
                </button>
              );
            })}
          </div>

          <div className="hw-sm-export-scope-row">
            <span className="hw-sm-export-label">Chapters</span>
            <div className="seg" role="group" aria-label="Chapter scope">
              {([
                ["all", `All (${chapters.length})`],
                ["published", "Published"],
                ["drafts", "Drafts"],
              ] as const).map(([id, label]) => (
                <button
                  key={id}
                  type="button"
                  className={scope === id ? "on" : undefined}
                  aria-pressed={scope === id}
                  onClick={() => setScope(id)}
                >
                  {label}
                </button>
              ))}
            </div>
          </div>

          <div className="hw-sm-export-included" aria-label="Included chapters">
            <div className="hw-sm-export-included-head">
              <span>Included chapters</span>
              <small>{scopedChapters.length} · {scopedWords.toLocaleString()} words</small>
            </div>
            {scopedChapters.length === 0 ? (
              <p className="hw-sm-export-empty">No chapters match this scope.</p>
            ) : (
              <ul className="hw-sm-export-chapters">
                {scopedChapters.map((ch, idx) => (
                  <li key={ch.id}>
                    <span className="hw-sm-export-ch-idx">{idx + 1}</span>
                    <span className="hw-sm-export-ch-title">{ch.title || `Chapter ${idx + 1}`}</span>
                    <small>{(ch.word_count ?? 0).toLocaleString()} w</small>
                  </li>
                ))}
              </ul>
            )}
          </div>

          <label className="hw-sm-export-check">
            <input type="checkbox" checked={titlePage} onChange={(e) => setTitlePage(e.target.checked)} />
            <span>Include title page &amp; synopsis</span>
          </label>
          {error ? <p className="hw-sm-notice" role="alert">{error}</p> : null}
          {status ? <p className="hw-sm-meta" role="status">{status}</p> : null}
          <div className="hw-sm-export-actions">
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || scopedChapters.length === 0} onClick={() => void download()}>
              {busy ? "Compiling…" : "Download manuscript"}
            </button>
            <button type="button" className="hw-sm-btn" disabled={busy || scopedChapters.length === 0} onClick={downloadServerDocx}>
              Download DOCX
            </button>
            <button type="button" className="hw-sm-btn" disabled={busy || scopedChapters.length === 0} onClick={downloadServerEpub}>
              Download EPUB 3
            </button>
            <button type="button" className="hw-sm-btn" disabled={busy || chapters.length === 0} onClick={() => void copyCrossPostHtml()}>
              Copy Cross-Post HTML (RR/SH)
            </button>
          </div>
        </div>

        <div className="hw-sm-export-card">
          <div className="hw-sm-health-head">
            <div className="hw-sm-health-ring" aria-hidden="true">
              <svg width="52" height="52" viewBox="0 0 52 52">
                <circle className="hw-sm-health-track" cx="26" cy="26" r={ringRadius} />
                <circle
                  className={`hw-sm-health-fill${health.passed === health.total ? " is-complete" : ""}`}
                  cx="26"
                  cy="26"
                  r={ringRadius}
                  strokeDasharray={ringCirc}
                  strokeDashoffset={ringOffset}
                />
              </svg>
              <span>{health.passed}/{health.total}</span>
            </div>
            <div>
              <h3>Pre-Publish Health</h3>
              <p className="hw-sm-health-sub">
                {health.passed === health.total
                  ? "All checks passed and ready to publish."
                  : `${health.total - health.passed} ${health.total - health.passed === 1 ? "item" : "items"} remaining before launch.`}
              </p>
            </div>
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

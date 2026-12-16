import { useState } from "react";
import type { ChapterRow, StoryLink } from "../types";

export function ChapterAppearanceGraph({ chapters, links, entityId, onOpen }: {
  chapters: ChapterRow[];
  links: StoryLink[];
  entityId: number;
  onOpen: (id: number) => void;
}) {
  const [open, setOpen] = useState(false);
  if (!chapters.length) return null;

  const counts = new Map<number, number>();
  for (const link of links) {
    const id = link.from_kind === "entity" && link.from_id === entityId && link.to_kind === "chapter" ? link.to_id
      : link.to_kind === "entity" && link.to_id === entityId && link.from_kind === "chapter" ? link.from_id
        : null;
    if (id !== null) counts.set(id, (counts.get(id) || 0) + 1);
  }

  const items = chapters
    .map((chapter, index) => ({
      chapter,
      index: index + 1,
      count: counts.get(chapter.id) || 0,
    }))
    .filter((row) => row.count > 0);

  const totalMentions = items.reduce((sum, row) => sum + row.count, 0);
  const countLabel = `${totalMentions} ${totalMentions === 1 ? "mention" : "mentions"}`;

  return (
    <div className={`hw-sm-mentions${open ? " is-open" : ""}`}>
      <button
        type="button"
        className="hw-sm-mentions-toggle"
        aria-expanded={open}
        aria-label={`Mentions: ${countLabel}`}
        onClick={() => setOpen((v) => !v)}
      >
        <span className="hw-sm-mentions-label">
          <strong>{countLabel}</strong>
          {items.length > 0 && (
            <small>across {items.length} {items.length === 1 ? "chapter" : "chapters"}</small>
          )}
        </span>
        <svg className="hw-sm-mentions-chev" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <polyline points="6 9 12 15 18 9" />
        </svg>
      </button>
      {open && (
        <div className="hw-sm-mentions-drop" role="region" aria-label="Chapter mentions">
          {items.length === 0 ? (
            <p className="hw-sm-mentions-empty">No chapter mentions yet.</p>
          ) : (
            <ul className="hw-sm-mentions-list">
              {items.map(({ chapter, index, count }) => (
                <li key={chapter.id}>
                  <button
                    type="button"
                    className="hw-sm-mentions-row"
                    onClick={() => onOpen(chapter.id)}
                  >
                    <span className="hw-sm-mentions-ch">
                      <small>Ch. {index}</small>
                      <span>{chapter.title || `Chapter ${index}`}</span>
                    </span>
                    <span className="hw-sm-mentions-count">{count}×</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}

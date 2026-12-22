import { useEffect, useRef, useState } from "react";
import "./StoryTagPicker.css";

export type TaggedStoryOption = {
  id: number;
  title: string;
  cover?: string;
  author?: string;
  genre?: string;
};

type StoryTagPickerProps = {
  restUrl?: string;
  value: TaggedStoryOption | null;
  onChange: (story: TaggedStoryOption | null) => void;
};

export function StoryTagPicker({ restUrl, value, onChange }: StoryTagPickerProps) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<TaggedStoryOption[]>([]);
  const [loading, setLoading] = useState(false);
  const wrapRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onDocDown = (event: MouseEvent) => {
      if (wrapRef.current && !wrapRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener("mousedown", onDocDown);
    return () => document.removeEventListener("mousedown", onDocDown);
  }, [open]);

  useEffect(() => {
    if (!open) return;
    let cancelled = false;
    const timer = window.setTimeout(async () => {
      setLoading(true);
      try {
        const base = String(restUrl || "/wp-json/").replace(/\/?$/, "/");
        const params = new URLSearchParams({ per_page: "8" });
        if (query.trim()) params.set("search", query.trim());
        const res = await fetch(`${base}hw/v1/explore/stories?${params.toString()}`, {
          credentials: "same-origin",
        });
        if (!res.ok) throw new Error("fetch_failed");
        const data = (await res.json()) as {
          items?: Array<{
            id?: number;
            title?: string;
            card?: { cover?: string; author?: string; genre?: string };
          }>;
        };
        if (cancelled) return;
        const mapped = (data.items || [])
          .filter((item) => Number(item.id) > 0 && item.title)
          .map((item) => ({
            id: Number(item.id),
            title: String(item.title || ""),
            cover: item.card?.cover ? String(item.card.cover) : "",
            author: item.card?.author ? String(item.card.author) : "",
            genre: item.card?.genre ? String(item.card.genre) : "",
          }));
        setResults(mapped);
      } catch {
        if (!cancelled) setResults([]);
      } finally {
        if (!cancelled) setLoading(false);
      }
    }, 180);
    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [open, query, restUrl]);

  if (value) {
    return (
      <div className="hw-story-tag-chip">
        {value.cover ? <img src={value.cover} alt="" className="hw-story-tag-chip__cov" /> : null}
        <span className="hw-story-tag-chip__title">{value.title}</span>
        <button
          type="button"
          className="hw-story-tag-chip__rm"
          aria-label={`Remove tagged story ${value.title}`}
          onClick={() => onChange(null)}
        >
          ×
        </button>
      </div>
    );
  }

  return (
    <div className="hw-story-tag-picker" ref={wrapRef}>
      <button
        type="button"
        className={`md-chip hw-story-tag-trigger${open ? " is-open" : ""}`}
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
      >
        + Tag a story
      </button>
      {open ? (
        <div className="hw-story-tag-pop" role="dialog" aria-label="Tag a story">
          <input
            type="search"
            className="hw-story-tag-search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Search published stories…"
            autoFocus
          />
          <div className="hw-story-tag-list" role="listbox">
            {loading ? (
              <p className="hw-story-tag-empty">Searching…</p>
            ) : results.length === 0 ? (
              <p className="hw-story-tag-empty">No matching stories.</p>
            ) : (
              results.map((story) => (
                <button
                  key={story.id}
                  type="button"
                  role="option"
                  className="hw-story-tag-opt"
                  onClick={() => {
                    onChange(story);
                    setOpen(false);
                    setQuery("");
                  }}
                >
                  {story.cover ? (
                    <img src={story.cover} alt="" className="hw-story-tag-opt__cov" />
                  ) : (
                    <span className="hw-story-tag-opt__ph" aria-hidden="true">
                      {story.title.slice(0, 1).toUpperCase()}
                    </span>
                  )}
                  <span className="hw-story-tag-opt__meta">
                    <strong>{story.title}</strong>
                    {story.author || story.genre ? (
                      <small>{[story.author, story.genre].filter(Boolean).join(" · ")}</small>
                    ) : null}
                  </span>
                </button>
              ))
            )}
          </div>
        </div>
      ) : null}
    </div>
  );
}

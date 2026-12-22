import { useMemo, useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { kindLabel, linkedTo } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import { FeatureTag } from "../views/FeatureTag";

type SplitReferencePaneProps = {
  boot: StoryManagerBoot;
  currentChapterId: number;
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  onLink?: (entityId: number) => void;
  onUnlink?: (linkId: number) => void;
  onOpenChapter?: (chapterId: number) => void;
  onOpenDossier: (kind: string, id: number) => void;
  onClose: () => void;
};

const HIDDEN_TYPES = new Set(["timeline_event", "map", "map_marker", "outline_stage", "outline_item", "piece_folder"]);
const TRAIT_KEYS: [string, string][] = [
  ["role", "Role"],
  ["age", "Age"],
  ["pronouns", "Pronouns"],
  ["appearance", "Appearance"],
  ["motivation", "Motivation"],
  ["flaw", "Flaw"],
];

function portraitFor(entity: EntityRow): string {
  return (
    entity.attrs.portrait_url ||
    entity.attrs.avatar_url ||
    entity.attrs.image_url ||
    entity.attrs.photo_url ||
    ""
  );
}

function initialsFor(name: string): string {
  const parts = (name || "?").trim().split(/\s+/).filter(Boolean);
  if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
  return (parts[0] || "?").slice(0, 2).toUpperCase();
}

function EntityGlyph({ type }: { type: string }) {
  if (type === "location") {
    return (
      <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
        <path d="M10 17s5-4.4 5-8.5a5 5 0 1 0-10 0C5 12.6 10 17 10 17z" />
        <circle cx="10" cy="8.5" r="1.8" />
      </svg>
    );
  }
  if (type === "plot_thread") {
    return (
      <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
        <path d="M3 10h4l2-5 2 10 2-5h4" />
      </svg>
    );
  }
  return (
    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
      <circle cx="10" cy="7" r="3.2" />
      <path d="M4.2 16.5c.8-3 2.9-4.5 5.8-4.5s5 1.5 5.8 4.5" />
    </svg>
  );
}

export function SplitReferencePane({
  currentChapterId,
  chapters,
  entities,
  notes,
  links,
  onLink,
  onUnlink,
  onOpenChapter,
  onOpenDossier,
}: SplitReferencePaneProps) {
  const [query, setQuery] = useState("");
  const [expandedId, setExpandedId] = useState<number | null>(null);
  const [pickId, setPickId] = useState("");

  const indexEntries = useMemo(
    () => entities.filter((row) => row.attrs?.kind !== "axis_scale" && !HIDDEN_TYPES.has(row.entity_type)),
    [entities],
  );

  // Links attached to the active chapter (both @-mentions `appears` and manual `related` links).
  const chapterLinkByEntity = useMemo(() => {
    const map = new Map<number, { linkId: number; role: string }>();
    for (const link of links) {
      const chId = link.from_kind === "chapter" ? link.from_id : link.to_kind === "chapter" ? link.to_id : 0;
      const entId = link.from_kind === "entity" ? link.from_id : link.to_kind === "entity" ? link.to_id : 0;
      if (chId === currentChapterId && entId > 0) {
        map.set(entId, { linkId: link.id, role: link.link_role });
      }
    }
    return map;
  }, [links, currentChapterId]);

  // All chapters each entity appears in (folded from the old Appearances section).
  const chaptersByEntity = useMemo(() => {
    const map = new Map<number, ChapterRow[]>();
    const chapterMap = new Map(chapters.map((c) => [c.id, c]));
    for (const link of links) {
      const chId = link.from_kind === "chapter" ? link.from_id : link.to_kind === "chapter" ? link.to_id : 0;
      const entId = link.from_kind === "entity" ? link.from_id : link.to_kind === "entity" ? link.to_id : 0;
      if (chId <= 0 || entId <= 0) continue;
      const ch = chapterMap.get(chId);
      if (!ch) continue;
      const list = map.get(entId) || [];
      if (!list.some((item) => item.id === ch.id)) {
        list.push(ch);
        map.set(entId, list);
      }
    }
    return map;
  }, [links, chapters]);

  const sortedEntries = useMemo(() => {
    const q = query.trim().toLowerCase();
    return indexEntries
      .filter((row) => !q || (row.name || "").toLowerCase().includes(q) || (row.summary || "").toLowerCase().includes(q))
      .sort((a, b) => {
        const aIn = chapterLinkByEntity.has(a.id) ? 0 : 1;
        const bIn = chapterLinkByEntity.has(b.id) ? 0 : 1;
        if (aIn !== bIn) return aIn - bIn;
        return (a.name || "").localeCompare(b.name || "");
      });
  }, [indexEntries, query, chapterLinkByEntity]);

  const unlinkedOptions = useMemo(
    () => indexEntries.filter((row) => !chapterLinkByEntity.has(row.id)),
    [indexEntries, chapterLinkByEntity],
  );

  return (
    <aside className="hw-sm-ref-pane hw-sm-ref-pane--cards" aria-label="References">
      <div className="hw-sm-ref-tools">
        <input
          type="search"
          className="hw-sm-ref-search"
          value={query}
          placeholder="Filter references…"
          aria-label="Filter references"
          onChange={(event) => setQuery(event.target.value)}
        />
        {onLink && unlinkedOptions.length > 0 ? (
          <div className="hw-sm-ref-linkbar">
            <select
              aria-label="Link an entry to this chapter"
              value={pickId}
              onChange={(event) => setPickId(event.target.value)}
            >
              <option value="">Link to chapter…</option>
              {unlinkedOptions.map((row) => (
                <option key={row.id} value={String(row.id)}>
                  {row.name || "Untitled"} · {row.entity_type === "location" ? "Place" : kindLabel(row.entity_type)}
                </option>
              ))}
            </select>
            <button
              type="button"
              className="hw-sm-btn"
              disabled={!pickId}
              onClick={() => {
                if (!pickId) return;
                onLink(Number(pickId));
                setExpandedId(Number(pickId));
                setPickId("");
              }}
            >
              Link
            </button>
          </div>
        ) : null}
      </div>

      <div className="hw-sm-ref-cards">
        {sortedEntries.length === 0 ? (
          <p className="hw-sm-meta">No matching references yet.</p>
        ) : (
          sortedEntries.map((entity) => {
            const expanded = expandedId === entity.id;
            const photo = portraitFor(entity);
            const chLink = chapterLinkByEntity.get(entity.id);
            const appearances = chaptersByEntity.get(entity.id) || [];
            const typeText = entity.entity_type === "location" ? "Place" : kindLabel(entity.entity_type);
            const roleText = entity.attrs.role || "";
            const relatedEntities = expanded
              ? linkedTo(links, "entity", entity.id, chapters, entities, notes).filter(
                  (ref) => ref.kind !== "chapter" && ref.kind !== "note" && ref.id !== entity.id,
                )
              : [];

            return (
              <article
                key={entity.id}
                className={`hw-sm-ref-card${expanded ? " is-open" : ""}${chLink ? " is-linked" : ""}`}
              >
                <button
                  type="button"
                  className="hw-sm-ref-card__head"
                  aria-expanded={expanded}
                  onClick={() => setExpandedId(expanded ? null : entity.id)}
                >
                  <span className={`hw-sm-ref-card__av${photo ? " has-photo" : ""}`}>
                    {photo ? (
                      <img src={photo} alt="" loading="lazy" />
                    ) : entity.entity_type === "character" ? (
                      <span>{initialsFor(entity.name || "")}</span>
                    ) : (
                      <EntityGlyph type={entity.entity_type} />
                    )}
                  </span>
                  <span className="hw-sm-ref-card__info">
                    <strong>{entity.name || "Untitled"}</strong>
                    <em>{[roleText || typeText, appearances.length ? `${appearances.length} ch.` : ""].filter(Boolean).join(" · ")}</em>
                  </span>
                  {chLink ? <span className="hw-sm-ref-card__pill">{chLink.role === "appears" ? "In chapter" : "Linked"}</span> : null}
                </button>

                {expanded ? (
                  <div className="hw-sm-ref-sheet">
                    <div className="hw-sm-ref-sheet__top">
                      <FeatureTag attrs={entity.attrs} />
                      <div className="hw-sm-ref-sheet__acts">
                        <button type="button" className="hw-sm-btn" onClick={() => onOpenDossier(entity.entity_type, entity.id)}>
                          Dossier
                        </button>
                        {chLink && chLink.role !== "appears" && onUnlink ? (
                          <button type="button" className="hw-sm-textbtn" onClick={() => onUnlink(chLink.linkId)}>
                            Unlink
                          </button>
                        ) : !chLink && onLink ? (
                          <button type="button" className="hw-sm-textbtn" onClick={() => onLink(entity.id)}>
                            Link
                          </button>
                        ) : null}
                      </div>
                    </div>

                    {entity.summary ? <p className="hw-sm-ref-summary">{entity.summary}</p> : null}

                    {entity.entity_type === "character" && TRAIT_KEYS.some(([k]) => entity.attrs[k]) ? (
                      <dl className="hw-sm-ref-traits">
                        {TRAIT_KEYS.filter(([k]) => entity.attrs[k]).map(([k, label]) => (
                          <div key={k} className="hw-sm-ref-trait">
                            <dt>{label}</dt>
                            <dd>{entity.attrs[k]}</dd>
                          </div>
                        ))}
                      </dl>
                    ) : null}

                    {entity.body ? <p className="hw-sm-ref-prose">{entity.body}</p> : null}

                    {appearances.length > 0 ? (
                      <div className="hw-sm-ref-sub">
                        <h4>Appearances</h4>
                        <ul className="hw-sm-ref-chips">
                          {appearances.map((ch) => (
                            <li key={ch.id}>
                              <button
                                type="button"
                                className={`hw-sm-ref-chip${ch.id === currentChapterId ? " is-here" : ""}`}
                                onClick={() => onOpenChapter?.(ch.id)}
                              >
                                {ch.title || "Untitled chapter"}
                              </button>
                            </li>
                          ))}
                        </ul>
                      </div>
                    ) : null}

                    {relatedEntities.length > 0 ? (
                      <div className="hw-sm-ref-sub">
                        <h4>Connections</h4>
                        <ul className="hw-sm-ref-chips">
                          {relatedEntities.map((rel) => (
                            <li key={`${rel.kind}-${rel.id}`}>
                              <button
                                type="button"
                                className="hw-sm-ref-chip"
                                onClick={() => setExpandedId(rel.id)}
                              >
                                {rel.title}
                              </button>
                            </li>
                          ))}
                        </ul>
                      </div>
                    ) : null}
                  </div>
                ) : null}
              </article>
            );
          })
        )}
      </div>
    </aside>
  );
}

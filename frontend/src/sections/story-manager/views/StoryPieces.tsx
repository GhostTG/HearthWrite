import { lazy, Suspense, useMemo, useState } from "react";
import { flattenChapters, kindLabel, noteChapterId, noteTitle, publicationLabel, relativeTime } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow, NoteRow } from "../types";
import { FeatureTag } from "./FeatureTag";
import { ComponentDossier } from "./ComponentDossier";
import NoteBody, { type NoteFormat } from "./NoteBody";
import "./story-pieces.css";

const RelationshipWeb = lazy(() => import("../bible/RelationshipWeb").then((m) => ({ default: m.RelationshipWeb })));
const CrossRefAudit = lazy(() => import("../bible/CrossRefAudit").then((m) => ({ default: m.CrossRefAudit })));

type PieceKind = "chapter" | "note" | "entity";

type Piece = {
  key: string;
  kind: PieceKind;
  id: number;
  title: string;
  blurb: string;
  attrs?: Record<string, string>;
  note?: NoteRow;
};

type Group = { id: string; label: string; items: Piece[] };

const HIDDEN = new Set(["timeline_event", "map", "map_marker"]);
const noteFormatting: NoteFormat[] = ["B", "I", "H2", "List", "Quote"];

function chapterPiece(row: { id: number; title: string; summary?: string; purpose?: string; status: string; word_count?: number }): Piece {
  const words = row.word_count ? `${row.word_count.toLocaleString()} words` : "";
  return {
    key: `chapter:${row.id}`,
    kind: "chapter",
    id: row.id,
    title: row.title || "Untitled chapter",
    blurb: [publicationLabel(row.status), words, row.summary || row.purpose || ""].filter(Boolean).join(" · "),
  };
}

function notePiece(row: NoteRow): Piece {
  const preview = document.createElement("template");
  preview.innerHTML = row.body;
  preview.content.querySelectorAll("script, style").forEach((node) => node.remove());
  return {
    key: `note:${row.id}`,
    kind: "note",
    id: row.id,
    title: noteTitle(row),
    blurb: preview.content.textContent?.trim().slice(0, 140) || "Empty note",
    note: row,
  };
}

function entityPiece(row: EntityRow): Piece {
  return {
    key: `entity:${row.id}`,
    kind: "entity",
    id: row.id,
    title: row.name || "Untitled",
    blurb: [row.summary, row.body].filter(Boolean).join(" "),
    attrs: row.attrs,
  };
}

function matches(piece: Piece, query: string) {
  if (!query) return true;
  return `${piece.title} ${piece.attrs?.feature_tag || ""} ${piece.blurb}`.toLowerCase().includes(query);
}

export function StoryPieces({ onNewComponent }: { onNewComponent: () => void }) {
  const desk = useDesk();
  const { payload, categories, chapterHtml, loadedChapter, notesFocusId, entityId } = desk;
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState("all");
  const [view, setView] = useState<"list" | "web" | "audit">("list");
  const [openKey, setOpenKey] = useState("");
  const pinKey = `hw-sm-note-pins:${desk.boot.storyId}`;
  const [pinned, setPinned] = useState(() => {
    try {
      return new Set((window.localStorage.getItem(pinKey) || "").split(",").filter(Boolean).map(Number));
    } catch (error) {
      console.warn("Story Manager could not load note pins.", error);
      return new Set<number>();
    }
  });
  const chapters = useMemo(() => flattenChapters(payload.tree), [payload.tree]);

  function togglePin(id: number) {
    const next = new Set(pinned);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    try {
      window.localStorage.setItem(pinKey, [...next].join(","));
      setPinned(next);
    } catch (error) {
      desk.fail(error);
    }
  }

  const groups = useMemo(() => {
    const entities = payload.entities.filter((row) => row.attrs?.kind !== "axis_scale" && !HIDDEN.has(row.entity_type));
    const byType = (type: string) => entities.filter((row) => row.entity_type === type).map(entityPiece);
    const known = new Set(categories);
    const rows: Group[] = [
      { id: "note", label: "Notes", items: payload.notes.slice().sort((a, b) => b.updated_at.localeCompare(a.updated_at)).map(notePiece) },
      { id: "character", label: "Characters", items: byType("character") },
      { id: "location", label: "Places", items: byType("location") },
      { id: "chapter", label: "Chapters", items: chapters.map(chapterPiece) },
      ...(byType("plot_thread").length ? [{ id: "plot_thread", label: "Threads", items: byType("plot_thread") }] : []),
    ];
    for (const category of payload.index_categories || []) {
      const items = rows.find((row) => row.id === category.feature_type)?.items || [];
      const memberIds = new Set(category.items);
      rows.push({ id: `index:${category.id}`, label: category.name, items: items.filter((item) => memberIds.has(item.id)) });
    }
    categories.forEach((name) => {
      rows.push({
        id: `world:${name}`,
        label: name,
        items: entities.filter((row) => row.entity_type === "world_entry" && (row.attrs?.category || "") === name).map(entityPiece),
      });
    });
    const looseLore = entities.filter((row) => row.entity_type === "world_entry" && !known.has(row.attrs?.category || ""));
    if (looseLore.length) rows.push({ id: "world:other", label: "Other entries", items: looseLore.map(entityPiece) });
    const outline = entities.filter((row) => row.entity_type === "outline_item" || row.entity_type === "outline_stage");
    if (outline.length) rows.push({ id: "outline", label: "Outline", items: outline.map(entityPiece) });
    const used = new Set(["character", "location", "plot_thread", "world_entry", "outline_item", "outline_stage"]);
    const extras = new Map<string, EntityRow[]>();
    entities.forEach((row) => {
      if (used.has(row.entity_type)) return;
      const list = extras.get(row.entity_type) || [];
      list.push(row);
      extras.set(row.entity_type, list);
    });
    extras.forEach((list, type) => rows.push({ id: type, label: kindLabel(type), items: list.map(entityPiece) }));
    return rows;
  }, [categories, chapters, payload.entities, payload.index_categories, payload.notes]);

  const needle = query.trim().toLowerCase();
  const activeFilter = groups.some((group) => group.id === filter) ? filter : "all";
  const total = groups.reduce((count, group) => count + (group.id.startsWith("index:") ? 0 : group.items.length), 0);
  const shown = groups
    .filter((group) => activeFilter === "all" ? !group.id.startsWith("index:") : group.id === activeFilter)
    .map((group) => ({ ...group, items: group.items.filter((item) => matches(item, needle)) }))
    .filter((group) => group.items.length)
    .flatMap((group) => group.items[0]?.kind !== "note" ? [group] : [
      { id: "pinned", label: "Pinned", items: group.items.filter((item) => pinned.has(item.id)) },
      { id: "recent", label: "Recent", items: group.items.filter((item) => !pinned.has(item.id)) },
    ].filter((section) => section.items.length));

  const selectedKey = entityId ? `entity:${entityId}` : notesFocusId ? `note:${notesFocusId}` : openKey;
  const open = groups.flatMap((group) => group.items).find((item) => item.key === selectedKey) || null;
  const entity = open?.kind === "entity" ? payload.entities.find((row) => row.id === open.id) : undefined;

  function choose(item: Piece) {
    setOpenKey(item.key);
    if (item.kind !== "note") desk.patch({ notesFocusId: null });
    if (item.kind === "chapter") {
      desk.openRecord("chapter", item.id);
      return;
    }
    if (item.kind === "note") {
      desk.openRecord("note", item.id);
      return;
    }
    const row = payload.entities.find((entity) => entity.id === item.id);
    if (row) desk.openRecord(row.entity_type, row.id, row);
  }

  return (
    <div className="hw-sm-pieces">
      <header className="hw-sm-pieces-head">
        <div className="hw-sm-pieces-line">
          <h2>Pieces</h2>
          <div className="seg" role="tablist" aria-label="Pieces view">
            {([["list", "Entries"], ["web", "Relationship web"], ["audit", "Audit"]] as const).map(([id, label]) => (
              <button
                key={id}
                type="button"
                role="tab"
                aria-selected={view === id}
                className={view === id ? "on" : undefined}
                onClick={() => setView(id)}
              >
                {label}
              </button>
            ))}
          </div>
          <div className="hw-sm-pieces-actions">
            {view === "list" && (
              <input
                type="search"
                value={query}
                placeholder="Search pieces"
                aria-label="Search pieces"
                onChange={(event) => setQuery(event.target.value)}
              />
            )}
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onNewComponent}>+ New component</button>
          </div>
        </div>
        {view === "list" && (
          <div className="hw-sm-pieces-segments" role="group" aria-label="Filter by piece type">
            <button type="button" aria-pressed={activeFilter === "all"} onClick={() => setFilter("all")}>All · {total}</button>
            {groups.map((group) => (
              <button key={group.id} type="button" aria-pressed={activeFilter === group.id} onClick={() => setFilter(group.id)}>{group.label} · {group.items.length}</button>
            ))}
          </div>
        )}
      </header>
      {view === "web" ? (
        <Suspense fallback={<p className="hw-sm-pieces-empty" role="status">Loading relationship web…</p>}>
          <RelationshipWeb
            onOpenEntity={(kind, id) => {
              setView("list");
              setOpenKey(`entity:${id}`);
              desk.openRecord(kind, id);
            }}
          />
        </Suspense>
      ) : view === "audit" ? (
        <Suspense fallback={<p className="hw-sm-pieces-empty" role="status">Running cross-reference audit…</p>}>
          <CrossRefAudit
            onOpenEntity={(kind, id) => {
              setView("list");
              setOpenKey(`entity:${id}`);
              desk.openRecord(kind, id);
            }}
          />
        </Suspense>
      ) : (
      <div className="hw-sm-pieces-board">
        <div className="hw-sm-pieces-groups">
          {shown.length === 0 ? <p className="hw-sm-pieces-empty">Nothing matches.</p> : shown.map((group) => (
            <section key={group.id} className="hw-sm-pieces-group" aria-label={group.label}>
              <h3>{group.label} <span>{group.items.length}</span></h3>
                <ul>
                  {group.items.map((item) => {
                    const attached = item.note ? chapters.find((chapter) => chapter.id === noteChapterId(payload.links, item.id)) : undefined;
                    return (
                    <li key={item.key}>
                      <button type="button" aria-current={item.key === selectedKey ? "true" : undefined} onClick={() => choose(item)}>
                        <span className="hw-sm-pieces-line">
                          <strong>{item.title}</strong>
                          <FeatureTag attrs={item.attrs} />
                          {item.note?.updated_at && <small>{relativeTime(item.note.updated_at)}</small>}
                        </span>
                        {item.kind !== "entity" && <span className="hw-sm-pieces-excerpt">{item.blurb}</span>}
                        {attached && <small>{attached.title || "Untitled chapter"}</small>}
                      </button>
                    </li>
                    );
                  })}
                </ul>
            </section>
          ))}
        </div>
        {entity ? <ComponentDossier key={entity.id} entity={entity} />
          : open?.note ? <NoteReader key={open.key} note={open.note} pinned={pinned.has(open.id)} onPin={() => togglePin(open.id)} />
          : <PieceReader
          key={open?.key || "none"}
          piece={open}
          chapterHtml={open?.kind === "chapter" && loadedChapter === open.id ? chapterHtml : ""}
          chapterReady={open?.kind === "chapter" && loadedChapter === open.id}
        />}
      </div>
      )}
    </div>
  );
}

function PieceReader({
  piece,
  chapterHtml,
  chapterReady,
}: {
  piece: Piece | null;
  chapterHtml: string;
  chapterReady: boolean;
}) {
  const desk = useDesk();
  if (!piece) {
    return (
      <article className="hw-sm-pieces-read" aria-label="Workspace" />
    );
  }
  if (piece.kind === "chapter") {
    const row = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === piece.id);
    return (
      <article className="hw-sm-pieces-read">
        <h2>{row?.title || piece.title}</h2>
        <p className="hw-sm-pieces-meta">{row ? chapterPiece(row).blurb : piece.blurb}</p>
        <label className="hw-sm-field">
          <span>Summary</span>
          <textarea
            key={`${piece.id}:${row?.summary || ""}`}
            defaultValue={row?.summary || ""}
            aria-label="Chapter summary"
            onBlur={(event) => {
              if (!row || event.target.value === (row.summary || "")) return;
              void desk.saveChapterMeta(piece.id, event.target.value).catch(desk.fail);
            }}
          />
        </label>
        {chapterReady ? (
          <div className="hw-sm-page-preview">
            <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: chapterHtml || "<p>This chapter is empty.</p>" }} />
          </div>
        ) : <p className="hw-sm-pieces-empty">Opening the chapter…</p>}
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => desk.goMode("write")}>Edit Chapter</button>
      </article>
    );
  }
  return null;
}

function NoteReader({ note, pinned, onPin }: { note: NoteRow; pinned: boolean; onPin: () => void }) {
  const desk = useDesk();
  const [draft, setDraft] = useState(note);
  const [busy, setBusy] = useState(false);
  const [command, setCommand] = useState<{ format: NoteFormat }>();
  const attached = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === noteChapterId(desk.payload.links, note.id));
  async function save() {
    setBusy(true);
    try {
      const saved = await desk.saveChapterNote(draft);
      if (!saved) throw new Error("The saved note could not be loaded.");
      setDraft(saved);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="hw-sm-pieces-read hw-sm-note-studio" onSubmit={(event) => { event.preventDefault(); void save(); }}>
      <div className="hw-sm-pieces-line hw-sm-note-bar">
        <div className="hw-sm-pieces-segments" role="group" aria-label="Note formatting">
          {noteFormatting.map((format) => (
            <button key={format} type="button" disabled={busy} aria-label={format === "B" ? "Bold" : format === "I" ? "Italic" : format === "H2" ? "Heading" : format}
              onMouseDown={(event) => event.preventDefault()} onClick={() => setCommand({ format })}>{format}</button>
          ))}
        </div>
        <div className="hw-sm-pieces-actions">
          <button type="button" className="hw-sm-btn" aria-pressed={pinned} onClick={onPin}>{pinned ? "Unpin" : "Pin"}</button>
          <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => desk.deleteNote(note)}>Delete</button>
          <button className="hw-sm-btn" disabled={busy || (draft.title === note.title && draft.body === note.body)}>{busy ? "Saving…" : "Save"}</button>
        </div>
      </div>
      <input className="hw-sm-pieces-title" aria-label="Note title" placeholder="Untitled note" readOnly={busy} value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
      <div className="hw-sm-pieces-meta">
        {attached && <span>{attached.title || "Untitled chapter"} · </span>}
        {note.updated_at && <span>Edited {relativeTime(note.updated_at)}</span>}
      </div>
      <div inert={busy}><NoteBody body={draft.body} command={command} onChange={(body) => setDraft((current) => ({ ...current, body }))} /></div>
    </form>
  );
}

import { useMemo, useState, type ReactNode } from "react";
import { flattenChapters, kindLabel, noteChapterId, noteTitle, publicationLabel } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow, NoteRow } from "../types";
import "./story-pieces.css";

type PieceKind = "chapter" | "note" | "entity";

type Piece = {
  key: string;
  kind: PieceKind;
  id: number;
  title: string;
  blurb: string;
};

type Group = { id: string; label: string; items: Piece[] };

const HIDDEN = new Set(["timeline_event", "map", "map_marker"]);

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
  };
}

function entityPiece(row: EntityRow): Piece {
  return {
    key: `entity:${row.id}`,
    kind: "entity",
    id: row.id,
    title: row.name || "Untitled",
    blurb: [row.summary, row.body].filter(Boolean).join(" "),
  };
}

function matches(piece: Piece, query: string) {
  if (!query) return true;
  return `${piece.title} ${piece.blurb}`.toLowerCase().includes(query);
}

export function StoryPieces({ characterEditor }: { characterEditor?: ReactNode }) {
  const desk = useDesk();
  const { payload, categories, chapterHtml, loadedChapter, notesFocusId, entityId } = desk;
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState("all");
  const [openKey, setOpenKey] = useState("");

  const groups = useMemo(() => {
    const entities = payload.entities.filter((row) => row.attrs?.kind !== "axis_scale" && !HIDDEN.has(row.entity_type));
    const byType = (type: string) => entities.filter((row) => row.entity_type === type).map(entityPiece);
    const known = new Set(categories);
    const rows: Group[] = [
      { id: "chapter", label: "Chapters", items: flattenChapters(payload.tree).map(chapterPiece) },
      { id: "note", label: "Notes", items: payload.notes.map(notePiece) },
      { id: "character", label: "Characters", items: byType("character") },
      { id: "location", label: "Places", items: byType("location") },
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
  }, [categories, payload.entities, payload.index_categories, payload.notes, payload.tree]);

  const needle = query.trim().toLowerCase();
  const activeFilter = groups.some((group) => group.id === filter) ? filter : "all";
  const shown = groups
    .filter((group) => activeFilter === "all" ? !group.id.startsWith("world:") || group.items.length > 0 : group.id === activeFilter)
    .map((group) => ({ ...group, items: group.items.filter((item) => matches(item, needle)) }))
    .filter((group) => activeFilter !== "all" || !needle || group.items.length > 0);

  const selectedKey = entityId ? `entity:${entityId}` : notesFocusId ? `note:${notesFocusId}` : openKey;
  const open = groups.flatMap((group) => group.items).find((item) => item.key === selectedKey) || null;

  function choose(item: Piece) {
    setOpenKey(item.key);
    if (item.kind !== "note") desk.patch({ notesFocusId: null });
    if (item.kind === "chapter") {
      void desk.openChapter(item.id, { keepMode: true }).catch(desk.fail);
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
        <h2>Pieces</h2>
        <p>Every note, chapter, character, place, and other piece of this story.</p>
        <div className="hw-sm-pieces-tools">
          <input
            type="search"
            value={query}
            placeholder="Search pieces"
            aria-label="Search pieces"
            onChange={(event) => setQuery(event.target.value)}
          />
          <select aria-label="Piece type" value={activeFilter} onChange={(event) => setFilter(event.target.value)}>
            <option value="all">All types</option>
            {groups.map((group) => (
              <option key={group.id} value={group.id}>{group.label} ({group.items.length})</option>
            ))}
          </select>
        </div>
      </header>
      <div className="hw-sm-pieces-board">
        <div className="hw-sm-pieces-groups">
          {shown.length === 0 ? <p className="hw-sm-pieces-empty">Nothing matches.</p> : shown.map((group) => (
            <section key={group.id} className="hw-sm-pieces-group" aria-label={group.label}>
              <h3><button type="button" className="hw-sm-pieces-category" aria-pressed={activeFilter === group.id} onClick={() => setFilter(activeFilter === group.id ? "all" : group.id)}>{group.label} <b>{group.items.length}</b></button></h3>
              {group.items.length === 0 ? <p className="hw-sm-pieces-empty">None yet</p> : (
                <ul>
                  {group.items.map((item) => (
                    <li key={item.key}>
                      <button type="button" aria-current={item.key === selectedKey ? "true" : undefined} onClick={() => choose(item)}>
                        <strong>{item.title}</strong>
                        <span>{item.blurb}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </section>
          ))}
        </div>
        {open?.kind === "entity" && payload.entities.some((row) => row.id === open.id && row.entity_type === "character") && characterEditor ? (
          <article className="hw-sm-pieces-read hw-sm-pieces-character">{characterEditor}</article>
        ) : <PieceReader
          key={open?.key || "none"}
          piece={open}
          chapterHtml={open?.kind === "chapter" && loadedChapter === open.id ? chapterHtml : ""}
          chapterReady={open?.kind === "chapter" && loadedChapter === open.id}
        />}
      </div>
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
      <article className="hw-sm-pieces-read">
        <p className="hw-sm-pieces-empty">Choose a piece to read it in full.</p>
      </article>
    );
  }
  if (piece.kind === "chapter") {
    const row = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === piece.id);
    return (
      <article className="hw-sm-pieces-read">
        <p className="hw-sm-pieces-kicker">Chapter</p>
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
  if (piece.kind === "note") {
    const note = desk.payload.notes.find((row) => row.id === piece.id);
    if (!note) return <article className="hw-sm-pieces-read"><p className="hw-sm-pieces-empty">This note is no longer on the story.</p></article>;
    return <NoteReader note={note} />;
  }
  const entity = desk.payload.entities.find((row) => row.id === piece.id);
  if (!entity) return <article className="hw-sm-pieces-read"><p className="hw-sm-pieces-empty">This piece is no longer on the story.</p></article>;
  return <EntityReader entity={entity} />;
}

function NoteReader({ note }: { note: NoteRow }) {
  const desk = useDesk();
  const chapterId = noteChapterId(desk.payload.links, note.id) || flattenChapters(desk.payload.tree)[0]?.id || 0;
  function save(title: string, body: string) {
    if (title === note.title && body === note.body) return;
    void desk.saveChapterNote({ ...note, title: title || noteTitle(note), body }, chapterId).catch(desk.fail);
  }
  return (
    <article className="hw-sm-pieces-read">
      <p className="hw-sm-pieces-kicker">Note</p>
      <label className="hw-sm-field">
        <span>Title</span>
        <input aria-label="Note title" defaultValue={note.title} onBlur={(event) => save(event.target.value, note.body)} />
      </label>
      <label className="hw-sm-field">
        <span>Note</span>
        <textarea aria-label="Note" defaultValue={note.body} placeholder="Nothing written yet." onBlur={(event) => save(note.title, event.target.value)} />
      </label>
    </article>
  );
}

function EntityReader({ entity }: { entity: EntityRow }) {
  const desk = useDesk();
  function save(patch: Partial<Pick<EntityRow, "name" | "summary" | "body">>) {
    const next = {
      name: patch.name ?? entity.name,
      summary: patch.summary ?? entity.summary,
      body: patch.body ?? entity.body,
    };
    if (next.name === entity.name && next.summary === entity.summary && next.body === entity.body) return;
    void desk.saveEntity({ ...entity, ...next, name: next.name.trim() || entity.name }, false).catch(desk.fail);
  }
  const label = entity.entity_type === "location" ? "Place" : entity.entity_type === "world_entry" ? (entity.attrs?.category || "Entry") : kindLabel(entity.entity_type);
  return (
    <article className="hw-sm-pieces-read">
      <p className="hw-sm-pieces-kicker">{label}</p>
      <label className="hw-sm-field">
        <span>Name</span>
        <input aria-label="Name" defaultValue={entity.name} onBlur={(event) => save({ name: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>Summary</span>
        <textarea aria-label="Summary" defaultValue={entity.summary} onBlur={(event) => save({ summary: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>In full</span>
        <textarea aria-label="In full" defaultValue={entity.body} placeholder="Nothing written yet." onBlur={(event) => save({ body: event.target.value })} />
      </label>
    </article>
  );
}

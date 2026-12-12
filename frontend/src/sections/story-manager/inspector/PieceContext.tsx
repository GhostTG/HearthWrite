import { useState } from "react";
import { useDesk } from "../deskContext";
import { CHAPTER_NOTE_ROLE, flattenChapters, kindLabel, linkedTo, linkBetween, noteChapterId } from "../format";
import type { EntityRow, NoteRow } from "../types";
import { ChapterAppearanceGraph } from "./ChapterAppearanceGraph";
import { LinkPicker } from "./LinkRows";
import "../views/story-pieces.css";

export default function PieceContext({ entity, note }: { entity?: EntityRow; note?: NoteRow }) {
  const desk = useDesk();
  const { tree, entities, links, notes } = desk.payload;
  const [attaching, setAttaching] = useState(false);
  const [busy, setBusy] = useState(false);
  if (!entity && !note) return null;
  const kind = entity ? "entity" : "note";
  const id = entity?.id ?? note?.id ?? 0;
  const chapters = flattenChapters(tree);
  const refs = linkedTo(links, kind, id, chapters, entities, notes);
  const appearances = refs.filter((row) => row.kind === "chapter");
  const beats = refs.filter((row) => row.kind === "timeline_event");
  const entries = refs.filter((row) => !["chapter", "timeline_event", "map_marker", "map"].includes(row.kind));
  const placeIds = new Set(entries.filter((row) => row.kind === "location").map((row) => row.id));
  if (entity?.entity_type === "location") placeIds.add(id);
  const pinIds = new Set(refs.filter((row) => row.kind === "map_marker").map((row) => row.id));
  for (const link of links) {
    if (link.link_role !== "pin_of" || link.from_kind !== "entity" || link.to_kind !== "entity") continue;
    if (placeIds.has(link.to_id)) pinIds.add(link.from_id);
    if (placeIds.has(link.from_id)) pinIds.add(link.to_id);
  }
  const pins = entities.filter((row) => row.entity_type === "map_marker" && pinIds.has(row.id));
  const home = note ? noteChapterId(links, id) : 0;
  const homeChapter = chapters.find((row) => row.id === home);
  const badge = entity?.entity_type === "location" ? "Place" : entity ? kindLabel(entity.entity_type) : "Note";
  const openChapter = (chapterId: number) => {
    desk.patch({ notesFocusId: null });
    void desk.openChapter(chapterId).catch(desk.fail);
  };
  const chapterOptions = chapters.filter((row) => !appearances.some((ref) => ref.id === row.id))
    .map((row) => ({ id: String(row.id), label: row.title || "Untitled chapter" }));
  const entryOptions = entities.filter((row) => (!entity || row.id !== id) && ["character", "location", "plot_thread", "world_entry"].includes(row.entity_type))
    .filter((row) => !entries.some((ref) => ref.id === row.id && ref.kind === row.entity_type))
    .map((row) => ({ id: String(row.id), label: row.name }));

  function rows(list: typeof refs, open = desk.openRecord) {
    const unique = [...new Map(list.map((row) => [`${row.kind}:${row.id}:${row.role}`, row])).entries()];
    if (!unique.length) return null;
    return <ul>{unique.map(([key, row]) => (
      <li key={key}>
        <button type="button" onClick={() => open(row.kind, row.id)}>{row.title}</button>
        <span>{row.kind === "chapter" ? (row.role === "appears" ? "Mention" : "Linked") : row.kind === "location" ? "Place" : kindLabel(row.kind)}</span>
      </li>
    ))}</ul>;
  }

  async function attach(chapterId: number) {
    const previous = home ? linkBetween(links, "chapter", home, "note", id) : undefined;
    setBusy(true);
    try {
      await desk.linkPair("chapter", chapterId, "note", id, CHAPTER_NOTE_ROLE);
      if (previous) await desk.unlink(previous.id);
      setAttaching(false);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="inspector hw-sm-piece-context">
      <header className="hw-sm-pieces-line"><h2>{entity ? "Context" : "Connections"}</h2><span>{badge}</span></header>
      {entity ? (
        <section>
          <h3>Chapter appearances</h3>
          <ChapterAppearanceGraph chapters={chapters} links={links} entityId={id} onOpen={openChapter} />
          {rows(appearances, (_kind, chapterId) => openChapter(chapterId))}
          <LinkPicker label="Link a chapter" options={chapterOptions} onPick={(value) => void desk.linkPair("chapter", Number(value), kind, id, "related").catch(desk.fail)} />
        </section>
      ) : (
        <section>
          <div className="hw-sm-pieces-line">
            <h3>Attached chapter</h3>
            <button type="button" className="hw-sm-textbtn" disabled={!chapterOptions.length || busy} aria-expanded={attaching} onClick={() => setAttaching(!attaching)}>{home ? "Change" : "Attach"}</button>
          </div>
          {homeChapter && rows([{ kind: "chapter", id: home, title: homeChapter.title || "Untitled chapter" }], (_kind, chapterId) => openChapter(chapterId))}
          {attaching && <fieldset disabled={busy}><LinkPicker label="Choose chapter" options={chapterOptions} onPick={(value) => void attach(Number(value))} /></fieldset>}
        </section>
      )}
      {entity && (
        <section>
          <h3>Atlas presence</h3>
          {rows(pins.map((row) => ({ kind: "map_marker", id: row.id, title: row.name })), (_kind, pinId) => {
            desk.goMode("map", { entityId: pinId });
            desk.openRecord("map_marker", pinId);
          })}
        </section>
      )}
      <section>
        <h3>Timeline beats</h3>
        {rows(beats, (_kind, beatId) => {
          desk.goMode("timeline", { entityId: beatId });
          desk.openRecord("timeline_event", beatId);
        })}
      </section>
      <section>
        <h3>Linked entries</h3>
        {rows(entries)}
        <LinkPicker label="Link an entry" options={entryOptions} onPick={(value) => void desk.linkPair(kind, id, "entity", Number(value), "related").catch(desk.fail)} />
      </section>
    </div>
  );
}

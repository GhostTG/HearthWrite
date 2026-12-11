import { useState } from "react";
import type { ChapterRow, CreateKind, EntityRow } from "../types";
import { CharacterFields } from "./CharacterFields";

type CreatePanelProps = {
  kind: CreateKind;
  chapters: ChapterRow[];
  stages: EntityRow[];
  categories: string[];
  onCancel: () => void;
  onChapter: (title: string, position: "start" | "end" | number) => void;
  onEntity: (fields: { entity_type: string; name: string; summary?: string; body?: string; status?: string; parent_id?: number; attrs?: Record<string, string> }) => void;
  onNote: (title: string, body: string) => void;
};

const TITLES: Record<CreateKind, string> = {
  chapter: "New chapter",
  character: "New character",
  location: "New location",
  plot_thread: "New plot thread",
  note: "New note",
  outline_stage: "New stage",
  outline_item: "New outline item",
  world_entry: "New world entry",
  timeline_event: "New timeline event",
};

export function CreatePanel({ kind, chapters, stages, categories, onCancel, onChapter, onEntity, onNote }: CreatePanelProps) {
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  const [extra, setExtra] = useState("");
  const [characterAttrs, setCharacterAttrs] = useState<Record<string, string>>({});
  const [characterNotes, setCharacterNotes] = useState("");
  const [position, setPosition] = useState<string>("end");
  const [parent, setParent] = useState(0);
  const [category, setCategory] = useState(categories[0] || "");

  return (
    <form
      className="hw-sm-create"
      onSubmit={(event) => {
        event.preventDefault();
        const name = title.trim();
        if (!name) return;
        if (kind === "chapter") {
          const place = position === "start" || position === "end" ? position : Number(position);
          onChapter(name, place);
          return;
        }
        if (kind === "note") {
          onNote(name, body);
          return;
        }
        onEntity({
          entity_type: kind,
          name,
          summary: kind === "outline_item" || kind === "world_entry" || kind === "location" || kind === "plot_thread" || kind === "character" ? body : "",
          body: kind === "character" ? characterNotes : "",
          status: kind === "outline_item" ? "planned" : kind === "plot_thread" ? "open" : "",
          parent_id: kind === "outline_item" ? parent : 0,
          attrs: {
            ...(kind === "character" ? characterAttrs : {}),
            ...(kind === "world_entry" && category ? { category } : {}),
            ...(kind === "timeline_event" ? { kind: "point", label: extra, when: extra, axis_start: "20", axis_end: "20" } : {}),
          },
        });
      }}
    >
      <h2>{TITLES[kind]}</h2>
      <label className="hw-sm-field">
        <span>{kind === "note" ? "Title" : "Name"}</span>
        <input value={title} onChange={(event) => setTitle(event.target.value)} required autoFocus />
      </label>
      {kind === "chapter" ? (
        <label className="hw-sm-field">
          <span>Position</span>
          <select value={position} onChange={(event) => setPosition(event.target.value)}>
            <option value="end">At the end</option>
            <option value="start">At the beginning</option>
            {chapters.map((chapter) => (
              <option key={chapter.id} value={String(chapter.id)}>After {chapter.title || "untitled chapter"}</option>
            ))}
          </select>
        </label>
      ) : null}
      {kind === "character" ? <CharacterFields attrs={characterAttrs} onChange={setCharacterAttrs} /> : null}
      {kind === "timeline_event" ? (
          <label className="hw-sm-field">
            <span>Axis label</span>
            <input value={extra} placeholder="Day 1, Year 3, Act II" onChange={(event) => setExtra(event.target.value)} />
          </label>
        ) : null}
      {kind === "outline_item" ? (
        <label className="hw-sm-field">
          <span>Stage</span>
          <select value={parent} onChange={(event) => setParent(Number(event.target.value))}>
            <option value={0}>No stage</option>
            {stages.map((stage) => (
              <option key={stage.id} value={stage.id}>{stage.name}</option>
            ))}
          </select>
        </label>
      ) : null}
      {kind === "world_entry" ? (
        <label className="hw-sm-field">
          <span>Category</span>
          <select value={category} onChange={(event) => setCategory(event.target.value)}>
            {categories.map((name) => (
              <option key={name} value={name}>{name}</option>
            ))}
          </select>
        </label>
      ) : null}
      {kind !== "chapter" && kind !== "outline_stage" ? (
        <label className="hw-sm-field">
          <span>{kind === "note" ? "Body" : kind === "character" ? "Summary" : "Description"}</span>
          <textarea rows={4} value={body} onChange={(event) => setBody(event.target.value)} />
        </label>
      ) : null}
      {kind === "character" ? (
        <label className="hw-sm-field">
          <span>Notes</span>
          <textarea rows={5} value={characterNotes} onChange={(event) => setCharacterNotes(event.target.value)} />
        </label>
      ) : null}
      <div className="hw-sm-inline">
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Create</button>
        <button type="button" className="hw-sm-btn" onClick={onCancel}>Cancel</button>
      </div>
    </form>
  );
}

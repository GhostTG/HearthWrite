import { useEffect, useRef, useState } from "react";
import { ChipSet, TextAreaField, TextField } from "../../../shared/h3/FieldSet";
import { Inspector } from "../../../shared/h3/Inspector";
import { kindLabel, linkedTo } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import { markerAttrs, markerFromEntity, roundAxis, type MarkerDraft } from "../views/storyMapMarkers";
import { lazy, Suspense } from "react";
import { LinkPicker, LinkRows, type LinkRow } from "./LinkRows";

const ShowOnMap = lazy(() => import("./ShowOnMap").then((m) => ({ default: m.ShowOnMap })));

type MarkerInspectorProps = {
  playhead?: number;
  entity: EntityRow;
  chapter: ChapterRow | null;
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  onSave: (next: EntityRow) => void;
  onOpen: (kind: string, id: number) => void;
  onShowChapter: () => void;
  onLink: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => void;
  onUnlink: (id: number) => void;
};

function clamp(value: number, min: number, max: number) {
  return Math.min(max, Math.max(min, value));
}

function parseAxis(value: string, fallback: number) {
  const n = Number.parseFloat(value);
  if (!Number.isFinite(n)) return fallback;
  return roundAxis(clamp(n, 0, 100));
}

function snap(marker: MarkerDraft) {
  return JSON.stringify([marker.name, marker.kind, marker.axis_start, marker.axis_end, marker.label, marker.label_end, marker.summary, marker.attrs?.show_on_map, marker.attrs?.era]);
}

export function MarkerInspector({
  playhead,
  entity,
  chapter,
  chapters,
  entities,
  notes,
  links,
  onSave,
  onOpen,
  onShowChapter,
  onLink,
  onUnlink,
}: MarkerInspectorProps) {
  const [draft, setDraft] = useState(() => markerFromEntity(entity));
  const [startText, setStartText] = useState(() => String(markerFromEntity(entity).axis_start));
  const [endText, setEndText] = useState(() => String(markerFromEntity(entity).axis_end));
  const [seen, setSeen] = useState(entity);
  const [echo, setEcho] = useState(() => snap(markerFromEntity(entity)));
  const timer = useRef(0);
  if (entity !== seen) {
    setSeen(entity);
    const next = markerFromEntity(entity);
    const stamped = snap(next);
    if (stamped !== echo) {
      setEcho(stamped);
      setDraft(next);
      setStartText(String(next.axis_start));
      setEndText(String(next.axis_end));
    }
  }
  useEffect(() => () => window.clearTimeout(timer.current), []);

  function change(next: MarkerDraft, start = startText, end = endText) {
    setDraft(next);
    setStartText(start);
    setEndText(end);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      const kind = next.kind;
      const axis_start = Math.min(kind === "span" ? 99 : 100, parseAxis(start, next.axis_start));
      let axis_end = kind === "span" ? parseAxis(end, next.axis_end) : axis_start;
      if (kind === "span" && axis_end <= axis_start) axis_end = roundAxis(Math.min(100, axis_start + 1));
      const saved: MarkerDraft = {
        ...next,
        name: next.name.trim() || entity.name,
        axis_start,
        axis_end,
        label: next.label.trim(),
        label_end: kind === "span" ? next.label_end.trim() : "",
        summary: next.summary.trim(),
      };
      setEcho(snap(saved));
      setDraft(saved);
      setStartText(String(axis_start));
      setEndText(String(axis_end));
      onSave({
        ...entity,
        name: saved.name,
        summary: saved.summary,
        attrs: markerAttrs(saved),
      });
    }, 700);
  }

  const refs = linkedTo(links, "entity", entity.id, chapters, entities, notes);
  const used = new Set(refs.map((ref) => `${ref.kind}:${ref.id}`));
  const toRow = (ref: { kind: string; id: number; title: string }, kindLabelText: string, linkKind: string): LinkRow => ({
    key: `${ref.kind}-${ref.id}`,
    label: ref.title,
    kind: kindLabelText,
    openKind: ref.kind,
    openId: ref.id,
    linkKind,
  });

  const chapterRows = refs.filter((ref) => ref.kind === "chapter").map((ref) => toRow(ref, "Linked", "chapter"));
  const indexRows = refs
    .filter((ref) => ref.kind !== "chapter" && ref.kind !== "note" && ref.kind !== "timeline_event")
    .map((ref) => toRow(ref, ref.kind === "location" ? "Place" : kindLabel(ref.kind), "entity"));
  const flowRows = refs
    .filter((ref) => ref.kind === "timeline_event" && ["timeline_flow", "flow", "triggers", "follows"].includes(ref.role ?? ""))
    .map((ref) => toRow(ref, ref.role === "triggers" ? "Triggers" : ref.role === "follows" ? "Follows" : "Flow", "entity"));
  const noteRows = refs.filter((ref) => ref.kind === "note").map((ref) => toRow(ref, "Note", "note"));

  const chapterOptions = chapters
    .filter((row) => !used.has(`chapter:${row.id}`))
    .map((row) => ({ id: String(row.id), label: row.title || "Untitled chapter" }));
  const entryOptions = entities
    .filter((row) => row.id !== entity.id && row.entity_type !== "timeline_event" && row.entity_type !== "outline_stage" && row.entity_type !== "map" && row.entity_type !== "map_marker" && row.entity_type !== "piece_folder")
    .filter((row) => !used.has(`${row.entity_type}:${row.id}`))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));
  const flowOptions = entities
    .filter((row) => row.entity_type === "timeline_event" && row.id !== entity.id && row.attrs?.kind !== "axis_scale")
    .filter((row) => !used.has(`timeline_event:${row.id}`))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));
  const noteOptions = notes
    .filter((row) => !used.has(`note:${row.id}`))
    .map((row) => ({ id: String(row.id), label: row.title || "Untitled note" }));

  function link(toKind: string, id: string, role: string) {
    onLink("entity", entity.id, toKind, Number(id), role);
  }

  return (
    <Inspector
      title={draft.name || "Untitled"}
      badge={draft.kind === "span" ? `Span · Δ${roundAxis(draft.axis_end - draft.axis_start)}` : "Point"}
      before={(
        <>
          <Suspense fallback={null}>
            <ShowOnMap entity={entity} links={links} entities={entities} playhead={playhead}
              draft={draft} onToggle={(visible) => change({ ...draft, attrs: { ...draft.attrs, show_on_map: visible ? "1" : "0" } })}
              locationIds={refs.filter((ref) => ref.kind === "location").map((ref) => ref.id)} onLink={onLink} />
          </Suspense>
          <TextField label="Title" value={draft.name} onChange={(name) => change({ ...draft, name })} />
          <ChipSet
            label="When"
            value={draft.kind}
            options={[{ id: "point", label: "Point" }, { id: "span", label: "Span" }]}
            onChange={(kind) => change({ ...draft, kind: kind === "span" ? "span" : "point" })}
          />
          <TextField label={draft.kind === "span" ? "Start label" : "Label"} value={draft.label} onChange={(label) => change({ ...draft, label })} />
          {draft.kind === "span" ? (
            <TextField label="End label" value={draft.label_end} onChange={(label_end) => change({ ...draft, label_end })} />
          ) : null}
          <div className="when-axes">
            <TextField label="Start" value={startText} onChange={(start) => change(draft, start, endText)} />
            {draft.kind === "span" ? (
              <TextField label="End" value={endText} onChange={(end) => change(draft, startText, end)} />
            ) : null}
          </div>
          <TextField
            label="Era / Act"
            value={draft.attrs?.era || ""}
            onChange={(era) => change({ ...draft, attrs: { ...draft.attrs, era } })}
          />
          {chapters.length > 0 ? (
            <label className="field">
              <span>Snap to chapter</span>
              <select
                aria-label="Snap to chapter"
                value=""
                onChange={(event) => {
                  const idx = chapters.findIndex((c) => c.id === Number(event.target.value));
                  if (idx < 0) return;
                  const step = 100 / Math.max(chapters.length, 1);
                  const nextStart = roundAxis(idx * step);
                  const dur = Math.max(1, draft.axis_end - draft.axis_start);
                  const nextEnd = draft.kind === "span" ? roundAxis(Math.min(100, nextStart + dur)) : nextStart;
                  change({ ...draft, axis_start: nextStart, axis_end: nextEnd }, String(nextStart), String(nextEnd));
                }}
              >
                <option value="">Align to chapter…</option>
                {chapters.map((c, i) => (
                  <option key={c.id} value={c.id}>Ch. {c.chapter_number || i + 1} · {c.title || "Untitled"}</option>
                ))}
              </select>
            </label>
          ) : null}
          {chapter ? (
            <button type="button" className="hw-sm-textbtn" onClick={onShowChapter}>
              Notes on {chapter.title || "this chapter"}
            </button>
          ) : null}
        </>
      )}
      sections={[
        {
          id: "summary",
          title: "Summary",
          defaultOpen: Boolean(draft.summary),
          children: <TextAreaField bare label="Summary" value={draft.summary} onChange={(summary) => change({ ...draft, summary })} />,
        },
        {
          id: "chapters",
          title: "Chapters",
          defaultOpen: true,
          children: (
            <>
              <LinkRows ownerKind="entity" ownerId={entity.id} items={chapterRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker label="Link a chapter" options={chapterOptions} onPick={(id) => link("chapter", id, "timeline")} />
            </>
          ),
        },
        {
          id: "index",
          title: "Index",
          defaultOpen: true,
          children: (
            <>
              <LinkRows ownerKind="entity" ownerId={entity.id} items={indexRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker label="Link an entry" options={entryOptions} onPick={(id) => {
                const row = entities.find((item) => item.id === Number(id));
                link("entity", id, row?.entity_type === "location" ? "placed" : "timeline");
              }} />
            </>
          ),
        },
        {
          id: "flow",
          title: "Causality",
          defaultOpen: false,
          children: (
            <>
              <LinkRows ownerKind="entity" ownerId={entity.id} items={flowRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker label="Triggers event" options={flowOptions} onPick={(id) => link("entity", id, "triggers")} />
              <LinkPicker label="Follows event" options={flowOptions} onPick={(id) => link("entity", id, "follows")} />
            </>
          ),
        },
        {
          id: "linked-notes",
          title: "Linked notes",
          defaultOpen: false,
          children: (
            <>
              <LinkRows ownerKind="entity" ownerId={entity.id} items={noteRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker label="Link a note" options={noteOptions} onPick={(id) => link("note", id, "timeline")} />
            </>
          ),
        },
      ]}
    />
  );
}

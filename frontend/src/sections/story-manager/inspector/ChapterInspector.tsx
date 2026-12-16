import { useEffect, useRef, useState } from "react";
import { Inspector } from "../../../shared/h3/Inspector";
import { TextAreaField, TextField } from "../../../shared/h3/FieldSet";
import { chapterStatusLabel, formatWords, kindLabel, linkedTo } from "../format";
import type { ChapterMetaExtras, ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import { ChapterNotes } from "./ChapterNotes";
import { LinkPicker, LinkRows, type LinkRow } from "./LinkRows";

type SaveNote = (note: Partial<NoteRow> & { title: string; body: string }, chapterId: number) => Promise<NoteRow | undefined>;

export type ChapterInspectorProps = {
  storyTitle: string;
  storyBadge?: string;
  chapter: ChapterRow | null;
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  addToken: number;
  focusNoteId: number | null;
  onSaveMeta: (id: number, summary: string, purpose: string, extras?: ChapterMetaExtras) => void;
  onSaveNote: SaveNote;
  onDeleteNote: (note: NoteRow) => void;
  onJump: (chapterId: number, noteId: number) => void;
  onOpen: (kind: string, id: number) => void;
  onLink: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => void;
  onUnlink: (id: number) => void;
};

function placeKind(kind: string) {
  if (kind === "location") return "Place";
  return kindLabel(kind);
}

function whenLabel(entity: EntityRow | undefined) {
  if (!entity) return "";
  const start = entity.attrs.label || entity.attrs.axis_start || "";
  const end = entity.attrs.label_end || entity.attrs.axis_end || "";
  if (entity.attrs.kind === "span" && start && end && start !== end) return `${start}–${end}`;
  return start;
}

function MetaArea({
  label,
  value,
  bare = true,
  onCommit,
}: {
  label: string;
  value: string;
  bare?: boolean;
  onCommit: (next: string) => void;
}) {
  const [text, setText] = useState(value);
  const [echo, setEcho] = useState(value);
  const timer = useRef(0);
  if (text === echo && value !== echo) {
    setEcho(value);
    setText(value);
  }
  useEffect(() => () => window.clearTimeout(timer.current), []);
  function edit(next: string) {
    setText(next);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      setEcho(next);
      onCommit(next);
    }, 700);
  }
  return <TextAreaField bare={bare} label={label} value={text} onChange={edit} />;
}

function MetaLine({
  label,
  value,
  onCommit,
}: {
  label: string;
  value: string;
  onCommit: (next: string) => void;
}) {
  const [text, setText] = useState(value);
  const [echo, setEcho] = useState(value);
  const timer = useRef(0);
  if (text === echo && value !== echo) {
    setEcho(value);
    setText(value);
  }
  useEffect(() => () => window.clearTimeout(timer.current), []);
  function edit(next: string) {
    setText(next);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      setEcho(next);
      onCommit(next);
    }, 700);
  }
  return <TextField label={label} value={text} onChange={edit} />;
}

export function ChapterInspector({
  storyTitle,
  storyBadge,
  chapter,
  chapters,
  entities,
  notes,
  links,
  addToken,
  focusNoteId,
  onSaveMeta,
  onSaveNote,
  onDeleteNote,
  onJump,
  onOpen,
  onLink,
  onUnlink,
}: ChapterInspectorProps) {
  const pair = useRef({
    summary: chapter?.summary || "",
    purpose: chapter?.purpose || "",
    pre_note: chapter?.pre_note || "",
    post_note: chapter?.post_note || "",
    poll_question: chapter?.poll_question || "",
    poll_options: chapter?.poll_options || "",
  });
  useEffect(() => {
    pair.current = {
      summary: chapter?.summary || "",
      purpose: chapter?.purpose || "",
      pre_note: chapter?.pre_note || "",
      post_note: chapter?.post_note || "",
      poll_question: chapter?.poll_question || "",
      poll_options: chapter?.poll_options || "",
    };
  }, [
    chapter?.id,
    chapter?.summary,
    chapter?.purpose,
    chapter?.pre_note,
    chapter?.post_note,
    chapter?.poll_question,
    chapter?.poll_options,
  ]);

  function commit(
    which: "summary" | "purpose" | "pre_note" | "post_note" | "poll_question" | "poll_options",
    next: string,
  ) {
    if (!chapter) return;
    pair.current = { ...pair.current, [which]: next };
    onSaveMeta(chapter.id, pair.current.summary, pair.current.purpose, {
      pre_note: pair.current.pre_note,
      post_note: pair.current.post_note,
      poll_question: pair.current.poll_question,
      poll_options: pair.current.poll_options,
    });
  }

  const refs = chapter ? linkedTo(links, "chapter", chapter.id, chapters, entities, notes) : [];
  const codex = refs.filter((ref) => ref.kind !== "note" && ref.kind !== "timeline_event" && ref.kind !== "chapter");
  const events = refs.filter((ref) => ref.kind === "timeline_event");
  const linkedIds = new Set(refs.map((ref) => `${ref.kind}:${ref.id}`));

  const codexRows: LinkRow[] = codex.map((ref) => ({
    key: `${ref.kind}-${ref.id}-${ref.role || ""}`,
    label: ref.title,
    kind: placeKind(ref.kind),
    mention: ref.role === "appears",
    openKind: ref.kind,
    openId: ref.id,
    linkKind: "entity",
  }));
  const mentioned = codex.filter((ref) => ref.role === "appears");
  const appearanceRows: LinkRow[] = [];
  const seenChapters = new Set<number>();
  for (const ref of mentioned) {
    for (const row of chapters) {
      const linked = links.some((link) => {
        if (link.link_role !== "appears") return false;
        const chapterId = link.from_kind === "chapter" ? link.from_id : link.to_kind === "chapter" ? link.to_id : 0;
        const entityId = link.from_kind === "entity" ? link.from_id : link.to_kind === "entity" ? link.to_id : 0;
        return chapterId === row.id && entityId === ref.id;
      });
      if (!linked || seenChapters.has(row.id)) continue;
      seenChapters.add(row.id);
      appearanceRows.push({
        key: `app-${row.id}`,
        label: row.title || "Untitled chapter",
        kind: chapter && row.id === chapter.id ? "This chapter" : ref.title,
        openKind: "chapter",
        openId: row.id,
        linkKind: "chapter",
      });
    }
  }
  const eventRows: LinkRow[] = events.map((ref) => ({
    key: `event-${ref.id}`,
    label: ref.title,
    kind: whenLabel(entities.find((row) => row.id === ref.id)),
    openKind: "timeline_event",
    openId: ref.id,
    linkKind: "entity",
  }));

  const entryOptions = entities
    .filter((row) => row.entity_type !== "timeline_event" && row.entity_type !== "outline_stage" && row.attrs?.kind !== "axis_scale")
    .filter((row) => !linkedIds.has(`${row.entity_type}:${row.id}`))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));
  const eventOptions = entities
    .filter((row) => row.entity_type === "timeline_event" && row.attrs?.kind !== "axis_scale")
    .filter((row) => !linkedIds.has(`timeline_event:${row.id}`))
    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }));

  const notesBlock = (
    <ChapterNotes
      chapter={chapter}
      chapters={chapters}
      notes={notes}
      links={links}
      addToken={addToken}
      focusNoteId={focusNoteId}
      onSave={onSaveNote}
      onDelete={onDeleteNote}
      onJump={onJump}
    />
  );

  if (!chapter) {
    return (
      <Inspector title={storyTitle} badge={storyBadge || undefined} sections={[{ id: "notes", title: "Notes", children: notesBlock }]} />
    );
  }

  return (
    <Inspector
      title={chapter.title || "Untitled chapter"}
      badge={chapterStatusLabel(chapter.status)}
      sections={[
        { id: "summary", title: "Summary", children: <MetaArea key={`${chapter.id}-summary`} label="Summary" value={chapter.summary || ""} onCommit={(next) => commit("summary", next)} /> },
        {
          id: "author-notes",
          title: "Author notes & poll",
          children: (
            <>
              <MetaArea
                key={`${chapter.id}-pre-note`}
                bare={false}
                label="Pre-chapter note"
                value={chapter.pre_note || ""}
                onCommit={(next) => commit("pre_note", next)}
              />
              <MetaArea
                key={`${chapter.id}-post-note`}
                bare={false}
                label="Post-chapter afterword"
                value={chapter.post_note || ""}
                onCommit={(next) => commit("post_note", next)}
              />
              <MetaLine
                key={`${chapter.id}-poll-q`}
                label="Poll question"
                value={chapter.poll_question || ""}
                onCommit={(next) => commit("poll_question", next)}
              />
              <MetaArea
                key={`${chapter.id}-poll-opts`}
                bare={false}
                label="Poll choices (one per line)"
                value={chapter.poll_options || ""}
                onCommit={(next) => commit("poll_options", next)}
              />
            </>
          ),
        },
        { id: "notes", title: "Notes", children: notesBlock },
        {
          id: "links",
          title: "Links",
          children: (
            <>
              <LinkRows ownerKind="chapter" ownerId={chapter.id} items={codexRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker
                label="Link an entry"
                options={entryOptions}
                onPick={(id) => onLink("chapter", chapter.id, "entity", Number(id), "related")}
              />
            </>
          ),
        },
        ...(appearanceRows.length ? [{
          id: "appearances",
          title: "Appearances",
          count: appearanceRows.length,
          children: (
            <LinkRows ownerKind="chapter" ownerId={chapter.id} items={appearanceRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
          ),
        }] : []),
        {
          id: "events",
          title: "Timeline events",
          children: (
            <>
              <LinkRows ownerKind="chapter" ownerId={chapter.id} items={eventRows} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker
                label="Link an event"
                options={eventOptions}
                onPick={(id) => onLink("chapter", chapter.id, "entity", Number(id), "timeline")}
              />
            </>
          ),
        },
      ]}
    >
      {typeof chapter.word_count === "number" ? (
        <div className="stat">
          <b>{formatWords(chapter.word_count)}</b>
          <span>Words</span>
        </div>
      ) : null}
    </Inspector>
  );
}

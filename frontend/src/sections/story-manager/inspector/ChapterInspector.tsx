import { lazy, Suspense, useCallback, useContext, useEffect, useRef, useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { Inspector } from "../../../shared/h3/Inspector";
import { TextAreaField } from "../../../shared/h3/FieldSet";
import { postManager } from "../api";
import { DeskContext } from "../deskContext";
import { chapterStatusLabel, linkedTo } from "../format";
import type { ChapterMetaExtras, ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import type { BetaRedlineApplyPayload } from "./BetaRedlinePanel";
import { ChapterNotes } from "./ChapterNotes";
import { LinkPicker, LinkRows, type LinkRow } from "./LinkRows";

const LazyBetaRedlinePanel = lazy(() =>
  import("./BetaRedlinePanel").then((m) => ({ default: m.BetaRedlinePanel })),
);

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
  boot?: StoryManagerBoot;
  storyId?: number;
  onApplySuggestion?: (payload: BetaRedlineApplyPayload) => void;
};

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

function ArcRecapField({
  boot,
  storyId,
  chapterId,
  arcId,
  initialValue,
}: {
  boot: StoryManagerBoot | null;
  storyId: number;
  chapterId: number;
  arcId: number;
  initialValue: string;
}) {
  const [text, setText] = useState(initialValue);
  const [status, setStatus] = useState("");
  const savedRef = useRef(initialValue);
  const dirtyRef = useRef(false);
  const clearTimer = useRef(0);

  useEffect(() => {
    if (!dirtyRef.current && initialValue !== savedRef.current) {
      savedRef.current = initialValue;
      setText(initialValue);
    }
  }, [initialValue]);

  useEffect(() => () => window.clearTimeout(clearTimer.current), []);

  async function saveRecap() {
    if (!boot || !storyId || !chapterId) return;
    const trimmed = text.trim();
    if (trimmed === savedRef.current.trim()) return;
    setStatus("Saving…");
    window.clearTimeout(clearTimer.current);
    try {
      await postManager(
        boot,
        "hw_arc_recap_save",
        {
          story_id: String(storyId),
          scope_type: arcId && arcId > 0 ? "arc" : "chapter",
          scope_id: String(arcId && arcId > 0 ? arcId : chapterId),
          recap_text: trimmed,
        },
        "story",
      );
      savedRef.current = trimmed;
      dirtyRef.current = false;
      setStatus("Saved");
      clearTimer.current = window.setTimeout(() => setStatus(""), 2500);
    } catch {
      setStatus("Not saved");
    }
  }

  return (
    <div className="hw-sm-recap-wrap">
      <div className="field">
        <textarea
          aria-label="Arc / Chapter Recap"
          rows={3}
          value={text}
          onChange={(event) => {
            dirtyRef.current = true;
            setText(event.target.value);
          }}
          onBlur={() => void saveRecap()}
        />
      </div>
      {status ? (
        <p className="hw-sm-recap-status" role="status">
          {status}
        </p>
      ) : null}
    </div>
  );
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
  boot: propBoot,
  storyId: propStoryId,
  onApplySuggestion,
}: ChapterInspectorProps) {
  const desk = useContext(DeskContext);
  const boot = propBoot ?? desk?.boot ?? null;
  const storyId = propStoryId ?? desk?.boot.storyId ?? desk?.payload.story.id ?? 0;
  const [redlineCount, setRedlineCount] = useState(0);
  const [loadedRecap, setLoadedRecap] = useState<{ chapterId: number; value: string } | null>(null);
  const chapterId = chapter?.id ?? 0;
  const handleRecapLoaded = useCallback(
    (recap: string) => {
      if (!chapterId) return;
      setLoadedRecap({ chapterId, value: recap });
    },
    [chapterId],
  );
  const chapterRecapSeed = chapter
    ? (chapter as ChapterRow & { recap?: string; arc_recap?: string }).recap ||
      (chapter as ChapterRow & { arc_recap?: string }).arc_recap ||
      (loadedRecap?.chapterId === chapter.id ? loadedRecap.value : "")
    : "";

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
  const events = refs.filter((ref) => ref.kind === "timeline_event");
  const linkedIds = new Set(refs.map((ref) => `${ref.kind}:${ref.id}`));

  const eventRows: LinkRow[] = events.map((ref) => ({
    key: `event-${ref.id}`,
    label: ref.title,
    kind: whenLabel(entities.find((row) => row.id === ref.id)),
    openKind: "timeline_event",
    openId: ref.id,
    linkKind: "entity",
  }));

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
          id: "recap",
          title: "Arc / Chapter Recap",
          children: (
            <ArcRecapField
              key={`${chapter.id}-recap`}
              boot={boot}
              storyId={storyId}
              chapterId={chapter.id}
              arcId={chapter.arc_id || 0}
              initialValue={chapterRecapSeed}
            />
          ),
        },
        {
          id: "beta-redlines",
          title: "Beta redlines",
          count: redlineCount || undefined,
          children: (
            <Suspense fallback={null}>
              <LazyBetaRedlinePanel
                key={`${chapter.id}-redlines`}
                boot={boot}
                storyId={storyId}
                chapterId={chapter.id}
                onApplySuggestion={onApplySuggestion}
                onOpenCountChange={setRedlineCount}
                onRecapLoaded={handleRecapLoaded}
              />
            </Suspense>
          ),
        },
        { id: "notes", title: "Notes", children: notesBlock },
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
    />
  );
}

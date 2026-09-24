import { useMemo, useState } from "react";
import { chapterStatusLabel, flattenChapters, relativeTime, scheduleLabel } from "../format";
import type { ArcNode, ChapterRow, StoryTree } from "../types";

export type StructureDraft = {
  kind: "volume" | "arc";
  id: number;
  volumeId: number;
  title: string;
  number: number;
  description: string;
};

type DragItem = { kind: "chapter" | "arc"; id: number };

type ChaptersViewProps = {
  tree: StoryTree;
  chapters: ChapterRow[];
  release?: { every_days: number; time: string };
  onNew: () => void;
  onImport: () => void;
  onEdit: (id: number) => void;
  onReorder: (ids: number[]) => void;
  onDuplicate: (id: number) => void;
  onDelete: (row: ChapterRow) => void;
  onStatus: (row: ChapterRow, status: "publish" | "draft") => void;
  onMove: (row: ChapterRow, volumeId: number, arcId: number) => void;
  onMoveChapters: (ids: number[], volumeId: number, arcId: number) => void;
  onMoveArc: (arc: ArcNode, volumeId: number) => void;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  onCadence: (everyDays: number, time: string) => void;
  onSaveVolume: (draft: StructureDraft) => void;
  onSaveArc: (draft: StructureDraft) => void;
};

export function ChaptersView({
  tree,
  chapters,
  release,
  onNew,
  onImport,
  onEdit,
  onReorder,
  onDuplicate,
  onDelete,
  onStatus,
  onMove,
  onMoveChapters,
  onMoveArc,
  onSchedule,
  onClearSchedule,
  onCadence,
  onSaveVolume,
  onSaveArc,
}: ChaptersViewProps) {
  const [drag, setDrag] = useState<DragItem | null>(null);
  const [picked, setPicked] = useState<number[]>([]);
  const [draft, setDraft] = useState<StructureDraft | null>(null);
  const [everyDays, setEveryDays] = useState(release?.every_days || 7);
  const [releaseTime, setReleaseTime] = useState(release?.time || "09:00");
  const grouped = (tree.volumes || []).length > 0;
  const numbers = useMemo(() => {
    const rows = flattenChapters(tree);
    const source = rows.length ? rows : chapters;
    return new Map(source.map((row, index) => [row.id, index + 1]));
  }, [tree, chapters]);

  function movingIds() {
    if (!drag || drag.kind !== "chapter") return [];
    return picked.includes(drag.id) && picked.length > 1 ? picked : [drag.id];
  }

  function dropOn(targetId: number) {
    const ids = movingIds();
    setDrag(null);
    if (ids.length !== 1 || ids[0] === targetId) return;
    const order = chapters.map((row) => row.id);
    const from = order.indexOf(ids[0]);
    const to = order.indexOf(targetId);
    if (from < 0 || to < 0) return;
    order.splice(from, 1);
    order.splice(to, 0, ids[0]);
    onReorder(order);
  }

  function dropChapters(volumeId: number, arcId: number) {
    const ids = movingIds();
    setDrag(null);
    if (!ids.length) return;
    const unchanged = ids.every((id) => {
      const row = chapters.find((chapter) => chapter.id === id);
      return row && row.volume_id === volumeId && (row.arc_id || 0) === arcId;
    });
    if (unchanged) return;
    onMoveChapters(ids, volumeId, arcId);
    setPicked([]);
  }

  function dropArc(volumeId: number) {
    if (!drag || drag.kind !== "arc") return;
    const arc = (tree.volumes || []).flatMap((volume) => volume.arcs || []).find((item) => item.id === drag.id);
    setDrag(null);
    if (!arc || arc.volume_id === volumeId) return;
    onMoveArc(arc, volumeId);
  }

  function applyCadence() {
    const days = Math.max(1, Math.min(90, everyDays || 7));
    const waiting = chapters.filter((row) => row.status !== "publish").length;
    const when = waiting
      ? `Set a release time on ${waiting} ${waiting === 1 ? "chapter that is not published" : "chapters that are not published"}, one every ${days} days at ${releaseTime}?`
      : `Save a release every ${days} days at ${releaseTime}? Published chapters stay as they are.`;
    if (!window.confirm(when)) return;
    onCadence(days, releaseTime);
  }

  const listProps = {
    numbers,
    drag,
    setDrag,
    picked,
    setPicked,
    dropOn,
    onEdit,
    onDuplicate,
    onDelete,
    onStatus,
    onMove,
    onSchedule,
    onClearSchedule,
    tree,
  };

  return (
    <section className="hw-sm-chapters">
      <div className="hw-sm-group-head">
        <div>
          <h2>Chapters</h2>
          <p className="hw-sm-meta">The manuscript. Open a chapter to write. Drag a chapter, or several selected chapters, onto a volume or arc. Drag an arc onto another volume to move that group.</p>
        </div>
        <div className="hw-sm-inline">
          <button type="button" className="hw-sm-btn" onClick={onImport}>Import</button>
          <button
            type="button"
            className="hw-sm-btn"
            onClick={() => setDraft({
              kind: "volume",
              id: 0,
              volumeId: 0,
              title: "",
              number: (tree.volumes || []).length + 1,
              description: "",
            })}
          >
            New volume
          </button>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onNew}>New chapter</button>
        </div>
      </div>

      <form
        className="hw-sm-release"
        onSubmit={(event) => {
          event.preventDefault();
          applyCadence();
        }}
      >
        <div>
          <h3>Release rhythm</h3>
          <p className="hw-sm-meta">Publish the next chapter on a repeating schedule. Each chapter can also take its own time from More.</p>
        </div>
        <label>
          Every
          <input
            type="number"
            min={1}
            max={90}
            value={everyDays}
            aria-label="Days between releases"
            onChange={(event) => setEveryDays(Number(event.target.value))}
          />
          days
        </label>
        <label>
          at
          <input type="time" value={releaseTime} aria-label="Release time" onChange={(event) => setReleaseTime(event.target.value)} />
        </label>
        <button type="submit" className="hw-sm-btn">Apply to unpublished chapters</button>
      </form>

      {picked.length > 0 ? (
        <p className="hw-sm-meta">{picked.length} selected. Drag one of them onto a volume or arc to move the group.</p>
      ) : null}

      {draft ? (
        <form
          className="hw-sm-structure-form"
          onSubmit={(event) => {
            event.preventDefault();
            if (!draft.title.trim()) return;
            if (draft.kind === "volume") onSaveVolume({ ...draft, title: draft.title.trim() });
            else onSaveArc({ ...draft, title: draft.title.trim() });
            setDraft(null);
          }}
        >
          <label className="hw-sm-field">
            <span>{draft.id ? "Rename" : draft.kind === "volume" ? "Volume title" : "Arc title"}</span>
            <input value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} required />
          </label>
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Save</button>
          <button type="button" className="hw-sm-btn" onClick={() => setDraft(null)}>Cancel</button>
        </form>
      ) : null}
      {chapters.length === 0 ? <p className="hw-sm-meta">The manuscript is empty. Create the first chapter, or import one, when you are ready to write.</p> : null}
      {grouped ? (
        <>
          {(tree.volumes || []).map((volume) => (
            <section
              key={volume.id}
              className={`hw-sm-volume${drag ? " is-target" : ""}`}
              onDragOver={(event) => event.preventDefault()}
              onDrop={(event) => {
                event.preventDefault();
                if (drag?.kind === "arc") dropArc(volume.id);
                else dropChapters(volume.id, 0);
              }}
            >
              <header className="hw-sm-volume-head">
                <h3>{volume.title || "Volume"}</h3>
                <button
                  type="button"
                  className="hw-sm-text-btn"
                  onClick={() => setDraft({
                    kind: "volume",
                    id: volume.id,
                    volumeId: 0,
                    title: volume.title,
                    number: volume.number || 1,
                    description: volume.description || "",
                  })}
                >
                  Rename
                </button>
                <button
                  type="button"
                  className="hw-sm-text-btn"
                  onClick={() => setDraft({
                    kind: "arc",
                    id: 0,
                    volumeId: volume.id,
                    title: "",
                    number: (volume.arcs || []).length + 1,
                    description: "",
                  })}
                >
                  New arc
                </button>
              </header>
              {(volume.arcs || []).map((arc) => (
                <div
                  key={arc.id}
                  className={`hw-sm-arc${drag?.kind === "arc" && drag.id === arc.id ? " is-dragging" : ""}`}
                  onDragOver={(event) => event.preventDefault()}
                  onDrop={(event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    if (drag?.kind === "arc") dropArc(volume.id);
                    else dropChapters(volume.id, arc.id);
                  }}
                >
                  <header
                    className="hw-sm-arc-head"
                    draggable
                    onDragStart={() => setDrag({ kind: "arc", id: arc.id })}
                    onDragEnd={() => setDrag(null)}
                  >
                    <span className="hw-sm-handle" aria-hidden="true">::</span>
                    <h4>{arc.title || "Arc"}</h4>
                    <button
                      type="button"
                      className="hw-sm-text-btn"
                      onClick={() => setDraft({
                        kind: "arc",
                        id: arc.id,
                        volumeId: volume.id,
                        title: arc.title,
                        number: arc.number || 1,
                        description: arc.description || "",
                      })}
                    >
                      Rename
                    </button>
                  </header>
                  <ChapterList rows={arc.chapters || []} {...listProps} />
                </div>
              ))}
              <div className="hw-sm-volume-loose">
                <ChapterList rows={volume.volume_only || []} {...listProps} />
              </div>
            </section>
          ))}
          {(tree.ungrouped || []).length || drag ? (
            <section
              className={`hw-sm-volume${drag ? " is-target" : ""}`}
              onDragOver={(event) => event.preventDefault()}
              onDrop={(event) => {
                event.preventDefault();
                if (drag?.kind === "chapter") dropChapters(0, 0);
              }}
            >
              <header className="hw-sm-volume-head">
                <h3>Unsorted</h3>
              </header>
              <ChapterList rows={tree.ungrouped || []} {...listProps} />
            </section>
          ) : null}
        </>
      ) : (
        <ChapterList rows={chapters} {...listProps} />
      )}
    </section>
  );
}

function ChapterList({
  rows,
  numbers,
  drag,
  setDrag,
  picked,
  setPicked,
  dropOn,
  onEdit,
  onDuplicate,
  onDelete,
  onStatus,
  onMove,
  onSchedule,
  onClearSchedule,
  tree,
}: {
  rows: ChapterRow[];
  numbers: Map<number, number>;
  drag: DragItem | null;
  setDrag: (item: DragItem | null) => void;
  picked: number[];
  setPicked: (ids: number[]) => void;
  dropOn: (id: number) => void;
  onEdit: (id: number) => void;
  onDuplicate: (id: number) => void;
  onDelete: (row: ChapterRow) => void;
  onStatus: (row: ChapterRow, status: "publish" | "draft") => void;
  onMove: (row: ChapterRow, volumeId: number, arcId: number) => void;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  tree: StoryTree;
}) {
  if (!rows.length) return null;
  return (
    <ol className="hw-sm-manuscript">
      {rows.map((row) => {
        const number = numbers.get(row.id) || 0;
        const when = row.scheduled ? scheduleLabel(row.scheduled) : "";
        return (
          <li
            key={row.id}
            className={drag?.kind === "chapter" && drag.id === row.id ? "is-dragging" : ""}
            onDragOver={(event) => event.preventDefault()}
            onDrop={(event) => {
              event.preventDefault();
              event.stopPropagation();
              dropOn(row.id);
            }}
          >
            <input
              type="checkbox"
              checked={picked.includes(row.id)}
              aria-label={`Select ${row.title || "chapter"}`}
              onChange={() => {
                setPicked(picked.includes(row.id) ? picked.filter((id) => id !== row.id) : [...picked, row.id]);
              }}
            />
            <button
              type="button"
              className="hw-sm-handle"
              draggable
              aria-label={`Drag ${row.title || "chapter"}`}
              onDragStart={() => setDrag({ kind: "chapter", id: row.id })}
              onDragEnd={() => setDrag(null)}
            >
              ::
            </button>
            <span className="hw-sm-num">{String(number).padStart(2, "0")}</span>
            <div className="hw-sm-chapter-copy">
              <strong>{row.title || "Untitled chapter"}</strong>
              <p>
                <span className={`hw-sm-status is-${row.status || "draft"}`}>{chapterStatusLabel(row.status)}</span>
                {when ? <span>Releases {when}</span> : null}
                {typeof row.word_count === "number" && row.word_count > 0 ? <span>{row.word_count.toLocaleString()} words</span> : null}
                {row.modified_gmt ? <span>Edited {relativeTime(row.modified_gmt)}</span> : null}
              </p>
            </div>
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => onEdit(row.id)}>Edit</button>
            {row.view_url ? (
              <a className="hw-sm-btn" href={row.view_url}>View</a>
            ) : null}
            <details className="hw-sm-menu">
              <summary aria-label={`Actions for ${row.title || "chapter"}`}>More</summary>
              <div>
                <button type="button" onClick={() => onDuplicate(row.id)}>Duplicate</button>
                <button type="button" onClick={() => onStatus(row, row.status === "publish" ? "draft" : "publish")}>
                  {row.status === "publish" ? "Unpublish" : "Publish now"}
                </button>
                <ScheduleControl row={row} onSchedule={onSchedule} onClearSchedule={onClearSchedule} />
                <MoveControl row={row} tree={tree} onMove={onMove} />
                <button type="button" onClick={() => onDelete(row)}>Delete</button>
              </div>
            </details>
          </li>
        );
      })}
    </ol>
  );
}

function ScheduleControl({
  row,
  onSchedule,
  onClearSchedule,
}: {
  row: ChapterRow;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
}) {
  const [when, setWhen] = useState(() => localInput(row.scheduled || ""));
  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        if (!when) return;
        if (!window.confirm(`Release “${row.title || "this chapter"}” on ${when.replace("T", " ")}?`)) return;
        onSchedule(row.id, when);
      }}
    >
      <label>
        Release on
        <input type="datetime-local" value={when} aria-label={`Release time for ${row.title || "chapter"}`} onChange={(event) => setWhen(event.target.value)} />
      </label>
      <button type="submit">Set release</button>
      {row.status === "future" ? (
        <button type="button" onClick={() => {
          if (!window.confirm(`Clear the release time for “${row.title || "this chapter"}”? It returns to draft.`)) return;
          onClearSchedule(row.id);
        }}>
          Clear release
        </button>
      ) : null}
    </form>
  );
}

function localInput(iso: string) {
  if (!iso) return "";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "";
  const pad = (value: number) => String(value).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function MoveControl({
  row,
  tree,
  onMove,
}: {
  row: ChapterRow;
  tree: StoryTree;
  onMove: (row: ChapterRow, volumeId: number, arcId: number) => void;
}) {
  const volumes = tree.volumes || [];
  if (!volumes.length) return null;
  return (
    <label>
      Move
      <select
        defaultValue={`${row.volume_id || 0}:${row.arc_id || 0}`}
        aria-label={`Move ${row.title || "chapter"}`}
        onChange={(event) => {
          const [volumeId, arcId] = event.target.value.split(":").map((part) => Number(part) || 0);
          onMove(row, volumeId, arcId);
        }}
      >
        <option value="0:0">Unsorted</option>
        {volumes.map((volume) => (
          <optgroup key={volume.id} label={volume.title || "Part"}>
            <option value={`${volume.id}:0`}>{volume.title || "Part"}</option>
            {(volume.arcs || []).map((arc) => (
              <option key={arc.id} value={`${volume.id}:${arc.id}`}>{arc.title || "Arc"}</option>
            ))}
          </optgroup>
        ))}
      </select>
    </label>
  );
}

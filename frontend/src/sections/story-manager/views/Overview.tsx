import { useState, type FormEvent } from "react";
import { StructureTree, type MoveTarget } from "../StructureTree";
import type { ChapterRow, StoryTree } from "../types";
import { chapterStatusLabel, scheduleLabel } from "../format";
import type { Slot } from "../treeOps";

type OverviewProps = {
  storyTitle: string;
  coverUrl: string;
  synopsis: string;
  tree: StoryTree;
  chapters: ChapterRow[];
  continueChapter: ChapterRow | null;
  lastChapterId: number | null;
  release?: { every_days: number; time: string };
  onOpenChapter: (id: number) => void;
  onAddChapter: (title: string, slot: Slot | null) => Promise<void>;
  onMode: (mode: "outline" | "timeline" | "records") => void;
  onMove: (id: number, target: MoveTarget) => void;
  onAddVolume: (title: string) => Promise<void>;
  onAddArc: (volumeId: number, title: string) => Promise<void>;
  onRename: (kind: "volume" | "arc", id: number, title: string) => Promise<void>;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  onCadence: (everyDays: number, time: string) => void;
};

export function Overview({
  storyTitle,
  coverUrl,
  synopsis,
  tree,
  chapters,
  continueChapter,
  lastChapterId,
  release,
  onOpenChapter,
  onAddChapter,
  onMode,
  onMove,
  onAddVolume,
  onAddArc,
  onRename,
  onSchedule,
  onClearSchedule,
  onCadence,
}: OverviewProps) {
  const continueRow =
    (lastChapterId ? chapters.find((row) => row.id === lastChapterId) : null) ||
    continueChapter ||
    chapters[0] ||
    null;
  const hasStructure = chapters.length > 0 || (tree.volumes || []).length > 0;
  const [open, setOpen] = useState(false);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  const [everyDays, setEveryDays] = useState(release?.every_days || 7);
  const [releaseTime, setReleaseTime] = useState(release?.time || "09:00");

  function submitAdd(event: FormEvent) {
    event.preventDefault();
    const title = value.trim();
    if (!title || busy) return;
    setBusy(true);
    void onAddChapter(title, null).finally(() => {
      setBusy(false);
      setOpen(false);
      setValue("");
    });
  }

  const addForm = open ? (
    <form className="hw-sm-tree-addform" onSubmit={submitAdd}>
      <input
        autoFocus
        value={value}
        placeholder="Chapter title"
        aria-label="Chapter title"
        onChange={(event) => setValue(event.target.value)}
      />
      <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !value.trim()}>
        Add chapter
      </button>
    </form>
  ) : null;

  const identity = (
    <header className="hw-sm-home-identity">
      <div className={`hw-sm-home-cover${coverUrl ? "" : " is-empty"}`} aria-hidden={!coverUrl}>
        {coverUrl ? <img src={coverUrl} alt="" /> : <span>No cover yet</span>}
      </div>
      <div className="hw-sm-home-identity-copy">
        <p className="hw-sm-home-kicker">Story home</p>
        <h2>{storyTitle || "Untitled story"}</h2>
        {synopsis ? <p className="hw-sm-home-synopsis">{synopsis}</p> : <p className="hw-sm-home-synopsis is-empty">No synopsis yet. Add one in Story details.</p>}
      </div>
    </header>
  );

  if (!hasStructure) {
    return (
      <div className="hw-sm-home">
        {identity}
        <div className="hw-sm-desk-empty">
          <p>This story has no chapters yet. Add one to start writing, or open Outline to plan volumes and arcs.</p>
          {addForm || (
            <div className="hw-sm-home-actions">
              <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setOpen(true)}>
                Add chapter
              </button>
              <button type="button" className="hw-sm-textbtn" onClick={() => onMode("outline")}>
                Open Outline
              </button>
            </div>
          )}
        </div>
      </div>
    );
  }

  return (
    <div className="hw-sm-home">
      {identity}

      <section className="hw-sm-home-actions" aria-label="Next actions">
        {continueRow ? (
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => onOpenChapter(continueRow.id)}>
            Continue {continueRow.title || "chapter"}
          </button>
        ) : null}
        {addForm || (
          <button type="button" className="hw-sm-btn" onClick={() => setOpen(true)}>
            Add chapter
          </button>
        )}
        <button type="button" className="hw-sm-textbtn" onClick={() => onMode("outline")}>
          Outline
        </button>
        <button type="button" className="hw-sm-textbtn" onClick={() => onMode("timeline")}>
          Timeline
        </button>
        <button type="button" className="hw-sm-textbtn" onClick={() => onMode("records")}>
          Records
        </button>
      </section>

      <section className="hw-sm-home-structure" aria-label="Structure">
        <div className="hw-sm-home-structure-head">
          <h3>Structure</h3>
          <p className="hw-sm-home-structure-hint">Drag chapters to reorder. Open one to write.</p>
        </div>
        <StructureTree
          tree={tree}
          variant="outline"
          currentId={continueRow?.id || null}
          onOpen={onOpenChapter}
          onMove={onMove}
          onAddChapter={(title, slot) => onAddChapter(title, slot)}
          onAddVolume={onAddVolume}
          onAddArc={onAddArc}
          onRename={onRename}
        />
      </section>

      <section className="hw-sm-home-publish" aria-label="Publishing and schedule">
        <div className="hw-sm-home-structure-head">
          <h3>Publishing</h3>
          <p className="hw-sm-home-structure-hint">Set a release rhythm, or schedule one chapter at a time.</p>
        </div>
        <form
          className="hw-sm-home-cadence"
          onSubmit={(event) => {
            event.preventDefault();
            onCadence(everyDays, releaseTime);
          }}
        >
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
          <button type="submit" className="hw-sm-btn">
            Apply to unpublished
          </button>
        </form>
        <ul className="hw-sm-home-schedule-list">
          {chapters.map((row) => (
            <ScheduleRow key={row.id} row={row} onOpen={onOpenChapter} onSchedule={onSchedule} onClearSchedule={onClearSchedule} />
          ))}
        </ul>
      </section>
    </div>
  );
}

function ScheduleRow({
  row,
  onOpen,
  onSchedule,
  onClearSchedule,
}: {
  row: ChapterRow;
  onOpen: (id: number) => void;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
}) {
  const [when, setWhen] = useState(() => localInput(row.scheduled || ""));
  const stamp = row.scheduled ? scheduleLabel(row.scheduled) : "";
  return (
    <li className="hw-sm-home-schedule-row">
      <button type="button" className="hw-sm-home-schedule-open" onClick={() => onOpen(row.id)}>
        <strong>{row.title || "Untitled chapter"}</strong>
        <small>
          {chapterStatusLabel(row.status)}
          {stamp ? ` · ${stamp}` : ""}
        </small>
      </button>
      <form
        className="hw-sm-home-schedule-form"
        onSubmit={(event) => {
          event.preventDefault();
          if (!when) return;
          onSchedule(row.id, when);
        }}
      >
        <input
          type="datetime-local"
          value={when}
          aria-label={`Release time for ${row.title || "chapter"}`}
          onChange={(event) => setWhen(event.target.value)}
        />
        <button type="submit" className="hw-sm-btn">
          Set
        </button>
        {row.status === "future" || row.scheduled ? (
          <button type="button" className="hw-sm-textbtn" onClick={() => onClearSchedule(row.id)}>
            Clear
          </button>
        ) : null}
      </form>
    </li>
  );
}

function localInput(iso: string) {
  if (!iso) return "";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "";
  const pad = (value: number) => String(value).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

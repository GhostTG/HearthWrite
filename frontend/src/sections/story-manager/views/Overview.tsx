import { useState, type FormEvent } from "react";
import { StructureTree, type MoveTarget } from "../StructureTree";
import type { ChapterRow, StoryTree } from "../types";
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
  const [scheduleEditId, setScheduleEditId] = useState<number | null>(null);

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

  const publishing = (
    <section className="hw-sm-home-publish" aria-label="Publishing and schedule">
      <div className="hw-sm-home-structure-head">
        <h3>Publishing</h3>
        <p className="hw-sm-home-structure-hint">
          Release rhythm for unpublished chapters. Per-chapter dates live in Structure below — click a date to edit it there.
        </p>
      </div>
      <form
        className="hw-sm-home-cadence"
        onSubmit={(event) => {
          event.preventDefault();
          onCadence(everyDays, releaseTime);
        }}
      >
        <p className="hw-sm-home-cadence-line">
          <span className="hw-sm-home-cadence-text">Every</span>
          <input
            className="hw-sm-home-cadence-days"
            type="number"
            min={1}
            max={90}
            value={everyDays}
            aria-label="Days between releases"
            onChange={(event) => setEveryDays(Number(event.target.value))}
          />
          <span className="hw-sm-home-cadence-text">days at</span>
          <input
            className="hw-sm-home-cadence-time"
            type="time"
            value={releaseTime}
            aria-label="Release time"
            onChange={(event) => setReleaseTime(event.target.value)}
          />
          <button type="submit" className="hw-sm-btn hw-sm-home-cadence-apply">
            Apply to unpublished
          </button>
        </p>
      </form>
    </section>
  );

  if (!hasStructure) {
    return (
      <div className="hw-sm-home">
        {identity}
        {publishing}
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

      {publishing}

      <section className="hw-sm-home-structure" aria-label="Structure">
        <div className="hw-sm-home-structure-head">
          <h3>Structure</h3>
          <p className="hw-sm-home-structure-hint">
            Drag the grip to reorder. Open a title to write. Click the date (or Unscheduled) to set a release.
          </p>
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
          scheduleEditId={scheduleEditId}
          onEditSchedule={(id) => setScheduleEditId((curr) => (curr === id ? null : id))}
          onSchedule={(id, when) => {
            onSchedule(id, when);
            setScheduleEditId(null);
          }}
          onClearSchedule={(id) => {
            onClearSchedule(id);
            setScheduleEditId(null);
          }}
        />
      </section>
    </div>
  );
}

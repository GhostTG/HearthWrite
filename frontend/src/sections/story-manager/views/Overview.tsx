import { useState, type FormEvent } from "react";
import type { ChapterRow, StoryTree } from "../types";
import { chapterStatusLabel, formatWords } from "../format";

type OverviewProps = {
  storyTitle: string;
  tree: StoryTree;
  chapters: ChapterRow[];
  continueChapter: ChapterRow | null;
  lastChapterId: number | null;
  onOpenChapter: (id: number) => void;
  onAddChapter: (title: string) => Promise<void>;
  onMode: (mode: "outline" | "map" | "records") => void;
};

function chapterMeta(row: ChapterRow) {
  const bits = [chapterStatusLabel(row.status)];
  if (row.word_count && row.word_count > 0) bits.push(`${formatWords(row.word_count)} words`);
  return bits.filter(Boolean).join(" · ");
}

export function Overview({
  storyTitle,
  tree,
  chapters,
  continueChapter,
  lastChapterId,
  onOpenChapter,
  onAddChapter,
  onMode,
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

  function submitAdd(event: FormEvent) {
    event.preventDefault();
    const title = value.trim();
    if (!title || busy) return;
    setBusy(true);
    void onAddChapter(title).finally(() => {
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

  if (!hasStructure) {
    return (
      <div className="hw-sm-home">
        <header className="hw-sm-home-head">
          <p className="hw-sm-home-kicker">Story home</p>
          <h2>{storyTitle || "Untitled story"}</h2>
        </header>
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
      <header className="hw-sm-home-head">
        <p className="hw-sm-home-kicker">Story home</p>
        <h2>{storyTitle || "Untitled story"}</h2>
      </header>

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
        <button type="button" className="hw-sm-textbtn" onClick={() => onMode("map")}>
          Map
        </button>
        <button type="button" className="hw-sm-textbtn" onClick={() => onMode("records")}>
          Records
        </button>
      </section>

      <section className="hw-sm-home-structure" aria-label="Structure at a glance">
        <h3>Structure</h3>
        <StructureGlance tree={tree} onOpenChapter={onOpenChapter} />
      </section>
    </div>
  );
}

function StructureGlance({ tree, onOpenChapter }: { tree: StoryTree; onOpenChapter: (id: number) => void }) {
  const volumes = tree.volumes || [];
  const ungrouped = tree.ungrouped || [];
  return (
    <ul className="hw-sm-home-tree">
      {volumes.map((volume) => (
        <li key={`v-${volume.id}`} className="hw-sm-home-tree-volume">
          <div className="hw-sm-home-tree-label">
            <strong>{volume.title || "Volume"}</strong>
          </div>
          <ul>
            {(volume.arcs || []).map((arc) => (
              <li key={`a-${arc.id}`} className="hw-sm-home-tree-arc">
                <div className="hw-sm-home-tree-label">
                  <strong>{arc.title || "Arc"}</strong>
                </div>
                <ul>
                  {(arc.chapters || []).map((row) => (
                    <ChapterLine key={row.id} row={row} onOpen={onOpenChapter} />
                  ))}
                </ul>
              </li>
            ))}
            {(volume.volume_only || []).map((row) => (
              <ChapterLine key={row.id} row={row} onOpen={onOpenChapter} />
            ))}
          </ul>
        </li>
      ))}
      {ungrouped.map((row) => (
        <ChapterLine key={row.id} row={row} onOpen={onOpenChapter} />
      ))}
    </ul>
  );
}

function ChapterLine({ row, onOpen }: { row: ChapterRow; onOpen: (id: number) => void }) {
  const meta = chapterMeta(row);
  return (
    <li className="hw-sm-home-tree-chapter">
      <button type="button" className="hw-sm-home-tree-open" onClick={() => onOpen(row.id)}>
        <span>{row.title || "Untitled chapter"}</span>
        {meta ? <small>{meta}</small> : null}
      </button>
    </li>
  );
}

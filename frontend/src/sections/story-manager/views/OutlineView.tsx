import type { ChapterRow, EntityRow } from "../types";
import { linkedTo } from "../format";
import type { NoteRow, StoryLink } from "../types";

type OutlineViewProps = {
  stages: EntityRow[];
  items: EntityRow[];
  chapters: ChapterRow[];
  notes: NoteRow[];
  links: StoryLink[];
  onOpen: (id: number) => void;
  onNewStage: () => void;
  onNewItem: () => void;
  onReorder: (id: number, direction: -1 | 1) => void;
};

export function OutlineView({ stages, items, chapters, notes, links, onOpen, onNewStage, onNewItem, onReorder }: OutlineViewProps) {
  const unstaged = items.filter((item) => !item.parent_id || !stages.some((stage) => stage.id === item.parent_id));
  return (
    <section className="hw-sm-outline">
      <div className="hw-sm-group-head">
        <div>
          <h2>Outline</h2>
          <p className="hw-sm-meta">What you intend to write. Chapters stay on the manuscript.</p>
        </div>
        <div className="hw-sm-inline">
          <button type="button" className="hw-sm-btn" onClick={onNewStage}>New stage</button>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onNewItem}>New outline item</button>
        </div>
      </div>
      {stages.length === 0 && items.length === 0 ? (
        <p className="hw-sm-meta">No plan yet. Add a stage, or a single item if the story does not use acts.</p>
      ) : null}
      {stages.map((stage) => (
        <section key={stage.id} className="hw-sm-stage-block">
          <h3>{stage.name}</h3>
          <ItemList
            rows={items.filter((item) => item.parent_id === stage.id)}
            chapters={chapters}
            notes={notes}
            links={links}
            onOpen={onOpen}
            onReorder={onReorder}
          />
        </section>
      ))}
      {unstaged.length ? (
        <section className="hw-sm-stage-block">
          <h3>{stages.length ? "Unassigned" : "Planned"}</h3>
          <ItemList rows={unstaged} chapters={chapters} notes={notes} links={links} onOpen={onOpen} onReorder={onReorder} />
        </section>
      ) : null}
    </section>
  );
}

function ItemList({
  rows,
  chapters,
  notes,
  links,
  onOpen,
  onReorder,
}: {
  rows: EntityRow[];
  chapters: ChapterRow[];
  notes: NoteRow[];
  links: StoryLink[];
  onOpen: (id: number) => void;
  onReorder: (id: number, direction: -1 | 1) => void;
}) {
  if (!rows.length) return <p className="hw-sm-meta">No items in this stage.</p>;
  return (
    <ol className="hw-sm-plan">
      {rows.map((item, index) => {
        const chapter = linkedTo(links, "entity", item.id, chapters, [], notes).find((ref) => ref.kind === "chapter");
        return (
          <li key={item.id}>
            <div>
              <button type="button" className="hw-sm-plan-title" onClick={() => onOpen(item.id)}>{item.name}</button>
              {item.summary ? <p>{item.summary}</p> : null}
              <p className="hw-sm-meta">
                <span className={`hw-sm-status is-${item.status || "planned"}`}>{labelStatus(item.status)}</span>
                {chapter ? <span> · {chapter.title}</span> : <span> · Not in the manuscript</span>}
              </p>
            </div>
            <div className="hw-sm-inline">
              <button type="button" className="hw-sm-btn" disabled={index === 0} onClick={() => onReorder(item.id, -1)} aria-label="Move earlier">Up</button>
              <button type="button" className="hw-sm-btn" disabled={index === rows.length - 1} onClick={() => onReorder(item.id, 1)} aria-label="Move later">Down</button>
              <button type="button" className="hw-sm-btn" onClick={() => onOpen(item.id)}>Edit</button>
            </div>
          </li>
        );
      })}
    </ol>
  );
}

function labelStatus(status: string) {
  if (status === "drafting") return "Drafting";
  if (status === "complete") return "Complete";
  return "Planned";
}

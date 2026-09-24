import type { AttentionItem, RecentItem, StoryManagerPayload } from "../types";
import { kindLabel, publicationLabel, relativeTime, storyStatusLabel } from "../format";

type OverviewProps = {
  story: StoryManagerPayload["story"];
  attention: AttentionItem[];
  recent: RecentItem[];
  onAttention: (item: AttentionItem) => void;
  onRecent: (item: RecentItem) => void;
  onCreate: (kind: "chapter" | "character" | "plot_thread" | "note") => void;
};

const ACTIONS: { kind: "chapter" | "character" | "plot_thread" | "note"; title: string; detail: string }[] = [
  { kind: "chapter", title: "New chapter", detail: "Add a chapter to the manuscript, then write it." },
  { kind: "character", title: "New character", detail: "Add someone to the cast. Plot threads attach on their page." },
  { kind: "plot_thread", title: "New plot thread", detail: "A conflict or question the story follows, separate from a chapter." },
  { kind: "note", title: "New note", detail: "An idea that is not a chapter, character, or place yet." },
];

export function Overview({
  story,
  attention,
  recent,
  onAttention,
  onRecent,
  onCreate,
}: OverviewProps) {
  const storyState = storyStatusLabel(story.story_status);

  return (
    <div className="hw-sm-overview">
      <section className="hw-sm-desk-intro">
        <h2>What to do next</h2>
        <p className="hw-sm-meta">
          The row above moves between chapters, cast, world, and the story map. The cards below create something new.
        </p>
      </section>

      <section>
        <h2>Create</h2>
        <div className="hw-sm-guide" aria-label="Create">
          {ACTIONS.map((action) => (
            <button key={action.kind} type="button" onClick={() => onCreate(action.kind)}>
              <strong>{action.title}</strong>
              <span>{action.detail}</span>
            </button>
          ))}
        </div>
      </section>

      <section>
        <h2>Publication</h2>
        <div className="hw-sm-facts" aria-label="Story status">
          <button type="button" onClick={() => onAttention({ id: "publication", label: "", reason: "", action: "", target: "details" })}>
            <span>Who can see it</span>
            <strong>{publicationLabel(story.status)}</strong>
            <small>Publication. Opens story details.</small>
          </button>
          <button type="button" onClick={() => onAttention({ id: "status", label: "", reason: "", action: "", target: "details" })}>
            <span>Where the serial stands</span>
            <strong>{storyState || "Not set"}</strong>
            <small>Story status, such as Ongoing. Opens story details.</small>
          </button>
        </div>
      </section>

      {attention.length > 0 ? (
        <section className="hw-sm-attention">
          <h2>Needs attention</h2>
          <p className="hw-sm-meta">These are missing pieces readers will notice. Each one opens the place to fix it.</p>
          <ul>
            {attention.map((item) => (
              <li key={item.id}>
                <div>
                  <strong>{item.label}</strong>
                  <small>{item.reason}</small>
                </div>
                <button type="button" className="hw-sm-btn" onClick={() => onAttention(item)}>
                  {item.action}
                </button>
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      <section className="hw-sm-recent-block">
        <h2>Recently edited</h2>
        <p className="hw-sm-meta">Chapters, characters, and notes you changed, newest first. Open one to keep going.</p>
        {recent.length === 0 ? (
          <p className="hw-sm-meta">Nothing has been edited yet.</p>
        ) : (
          <ul className="hw-sm-recent">
            {recent.map((item) => (
              <li key={`${item.kind}-${item.id}`}>
                <button type="button" onClick={() => onRecent(item)}>
                  <span>{kindLabel(item.kind)}</span>
                  <strong>{item.title}</strong>
                  <small>{relativeTime(item.updated_at)}</small>
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

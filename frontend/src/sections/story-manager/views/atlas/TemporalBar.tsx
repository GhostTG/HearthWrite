import { useMemo } from "react";
import { useDesk } from "../../deskContext";
import { flattenChapters } from "../../format";
import { chronology, tick, type TimelineEvent } from "../chronology";

export function TemporalBar({
  events, playhead, onSeek, playing, onPlay, character, onCharacter, compare, onCompare,
}: {
  events: TimelineEvent[];
  playhead: number;
  onSeek: (t: number) => void;
  playing: boolean;
  onPlay: () => void;
  character: number;
  onCharacter: (id: number) => void;
  compare: number | null;
  onCompare: () => void;
}) {
  const { entities, links, tree, index_categories } = useDesk().payload;
  const { chapterTicks } = useMemo(
    () => chronology(events, flattenChapters(tree), tree, entities, links, index_categories ?? []),
    [events, tree, entities, links, index_categories],
  );
  const ticks = useMemo(() => {
    const groups = new Map<number, string[]>();
    for (const event of events) {
      const labels = groups.get(event.axis_start) ?? [];
      labels.push(event.name || "Untitled");
      groups.set(event.axis_start, labels);
    }
    return [...groups].sort(([a], [b]) => a - b);
  }, [events]);
  const chapter = chapterTicks.findLast(({ axis }) => axis <= playhead + 0.5) ?? chapterTicks[0];
  const readout = chapter ? `Ch. ${chapter.number}${chapter.title ? ` · ${chapter.title}` : ""}` : tick(playhead);
  const characters = entities.filter((row) => row.entity_type === "character");
  return (
    <div className="atlas-temporal" role="group" aria-label="Atlas time">
      <button type="button" className="btn sm" onClick={onPlay}>{playing ? "Pause" : "Play"}</button>
      <div className="atlas-time-track">
        <input type="range" aria-label="Atlas playhead" aria-valuetext={readout}
          min={0} max={100} step={0.1} value={playhead} onChange={(event) => onSeek(event.target.valueAsNumber)} />
        {(chapterTicks.length > 0 || ticks.length > 0) && (
          <div className="atlas-time-events" role="group" aria-label="Timeline chapters and events">
            {chapterTicks.map((ch) => (
              <button
                key={`ch-${ch.id}`}
                type="button"
                className="atlas-time-ch"
                style={{ left: `${ch.axis}%` }}
                aria-label={`Jump to Chapter ${ch.number}: ${ch.title || "Untitled"}`}
                aria-current={chapter?.id === ch.id ? "time" : undefined}
                title={`Ch. ${ch.number} · ${ch.title || "Untitled"}`}
                onClick={() => onSeek(ch.axis)}
              >
                <span>Ch. {ch.number}</span>
              </button>
            ))}
            {ticks.map(([t, labels]) => {
              const label = `${tick(t)} · ${labels.join(", ")}`;
              return <button key={t} type="button" style={{ left: `${t}%` }} aria-label={label}
                aria-current={t === playhead ? "time" : undefined} title={label} onClick={() => onSeek(t)} />;
            })}
          </div>
        )}
      </div>
      <span className="atlas-time-readout">{readout}</span>
      <select aria-label="Character trail" value={character} onChange={(event) => onCharacter(Number(event.target.value))}>
        <option value={0}>Character trail</option>
        {characters.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
      </select>
      <button type="button" className="btn sm" aria-pressed={compare !== null} onClick={onCompare}>
        {compare === null ? "Compare" : `Compare · ${readout}`}
      </button>
    </div>
  );
}

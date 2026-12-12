import type { ChapterRow, StoryLink } from "../types";

export function ChapterAppearanceGraph({ chapters, links, entityId, onOpen }: {
  chapters: ChapterRow[];
  links: StoryLink[];
  entityId: number;
  onOpen: (id: number) => void;
}) {
  if (!chapters.length) return null;
  const counts = new Map<number, number>();
  for (const link of links) {
    const id = link.from_kind === "entity" && link.from_id === entityId && link.to_kind === "chapter" ? link.to_id
      : link.to_kind === "entity" && link.to_id === entityId && link.from_kind === "chapter" ? link.from_id
        : null;
    if (id !== null) counts.set(id, (counts.get(id) || 0) + 1);
  }
  const peak = chapters.reduce((max, chapter) => Math.max(max, counts.get(chapter.id) || 0), 1);
  const step = Math.max(12, Math.floor(224 / chapters.length));
  const width = chapters.length * step;
  return (
    <div className="hw-sm-appearance-scroll">
      <svg className="hw-sm-appearance-graph" role="group" aria-label="Chapter appearances chart" width={width} height={72} viewBox={`0 0 ${width} 72`}>
        <path className="hw-sm-appearance-axis" d={`M0 56H${width}`} />
        {chapters.map((chapter, i) => {
          const count = counts.get(chapter.id) || 0;
          const height = count / peak * 48;
          const label = `${chapter.title || `Chapter ${i + 1}`}: ${count} ${count === 1 ? "link" : "links"}`;
          const x = step * i;
          const bar = Math.min(step - 4, 18);
          return (
            <g key={chapter.id} role="button" tabIndex={0} aria-label={label} onClick={() => onOpen(chapter.id)}
              onKeyDown={(event) => {
                if (event.key !== "Enter" && event.key !== " ") return;
                event.preventDefault();
                onOpen(chapter.id);
              }}>
              <title>{label}</title>
              <rect className="hw-sm-appearance-hit" x={x} width={step} height={72} />
              <rect className="hw-sm-appearance-bar" x={x + (step - bar) / 2} y={56 - height} width={bar} height={height} />
              <text x={x + step / 2} y={69} textAnchor="middle">{step > 16 || i === 0 || (i + 1) % 5 === 0 ? i + 1 : ""}</text>
            </g>
          );
        })}
      </svg>
    </div>
  );
}

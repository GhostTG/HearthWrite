import { useLayoutEffect, useRef, useState } from "react";
import type { CardDTO } from "../../types/card";
import { Book, Cap, ShelfRail } from "../../shared/h3/shelf";
import { Plank } from "../../shared/h3/icons";
import { HwPackIcon } from "../../shared/hw-icons/HwPackIcon";
import type { HwPackIconName } from "../../shared/hw-icons/packNames";
import { fitStudioRow, STUDIO_COVER_MAX } from "./fitRow";

/** top: one row fitted to the column. wall: Stories page (batch 2) — wrapped rows, one plank each. */
export type StudioShelfMode = "top" | "wall";

export type StudioShelfStory = {
  id: number;
  title: string;
  url: string;
  cover: string;
  momentum?: string;
  readers?: number | null;
  follows?: number | null;
};

type Fit = { cw: number; gap: number };

function formatCount(n: number): string {
  const lang = document.documentElement.lang;
  return Math.max(0, Math.round(n)).toLocaleString(lang || undefined);
}

function momentumChip(label: string): { text: string; className: string } | null {
  const text = label.trim();
  const key = text.toLowerCase();
  if (key === "surging") return { text, className: "md-chip ember" };
  if (key === "strong") return { text, className: "md-chip t-strong" };
  if (key === "rising") return { text, className: "md-chip t-rising" };
  if (key === "quiet") return { text, className: "md-chip t-quiet" };
  if (key === "building") return { text, className: "md-chip" };
  return null;
}

function storyCard(story: StudioShelfStory): CardDTO {
  return {
    id: story.id,
    title: story.title,
    url: story.url,
    cover: story.cover || "",
    author: "",
    genre: "",
    rating: 0,
    readers: typeof story.readers === "number" ? story.readers : 0,
    views: 0,
    excerpt: "",
  };
}

/**
 * Readers + follows in the kit caption-stat row.
 * CapStats is votes / rating / views / chapters; Studio does not show those.
 */
function ShelfStats({ readers, follows }: { readers: number | null; follows: number | null }) {
  const bits: { name: HwPackIconName; label: string; value: string }[] = [];
  if (typeof readers === "number" && Number.isFinite(readers)) {
    bits.push({ name: "stat-readers", label: "Readers", value: formatCount(readers) });
  }
  if (typeof follows === "number" && Number.isFinite(follows)) {
    bits.push({ name: "stat-follows", label: "Follows", value: formatCount(follows) });
  }
  if (!bits.length) return null;
  return (
    <div className="cap-stats" aria-label="Story stats">
      {bits.map((bit) => (
        <span className="cap-stat" key={bit.name} title={bit.label}>
          <HwPackIcon name={bit.name} size={16} className="cap-stat__icon" />
          <span className="cap-stat__val">{bit.value}</span>
        </span>
      ))}
    </div>
  );
}

function ShelfRow({ stories, label }: { stories: StudioShelfStory[]; label: string }) {
  const shelfRef = useRef<HTMLDivElement>(null);
  const [fit, setFit] = useState<Fit>({ cw: STUDIO_COVER_MAX, gap: 16 });
  const count = stories.length;

  useLayoutEffect(() => {
    const shelf = shelfRef.current;
    if (!shelf) return;
    const apply = () => {
      const books = shelf.querySelector<HTMLElement>(".books");
      const inner = books?.clientWidth ?? 0;
      if (inner < 40) return;
      const next = fitStudioRow(inner, Math.max(1, count));
      setFit((prev) => (prev.cw === next.cw && prev.gap === next.gap ? prev : next));
    };
    apply();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(apply) : null;
    ro?.observe(shelf);
    return () => ro?.disconnect();
  }, [count]);

  const coverW = Math.max(1, Math.round(fit.cw));

  return (
    <div
      className="shelf clay-rail"
      ref={shelfRef}
      style={{
        ["--n" as string]: String(Math.max(1, count)),
        ["--cw" as string]: `${fit.cw}px`,
        ["--sg" as string]: `${fit.gap}px`,
        ["--pin" as string]: "0px",
        ["--sg-min" as string]: "12px",
      }}
    >
      <ShelfRail label={label}>
        <div className="rail-track">
          <div className="books books--cin" style={{ gap: `${fit.gap}px` }}>
            {stories.map((story) => {
              const card = storyCard(story);
              const chip = momentumChip(story.momentum || "");
              return (
                <div className="bk-col" key={story.id || story.url || story.title}>
                  <Book card={card} w={coverW} wtrPin={false} />
                  <Cap card={card} stats={false}>
                    {chip ? <span className={chip.className}>{chip.text}</span> : null}
                    <ShelfStats
                      readers={typeof story.readers === "number" ? story.readers : null}
                      follows={typeof story.follows === "number" ? story.follows : null}
                    />
                  </Cap>
                </div>
              );
            })}
          </div>
          <Plank l={1} lx="30%" className="cplank" />
        </div>
      </ShelfRail>
    </div>
  );
}

export function StudioShelf({
  stories,
  mode = "top",
}: {
  stories: StudioShelfStory[];
  mode?: StudioShelfMode;
}) {
  useLayoutEffect(() => {
    const html = document.documentElement;
    html.classList.add("hw-h3-home");
    return () => {
      html.classList.remove("hw-h3-home");
    };
  }, []);

  if (!stories.length) return null;

  return (
    <div className="hw-studio-shelf hw-h3" data-mode={mode}>
      <ShelfRow stories={stories} label={mode === "wall" ? "Stories" : "Your top stories"} />
    </div>
  );
}

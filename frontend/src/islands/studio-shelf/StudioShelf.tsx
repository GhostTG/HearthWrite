import { useLayoutEffect, useRef, useState } from "react";
import type { CardDTO } from "../../types/card";
import { Book, Cap } from "../../shared/h3/shelf";
import { Plank } from "../../shared/h3/icons";
import { HwPackIcon } from "../../shared/hw-icons/HwPackIcon";
import type { HwPackIconName } from "../../shared/hw-icons/packNames";
import { fitShelfGap } from "../../shared/h3/shelfFit";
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
  rating?: number;
  chapters?: number;
  status?: string;
};

type Fit = { cw: number; gap: number };

/** Rail content box, minus the track's horizontal padding. That is the well the books sit in. */
function measureRailInner(root: ParentNode): number {
  const rail = root.querySelector<HTMLElement>(".rail");
  if (!rail) return 0;
  const railStyle = getComputedStyle(rail);
  const railPad = (parseFloat(railStyle.paddingLeft) || 0) + (parseFloat(railStyle.paddingRight) || 0);
  const track = rail.querySelector<HTMLElement>(".rail-track");
  const trackStyle = track ? getComputedStyle(track) : null;
  const trackPad = trackStyle
    ? (parseFloat(trackStyle.paddingLeft) || 0) + (parseFloat(trackStyle.paddingRight) || 0)
    : 0;
  return Math.max(0, rail.clientWidth - railPad - trackPad);
}

function formatCount(n: number): string {
  const lang = document.documentElement.lang;
  return Math.max(0, Math.round(n)).toLocaleString(lang || undefined);
}

function storyChip(story: StudioShelfStory): { text: string; className: string } | null {
  if ((story.status || "").toLowerCase() === "draft") {
    return { text: "Draft", className: "md-chip t-quiet" };
  }
  return momentumChip(story.momentum || "");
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
function ShelfStats({ story, wall }: { story: StudioShelfStory; wall: boolean }) {
  const bits: { name: HwPackIconName; label: string; value: string }[] = [];
  if (wall && story.chapters === 0) {
    return <span className="hw-stories-none">No chapters yet</span>;
  }
  if (typeof story.readers === "number" && Number.isFinite(story.readers)) {
    bits.push({ name: "stat-readers", label: "Readers", value: formatCount(story.readers) });
  }
  if (wall) {
    if (typeof story.rating === "number" && story.rating > 0) {
      const lang = document.documentElement.lang;
      bits.push({
        name: "stat-rating",
        label: "Rating",
        value: story.rating.toLocaleString(lang || undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 }),
      });
    }
    if (typeof story.chapters === "number" && story.chapters > 0) {
      bits.push({ name: "stat-chapters", label: "Chapters", value: formatCount(story.chapters) });
    }
  } else if (typeof story.follows === "number" && Number.isFinite(story.follows)) {
    bits.push({ name: "stat-follows", label: "Follows", value: formatCount(story.follows) });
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

function ShelfRow({
  stories,
  label,
  slots,
  wall = false,
}: {
  stories: StudioShelfStory[];
  label: string;
  /** Full-row capacity. A short last row keeps this gap instead of stretching covers. */
  slots?: number;
  wall?: boolean;
}) {
  const shelfRef = useRef<HTMLDivElement>(null);
  const [fit, setFit] = useState<Fit>({ cw: STUDIO_COVER_MAX, gap: 16 });
  const count = stories.length;
  const fitCount = Math.max(1, slots ?? count);

  useLayoutEffect(() => {
    const shelf = shelfRef.current;
    if (!shelf) return;
    const apply = () => {
      const inner = measureRailInner(shelf);
      if (inner < 40) return;
      const next = fitStudioRow(inner, fitCount);
      setFit((prev) => (prev.cw === next.cw && prev.gap === next.gap ? prev : next));
    };
    apply();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(apply) : null;
    ro?.observe(shelf);
    return () => ro?.disconnect();
  }, [fitCount]);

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
      <div className="shelf-band">
        <div className="rail" aria-label={label}>
        <div className="rail-track">
          <div className="books books--cin" style={{ gap: `${fit.gap}px`, justifyContent: "flex-start" }}>
            {stories.map((story) => {
              const card = storyCard(story);
              const chip = storyChip(story);
              return (
                <div className="bk-col" key={story.id || story.url || story.title}>
                  <Book card={card} w={coverW} wtrPin={false} />
                  <Cap card={card} stats={false}>
                    {chip ? <span className={chip.className}>{chip.text}</span> : null}
                    <ShelfStats story={story} wall={wall} />
                  </Cap>
                </div>
              );
            })}
          </div>
          <Plank l={1} lx="30%" className="cplank" />
        </div>
        </div>
      </div>
    </div>
  );
}

function orderedStories(stories: StudioShelfStory[], order: string | null, status: string): StudioShelfStory[] {
  if (order !== null) {
    const byId = new Map(stories.map((story) => [String(story.id), story]));
    return order
      .split(",")
      .map((id) => byId.get(id))
      .filter((story): story is StudioShelfStory => Boolean(story));
  }
  if (status && status !== "all") {
    return stories.filter((story) => (story.status || "") === status);
  }
  return stories;
}

function chunkStories(stories: StudioShelfStory[], size: number): StudioShelfStory[][] {
  const rows: StudioShelfStory[][] = [];
  const step = Math.max(1, size);
  for (let i = 0; i < stories.length; i += step) rows.push(stories.slice(i, i + step));
  return rows;
}

export function StudioShelf({
  stories,
  mode = "top",
  status = "all",
}: {
  stories: StudioShelfStory[];
  mode?: StudioShelfMode;
  status?: string;
}) {
  const hostRef = useRef<HTMLDivElement>(null);
  const [order, setOrder] = useState<string | null>(null);
  const [cols, setCols] = useState(6);

  useLayoutEffect(() => {
    const html = document.documentElement;
    html.classList.add("hw-h3-home");
    return () => {
      html.classList.remove("hw-h3-home");
    };
  }, []);

  useLayoutEffect(() => {
    if (mode !== "wall") return;
    const mount = hostRef.current?.closest<HTMLElement>("[data-hw-studio-shelf]");
    if (!mount) return;
    const read = () => setOrder(mount.getAttribute("data-hw-stories-order"));
    read();
    mount.addEventListener("hw-stories-filter", read);
    return () => mount.removeEventListener("hw-stories-filter", read);
  }, [mode]);

  useLayoutEffect(() => {
    if (mode !== "wall") return;
    const host = hostRef.current;
    if (!host) return;
    const apply = () => {
      const width = measureRailInner(host);
      if (width < 40) return;
      const next = Math.max(1, fitShelfGap({ trackWidth: width, coverW: STUDIO_COVER_MAX, minGap: 12 }).cols);
      setCols((prev) => (prev === next ? prev : next));
    };
    apply();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(apply) : null;
    ro?.observe(host);
    return () => ro?.disconnect();
  }, [mode, stories.length, order]);

  if (!stories.length) return null;

  const shown = mode === "wall" ? orderedStories(stories, order, status) : stories;
  const rows = mode === "wall" ? chunkStories(shown, cols) : [];

  return (
    <div className="hw-studio-shelf hw-h3" data-mode={mode} ref={hostRef}>
      {mode === "wall"
        ? rows.map((row) => (
            <ShelfRow
              key={row.map((story) => story.id).join("-") || row[0]?.title}
              stories={row}
              slots={cols}
              wall
              label="Stories"
            />
          ))
        : <ShelfRow stories={shown} label="Your top stories" />}
    </div>
  );
}

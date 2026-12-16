import { useEffect, useState, type RefObject } from "react";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem, ExploreLane } from "../../../types/explore";
import { EXPLORE_GRID_COV, exploreFitRow, type ExploreGridFit } from "./exploreGrid";

export const FALLBACK_LANES: ExploreLane[] = [
  { sort: "momentum", label: "Trending" },
  { sort: "popularity", label: "Popular" },
  { sort: "bingeability", label: "Bingeable" },
  { sort: "hidden_gem", label: "Hidden Gems" },
  { sort: "new", label: "New & Noteworthy" },
];

export const FALLBACK_SORTS = [
  "title",
  "word_count",
  "chapters",
  "published",
  "recently_updated",
  "most_followed",
  "most_readers",
  "most_views",
];

export const LIGHTS = ["18%", "72%", "38%"];

/** CapStats card: real rating/views/chapters only — never invent sample stats. */
export function capCardFromItem(item: ExploreItem): CardDTO {
  const card = item.card;
  const base: CardDTO = card || {
    id: item.id,
    title: item.title,
    url: item.url,
    cover: "",
    author: "",
    genre: "",
    rating: 0,
    readers: 0,
    views: 0,
    excerpt: "",
  };
  return {
    ...base,
    id: item.id,
    rating: Number(base.rating) || Number(item.rating_weighted) || 0,
    views: Math.max(0, Math.round(Number(base.views) || Number(item.views) || 0)),
    chapters: Math.max(0, Math.round(Number(base.chapters) || Number(item.chapter_count) || 0)),
    readers: Math.max(0, Math.round(Number(base.readers) || Number(item.readers) || 0)),
  };
}

export function bookCardFromItem(item: ExploreItem): CardDTO & { cloth?: [string, string] } {
  const base = capCardFromItem(item);
  const cloth = (item.card as { cloth?: [string, string] } | undefined)?.cloth;
  return cloth ? { ...base, cloth } : base;
}

export function useShelfCols(measureRef: RefObject<HTMLElement | null>): ExploreGridFit {
  const [fit, setFit] = useState<ExploreGridFit>({ cols: 2, gap: 24, coverW: EXPLORE_GRID_COV });
  useEffect(() => {
    const el = measureRef.current;
    if (!el) return;
    const sync = () => {
      setFit(exploreFitRow(el.clientWidth));
    };
    sync();
    if (typeof ResizeObserver === "undefined") {
      window.addEventListener("resize", sync);
      return () => window.removeEventListener("resize", sync);
    }
    const ro = new ResizeObserver(sync);
    ro.observe(el);
    window.addEventListener("resize", sync);
    return () => {
      ro.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, [measureRef]);
  return fit;
}

export function pageWindow(page: number, total: number): Array<number | "gap"> {
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
  const out: Array<number | "gap"> = [1];
  const lo = Math.max(2, page - 1);
  const hi = Math.min(total - 1, page + 1);
  if (lo > 2) out.push("gap");
  for (let p = lo; p <= hi; p += 1) out.push(p);
  if (hi < total - 1) out.push("gap");
  out.push(total);
  return out;
}

export function plain(text: string): string {
  if (!text || !text.includes("&")) return text;
  return text
    .replace(/&(?:#(?:8217|x2019)|rsquo);/gi, "\u2019")
    .replace(/&(?:#(?:8216|x2018)|lsquo);/gi, "\u2018")
    .replace(/&(?:#(?:8220|x201C)|ldquo);/gi, "\u201c")
    .replace(/&(?:#(?:8221|x201D)|rdquo);/gi, "\u201d")
    .replace(/&(?:[#]8211|ndash);/gi, "\u2013")
    .replace(/&(?:[#]8212|mdash);/gi, "\u2014")
    .replace(/&(?:[#]038|amp);/g, "&")
    .replace(/&quot;/g, "\"")
    .replace(/&(?:[#]039|apos);/g, "'");
}

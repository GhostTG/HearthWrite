import { useCallback, useEffect, useMemo, useState } from "react";
import { randInt, rng, type H3Payload, type H3Story } from "./h3data";
import { exploreUrl } from "./homeH3Urls";
import { Plank } from "../../../shared/h3/icons";
import { ShelfSpine } from "../../../shared/h3/spine";
import { Lnk, ShelfRail } from "../../../shared/h3/shelf";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "./HomeShelfSceneOverlay";

const SHELF_OPEN = "hw-h3-shelf-open";
type SortMode = "date" | "readers" | "genre";

export function StoryShelf({ h3, opened }: { h3: H3Payload; opened: Set<number> }) {
  const [sort, setSort] = useState<SortMode>("date");
  const [openId, setRaw] = useState(0);
  const setOpenId = useCallback((id: number) => {
    setRaw(id);
    if (id) window.dispatchEvent(new CustomEvent(SHELF_OPEN, { detail: "story" }));
  }, []);

  useEffect(() => {
    const other = (e: Event) => { if ((e as CustomEvent<string>).detail !== "story") setRaw(0); };
    window.addEventListener(SHELF_OPEN, other);
    return () => window.removeEventListener(SHELF_OPEN, other);
  }, []);
  useEffect(() => {
    if (!openId) return;
    const onDoc = (e: MouseEvent) => { if (!(e.target as HTMLElement).closest(".ssi.open")) setRaw(0); };
    const onKey = (e: KeyboardEvent) => { if (e.key === "Escape") setRaw(0); };
    document.addEventListener("click", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("click", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [openId]);

  const items = useMemo(() => {
    const list = h3.order.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[];
    const byReads = (a: H3Story, b: H3Story) => b.readers - a.readers || b.views - a.views || a.title.localeCompare(b.title);
    const sorted = sort === "readers"
      ? [...list].sort(byReads)
      : sort === "genre"
        ? [...list].sort((a, b) => (a.genre || "~").localeCompare(b.genre || "~") || byReads(a, b))
        : [...list].sort((a, b) => b.published_ts - a.published_ts || b.id - a.id);
    return sorted.map((s) => {
      const r = rng(s.id * 97 + 21);
      const w = randInt(r, 47, 65);
      const h = randInt(r, 220, 256);
      return { s, w, h, cw: Math.round(h / 1.5) };
    });
  }, [h3, sort]);

  if (!items.length) return null;
  const SORTS: [SortMode, string][] = [["date", "Date published"], ["readers", "Most readers"], ["genre", "Genre"]];
  return (
    <section className="sec" aria-label="Story shelf">
      <div className="sh">
        <h2 className="st">Story shelf</h2>
        <div className="shc">
          <div className="seg" role="group" aria-label="Sort the story shelf">
            {SORTS.map(([id, label]) => (
              <button key={id} type="button" aria-pressed={sort === id} className={sort === id ? "on" : undefined} onClick={() => { setOpenId(0); setSort(id); }}>
                {label}
              </button>
            ))}
          </div>
          <Lnk href={exploreUrl()} />
        </div>
      </div>
      <div className="shelf ssh clay-rail">
        <ShelfRail
          label="Story shelf spines"
          className="rail ssclip cspr"
          decor={<HomeShelfCorners />}
          ledge={
            <Plank l={0.42} lx="50%" className="cplank full">
              <HomeShelfLedgeDecor />
            </Plank>
          }
        >
          <div className="ssrow">
            {items.map(({ s, w, h, cw }) => (
              <ShelfSpine key={s.id} s={s} w={w} h={h} cw={cw} isOpen={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
            ))}
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

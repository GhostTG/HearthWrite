import { useEffect, useId, useRef, useState } from "react";
import type { ExploreFiltersSchema, ExploreLane, ExploreQueryState } from "../../../types/explore";
import { Caret } from "./ExploreShelfIcons";

type ExploreShelfControlsProps = {
  phone: boolean;
  lanes: ExploreLane[];
  sorts: string[];
  schema: ExploreFiltersSchema | null;
  query: ExploreQueryState;
  catalogOn: boolean;
  sortDir: "asc" | "desc";
  total: number;
  storyWord: string;
  perPageOptions: number[];
  fittedPerPage: number;
  onLaneChange: (lane: string) => void;
  onPerPageChange: (perPage: number) => void;
  onCatalogSortChange: (sort: string) => void;
  onSortDirChange: (dir: "asc" | "desc") => void;
};

export function ExploreShelfControls({
  phone,
  lanes,
  sorts,
  schema,
  query,
  catalogOn,
  sortDir,
  total,
  storyWord,
  perPageOptions,
  fittedPerPage,
  onLaneChange,
  onPerPageChange,
  onCatalogSortChange,
  onSortDirChange,
}: ExploreShelfControlsProps) {
  const moreRef = useRef<HTMLDivElement>(null);
  const [moreOpen, setMoreOpen] = useState(false);
  const moreId = useId();

  let shown = lanes;
  let more: ExploreLane[] = [];
  if (!phone && lanes.length > 6) {
    const active = lanes.findIndex((lane) => lane.sort === query.lane);
    shown = lanes.slice(0, 5);
    more = lanes.slice(5);
    if (active >= 5) {
      more.splice(active - 5, 1);
      more.unshift(shown[4]);
      shown[4] = lanes[active];
    }
  }

  useEffect(() => {
    if (!moreOpen) return undefined;
    const onDoc = (event: MouseEvent) => {
      if (moreRef.current && !moreRef.current.contains(event.target as Node)) setMoreOpen(false);
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setMoreOpen(false);
    };
    document.addEventListener("mousedown", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [moreOpen]);

  return (
    <div className="hw-e7-ctl">
      <div className="hw-e7-seg hw-e7-lanes" role="group" aria-label="Lists">
        {shown.map((lane) => (
          <button
            key={lane.sort}
            type="button"
            className={`hw-e7-hit${query.lane === lane.sort ? " is-on" : ""}`}
            aria-pressed={query.lane === lane.sort}
            onClick={() => onLaneChange(lane.sort)}
          >
            {lane.label}
          </button>
        ))}
        {more.length ? (
          <div className="hw-e7-more" ref={moreRef}>
            <button
              type="button"
              className="hw-e7-hit"
              aria-expanded={moreOpen}
              aria-controls={moreId}
              onClick={() => setMoreOpen((open) => !open)}
            >
              More
              <Caret />
            </button>
            {moreOpen ? (
              <div id={moreId} className="hw-e7-more-pop" role="listbox" aria-label="More lists">
                {more.map((lane) => (
                  <button
                    key={lane.sort}
                    type="button"
                    role="option"
                    aria-selected={query.lane === lane.sort}
                    className={`hw-e7-hit${query.lane === lane.sort ? " is-on" : ""}`}
                    onClick={() => {
                      onLaneChange(lane.sort);
                      setMoreOpen(false);
                    }}
                  >
                    {lane.label}
                  </button>
                ))}
              </div>
            ) : null}
          </div>
        ) : null}
      </div>
      <div className="hw-e7-tools">
        <span className="hw-e7-count">
          {total.toLocaleString()} {storyWord}
        </span>
        <label className="hw-e7-sel hw-e7-sel--per-page">
          <span className="k">Per page</span>
          <select
            aria-label="Per page"
            value={fittedPerPage}
            onChange={(event) => onPerPageChange(Number(event.target.value))}
          >
            {perPageOptions.map((n) => (
              <option key={n} value={n}>
                {n}
              </option>
            ))}
          </select>
          <Caret />
        </label>
        <label className="hw-e7-sel">
          <span className="k">Sort</span>
          <select
            aria-label="Sort"
            value={catalogOn ? query.sortBy : ""}
            onChange={(event) => onCatalogSortChange(event.target.value)}
          >
            <option value="">List order</option>
            {sorts.map((key) => (
              <option key={key} value={key}>
                {schema?.sort_labels?.[key] || key.replace(/_/g, " ")}
              </option>
            ))}
          </select>
          <Caret />
        </label>
        {catalogOn ? (
          <div className="hw-e7-dir" role="group" aria-label="Sort direction">
            {(phone ? [sortDir] : ["asc", "desc"] as const).map((dir) => {
              const active = dir === sortDir;
              const asc = dir === "asc";
              return (
                <button
                  key={phone ? "toggle" : dir}
                  type="button"
                  className={phone ? "hw-e7-hit hw-e7-phone-dir" : `hw-e7-hit${active ? " is-on" : ""}`}
                  aria-label={phone ? `Switch to ${asc ? "descending" : "ascending"} order` : undefined}
                  aria-pressed={phone ? undefined : active}
                  onClick={() => onSortDirChange(phone ? (asc ? "desc" : "asc") : dir)}
                >
                  {phone ? (asc ? "↑" : "↓") : (asc ? "Asc" : "Desc")}
                </button>
              );
            })}
          </div>
        ) : null}
      </div>
    </div>
  );
}

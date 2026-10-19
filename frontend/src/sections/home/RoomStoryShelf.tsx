import { useEffect, useId, useMemo, useRef, useState } from "react";
import { StoryBook } from "../../components/StoryBook";
import { fetchSpineDetail, fetchSpineIndex } from "../../lib/fetchSpine";
import { usePhone } from "../../phone";
import type { SpineDetailDTO, SpineIndexDTO, SpineSort } from "../../types/spine";
import { RoomLamp } from "./RoomLamp";
import { shortDate } from "./roomFormat";

type RoomStoryShelfProps = {
  restSpine: string;
  restNonce?: string;
};

const SORTS = [
  ["published", "Date published"],
  ["readers", "Most readers"],
  ["genre", "Genre"],
] as const;

function sortSpines(items: SpineIndexDTO[], sort: SpineSort): SpineIndexDTO[] {
  const next = [...items];
  if (sort === "published") {
    next.sort((a, b) => (b.published_ts || 0) - (a.published_ts || 0) || b.id - a.id);
  } else if (sort === "readers") {
    next.sort((a, b) => (b.readers || 0) - (a.readers || 0) || a.id - b.id);
  } else {
    next.sort(
      (a, b) => String(a.genre).localeCompare(String(b.genre)) || a.title.localeCompare(b.title) || a.id - b.id,
    );
  }
  return next;
}

function chunk<T>(items: T[], size: number): T[][] {
  const rows: T[][] = [];
  for (let index = 0; index < items.length; index += size) rows.push(items.slice(index, index + size));
  return rows;
}

export function RoomStoryShelf({ restSpine, restNonce }: RoomStoryShelfProps) {
  const titleId = useId();
  const phone = usePhone();
  const [items, setItems] = useState<SpineIndexDTO[]>([]);
  const [status, setStatus] = useState<"loading" | "ready" | "error">("loading");
  const [sort, setSort] = useState<SpineSort>("published");
  const [covers, setCovers] = useState<Map<number, SpineDetailDTO>>(new Map());
  const coversRef = useRef(covers);
  coversRef.current = covers;

  useEffect(() => {
    let cancelled = false;
    setStatus("loading");
    void fetchSpineIndex(restSpine, restNonce)
      .then((payload) => {
        if (cancelled) return;
        setItems(payload.items);
        setStatus("ready");
      })
      .catch(() => {
        if (!cancelled) setStatus("error");
      });
    return () => {
      cancelled = true;
    };
  }, [restSpine, restNonce]);

  const sorted = useMemo(() => sortSpines(items, sort), [items, sort]);
  const shown = useMemo(() => sorted.slice(0, phone ? 12 : 16), [sorted, phone]);
  const rows = useMemo(() => (phone ? [shown] : chunk(shown, 8)), [shown, phone]);

  useEffect(() => {
    const missing = shown.filter((item) => !coversRef.current.has(item.id));
    if (!missing.length) return undefined;
    let cancelled = false;
    void Promise.all(
      missing.map((item) =>
        fetchSpineDetail(restSpine, item.id, restNonce)
          .then((detail) => [item.id, detail] as const)
          .catch(() => null),
      ),
    ).then((loaded) => {
      if (cancelled) return;
      setCovers((prev) => {
        const next = new Map(prev);
        for (const row of loaded) {
          if (row) next.set(row[0], row[1]);
        }
        return next;
      });
    });
    return () => {
      cancelled = true;
    };
  }, [shown, restSpine, restNonce]);

  if (status === "error" || (status === "ready" && !sorted.length)) return null;

  return (
    <section className="hw-room-spine" data-hw-section="home.spine_shelf" aria-labelledby={titleId}>
      <header className="hw-room-spine__head">
        <div>
          <p className="hw-room-kicker">Every published story</p>
          <h2 id={titleId} className="hw-room-title">
            Story shelf
          </h2>
          <p className="hw-room-sub">Shelved face out, with the day each one was published.</p>
        </div>
        <div className="hw-room-spine__sorts" role="group" aria-label="Sort stories">
          {SORTS.map(([value, label]) => (
            <button
              key={value}
              type="button"
              className={`hw-room-chip${sort === value ? " is-on" : ""}`}
              aria-pressed={sort === value}
              onClick={() => setSort(value)}
            >
              {label}
            </button>
          ))}
        </div>
      </header>

      {status === "loading" && items.length === 0 ? (
        <p className="hw-room-empty" aria-busy="true">
          Gathering the shelf…
        </p>
      ) : (
        rows.map((row, rowIndex) => (
          <div key={row[0]?.id ?? rowIndex} className="hw-room-plank hw-room-spine__plank">
            {rowIndex === 0 ? <RoomLamp className="hw-room-plank__lamp" /> : null}
            <div className="hw-room-plank__glow" aria-hidden="true" />
            <div className="hw-room-spine__track" role="list">
              {row.map((item) => {
                const detail = covers.get(item.id);
                const when = shortDate(item.published_at, item.published_ts);
                return (
                  <div key={item.id} className="hw-room-spine__item" role="listitem">
                    <StoryBook
                      className="hw-room-face"
                      title={item.title}
                      url={detail?.chapter_url || detail?.url || item.url}
                      cover={detail?.cover || ""}
                      ctaLabel="Open"
                    />
                    {when ? <p className="hw-room-spine__date">{when}</p> : null}
                  </div>
                );
              })}
            </div>
            <div className="hw-room-plank__lip" aria-hidden="true" />
          </div>
        ))
      )}
      {sorted.length > shown.length ? (
        <p className="hw-room-spine__more">
          {shown.length} of {sorted.length} stories on these shelves
        </p>
      ) : null}
    </section>
  );
}

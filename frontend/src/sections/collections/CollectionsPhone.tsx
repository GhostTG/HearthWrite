import { useEffect, useId, useMemo, useState, type CSSProperties } from "react";
import { createPortal } from "react-dom";
import { PeriodFilter } from "../../components/PeriodFilter";
import { StoryCard } from "../../components/StoryCard";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import type {
  CollectionsPayload,
  CollectionsPeriod,
  CollectionsPeriodBoard,
  CollectionsShelfDTO,
} from "../../types/collections";
import { CollectionsPhoneArt } from "./CollectionsPhoneArt";
import "./collections-phone.css";

type CollectionsPhoneProps = {
  payload: CollectionsPayload;
};

type OpenList =
  | { kind: "best" }
  | { kind: "popular" }
  | { kind: "shelf"; id: string };

type Tile = {
  key: string;
  art: string;
  title: string;
  kicker?: string;
  open: OpenList;
};

type OpenDetail = {
  story: CardDTO;
  origin: DOMRect;
};

function realStories(list: CardDTO[] | undefined): CardDTO[] {
  return (list ?? []).filter((story) => story && story.id > 0 && !story.is_dummy);
}

function boardForPeriod(payload: CollectionsPayload, period: CollectionsPeriod): CollectionsPeriodBoard {
  const fromBoards = payload.period_boards?.[period];
  if (fromBoards) {
    return {
      best_story: fromBoards.best_story ?? null,
      popular: fromBoards.popular ?? [],
    };
  }
  return {
    best_story: payload.best_story ?? null,
    popular: payload.popular ?? [],
  };
}

function buildTiles(shelves: CollectionsShelfDTO[]): Tile[] {
  const tiles: Tile[] = [
    { key: "best", art: "best", title: "Best Story", kicker: "This period", open: { kind: "best" } },
    { key: "popular", art: "popular", title: "Popular", kicker: "Most read", open: { kind: "popular" } },
  ];
  for (const shelf of shelves) {
    tiles.push({
      key: `shelf-${shelf.id}`,
      art: shelf.id,
      title: shelf.title,
      kicker: shelf.kicker,
      open: { kind: "shelf", id: shelf.id },
    });
  }
  return tiles;
}

export function CollectionsPhone({ payload }: CollectionsPhoneProps) {
  const [period, setPeriod] = useState<CollectionsPeriod>("weekly");
  const [openList, setOpenList] = useState<OpenList | null>(null);
  const [detail, setDetail] = useState<OpenDetail | null>(null);
  const [entered, setEntered] = useState(false);
  const titleId = useId();

  const shelves = payload.shelves ?? [];
  const tiles = useMemo(() => buildTiles(shelves), [shelves]);
  const board = useMemo(() => boardForPeriod(payload, period), [payload, period]);

  const activeTile = openList
    ? tiles.find((tile) => {
        if (tile.open.kind !== openList.kind) return false;
        if (tile.open.kind === "shelf" && openList.kind === "shelf") return tile.open.id === openList.id;
        return true;
      }) ?? null
    : null;

  const stories = useMemo(() => {
    if (!openList) return [];
    if (openList.kind === "best") {
      const story = board.best_story;
      return story && story.id > 0 && !story.is_dummy ? [story] : [];
    }
    if (openList.kind === "popular") return realStories(board.popular);
    const shelf = shelves.find((row) => row.id === openList.id);
    return realStories(shelf?.stories);
  }, [openList, board, shelves]);

  useEffect(() => {
    if (!detail) return;
    const frame = window.requestAnimationFrame(() => setEntered(true));
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setEntered(false);
        window.setTimeout(() => setDetail(null), 220);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => {
      window.cancelAnimationFrame(frame);
      window.removeEventListener("keydown", onKey);
    };
  }, [detail]);

  const closeDetail = () => {
    setEntered(false);
    window.setTimeout(() => setDetail(null), 220);
  };

  const openStory = detail?.story ?? null;
  const bucket = openStory ? genreBucketFromSlug(openStory.genre || "") : "fantasy";
  const readUrl = openStory?.chapter_url || openStory?.url || "#";

  const modal =
    detail && openStory
      ? createPortal(
          <div
            className={`hw-collections-phone-modal${entered ? " hw-collections-phone-modal--open" : ""}`}
            role="presentation"
            onClick={closeDetail}
          >
            <div
              className="hw-collections-phone-modal__dialog"
              role="dialog"
              aria-modal="true"
              aria-labelledby={titleId}
              style={
                {
                  "--hw-spine-origin-x": `${detail.origin.left + detail.origin.width / 2}px`,
                  "--hw-spine-origin-y": `${detail.origin.top + detail.origin.height / 2}px`,
                  "--hw-collections-modal-bg": genreColorToken(bucket),
                } as CSSProperties
              }
              onClick={(event) => event.stopPropagation()}
            >
              <button type="button" className="hw-collections-phone-modal__close" onClick={closeDetail} aria-label="Close">
                ×
              </button>
              <div className="hw-collections-phone-modal__body">
                <div className="hw-collections-phone-modal__cover-wrap">
                  {openStory.cover ? (
                    <img className="hw-collections-phone-modal__cover" src={openStory.cover} alt="" />
                  ) : (
                    <div className="hw-collections-phone-modal__cover-fallback" />
                  )}
                </div>
                <div className="hw-collections-phone-modal__copy">
                  {openStory.genre ? (
                    <Text variant="label" as="p" className="hw-collections-phone-modal__genre">
                      {openStory.genre}
                    </Text>
                  ) : null}
                  <Text variant="title" as="h3" id={titleId} className="hw-collections-phone-modal__title">
                    {openStory.title}
                  </Text>
                  <Text variant="meta" as="p" className="hw-collections-phone-modal__meta">
                    {[
                      openStory.author,
                      openStory.rating > 0 ? `★ ${openStory.rating.toFixed(1)}` : "",
                      openStory.readers > 0 ? `${openStory.readers} readers` : "",
                      openStory.last_chapter ? openStory.last_chapter : "",
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                  </Text>
                  {openStory.excerpt ? (
                    <Text variant="body" as="p" className="hw-collections-phone-modal__excerpt">
                      {openStory.excerpt}
                    </Text>
                  ) : null}
                  <div className="hw-collections-phone-modal__actions">
                    <Button href={readUrl} variant="primary" size="small">
                      Open story
                      <Icon name="chevron" />
                    </Button>
                  </div>
                </div>
              </div>
            </div>
          </div>,
          document.body,
        )
      : null;

  return (
    <div className="hw-collections-phone" data-hw-section="collections.phone">
      {activeTile && openList ? (
        <section className="hw-collections-phone__list" aria-labelledby="hw-collections-phone-list-title">
          <div className="hw-collections-phone__list-head">
            <button type="button" className="hw-collections-phone__back" onClick={() => setOpenList(null)}>
              <Icon name="chevron" className="hw-collections-phone__back-icon" />
              Collections
            </button>
            <h2 id="hw-collections-phone-list-title" className="hw-collections-phone__list-title">
              {activeTile.title}
            </h2>
          </div>
          {openList.kind === "best" || openList.kind === "popular" ? (
            <PeriodFilter value={period} onChange={setPeriod} />
          ) : null}
          {stories.length ? (
            <div className="hw-collections-phone__stories" role="list">
              {stories.map((story) => (
                <div key={story.id} role="listitem">
                  <StoryCard
                    story={story}
                    density="compact"
                    layout="rail"
                    onActivate={(next, origin) => setDetail({ story: next, origin })}
                  />
                </div>
              ))}
            </div>
          ) : (
            <p className="hw-collections-phone__empty">Nothing in this collection yet.</p>
          )}
        </section>
      ) : (
        <div className="hw-collections-phone__grid">
          {tiles.map((tile) => (
            <button
              key={tile.key}
              type="button"
              className="hw-collections-phone__tile"
              onClick={() => setOpenList(tile.open)}
            >
              <span className="hw-collections-phone__art">
                <CollectionsPhoneArt art={tile.art} />
              </span>
              <span className="hw-collections-phone__label">
                {tile.kicker ? <span className="hw-collections-phone__kicker">{tile.kicker}</span> : null}
                <span className="hw-collections-phone__name">{tile.title}</span>
              </span>
            </button>
          ))}
        </div>
      )}
      {modal}
    </div>
  );
}

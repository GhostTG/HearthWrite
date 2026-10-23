import { useCallback, useMemo, useState, type CSSProperties } from "react";
import { EmberField } from "../../components/EmberField";
import { PeriodFilter } from "../../components/PeriodFilter";
import { Stage } from "../../primitives/Stage";
import { getWpCollectionsBootstrap } from "../../islands/collections/bootstrap";
import { fillCollectionsCardSlots } from "../../lib/fillCollectionsCardSlots";
import { postRegistryAction } from "../../lib/registryAjax";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";
import type { CollectionsPeriod, CollectionsPeriodBoard } from "../../types/collections";
import type { CollectionsPayload } from "../../types/collections";
import paperGrain from "../../assets/textures/paper-grain.webp";
import heroGrain from "../../assets/textures/hero-grain.webp";
import { BestStoryPanel } from "./BestStoryPanel";
import { CollectionsShelves } from "./CollectionsShelves";
import { GenreSpotlight } from "./GenreSpotlight";
import { PopularRankList } from "./PopularRankList";
import { WantToReadCarousel } from "./WantToReadCarousel";
import { CollectionsPhone } from "./CollectionsPhone";
import { roomUiEnabled } from "../../lib/roomUi";
import { CollectionsRoom } from "./room/CollectionsRoom";
import "./collections-app.css";

type CollectionsAppProps = {
  payload: CollectionsPayload;
};

function bootUrl(
  key: "exploreUrl" | "libraryUrl" | "popularUrl",
  fallback: string,
): string {
  const boot = window.HearthwriteCollections;
  const value = boot?.[key];
  return typeof value === "string" && value ? value : fallback;
}

function realWantToRead(list: CardDTO[] | undefined): CardDTO[] {
  return (list ?? []).filter((s) => s.id > 0 && !s.is_dummy);
}

function boardForPeriod(
  payload: CollectionsPayload,
  period: CollectionsPeriod,
): CollectionsPeriodBoard {
  const fromBoards = payload.period_boards?.[period];
  if (fromBoards) {
    return {
      best_story: fromBoards.best_story ?? null,
      popular: fromBoards.popular ?? [],
    };
  }
  if (period === "weekly") {
    return {
      best_story: payload.best_story ?? null,
      popular: payload.popular ?? [],
    };
  }
  return {
    best_story: payload.best_story ?? null,
    popular: payload.popular ?? [],
  };
}

export function CollectionsApp({ payload }: CollectionsAppProps) {
  const phone = usePhone();
  const boot = useMemo(() => getWpCollectionsBootstrap(), []);
  const [wantToReadLive, setWantToReadLive] = useState<CardDTO[] | null>(null);
  const [busyIds, setBusyIds] = useState<Set<number>>(() => new Set());
  const [toast, setToast] = useState<{ id: number; message: string; tone: "ok" | "err" } | null>(
    null,
  );
  const [period, setPeriod] = useState<CollectionsPeriod>("weekly");

  const wantToReadBase = useMemo(
    () => wantToReadLive ?? realWantToRead(payload.want_to_read),
    [wantToReadLive, payload.want_to_read],
  );
  const view = useMemo(
    () =>
      fillCollectionsCardSlots({
        ...payload,
        want_to_read: wantToReadBase,
      }),
    [payload, wantToReadBase],
  );
  const board = useMemo(() => boardForPeriod(view, period), [view, period]);
  const savedIds = useMemo(
    () => new Set(realWantToRead(view.want_to_read).map((s) => s.id)),
    [view.want_to_read],
  );

  const exploreUrl = bootUrl("exploreUrl", "/explore/");
  const libraryUrl = bootUrl("libraryUrl", "/library/");
  const popularUrl = bootUrl("popularUrl", "/collections/most-popular/");
  const grainStyle = {
    "--hw-hero-grain-url": `url("${heroGrain}")`,
    "--hw-paper-grain-url": `url("${paperGrain}")`,
  } as CSSProperties;

  const showToast = useCallback((message: string, tone: "ok" | "err" = "ok") => {
    const id = Date.now();
    setToast({ id, message, tone });
    window.setTimeout(() => {
      setToast((prev) => (prev?.id === id ? null : prev));
    }, 2600);
  }, []);

  const toggleWantToRead = useCallback(
    async (story: CardDTO) => {
      if (!boot.loggedIn || !boot.nonce || story.id <= 0 || story.is_dummy) return;

      let shouldRun = true;
      setBusyIds((prev) => {
        if (prev.has(story.id)) {
          shouldRun = false;
          return prev;
        }
        const next = new Set(prev);
        next.add(story.id);
        return next;
      });
      if (!shouldRun) return;

      const currentlySaved = savedIds.has(story.id);
      const nextStatus = currentlySaved ? "none" : "want_to_read";

      try {
        const { ok, data } = await postRegistryAction<{
          success?: boolean;
          code?: string;
        }>("hw_set_reader_status", {
          story_id: story.id,
          status: nextStatus,
        }, boot);

        const succeeded =
          ok &&
          (data == null ||
            (data.success === undefined && data.code === undefined) ||
            data.success === true);

        if (!succeeded) {
          showToast("Couldn’t update Want to Read. Try again.", "err");
          return;
        }

        setWantToReadLive((prev) => {
          const base = prev ?? realWantToRead(payload.want_to_read);
          if (nextStatus === "want_to_read") {
            if (base.some((s) => s.id === story.id)) return base;
            return [{ ...story, is_dummy: undefined }, ...base];
          }
          return base.filter((s) => s.id !== story.id);
        });

        showToast(
          nextStatus === "want_to_read"
            ? `Added “${story.title}” to Want to Read`
            : `Removed “${story.title}” from Want to Read`,
          "ok",
        );
      } catch (err) {
        console.error(err);
        showToast("Couldn’t update Want to Read. Try again.", "err");
      } finally {
        setBusyIds((prev) => {
          const next = new Set(prev);
          next.delete(story.id);
          return next;
        });
      }
    },
    [boot, payload.want_to_read, savedIds, showToast],
  );

  const bookmarkProps = boot.loggedIn
    ? {
        isWantToRead: (id: number) => savedIds.has(id),
        onToggleWantToRead: toggleWantToRead,
        isBookmarkBusy: (id: number) => busyIds.has(id),
      }
    : undefined;

  /* Room flag only: the r6b reading room. Flag-off renders the page below unchanged. */
  if (roomUiEnabled()) {
    return (
      <CollectionsRoom
        boot={boot}
        wantToRead={wantToReadBase}
        board={boardForPeriod(payload, period)}
        period={period}
        onPeriodChange={setPeriod}
        shelves={payload.shelves ?? []}
        spotlight={payload.genre_spotlight}
        promos={payload.promos ?? []}
        promoRules={payload.promo_rules}
        bookmark={bookmarkProps}
        exploreUrl={exploreUrl}
        libraryUrl={libraryUrl}
        popularUrl={popularUrl}
        toast={toast}
      />
    );
  }

  return (
    <div
      className="hw-collections-app hw-atmosphere-canvas hw-stage--ad-aware"
      data-hw-collections="react"
      style={grainStyle}
    >
      <Stage density="wide" adAware pad={false} className="hw-collections-app__stage">
        <div className="hw-collections-app__fold">
          <WantToReadCarousel
            stories={view.want_to_read ?? []}
            exploreUrl={exploreUrl}
            libraryUrl={libraryUrl}
          />

          {phone ? (
            <CollectionsPhone payload={view} />
          ) : (
            <div className="hw-collections-app__mid-wrap">
              <div className="hw-collections-app__period">
                <PeriodFilter value={period} onChange={setPeriod} />
              </div>
              <div className="hw-collections-app__mid">
                <BestStoryPanel
                  story={board.best_story}
                  exploreUrl={exploreUrl}
                  {...(bookmarkProps
                    ? {
                        wantToRead: board.best_story
                          ? bookmarkProps.isWantToRead(board.best_story.id)
                          : false,
                        onToggleWantToRead: bookmarkProps.onToggleWantToRead,
                        bookmarkBusy: board.best_story
                          ? bookmarkProps.isBookmarkBusy(board.best_story.id)
                          : false,
                      }
                    : {})}
                />
                <PopularRankList
                  stories={board.popular}
                  popularUrl={popularUrl}
                  {...(bookmarkProps ?? {})}
                />
              </div>
            </div>
          )}
        </div>

        {phone ? null : (
          <CollectionsShelves
            shelves={view.shelves ?? []}
            promos={payload.promos ?? []}
            promoRules={payload.promo_rules}
            {...(bookmarkProps ?? {})}
          />
        )}

        {phone ? null : view.genre_spotlight ? (
          <GenreSpotlight spotlight={view.genre_spotlight} {...(bookmarkProps ?? {})} />
        ) : null}

      </Stage>
      <EmberField density="sparse" className="hw-collections-app__embers" />

      {toast ? (
        <div
          className={`hw-collections-app__toast hw-collections-app__toast--${toast.tone}`}
          role="status"
          aria-live="polite"
        >
          <span className="hw-collections-app__toast-mark" aria-hidden="true">
            {toast.tone === "ok" ? "✓" : "!"}
          </span>
          <span>{toast.message}</span>
        </div>
      ) : null}
    </div>
  );
}

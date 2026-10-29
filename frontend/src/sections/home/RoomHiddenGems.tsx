import { useCallback, useEffect, useId, useMemo, useRef, useState } from "react";
import { StoryBook } from "../../components/StoryBook";
import { getWpBootstrap } from "../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../lib/cardToExploreItem";
import { hwBootUrl } from "../../lib/siteHref";
import { storyStatusKey } from "../../lib/storyStatus";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";
import type { ExploreItem, ExplorePreview } from "../../types/explore";
import { ExploreRoomModal } from "../explore/room/ExploreRoomModal";
import "../explore/room/explore-room.css";
import { RoomFollowButton } from "./RoomFollowButton";
import { RoomTitleCover } from "./RoomTitleCover";
import { decodeTitle, formatCompact, isRealCover, overlayBlurb } from "./roomFormat";
import { useRoomWall } from "./roomWallContext";

type RoomHiddenGemsProps = {
  stories: CardDTO[];
};

type GemExtras = {
  chapter_count?: number;
  word_count?: number;
  rating_weighted?: number;
  status_label?: string;
  status_slug?: string;
  synopsis?: string;
};

const SHELF = 4;

function shortCap(title: string, max = 14): string {
  const t = decodeTitle(title).trim();
  if (t.length <= max) return t;
  return `${t.slice(0, Math.max(1, max - 1))}\u2026`;
}

function ratingLabel(n: number | undefined): string | null {
  if (!Number.isFinite(n) || (n ?? 0) <= 0) return null;
  return (n as number).toFixed(1).replace(/\.0$/, "");
}

function GemCover({ story, width, height }: { story: CardDTO; width: number; height: number }) {
  if (isRealCover(story.cover)) {
    return <img src={story.cover} alt="" width={width} height={height} />;
  }
  return <RoomTitleCover title={story.title} genre={story.genre} />;
}

export function RoomHiddenGems({ stories }: RoomHiddenGemsProps) {
  const titleId = useId();
  const phone = usePhone();
  const wall = useRoomWall();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/?sort_by=hidden_gem");
  const picks = useMemo(
    () => stories.filter((s) => s && !s.is_dummy && s.id > 0).slice(0, SHELF),
    [stories],
  );
  const [activeIndex, setActiveIndex] = useState(0);
  const [extras, setExtras] = useState<Record<number, GemExtras>>({});
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);
  const closePreview = useCallback(() => setPreview(null), []);

  useEffect(() => {
    setActiveIndex((i) => (picks.length ? Math.min(i, picks.length - 1) : 0));
  }, [picks.length]);

  const active = picks[activeIndex] ?? null;

  const homeBoot = useMemo(() => getWpBootstrap(), []);
  const modalBoot = useMemo(
    () => ({
      ajaxUrl: homeBoot.ajaxUrl,
      nonce: homeBoot.nonce,
      restUrl: homeBoot.restUrl,
      restNonce: homeBoot.restNonce,
      restStories: storiesPreviewUrl(homeBoot.restUrl),
    }),
    [homeBoot],
  );

  const fetchedRef = useRef<Set<number>>(new Set());

  /* Hydrate chapters / words / status / synopsis for the active gem via the existing preview API. */
  useEffect(() => {
    if (!active?.id) return undefined;
    const id = active.id;
    if (fetchedRef.current.has(id)) return undefined;
    fetchedRef.current.add(id);
    let cancelled = false;
    const url = new URL(storiesPreviewUrl(homeBoot.restUrl), window.location.href);
    url.searchParams.set("preview", String(id));
    const headers: Record<string, string> = { Accept: "application/json" };
    if (homeBoot.restNonce) headers["X-WP-Nonce"] = homeBoot.restNonce;
    fetch(url.toString(), { credentials: "include", headers })
      .then((res) => (res.ok ? res.json() : null))
      .then((data: ExplorePreview | null) => {
        if (cancelled || !data || typeof data !== "object") return;
        setExtras((prev) => ({
          ...prev,
          [id]: {
            chapter_count: typeof data.chapter_count === "number" ? data.chapter_count : prev[id]?.chapter_count,
            word_count: typeof data.word_count === "number" ? data.word_count : prev[id]?.word_count,
            rating_weighted:
              typeof data.rating_weighted === "number" ? data.rating_weighted : prev[id]?.rating_weighted,
            status_label: typeof data.status_label === "string" ? data.status_label : prev[id]?.status_label,
            status_slug: typeof data.status_slug === "string" ? data.status_slug : prev[id]?.status_slug,
            synopsis: typeof data.synopsis === "string" && data.synopsis.trim() ? data.synopsis.trim() : prev[id]?.synopsis,
          },
        }));
      })
      .catch(() => {
        fetchedRef.current.delete(id);
      });
    return () => {
      cancelled = true;
    };
  }, [active?.id, homeBoot.restNonce, homeBoot.restUrl]);

  const detail = active ? extras[active.id] : undefined;
  const excerpt = detail?.synopsis || (active?.excerpt ? decodeTitle(active.excerpt) : "");
  const chapters = detail?.chapter_count;
  const words = detail?.word_count;
  const rating = detail?.rating_weighted ?? active?.rating ?? 0;
  const statusLabel = detail?.status_label || "";
  const statusKey = storyStatusKey(detail?.status_slug || statusLabel);
  const readHref = active?.chapter_url || active?.url || exploreUrl;

  const openModal = (story: CardDTO, opener: HTMLButtonElement | null) => {
    setPreview({
      item: cardToExploreItem(story, {
        status_label: extras[story.id]?.status_label || "",
        status_slug: extras[story.id]?.status_slug || "",
        word_count: extras[story.id]?.word_count,
        chapter_count: extras[story.id]?.chapter_count ?? 0,
      }),
      opener,
    });
  };

  if (!picks.length) {
    return (
      <section className="hw-room-gems hw-room-gems--spotlight" data-hw-section="home.gems" aria-labelledby={titleId}>
        <header className="hw-room-gems__head">
          <div>
            <h2 id={titleId} className="hw-room-title">
              Hidden gems
            </h2>
          </div>
          <a className="hw-room-viewall hw-room-viewall--arrow" href={exploreUrl}>
            View all
          </a>
        </header>
        <p className="hw-room-empty">Quiet finds are still warming on the shelf.</p>
      </section>
    );
  }

  return (
    <section
      className={`hw-room-gems hw-room-gems--spotlight${wall ? " hw-room-gems--wall" : ""}${phone ? " hw-room-gems--phone" : ""}`}
      data-hw-section="home.gems"
      aria-labelledby={titleId}
    >
      <header className="hw-room-gems__head">
        <div>
          <h2 id={titleId} className="hw-room-title">
            Hidden gems
          </h2>
        </div>
        <a className="hw-room-viewall hw-room-viewall--arrow" href={exploreUrl}>
          View all
        </a>
      </header>

      <div className="hw-room-gems__s3">
        <div className="hw-room-gems__main" data-qa="featured">
          <div className="hw-room-gems__feat-cover">
            {active && isRealCover(active.cover) ? (
              <StoryBook
                className="hw-room-face hw-room-gems__face"
                title={active.title}
                url={active.url}
                cover={active.cover}
                ctaLabel="Open"
              />
            ) : (
              <div className="hw-room-gems__face hw-room-gems__face--empty" aria-hidden="true">
                <RoomTitleCover title={active?.title || ""} genre={active?.genre || ""} />
              </div>
            )}
            {active ? (
              <div className="hw-exr__overlay hw-room-gems__overlay">
                {active.genre ? <p className="hw-exr__ost">{active.genre}</p> : <span className="hw-exr__ost" />}
                <div className="hw-exr__acts">
                  <button
                    type="button"
                    className="hw-room-read hw-exr__more"
                    onClick={(event) => openModal(active, event.currentTarget)}
                  >
                    View more
                    <span className="hw-room-sr">{` about ${decodeTitle(active.title)}`}</span>
                  </button>
                  <RoomFollowButton
                    storyId={active.id}
                    title={active.title}
                    className="hw-exr__follow"
                    variant="icon"
                  />
                </div>
              </div>
            ) : null}
          </div>

          <div className="hw-room-gems__scopy">
            <h3 className="hw-room-gems__stitle">{decodeTitle(active?.title || "")}</h3>
            <p className="hw-room-gems__smeta">
              {active?.author ? <span>{active.author}</span> : null}
              {statusLabel ? (
                <b className="hw-room-gems__status" data-status={statusKey}>
                  {statusLabel}
                </b>
              ) : active?.genre ? (
                <b>{active.genre}</b>
              ) : null}
            </p>
            {excerpt ? <p className="hw-room-gems__sex">{excerpt}</p> : null}
            <div className="hw-room-gems__sstats">
              <span>
                <b>{chapters != null && chapters > 0 ? formatCompact(chapters) : "\u2014"}</b>
                <i>Chapters</i>
              </span>
              <span>
                <b>{words != null && words > 0 ? formatCompact(words) : "\u2014"}</b>
                <i>Words</i>
              </span>
              {ratingLabel(rating) ? (
                <span>
                  <b>{ratingLabel(rating)}</b>
                  <i>Rating</i>
                </span>
              ) : null}
            </div>
            <div className="hw-room-gems__sacts">
              <a className="hw-room-read" href={readHref}>
                Read
                <span className="hw-room-sr">{` ${decodeTitle(active?.title || "")}`}</span>
              </a>
              {active ? (
                <RoomFollowButton storyId={active.id} title={active.title} className="hw-room-gems__follow" />
              ) : null}
            </div>
          </div>
        </div>

        <div className="hw-room-gems__shelf" data-qa="pager">
          <div
            className="hw-room-gems__shelf-row"
            role="listbox"
            aria-label="Hidden gem stories"
            aria-activedescendant={active ? `hw-room-gem-sg-${active.id}` : undefined}
          >
            {picks.map((story, index) => {
              const on = index === activeIndex;
              return (
                <button
                  key={story.id}
                  type="button"
                  id={`hw-room-gem-sg-${story.id}`}
                  role="option"
                  aria-selected={on}
                  className={`hw-room-gems__sg${on ? " is-on" : ""}`}
                  onClick={() => setActiveIndex(index)}
                >
                  <span className="hw-room-gems__sg-book">
                    <GemCover story={story} width={64} height={96} />
                    <span className="hw-exr__overlay hw-room-gems__sg-overlay">
                      {story.genre ? <p className="hw-exr__ost">{story.genre}</p> : <span className="hw-exr__ost" />}
                      {overlayBlurb(story.excerpt) ? (
                        <p className="hw-exr__ox">{overlayBlurb(story.excerpt)}</p>
                      ) : (
                        <span className="hw-exr__ox" />
                      )}
                      <span className="hw-exr__acts">
                        <span
                          className="hw-room-read hw-exr__more"
                          role="button"
                          tabIndex={-1}
                          onClick={(event) => {
                            event.preventDefault();
                            event.stopPropagation();
                            openModal(story, event.currentTarget as unknown as HTMLButtonElement);
                          }}
                        >
                          View more
                        </span>
                        <RoomFollowButton
                          storyId={story.id}
                          title={story.title}
                          className="hw-exr__follow"
                          variant="icon"
                        />
                      </span>
                    </span>
                  </span>
                  <span className="hw-room-gems__sg-cap">{shortCap(story.title)}</span>
                </button>
              );
            })}
          </div>
          <div className="hw-room-gems__ledge" aria-hidden="true">
            <span className="hw-room-woodgrain" />
          </div>
        </div>
      </div>

      {preview ? (
        <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={closePreview} />
      ) : null}
    </section>
  );
}

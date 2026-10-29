import { useCallback, useMemo, useState, type CSSProperties, type ReactNode } from "react";
import { GenreStageArt } from "../../../components/GenreStageArt";
import { genreBucketFromSlug } from "../../../components/GenreIcon";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import type { WpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import { insertPromoSlots, type PromoInsertRules } from "../../../lib/insertPromoSlots";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import type {
  CollectionsPeriod,
  CollectionsPeriodBoard,
  CollectionsShelfDTO,
  GenreSpotlightDTO,
  GenreSpotlightGenreDTO,
  RankedCardDTO,
} from "../../../types/collections";
import { GENRE_EXPLORER_COPY } from "../../home/genreExplorerCopy";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { RoomTitleCover } from "../../home/RoomTitleCover";
import { countLabel, decodeTitle, formatCompact } from "../../home/roomFormat";
import "../../home/room-lower.css";
import "../../explore/room/explore-room.css";
import "./collections-room.css";

/* Collections Room (Phase 2, R7 r6b "Reading Chair"). The scene (wall, hero corner, side
   vignettes, floor, light pools) is painted by the shell template from the asset pipeline;
   this tree draws the shelves on that wall. Room flag only. */

type Bookmark = {
  isWantToRead: (id: number) => boolean;
  onToggleWantToRead: (story: CardDTO) => void;
  isBookmarkBusy: (id: number) => boolean;
};

export type CollectionsRoomProps = {
  boot: WpCollectionsBootstrap;
  wantToRead: CardDTO[];
  board: CollectionsPeriodBoard;
  period: CollectionsPeriod;
  onPeriodChange: (p: CollectionsPeriod) => void;
  shelves: CollectionsShelfDTO[];
  spotlight?: GenreSpotlightDTO;
  promos: PromoCardDTO[];
  promoRules?: PromoInsertRules;
  bookmark?: Bookmark;
  exploreUrl: string;
  libraryUrl: string;
  popularUrl: string;
  toast: { id: number; message: string; tone: "ok" | "err" } | null;
};

const ROW = 8;

const PERIODS: { id: CollectionsPeriod; label: string; title: string; note: string }[] = [
  { id: "daily", label: "Daily", title: "Today", note: "most read today" },
  { id: "weekly", label: "Weekly", title: "This week", note: "most read this week" },
  { id: "all_time", label: "All Time", title: "All time", note: "most read of all time" },
];

function real(list: CardDTO[] | undefined): CardDTO[] {
  return (list ?? []).filter((s) => s.id > 0 && !s.is_dummy);
}

/* Item count, for the phone ledge that runs under a sideways-scrolling row. */
function rowN(n: number): CSSProperties {
  return { "--hw-colr-n": n } as CSSProperties;
}

function Cover({ card }: { card: CardDTO }) {
  const title = decodeTitle(card.title);
  return (
    <a className="hw-exr__cover" href={card.url} tabIndex={-1} aria-hidden="true">
      {card.cover ? (
        <img src={card.cover} alt="" loading="lazy" width={400} height={600} />
      ) : (
        <RoomTitleCover title={title} genre={card.genre || ""} />
      )}
    </a>
  );
}

function BookmarkIcon({ on }: { on: boolean }) {
  return (
    <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
      {on ? (
        <path
          fill="currentColor"
          d="M6 3.5h9.2c.7 0 1.3.6 1.3 1.3V21l-5.9-3.2L4.7 21V4.8c0-.7.6-1.3 1.3-1.3Z"
        />
      ) : (
        <path
          fill="none"
          stroke="currentColor"
          strokeWidth="1.7"
          strokeLinejoin="round"
          d="M6.2 4h8.6c.7 0 1.2.5 1.2 1.2V20l-5.5-3-5.5 3V5.2C5 4.5 5.5 4 6.2 4Z"
        />
      )}
    </svg>
  );
}

function SaveButton({
  card,
  bookmark,
  variant = "icon",
}: {
  card: CardDTO;
  bookmark?: Bookmark;
  variant?: "icon" | "text";
}) {
  /* Guests never see the Want to Read control (same as the flag-off page). */
  if (!bookmark || card.id <= 0) return null;
  const on = bookmark.isWantToRead(card.id);
  const title = decodeTitle(card.title);
  if (variant === "text") {
    return (
      <button
        type="button"
        className={`hw-room-read hw-room-read--ol${on ? " is-on" : ""}`}
        aria-pressed={on}
        disabled={bookmark.isBookmarkBusy(card.id)}
        onClick={() => bookmark.onToggleWantToRead(card)}
      >
        {on ? "Saved" : "Want to Read"}
        <span className="hw-room-sr">{on ? ` Remove ${title} from Want to Read` : ` Add ${title} to Want to Read`}</span>
      </button>
    );
  }
  return (
    <button
      type="button"
      className={`hw-room-follow hw-room-follow--icon hw-exr__follow hw-colr__save${on ? " is-on" : ""}`}
      aria-pressed={on}
      aria-label={on ? `Remove ${title} from Want to Read` : `Add ${title} to Want to Read`}
      title={on ? "Saved" : "Want to Read"}
      disabled={bookmark.isBookmarkBusy(card.id)}
      onClick={() => bookmark.onToggleWantToRead(card)}
    >
      <BookmarkIcon on={on} />
    </button>
  );
}

function StoryCell({
  card,
  rank,
  shelfLabel,
  boot: _boot,
  bookmark,
  onOpen,
}: {
  card: CardDTO;
  rank: number;
  shelfLabel: string;
  boot: WpCollectionsBootstrap;
  bookmark?: Bookmark;
  onOpen: (item: ExploreItem, opener: HTMLButtonElement) => void;
}) {
  const title = decodeTitle(card.title);
  const rating = card.rating || 0;
  const tags = (card.tags && card.tags.length ? card.tags : card.genres || []).slice(0, 3);
  const blurb = card.excerpt ? decodeTitle(card.excerpt) : "";
  const statusLine = (card.genre || tags[0] || shelfLabel || "").trim();

  return (
    <div className="hw-exr__item" role="listitem">
      <div className="hw-exr__book">
        <div className="hw-exr__body">
          <Cover card={card} />
          <span className="hw-exr__dim" aria-hidden="true" />
          {rank > 0 ? (
            <span className={`hw-exr__rk${rank <= 3 ? " is-top" : ""}`} aria-hidden="true">
              <i>{rank}</i>
            </span>
          ) : null}
          <div className="hw-exr__overlay">
            {statusLine ? <p className="hw-exr__ost">{statusLine}</p> : <span className="hw-exr__ost" />}
            {blurb ? <p className="hw-exr__ox">{blurb}</p> : <span className="hw-exr__ox" />}
            <div className="hw-exr__acts">
              <button
                type="button"
                className="hw-room-read hw-exr__more"
                onClick={(event) => onOpen(cardToExploreItem(card), event.currentTarget)}
              >
                View more
                <span className="hw-room-sr">{` about ${title}`}</span>
              </button>
              <SaveButton card={card} bookmark={bookmark} />
            </div>
          </div>
        </div>
      </div>
      <h3 className="hw-exr__nm">
        <a href={card.url}>{title}</a>
      </h3>
      {card.author ? <p className="hw-exr__au">{card.author}</p> : null}
      <p className="hw-exr__meta">
        {rating > 0 ? (
          <>
            <em>★</em> <b>{rating.toFixed(1)}</b> ·{" "}
          </>
        ) : null}
        {countLabel(card.readers || 0, "read")}
      </p>
    </div>
  );
}

function Rail({
  title,
  tools,
  id,
}: {
  title: string;
  tools?: ReactNode;
  id: string;
}) {
  return (
    <>
      <div className="hw-exr__crown" aria-hidden="true" />
      <div className="hw-exr__rail">
        <div className="hw-exr__rhead">
          <h2 className="hw-exr__rt" id={id}>
            {title}
          </h2>
        </div>
        {tools ? <div className="hw-exr__rtools">{tools}</div> : null}
      </div>
    </>
  );
}

/* The reading stand under the board lamp (tokens-only port of the r6b lectern). */
function Lectern() {
  return (
    <svg className="hw-colr__lect" viewBox="0 0 214 58" preserveAspectRatio="none" aria-hidden="true">
      <defs>
        <linearGradient id="hw-colr-lcw" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" style={{ stopColor: "var(--hw-wall-3)" }} />
          <stop offset="1" style={{ stopColor: "var(--hw-wall-1)" }} />
        </linearGradient>
        <radialGradient id="hw-colr-lcp">
          <stop offset="0" style={{ stopColor: "var(--hw-wall-lamp)", stopOpacity: 0.35 }} />
          <stop offset="1" style={{ stopColor: "var(--hw-wall-lamp)", stopOpacity: 0 }} />
        </radialGradient>
      </defs>
      <ellipse className="hw-colr__lect-pool" cx="107" cy="50" rx="118" ry="9" fill="url(#hw-colr-lcp)" />
      <path d="M64 16 L38.5 50 M150 16 L175.5 50" style={{ stroke: "var(--hw-wall-1)" }} strokeWidth="6" strokeLinecap="round" />
      <path d="M62.5 16 L37 50" style={{ stroke: "var(--hw-wall-hi)" }} strokeWidth="1" opacity=".2" />
      <ellipse cx="107" cy="52" rx="90" ry="3.5" style={{ fill: "var(--hw-room-near)" }} opacity=".55" />
      <path d="M2 4 H212 V14 Q212 18 208 18 H6 Q2 18 2 14Z" fill="url(#hw-colr-lcw)" />
      <rect x="2" y="4" width="210" height="2" style={{ fill: "var(--hw-wall-hi)" }} opacity=".35" />
      <rect x="2" y="4" width="210" height="2" style={{ fill: "var(--hw-wall-lamp)" }} opacity=".35" />
    </svg>
  );
}

function PopularRow({ card }: { card: RankedCardDTO }) {
  const title = decodeTitle(card.title);
  const rating = card.rating || 0;
  return (
    <li className="hw-colr__prb">
      <span className={`hw-colr__pn${card.rank <= 3 ? " is-top" : ""}`} aria-label={`Rank ${card.rank}`}>
        {card.rank}
      </span>
      <span className="hw-colr__pth hw-exr__book" aria-hidden="true">
        <span className="hw-exr__body">
          <Cover card={card} />
        </span>
      </span>
      <span className="hw-colr__ptx">
        <a className="hw-colr__pq1" href={card.url}>
          {title}
        </a>
        {card.author ? <em className="hw-colr__pq2">{card.author}</em> : null}
        <span className="hw-exr__meta">
          {rating > 0 ? (
            <>
              <em>★</em> <b>{rating.toFixed(1)}</b> ·{" "}
            </>
          ) : null}
          {countLabel(card.readers || 0, "read")}
        </span>
      </span>
    </li>
  );
}

export function CollectionsRoom(props: CollectionsRoomProps) {
  const { boot, board, period, onPeriodChange, bookmark, exploreUrl, libraryUrl, popularUrl, toast } = props;
  const wtr = useMemo(() => real(props.wantToRead), [props.wantToRead]);
  const shelves = useMemo(
    () =>
      (props.shelves ?? [])
        .map((s) => ({ ...s, stories: real(s.stories) }))
        .filter((s) => s.stories.length > 0),
    [props.shelves],
  );
  const per = PERIODS.find((p) => p.id === period) ?? PERIODS[1];
  const best = board.best_story && board.best_story.id > 0 && !board.best_story.is_dummy ? board.best_story : null;
  const popular = useMemo(
    () => (board.popular ?? []).filter((s) => s.id > 0 && !s.is_dummy).slice(0, 10),
    [board.popular],
  );
  const popL = popular.slice(0, 5);
  const popR = popular.slice(5, 10);

  const genres = useMemo(
    () => (props.spotlight?.genres ?? []).filter((g) => real(g.stories).length > 0),
    [props.spotlight],
  );
  const activeGenre = genres.find((g) => g.slug === props.spotlight?.active_genre) ?? genres[0];
  const chips = useMemo(() => {
    const first = genres.slice(0, 6);
    if (activeGenre && !first.some((g) => g.slug === activeGenre.slug)) first[5] = activeGenre;
    return first;
  }, [genres, activeGenre]);

  const wtrShown = wtr.length > ROW ? wtr.slice(0, ROW - 1) : wtr;
  const wtrMore = wtr.length - wtrShown.length;
  const bestTitle = best ? decodeTitle(best.title) : "";
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);
  const closePreview = useCallback(() => setPreview(null), []);
  const openPreview = useCallback((item: ExploreItem, opener: HTMLButtonElement) => {
    setPreview({ item, opener });
  }, []);
  const modalBoot = useMemo(
    () => ({
      ajaxUrl: boot.ajaxUrl,
      nonce: boot.nonce,
      restUrl: boot.restUrl,
      restNonce: boot.restNonce,
      restStories: storiesPreviewUrl(boot.restUrl),
    }),
    [boot.ajaxUrl, boot.nonce, boot.restNonce, boot.restUrl],
  );

  return (
    <div className="hw-exr hw-colr" data-hw-collections="room">
      <header className="hw-colr__hero">
        <div className="hw-colr__greet">
          <h1 className="hw-exr__gt">Collections</h1>
          <p className="hw-exr__gs">
            A few strong shelves, chosen from the <b>nightly</b> snapshot.
          </p>
          <p className="hw-colr__gnote">
            <b>{countLabel(shelves.length, "shelf", "shelves")}</b> tonight
            <span aria-hidden="true"> · </span>refreshed every night
          </p>
        </div>
      </header>

      <div className="hw-colr__bay">
        {/* 1 · Want to Read */}
        <section className="hw-colr__sec hw-colr__wtr" aria-labelledby="hw-colr-wtr">
          <Rail
            id="hw-colr-wtr"
            title="Want to Read"
            tools={
              <>
                {wtr.length ? (
                  <span className="hw-exr__reads">
                    <b>{wtr.length}</b> saved
                  </span>
                ) : null}
                <a className="hw-exr__viewall hw-exr__more" href={libraryUrl}>
                  View all
                </a>
              </>
            }
          />
          <div className="hw-colr__cmp">
            {wtrShown.length ? (
              <div className="hw-colr__row" role="list" style={rowN(wtrShown.length + (wtrMore > 0 ? 1 : 0))}>
                {wtrShown.map((card) => (
                  <StoryCell key={card.id} card={card} rank={0} shelfLabel="Want to Read" boot={boot} bookmark={bookmark} onOpen={openPreview} />
                ))}
                {wtrMore > 0 ? (
                  <div className="hw-exr__item hw-colr__moreit" role="listitem">
                    <a className="hw-colr__more" href={libraryUrl}>
                      <b>+{wtrMore}</b>
                      <span>more saved</span>
                    </a>
                    <p className="hw-exr__nm">{wtr.length} on your shelf</p>
                    <p className="hw-exr__au">newest first</p>
                    <p className="hw-exr__meta">View all</p>
                  </div>
                ) : null}
              </div>
            ) : (
              <div className="hw-colr__empty">
                <p className="hw-colr__empty-t">Nothing queued yet.</p>
                <p className="hw-colr__empty-s">Browse Explore and mark stories you want to open later.</p>
                <div className="hw-colr__empty-a">
                  <a className="hw-room-read" href={exploreUrl}>
                    Explore stories
                  </a>
                  <a className="hw-room-read hw-room-read--ol" href={libraryUrl}>
                    Open library
                  </a>
                </div>
              </div>
            )}
          </div>
        </section>

        {/* 2 · The board */}
        <section className="hw-colr__sec hw-colr__boardsec" aria-labelledby="hw-colr-board">
          <Rail
            id="hw-colr-board"
            title={per.title}
            tools={PERIODS.map((p) => (
              <button
                key={p.id}
                type="button"
                className={`hw-exr__wchip${p.id === period ? " is-on" : ""}`}
                aria-pressed={p.id === period}
                onClick={() => onPeriodChange(p.id)}
              >
                {p.label}
              </button>
            ))}
          />
          <div className="hw-colr__cmp">
            <div className="hw-colr__board">
              <div className="hw-colr__stand">
                <span className="hw-colr__lmp" aria-hidden="true" />
                {best ? (
                  <>
                    <div className="hw-colr__bk">
                      <div className="hw-exr__book">
                        <div className="hw-exr__body">
                          <Cover card={best} />
                          <span className="hw-exr__dim" aria-hidden="true" />
                        </div>
                      </div>
                      <Lectern />
                    </div>
                    <div className="hw-colr__bs">
                      <p className="hw-exr__hk">Best story · {per.title.toLowerCase()}</p>
                      <h3 className="hw-colr__bt">
                        <a href={best.url}>{bestTitle}</a>
                      </h3>
                      {best.author ? <p className="hw-colr__ba">by {best.author}</p> : null}
                      {best.excerpt ? <p className="hw-colr__bp">{decodeTitle(best.excerpt)}</p> : null}
                      <div className="hw-colr__stat">
                        <div>
                          {best.rating > 0 ? `★ ${best.rating.toFixed(1)}` : "—"}
                          <span>average rating</span>
                        </div>
                        <div>
                          {formatCompact(best.readers || 0)}
                          <span>readers</span>
                        </div>
                        <div>
                          {formatCompact(best.views || 0)}
                          <span>views</span>
                        </div>
                        <div>
                          {best.updated_label || "—"}
                          <span>last update</span>
                        </div>
                      </div>
                      <div className="hw-colr__acts">
                        <a className="hw-room-read" href={best.chapter_url || best.url}>
                          Read<span className="hw-room-sr">{` ${bestTitle}`}</span>
                        </a>
                        <RoomFollowButton storyId={best.id} title={bestTitle} boot={boot} />
                        <SaveButton card={best} bookmark={bookmark} variant="text" />
                      </div>
                    </div>
                  </>
                ) : (
                  <p className="hw-colr__none">No best story for this period yet.</p>
                )}
              </div>
              <div className="hw-colr__ledger">
                <div className="hw-colr__lhd">
                  <h3 className="hw-colr__lt">
                    Popular<span className="hw-colr__ls">{per.note}</span>
                  </h3>
                  <a className="hw-exr__viewall hw-exr__more" href={popularUrl}>
                    View all
                  </a>
                </div>
                {popular.length ? (
                  <div className="hw-colr__lcols">
                    <ol className="hw-colr__lcol">
                      {popL.map((c) => (
                        <PopularRow key={c.id} card={c} />
                      ))}
                    </ol>
                    {popR.length ? (
                      <ol className="hw-colr__lcol">
                        {popR.map((c) => (
                          <PopularRow key={c.id} card={c} />
                        ))}
                      </ol>
                    ) : null}
                  </div>
                ) : (
                  <p className="hw-colr__none">Nothing ranked for this period yet.</p>
                )}
              </div>
            </div>
          </div>
        </section>

        {/* 3 · The collection shelves */}
        {shelves.map((shelf, i) => {
          const promoRules = props.promoRules ?? { every: 8, offset: 3, max: 2, section: "collections" };
          const mixed = insertPromoSlots(shelf.stories, i === 0 ? props.promos : [], promoRules).slice(0, ROW);
          let n = 0;
          const label = shelf.title;
          return (
            <section
              key={shelf.id}
              className={`hw-colr__sec hw-colr__shelf${i === 0 ? " is-up" : ""}`}
              aria-labelledby={`hw-colr-s-${shelf.id}`}
            >
              <Rail
                id={`hw-colr-s-${shelf.id}`}
                title={shelf.title}
                tools={
                  <>
                    <span className="hw-exr__reads">
                      <b>{shelf.stories.length}</b> {shelf.stories.length === 1 ? "story" : "stories"}
                    </span>
                    {shelf.href ? (
                      <a className="hw-exr__viewall hw-exr__more" href={shelf.href}>
                        View all
                      </a>
                    ) : null}
                  </>
                }
              />
              <div className="hw-colr__cmp">
                <span className="hw-colr__plight" aria-hidden="true" />
                <div className="hw-colr__row" role="list" style={rowN(mixed.length)}>
                  {mixed.map((entry) => {
                    if (entry.kind === "promo") {
                      return (
                        <div key={`promo-${entry.item.id}-${entry.slotIndex}`} className="hw-exr__item hw-exr__promo" role="listitem">
                          <PromoCard promo={entry.item} />
                        </div>
                      );
                    }
                    n += 1;
                    return (
                      <StoryCell key={entry.item.id} card={entry.item} rank={n} shelfLabel={label} boot={boot} bookmark={bookmark} onOpen={openPreview} />
                    );
                  })}
                </div>
              </div>
            </section>
          );
        })}

        {/* 4 · Genre spotlight */}
        {activeGenre ? (
          <GenreShelf
            key={activeGenre.slug}
            spotlight={props.spotlight as GenreSpotlightDTO}
            chips={chips}
            initial={activeGenre.slug}
            exploreUrl={exploreUrl}
            boot={boot}
            bookmark={bookmark}
            onOpen={openPreview}
          />
        ) : null}
      </div>

      <div className="hw-colr__floor" aria-hidden="true" />

      {preview ? (
        <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={closePreview} />
      ) : null}

      {toast ? (
        <div className={`hw-colr__toast hw-colr__toast--${toast.tone}`} role="status" aria-live="polite">
          <span className="hw-colr__toast-mark" aria-hidden="true">
            {toast.tone === "ok" ? "✓" : "!"}
          </span>
          <span>{toast.message}</span>
        </div>
      ) : null}
    </div>
  );
}

function GenreShelf({
  spotlight,
  chips,
  initial,
  exploreUrl,
  boot,
  bookmark,
  onOpen,
}: {
  spotlight: GenreSpotlightDTO;
  chips: GenreSpotlightGenreDTO[];
  initial: string;
  exploreUrl: string;
  boot: WpCollectionsBootstrap;
  bookmark?: Bookmark;
  onOpen: (item: ExploreItem, opener: HTMLButtonElement) => void;
}) {
  const [slug, setSlug] = useState(initial);
  const genre = spotlight.genres.find((g) => g.slug === slug) ?? chips[0];
  if (!genre) return null;
  const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
  const copy = GENRE_EXPLORER_COPY[bucket];
  const stories = real(genre.stories).slice(0, 5);
  const s = genre.stats;
  return (
    <section className="hw-colr__sec hw-colr__spotsec" aria-labelledby="hw-colr-spot">
      <Rail
        id="hw-colr-spot"
        title={genre.label}
        tools={
          <>
            {chips.map((g) => (
              <button
                key={g.slug}
                type="button"
                className={`hw-exr__wchip${g.slug === genre.slug ? " is-on" : ""}`}
                aria-pressed={g.slug === genre.slug}
                onClick={() => setSlug(g.slug)}
              >
                {g.label}
              </button>
            ))}
            <span className="hw-exr__sep" aria-hidden="true" />
            <a className="hw-exr__viewall hw-exr__more" href={exploreUrl}>
              All genres
            </a>
          </>
        }
      />
      <div className="hw-colr__cmp">
        <div className="hw-colr__spot">
          <div className="hw-colr__gpanel">
            <div className="hw-colr__gart" aria-hidden="true">
              <GenreStageArt bucket={bucket} />
            </div>
            <div className="hw-colr__gtx">
              <b>{genre.label}</b>
              <p>{genre.blurb || copy.blurb}</p>
              <div className="hw-colr__gstats">
                <div>
                  {formatCompact(s.readers)}
                  <span>readers</span>
                </div>
                <div>
                  <em>+{formatCompact(s.growth_7d)}</em>
                  <span>new this week</span>
                </div>
                <div>
                  {s.avg_rating > 0 ? `★ ${s.avg_rating.toFixed(1)}` : "—"}
                  <span>average</span>
                </div>
                <div>
                  {formatCompact(s.chapters_7d)}
                  <span>new chapters</span>
                </div>
              </div>
              <a className="hw-room-read" href={genre.browse_url}>
                Browse {genre.label}
              </a>
            </div>
          </div>
          <div className="hw-colr__row hw-colr__row--5" role="list" style={rowN(stories.length)}>
            {stories.map((card) => (
              <StoryCell key={card.id} card={card} rank={0} shelfLabel={genre.label} boot={boot} bookmark={bookmark} onOpen={onOpen} />
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

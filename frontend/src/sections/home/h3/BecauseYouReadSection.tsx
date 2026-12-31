import { useCallback, useMemo, useState } from "react";
import type { CardDTO } from "../../../types/card";
import type { BecauseYouReadDTO, ForYouRailDTO } from "../../../types/home";
import { Plank } from "../../../shared/h3/icons";
import { Book, Cap, CoverFace, formatCompact, Lnk, ShelfRail } from "../../../shared/h3/shelf";
import { decode, real } from "./h3data";
import { CIN_SHELF_VARS, COVER_W, exploreUrl } from "./homeH3Urls";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "./HomeShelfSceneOverlay";

type BaseProps = {
  loggedIn?: boolean;
  restUrl?: string;
  restNonce?: string;
  mobile?: boolean;
};

type Props = BaseProps & {
  becauseYouRead?: BecauseYouReadDTO | null;
  forYou?: ForYouRailDTO | null;
};

function apiRoot(restUrl?: string): string {
  const base = (restUrl || "/wp-json/").replace(/\/+$/, "");
  return `${base}/hw/v1/discovery/not-interested`;
}

function PersonalRail({
  sectionClass,
  ariaLabel,
  titleNode,
  reason,
  href,
  hrefLabel,
  stories,
  loggedIn,
  restUrl,
  restNonce,
  mobile,
}: {
  sectionClass: string;
  ariaLabel: string;
  titleNode: React.ReactNode;
  reason?: string;
  href?: string;
  hrefLabel?: string;
  stories: CardDTO[];
  loggedIn?: boolean;
  restUrl?: string;
  restNonce?: string;
  mobile?: boolean;
}) {
  const [hiddenIds, setHiddenIds] = useState<number[]>([]);
  const [lastHidden, setLastHidden] = useState<{ id: number; title: string } | null>(null);
  const [busyId, setBusyId] = useState<number>(0);

  const visible = useMemo(() => {
    const clean = real(stories);
    if (!hiddenIds.length) return clean;
    const hideSet = new Set(hiddenIds);
    return clean.filter((s) => !hideSet.has(s.id));
  }, [stories, hiddenIds]);

  const sendMute = useCallback(
    async (storyId: number, method: "POST" | "DELETE") => {
      if (!loggedIn || storyId <= 0) return;
      const headers: Record<string, string> = { "Content-Type": "application/json" };
      if (restNonce) headers["X-WP-Nonce"] = restNonce;
      try {
        await fetch(apiRoot(restUrl), {
          method,
          credentials: "same-origin",
          headers,
          body: JSON.stringify({ story_id: storyId, undo: method === "DELETE" }),
        });
      } catch {
        // Non-blocking negative feedback; keep local state responsive.
      }
    },
    [loggedIn, restNonce, restUrl],
  );

  const onDismiss = useCallback(
    (card: CardDTO) => {
      setBusyId(card.id);
      setHiddenIds((prev) => (prev.includes(card.id) ? prev : [...prev, card.id]));
      setLastHidden({ id: card.id, title: decode(card.title) });
      void sendMute(card.id, "POST").finally(() => setBusyId(0));
    },
    [sendMute],
  );

  const onUndo = useCallback(() => {
    if (!lastHidden) return;
    const target = lastHidden.id;
    setHiddenIds((prev) => prev.filter((id) => id !== target));
    setLastHidden(null);
    void sendMute(target, "DELETE");
  }, [lastHidden, sendMute]);

  if (!visible.length && !lastHidden) return null;

  if (mobile) {
    return (
      <section className="hw-mob-sec" aria-label={ariaLabel}>
        <div className="hw-mob-sec__head">
          <h2 className="hw-mob-sec__title">{titleNode}</h2>
          {lastHidden ? (
            <button type="button" className="hw-mob-byr-dismiss" onClick={onUndo}>
              Undo hide
            </button>
          ) : href ? (
            <a className="hw-mob-see-all" href={href}>
              {hrefLabel || "Explore"} ›
            </a>
          ) : null}
        </div>
        {reason ? <p className="hw-mob-byr-sub">{decode(reason)}</p> : null}
        {visible.length ? (
          <div className="hw-mob-rail">
            {visible.slice(0, 10).map((s) => {
              const rt = Number(s.rating || 0);
              const ch = Math.max(0, Math.round(Number(s.chapters) || 0));
              return (
                <div key={s.id} className="hw-mob-byr-card-wrap">
                  <a className="hw-mob-card" href={s.url}>
                    <div className="hw-mob-card__cov">
                      <CoverFace s={s} w={106} />
                    </div>
                    <span className="hw-mob-card__title">{decode(s.title)}</span>
                    <span className="hw-mob-card__meta">
                      {rt > 0 ? <span className="hw-mob-star">★ {rt.toFixed(1)}</span> : null}
                      {rt > 0 && ch > 0 ? <span>·</span> : null}
                      {ch > 0 ? <span>{ch} ch</span> : rt <= 0 && s.views > 0 ? <span>{formatCompact(s.views)} views</span> : null}
                    </span>
                    {s.has_atlas ? <span className="hw-atlas-pill">Interactive Atlas</span> : null}
                  </a>
                  {loggedIn ? (
                    <button
                      type="button"
                      className="hw-mob-byr-dismiss"
                      disabled={busyId === s.id}
                      onClick={() => onDismiss(s)}
                    >
                      Not interested
                    </button>
                  ) : null}
                </div>
              );
            })}
          </div>
        ) : null}
      </section>
    );
  }

  return (
    <section className={`sec hw-byr-sec ${sectionClass}`.trim()} aria-label={ariaLabel}>
      <div className="sh">
        <div className="hw-byr-head-wrap">
          <h2 className="st">{titleNode}</h2>
          {reason ? <p className="hw-byr-sub">{decode(reason)}</p> : null}
        </div>
        <div className="hw-byr-tools">
          {lastHidden ? (
            <button type="button" className="hw-byr-undo" onClick={onUndo}>
              Hid “{lastHidden.title}” · Undo
            </button>
          ) : null}
          {href ? <Lnk href={href} label={hrefLabel || "Explore"} /> : null}
        </div>
      </div>
      {visible.length ? (
        <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
          <ShelfRail
            label={ariaLabel}
            decor={
              <>
                <HomeShelfCorners compact />
                <HomeShelfLedgeDecor />
              </>
            }
          >
            <div className="rail-track">
              <div className="books books--cin">
                {visible.map((card) => (
                  <div className="bk-col" key={card.id}>
                    <Book card={card} w={COVER_W} />
                    <Cap card={card}>
                      {card.rec_reason ? (
                        <p className="hw-byr-reason" title={decode(card.rec_reason)}>
                          {decode(card.rec_reason)}
                        </p>
                      ) : null}
                      {card.has_atlas ? <span className="hw-atlas-pill">Interactive Atlas</span> : null}
                      {loggedIn ? (
                        <button
                          type="button"
                          className="hw-byr-dismiss"
                          disabled={busyId === card.id}
                          onClick={() => onDismiss(card)}
                          aria-label={`Not interested in ${decode(card.title)}`}
                        >
                          Not interested
                        </button>
                      ) : null}
                    </Cap>
                  </div>
                ))}
              </div>
              <Plank l={1} lx="30%" className="cplank" />
            </div>
          </ShelfRail>
        </div>
      ) : null}
    </section>
  );
}

export function BecauseYouReadSection({
  becauseYouRead,
  forYou,
  loggedIn = false,
  restUrl,
  restNonce,
  mobile = false,
}: Props) {
  const byrStories = real(becauseYouRead?.stories);
  const forYouStories = useMemo(() => {
    const raw = real(forYou?.stories);
    if (!byrStories.length) return raw;
    const seen = new Set(byrStories.map((s) => s.id));
    return raw.filter((s) => !seen.has(s.id));
  }, [forYou?.stories, byrStories]);

  const showForYou = forYou?.mode === "for_you" && forYouStories.length >= 2;
  const showByr = Boolean(becauseYouRead && byrStories.length >= 2);
  if (!showByr && !showForYou) return null;

  const baseEx = exploreUrl();
  const forYouHref =
    forYou?.genre_slug ? `${baseEx}${baseEx.includes("?") ? "&" : "?"}genre=${encodeURIComponent(forYou.genre_slug)}` : baseEx;

  return (
    <>
      {showByr && becauseYouRead ? (
        <PersonalRail
          sectionClass="block rail-sec"
          ariaLabel={`Because you read ${decode(becauseYouRead.source_story_title)}`}
          titleNode={
            <>
              Because you read{" "}
              {becauseYouRead.source_story_url ? (
                <a className="hw-byr-title-link" href={becauseYouRead.source_story_url}>
                  {decode(becauseYouRead.source_story_title)}
                </a>
              ) : (
                decode(becauseYouRead.source_story_title)
              )}
            </>
          }
          reason={becauseYouRead.reason}
          href={baseEx}
          hrefLabel="Explore more"
          stories={byrStories}
          loggedIn={loggedIn}
          restUrl={restUrl}
          restNonce={restNonce}
          mobile={mobile}
        />
      ) : null}
      {showForYou && forYou ? (
        <PersonalRail
          sectionClass="block rail-sec"
          ariaLabel="Picked for you"
          titleNode="Picked for you"
          reason={forYou.reason}
          href={forYouHref}
          hrefLabel={forYou.genre ? `More ${decode(forYou.genre)}` : "See all"}
          stories={forYouStories}
          loggedIn={loggedIn}
          restUrl={restUrl}
          restNonce={restNonce}
          mobile={mobile}
        />
      ) : null}
    </>
  );
}

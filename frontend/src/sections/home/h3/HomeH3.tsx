/**
 * H3 homepage — locked 44 soft-modern clay discovery layout.
 * Order: S hero · New this week (+ Sponsored) ·
 * Browse by genre (serif tabs + 5-card strip) · Trending (continuous shared plank) ·
 * Latest updates + Weekly prompt split row · Story shelf.
 */
import { useCallback, useEffect, useMemo, useRef } from "react";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { useCinematicViewport } from "../../../shared/h3/cinematicViewport";
import type { CardDTO } from "../../../types/card";
import type { HomePayload } from "../../../types/home";
import { usePhone } from "../../../phone";
import { HomeMobile } from "./HomeMobile";
import { HeroCinematic } from "./HeroCinematic";
import { real, type H3Payload, type H3Story } from "./h3data";
import { exploreUrl, homeUrl } from "./homeH3Urls";
import { NewThisWeek } from "./NewThisWeekSection";
import { BrowseByGenre } from "./BrowseByGenreSection";
import { TrendingShowcase } from "./TrendingShowcaseSection";
import { PromptUpdatesSplit, type UpdateCard } from "./PromptUpdatesSplitSection";
import { StoryShelf } from "./StoryShelfSection";
import { currentTheme } from "../../../shared/h3/reader-theme";
import { HubWantToReadProvider } from "../../../shared/h3/hubWantToRead";
import { StoryModalProvider } from "../../../shared/story-modal";
import "../../../tokens/h3-home.css";
import "./home-h3.css";
import "./home-cinematic.css";
import "./home-cinematic-rails.css";
import "./home-shelf-scenes.css";

export { ContinueReadingRow } from "./ContinueReadingRow";
export { BrowseByGenre } from "./BrowseByGenreSection";
export { TrendingShowcase } from "./TrendingShowcaseSection";

type Props = { payload: HomePayload & { h3?: H3Payload } };

export function HomeH3({ payload }: Props) {
  const h3 = payload.h3;
  const phone = usePhone();
  const boot = useMemo(() => getWpBootstrap(), []);
  const pageRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    const html = document.documentElement;
    html.classList.add("hw-h3-home");
    const on = () => html.classList.toggle("hw-h3-scrolled", window.scrollY > 8);
    on();
    window.addEventListener("scroll", on, { passive: true });
    const t = currentTheme();
    html.setAttribute("data-hw-palette", t);
    html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    return () => {
      window.removeEventListener("scroll", on);
      html.classList.remove("hw-h3-home", "hw-h3-scrolled");
    };
  }, []);

  useCinematicViewport(pageRef);

  const opened = useMemo(() => new Set((h3?.opened || []).map(Number)), [h3]);
  const heroStories = useMemo(() => (h3 ? (h3.hero.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[]) : []), [h3]);
  const cloth = useCallback(
    (list?: CardDTO[]) => real(list).map((c) => ({ ...c, cloth: h3?.stories[String(c.id)]?.cloth })),
    [h3],
  );

  const newWeek = cloth(payload.new_this_week);
  const newIds = useMemo(() => new Set(newWeek.map((s) => s.id)), [newWeek]);
  const trendingRaw = cloth(payload.trending).filter((s) => !newIds.has(s.id));
  const trendingRanked = trendingRaw.length >= 2;
  const trendingItems = useMemo(() => {
    if (trendingRanked) return trendingRaw.slice(0, 5);
    const seen = new Set<number>();
    return [...cloth(payload.popular), ...cloth(payload.featured_stories), ...cloth(payload.trending)]
      .filter((s) => !newIds.has(s.id) && !seen.has(s.id) && Boolean(seen.add(s.id)))
      .slice(0, 5);
  }, [trendingRanked, trendingRaw, cloth, payload.popular, payload.featured_stories, payload.trending, newIds]);
  const promos = useMemo(() => (Array.isArray(payload.promos) ? payload.promos.filter((p) => p?.variant === "external") : []), [payload.promos]);
  const latestAll = useMemo(() => cloth(payload.latest) as UpdateCard[], [cloth, payload.latest]);
  const latestFollowed = useMemo(() => cloth(payload.followed_updates) as UpdateCard[], [cloth, payload.followed_updates]);
  const shelfBoot = useMemo(() => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }), [boot]);
  const wtrIds = useMemo(() => {
    const fromMeta = Object.entries(h3?.hero_meta || {}).filter(([, m]) => m?.status === "want_to_read").map(([id]) => Number(id));
    return [...new Set([...fromMeta, ...(h3?.saved_ids || []).map(Number)].filter((id) => id > 0))];
  }, [h3]);

  if (!h3) return <div className="hw-h3" />;

  return (
    <HubWantToReadProvider loggedIn={Boolean(h3.logged_in)} loginUrl={h3.login_url || "/wp-login.php"} boot={shelfBoot} initialIds={wtrIds}>
      <StoryModalProvider heroMeta={h3.hero_meta}>
        <div className={`hw-h3${phone ? " is-phone" : ""}`} data-hw-homepage="react-h3">
          {phone ? (
            <HomeMobile
              payload={payload}
              heroStories={heroStories}
              heroMeta={h3.hero_meta}
              genres={h3.genres?.items || []}
              storiesMap={h3.stories}
              newWeek={newWeek}
              trending={trendingItems}
              trendingRanked={trendingRanked}
              latestAll={latestAll}
              latestFollowed={latestFollowed}
              loggedIn={Boolean(h3.logged_in)}
              loginUrl={h3.login_url || "/wp-login.php"}
            />
          ) : (
            <div className="page" ref={pageRef}>
              <HeroCinematic
                key={heroStories.map((s) => s.id).join("-") || "empty"}
                stories={heroStories}
                meta={h3.hero_meta}
                ritual={payload.reading_ritual}
                loggedIn={Boolean(h3.logged_in)}
              />
              <div className="W">
                <NewThisWeek items={newWeek} promos={promos} first />
                <BrowseByGenre genres={h3.genres?.items || []} stories={h3.stories} />
                <TrendingShowcase
                  first={newWeek.length < 4}
                  title={trendingRanked ? "Trending" : "Popular"}
                  href={trendingRanked ? homeUrl("collections/trending/") : exploreUrl()}
                  items={trendingItems}
                  ranked={trendingRanked}
                />
                <PromptUpdatesSplit
                  prompt={payload.prompt}
                  all={latestAll}
                  followed={latestFollowed}
                  loggedIn={Boolean(h3.logged_in)}
                  loginUrl={h3.login_url || "/wp-login.php"}
                />
                <StoryShelf h3={h3} opened={opened} />
              </div>
            </div>
          )}
        </div>
      </StoryModalProvider>
    </HubWantToReadProvider>
  );
}

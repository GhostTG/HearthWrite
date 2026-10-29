import { useEffect, type CSSProperties } from "react";
import { Stage } from "../../primitives/Stage";
import { roomUiEnabled } from "../../lib/roomUi";
import { EveningDesk } from "./EveningDesk";
import { PopularRail } from "./PopularRail";
import { HiddenGems } from "./HiddenGems";
import { PopularTags } from "./PopularTags";
import { LatestUpdates } from "./LatestUpdates";
import { CommunityCta } from "./CommunityCta";
import { GenreHeatmap } from "./GenreHeatmap";
import { RoomClassicsShelf } from "./RoomClassicsShelf";
import { StorySpineShelf } from "./StorySpineShelf";
import { fillHomeCardSlots } from "../../lib/fillHomeCardSlots";
import { homeRoomHeroBound } from "./room/homeRoomRegistry";
import { HomeRoomSlot } from "./room/HomeRoomSlot";
import { RoomWallBase, RoomWallCompartment, RoomWallCrown, RoomWallLevel } from "./RoomWall";
import { getWpBootstrap } from "../../islands/home/bootstrap";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";
import { isRealCover } from "./roomFormat";
import type { HomePayload } from "../../types/home";
import paperGrain from "../../assets/textures/paper-grain.webp";
import "./home-app.css";
import "./room-lower.css";
import "./room-wall.css";

type HomeAppProps = {
  payload: HomePayload;
};

function byRatingThenReaders(a: CardDTO, b: CardDTO): number {
  return (b.rating || 0) - (a.rating || 0) || (b.readers || 0) - (a.readers || 0) || a.id - b.id;
}

/** Room Spotlight S3: four shelf covers (featured + pager). Prefer real covers; hidden gems first. */
function fillRoomGems(view: HomePayload): CardDTO[] {
  const pool = uniqueStories([
    view.hidden_gems,
    view.popular,
    view.trending,
    view.featured_stories,
    view.latest,
  ]);
  const covered = pool.filter((story) => isRealCover(story.cover)).sort(byRatingThenReaders);
  const uncovered = pool.filter((story) => !isRealCover(story.cover)).sort(byRatingThenReaders);
  /* Keep true hidden_gems first when they have covers, then other covered stories, then uncovered. */
  const gemIds = new Set((view.hidden_gems ?? []).map((s) => s.id));
  const gemCovered = covered.filter((s) => gemIds.has(s.id));
  const otherCovered = covered.filter((s) => !gemIds.has(s.id));
  const gemUncovered = uncovered.filter((s) => gemIds.has(s.id));
  const otherUncovered = uncovered.filter((s) => !gemIds.has(s.id));
  return [...gemCovered, ...otherCovered, ...gemUncovered, ...otherUncovered].slice(0, 4);
}

function uniqueStories(lists: Array<CardDTO[] | undefined>): CardDTO[] {
  const seen = new Set<number>();
  const out: CardDTO[] = [];
  for (const list of lists) {
    for (const story of list ?? []) {
      if (!story || story.is_dummy || !story.id || story.id <= 0 || seen.has(story.id)) continue;
      seen.add(story.id);
      out.push(story);
    }
  }
  return out;
}

export function HomeApp({ payload }: HomeAppProps) {
  const view = fillHomeCardSlots(payload);
  const phone = usePhone();
  const boot = getWpBootstrap();
  const room = roomUiEnabled() && homeRoomHeroBound();
  /* Room on the desk: the r11a library wall. The phone keeps the stacked Room layout. */
  const wall = room && !phone;
  const grainStyle = {
    "--hw-paper-grain-url": `url("${paperGrain}")`,
  } as CSSProperties;

  useEffect(() => {
    if (room) return;
    const root = document.getElementById("hw-home-root");
    if (root) {
      root.style.setProperty("--hw-paper-grain-url", `url("${paperGrain}")`);
    }
  }, [room]);

  const popularSource =
    (view.popular?.length ? view.popular : null) ??
    view.trending ??
    [];

  // Phone skips stories already on the desk so the snap rail is not a repeat.
  // Desktop keeps the full Popular rail and the full Hidden Gems set.
  const leadIds = new Set<number>();
  if (phone) {
    for (const item of (view.continue_items ?? []).slice(0, 4)) {
      if (item.id) leadIds.add(item.id);
    }
    const hero = (view.hero_slides ?? []).find((slide) => !slide.story.is_dummy) ?? view.hero_slides?.[0];
    if (hero?.story.id) leadIds.add(hero.story.id);
  }
  const popularBesidesDesk = popularSource.filter(
    (story) => !story.is_dummy && !leadIds.has(story.id),
  );
  const popularStories = (phone
    ? popularBesidesDesk.length
      ? popularBesidesDesk
      : popularSource.filter((story) => !story.is_dummy)
    : popularSource
  ).filter((story) => !(room && story.is_dummy));
  const gemPool = uniqueStories([view.hidden_gems]);
  const primaryId = phone ? (view.continue_items ?? [])[0]?.id : undefined;
  const gemsBesidesHero = primaryId ? gemPool.filter((story) => story.id !== primaryId) : gemPool;
  let phoneGems = gemsBesidesHero.length ? gemsBesidesHero : gemPool;
  if (phone && phoneGems.length < 2) {
    const continueCards: CardDTO[] = (view.continue_items ?? []).flatMap((item) => {
      if (!item.id || item.is_dummy) return [];
      return [{
        id: item.id,
        title: item.title,
        url: item.url,
        cover: item.cover,
        author: item.author,
        genre: "",
        rating: 0,
        readers: 0,
        views: 0,
        excerpt: item.chapter_preview || "",
        last_chapter: item.last_chapter,
        chapter_url: item.url,
      }];
    });
    const catalog = uniqueStories([
      phoneGems,
      view.trending,
      view.popular,
      view.featured_stories,
      view.latest,
      continueCards,
    ]).filter((story) => story.id !== primaryId);
    phoneGems = catalog.length >= 2 ? catalog : uniqueStories([phoneGems, catalog]);
  }
  const gemStories = room ? fillRoomGems(view) : phone ? phoneGems.slice(0, 8) : (view.hidden_gems ?? []);

  const heatStories = [
    ...(view.popular ?? []),
    ...(view.trending ?? []),
    ...(view.featured_stories ?? []),
    ...(view.hidden_gems ?? []),
    ...(view.latest ?? []),
  ];

  return (
    <div
      className={
        room
          ? "hw-home-app hw-home-app--room hw-stage--ad-aware"
          : "hw-home-app hw-home-app--evening-desk hw-atmosphere-canvas hw-stage--ad-aware"
      }
      data-hw-homepage="react"
      data-hw-room-root={room ? "" : undefined}
      style={room ? undefined : grainStyle}
    >
      {room ? (
        <HomeRoomSlot
          prompt={view.prompt}
          ritual={view.reading_ritual}
          continueItems={view.continue_items ?? []}
          continueOne={view.continue}
        />
      ) : null}
      {wall ? (
        <Stage density="wide" adAware pad={false} className="hw-home-app__stage hw-room-lower hw-room-lower--wall">
          <div className="hw-room-wall">
            <RoomWallCrown />
            <RoomWallLevel name="popular">
              <RoomWallCompartment>
                <PopularRail stories={popularStories} />
              </RoomWallCompartment>
            </RoomWallLevel>
            <RoomWallLevel name="latest">
              <div className="hw-room-wall__pair hw-room-wall__pair--latest">
                <RoomWallCompartment light="none" className="hw-home-slot hw-home-slot--latest">
                  <LatestUpdates latest={view.latest} followed={view.followed_updates} />
                </RoomWallCompartment>
                <RoomWallCompartment light="none" className="hw-home-slot hw-home-slot--gems">
                  <HiddenGems stories={gemStories} />
                </RoomWallCompartment>
              </div>
            </RoomWallLevel>
            <RoomWallLevel name="pulse">
              <div className="hw-room-wall__pair hw-room-wall__pair--pulse">
                <RoomWallCompartment>
                  <GenreHeatmap genres={view.genres ?? []} stories={heatStories} tags={view.popular_tags ?? []} />
                </RoomWallCompartment>
                <RoomWallCompartment light="pendant" className="hw-home-slot hw-home-slot--tags">
                  <PopularTags tags={view.popular_tags ?? []} />
                </RoomWallCompartment>
              </div>
            </RoomWallLevel>
            <RoomWallLevel name="classics">
              <RoomWallCompartment>
                <RoomClassicsShelf restHome={String(boot.restHome || "")} restNonce={boot.restNonce} />
              </RoomWallCompartment>
            </RoomWallLevel>
            <RoomWallLevel name="story">
              <RoomWallCompartment className="hw-home-slot hw-home-slot--spine">
                <StorySpineShelf
                  restSpine={String(boot.restSpine || `${boot.restHome.replace(/\/?$/, "")}/spine`)}
                  restNonce={boot.restNonce}
                />
              </RoomWallCompartment>
            </RoomWallLevel>
            <RoomWallBase />
          </div>
          <CommunityCta cta={view.cta} />
        </Stage>
      ) : (
      <Stage
        density="wide"
        adAware
        pad={false}
        className={room ? "hw-home-app__stage hw-room-lower" : "hw-home-app__stage"}
      >
        {room ? (
          <div className="hw-home-app__diamond" aria-hidden="true">
            <svg>
              <defs>
                <pattern id="hw-home-lower-diamond" width="64" height="64" patternUnits="userSpaceOnUse">
                  <path d="M32 0 L64 32 L32 64 L0 32 Z" fill="none" stroke="currentColor" strokeWidth="0.8" />
                  <path d="M32 10 L54 32 L32 54 L10 32 Z" fill="none" stroke="currentColor" strokeWidth="0.4" opacity="0.55" />
                  <circle cx="32" cy="32" r="1.3" fill="currentColor" />
                  <circle cx="0" cy="0" r="1" fill="currentColor" />
                  <circle cx="64" cy="0" r="1" fill="currentColor" />
                  <circle cx="0" cy="64" r="1" fill="currentColor" />
                  <circle cx="64" cy="64" r="1" fill="currentColor" />
                </pattern>
              </defs>
              <rect width="100%" height="100%" fill="url(#hw-home-lower-diamond)" />
            </svg>
          </div>
        ) : null}
        {room ? (
          <PopularRail stories={popularStories} />
        ) : (
          <div className="hw-home-first-view">
            <EveningDesk
              slides={view.hero_slides ?? []}
              ritual={view.reading_ritual}
              prompt={view.prompt}
              continueItems={view.continue_items ?? []}
            />
            <PopularRail stories={popularStories} />
          </div>
        )}

        <div className="hw-home-mid-pair">
          <div className="hw-home-mid-stack">
            <div className="hw-home-slot hw-home-slot--gems">
              <HiddenGems stories={gemStories} />
            </div>
            <div className="hw-home-slot hw-home-slot--tags">
              <PopularTags tags={view.popular_tags ?? []} />
            </div>
          </div>
          <div className="hw-home-slot hw-home-slot--latest">
            <LatestUpdates latest={view.latest} followed={view.followed_updates} />
          </div>
        </div>

        {room ? (
          <RoomClassicsShelf restHome={String(boot.restHome || "")} restNonce={boot.restNonce} />
        ) : null}

        <GenreHeatmap
          genres={view.genres ?? []}
          stories={heatStories}
          tags={view.popular_tags ?? []}
        />

        <div className="hw-home-slot hw-home-slot--spine">
          <StorySpineShelf
            restSpine={String(boot.restSpine || `${boot.restHome.replace(/\/?$/, "")}/spine`)}
            restNonce={boot.restNonce}
          />
        </div>

        <CommunityCta cta={view.cta} />
      </Stage>
      )}
    </div>
  );
}

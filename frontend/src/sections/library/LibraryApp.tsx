import { useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { BookshelfBook, BookshelfRow } from "../../components/BookshelfRow";
import { EmberField } from "../../components/EmberField";
import {
  StoryBookFromCard,
  StoryBookFromContinue,
} from "../../components/StoryBook";
import { StoryCard } from "../../components/StoryCard";
import { PhoneAction, PhoneRow, usePhone } from "../../phone";
import { Button } from "../../primitives/Button";
import { Stage } from "../../primitives/Stage";
import { Text } from "../../primitives/Text";
import { booksPerShelf, chunkShelfItems } from "../../lib/chunkShelfItems";
import { formatContinueLastRead } from "../home/ContinueSection";
import type { CardDTO } from "../../types/card";
import type { ContinueDTO } from "../../types/home";
import type { LibraryPayload, LibraryTabId } from "../../types/library";
import paperGrain from "../../assets/textures/paper-grain.webp";
import heroGrain from "../../assets/textures/hero-grain.webp";
import "./library-app.css";

function PhoneCoverGrid({ stories }: { stories: CardDTO[] }) {
  const real = stories.filter((story) => story.id > 0 && !story.is_dummy);
  return (
    <div className="hw-phone-cover-grid">
      {real.map((story) => (
        <StoryCard key={story.id} story={story} density="compact" layout="grid" />
      ))}
    </div>
  );
}

function ContinuePhone({ item }: { item: ContinueDTO }) {
  const chapter = item.last_chapter?.trim();
  const pct = Math.max(0, Math.min(100, item.progress));
  const meta = [chapter, pct > 0 ? `${Math.round(pct)}%` : ""].filter(Boolean).join(" · ");
  return (
    <>
      <PhoneRow
        href={item.url}
        title={item.title}
        meta={meta}
        cover={item.cover ? <img src={item.cover} alt="" /> : undefined}
      />
      <PhoneAction href={item.url}>Continue</PhoneAction>
    </>
  );
}

type LibraryAppProps = {
  payload: LibraryPayload;
};

type TabDef = {
  id: LibraryTabId;
  label: string;
  empty: string;
};

const TAB_META: TabDef[] = [
  { id: "all", label: "All", empty: "Nothing on your shelves yet." },
  { id: "currently_reading", label: "Reading", empty: "Nothing on your reading shelf yet." },
  { id: "want_to_read", label: "Want to read", empty: "Your want-to-read list is empty." },
  { id: "completed", label: "Finished", empty: "No finished stories yet." },
  { id: "on_hold", label: "On hold", empty: "Nothing on hold." },
  { id: "dropped", label: "Dropped", empty: "No dropped stories." },
  { id: "history", label: "History", empty: "No recent opens tracked yet." },
  { id: "lists", label: "My lists", empty: "No custom lists yet." },
];

function uniqueShelfStories(payload: LibraryPayload): CardDTO[] {
  const seen = new Set<number>();
  const out: CardDTO[] = [];
  for (const shelf of payload.shelves ?? []) {
    for (const story of shelf.stories ?? []) {
      if (!story?.id || seen.has(story.id)) continue;
      seen.add(story.id);
      out.push(story);
    }
  }
  return out;
}

function storiesForTab(payload: LibraryPayload, tab: LibraryTabId): CardDTO[] {
  if (tab === "all") return uniqueShelfStories(payload);
  if (tab === "history") return payload.history ?? [];
  if (tab === "lists") return [];
  const shelf = (payload.shelves ?? []).find((row) => row.id === tab);
  return shelf?.stories ?? [];
}

function tabLabel(payload: LibraryPayload, def: TabDef): string {
  if (def.id === "all" || def.id === "history" || def.id === "lists") {
    return def.label;
  }
  const shelf = (payload.shelves ?? []).find((row) => row.id === def.id);
  return shelf?.title || def.label;
}

function tabCount(payload: LibraryPayload, def: TabDef): number {
  if (def.id === "lists") return (payload.lists ?? []).length;
  return storiesForTab(payload, def.id).length;
}

function useShelfCapacity(size: "default" | "featured") {
  const [perRow, setPerRow] = useState(() =>
    typeof window === "undefined" ? 6 : booksPerShelf(window.innerWidth, size),
  );

  useEffect(() => {
    const update = () => setPerRow(booksPerShelf(window.innerWidth, size));
    update();
    window.addEventListener("resize", update);
    return () => window.removeEventListener("resize", update);
  }, [size]);

  return perRow;
}

export function LibraryApp({ payload }: LibraryAppProps) {
  const phone = usePhone();
  const [tab, setTab] = useState<LibraryTabId>("all");
  const [panelPhase, setPanelPhase] = useState<"in" | "out">("in");
  const panelTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const continueItems = payload.continue_items ?? [];
  const exploreUrl = payload.explore_url || "/explore/";
  const stories = useMemo(() => storiesForTab(payload, tab), [payload, tab]);
  const lists = payload.lists ?? [];
  const continuePerRow = useShelfCapacity("default");
  const shelfPerRow = useShelfCapacity("default");
  const continueRows = useMemo(
    () => chunkShelfItems(continueItems, continuePerRow),
    [continueItems, continuePerRow],
  );
  const storyRows = useMemo(() => chunkShelfItems(stories, shelfPerRow), [stories, shelfPerRow]);
  const grainStyle = {
    "--hw-hero-grain-url": `url("${heroGrain}")`,
    "--hw-paper-grain-url": `url("${paperGrain}")`,
  } as CSSProperties;
  const activeMeta = TAB_META.find((row) => row.id === tab) ?? TAB_META[0];

  useEffect(() => {
    return () => {
      if (panelTimer.current) clearTimeout(panelTimer.current);
    };
  }, []);

  const selectTab = (next: LibraryTabId) => {
    if (next === tab) return;
    const reduceMotion =
      typeof window !== "undefined" &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reduceMotion) {
      setTab(next);
      setPanelPhase("in");
      return;
    }
    if (panelTimer.current) clearTimeout(panelTimer.current);
    setPanelPhase("out");
    panelTimer.current = setTimeout(() => {
      setTab(next);
      setPanelPhase("in");
      panelTimer.current = null;
    }, 160);
  };

  return (
    <div
      className="hw-library-app hw-atmosphere-canvas hw-stage--ad-aware"
      data-hw-library="react"
      style={grainStyle}
    >
      <Stage density="wide" adAware pad={false} className="hw-library-app__stage">
        <header className="hw-library-app__hero">
          <Text variant="hero" as="h1">
            Your library
          </Text>
          <Text variant="body" as="p" className="hw-library-app__lede">
            Stories are places we carry with us.
          </Text>
        </header>

        <section className="hw-library-app__continue" data-hw-section="library.continue">
          <Text variant="title" as="h2">
            Recent reading history
          </Text>
          {phone && continueItems.length ? (
            <ContinuePhone item={continueItems[0]} />
          ) : continueItems.length ? (
            <div className="hw-library-app__shelf-stack">
              {continueRows.map((row, rowIndex) => (
                <BookshelfRow
                  key={`continue-shelf-${rowIndex}`}
                  aria-label={`Recent reading history shelf ${rowIndex + 1}`}
                >
                  {row.map((item, index) => (
                    <BookshelfBook key={item.id ?? `${item.url}-${index}`}>
                      <StoryBookFromContinue
                        item={item}
                        lastReadLabel={formatContinueLastRead(item.last_hours)}
                      />
                    </BookshelfBook>
                  ))}
                </BookshelfRow>
              ))}
            </div>
          ) : (
            <div className="hw-library-app__empty">
              <Text variant="meta" as="p">
                Nothing in progress yet — open a chapter to light this shelf.
              </Text>
              <Button href={exploreUrl} variant="primary">
                Browse stories
              </Button>
            </div>
          )}
        </section>

        <section className="hw-library-app__gallery" data-hw-section="library.shelves">
          <div className="hw-library-app__tabs" role="tablist" aria-label="Shelves">
            {TAB_META.map((def) => {
              const selected = tab === def.id;
              return (
                <button
                  key={def.id}
                  type="button"
                  role="tab"
                  id={`hw-lib-tab-${def.id}`}
                  aria-selected={selected}
                  aria-controls={`hw-lib-panel-${def.id}`}
                  className={`hw-library-app__tab${selected ? " is-active" : ""}`}
                  onClick={() => selectTab(def.id)}
                >
                  <span>{tabLabel(payload, def)}</span>
                  <em>{tabCount(payload, def)}</em>
                </button>
              );
            })}
          </div>

          <div
            key={tab}
            className={`hw-library-app__panel hw-library-app__panel--${panelPhase}`}
            role="tabpanel"
            id={`hw-lib-panel-${tab}`}
            aria-labelledby={`hw-lib-tab-${tab}`}
            data-hw-section={
              tab === "lists" ? "library.lists" : tab === "history" ? "library.history" : "library.shelves"
            }
          >
            <div className="hw-library-app__panel-head">
              <Text variant="title" as="h2">
                {tabLabel(payload, activeMeta)}
              </Text>
            </div>

            {tab === "lists" ? (
              lists.length ? (
                <div className="hw-library-app__lists">
                  {lists.map((list) => {
                    const listStories = list.stories ?? [];
                    const listRows = chunkShelfItems(listStories, shelfPerRow);
                    return (
                      <div key={list.id} className="hw-library-app__list-block">
                        <Text variant="label" as="h3" className="hw-library-app__list-title">
                          {list.title || "Untitled list"}
                        </Text>
                        {listStories.length ? (
                          phone ? (
                            <PhoneCoverGrid stories={listStories} />
                          ) : (
                          <div className="hw-library-app__shelf-stack">
                            {listRows.map((row, rowIndex) => (
                              <BookshelfRow
                                key={`${list.id}-shelf-${rowIndex}`}
                                aria-label={`${list.title || "List"} shelf ${rowIndex + 1}`}
                              >
                                {row.map((story) => (
                                  <BookshelfBook key={`${list.id}-${story.id}`}>
                                    <StoryBookFromCard story={story} ctaLabel="Open" />
                                  </BookshelfBook>
                                ))}
                              </BookshelfRow>
                            ))}
                          </div>
                          )
                        ) : (
                          <Text variant="meta" as="p">
                            This list is empty.
                          </Text>
                        )}
                      </div>
                    );
                  })}
                </div>
              ) : (
                <div className="hw-library-app__empty">
                  <Text variant="meta" as="p">
                    {payload.flags?.logged_in
                      ? activeMeta.empty
                      : "Custom lists stay with your account — sign in to see them here."}
                  </Text>
                  <Button href={exploreUrl} variant="ghost">
                    Find stories
                  </Button>
                </div>
              )
            ) : stories.length ? (
              phone ? (
                <PhoneCoverGrid stories={stories} />
              ) : (
              <div className="hw-library-app__shelf-stack" aria-label={tabLabel(payload, activeMeta)}>
                {storyRows.map((row, rowIndex) => (
                  <BookshelfRow
                    key={`${tab}-shelf-${rowIndex}`}
                    aria-label={`${tabLabel(payload, activeMeta)} shelf ${rowIndex + 1}`}
                  >
                    {row.map((story) => (
                      <BookshelfBook key={story.id}>
                        <StoryBookFromCard story={story} ctaLabel="Open" />
                      </BookshelfBook>
                    ))}
                  </BookshelfRow>
                ))}
              </div>
              )
            ) : (
              <div className="hw-library-app__empty">
                <Text variant="meta" as="p">
                  {activeMeta.empty}
                </Text>
                <Button href={exploreUrl} variant="ghost">
                  Browse stories
                </Button>
              </div>
            )}
          </div>
        </section>
      </Stage>
      <EmberField density="dense" className="hw-library-app__embers" />
    </div>
  );
}

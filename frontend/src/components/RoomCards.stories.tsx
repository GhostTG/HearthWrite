import type { ReactNode } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { useState } from "react";
import { expect, within } from "storybook/test";
import fantasyArt from "../assets/genres/showcase/fantasy.webp";
import { GenreChip } from "./GenreChip";
import { PromoCard } from "./PromoCard";
import { StoryCard } from "./StoryCard";
import { fillExploreCardSlots } from "../lib/fillExploreCardSlots";
import { fillHomeCardSlots } from "../lib/fillHomeCardSlots";
import { insertPromoSlots } from "../lib/insertPromoSlots";
import { exploreRoomPadRequested } from "../lib/roomUi";
import { MOCK_HOME } from "../mocks/home";
import { LibraryProgressCard } from "../sections/library/LibraryProgressCard";
import type { CardDTO } from "../types/card";
import type { ExploreStoriesPayload } from "../types/explore";
import { BookSpine, StoryCover, deriveBookPresentation } from "../visual";
import "./room-cards.css";

const meta = {
  title: "Components/Room cards",
  tags: ["room"],
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

const LONG_TITLE =
  "The Cartographer Who Kept the Weather in a Locked Drawer Until the Town Asked for It Back";

function card(partial: Partial<CardDTO> & Pick<CardDTO, "id" | "title">): CardDTO {
  return {
    url: `#story-${partial.id}`,
    cover: "",
    author: "Mara Quinn",
    genre: "Fantasy",
    rating: 4.6,
    readers: 1200,
    views: 8400,
    excerpt: "A record of what burns, and the promise of what stays.",
    tags: ["Slow burn", "Found family"],
    recommend_percent: 88,
    genres: ["Fantasy"],
    ...partial,
  };
}

const COVER = card({
  id: 41,
  title: "The Ember Ledger",
  cover: fantasyArt,
});

const NO_COVER = card({
  id: 42,
  title: "Lantern Without a Jacket",
  cover: "",
});

const LONG = card({
  id: 43,
  title: LONG_TITLE,
  cover: fantasyArt,
});

const DUMMY = card({
  id: -901,
  title: "Emberlight Archive",
  cover: "",
  author: "Liora Venn",
  excerpt: "",
  tags: [],
  rating: 0,
  recommend_percent: 0,
  is_dummy: true,
});

function Label({ children }: { children: ReactNode }) {
  return (
    <p
      style={{
        margin: "1.25rem 0 0.5rem",
        color: "inherit",
        font: "600 var(--hw-pg-type-ui, 0.75rem)/1.3 var(--hw-pg-font-ui, var(--hw-font-ui))",
        letterSpacing: "0.08em",
        textTransform: "uppercase",
      }}
    >
      {children}
    </p>
  );
}

function Row({ children }: { children: ReactNode }) {
  return (
    <div style={{ display: "flex", flexWrap: "wrap", gap: "1rem", alignItems: "flex-start" }}>
      {children}
    </div>
  );
}

function ProgressSample({ story, progress }: { story: CardDTO; progress: number }) {
  const [open, setOpen] = useState(false);
  return (
    <div style={{ width: "16rem" }}>
      <LibraryProgressCard
        story={story}
        progress={{ progress, chapterLabel: "Chapter 4" }}
        menuOpen={open}
        onOpenMenu={() => setOpen(true)}
        onCloseMenu={() => setOpen(false)}
      />
    </div>
  );
}

function Gallery() {
  const presentation = deriveBookPresentation({
    id: 7,
    title: "Spine of Small Fires",
    dye: "var(--hw-pg-accent, var(--hw-accent))",
  });

  return (
    <div
      style={{
        padding: "1.5rem",
        maxWidth: "72rem",
        background: "var(--hw-pg-bg, var(--hw-bg))",
        color: "var(--hw-pg-text, var(--hw-text))",
      }}
    >
      <Label>Cover</Label>
      <Row>
        <StoryCard story={COVER} />
        <StoryCard story={LONG} />
        <StoryCard story={NO_COVER} />
      </Row>
      <Label>States</Label>
      <Row>
        <StoryCard story={COVER} density="ranked" rank={2} progress={64} />
        <StoryCard
          story={COVER}
          wantToRead
          onToggleWantToRead={() => undefined}
        />
        <StoryCard story={DUMMY} />
      </Row>
      <Label>Promo</Label>
      <Row>
        <div role="list" style={{ width: "12rem" }}>
          <div className="hw-promo-card-slot" role="listitem">
            <PromoCard
              promo={{
                id: "room-sponsored",
                title: "A seat by the fire",
                url: "#promo",
                cover: fantasyArt,
                excerpt: "Stories picked for this hour.",
                variant: "external",
                sponsorLabel: "Sponsored",
              }}
            />
          </div>
        </div>
      </Row>
      <Label>Objects</Label>
      <Row>
        <StoryCover title="The Quiet Hour" presentation={presentation} href="#cover" />
        <StoryCover
          title={NO_COVER.title}
          presentation={presentation}
          href="#imprint"
        />
        <BookSpine title="Spine of Small Fires" presentation={presentation} />
        <GenreChip genre={{ slug: "fantasy", name: "Fantasy", url: "#fantasy", count: 18 }} />
        <span className="hw-flair-avatar" aria-hidden="true" style={{ width: "2.5rem", height: "2.5rem", display: "inline-flex", alignItems: "center", justifyContent: "center" }}>
          MQ
        </span>
      </Row>
      <Label>Progress</Label>
      <Row>
        <StoryCard story={COVER} progress={36} />
        <ProgressSample story={COVER} progress={72} />
      </Row>
    </div>
  );
}

const LOOKS = [
  { id: "ember-day", theme: "ember", scheme: "light", label: "Ember Day" },
  { id: "ember-dark", theme: "ember", scheme: "dark", label: "Ember Dark" },
  { id: "cinder", theme: "cinder", scheme: "dark", label: "Cinder" },
  { id: "midnight", theme: "midnight", scheme: "dark", label: "Midnight" },
  { id: "parchment", theme: "parchment", scheme: "dark", label: "Parchment" },
] as const;

function emptyExplore(preview: boolean): ExploreStoriesPayload {
  return {
    items: [],
    promos: [],
    promo_rules: {},
    pagination: { page: 1, per_page: 24, total: 0, total_pages: 0 },
    flags: { preview_fill: preview },
  };
}

function withQuery(flag: "hw_explore_dummy" | "hw_explore_pad" | null, run: () => void) {
  const previous = window.location.href;
  if (flag) {
    const url = new URL(previous);
    url.searchParams.set(flag, "1");
    window.history.replaceState({}, "", url);
  }
  try {
    run();
  } finally {
    window.history.replaceState({}, "", previous);
  }
}

export const States: Story = {
  globals: { theme: "ember", scheme: "light", room: "on" },
  render: () => <Gallery />,
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    expect(canvas.getAllByRole("img", { name: "Cover of The Ember Ledger" }).length).toBeGreaterThan(0);
    expect(canvas.getByText(LONG_TITLE)).toBeTruthy();
    expect(canvas.getAllByText(NO_COVER.title).length).toBeGreaterThan(0);
    expect(canvas.getByRole("img", { name: "Open slot" })).toBeTruthy();
    expect(canvas.queryByText("Emberlight Archive")).toBeNull();
    expect(canvas.getByText("Sponsored")).toBeTruthy();
    expect(canvas.getAllByRole("link", { name: /Cover of Lantern Without a Jacket/ }).length).toBeGreaterThan(0);

    document.documentElement.setAttribute("data-hw-room", "1");
    const home = fillHomeCardSlots({
      ...MOCK_HOME,
      flags: { ...MOCK_HOME.flags, preview_fill: true },
    });
    const homeDummies = home.trending.filter((row) => row.is_dummy);
    expect(home.hero_slides.some((slide) => slide.story?.title === "The Ember Ledger")).toBe(true);
    expect(homeDummies.length).toBeGreaterThan(0);
    expect(homeDummies.every((row) => row.title === "" && row.cover === "")).toBe(true);

    const explore = fillExploreCardSlots(emptyExplore(true));
    expect(explore.items.length).toBeGreaterThan(0);
    expect(explore.items.every((row) => row.card.title === "" && row.card.cover === "")).toBe(true);
    expect(explore.items.some((row) => row.title === "Emberlight Archive")).toBe(false);

    withQuery("hw_explore_dummy", () => {
      expect(exploreRoomPadRequested()).toBe(true);
      const padded = fillExploreCardSlots(emptyExplore(false));
      expect(padded.items.length).toBeGreaterThan(0);
      expect(padded.items.every((row) => row.card.is_dummy && row.card.title === "")).toBe(true);
    });

    const slotted = insertPromoSlots([DUMMY, COVER], [], { max: 0 });
    expect(slotted[0]?.kind).toBe("organic");
    if (slotted[0]?.kind === "organic") {
      expect(slotted[0].item.title).toBe("");
      expect(slotted[0].item.is_dummy).toBe(true);
    }
    if (slotted[1]?.kind === "organic") {
      expect(slotted[1].item.title).toBe(COVER.title);
    }
  },
};

export const Packs: Story = {
  globals: { theme: "ember", scheme: "light", room: "on" },
  render: () => (
    <div style={{ display: "grid", gap: "1.5rem", padding: "1.5rem" }}>
      {LOOKS.map((look) => (
        <section
          key={look.id}
          className="hw-pg-swatch"
          data-hw-theme={look.theme}
          data-hw-scheme={look.scheme}
          style={{
            padding: "1rem",
            background: "var(--hw-pg-bg)",
            color: "var(--hw-pg-text)",
          }}
        >
          <Label>{look.label}</Label>
          <Row>
            <StoryCard story={COVER} progress={40} />
            <StoryCard story={NO_COVER} />
            <GenreChip genre={{ slug: "fantasy", name: "Fantasy", url: "#fantasy", count: 18 }} />
          </Row>
        </section>
      ))}
    </div>
  ),
};

export const FlagOff: Story = {
  globals: { theme: "ember", scheme: "light", room: "off" },
  parameters: { a11y: { test: "off" } },
  render: () => (
    <div style={{ padding: "1.5rem", maxWidth: "20rem" }}>
      <StoryCard story={DUMMY} />
      <StoryCard story={COVER} />
    </div>
  ),
  play: async ({ canvasElement }) => {
    const canvas = within(canvasElement);
    expect(canvas.getByText("Emberlight Archive")).toBeTruthy();
    expect(canvas.queryByRole("img", { name: "Open slot" })).toBeNull();
    expect(canvas.getByRole("img", { name: COVER.title })).toBeTruthy();

    document.documentElement.removeAttribute("data-hw-room");
    const home = fillHomeCardSlots({
      ...MOCK_HOME,
      flags: { ...MOCK_HOME.flags, preview_fill: true },
    });
    expect(home.trending.some((row) => row.is_dummy && row.title === "Emberlight Preview")).toBe(true);
    expect(home.hero_slides.some((slide) => slide.story?.title === "The Ember Ledger")).toBe(true);

    const explore = fillExploreCardSlots(emptyExplore(true));
    expect(explore.items.some((row) => row.card.title === "Emberlight Archive")).toBe(true);

    withQuery("hw_explore_pad", () => {
      expect(exploreRoomPadRequested()).toBe(false);
    });

    const slotted = insertPromoSlots([DUMMY], [], { max: 0 });
    if (slotted[0]?.kind === "organic") {
      expect(slotted[0].item.title).toBe("Emberlight Archive");
      expect(slotted[0].item).toBe(DUMMY);
    }
  },
};

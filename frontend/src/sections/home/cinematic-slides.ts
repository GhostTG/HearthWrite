import hearthArt from "../../assets/hero/hearth.png";
import masksArt from "../../assets/hero/masks.png";
import booksArt from "../../assets/hero/books.png";
import { hwBootUrl } from "../../lib/siteHref";
import type { CinematicHeroSlideDTO } from "../../types/cinematic-hero";

/** Replace files in `frontend/src/assets/hero/` with your transparent cutouts, then rebuild. */
export function getCinematicHeroSlides(): CinematicHeroSlideDTO[] {
  const explore = hwBootUrl("exploreUrl", "/explore/");
  const studio = hwBootUrl("studioUrl", "/studio/");
  const arena = hwBootUrl("arenaUrl", "/writing-arena/");
  const communities = hwBootUrl("communitiesUrl", "/communities/");

  return [
    {
      id: "welcome",
      kicker: "Hearthwrite",
      headline: "Find a story worth staying for.",
      body: "Come in. The fire is going. The next chapter is waiting.",
      ctas: [
        { label: "Read now", href: explore },
        { label: "Start writing", href: studio },
      ],
      artSrc: hearthArt,
      artAlt: "A cozy stone hearth with a warm fire burning",
    },
    {
      id: "arena",
      kicker: "Weekly Prompts",
      headline: "This week’s prompt is live.",
      body: "Answer the invitation, share a short response, and vote on fellow writers.",
      ctas: [{ label: "Open Weekly Prompts", href: arena }],
      artSrc: masksArt,
      artAlt: "Two crumbling theater masks and a scrap of parchment",
    },
    {
      id: "discover",
      kicker: "Explore",
      headline: "Your next favorite story is waiting.",
      ctas: [{ label: "Explore stories", href: explore }],
      artSrc: booksArt,
      artAlt: "A stack of books with an open volume and a lit candle",
    },
    {
      id: "community",
      kicker: "Communities",
      headline: "Come sit with other readers.",
      ctas: [{ label: "Join a community", href: communities }],
      artSrc: booksArt,
      artAlt: "Stacked books for a shared reading circle",
    },
  ];
}

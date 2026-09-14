import type { GenreBucket } from "../types/genre";
import actionArt from "../assets/genres/showcase/action.webp";
import adventureArt from "../assets/genres/showcase/adventure.webp";
import comedyArt from "../assets/genres/showcase/comedy.webp";
import dramaArt from "../assets/genres/showcase/drama.webp";
import fantasyArt from "../assets/genres/showcase/fantasy.webp";
import horrorArt from "../assets/genres/showcase/horror.webp";
import mysteryArt from "../assets/genres/showcase/mystery.webp";
import romanceArt from "../assets/genres/showcase/romance.webp";
import sciFiArt from "../assets/genres/showcase/sci-fi.webp";
import thrillerArt from "../assets/genres/showcase/thriller.webp";

export const GENRE_SHOWCASE_ART: Record<GenreBucket, string> = {
  fantasy: fantasyArt,
  sci_fi: sciFiArt,
  romance: romanceArt,
  mystery: mysteryArt,
  thriller: thrillerArt,
  horror: horrorArt,
  adventure: adventureArt,
  action: actionArt,
  drama: dramaArt,
  comedy: comedyArt,
};

export const GENRE_SHOWCASE_TAGLINES: Record<GenreBucket, string> = {
  fantasy: "Magic, mythical worlds, and legendary quests.",
  sci_fi: "Explore the future, technology, and beyond.",
  romance: "Love stories in every shade and season.",
  mystery: "Uncover secrets and chase the truth.",
  thriller: "Suspense that keeps you on edge.",
  horror: "Dark tales that linger long after the last page.",
  adventure: "Journeys, danger, and the unknown.",
  action: "High stakes, fast pace, relentless momentum.",
  drama: "Emotional depth and human conflict.",
  comedy: "Wit, warmth, and laughter.",
};

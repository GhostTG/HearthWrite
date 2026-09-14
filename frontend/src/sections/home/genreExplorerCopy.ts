import type { GenreBucket } from "../../types/genre";

export type GenreExplorerCopy = {
  tagline: string;
  blurb: string;
  railTone: string;
};

/** Short punch + longer line — stage copy for the explorer. */
export const GENRE_EXPLORER_COPY: Record<GenreBucket, GenreExplorerCopy> = {
  fantasy: {
    tagline: "Magic. Myth. Wonder.",
    blurb: "Where impossible things are only the beginning.",
    railTone: "var(--hw-genre-fantasy)",
  },
  sci_fi: {
    tagline: "Orbit. Signal. Tomorrow.",
    blurb: "Far systems, strange tech, and the people who chase both.",
    railTone: "var(--hw-genre-scifi)",
  },
  romance: {
    tagline: "Heat. Heart. Hearth.",
    blurb: "Slow burns, soft landings, and the spark that stays.",
    railTone: "var(--hw-genre-romance)",
  },
  mystery: {
    tagline: "Clue. Shadow. Truth.",
    blurb: "Quiet rooms, careful questions, answers that cost something.",
    railTone: "var(--hw-genre-mystery)",
  },
  thriller: {
    tagline: "Pulse. Pressure. Pace.",
    blurb: "Tight corners, rising stakes, no clean exits.",
    railTone: "var(--hw-genre-thriller)",
  },
  horror: {
    tagline: "Dread. Threshold. After.",
    blurb: "What waits past the last safe light.",
    railTone: "var(--hw-genre-horror)",
  },
  adventure: {
    tagline: "Map. Trail. Horizon.",
    blurb: "Roads that stretch farther than the last page.",
    railTone: "var(--hw-genre-adventure)",
  },
  action: {
    tagline: "Impact. Motion. Edge.",
    blurb: "High stakes, sharp turns, keep moving.",
    railTone: "var(--hw-genre-action)",
  },
  drama: {
    tagline: "Stage. Silence. Weight.",
    blurb: "Human heat under ordinary lights.",
    railTone: "var(--hw-genre-drama)",
  },
  comedy: {
    tagline: "Wit. Warmth. Timing.",
    blurb: "Laughs that land soft and stay with you.",
    railTone: "var(--hw-genre-comedy)",
  },
};

import type { CardDTO } from "../../types/card";
import type { H3HeroMeta } from "../../sections/home/h3/h3data";

export type StoryModalProgress = {
  /** When true, primary CTA is Continue reading. */
  hasProgress: boolean;
  readUrl: string;
};

export function resolveStoryModalProgress(
  card: CardDTO,
  heroMeta?: H3HeroMeta | null,
): StoryModalProgress {
  const meta = heroMeta || null;
  if (meta?.opened) {
    return { hasProgress: true, readUrl: meta.read_url || card.chapter_url || card.url || "#" };
  }
  if (meta?.status === "currently_reading" || meta?.status === "on_hold") {
    return { hasProgress: true, readUrl: meta.read_url || card.chapter_url || card.url || "#" };
  }
  return { hasProgress: false, readUrl: card.chapter_url || card.url || "#" };
}

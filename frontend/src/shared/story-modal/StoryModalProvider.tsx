/* eslint-disable react-refresh/only-export-components -- shared story preview open API */
import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from "react";
import type { CardDTO } from "../../types/card";
import type { H3HeroMeta } from "../../sections/home/h3/h3data";
import { StoryModalM1c } from "./StoryModalM1c";
import { resolveStoryModalProgress } from "./storyModalProgress";

type StoryModalOpenOptions = {
  /** Prefer hero_meta progress when present. */
  heroMeta?: H3HeroMeta | null;
  /** Element to restore focus to (defaults to the click target). */
  returnFocus?: HTMLElement | null;
};

type StoryModalApi = {
  openStory: (card: CardDTO, opts?: StoryModalOpenOptions | HTMLElement | null) => void;
  closeStory: () => void;
  isOpen: boolean;
};

const StoryModalCtx = createContext<StoryModalApi | null>(null);

export function useStoryModal(): StoryModalApi | null {
  return useContext(StoryModalCtx);
}

/**
 * Opens M1c for a small-card click. Returns false when the provider is missing
 * so callers can fall back to navigation.
 */
export function openStoryPreview(
  api: StoryModalApi | null | undefined,
  card: CardDTO,
  opts?: StoryModalOpenOptions | HTMLElement | null,
): boolean {
  if (!api || !card || card.id <= 0 || card.is_dummy) return false;
  api.openStory(card, opts);
  return true;
}

export function StoryModalProvider({
  children,
  heroMeta,
}: {
  children: ReactNode;
  /** Home hero_meta map — used for Continue vs Start when the card is in the map. */
  heroMeta?: Record<string, H3HeroMeta> | null;
}) {
  const [card, setCard] = useState<CardDTO | null>(null);
  const [metaOverride, setMetaOverride] = useState<H3HeroMeta | null>(null);
  const returnFocusRef = useRef<HTMLElement | null>(null);

  const closeStory = useCallback(() => {
    setCard(null);
    setMetaOverride(null);
    const el = returnFocusRef.current;
    returnFocusRef.current = null;
    // Focus restore also happens inside StoryModalM1c cleanup; keep a backup.
    window.setTimeout(() => el?.focus?.(), 0);
  }, []);

  const openStory = useCallback((next: CardDTO, opts?: StoryModalOpenOptions | HTMLElement | null) => {
    if (!next || next.id <= 0 || next.is_dummy) return;
    let focus: HTMLElement | null = null;
    let override: H3HeroMeta | null = null;
    if (opts instanceof HTMLElement) {
      focus = opts;
    } else if (opts && typeof opts === "object") {
      focus = opts.returnFocus ?? null;
      override = opts.heroMeta ?? null;
    }
    returnFocusRef.current = focus;
    setMetaOverride(override);
    setCard(next);
  }, []);

  const api = useMemo<StoryModalApi>(
    () => ({
      openStory,
      closeStory,
      isOpen: Boolean(card),
    }),
    [openStory, closeStory, card],
  );

  const resolvedMeta =
    metaOverride || (card && heroMeta ? heroMeta[String(card.id)] || null : null);
  const progress = card ? resolveStoryModalProgress(card, resolvedMeta) : undefined;

  return (
    <StoryModalCtx.Provider value={api}>
      {children}
      {card ? (
        <StoryModalM1c card={card} open onClose={closeStory} progress={progress} />
      ) : null}
    </StoryModalCtx.Provider>
  );
}

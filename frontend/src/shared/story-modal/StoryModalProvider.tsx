/* eslint-disable react-refresh/only-export-components -- shared story preview open API */
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from "react";
import type { CardDTO } from "../../types/card";
import type { H3HeroMeta } from "../../sections/home/h3/h3data";
import { usePhone } from "../../phone";
import { StoryModalM1c } from "./StoryModalM1c";
import { StoryPopoverDialogue } from "./StoryPopoverDialogue";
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
  mode = "popover",
}: {
  children: ReactNode;
  /** Home hero_meta map — used for Continue vs Start when the card is in the map. */
  heroMeta?: Record<string, H3HeroMeta> | null;
  /** "popover" (default desktop floating dialogue card; auto-falls back to modal on phone) or "modal". */
  mode?: "modal" | "popover";
}) {
  const isPhone = usePhone();
  const effectiveMode = isPhone ? "modal" : mode;
  const [card, setCard] = useState<CardDTO | null>(null);
  const [anchorEl, setAnchorEl] = useState<HTMLElement | null>(null);
  const [metaOverride, setMetaOverride] = useState<H3HeroMeta | null>(null);
  const returnFocusRef = useRef<HTMLElement | null>(null);

  const closeStory = useCallback(() => {
    setCard(null);
    setAnchorEl(null);
    setMetaOverride(null);
    const el = returnFocusRef.current;
    returnFocusRef.current = null;
    // Focus restore also happens inside StoryModalM1c cleanup; keep a backup.
    window.setTimeout(() => el?.focus?.(), 0);
  }, []);

  const openStory = useCallback(
    (next: CardDTO, opts?: StoryModalOpenOptions | HTMLElement | null) => {
      if (!next || next.id <= 0 || next.is_dummy) return;
      let focus: HTMLElement | null = null;
      let override: H3HeroMeta | null = null;
      if (opts instanceof HTMLElement) {
        focus = opts;
      } else if (opts && typeof opts === "object") {
        focus = opts.returnFocus ?? null;
        override = opts.heroMeta ?? null;
      }
      // In popover mode, clicking the already-open book toggles it closed.
      if (effectiveMode === "popover" && card?.id === next.id && anchorEl === focus) {
        setCard(null);
        setAnchorEl(null);
        setMetaOverride(null);
        returnFocusRef.current = null;
        return;
      }
      returnFocusRef.current = focus;
      setAnchorEl(focus);
      setMetaOverride(override);
      setCard(next);
    },
    [anchorEl, card?.id, effectiveMode],
  );

  // Highlight the active book/card without re-rendering the entire shelf.
  useEffect(() => {
    if (effectiveMode !== "popover" || !card || !anchorEl) return undefined;
    const host = anchorEl.closest<HTMLElement>(".hw-e7-card, .bk");
    if (!host) return undefined;
    host.setAttribute("data-hw-popover-active", "true");
    return () => {
      host.removeAttribute("data-hw-popover-active");
    };
  }, [anchorEl, card, effectiveMode]);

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
  const usePopover = effectiveMode === "popover" && Boolean(anchorEl);

  return (
    <StoryModalCtx.Provider value={api}>
      {children}
      {card ? (
        usePopover ? (
          <StoryPopoverDialogue
            card={card}
            anchorEl={anchorEl}
            open
            onClose={closeStory}
            progress={progress}
          />
        ) : (
          <StoryModalM1c card={card} open onClose={closeStory} progress={progress} />
        )
      ) : null}
    </StoryModalCtx.Provider>
  );
}

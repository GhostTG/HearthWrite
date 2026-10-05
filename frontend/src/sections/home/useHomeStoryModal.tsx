import { useEffect, useId, useState } from "react";
import type { CardDTO } from "../../types/card";
import { HomeStoryModal, type HomeStoryDetail } from "./HomeStoryModal";

/** Open/close state + Escape + enter animation for the Home story modal. */
export function useHomeStoryModal() {
  const [open, setOpen] = useState<HomeStoryDetail | null>(null);
  const [entered, setEntered] = useState(false);
  const titleId = useId();

  useEffect(() => {
    if (!open) {
      setEntered(false);
      return;
    }
    const id = window.requestAnimationFrame(() => setEntered(true));
    return () => window.cancelAnimationFrame(id);
  }, [open]);

  const close = () => {
    setEntered(false);
    window.setTimeout(() => setOpen(null), 220);
  };

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setEntered(false);
        window.setTimeout(() => setOpen(null), 220);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [open]);

  const openStory = (story: CardDTO, origin: DOMRect) => setOpen({ story, origin });
  const modal = open ? (
    <HomeStoryModal detail={open} entered={entered} titleId={titleId} onClose={close} />
  ) : null;

  return { openStory, close, modal };
}

import { useEffect } from "react";
import { useDesk } from "./deskContext";
import type { DeskMode } from "./types";

const MODES: DeskMode[] = ["overview", "write", "outline", "timeline", "map", "pieces"];

function isTyping(target: EventTarget | null) {
  if (!(target instanceof HTMLElement)) return false;
  if (target.isContentEditable) return true;
  const tag = target.tagName;
  return tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT";
}

function focusSearch() {
  window.requestAnimationFrame(() => {
    const node = document.querySelector<HTMLInputElement>(".hw-sm-desk .cmd input");
    if (node) node.focus();
    else window.requestAnimationFrame(() => document.querySelector<HTMLInputElement>(".hw-sm-desk .cmd input")?.focus());
  });
}

export function useDeskHotkeys({
  toggleShortcuts,
  shortcutsOpen,
  closeShortcuts,
  suspended,
}: {
  toggleShortcuts: () => void;
  shortcutsOpen: boolean;
  closeShortcuts: () => void;
  suspended?: boolean;
}) {
  const desk = useDesk();

  useEffect(() => {
    if (suspended) return;
    const onKey = (event: KeyboardEvent) => {
      const chord = event.metaKey || event.ctrlKey;
      const key = event.key.toLowerCase();
      if (event.key === "Escape" && shortcutsOpen) {
        event.preventDefault();
        event.stopPropagation();
        closeShortcuts();
        return;
      }
      if (chord && key === "k") {
        event.preventDefault();
        event.stopPropagation();
        if (desk.zen) desk.patch({ zen: false });
        focusSearch();
        return;
      }
      if (chord && (event.key === "\\" || event.code === "Backslash")) {
        event.preventDefault();
        event.stopPropagation();
        desk.patch({
          zen: false,
          railCollapsed: desk.zen ? false : !desk.railCollapsed,
        });
        return;
      }
      if (chord && (event.key === "." || event.code === "Period")) {
        event.preventDefault();
        event.stopPropagation();
        desk.patch({
          zen: false,
          inspectorCollapsed: desk.zen ? false : !desk.inspectorCollapsed,
        });
        return;
      }
      if (event.altKey && !chord && !event.shiftKey && /^[1-6]$/.test(event.key)) {
        event.preventDefault();
        event.stopPropagation();
        if (desk.zen) desk.patch({ zen: false });
        desk.goMode(MODES[Number(event.key) - 1]);
        closeShortcuts();
        return;
      }
      if (!chord && !event.altKey && event.key === "?" && !isTyping(event.target)) {
        event.preventDefault();
        toggleShortcuts();
      }
    };
    window.addEventListener("keydown", onKey, true);
    return () => window.removeEventListener("keydown", onKey, true);
  }, [closeShortcuts, desk, shortcutsOpen, suspended, toggleShortcuts]);
}

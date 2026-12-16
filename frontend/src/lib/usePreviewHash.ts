import { useEffect, useEffectEvent } from "react";

const HASH_PREFIX = "#preview=";

export function previewHashFor(id: string): string {
  return `${HASH_PREFIX}${encodeURIComponent(id)}`;
}

export function previewIdFromHash(hash: string): string | null {
  if (!hash.startsWith(HASH_PREFIX)) return null;
  const raw = hash.slice(HASH_PREFIX.length);
  if (!raw) return null;
  try {
    return decodeURIComponent(raw);
  } catch {
    // A malformed escape in the hash is not a preview id.
    return null;
  }
}

/**
 * While `id` is set, push `#preview=<id>` with history.pushState.
 * Back (and any later hash change that drops that id) calls `onClose`.
 * A close that did not come from navigation removes the entry, so Back
 * does not have to dismiss an overlay that is already gone.
 */
export function usePreviewHash(id: string | null, onClose: () => void): void {
  const onCloseEvent = useEffectEvent(onClose);

  useEffect(() => {
    if (!id) return undefined;
    const hash = previewHashFor(id);
    let pushed = false;
    let closedByNav = false;
    let cancelled = false;

    queueMicrotask(() => {
      if (cancelled) return;
      if (window.location.hash !== hash) {
        window.history.pushState({ hwPreview: id }, "", hash);
        pushed = true;
      }
    });

    const onNav = () => {
      if (closedByNav) return;
      if (previewIdFromHash(window.location.hash) === id) return;
      closedByNav = true;
      onCloseEvent();
    };
    window.addEventListener("popstate", onNav);
    window.addEventListener("hashchange", onNav);

    return () => {
      cancelled = true;
      window.removeEventListener("popstate", onNav);
      window.removeEventListener("hashchange", onNav);
      if (closedByNav || window.location.hash !== hash) return;
      if (pushed) {
        window.history.back();
        return;
      }
      const url = `${window.location.pathname}${window.location.search}`;
      window.history.replaceState(window.history.state, "", url);
    };
  }, [id]);
}

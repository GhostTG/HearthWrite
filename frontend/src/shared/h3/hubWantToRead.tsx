/**
 * Lightweight Want to Read kit for Home / Explore covers.
 * Collections keeps CollectionsWantToReadProvider (shelf + pin).
 */
import { useCallback, useMemo, useState, type ReactNode } from "react";
import { postRegistryAction } from "../../lib/registryAjax";
import type { CardDTO } from "../../types/card";
import { WantToReadKitProvider, type WantToReadKitValue } from "./wantToReadKit";

type Boot = {
  ajaxUrl?: string;
  nonce?: string;
  restUrl?: string;
  restNonce?: string;
};

type StatusBody = {
  success?: boolean;
  data?: { status?: string };
};

export function HubWantToReadProvider({
  loggedIn,
  loginUrl = "/wp-login.php",
  boot,
  initialIds = [],
  children,
}: {
  loggedIn: boolean;
  loginUrl?: string;
  boot: Boot;
  /** Seed saved story ids (hero_meta / explore is_want_to_read). */
  initialIds?: number[];
  children: ReactNode;
}) {
  const seed = useMemo(() => new Set(initialIds.filter((id) => id > 0)), [initialIds]);
  /** Optimistic adds / removes on top of seed — no setState-in-effect. */
  const [added, setAdded] = useState(() => new Set<number>());
  const [removed, setRemoved] = useState(() => new Set<number>());
  const [busy, setBusy] = useState(() => new Set<number>());

  const isSaved = useCallback(
    (id: number) => {
      if (removed.has(id)) return false;
      return seed.has(id) || added.has(id);
    },
    [seed, added, removed],
  );

  const setBusyId = useCallback((id: number, on: boolean) => {
    setBusy((prev) => {
      const next = new Set(prev);
      if (on) next.add(id);
      else next.delete(id);
      return next;
    });
  }, []);

  const applyLocal = useCallback((id: number, nextSaved: boolean) => {
    if (nextSaved) {
      setRemoved((prev) => {
        if (!prev.has(id)) return prev;
        const next = new Set(prev);
        next.delete(id);
        return next;
      });
      setAdded((prev) => {
        if (seed.has(id) || prev.has(id)) return prev;
        const next = new Set(prev);
        next.add(id);
        return next;
      });
    } else {
      setAdded((prev) => {
        if (!prev.has(id)) return prev;
        const next = new Set(prev);
        next.delete(id);
        return next;
      });
      setRemoved((prev) => {
        if (prev.has(id)) return prev;
        const next = new Set(prev);
        next.add(id);
        return next;
      });
    }
  }, [seed]);

  const persist = useCallback(
    async (card: CardDTO, nextSaved: boolean) => {
      setBusyId(card.id, true);
      const { ok } = await postRegistryAction<StatusBody>(
        "hw_set_reader_status",
        { story_id: card.id, status: nextSaved ? "want_to_read" : "none" },
        {
          ajaxUrl: boot.ajaxUrl || "/wp-admin/admin-ajax.php",
          nonce: boot.nonce || "",
          restUrl: boot.restUrl,
          restNonce: boot.restNonce,
        },
      );
      setBusyId(card.id, false);
      if (!ok) applyLocal(card.id, !nextSaved);
    },
    [boot, setBusyId, applyLocal],
  );

  const toggle = useCallback(
    (card: CardDTO) => {
      if (card.id <= 0 || card.is_dummy) return;
      if (!loggedIn) {
        window.location.href = loginUrl;
        return;
      }
      if (busy.has(card.id)) return;
      const nextSaved = !isSaved(card.id);
      applyLocal(card.id, nextSaved);
      void persist(card, nextSaved);
    },
    [loggedIn, loginUrl, busy, isSaved, applyLocal, persist],
  );

  const kit = useMemo<WantToReadKitValue>(
    () => ({
      active: true,
      isSaved,
      isBusy: (id) => busy.has(id),
      toggle,
    }),
    [isSaved, busy, toggle],
  );

  return <WantToReadKitProvider value={kit}>{children}</WantToReadKitProvider>;
}

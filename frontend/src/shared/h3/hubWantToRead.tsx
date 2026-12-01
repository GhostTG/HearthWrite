/**
 * Lightweight Want to Read kit for Home / Explore covers.
 * Collections keeps CollectionsWantToReadProvider (shelf + pin).
 */
import { useCallback, useEffect, useMemo, useState, type ReactNode } from "react";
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
  const [ids, setIds] = useState(() => new Set(initialIds.filter((id) => id > 0)));
  const [busy, setBusy] = useState(() => new Set<number>());

  useEffect(() => {
    if (!initialIds.length) return;
    setIds((prev) => {
      let changed = false;
      const next = new Set(prev);
      for (const id of initialIds) {
        if (id > 0 && !next.has(id)) {
          next.add(id);
          changed = true;
        }
      }
      return changed ? next : prev;
    });
  }, [initialIds]);

  const setBusyId = useCallback((id: number, on: boolean) => {
    setBusy((prev) => {
      const next = new Set(prev);
      if (on) next.add(id);
      else next.delete(id);
      return next;
    });
  }, []);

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
      if (!ok) {
        setIds((prev) => {
          const next = new Set(prev);
          if (nextSaved) next.delete(card.id);
          else next.add(card.id);
          return next;
        });
      }
    },
    [boot, setBusyId],
  );

  const toggle = useCallback(
    (card: CardDTO) => {
      if (card.id <= 0 || card.is_dummy) return;
      if (!loggedIn) {
        window.location.href = loginUrl;
        return;
      }
      if (busy.has(card.id)) return;
      const nextSaved = !ids.has(card.id);
      setIds((prev) => {
        const next = new Set(prev);
        if (nextSaved) next.add(card.id);
        else next.delete(card.id);
        return next;
      });
      void persist(card, nextSaved);
    },
    [loggedIn, loginUrl, busy, ids, persist],
  );

  const kit = useMemo<WantToReadKitValue>(
    () => ({
      active: true,
      isSaved: (id) => ids.has(id),
      isBusy: (id) => busy.has(id),
      toggle,
    }),
    [ids, busy, toggle],
  );

  return <WantToReadKitProvider value={kit}>{children}</WantToReadKitProvider>;
}

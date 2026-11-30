import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { postRegistryAction } from "../../../lib/registryAjax";
import type { CardDTO } from "../../../types/card";
import type { CollectionsWantToRead } from "../../../types/collections";
import {
  WantToReadKitProvider,
  type WantToReadKitValue,
} from "../../../shared/h3/wantToReadKit";

type StatusBody = {
  success?: boolean;
  data?: { status?: string; want_to_read_count?: number };
};

export type WantToReadShelfState = {
  loggedIn: boolean;
  items: CardDTO[];
  count: number;
  viewAllUrl: string;
  liveMsg: string;
  remove: (card: CardDTO) => void;
};

type HostValue = {
  kit: WantToReadKitValue;
  shelf: WantToReadShelfState;
};

const HostCtx = createContext<HostValue | null>(null);

export function useWantToReadShelfState(): WantToReadShelfState | null {
  return useContext(HostCtx)?.shelf ?? null;
}

function seedIds(initial: CollectionsWantToRead | null | undefined): Set<number> {
  if (!initial) return new Set();
  const fromIds = (initial.ids ?? []).filter((id) => id > 0);
  if (fromIds.length) return new Set(fromIds);
  return new Set((initial.items ?? []).map((c) => c.id).filter((id) => id > 0));
}

/**
 * Owns Want to Read membership for Collections covers + the shelf.
 * +/check pins and × remove share one optimistic set.
 */
export function CollectionsWantToReadProvider({
  initial,
  children,
}: {
  initial: CollectionsWantToRead | null | undefined;
  children: ReactNode;
}) {
  const boot = getWpCollectionsBootstrap();
  const loggedIn = Boolean(boot.loggedIn);
  const loginUrl = boot.loginUrl || "/wp-login.php";
  const viewAllUrl =
    initial?.view_all_url ||
    `${(boot.libraryUrl || "/library/").replace(/\?.*$/, "").replace(/\/?$/, "/")}?shelf=want_to_read`;

  const [ids, setIds] = useState(() => seedIds(initial));
  const [items, setItems] = useState<CardDTO[]>(() => (initial?.items ?? []).slice());
  const [count, setCount] = useState(() => Math.max(0, initial?.count ?? 0));
  const [busy, setBusy] = useState<Set<number>>(() => new Set());
  const [liveMsg, setLiveMsg] = useState("");

  const setBusyId = useCallback((id: number, on: boolean) => {
    setBusy((prev) => {
      const next = new Set(prev);
      if (on) next.add(id);
      else next.delete(id);
      return next;
    });
  }, []);

  const applyLocal = useCallback((card: CardDTO, saved: boolean) => {
    setIds((prev) => {
      const next = new Set(prev);
      if (saved) next.add(card.id);
      else next.delete(card.id);
      return next;
    });
    setItems((prev) => {
      if (saved) {
        if (prev.some((c) => c.id === card.id)) return prev;
        return [card, ...prev];
      }
      return prev.filter((c) => c.id !== card.id);
    });
    setCount((prev) => Math.max(0, saved ? prev + 1 : prev - 1));
  }, []);

  const persist = useCallback(
    async (card: CardDTO, nextSaved: boolean) => {
      setBusyId(card.id, true);
      setLiveMsg("");
      const { ok } = await postRegistryAction<StatusBody>(
        "hw_set_reader_status",
        { story_id: card.id, status: nextSaved ? "want_to_read" : "none" },
        {
          ajaxUrl: boot.ajaxUrl,
          nonce: boot.nonce,
          restUrl: boot.restUrl,
          restNonce: boot.restNonce,
        },
      );
      setBusyId(card.id, false);
      if (!ok) {
        applyLocal(card, !nextSaved);
        setLiveMsg(nextSaved ? "Couldn't save" : "Couldn't remove");
      }
    },
    [boot, applyLocal, setBusyId],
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
      applyLocal(card, nextSaved);
      void persist(card, nextSaved);
    },
    [loggedIn, loginUrl, busy, ids, applyLocal, persist],
  );

  const remove = useCallback(
    (card: CardDTO) => {
      if (!loggedIn || card.id <= 0 || busy.has(card.id)) return;
      if (!ids.has(card.id)) return;
      applyLocal(card, false);
      void persist(card, false);
    },
    [loggedIn, busy, ids, applyLocal, persist],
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

  const shelf = useMemo<WantToReadShelfState>(
    () => ({
      loggedIn,
      items,
      count,
      viewAllUrl,
      liveMsg,
      remove,
    }),
    [loggedIn, items, count, viewAllUrl, liveMsg, remove],
  );

  const host = useMemo(() => ({ kit, shelf }), [kit, shelf]);

  return (
    <HostCtx.Provider value={host}>
      <WantToReadKitProvider value={kit}>{children}</WantToReadKitProvider>
    </HostCtx.Provider>
  );
}

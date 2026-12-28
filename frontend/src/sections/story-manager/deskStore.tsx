import { useEffect, useLayoutEffect, useMemo, useReducer, useRef, useState, type ReactNode } from "react";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { bindDesk, createDeskApi } from "./deskActions";
import { DeskContext } from "./deskContext";
import { deskReducer, initDeskState } from "./deskState";
import { deskShellExit, paneKey, readPanes, writeDeskLocation } from "./deskUrl";
import type { StoryManagerPayload } from "./types";

const PHONE_QUERY = "(max-width: 767px), (max-width: 960px) and (max-height: 500px)";

function usePhone() {
  const [phone, setPhone] = useState(() => typeof window !== "undefined" && window.matchMedia(PHONE_QUERY).matches);
  useEffect(() => {
    const query = window.matchMedia(PHONE_QUERY);
    const sync = () => setPhone(query.matches);
    query.addEventListener("change", sync);
    return () => query.removeEventListener("change", sync);
  }, []);
  return phone;
}

export function DeskProvider({
  boot,
  initial,
  children,
}: {
  boot: StoryManagerBoot;
  initial: StoryManagerPayload;
  children: ReactNode;
}) {
  const phone = usePhone();
  const embedded = (boot.shell || "embedded") !== "focus";
  const [state, dispatch] = useReducer(
    deskReducer,
    { initial, phone, embedded },
    (seed) => initDeskState(seed.initial, seed.phone, seed.embedded),
  );
  const wasPhone = useRef(phone);
  const landed = useRef(false);

  useLayoutEffect(() => {
    bindDesk({ state, boot, phone });
    return () => bindDesk(null);
  }, [state, boot, phone]);

  const api = useMemo(() => createDeskApi({ dispatch }), [dispatch]);

  useEffect(() => {
    if (!state.notice) return;
    const timer = window.setTimeout(() => dispatch({ type: "patch", patch: { notice: "" } }), 6000);
    return () => window.clearTimeout(timer);
  }, [state.notice]);

  useLayoutEffect(() => {
    if (typeof window === "undefined") return;
    const focusUrl = boot.focusUrl || state.payload.exits?.focus || "";
    const manageUrl = boot.manageUrl || state.payload.exits?.manage || "";
    const exit = deskShellExit({
      shell: boot.shell || "embedded",
      focusEnabled: boot.focusEnabled !== false,
      focusUrl,
      manageUrl,
      mode: state.mode,
      chapterId: state.chapterId,
      entryId: state.entityId,
      utility: state.utility,
    });
    if (exit) {
      window.location.replace(exit);
      return;
    }
    const utility = state.utility === "details" || state.utility === "import" ? state.utility : null;
    const qs = writeDeskLocation(window.location.search, {
      mode: state.mode,
      chapterId: state.chapterId,
      entryId: state.entityId,
      utility,
    });
    const next = `${window.location.pathname}?${qs}${window.location.hash}`;
    const current = `${window.location.pathname}${window.location.search}${window.location.hash}`;
    if (next !== current) window.history.replaceState(window.history.state, "", next);
  }, [boot, state.mode, state.chapterId, state.entityId, state.utility, state.payload.exits?.focus, state.payload.exits?.manage]);

  useEffect(() => {
    if (phone || embedded || typeof window === "undefined") return;
    const storyId = state.payload.story?.id || 0;
    if (!storyId) return;
    try {
      window.localStorage.setItem(paneKey(storyId), JSON.stringify({
        railCollapsed: state.railCollapsed,
        inspectorCollapsed: state.inspectorCollapsed,
        railWidth: state.railWidth,
        inspectorWidth: state.inspectorWidth,
      }));
    } catch {
      /* private mode keeps the widths for this visit */
    }
  }, [phone, embedded, state.payload.story?.id, state.railCollapsed, state.inspectorCollapsed, state.railWidth, state.inspectorWidth]);

  useEffect(() => {
    if (phone && !wasPhone.current) dispatch({ type: "patch", patch: { railCollapsed: true, inspectorCollapsed: true } });
    if (!phone && wasPhone.current) {
      const stored = readPanes(state.payload.story?.id || 0, false, embedded);
      dispatch({
        type: "patch",
        patch: { railCollapsed: stored.railCollapsed, inspectorCollapsed: stored.inspectorCollapsed },
      });
    }
    wasPhone.current = phone;
  }, [phone, embedded, state.payload.story?.id]);

  useEffect(() => {
    if (landed.current) return;
    landed.current = true;
    void api.openInitialChapter().catch(api.fail);
  }, [api]);

  const contextValue = useMemo(
    () => ({ ...state, ...api, phone, boot }),
    [state, api, phone, boot],
  );

  return (
    <DeskContext.Provider value={contextValue}>
      {children}
    </DeskContext.Provider>
  );
}

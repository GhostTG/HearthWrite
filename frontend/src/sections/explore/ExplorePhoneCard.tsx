import { useEffect, useId, useRef, useState } from "react";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";
import { postRegistryAction } from "../../lib/registryAjax";
import type { ExploreItem } from "../../types/explore";
import "./explore-phone-card.css";

export type ReaderListRow = {
  id: string;
  label: string;
  active: boolean;
  count: number;
};

type WpEnvelope<T> = {
  success?: boolean;
  data?: T;
};

type ListsPayload = {
  lists?: ReaderListRow[];
};

type TogglePayload = {
  active?: boolean;
  list?: { id?: string; label?: string };
  count?: number;
};

type ExplorePhoneCardProps = {
  item: ExploreItem;
  menuOpen: boolean;
  onOpenMenu: () => void;
  onCloseMenu: () => void;
  onActivate: (item: ExploreItem, origin: DOMRect) => void;
  boot: WpExploreBootstrap;
  /** When set, the menu uses these lists and does not call the network. */
  seedLists?: ReaderListRow[];
  wantToRead?: boolean;
  onToggleWantToRead?: (item: ExploreItem) => void;
  onToast?: (message: string, tone?: "ok" | "err") => void;
};

function readEnvelope<T>(payload: WpEnvelope<T> | null): T | null {
  if (!payload || payload.success !== true || payload.data == null) return null;
  return payload.data;
}

function chipList(item: ExploreItem): { key: string; label: string; kind: "genre" | "tag" }[] {
  const genres = (item.card.genres?.length ? item.card.genres : item.card.genre ? [item.card.genre] : [])
    .map((label) => label.trim())
    .filter(Boolean);
  const tags = (item.card.tags ?? []).map((label) => label.trim()).filter(Boolean);
  const seen = new Set<string>();
  const chips: { key: string; label: string; kind: "genre" | "tag" }[] = [];
  for (const label of genres) {
    const key = label.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    chips.push({ key: `g-${key}`, label, kind: "genre" });
  }
  for (const label of tags) {
    const key = label.toLowerCase();
    if (seen.has(`t-${key}`)) continue;
    seen.add(`t-${key}`);
    chips.push({ key: `t-${key}`, label, kind: "tag" });
  }
  return chips.slice(0, 6);
}

export function ExplorePhoneCard({
  item,
  menuOpen,
  onOpenMenu,
  onCloseMenu,
  onActivate,
  boot,
  seedLists,
  wantToRead = false,
  onToggleWantToRead,
  onToast,
}: ExplorePhoneCardProps) {
  const menuId = useId();
  const wrapRef = useRef<HTMLDivElement>(null);
  const [lists, setLists] = useState<ReaderListRow[] | null>(seedLists ?? null);
  const [listsStatus, setListsStatus] = useState<"idle" | "loading" | "ready" | "error">(
    seedLists ? "ready" : "idle",
  );
  const [busyId, setBusyId] = useState<string | null>(null);
  const [flipUp, setFlipUp] = useState(false);
  const story = item.card;
  const chips = chipList(item);
  const rating = story.rating > 0 ? story.rating.toFixed(1) : "";
  const recommend = Math.round(story.recommend_percent ?? 0);
  const canList = item.id > 0 && !story.is_dummy;

  useEffect(() => {
    if (!menuOpen) return undefined;
    const onPointer = (event: MouseEvent) => {
      if (!wrapRef.current?.contains(event.target as Node)) onCloseMenu();
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onCloseMenu();
    };
    document.addEventListener("mousedown", onPointer);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onPointer);
      document.removeEventListener("keydown", onKey);
    };
  }, [menuOpen, onCloseMenu]);

  useEffect(() => {
    if (!menuOpen || !canList || seedLists) return undefined;
    const btn = wrapRef.current?.querySelector("button");
    if (btn) {
      const rect = btn.getBoundingClientRect();
      setFlipUp(window.innerHeight - rect.bottom < 250);
    }
    let cancelled = false;
    setListsStatus("loading");
    void postRegistryAction<WpEnvelope<ListsPayload>>(
      "hw_get_custom_lists",
      { story_id: item.id },
      boot,
    )
      .then(({ ok, data }) => {
        if (cancelled) return;
        const rows = readEnvelope(data)?.lists;
        if (!ok || !rows) {
          setListsStatus("error");
          return;
        }
        setLists(
          rows.map((row) => ({
            id: String(row.id),
            label: String(row.label || "List"),
            active: Boolean(row.active),
            count: Number(row.count) || 0,
          })),
        );
        setListsStatus("ready");
      })
      .catch(() => {
        if (!cancelled) setListsStatus("error");
      });
    return () => {
      cancelled = true;
    };
  }, [boot, canList, item.id, menuOpen, seedLists]);

  const toggleList = async (list: ReaderListRow) => {
    if (!canList || busyId) return;
    setBusyId(list.id);
    try {
      if (seedLists) {
        setLists((prev) =>
          (prev ?? []).map((row) =>
            row.id === list.id
              ? {
                  ...row,
                  active: !row.active,
                  count: Math.max(0, row.count + (row.active ? -1 : 1)),
                }
              : row,
          ),
        );
        onToast?.(
          list.active ? `Removed from ${list.label}` : `Added to ${list.label}`,
          "ok",
        );
        return;
      }
      const { ok, data } = await postRegistryAction<WpEnvelope<TogglePayload>>(
        "hw_toggle_custom_list_story",
        { story_id: item.id, list_id: list.id },
        boot,
      );
      const result = readEnvelope(data);
      if (!ok || !result) {
        onToast?.("Couldn’t update that list. Try again.", "err");
        return;
      }
      const active = Boolean(result.active);
      setLists((prev) =>
        (prev ?? []).map((row) =>
          row.id === list.id
            ? { ...row, active, count: Number(result.count ?? row.count) || 0 }
            : row,
        ),
      );
      onToast?.(
        active ? `Added to ${list.label}` : `Removed from ${list.label}`,
        "ok",
      );
    } catch (err) {
      console.error(err);
      onToast?.("Couldn’t update that list. Try again.", "err");
    } finally {
      setBusyId(null);
    }
  };

  return (
    <article className={`hw-explore-phone-card${menuOpen ? " is-menu-open" : ""}`}>
      <a
        className="hw-explore-phone-card__link"
        href={story.url || "#"}
        onClick={(event) => {
          if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
            return;
          }
          event.preventDefault();
          onActivate(item, event.currentTarget.getBoundingClientRect());
        }}
      >
        <span
          className="hw-explore-phone-card__cover"
          style={story.cover ? { backgroundImage: `url("${story.cover}")` } : undefined}
          aria-hidden="true"
        />
        <span className="hw-explore-phone-card__copy">
          {item.rank > 0 ? <span className="hw-explore-phone-card__rank">{item.rank}</span> : null}
          <span className="hw-explore-phone-card__title">{story.title}</span>
          <span className="hw-explore-phone-card__meta">
            {story.author}
            {story.genre ? ` · ${story.genre}` : ""}
          </span>
          {chips.length ? (
            <span className="hw-explore-phone-card__chips" aria-label="Genres and tags">
              {chips.map((chip) => (
                <span
                  key={chip.key}
                  className={`hw-explore-phone-card__chip hw-explore-phone-card__chip--${chip.kind}`}
                >
                  {chip.label}
                </span>
              ))}
            </span>
          ) : null}
          {rating || recommend > 0 ? (
            <span className="hw-explore-phone-card__stats">
              {rating ? <span>★ {rating}</span> : null}
              {recommend > 0 ? <span>{recommend}% recommend</span> : null}
            </span>
          ) : null}
        </span>
      </a>
      <div className="hw-explore-phone-card__menu-wrap" ref={wrapRef}>
        <button
          type="button"
          className="hw-explore-phone-card__kebab"
          aria-label={`Add ${story.title} to a list`}
          aria-haspopup="menu"
          aria-expanded={menuOpen}
          aria-controls={menuId}
          onClick={(event) => {
            event.preventDefault();
            event.stopPropagation();
            if (menuOpen) onCloseMenu();
            else onOpenMenu();
          }}
        >
          <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
            <circle cx="12" cy="5" r="1.6" fill="currentColor" />
            <circle cx="12" cy="12" r="1.6" fill="currentColor" />
            <circle cx="12" cy="19" r="1.6" fill="currentColor" />
          </svg>
        </button>
        {menuOpen ? (
          <div
            id={menuId}
            className={`hw-explore-phone-card__menu${flipUp ? " is-up" : ""}`}
            role="menu"
            aria-label={`Lists for ${story.title}`}
          >
            {onToggleWantToRead && canList ? (
              <button
                type="button"
                role="menuitemcheckbox"
                aria-checked={wantToRead}
                className={`hw-explore-phone-card__menu-item${wantToRead ? " is-active" : ""}`}
                onClick={() => onToggleWantToRead(item)}
              >
                {wantToRead ? "Remove from Want to Read" : "Want to Read"}
              </button>
            ) : null}
            <p className="hw-explore-phone-card__menu-label">Add to list</p>
            {!canList ? (
              <p className="hw-explore-phone-card__menu-note">Lists are for published stories.</p>
            ) : null}
            {canList && listsStatus === "loading" ? (
              <p className="hw-explore-phone-card__menu-note">Loading your lists…</p>
            ) : null}
            {canList && listsStatus === "error" ? (
              <p className="hw-explore-phone-card__menu-note">Couldn’t load your lists.</p>
            ) : null}
            {canList && listsStatus === "ready" && (lists?.length ?? 0) === 0 ? (
              <p className="hw-explore-phone-card__menu-note">
                No lists yet. Create one from a story page, then add from here.
              </p>
            ) : null}
            {canList && listsStatus === "ready"
              ? (lists ?? []).map((list) => (
                  <button
                    key={list.id}
                    type="button"
                    role="menuitemcheckbox"
                    aria-checked={list.active}
                    className={`hw-explore-phone-card__menu-item${list.active ? " is-active" : ""}`}
                    disabled={busyId === list.id}
                    onClick={() => void toggleList(list)}
                  >
                    <span className="hw-explore-phone-card__menu-check" aria-hidden="true">
                      {list.active ? "✓" : ""}
                    </span>
                    <span className="hw-explore-phone-card__menu-name">{list.label}</span>
                    <span className="hw-explore-phone-card__menu-count">{list.count}</span>
                  </button>
                ))
              : null}
          </div>
        ) : null}
      </div>
    </article>
  );
}

import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent as ReactKeyboardEvent, type ReactNode, type UIEvent } from "react";
import { createPortal } from "react-dom";
import { genreBucketFromSlug } from "../../../components/GenreIcon";
import { GenreStageArt } from "../../../components/GenreStageArt";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import { buildExploreStoriesParams } from "../../../islands/explore/fetchExplore";
import { usePhone } from "../../../phone";
import type {
  ExploreFiltersSchema,
  ExploreLane,
  ExploreLengthPreset,
  ExploreQueryState,
  ExploreTerm,
} from "../../../types/explore";
import {
  LANGUAGE_OPTIONS,
  LENGTH_OPTIONS,
  MATURITY_OPTIONS,
  PACE_OPTIONS,
  UPDATED_OPTIONS,
  compactWords,
  contentSettingsNote,
} from "./exploreRoomLabels";

type Props = {
  open: boolean;
  boot: WpExploreBootstrap;
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  lanes: ExploreLane[];
  sortLabels: Record<string, string>;
  countFilters: (q: ExploreQueryState) => number;
  onChange: (next: ExploreQueryState) => void;
  onClose: () => void;
  onApply: () => void;
  onReset: () => void;
};

type SectionKey = "genre" | "tags" | "story" | "status" | "length" | "rating" | "pace" | "content" | "sort";

const SECTIONS: Array<{ key: SectionKey; label: string }> = [
  { key: "genre", label: "Genre" },
  { key: "tags", label: "Tags" },
  { key: "story", label: "Story type" },
  { key: "status", label: "Status" },
  { key: "length", label: "Length" },
  { key: "rating", label: "Rating" },
  { key: "pace", label: "Update frequency" },
  { key: "content", label: "Content & language" },
  { key: "sort", label: "Sort" },
];

const GROUP_PREVIEW = 14;
const WORDS_MAX = 500000;
const WORDS_STEP = 5000;
/* Content flags live in "Leave out" under Content & language. */
const LEAVE_OUT_CAT = "content_flag";

const toggle = (list: string[] | undefined, value: string) =>
  (list ?? []).includes(value) ? (list ?? []).filter((v) => v !== value) : [...(list ?? []), value];

function Seg<T extends string>({
  value,
  options,
  onChange,
  label,
}: {
  value: T;
  options: Array<{ key: T; label: string }>;
  onChange: (v: T) => void;
  label: string;
}) {
  return (
    <span className="hw-exr__segwrap">
      <span className="hw-exr__segl">{label}</span>
      <span className="hw-exr__seg" role="group" aria-label={label}>
        {options.map((o) => (
          <button
            key={o.key}
            type="button"
            className={value === o.key ? "is-on" : ""}
            aria-pressed={value === o.key}
            onClick={() => onChange(o.key)}
          >
            {o.label}
          </button>
        ))}
      </span>
    </span>
  );
}

function Star({ on, half = false, size = 15 }: { on: boolean; half?: boolean; size?: number }) {
  const d = "M6 .6l1.6 3.5 3.8.4-2.9 2.6.8 3.8L6 9 2.7 10.9l.8-3.8L.6 4.5l3.8-.4Z";
  return (
    <svg width={size} height={size} viewBox="0 0 12 12" aria-hidden="true">
      {half ? (
        <path d={d} fill="var(--hw-room-glow)" style={{ clipPath: "inset(0 50% 0 0)" }} />
      ) : null}
      <path d={d} fill={on ? "var(--hw-room-glow)" : "none"} stroke="var(--hw-room-glow)" strokeWidth=".8" />
    </svg>
  );
}

/** One-thumb Room slider: a native range input (arrow keys, Home/End, touch) on the
    shared track, with an accent fill, stop labels and aria-valuetext. */
function RoomSlider({
  label,
  min,
  max,
  step,
  value,
  valueText,
  ticks,
  tickAt,
  activeTick,
  onChange,
}: {
  label: string;
  min: number;
  max: number;
  step: number;
  value: number;
  valueText: string;
  ticks: string[];
  tickAt?: (i: number) => number;
  activeTick: number;
  onChange: (value: number) => void;
}) {
  const f = max > min ? (value - min) / (max - min) : 0;
  const at = (x: number) => `calc(9px + (100% - 18px) * ${x.toFixed(4)})`;
  return (
    <div className="hw-exr__slider">
      <div className="hw-exr__range hw-exr__range--one">
        <span className="hw-exr__rtr" />
        <span className="hw-exr__rfl" style={{ left: 0, width: at(f) }} />
        <input
          type="range"
          min={min}
          max={max}
          step={step}
          value={value}
          aria-label={label}
          aria-valuetext={valueText}
          onChange={(event) => onChange(Number(event.target.value))}
        />
      </div>
      <div className="hw-exr__ticks" aria-hidden="true">
        {ticks.map((t, i) => (
          <span
            key={t}
            className={i === activeTick ? "is-on" : undefined}
            style={{ left: at(tickAt ? tickAt(i) : ticks.length > 1 ? i / (ticks.length - 1) : 0) }}
          >
            {t}
          </span>
        ))}
      </div>
    </div>
  );
}

function TagChip({
  name,
  state,
  onClick,
  removable = false,
  disabled = false,
  title,
}: {
  name: string;
  state: "" | "in" | "out";
  onClick: () => void;
  removable?: boolean;
  disabled?: boolean;
  title?: string;
}) {
  return (
    <button
      type="button"
      className={`hw-room-chip hw-exr__fchip${state === "in" ? " is-on" : state === "out" ? " is-ex" : ""}`}
      aria-pressed={state === "in" ? true : state === "out" ? "mixed" : false}
      disabled={disabled}
      title={title}
      onClick={onClick}
    >
      {state === "in" ? <span className="hw-exr__mk">✓</span> : null}
      {state === "out" ? <span className="hw-exr__mk">−</span> : null}
      <span className="hw-exr__t">{name}</span>
      {removable ? <span className="hw-exr__x" aria-hidden="true">✕</span> : null}
    </button>
  );
}

function highlight(name: string, typed: string) {
  const i = name.toLowerCase().indexOf(typed.toLowerCase());
  if (!typed || i < 0) return name;
  return (
    <>
      {name.slice(0, i)}
      <mark>{name.slice(i, i + typed.length)}</mark>
      {name.slice(i + typed.length)}
    </>
  );
}

export function ExploreRoomFilters({
  open,
  boot,
  draft,
  schema,
  lanes,
  sortLabels,
  countFilters,
  onChange,
  onClose,
  onApply,
  onReset,
}: Props) {
  const uid = useId().replace(/[^a-zA-Z0-9]/g, "");
  const phone = usePhone();
  const paneRef = useRef<HTMLDivElement>(null);
  const dialogRef = useRef<HTMLDivElement>(null);
  const [active, setActive] = useState<SectionKey>("genre");
  const [typed, setTyped] = useState("");
  const [kb, setKb] = useState(0);
  const [tab, setTab] = useState("all");
  const [expanded, setExpanded] = useState<Record<string, boolean>>({});
  const [customLen, setCustomLen] = useState(false);
  const [count, setCount] = useState<number | null>(null);

  const blocked = useMemo(() => boot.content?.blocked ?? ["explicit"], [boot.content]);
  const settingsUrl = boot.content?.settingsUrl ?? "";

  const tagCats = useMemo(() => {
    const cats = schema?.tag_categories ?? {};
    const labels = schema?.tag_category_labels ?? {};
    return Object.entries(cats)
      .filter(([, terms]) => terms.length)
      .map(([key, terms]) => ({ key, label: labels[key] || key.replace(/_/g, " "), terms }));
  }, [schema]);
  const browseCats = tagCats.filter((c) => c.key !== LEAVE_OUT_CAT);
  const leaveOut = tagCats.find((c) => c.key === LEAVE_OUT_CAT);
  const totalTags = tagCats.reduce((n, c) => n + c.terms.length, 0);

  const allTags = useMemo(
    () => tagCats.flatMap((c) => c.terms.map((t) => ({ ...t, cat: c.key, catLabel: c.label }))),
    [tagCats],
  );
  const matches = useMemo(() => {
    const q = typed.trim().toLowerCase();
    if (!q) return [];
    const starts = allTags.filter((t) => t.name.toLowerCase().startsWith(q));
    const rest = allTags.filter((t) => !t.name.toLowerCase().startsWith(q) && t.name.toLowerCase().includes(q));
    return [...starts, ...rest];
  }, [allTags, typed]);

  const tagState = (cat: string, slug: string): "" | "in" | "out" => {
    if ((draft.tags[cat] ?? []).includes(slug)) return "in";
    if ((draft.excludedTags[cat] ?? []).includes(slug)) return "out";
    return "";
  };
  const setTag = (cat: string, slug: string, next: "" | "in" | "out") => {
    const inc = (draft.tags[cat] ?? []).filter((s) => s !== slug);
    const exc = (draft.excludedTags[cat] ?? []).filter((s) => s !== slug);
    if (next === "in") inc.push(slug);
    if (next === "out") exc.push(slug);
    onChange({ ...draft, tags: { ...draft.tags, [cat]: inc }, excludedTags: { ...draft.excludedTags, [cat]: exc } });
  };
  const cycleTag = (cat: string, slug: string) => {
    const st = tagState(cat, slug);
    setTag(cat, slug, st === "" ? "in" : st === "in" ? "out" : "");
  };

  const genreState = (slug: string): "" | "in" | "out" =>
    draft.genres.includes(slug) ? "in" : draft.excludedGenres.includes(slug) ? "out" : "";
  const cycleGenre = (slug: string) => {
    const st = genreState(slug);
    const genres = draft.genres.filter((s) => s !== slug);
    const excludedGenres = draft.excludedGenres.filter((s) => s !== slug);
    if (st === "") genres.push(slug);
    if (st === "in") excludedGenres.push(slug);
    onChange({ ...draft, genres, excludedGenres });
  };

  /* Live "Show N stories": one tiny request (1 row) per pause in changes. */
  useEffect(() => {
    if (!open || !boot.restStories) return undefined;
    let cancelled = false;
    const handle = window.setTimeout(() => {
      const params = buildExploreStoriesParams({ ...draft, page: 1, perPage: 1 });
      const headers: Record<string, string> = { Accept: "application/json" };
      if (boot.restNonce) headers["X-WP-Nonce"] = boot.restNonce;
      fetch(`${boot.restStories}?${params.toString()}`, { credentials: "include", headers })
        .then((res) => (res.ok ? res.json() : null))
        .then((data: { pagination?: { total?: number } } | null) => {
          if (!cancelled) setCount(typeof data?.pagination?.total === "number" ? data.pagination.total : null);
        })
        .catch(() => {
          if (!cancelled) setCount(null);
        });
    }, 300);
    return () => {
      cancelled = true;
      window.clearTimeout(handle);
    };
  }, [open, draft, boot.restStories, boot.restNonce]);

  const closeRef = useRef(onClose);
  useEffect(() => {
    closeRef.current = onClose;
  }, [onClose]);

  useEffect(() => {
    if (!open) return undefined;
    const prev = document.documentElement.style.overflow;
    document.documentElement.style.overflow = "hidden";
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") closeRef.current();
    };
    document.addEventListener("keydown", onKey);
    const focus = window.setTimeout(() => dialogRef.current?.focus(), 0);
    return () => {
      document.documentElement.style.overflow = prev;
      document.removeEventListener("keydown", onKey);
      window.clearTimeout(focus);
    };
  }, [open]);

  /* A click in the index wins over the scroll spy until the smooth scroll settles. */
  const jumpLockRef = useRef(0);

  const onPaneScroll = (event: UIEvent<HTMLDivElement>) => {
    const pane = paneRef.current;
    if (!pane || event.timeStamp < jumpLockRef.current) return;
    const top = pane.getBoundingClientRect().top;
    let current: SectionKey = "genre";
    for (const s of SECTIONS) {
      const el = pane.querySelector<HTMLElement>(`[data-sec="${s.key}"]`);
      if (el && el.getBoundingClientRect().top - top <= 60) current = s.key;
    }
    if (pane.scrollTop + pane.clientHeight >= pane.scrollHeight - 4) current = "sort";
    setActive(current);
  };

  const jump = (key: SectionKey, at: number) => {
    const pane = paneRef.current;
    const el = pane?.querySelector<HTMLElement>(`[data-sec="${key}"]`);
    if (!pane || !el) return;
    jumpLockRef.current = at + 900;
    pane.scrollTo({ top: el.offsetTop - 14, behavior: "smooth" });
    setActive(key);
  };

  /* The tag dropdown hangs below its field; on short screens (1440x900) its footer
     fell under the pane's bottom edge. Scroll the pane just enough to show it all. */
  const hasMatches = matches.length > 0;
  useEffect(() => {
    if (!hasMatches) return;
    const pane = paneRef.current;
    const ta = pane?.querySelector<HTMLElement>(".hw-exr__ta");
    if (!pane || !ta) return;
    const over = ta.getBoundingClientRect().bottom - pane.getBoundingClientRect().bottom + 12;
    if (over > 0) pane.scrollBy({ top: over });
  }, [hasMatches, typed]);

  const onTypeKey = (event: ReactKeyboardEvent<HTMLInputElement>) => {
    if (event.key === "Escape" && typed) {
      event.stopPropagation();
      event.preventDefault();
      setTyped("");
      return;
    }
    if (!matches.length) return;
    if (event.key === "ArrowDown") {
      event.preventDefault();
      setKb((k) => Math.min(matches.length - 1, Math.min(7, k + 1)));
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      setKb((k) => Math.max(0, k - 1));
    } else if (event.key === "Enter") {
      event.preventDefault();
      const hit = matches[Math.min(kb, matches.length - 1)];
      setTag(hit.cat, hit.slug, event.shiftKey ? "out" : "in");
      setTyped("");
      setKb(0);
    }
  };

  const sectionCount = (key: SectionKey): number => {
    switch (key) {
      case "genre":
        return draft.genres.length + draft.excludedGenres.length;
      case "tags":
        return browseCats.reduce(
          (n, c) => n + (draft.tags[c.key]?.length ?? 0) + (draft.excludedTags[c.key]?.length ?? 0),
          0,
        );
      case "story":
        return draft.storyCategories.length + (draft.shortStory ? 1 : 0);
      case "status":
        return draft.status.length;
      case "length":
        return draft.lengths.length || ((draft.lengthMin ?? 0) > 0 || (draft.lengthMax ?? 0) > 0 ? 1 : 0);
      case "rating":
        return draft.ratingMin > 0 ? 1 : 0;
      case "pace":
        return (draft.updatesMin > 0 ? 1 : 0) + (draft.updatedWithin ? 1 : 0);
      case "content":
        return (
          (draft.contentRatings?.length ?? 0) +
          (draft.languages?.length ?? 0) +
          (draft.excludedTags[LEAVE_OUT_CAT]?.length ?? 0) +
          (draft.tags[LEAVE_OUT_CAT]?.length ?? 0)
        );
      default:
        return 0;
    }
  };

  if (!open || typeof document === "undefined") return null;

  const pinsIn = browseCats.flatMap((c) =>
    (draft.tags[c.key] ?? []).map((slug) => ({ cat: c.key, slug, name: c.terms.find((t) => t.slug === slug)?.name || slug })),
  );
  const pinsOut = browseCats.flatMap((c) =>
    (draft.excludedTags[c.key] ?? []).map((slug) => ({ cat: c.key, slug, name: c.terms.find((t) => t.slug === slug)?.name || slug })),
  );
  const shownCats = tab === "all" ? browseCats : browseCats.filter((c) => c.key === tab);
  const on = countFilters(draft);
  const countText = count === null ? "" : count.toLocaleString();
  const catalogSorts = schema?.catalog_sort_options ?? [];
  const catalogOn = draft.sortBy !== draft.lane && catalogSorts.includes(draft.sortBy);
  const loggedIn = Boolean(boot.loggedIn);
  const lenMin = draft.lengthMin ?? 0;
  const lenMax = draft.lengthMax ?? 0;
  const showCustom = customLen || (!draft.lengths.length && (lenMin > 0 || lenMax > 0));

  const sec = (key: SectionKey, title: string, small: string | null, extra: ReactNode, body: ReactNode) => (
    <section className="hw-exr__fsx" data-sec={key} aria-labelledby={`${uid}-${key}`}>
      <div className="hw-exr__hd">
        <h3 className="hw-exr__tt" id={`${uid}-${key}`}>
          {title}
          {small ? <small>{small}</small> : null}
        </h3>
        {extra}
      </div>
      {body}
    </section>
  );

  const termChips = (terms: ExploreTerm[], selected: string[], onToggle: (slug: string) => void) =>
    terms.map((t) => (
      <TagChip key={t.slug} name={t.name} state={selected.includes(t.slug) ? "in" : ""} onClick={() => onToggle(t.slug)} />
    ));

  const genreSection = sec(
    "genre",
    "Genre",
    "tap once to include, twice to leave it out",
    <Seg
      label="Match"
      value={draft.genreMatchMode}
      options={[
        { key: "any", label: "Any" },
        { key: "all", label: "All" },
      ]}
      onChange={(genreMatchMode) => onChange({ ...draft, genreMatchMode })}
    />,
    <div className="hw-exr__gtiles">
      {(schema?.genre_terms ?? []).map((g) => {
        const st = genreState(g.slug);
        return (
          <button
            key={g.slug}
            type="button"
            className={`hw-exr__gt2${st === "in" ? " is-on" : st === "out" ? " is-out" : ""}`}
            aria-pressed={st === "in" ? true : st === "out" ? "mixed" : false}
            aria-label={`${g.name}${st === "in" ? ", included" : st === "out" ? ", left out" : ""}`}
            onClick={() => cycleGenre(g.slug)}
          >
            <span className="hw-exr__art" aria-hidden="true">
              <GenreStageArt bucket={genreBucketFromSlug(g.slug)} />
            </span>
            {st ? <span className="hw-exr__ck" aria-hidden="true">{st === "in" ? "✓" : "–"}</span> : null}
            <span className="hw-exr__lb">
              <b>{g.name}</b>
            </span>
          </button>
        );
      })}
    </div>,
  );

  const tagsSection = sec(
    "tags",
    "Tags",
    phone ? `${totalTags} tags in ${tagCats.length} groups` : `${totalTags} tags in ${tagCats.length} groups · each one can be in or out`,
    <Seg
      label="Match"
      value={draft.tagMatchMode}
      options={[
        { key: "any", label: "Any" },
        { key: "all", label: "All" },
      ]}
      onChange={(tagMatchMode) => onChange({ ...draft, tagMatchMode })}
    />,
    <>
      <div className="hw-exr__pin">
        <span className="hw-exr__lab">Your tags</span>
        {pinsIn.length || pinsOut.length ? null : <span className="hw-exr__note hw-exr__note--inline">none yet. Tap a tag below, or search.</span>}
        {pinsIn.map((p) => (
          <TagChip key={`i-${p.cat}-${p.slug}`} name={p.name} state="in" removable onClick={() => setTag(p.cat, p.slug, "")} />
        ))}
        {pinsIn.length && pinsOut.length ? <span className="hw-exr__gap" aria-hidden="true" /> : null}
        {pinsOut.map((p) => (
          <TagChip key={`o-${p.cat}-${p.slug}`} name={p.name} state="out" removable onClick={() => setTag(p.cat, p.slug, "")} />
        ))}
        {(pinsIn.length || pinsOut.length) && !phone ? (
          <>
            <span className="hw-exr__sp" />
            <button
              type="button"
              className="hw-exr__viewall hw-exr__small"
              onClick={() => {
                const tags = { ...draft.tags };
                const excludedTags = { ...draft.excludedTags };
                for (const c of browseCats) {
                  delete tags[c.key];
                  delete excludedTags[c.key];
                }
                onChange({ ...draft, tags, excludedTags });
              }}
            >
              Clear tags
            </button>
          </>
        ) : null}
      </div>
      <div className="hw-exr__tsearch">
        <label className="hw-exr__sf">
          <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
            <circle cx="6.8" cy="6.8" r="4.4" fill="none" stroke="currentColor" strokeWidth="1.4" />
            <path d="M10.2 10.2 14 14" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
          </svg>
          <input
            type="text"
            value={typed}
            placeholder={`Search ${totalTags} tags…`}
            aria-label="Search tags"
            aria-autocomplete="list"
            aria-controls={`${uid}-ta`}
            onChange={(event) => {
              setTyped(event.target.value);
              setKb(0);
            }}
            onKeyDown={onTypeKey}
          />
          {!phone ? <span className="hw-exr__k">Esc to clear</span> : null}
        </label>
        {matches.length ? (
          <div className="hw-exr__ta" id={`${uid}-ta`} role="listbox" aria-label="Matching tags">
            {matches.slice(0, phone ? 5 : 8).map((m, i) => {
              const st = tagState(m.cat, m.slug);
              return (
                <div key={`${m.cat}-${m.slug}`} className={`hw-exr__tarow${i === kb ? " is-kb" : ""}`} role="option" aria-selected={i === kb}>
                  <span className="hw-exr__tanm">{highlight(m.name, typed.trim())}</span>
                  <span className="hw-exr__tagrp">{m.catLabel}</span>
                  <span className="hw-exr__taacts">
                    <button
                      type="button"
                      className={st === "in" ? "is-on" : ""}
                      onClick={() => {
                        setTag(m.cat, m.slug, st === "in" ? "" : "in");
                        setTyped("");
                      }}
                    >
                      + In
                    </button>
                    <button
                      type="button"
                      className={st === "out" ? "is-out" : ""}
                      onClick={() => {
                        setTag(m.cat, m.slug, st === "out" ? "" : "out");
                        setTyped("");
                      }}
                    >
                      − Out
                    </button>
                  </span>
                </div>
              );
            })}
            <div className="hw-exr__tf">
              <span>{`${matches.length} ${matches.length === 1 ? "match" : "matches"}${phone ? "" : ` across ${totalTags} tags`}`}</span>
              {phone ? (
                <span>Tap In or Out</span>
              ) : (
                <span>
                  <kbd>↑</kbd> <kbd>↓</kbd> move · <kbd>Enter</kbd> include · <kbd>⇧ Enter</kbd> leave out
                </span>
              )}
            </div>
          </div>
        ) : typed.trim() ? (
          <p className="hw-exr__note">No tag matches “{typed.trim()}”.</p>
        ) : null}
      </div>
      <div className="hw-exr__gtabs" role="tablist" aria-label="Tag groups">
        <button type="button" role="tab" aria-selected={tab === "all"} className={`hw-exr__wchip${tab === "all" ? " is-on" : ""}`} onClick={() => setTab("all")}>
          All<b>{browseCats.reduce((n, c) => n + c.terms.length, 0)}</b>
        </button>
        {browseCats.map((c) => (
          <button
            key={c.key}
            type="button"
            role="tab"
            aria-selected={tab === c.key}
            className={`hw-exr__wchip${tab === c.key ? " is-on" : ""}`}
            onClick={() => setTab(c.key)}
          >
            {c.label}
            <b>{c.terms.length}</b>
          </button>
        ))}
      </div>
      {shownCats.map((c) => {
        const groupOpen = tab !== "all" || expanded[c.key];
        const list = groupOpen ? c.terms : c.terms.slice(0, phone ? 8 : GROUP_PREVIEW);
        return (
          <div key={c.key} className="hw-exr__tg">
            <div className="hw-exr__gh">
              <span className="hw-exr__kick">{c.label}</span>
              <span className="hw-exr__k2">{`${c.terms.length} tags`}</span>
            </div>
            <div className="hw-exr__cw">
              {list.map((t) => (
                <TagChip key={t.slug} name={t.name} state={tagState(c.key, t.slug)} onClick={() => cycleTag(c.key, t.slug)} />
              ))}
              {c.terms.length > list.length ? (
                <button type="button" className="hw-exr__more" onClick={() => setExpanded((e) => ({ ...e, [c.key]: true }))}>
                  {`All ${c.terms.length} →`}
                </button>
              ) : null}
            </div>
          </div>
        );
      })}
    </>,
  );

  const storySection = (
    <section className="hw-exr__fsx" data-sec="story">
      <div className="hw-exr__two">
        <div>
          <div className="hw-exr__hd">
            <h3 className="hw-exr__tt">Story type</h3>
          </div>
          <div className="hw-exr__cw">
            {termChips(schema?.story_category_terms ?? [], draft.storyCategories, (slug) =>
              onChange({ ...draft, storyCategories: toggle(draft.storyCategories, slug) }),
            )}
          </div>
          <button
            type="button"
            className={`hw-exr__tog${draft.shortStory ? " is-on" : ""}`}
            role="switch"
            aria-checked={draft.shortStory}
            onClick={() => onChange({ ...draft, shortStory: !draft.shortStory })}
          >
            <i aria-hidden="true" />
            Short stories only
          </button>
        </div>
        <div data-sec="status">
          <div className="hw-exr__hd">
            <h3 className="hw-exr__tt">Status</h3>
          </div>
          <div className="hw-exr__cw">
            {termChips(schema?.status_terms ?? [], draft.status, (slug) => onChange({ ...draft, status: toggle(draft.status, slug) }))}
          </div>
        </div>
      </div>
    </section>
  );

  const pct = (n: number) => `${Math.min(100, Math.max(0, (n / WORDS_MAX) * 100))}%`;
  const loShown = lenMin;
  const hiShown = lenMax > 0 ? lenMax : WORDS_MAX;
  const lengthSection = sec(
    "length",
    "Length",
    "by words, or set your own range",
    null,
    <>
      <div className="hw-exr__cw">
        {LENGTH_OPTIONS.map((o) => (
          <TagChip
            key={o.key}
            name={o.label}
            state={draft.lengths.includes(o.key) ? "in" : ""}
            onClick={() => {
              setCustomLen(false);
              const lengths = draft.lengths.includes(o.key)
                ? draft.lengths.filter((l) => l !== o.key)
                : ([...draft.lengths, o.key] as ExploreLengthPreset[]);
              onChange({ ...draft, lengths, lengthMin: 0, lengthMax: 0 });
            }}
          />
        ))}
        <span className="hw-exr__segl hw-exr__or">or</span>
        <button
          type="button"
          className={`hw-room-chip hw-exr__fchip${showCustom ? " is-on" : ""}`}
          aria-pressed={showCustom}
          onClick={() => {
            const next = !showCustom;
            setCustomLen(next);
            onChange(next ? { ...draft, lengths: [] } : { ...draft, lengthMin: 0, lengthMax: 0 });
          }}
        >
          Custom range
        </button>
      </div>
      {showCustom ? (
        <div className="hw-exr__lenrange">
          <div className="hw-exr__rlab">
            <span>Words</span>
            <b>{`${compactWords(loShown)} — ${lenMax > 0 ? compactWords(lenMax) : "any"}`}</b>
          </div>
          <div className="hw-exr__range">
            <span className="hw-exr__rtr" />
            <span className="hw-exr__rfl" style={{ left: pct(loShown), right: `calc(100% - ${pct(hiShown)})` }} />
            <input
              type="range"
              min={0}
              max={WORDS_MAX}
              step={WORDS_STEP}
              value={loShown}
              aria-label="Fewest words"
              onChange={(event) => {
                const v = Math.min(Number(event.target.value), hiShown - WORDS_STEP);
                onChange({ ...draft, lengths: [], lengthMin: Math.max(0, v) });
              }}
            />
            <input
              type="range"
              min={0}
              max={WORDS_MAX}
              step={WORDS_STEP}
              value={hiShown}
              aria-label="Most words"
              onChange={(event) => {
                const v = Math.max(Number(event.target.value), loShown + WORDS_STEP);
                onChange({ ...draft, lengths: [], lengthMax: v >= WORDS_MAX ? 0 : v });
              }}
            />
          </div>
          <div className="hw-exr__rval">
            <input
              className="hw-exr__bx"
              type="number"
              min={0}
              step={1000}
              value={lenMin || ""}
              placeholder="0"
              aria-label="At least this many words"
              onChange={(event) => onChange({ ...draft, lengths: [], lengthMin: Math.max(0, Number(event.target.value) || 0) })}
            />
            <span className="hw-exr__to">to</span>
            <input
              className="hw-exr__bx"
              type="number"
              min={0}
              step={1000}
              value={lenMax || ""}
              placeholder="any"
              aria-label="At most this many words"
              onChange={(event) => onChange({ ...draft, lengths: [], lengthMax: Math.max(0, Number(event.target.value) || 0) })}
            />
            <span className="hw-exr__to">words</span>
          </div>
        </div>
      ) : null}
    </>,
  );

  /* Rating and update frequency are sliders (one thumb each). The values and query
     params are unchanged: rating_min in half stars, updates_per_week_min from PACE_OPTIONS,
     updated_within from UPDATED_OPTIONS. */
  const ratingVal = Math.min(5, Math.max(0, Math.round((draft.ratingMin || 0) * 2) / 2));
  const ratingText = ratingVal > 0 ? `${ratingVal.toFixed(1)} stars and up` : "Any rating";
  const paceStops: number[] = [0, ...PACE_OPTIONS];
  const paceIdx = paceStops.reduce((best, v, i) => (draft.updatesMin >= v ? i : best), 0);
  const paceLabel = (i: number) => (i === 0 ? "Any" : `${paceStops[i]}+`);
  const paceText = paceIdx === 0 ? "Any update frequency" : `${paceStops[paceIdx]} or more new chapters a week`;
  /* Least to most recent, so the slider runs from "Any time" toward "This week". */
  const updStops = [UPDATED_OPTIONS[0], ...UPDATED_OPTIONS.slice(1).reverse()];
  const updIdx = Math.max(0, updStops.findIndex((o) => o.key === (draft.updatedWithin ?? "")));
  const ratingSection = (
    <section className="hw-exr__fsx" data-sec="rating">
      <div className="hw-exr__two">
        <div>
          <div className="hw-exr__hd">
            <h3 className="hw-exr__tt">
              Rating<small>at least</small>
            </h3>
          </div>
          <div className="hw-exr__starsrow">
            <span className="hw-exr__stars5" aria-hidden="true">
              {[0, 1, 2, 3, 4].map((i) => (
                <Star key={i} on={i < Math.floor(ratingVal)} half={ratingVal - i === 0.5} size={18} />
              ))}
            </span>
            <span className="hw-exr__rnum">{ratingVal > 0 ? ratingVal.toFixed(1) : "Any"}</span>
            {ratingVal > 0 ? <span className="hw-exr__note hw-exr__note--inline">and up</span> : null}
          </div>
          <RoomSlider
            label="Minimum rating"
            min={0}
            max={5}
            step={0.5}
            value={ratingVal}
            valueText={ratingText}
            ticks={["Any", "1", "2", "3", "4", "5"]}
            tickAt={(i) => i / 5}
            activeTick={Math.floor(ratingVal)}
            onChange={(v) => onChange({ ...draft, ratingMin: v })}
          />
        </div>
        <div data-sec="pace">
          <div className="hw-exr__hd">
            <h3 className="hw-exr__tt">
              Update frequency<small>new chapters a week</small>
            </h3>
          </div>
          <div className="hw-exr__rlab hw-exr__slab">
            <span>Chapters a week</span>
            <b>{paceIdx === 0 ? "Any" : `${paceStops[paceIdx]}+ a week`}</b>
          </div>
          <RoomSlider
            label="Update frequency"
            min={0}
            max={paceStops.length - 1}
            step={1}
            value={paceIdx}
            valueText={paceText}
            ticks={paceStops.map((_, i) => paceLabel(i))}
            activeTick={paceIdx}
            onChange={(i) => onChange({ ...draft, updatesMin: paceStops[i] ?? 0 })}
          />
          <div className="hw-exr__rlab hw-exr__slab hw-exr__mt">
            <span>Updated within</span>
            <b>{updStops[updIdx]?.label ?? "Any time"}</b>
          </div>
          <RoomSlider
            label="Updated within"
            min={0}
            max={updStops.length - 1}
            step={1}
            value={updIdx}
            valueText={updIdx === 0 ? "Updated any time" : `Updated ${updStops[updIdx].label.toLowerCase()}`}
            ticks={updStops.map((o) => (o.key === "" ? "Any" : o.label.replace(/^This /, "")))}
            activeTick={updIdx}
            onChange={(i) => onChange({ ...draft, updatedWithin: updStops[i]?.key ?? "" })}
          />
        </div>
      </div>
    </section>
  );

  const contentSection = sec(
    "content",
    "Content & language",
    null,
    null,
    <>
      <div className="hw-exr__two">
        <div>
          <div className="hw-exr__sub hw-exr__sub--top">
            <span className="hw-exr__kick">Maturity</span>
          </div>
          <div className="hw-exr__cw" role="group" aria-label="Maturity">
            {MATURITY_OPTIONS.map((o) => {
              const isBlocked = blocked.includes(o.key);
              const isOn = (draft.contentRatings ?? []).includes(o.key);
              return (
                <button
                  key={o.key}
                  type="button"
                  className={`hw-room-chip hw-exr__fchip${isOn ? " is-on" : ""}${isBlocked ? " is-blocked" : ""}`}
                  aria-pressed={isOn}
                  disabled={isBlocked}
                  title={isBlocked ? "Hidden by your content settings" : undefined}
                  onClick={() => onChange({ ...draft, contentRatings: toggle(draft.contentRatings, o.key) })}
                >
                  {o.label}
                  {isBlocked ? <span className="hw-exr__lock" aria-hidden="true"> · hidden</span> : null}
                </button>
              );
            })}
          </div>
          <p className="hw-exr__note">
            {loggedIn ? "Following your " : "Guest browsing: "}
            <b>{loggedIn ? "content settings" : "content settings"}</b>
            {`: ${contentSettingsNote(blocked, loggedIn)}.`}
            {settingsUrl ? (
              <a href={settingsUrl}>{loggedIn ? "Change" : "Sign in to change"}</a>
            ) : null}
          </p>
        </div>
        <div>
          <div className="hw-exr__sub hw-exr__sub--top">
            <span className="hw-exr__kick">Language</span>
          </div>
          <div className="hw-exr__cw" role="group" aria-label="Language">
            {LANGUAGE_OPTIONS.map((o) => {
              const isOn = (draft.languages ?? []).includes(o.key);
              return (
                <button
                  key={o.key}
                  type="button"
                  className={`hw-room-chip hw-exr__fchip${isOn ? " is-on" : ""}`}
                  aria-pressed={isOn}
                  onClick={() => onChange({ ...draft, languages: toggle(draft.languages, o.key) })}
                >
                  {o.label}
                </button>
              );
            })}
          </div>
        </div>
      </div>
      {leaveOut ? (
        <>
          <div className="hw-exr__sub">
            <span className="hw-exr__kick">Leave out</span>
            <span className="hw-exr__note hw-exr__note--inline">content-flag tags · tap to keep them off your shelf</span>
          </div>
          <div className="hw-exr__cw">
            {leaveOut.terms.map((t) => {
              const out = (draft.excludedTags[LEAVE_OUT_CAT] ?? []).includes(t.slug);
              return (
                <TagChip
                  key={t.slug}
                  name={t.name}
                  state={out ? "out" : ""}
                  onClick={() => setTag(LEAVE_OUT_CAT, t.slug, out ? "" : "out")}
                />
              );
            })}
          </div>
        </>
      ) : null}
    </>,
  );

  const sortSection = sec(
    "sort",
    "Sort",
    "which list, then how it’s ordered",
    null,
    <>
      <div className="hw-exr__sub hw-exr__sub--top">
        <span className="hw-exr__kick">List</span>
      </div>
      <ul className="hw-exr__msort" role="radiogroup" aria-label="List">
        {lanes.map((l) => {
          const isOn = draft.lane === l.sort;
          return (
            <li key={l.sort}>
              <button
                type="button"
                role="radio"
                aria-checked={isOn}
                className={isOn ? "is-on" : ""}
                onClick={() => onChange({ ...draft, lane: l.sort, sortBy: catalogOn ? draft.sortBy : l.sort, sortDir: catalogOn ? draft.sortDir : "desc" })}
              >
                <i aria-hidden="true" />
                {l.label}
              </button>
            </li>
          );
        })}
      </ul>
      <div className="hw-exr__sub">
        <span className="hw-exr__kick">Order by</span>
        <span className="hw-exr__sp" />
        {catalogOn ? (
          <span className="hw-exr__seg" role="group" aria-label="Direction">
            <button type="button" className={draft.sortDir === "desc" ? "is-on" : ""} onClick={() => onChange({ ...draft, sortDir: "desc" })}>
              High → low
            </button>
            <button type="button" className={draft.sortDir === "asc" ? "is-on" : ""} onClick={() => onChange({ ...draft, sortDir: "asc" })}>
              Low → high
            </button>
          </span>
        ) : null}
      </div>
      <ul className="hw-exr__msort" role="radiogroup" aria-label="Order by">
        <li>
          <button
            type="button"
            role="radio"
            aria-checked={!catalogOn}
            className={!catalogOn ? "is-on" : ""}
            onClick={() => onChange({ ...draft, sortBy: draft.lane, sortDir: "desc" })}
          >
            <i aria-hidden="true" />
            Ranking order
          </button>
        </li>
        {catalogSorts.map((key) => {
          const isOn = catalogOn && draft.sortBy === key;
          return (
            <li key={key}>
              <button
                type="button"
                role="radio"
                aria-checked={isOn}
                className={isOn ? "is-on" : ""}
                onClick={() =>
                  onChange({
                    ...draft,
                    sortBy: key,
                    sortDir: key === "title" ? "asc" : "desc",
                  })
                }
              >
                <i aria-hidden="true" />
                {sortLabels[key] || key}
              </button>
            </li>
          );
        })}
      </ul>
    </>,
  );

  return createPortal(
    <div className={`hw-exr-filters${phone ? " is-phone" : ""}`}>
      <div className="hw-exr-filters__scrim" onClick={onClose} aria-hidden="true" />
      <div
        ref={dialogRef}
        className="hw-exr-filters__mx"
        role="dialog"
        aria-modal="true"
        aria-labelledby={`${uid}-title`}
        tabIndex={-1}
      >
        {phone ? <span className="hw-exr-filters__grip" aria-hidden="true" /> : null}
        <div className="hw-exr-filters__head">
          <div>
            <p className="hw-exr__hk">{on > 0 ? `Filters · ${on} on` : "Filters"}</p>
            <h2 className="hw-exr-filters__t" id={`${uid}-title`}>
              Narrow the stacks
            </h2>
            {!phone ? <p className="hw-exr-filters__s">Everything in one place. Pick what you’re in the mood for.</p> : null}
          </div>
          <button type="button" className="hw-exr__wchip hw-exr-filters__close" onClick={onClose}>
            Close ✕
          </button>
        </div>
        <div className="hw-exr-filters__grid">
          <nav className="hw-exr-filters__index" aria-label="Filter sections">
            {SECTIONS.map((s) => {
              const n = sectionCount(s.key);
              return (
                <span key={s.key} className="hw-exr-filters__idxwrap">
                  {s.key === "sort" ? <span className="hw-exr-filters__sep" aria-hidden="true" /> : null}
                  <button type="button" className={active === s.key ? "is-on" : ""} aria-current={active === s.key ? "true" : undefined} onClick={(event) => jump(s.key, event.timeStamp)}>
                    {s.label}
                    {n > 0 ? <span className="hw-exr__n">{n}</span> : null}
                  </button>
                </span>
              );
            })}
            {!phone ? (
              <p className="hw-exr-filters__picks">
                One long scroll. The list on the left jumps you to a section, and you can <b>set any of them before you search</b>.
              </p>
            ) : null}
          </nav>
          <div className="hw-exr-filters__pane" ref={paneRef} onScroll={onPaneScroll}>
            {genreSection}
            {tagsSection}
            {storySection}
            {lengthSection}
            {ratingSection}
            {contentSection}
            {sortSection}
          </div>
        </div>
        <div className="hw-exr-filters__foot">
          <button type="button" className="hw-exr__viewall" onClick={onReset}>
            Clear all
          </button>
          <span className="hw-exr-filters__go">
            {countText && !phone ? (
              <span className="hw-exr-filters__live">
                <b>{countText}</b> {count === 1 ? "story matches" : "stories match"} so far
              </span>
            ) : null}
            <button type="button" className="hw-room-read hw-exr-filters__show" onClick={onApply}>
              {countText ? `Show ${countText} ${count === 1 ? "story" : "stories"}` : "Show stories"}
            </button>
          </span>
        </div>
      </div>
    </div>,
    document.body,
  );
}

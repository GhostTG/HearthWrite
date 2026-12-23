import { useCallback, useEffect, useMemo, useRef, useState, type PointerEvent as ReactPointerEvent } from "react";
import type { ChapterRow, EntityRow, IndexCategory, StoryLink, StoryTree } from "../types";
import { beatLabel, chronology, clamp, FALLBACK_BEATS, type TimelineEvent } from "./chronology";
import { roundAxis, type MarkerDraft, type MarkerKind } from "./storyMapMarkers";
import "./timeline-board.css";

const LINE = 38;
const INSET = 12;
const CARD = 142;
const pct = (n: number) => `${n}%`;
const hasId = (marker: MarkerDraft): marker is TimelineEvent => Boolean(marker.id);
type Mode = "move" | "start" | "end";
type ComposeDraft = { lane: string; axis: number } | null;

export function TimelineBoard({
  chapters, tree, entities, links, categories, onAddCategory, markers, selectedId, onSelect,
  onCommit, onCreate, onChapter, chapterId, playhead = 0, onPlayhead, split, onSplit,
}: {
  chapters: ChapterRow[];
  tree?: StoryTree;
  entities: EntityRow[];
  links: StoryLink[];
  categories: IndexCategory[];
  onAddCategory?: (name: string, type: IndexCategory["feature_type"]) => Promise<void>;
  markers: MarkerDraft[];
  selectedId?: number | null;
  onSelect?: (id: number) => void;
  onCommit?: (marker: MarkerDraft) => void;
  onCreate?: (marker: MarkerDraft) => void;
  onChapter?: (id: number) => void;
  chapterId?: number | null;
  playhead?: number;
  onPlayhead?: (tick: number) => void;
  split?: boolean;
  onSplit?: () => void;
}) {
  const placed = useMemo(() => markers.filter(hasId), [markers]);
  const [pending, setPending] = useState<Record<number, { start: number; end: number; lane: string }>>({});
  const effectivePlaced = useMemo(() => placed.map((marker) => {
    const ov = pending[marker.id];
    if (!ov) return marker;
    const liveLane = marker.attrs?.lane || "";
    const committed = marker.axis_start === ov.start && marker.axis_end === ov.end && (liveLane === ov.lane || (!liveLane && !ov.lane));
    if (committed) return marker;
    return {
      ...marker,
      axis_start: ov.start,
      axis_end: ov.end,
      attrs: { ...marker.attrs, lane: ov.lane },
    };
  }), [placed, pending]);
  const model = useMemo(() => chronology(effectivePlaced, chapters, tree, entities, links, categories), [effectivePlaced, chapters, tree, entities, links, categories]);
  const [factor, setZoom] = useState(1);
  const [filter, setFilter] = useState("");
  const [collapsed, setCollapsed] = useState<string[]>([]);
  const [composer, setComposer] = useState<ComposeDraft>(null);
  const [categoryBusy, setCategoryBusy] = useState(false);
  const [categoryError, setCategoryError] = useState("");
  const [drag, setDrag] = useState<{ event: TimelineEvent; lane: string; row: number; start: number; end: number } | null>(null);
  const [localHead, setLocalHead] = useState<number | null>(null);
  const [viewport, setViewport] = useState({ width: 0, left: 0, span: 100 });
  const cleanup = useRef<(() => void) | null>(null);
  const plot = useRef<HTMLDivElement>(null);
  const axis = useRef<HTMLDivElement>(null);
  const head = localHead ?? playhead;
  const positions = useMemo(() => {
    const points = new Map<number, { row: number; y: number }>();
    let top = 0;
    const lanes = [];
    for (const lane of model.lanes) {
      if (filter && filter !== lane.key) continue;
      const items = [...(model.byLane.get(lane.key) ?? [])].sort((a, b) => a.axis_start - b.axis_start || a.id - b.id);
      const closed = collapsed.includes(lane.key);
      const ends: number[] = [];
      const width = Math.max(1, viewport.width);
      if (!closed) {
        for (const event of items) {
          const start = event.axis_start * width / 100;
          const end = event.axis_end * width / 100;
          const left = event.kind === "point" && start > width - CARD - 8 ? start - CARD - 8 : start - 7;
          const right = event.kind === "point" ? left + CARD + 15 : Math.max(end, start + 26);
          let row = ends.findIndex((last) => last + 6 <= left);
          if (row < 0) row = ends.length;
          ends[row] = right;
          points.set(event.id, { row, y: top + INSET + row * LINE + 15 });
        }
      }
      const height = closed ? 42 : Math.max(60, 18 + ends.length * LINE);
      top += height;
      lanes.push({ ...lane, items, height, closed });
    }
    return { lanes, points, height: top };
  }, [model, collapsed, filter, viewport.width]);

  useEffect(() => {
    const ruler = axis.current;
    const scroller = plot.current;
    if (!ruler || !scroller) return;
    const measure = () => {
      const width = ruler.clientWidth || 1;
      const left = scroller.scrollLeft * 100 / width;
      const span = clamp(100 - (scroller.scrollWidth - scroller.clientWidth) * 100 / width, 0, 100);
      setViewport((prior) => prior.width === width && prior.left === left && prior.span === span ? prior : { width, left, span });
    };
    const observer = new ResizeObserver(measure);
    observer.observe(ruler);
    observer.observe(scroller);
    scroller.addEventListener("scroll", measure, { passive: true });
    return () => {
      observer.disconnect();
      scroller.removeEventListener("scroll", measure);
    };
  }, [placed.length]);
  const setOptimistic = useCallback((id: number, next: { start: number; end: number; lane: string }) => {
    setPending((prev) => ({ ...prev, [id]: next }));
    window.setTimeout(() => {
      setPending((prev) => {
        if (prev[id] !== next) return prev;
        const copy = { ...prev };
        delete copy[id];
        return copy;
      });
    }, 8000);
  }, []);

  useEffect(() => () => cleanup.current?.(), []);

  function pan(value: number) {
    if (plot.current && axis.current) plot.current.scrollTo({ left: value * axis.current.clientWidth / 100 });
  }

  function pointer(event: ReactPointerEvent, move: (event: PointerEvent) => void, finish: (event?: PointerEvent) => void) {
    if (event.button !== 0 || cleanup.current) return;
    event.preventDefault();
    event.stopPropagation();
    const id = event.pointerId;
    const active = (ev: PointerEvent) => { if (ev.pointerId === id) move(ev); };
    const up = (ev: PointerEvent) => {
      if (ev.pointerId !== id) return;
      cleanup.current?.();
      finish(ev.type === "pointerup" ? ev : undefined);
    };
    const cancel = () => {
      cleanup.current?.();
      finish();
    };
    const key = (ev: KeyboardEvent) => {
      if (ev.key !== "Escape") return;
      ev.preventDefault();
      ev.stopPropagation();
      cancel();
    };
    window.addEventListener("pointermove", active);
    window.addEventListener("pointerup", up);
    window.addEventListener("pointercancel", up);
    window.addEventListener("keydown", key, true);
    window.addEventListener("blur", cancel);
    cleanup.current = () => {
      window.removeEventListener("pointermove", active);
      window.removeEventListener("pointerup", up);
      window.removeEventListener("pointercancel", up);
      window.removeEventListener("keydown", key, true);
      window.removeEventListener("blur", cancel);
      cleanup.current = null;
    };
  }

  function begin(event: ReactPointerEvent, marker: TimelineEvent, mode: Mode) {
    const ruler = axis.current;
    if (!ruler) return;
    const box = ruler.getBoundingClientRect();
    if (!box.width) return;
    const offset = event.clientX - box.left;
    const stickyBottom = box.bottom;
    const originX = event.clientX;
    const originY = event.clientY;
    const first = marker.axis_start;
    const last = marker.axis_end;
    const originalLane = model.details.get(marker.id)!.lane;
    const originalRow = positions.points.get(marker.id)?.row ?? 0;
    const targets = [...(plot.current?.querySelectorAll<HTMLElement>("[data-lane]") ?? [])];
    const locate = (ev: PointerEvent) => {
      const rect = ruler.getBoundingClientRect();
      const dx = (ev.clientX - rect.left - offset) * 100 / rect.width;
      const target = mode === "move" && targets.find((lane) => {
        const bounds = lane.getBoundingClientRect();
        return ev.clientY >= Math.max(bounds.top, stickyBottom) && ev.clientY < bounds.bottom;
      });
      const lane = target ? target.dataset.lane || originalLane : originalLane;
      const row = lane === originalLane ? originalRow : 0;
      const duration = last - first;
      const start = roundAxis(mode === "end" ? first : clamp(first + dx, 0, mode === "start" ? last - 1 : 100 - duration));
      const end = roundAxis(mode === "move" ? start + duration : mode === "start" ? last : clamp(last + dx, first + 1, 100));
      return { event: marker, lane, row, start, end };
    };
    const moved = (ev: PointerEvent) => Math.abs(ev.clientX - originX) >= 3 || Math.abs(ev.clientY - originY) >= 3;
    pointer(event, (ev) => {
      if (moved(ev)) setDrag(locate(ev));
    }, (ev) => {
      if (!ev) {
        setDrag(null);
        return;
      }
      if (!moved(ev)) {
        setDrag(null);
        onSelect?.(marker.id);
        return;
      }
      const { start, end, lane } = locate(ev);
      if (start !== first || end !== last || lane !== originalLane) {
        setOptimistic(marker.id, { start, end, lane });
        setDrag(null);
        onCommit?.({ ...marker, axis_start: start, axis_end: end, attrs: { ...marker.attrs, lane } });
      } else {
        setDrag(null);
      }
    });
  }

  function moveHead(event: ReactPointerEvent) {
    const ruler = axis.current;
    if (!ruler) return;
    const from = (ev: { clientX: number }) => {
      const { left, width } = ruler.getBoundingClientRect();
      return roundAxis(clamp((ev.clientX - left) * 100 / width, 0, 100));
    };
    if (event.button !== 0 || cleanup.current) return;
    const seek = onPlayhead ?? setLocalHead;
    seek(from(event));
    pointer(event, (ev) => seek(from(ev)), (ev) => seek(ev ? from(ev) : head));
  }

  function moveWindow(event: ReactPointerEvent<HTMLDivElement>) {
    const { left, width } = event.currentTarget.getBoundingClientRect();
    const position = (ev: { clientX: number }) => (ev.clientX - left) * 100 / width;
    const start = viewport.left;
    const at = position(event);
    const offset = at >= start && at <= start + viewport.span ? at - start : viewport.span / 2;
    const move = (ev: { clientX: number }) => pan(position(ev) - offset);
    if (event.button === 0 && !cleanup.current) move(event);
    pointer(event, move, (ev) => { if (ev) move(ev); else pan(start); });
  }

  function changeZoom(next: number) {
    const span = 100 / next;
    setZoom(next);
    // Apply the new canvas width before anchoring the viewport.
    requestAnimationFrame(() => pan(head - span / 2));
  }

  const focus = drag?.event ?? effectivePlaced.find((marker) => marker.id === selectedId);
  const span = focus?.kind === "span" && (drag || positions.points.has(focus.id)) ? focus : null;
  const start = drag?.start ?? span?.axis_start ?? 0;
  const end = drag?.end ?? span?.axis_end ?? 0;
  const guideEdges = span ? [{ label: "Start", axis: start }, { label: "End", axis: end }] : [];
  const hasChapters = model.chapterTicks.length > 0;
  function axisLabel(value: number) {
    if (!hasChapters) return beatLabel(value);
    const active = model.chapterTicks.findLast((ch) => ch.axis <= value + 0.5) ?? model.chapterTicks[0];
    return active ? `Ch. ${active.number}` : beatLabel(value);
  }
  function openComposer(lane: string, at: number) {
    const snapped = roundAxis(clamp(at, 0, 100));
    (onPlayhead ?? setLocalHead)(snapped);
    setComposer({ lane: lane || filter || model.lanes[0]?.key || "character", axis: snapped });
  }
  function handleTrackClick(ev: React.MouseEvent<HTMLDivElement>, laneKey: string, closed: boolean) {
    if (!onCreate || closed || drag || !(ev.target instanceof Element)) return;
    if (ev.target.closest("[data-event]")) return;
    const ruler = axis.current;
    if (!ruler) return;
    const { left, width } = ruler.getBoundingClientRect();
    if (!width) return;
    const clickedAxis = roundAxis(clamp((ev.clientX - left) * 100 / width, 0, 100));
    openComposer(laneKey, clickedAxis);
  }
  function card(marker: TimelineEvent, row: number, first: number, last: number, ghost = false) {
    const info = model.details.get(marker.id)!;
    const isSpan = marker.kind === "span";
    const flip = !isSpan && first * viewport.width / 100 > viewport.width - CARD - 8;
    const startLabel = axisLabel(first);
    const endLabel = axisLabel(last);
    const range = isSpan
      ? (startLabel === endLabel ? startLabel : `${startLabel} → ${endLabel}`)
      : startLabel;
    const badge = info.character && <i className="hw-sm-tl-initial" title={info.character}>{info.character.trim().split(/\s+/).slice(0, 2).map((n) => [...n][0]).join("").toUpperCase()}</i>;
    return (
      <div
        key={ghost ? "preview" : marker.id}
        data-event={marker.id}
        data-dragging={ghost ? "true" : undefined}
        className={`hw-sm-tl-ev ${isSpan ? "is-span" : "is-point"}${flip ? " is-flipped" : ""}${selectedId === marker.id ? " is-on" : ""}${ghost ? " is-ghost is-dragging" : drag?.event.id === marker.id ? " is-origin" : ""}`}
        style={{ left: pct(first), width: isSpan ? pct(last - first) : undefined, top: INSET + row * LINE }}
      >
        {!isSpan && <i className="hw-sm-tl-gem" data-edge={ghost ? undefined : "move"} aria-hidden="true" />}
        <button type="button" tabIndex={ghost ? -1 : undefined} className="hw-sm-tl-card" title={`${marker.name} · ${range}`} aria-label={marker.name}
          data-edge="move" aria-pressed={selectedId === marker.id}
          onClick={(ev) => { if (!ev.detail) onSelect?.(marker.id); }}>
          <b>{marker.name}</b>{isSpan && badge ? badge : <small>{range}</small>}
        </button>
        {isSpan && !ghost && (["start", "end"] as const).map((edge) => (
          <button key={edge} type="button" className={`hw-sm-tl-resize is-${edge}`} aria-label={`Resize ${edge} of ${marker.name}`}
            data-edge={edge}
            onKeyDown={(ev) => {
              if (ev.key !== "ArrowLeft" && ev.key !== "ArrowRight") return;
              ev.preventDefault();
              const delta = ev.key === "ArrowLeft" ? -1 : 1;
              const nextStart = edge === "start" ? clamp(first + delta, 0, last - 1) : first;
              const nextEnd = edge === "end" ? clamp(last + delta, first + 1, 100) : last;
              const lane = model.details.get(marker.id)?.lane || marker.attrs?.lane || "";
              setOptimistic(marker.id, { start: nextStart, end: nextEnd, lane });
              onCommit?.({ ...marker, axis_start: nextStart, axis_end: nextEnd });
            }} />
        ))}
      </div>
    );
  }

  const gridStep = hasChapters ? 100 / model.chapterTicks.length : 25;
  function openChapter(id: number, at: number) {
    (onPlayhead ?? setLocalHead)(at);
    onChapter?.(id);
  }

  return (
    <section className="hw-sm-chronology" aria-label="Timeline">
      <div className="hw-sm-tl-tools">
        <div className="seg hw-sm-tl-filters" role="group" aria-label="Lane filter">
          {[{ key: "", label: "All lanes" }, ...model.lanes].map(({ key, label }) => (
            <button key={key} type="button" className={filter === key ? "on" : ""} aria-pressed={filter === key} onClick={() => setFilter(key)}>{label}</button>
          ))}
        </div>
        <div className="seg" role="group" aria-label="Zoom">
          <button type="button" aria-label="Zoom out" disabled={factor === 1} onClick={() => changeZoom(factor / 2)}>−</button>
          <button type="button" className="on" aria-label={`Reset zoom, currently ${factor * 100}%`} onClick={() => changeZoom(1)}>{factor * 100}%</button>
          <button type="button" aria-label="Zoom in" disabled={factor === 4} onClick={() => changeZoom(factor * 2)}>+</button>
        </div>
        {onSplit && <button type="button" className="hw-sm-btn hw-sm-tl-split" aria-pressed={split} onClick={onSplit}>Split view</button>}
        {onCreate && (
          <button
            type="button"
            className="hw-sm-btn hw-sm-btn--primary"
            aria-expanded={Boolean(composer)}
            onClick={() => (composer ? setComposer(null) : openComposer(filter || model.lanes[0]?.key || "character", head))}
          >
            + New event
          </button>
        )}
      </div>
      {composer && (
        <form
          key={`${composer.lane}:${composer.axis}`}
          className="hw-sm-tl-compose"
          onSubmit={(ev) => {
            ev.preventDefault();
            const data = new FormData(ev.currentTarget);
            const name = String(data.get("event") ?? "").trim();
            if (!name) return;
            const kind: MarkerKind = data.get("kind") === "span" ? "span" : "point";
            const at = kind === "span" ? Math.min(composer.axis, 99) : composer.axis;
            onCreate?.({
              name,
              kind,
              axis_start: at,
              axis_end: kind === "span" ? Math.min(100, at + 12) : at,
              summary: "",
              label: "",
              label_end: "",
              track: 0,
              side: -1,
              color: "",
              sort_order: placed.length,
              attrs: { lane: String(data.get("lane")) },
            });
            setComposer(null);
          }}
        >
          <span className="hw-sm-tl-compose-slot">{axisLabel(composer.axis)}</span>
          <input name="event" aria-label="Event title" placeholder="Event title" required autoFocus />
          <select name="kind" aria-label="Event type"><option value="point">Point</option><option value="span">Span</option></select>
          <select name="lane" aria-label="Lane" defaultValue={composer.lane}>{model.lanes.map(({ key, label }) => <option key={key} value={key}>{label}</option>)}</select>
          <button className="hw-sm-btn hw-sm-btn--primary">Add Event</button>
          <button type="button" className="hw-sm-btn" onClick={() => setComposer(null)}>Cancel</button>
        </form>
      )}
      {onAddCategory && (
        <details className="hw-sm-tl-add-lane">
          <summary>+ Row</summary>
          <form className="hw-sm-tl-compose" onSubmit={(ev) => {
            ev.preventDefault();
            const form = ev.currentTarget;
            const data = new FormData(form);
            const name = String(data.get("name") ?? "").trim();
            const type = data.get("type");
            if (!name || categoryBusy || (type !== "character" && type !== "location" && type !== "note")) return;
            setCategoryBusy(true);
            setCategoryError("");
            void onAddCategory(name, type).then(() => form.reset())
              .catch((error: unknown) => setCategoryError(error instanceof Error ? error.message : "The row could not be saved."))
              .finally(() => setCategoryBusy(false));
          }}>
            <input name="name" aria-label="Row name" placeholder="Row name" required maxLength={80} />
            <select name="type" aria-label="Row type"><option value="character">Character</option><option value="location">Place</option><option value="note">Note</option></select>
            <button className="hw-sm-btn" disabled={categoryBusy}>Add Row</button>
            {categoryError && <span role="alert">{categoryError}</span>}
          </form>
        </details>
      )}
      <div className="hw-sm-tl-well">
      <div className="hw-sm-tl-plot" ref={plot} data-dragging={drag ? "true" : undefined} role="region" aria-label="Timeline plot" tabIndex={0} onPointerDown={(ev) => {
        if (!(ev.target instanceof Element)) return;
        const control = ev.target.closest<HTMLElement>("[data-edge]");
        const marker = effectivePlaced.find(({ id }) => id === Number(control?.closest<HTMLElement>("[data-event]")?.dataset.event));
        const edge = control?.dataset.edge;
        if (marker && (edge === "move" || edge === "start" || edge === "end")) begin(ev, marker, edge);
      }}>
        <div className="hw-sm-tl-grid" style={{ "--zoom": factor, "--step": pct(gridStep) } as React.CSSProperties}>
          <div className="hw-sm-tl-ruler">
            <div className="hw-sm-tl-name hw-sm-tl-corner"><strong>Tracks</strong><small>{placed.length} events</small></div>
            <div className="hw-sm-tl-scale" ref={axis}>
              <div className="hw-sm-tl-eras">
                {model.bands.map((band) => {
                  const chapters = model.chapterTicks.filter(({ axis: at }) => at >= band.start && (at < band.end || at === 100 && band.end === 100));
                  return <div key={`${band.start}:${band.label}`} title={band.label} style={{ left: pct(band.start), width: pct(band.end - band.start) }}>
                    <b>{band.label}</b>
                    {chapters.length > 0 && <select aria-label={`Chapters in ${band.label}`} value="" onChange={(ev) => {
                      const chapter = chapters.find(({ id }) => id === Number(ev.currentTarget.value));
                      if (chapter) openChapter(chapter.id, chapter.axis);
                    }}>
                      <option value="" disabled>Ch. {chapters[0].number}{chapters.length > 1 ? `–${chapters.at(-1)?.number}` : ""}</option>
                      {chapters.map((ch) => <option key={ch.id} value={ch.id}>Ch. {ch.number} · {ch.title}{chapterId === ch.id ? " ✓" : ""}</option>)}
                    </select>}
                  </div>;
                })}
              </div>
              <div className="hw-sm-tl-axis" onPointerDown={moveHead}>
                {hasChapters ? (
                  model.chapterTicks.map((ch, idx) => {
                    const nextAxis = model.chapterTicks[idx + 1]?.axis ?? 100;
                    const spanPct = Math.max(0, nextAxis - ch.axis);
                    return (
                      <span
                        key={ch.id}
                        className={`hw-sm-tl-tick is-chapter${idx === model.chapterTicks.length - 1 ? " is-end" : ""}`}
                        style={{ left: pct(ch.axis), width: pct(spanPct) }}
                        title={`Chapter ${ch.number}: ${ch.title || "Untitled"}`}
                      >
                        <strong>Ch. {ch.number}</strong>
                        {ch.title ? <em>{ch.title}</em> : null}
                      </span>
                    );
                  })
                ) : (
                  FALLBACK_BEATS.map((beat, idx) => (
                    <span
                      key={beat.label}
                      className={`hw-sm-tl-tick is-beat${idx === FALLBACK_BEATS.length - 1 ? " is-end" : ""}`}
                      style={{ left: pct(beat.axis) }}
                      title={beat.label}
                    >
                      {beat.label}
                    </span>
                  ))
                )}
                {guideEdges.map(({ label, axis: at }, i) => <span className={`hw-sm-tl-tag${i === 0 && at > 12 || at > 88 ? " is-before" : ""}`} key={label} style={{ left: pct(at) }}>{label} {axisLabel(at)}</span>)}
                <button type="button" className="hw-sm-tl-head" style={{ left: pct(head) }} aria-label={`Playhead ${axisLabel(head)}`}
                  onKeyDown={(ev) => {
                    if (ev.key !== "ArrowLeft" && ev.key !== "ArrowRight") return;
                    ev.preventDefault();
                    (onPlayhead ?? setLocalHead)(clamp(head + (ev.key === "ArrowLeft" ? -1 : 1), 0, 100));
                  }}>{axisLabel(head)}</button>
              </div>
            </div>
          </div>
          <div className="hw-sm-tl-overlay" aria-hidden="true">
            {guideEdges.map(({ label, axis: at }) => <i key={label} className="hw-sm-tl-guide" style={{ left: pct(at) }} />)}
            <i className="hw-sm-tl-hair" style={{ left: pct(head) }} />
            {positions.height > 0 && viewport.width > 0 && <svg height={positions.height} viewBox={`0 0 ${viewport.width} ${positions.height}`} preserveAspectRatio="none">
              {model.edges.map(({ id, from, to, follows }) => {
                const a = positions.points.get(from);
                const b = positions.points.get(to);
                if (!a || !b) return null;
                const source = effectivePlaced.find((item) => item.id === from)!;
                const target = effectivePlaced.find((item) => item.id === to)!;
                if (drag?.event.id === from || drag?.event.id === to) return null;
                const x = source.axis_end * viewport.width / 100;
                const y = target.axis_start * viewport.width / 100;
                const bend = Math.max(18, Math.abs(y - x) * 0.42) * (x <= y ? 1 : -1);
                return <path key={id} className={follows ? "is-follows" : ""} d={`M${x} ${a.y} C${x + bend} ${a.y} ${y - bend} ${b.y} ${y} ${b.y}`} />;
              })}
            </svg>}
          </div>
          {positions.lanes.map((lane) => (
            <div className={`hw-sm-tl-lane${drag?.lane === lane.key ? " is-hot" : ""}`} key={lane.key} data-lane={lane.key}>
              <div className="hw-sm-tl-name">
                <button type="button" aria-expanded={!lane.closed} title={lane.label} onClick={() => setCollapsed((prev) => lane.closed ? prev.filter((key) => key !== lane.key) : [...prev, lane.key])}>
                  <span aria-hidden="true">{lane.closed ? "▸" : "▾"}</span><b>{lane.label}</b>
                </button>
                {!lane.closed && <small>{lane.items.length} {lane.items.length === 1 ? "event" : "events"}</small>}
              </div>
              <div
                className={`hw-sm-tl-track${onCreate && !lane.closed ? " is-clickable" : ""}`}
                style={{ height: lane.height }}
                onClick={(ev) => handleTrackClick(ev, lane.key, lane.closed)}
              >
                {!lane.closed && lane.items.map((marker) => card(marker, positions.points.get(marker.id)?.row ?? 0, marker.axis_start, marker.axis_end))}
                {drag?.lane === lane.key && !lane.closed && card(drag.event, drag.row, drag.start, drag.end, true)}
              </div>
            </div>
          ))}
          <div className="hw-sm-tl-fill" aria-hidden="true">
            <div className="hw-sm-tl-name" />
            <div className="hw-sm-tl-track" />
          </div>
        </div>
        {placed.length === 0 ? (
          <div className="hw-sm-tl-empty">
            <div className="hw-sm-tl-empty-card">
              <h3>No timeline events</h3>
              {onCreate ? (
                <button
                  type="button"
                  className="hw-sm-btn hw-sm-btn--primary"
                  onClick={() => openComposer(filter || model.lanes[0]?.key || "character", head)}
                >
                  + New event
                </button>
              ) : null}
            </div>
          </div>
        ) : null}
      </div>
      <div className="hw-sm-tl-minimap">
        <strong>Navigator</strong>
        <div className="hw-sm-tl-mm" onPointerDown={moveWindow}>
          {effectivePlaced.map((marker) => <i key={marker.id} className={marker.id === selectedId ? "is-on" : ""} style={{ left: `min(${pct(marker.axis_start)}, calc(100% - 2px))`, width: pct(marker.axis_end - marker.axis_start) }} />)}
          <div className="hw-sm-tl-window" style={{ left: pct(viewport.left), width: pct(viewport.span) }} />
          <input type="range" aria-label="Timeline viewport" min={0} max={Math.max(1, 100 - viewport.span)} step="any" value={viewport.left}
            disabled={factor === 1} onKeyDown={(ev) => {
              if (ev.key !== "ArrowLeft" && ev.key !== "ArrowRight") return;
              ev.preventDefault();
              pan(viewport.left + (ev.key === "ArrowLeft" ? -1 : 1));
            }} onChange={(ev) => pan(Number(ev.currentTarget.value))} />
        </div>
      </div>
      </div>
    </section>
  );
}

import { useEffect, useMemo, useRef, useState, type PointerEvent as ReactPointerEvent } from "react";
import type { ChapterRow, EntityRow, IndexCategory, StoryLink, StoryTree } from "../types";
import { chronology, clamp, pacing, tick, type TimelineEvent } from "./chronology";
import { roundAxis, type MarkerDraft, type MarkerKind } from "./storyMapMarkers";
import "./timeline-board.css";

const ZOOMS = { Book: 1, Chapter: 2, Micro: 4 };
const LINE = 64;
const CARD = 154;
const pct = (n: number) => `${n}%`;
const hasId = (marker: MarkerDraft): marker is TimelineEvent => Boolean(marker.id);
type Mode = "move" | "start" | "end";
type Drag = { event: TimelineEvent; lane: string; row: number; start: number; end: number };

export function TimelineBoard({
  chapters, tree, entities, links, categories, onAddCategory, markers, selectedId, onSelect,
  onCommit, onCreate, onChapter, chapterId, playhead = 0, onPlayhead,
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
}) {
  const placed = useMemo(() => markers.filter(hasId), [markers]);
  const model = useMemo(() => chronology(placed, chapters, tree, entities, links, categories), [placed, chapters, tree, entities, links, categories]);
  const { bins, peak, curve } = useMemo(() => pacing(placed), [placed]);
  const [zoom, setZoom] = useState<keyof typeof ZOOMS>("Book");
  const [options, setOptions] = useState([true, true, true]);
  const [collapsed, setCollapsed] = useState<string[]>([]);
  const [composer, setComposer] = useState(false);
  const [categoryBusy, setCategoryBusy] = useState(false);
  const [categoryError, setCategoryError] = useState("");
  const [drag, setDrag] = useState<Drag | null>(null);
  const [hover, setHover] = useState<number | null>(null);
  const [localHead, setLocalHead] = useState<number | null>(null);
  const [viewport, setViewport] = useState({ width: 0, left: 0, span: 100 });
  const cleanup = useRef<(() => void) | null>(null);
  const plot = useRef<HTMLDivElement>(null);
  const axis = useRef<HTMLDivElement>(null);
  const head = localHead ?? playhead;
  const factor = ZOOMS[zoom];
  const positions = useMemo(() => {
    const points = new Map<number, { row: number; y: number }>();
    let top = 0;
    const lanes = [];
    for (const lane of model.lanes) {
      const items = [...(model.byLane.get(lane.key) ?? [])].sort((a, b) => a.axis_start - b.axis_start || a.id - b.id);
      const closed = collapsed.includes(lane.key);
      const ends: number[] = [];
      const width = Math.max(1, viewport.width);
      if (!closed) {
        for (const event of items) {
          const start = event.axis_start * width / 100;
          const end = event.axis_end * width / 100;
          const left = event.kind === "point" && start > width - CARD - 8 ? start - CARD - 8 : start - 7;
          const right = event.kind === "point" ? left + CARD + 15 : Math.max(end, start + 94);
          let row = ends.findIndex((last) => last + 6 <= left);
          if (row < 0) row = ends.length;
          ends[row] = right;
          points.set(event.id, { row, y: top + 24 + row * LINE + (event.kind === "span" ? 26 : 14) });
        }
      }
      const height = closed ? 42 : Math.max(134, 36 + ends.length * LINE);
      top += height;
      lanes.push({ ...lane, items, height, closed });
    }
    return { lanes, points, height: top };
  }, [model, collapsed, viewport.width]);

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
    const locate = (ev: PointerEvent): Drag => {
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
      setDrag(null);
      setHover(null);
      if (!ev) return;
      if (!moved(ev)) {
        onSelect?.(marker.id);
        return;
      }
      const { start, end, lane } = locate(ev);
      if (start !== first || end !== last || lane !== originalLane) {
        onCommit?.({ ...marker, axis_start: start, axis_end: end, attrs: { ...marker.attrs, lane } });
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
    if (event.button === 0 && !cleanup.current) setLocalHead(from(event));
    pointer(event, (ev) => setLocalHead(from(ev)), (ev) => {
      setLocalHead(null);
      if (ev) onPlayhead?.(from(ev));
    });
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

  function changeZoom(next: keyof typeof ZOOMS) {
    const span = 100 / ZOOMS[next];
    setZoom(next);
    // Apply the new canvas width before anchoring the viewport.
    requestAnimationFrame(() => pan(head - span / 2));
  }

  const focus = drag?.event ?? placed.find((marker) => marker.id === (hover ?? selectedId));
  const span = focus?.kind === "span" && (drag || positions.points.has(focus.id)) ? focus : null;
  const start = drag?.start ?? span?.axis_start ?? 0;
  const end = drag?.end ?? span?.axis_end ?? 0;
  const guideEdges = options[0] && span ? [{ label: "Start", axis: start }, { label: "End", axis: end }] : [];
  function card(marker: TimelineEvent, row: number, first: number, last: number, ghost = false) {
    const info = model.details.get(marker.id)!;
    const isSpan = marker.kind === "span";
    const flip = first * viewport.width / 100 > viewport.width - (isSpan ? 94 : CARD + 8);
    const range = isSpan ? `${tick(first)}–${roundAxis(last)}` : tick(first);
    const badge = info.character && <i className="hw-sm-tl-initial" title={info.character}>{info.character.trim().split(/\s+/).slice(0, 2).map((n) => [...n][0]).join("").toUpperCase()}</i>;
    return (
      <div
        key={ghost ? "preview" : marker.id}
        data-event={marker.id}
        className={`hw-sm-tl-ev ${isSpan ? "is-span" : "is-point"}${flip ? " is-flipped" : ""}${selectedId === marker.id ? " is-on" : ""}${ghost ? " is-ghost" : drag?.event.id === marker.id ? " is-origin" : ""}`}
        style={{ left: pct(first), width: isSpan ? pct(last - first) : undefined, top: 24 + row * LINE }}
        onPointerEnter={() => { if (!drag) setHover(marker.id); }}
        onPointerLeave={() => setHover(null)}
      >
        {!isSpan && <i className="hw-sm-tl-gem" aria-hidden="true" />}
        <button type="button" tabIndex={ghost ? -1 : undefined} className="hw-sm-tl-card" title={`${marker.name} · ${range}`}
          data-edge="move" aria-pressed={selectedId === marker.id}
          onClick={(ev) => { if (!ev.detail) onSelect?.(marker.id); }}>
          <span>{!isSpan && badge}<b>{marker.name}</b>{isSpan && badge}{!isSpan && info.map && <small>● Map</small>}</span>
          {isSpan && <span><small>Δ{roundAxis(last - first)}</small><small>{range}{info.map ? " · Map" : ""}</small></span>}
        </button>
        {isSpan && !ghost && (["start", "end"] as const).map((edge) => (
          <button key={edge} type="button" className={`hw-sm-tl-resize is-${edge}`} aria-label={`Resize ${edge} of ${marker.name}`}
            data-edge={edge}
            onKeyDown={(ev) => {
              if (ev.key !== "ArrowLeft" && ev.key !== "ArrowRight") return;
              ev.preventDefault();
              const delta = ev.key === "ArrowLeft" ? -1 : 1;
              onCommit?.({ ...marker, axis_start: edge === "start" ? clamp(first + delta, 0, last - 1) : first, axis_end: edge === "end" ? clamp(last + delta, first + 1, 100) : last });
            }} />
        ))}
      </div>
    );
  }

  const step = factor === 1 ? 10 : factor === 2 ? 5 : 2;
  const chapterSlots = Math.max(1, Math.floor(viewport.width / 44));
  const groups = new Map<number, typeof model.chapterTicks>();
  for (const chapter of model.chapterTicks) {
    const slot = Math.min(chapterSlots - 1, Math.floor(chapter.axis * chapterSlots / 100));
    const list = groups.get(slot) ?? [];
    list.push(chapter);
    groups.set(slot, list);
  }
  function openChapter(id: number, at: number) {
    onPlayhead?.(at);
    onChapter?.(id);
  }

  return (
    <section className="hw-sm-chronology" aria-label="Chronology">
      <div className="hw-sm-tl-tools">
        <div className="seg" role="group" aria-label="Zoom">
          {(Object.keys(ZOOMS) as (keyof typeof ZOOMS)[]).map((key) => <button key={key} type="button" className={zoom === key ? "on" : ""} aria-pressed={zoom === key} onClick={() => changeZoom(key)}>{key}</button>)}
        </div>
        {["Y-Axis Guides", "Tension Curve", "Causality"].map((label, i) => (
          <button key={label} type="button" className="cbtn sm" aria-pressed={options[i]} onClick={() => setOptions((prev) => prev.map((val, j) => i === j ? !val : val))}>{label}</button>
        ))}
        {onCreate && <button type="button" className="cbtn sm pri" aria-expanded={composer} onClick={() => setComposer(!composer)}>+ New Event</button>}
      </div>
      {composer && (
        <form className="hw-sm-tl-compose" onSubmit={(ev) => {
          ev.preventDefault();
          const data = new FormData(ev.currentTarget);
          const name = String(data.get("event") ?? "").trim();
          if (!name) return;
          const kind: MarkerKind = data.get("kind") === "span" ? "span" : "point";
          const at = kind === "span" ? Math.min(head, 99) : head;
          onCreate?.({ name, kind, axis_start: at, axis_end: kind === "span" ? Math.min(100, at + 12) : at, summary: "", label: "", label_end: "", track: 0, side: -1, color: "", sort_order: placed.length, attrs: { lane: String(data.get("lane")) } });
          setComposer(false);
        }}>
          <input name="event" aria-label="Event title" placeholder="Event title" required autoFocus />
          <select name="kind" aria-label="Event type"><option value="point">Point</option><option value="span">Span</option></select>
          <select name="lane" aria-label="Lane">{model.lanes.map(({ key, label }) => <option key={key} value={key}>{label}</option>)}</select>
          <button className="cbtn pri">Add Event</button>
          <button type="button" className="cbtn" onClick={() => setComposer(false)}>Cancel</button>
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
            <button className="cbtn" disabled={categoryBusy}>Add Row</button>
            {categoryError && <span role="alert">{categoryError}</span>}
          </form>
        </details>
      )}
      <div className="hw-sm-tl-minimap">
        <strong>Book Pacing Map</strong>
        <div className="hw-sm-tl-mm" onPointerDown={moveWindow}>
          <svg viewBox="0 0 400 34" preserveAspectRatio="none" aria-hidden="true">
            {options[1] && <path className="hw-sm-tl-curve" d={curve} />}
            {bins.map((count, i) => count > 0 && <rect key={i} x={i * 10 + 2} y={32 - count * 26 / peak} width={6} height={count * 26 / peak} rx={1} />)}
          </svg>
          <div className="hw-sm-tl-window" style={{ left: pct(viewport.left), width: pct(viewport.span) }} />
          <input type="range" aria-label="Book viewport" min={0} max={Math.max(1, Math.ceil(100 - viewport.span))} value={Math.round(viewport.left)}
            disabled={factor === 1} onChange={(ev) => pan(Number(ev.currentTarget.value))} />
        </div>
      </div>
      <div className="hw-sm-tl-plot" ref={plot} role="region" aria-label="Timeline plot" tabIndex={0} onPointerDown={(ev) => {
        if (!(ev.target instanceof Element)) return;
        const control = ev.target.closest<HTMLElement>("[data-edge]");
        const marker = placed.find(({ id }) => id === Number(control?.closest<HTMLElement>("[data-event]")?.dataset.event));
        const edge = control?.dataset.edge;
        if (marker && (edge === "move" || edge === "start" || edge === "end")) begin(ev, marker, edge);
      }}>
        <div className="hw-sm-tl-grid" style={{ "--zoom": factor, "--step": pct(step) } as React.CSSProperties}>
          <div className="hw-sm-tl-ruler">
            <div className="hw-sm-tl-name hw-sm-tl-corner"><strong>Lanes ({model.lanes.length})</strong>{span && <small>Δ {roundAxis(end - start)} ticks</small>}</div>
            <div className="hw-sm-tl-scale" ref={axis}>
              <div className="hw-sm-tl-eras">
                {model.bands.map((band) => <div className={head >= band.start && (head < band.end || head === 100 && band.end === 100) ? "is-on" : ""} key={`${band.start}:${band.label}`}
                  title={`${band.label} · ${tick(band.start)}–${roundAxis(band.end)}`} style={{ left: pct(band.start), width: pct(band.end - band.start) }}>
                  <b>{band.label}</b><small>{tick(band.start)}–{roundAxis(band.end)}</small>
                </div>)}
              </div>
              <div className="hw-sm-tl-axis" onPointerDown={moveHead}>
                {Array.from({ length: Math.floor(100 / step) + 1 }, (_, i) => <span key={i} className={`hw-sm-tl-tick${i * step === 100 ? " is-end" : ""}`} style={{ left: pct(i * step) }}>{tick(i * step)}</span>)}
                {[...groups].map(([slot, list]) => {
                  const chapter = list[0];
                  return <div className="hw-sm-tl-chapter" key={slot} style={{ left: `clamp(0px, ${pct(chapter.axis)}, calc(100% - 44px))` }} onPointerDown={(ev) => ev.stopPropagation()}>
                    {list.length === 1
                      ? <button type="button" title={`${chapter.title} · ${tick(chapter.axis)}`} aria-current={chapterId === chapter.id ? "true" : undefined} onClick={() => openChapter(chapter.id, chapter.axis)}>Ch {chapter.number}</button>
                      : <select aria-label="Chapters at this position" value="" onChange={(ev) => {
                        const match = list.find(({ id }) => id === Number(ev.currentTarget.value));
                        if (match) openChapter(match.id, match.axis);
                      }}>
                        <option value="" disabled>Ch {chapter.number}+</option>
                        {list.map((ch) => <option key={ch.id} value={ch.id}>Ch {ch.number} · {ch.title}</option>)}
                      </select>}
                  </div>;
                })}
                {guideEdges.map(({ label, axis: at }, i) => <span className={`hw-sm-tl-tag${i === 0 && at > 12 || at > 88 ? " is-before" : ""}`} key={label} style={{ left: pct(at) }}>{label} {tick(at)}</span>)}
                <button type="button" className="hw-sm-tl-head" style={{ left: pct(head) }} aria-label={`Playhead ${tick(head)}`}
                  onKeyDown={(ev) => {
                    if (ev.key !== "ArrowLeft" && ev.key !== "ArrowRight") return;
                    ev.preventDefault();
                    onPlayhead?.(clamp(head + (ev.key === "ArrowLeft" ? -1 : 1), 0, 100));
                  }}>{tick(head)}</button>
              </div>
            </div>
          </div>
          <div className="hw-sm-tl-overlay" aria-hidden="true">
            {guideEdges.map(({ label, axis: at }) => <i key={label} className="hw-sm-tl-guide" style={{ left: pct(at) }} />)}
            <i className="hw-sm-tl-hair" style={{ left: pct(head) }} />
            {options[2] && viewport.width > 0 && <svg height={positions.height} viewBox={`0 0 ${viewport.width} ${positions.height}`} preserveAspectRatio="none">
              {model.edges.map(({ id, from, to, follows }) => {
                const a = positions.points.get(from);
                const b = positions.points.get(to);
                if (!a || !b) return null;
                const source = placed.find((item) => item.id === from)!;
                const target = placed.find((item) => item.id === to)!;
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
                {!lane.closed && <small>{lane.type}</small>}
              </div>
              <div className="hw-sm-tl-track" style={{ height: lane.height }}>
                {!lane.closed && lane.items.map((marker) => card(marker, positions.points.get(marker.id)?.row ?? 0, marker.axis_start, marker.axis_end))}
                {drag?.lane === lane.key && !lane.closed && card(drag.event, drag.row, drag.start, drag.end, true)}
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

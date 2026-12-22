import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from "react";
import { chapterReleaseLabel, chapterStatusLabel, flattenChapters, scheduleLabel } from "./format";
import { neighbourMove, type Slot } from "./treeOps";
import type { ChapterRow, StoryTree } from "./types";

export type MoveTarget = { beforeId?: number; afterId?: number; slot?: Slot };

type StructureTreeProps = {
  tree: StoryTree;
  variant: "binder" | "outline";
  currentId: number | null;
  onOpen: (id: number) => void;
  onMove: (id: number, target: MoveTarget) => void;
  onAddChapter: (title: string, slot: Slot | null) => void | Promise<void>;
  onAddVolume?: (title: string) => void | Promise<void>;
  onAddArc?: (volumeId: number, title: string) => void | Promise<void>;
  onRename?: (kind: "volume" | "arc", id: number, title: string) => void | Promise<void>;
  /** Overview: which chapter's schedule panel is open. */
  scheduleEditId?: number | null;
  onEditSchedule?: (id: number) => void;
  onSchedule?: (id: number, when: string) => void;
  onClearSchedule?: (id: number) => void;
  /** Home: same binder row, plus the release status the manuscript omits. */
  showRelease?: boolean;
};

type Hint = { id: number; pos: "before" | "after" } | { slot: string } | null;

function localScheduleInput(iso: string) {
  if (!iso) return "";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "";
  const pad = (value: number) => String(value).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function ChapterSchedulePanel({
  row,
  onSchedule,
  onClearSchedule,
  onClose,
}: {
  row: ChapterRow;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  onClose: () => void;
}) {
  const [when, setWhen] = useState(() => localScheduleInput(row.scheduled || row.released_at || ""));
  const published = row.status === "publish";
  if (published) {
    return (
      <div className="hw-sm-tree-schedule-inline" role="group" aria-label="Release date">
        <span className="hw-sm-tree-schedule-note">
          {row.released_at ? `Released ${scheduleLabel(row.released_at)}` : "Already published"}
        </span>
        <button type="button" className="hw-sm-textbtn" onClick={onClose}>
          Done
        </button>
      </div>
    );
  }
  return (
    <form
      className="hw-sm-tree-schedule-inline"
      onSubmit={(event) => {
        event.preventDefault();
        if (!when) return;
        onSchedule(row.id, when);
      }}
    >
      <input
        type="datetime-local"
        value={when}
        aria-label={`Release time for ${row.title || "chapter"}`}
        onChange={(event) => setWhen(event.target.value)}
      />
      <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={!when}>
        Save
      </button>
      {row.scheduled || row.status === "future" ? (
        <button type="button" className="hw-sm-textbtn" onClick={() => onClearSchedule(row.id)}>
          Clear
        </button>
      ) : null}
      <button type="button" className="hw-sm-textbtn" onClick={onClose}>
        Cancel
      </button>
    </form>
  );
}



function slotKey(slot: Slot) {
  return `${slot.volumeId}:${slot.arcId}`;
}

function collapsedKey(variant: string) {
  return `hw-sm-collapsed-${variant}`;
}

/** One inline field, one verb. Enter adds, Esc closes. */
function InlineAdd({ label, verb, placeholder, onAdd, autoOpen = false, onClose }: { label: string; verb: string; placeholder: string; onAdd: (title: string) => void | Promise<void>; autoOpen?: boolean; onClose?: () => void }) {
  const [open, setOpen] = useState(autoOpen);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  const input = useRef<HTMLInputElement | null>(null);
  useEffect(() => {
    if (open) input.current?.focus();
  }, [open]);
  if (!open) {
    return (
      <button type="button" className="hw-sm-tree-add" onClick={() => setOpen(true)}>
        {label}
      </button>
    );
  }
  const close = () => {
    setOpen(false);
    setValue("");
    onClose?.();
  };
  return (
    <form
      className="hw-sm-tree-addform"
      onSubmit={(event) => {
        event.preventDefault();
        const title = value.trim();
        if (!title || busy) return;
        setBusy(true);
        void Promise.resolve(onAdd(title)).finally(() => {
          setBusy(false);
          close();
        });
      }}
    >
      <input
        ref={input}
        value={value}
        placeholder={placeholder}
        aria-label={placeholder}
        onChange={(event) => setValue(event.target.value)}
        onKeyDown={(event) => {
          if (event.key === "Escape") {
            event.stopPropagation();
            close();
          }
        }}
        onBlur={() => {
          if (!value.trim()) close();
        }}
      />
      <button type="submit" className="hw-sm-btn" disabled={busy || !value.trim()}>{verb}</button>
    </form>
  );
}

function InlineTitle({ title, onSave }: { title: string; onSave?: (title: string) => void | Promise<void> }) {
  const [editing, setEditing] = useState(false);
  const [value, setValue] = useState(title);
  if (!onSave) return <span className="hw-sm-tree-label">{title}</span>;
  if (!editing) {
    return (
      <span className="hw-sm-tree-label" onDoubleClick={() => { setValue(title); setEditing(true); }} title="Double-click to rename">
        {title}
      </span>
    );
  }
  const commit = () => {
    setEditing(false);
    const next = value.trim();
    if (next && next !== title) void onSave(next);
    else setValue(title);
  };
  return (
    <input
      className="hw-sm-tree-rename"
      value={value}
      autoFocus
      aria-label="Rename"
      onChange={(event) => setValue(event.target.value)}
      onBlur={commit}
      onKeyDown={(event) => {
        if (event.key === "Enter") commit();
        if (event.key === "Escape") {
          event.stopPropagation();
          setValue(title);
          setEditing(false);
        }
      }}
    />
  );
}

export function StructureTree({ tree, variant, currentId, onOpen, onMove, onAddChapter, onAddVolume, onAddArc, onRename, scheduleEditId = null, onEditSchedule, onSchedule, onClearSchedule, showRelease = false }: StructureTreeProps) {
  const flat = flattenChapters(tree);
  const [insertAt, setInsertAt] = useState(0);
  const insertRef = useRef(0);
  const dragRows = useRef<number[]>([]);
  const [collapsed, setCollapsed] = useState<Record<string, boolean>>(() => {
    try {
      return JSON.parse(window.localStorage.getItem(collapsedKey(variant)) || "{}") as Record<string, boolean>;
    } catch {
      return {};
    }
  });
  const [dragId, setDragId] = useState<number | null>(null);
  const [dragPos, setDragPos] = useState<{ x: number; y: number } | null>(null);
  const [chapterQuery, setChapterQuery] = useState("");
  const treeRef = useRef<HTMLDivElement | null>(null);
  const [hint, setHint] = useState<Hint>(null);
  const outline = variant === "outline";
  const searchable = variant === "binder" && !showRelease;
  const normQuery = chapterQuery.trim().toLowerCase();

  function toggle(key: string) {
    setCollapsed((current) => {
      const next = { ...current, [key]: !current[key] };
      try {
        window.localStorage.setItem(collapsedKey(variant), JSON.stringify(next));
      } catch {
        /* storage full or blocked; collapse still works for this visit */
      }
      return next;
    });
  }

  function hintAt(x: number, y: number): Hint {
    const el = document.elementFromPoint(x, y) as HTMLElement | null;
    if (!el || !treeRef.current?.contains(el)) return null;
    const row = el.closest<HTMLElement>("[data-chapter-row]");
    if (row && treeRef.current.contains(row)) {
      const box = row.querySelector<HTMLElement>(".hw-sm-tree-chapter-main")?.getBoundingClientRect() || row.getBoundingClientRect();
      return { id: Number(row.dataset.chapterRow), pos: y < box.top + box.height / 2 ? "before" : "after" };
    }
    const group = el?.closest<HTMLElement>("[data-slot]");
    if (group?.dataset.slot && treeRef.current.contains(group)) return { slot: group.dataset.slot };
    return null;
  }

  function moveToHint(id: number, target: Hint) {
    if (!target || ("id" in target && target.id === id)) return;
    if ("id" in target) onMove(id, target.pos === "before" ? { beforeId: target.id } : { afterId: target.id });
    else {
      const [volumeId, arcId] = target.slot.split(":").map(Number);
      onMove(id, { slot: { volumeId, arcId } });
    }
  }

  function startDrag(event: PointerEvent<HTMLSpanElement>, id: number) {
    if (event.button !== 0) return;
    event.preventDefault();
    const handle = event.currentTarget;
    if (variant === "binder" && !showRelease) {
      const list = handle.closest(".hw-sm-tree-chapters");
      if (!list) return;
      const y0 = event.clientY;
      dragRows.current = [...list.querySelectorAll<HTMLElement>("li[data-chapter-row]")].map((row) => Number(row.dataset.chapterRow));
      let mids: number[] | null = null;
      const move = (ev: globalThis.PointerEvent) => {
        if (!mids) {
          if (Math.abs(ev.clientY - y0) < 4) return;
          mids = [...list.querySelectorAll<HTMLElement>("li[data-chapter-row]")].flatMap((row) => {
            if (Number(row.dataset.chapterRow) === id) return [];
            const rect = row.getBoundingClientRect();
            return [rect.top + rect.height / 2];
          });
        }
        setDragPos({ x: ev.clientX, y: ev.clientY });
        if (!list.contains(document.elementFromPoint(ev.clientX, ev.clientY))) {
          setDragId(id);
          setHint(hintAt(ev.clientX, ev.clientY));
          return;
        }
        setHint(null);
        let index = 0;
        for (const mid of mids) if (ev.clientY > mid) index += 1;
        insertRef.current = index;
        setDragId(id);
        setInsertAt(index);
      };
      const end = (ev: globalThis.PointerEvent) => {
        window.removeEventListener("pointermove", move);
        window.removeEventListener("pointerup", end);
        window.removeEventListener("pointercancel", end);
        const original = dragRows.current;
        const moved = mids != null;
        setDragId(null);
        setDragPos(null);
        setHint(null);
        if (!moved || ev.type === "pointercancel") return;
        if (!list.contains(document.elementFromPoint(ev.clientX, ev.clientY))) {
          moveToHint(id, hintAt(ev.clientX, ev.clientY));
          return;
        }
        const from = original.indexOf(id);
        const rest = original.filter((rowId) => rowId !== id);
        const index = Math.min(insertRef.current, rest.length);
        if (index === from || !rest.length) return;
        onMove(id, index >= rest.length ? { afterId: rest[rest.length - 1] } : { beforeId: rest[index] });
      };
      window.addEventListener("pointermove", move);
      window.addEventListener("pointerup", end);
      window.addEventListener("pointercancel", end);
      return;
    }
    handle.setPointerCapture(event.pointerId);
    setDragId(id);
    setDragPos({ x: event.clientX, y: event.clientY });
    const move = (ev: globalThis.PointerEvent) => {
      setDragPos({ x: ev.clientX, y: ev.clientY });
      const next = hintAt(ev.clientX, ev.clientY);
      if (next && "id" in next && next.id === id) setHint(null);
      else setHint(next);
    };
    const end = (ev: globalThis.PointerEvent) => {
      handle.removeEventListener("pointermove", move);
      handle.removeEventListener("pointerup", end);
      handle.removeEventListener("pointercancel", cancel);
      setDragId(null);
      setDragPos(null);
      setHint(null);
      moveToHint(id, hintAt(ev.clientX, ev.clientY));
    };
    const cancel = () => {
      handle.removeEventListener("pointermove", move);
      handle.removeEventListener("pointerup", end);
      handle.removeEventListener("pointercancel", cancel);
      setDragId(null);
      setDragPos(null);
      setHint(null);
    };
    handle.addEventListener("pointermove", move);
    handle.addEventListener("pointerup", end);
    handle.addEventListener("pointercancel", cancel);
  }

  function keyMove(event: KeyboardEvent<HTMLButtonElement>, id: number) {
    if (!event.altKey || (event.key !== "ArrowUp" && event.key !== "ArrowDown")) return;
    event.preventDefault();
    const target = neighbourMove(flat, id, event.key === "ArrowUp" ? -1 : 1);
    if (target) onMove(id, target);
  }

  function chapterRow(row: ChapterRow) {
    const current = row.id === currentId;
    const hinted = hint && "id" in hint && hint.id === row.id ? hint.pos : "";
    const classes = [
      "hw-sm-tree-chapter",
      current ? "is-current" : "",
      dragId === row.id ? "is-dragging" : "",
      hinted ? `is-drop-${hinted}` : "",
      scheduleEditId === row.id ? "is-scheduling" : "",
    ].filter(Boolean).join(" ");
    const number = flat.findIndex((item) => item.id === row.id) + 1;
    const release = chapterReleaseLabel(row);
    const showSchedule = !!onEditSchedule && (outline || showRelease);
    const words = row.word_count ? row.word_count.toLocaleString() : chapterStatusLabel(row.status);
    const releaseControl = !showRelease ? null : row.status === "publish" ? (
      <span className="hw-sm-tree-release is-static">{release}</span>
    ) : (
      <button
        type="button"
        className={`hw-sm-tree-release${scheduleEditId === row.id ? " is-open" : ""}`}
        aria-expanded={scheduleEditId === row.id}
        title="Edit release date"
        onClick={(event) => {
          event.stopPropagation();
          onEditSchedule?.(row.id);
        }}
      >
        {release}
      </button>
    );
    return (
      <li key={row.id} className={classes} data-chapter-row={row.id}>
        <div className="hw-sm-tree-chapter-main">
          <span
            className="hw-sm-tree-grip"
            aria-hidden="true"
            onPointerDown={(event) => startDrag(event, row.id)}
          >
            ⋮⋮
          </span>
          <button
            type="button"
            className="hw-sm-tree-open"
            aria-current={current ? "true" : undefined}
            aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
            onClick={() => onOpen(row.id)}
            onKeyDown={(event) => keyMove(event, row.id)}
          >
            <span className="hw-sm-tree-num">{number}</span>
            <span className="hw-sm-tree-title">{row.title || "Untitled chapter"}</span>
            {!outline && !showRelease ? (
              <span className="hw-sm-tree-meta">
                <i className={row.status === "publish" ? "sdot" : "sdot draft"} aria-hidden="true" />
                {words}
              </span>
            ) : null}
          </button>
          {!outline && showRelease ? (
            <span className="hw-sm-tree-meta hw-sm-tree-meta--release">
              <i className={row.status === "publish" ? "sdot" : "sdot draft"} aria-hidden="true" />
              {words}
              {releaseControl}
            </span>
          ) : null}
          {outline ? (
            <div className="hw-sm-tree-chapter-aside">
              <span className="hw-sm-tree-meta">
                {chapterStatusLabel(row.status)}
                {row.word_count ? ` · ${row.word_count.toLocaleString()} words` : ""}
              </span>
              {showSchedule ? (
                <button
                  type="button"
                  className={`hw-sm-tree-release${scheduleEditId === row.id ? " is-open" : ""}`}
                  aria-expanded={scheduleEditId === row.id}
                  title="Edit release date"
                  onClick={(event) => {
                    event.stopPropagation();
                    onEditSchedule?.(row.id);
                  }}
                >
                  {release}
                </button>
              ) : (
                <span className="hw-sm-tree-release is-static">{release}</span>
              )}
            </div>
          ) : null}
          <span className="hw-sm-tree-nudges" aria-label="Reorder chapter">
            <button
              type="button"
              className="hw-sm-tree-nudge"
              aria-label={`Move ${row.title || "chapter"} up`}
              disabled={number <= 1}
              onClick={(event) => {
                event.stopPropagation();
                const target = neighbourMove(flat, row.id, -1);
                if (target) onMove(row.id, target);
              }}
            >
              ↑
            </button>
            <button
              type="button"
              className="hw-sm-tree-nudge"
              aria-label={`Move ${row.title || "chapter"} down`}
              disabled={number >= flat.length}
              onClick={(event) => {
                event.stopPropagation();
                const target = neighbourMove(flat, row.id, 1);
                if (target) onMove(row.id, target);
              }}
            >
              ↓
            </button>
          </span>
        </div>
        {showSchedule && scheduleEditId === row.id && onSchedule && onClearSchedule ? (
          <ChapterSchedulePanel row={row} onSchedule={onSchedule} onClearSchedule={onClearSchedule} onClose={() => onEditSchedule?.(row.id)} />
        ) : null}
      </li>
    );
  }

  function shownRows(rows: ChapterRow[]) {
    const filtered = normQuery
      ? rows.filter((row) => {
          const idx = flat.findIndex((item) => item.id === row.id) + 1;
          return (row.title || "").toLowerCase().includes(normQuery) || String(idx) === normQuery;
        })
      : rows;
    if (variant !== "binder" || showRelease || dragId == null || !filtered.some((row) => row.id === dragId)) return filtered;
    const rest = filtered.filter((row) => row.id !== dragId);
    const dragged = filtered.find((row) => row.id === dragId);
    if (!dragged) return filtered;
    const index = Math.min(insertAt, rest.length);
    return [...rest.slice(0, index), dragged, ...rest.slice(index)];
  }

  function chapterList(rows: ChapterRow[], slot: Slot) {
    const key = slotKey(slot);
    const hinted = hint && "slot" in hint && hint.slot === key;
    return (
      <ul className={`hw-sm-tree-chapters${hinted ? " is-drop-end" : ""}`} data-slot={key}>
        {shownRows(rows).map(chapterRow)}
        {outline || showRelease ? (
          <li className="hw-sm-tree-insert">
            <InlineAdd label="Add chapter here" verb="Add" placeholder="Chapter title" onAdd={(title) => onAddChapter(title, slot)} />
          </li>
        ) : null}
      </ul>
    );
  }

  function group(key: string, label: string, kind: "volume" | "arc", id: number, body: ReactNode, count: number) {
    const closed = !!collapsed[key];
    const slot = kind === "arc" ? key.replace("arc-", "") : `${id}:0`;
    const hinted = hint && "slot" in hint && hint.slot === slot;
    return (
      <li className={`hw-sm-tree-group hw-sm-tree-group--${kind}${closed ? " is-collapsed" : ""}`} key={key}>
        <div className={`hw-sm-tree-head${hinted ? " is-drop-target" : ""}`} data-slot={slot}>
          <button type="button" className="hw-sm-tree-toggle" aria-expanded={!closed} aria-label={`${closed ? "Expand" : "Collapse"} ${label}`} onClick={() => toggle(key)} />
          <InlineTitle title={label} onSave={outline && onRename ? (title) => onRename(kind, id, title) : undefined} />
          {closed ? <span className="hw-sm-tree-meta">{count}</span> : null}
        </div>
        {closed ? null : body}
      </li>
    );
  }

  const volumes = tree.volumes || [];
  const ungrouped = tree.ungrouped || [];
  const draggedChapter = dragId ? flat.find((row) => row.id === dragId) : null;
  const hintLabel = (() => {
    if (!hint) return "";
    if ("id" in hint) {
      const target = flat.find((row) => row.id === hint.id);
      if (!target) return "";
      return `${hint.pos === "before" ? "Before" : "After"} "${target.title || "Untitled"}"`;
    }
    return "Move into group";
  })();
  const anyVisibleMatch = !normQuery || flat.some((row, idx) => (row.title || "").toLowerCase().includes(normQuery) || String(idx + 1) === normQuery);

  return (
    <div ref={treeRef} className={`hw-sm-tree hw-sm-tree--${variant}${dragId ? " is-dragging" : ""}`}>
      {searchable ? (
        <div className="hw-sm-tree-search">
          <input
            type="search"
            value={chapterQuery}
            placeholder="Search chapters…"
            aria-label="Search chapters"
            onChange={(event) => setChapterQuery(event.target.value)}
          />
        </div>
      ) : null}
      {!anyVisibleMatch ? (
        <p className="hw-sm-meta">No matching chapters.</p>
      ) : (
      <ul className="hw-sm-tree-root">
        {volumes.map((volume) => {
          const volumeTitle = volume.title || `Volume ${volume.number || ""}`.trim();
          const count = (volume.volume_only || []).length + (volume.arcs || []).reduce((sum, arc) => sum + (arc.chapters || []).length, 0);
          const body = (
            <ul className="hw-sm-tree-arcs">
              {(volume.arcs || []).map((arc) =>
                group(
                  `arc-${volume.id}:${arc.id}`,
                  arc.title || `Arc ${arc.number || ""}`.trim(),
                  "arc",
                  arc.id,
                  chapterList(arc.chapters || [], { volumeId: volume.id, arcId: arc.id }),
                  (arc.chapters || []).length,
                ),
              )}
              {(volume.volume_only || []).length || (outline && !(volume.arcs || []).length) ? (
                <li className="hw-sm-tree-loose">{chapterList(volume.volume_only || [], { volumeId: volume.id, arcId: 0 })}</li>
              ) : null}
              {onAddArc ? (
                <li className="hw-sm-tree-insert">
                  <InlineAdd label="Add arc" verb="Add" placeholder="Arc title" onAdd={(title) => onAddArc(volume.id, title)} />
                </li>
              ) : null}
            </ul>
          );
          return group(`vol-${volume.id}`, volumeTitle, "volume", volume.id, body, count);
        })}
        {ungrouped.length || !volumes.length || dragId ? (
          <li className="hw-sm-tree-loose">{chapterList(ungrouped, { volumeId: 0, arcId: 0 })}</li>
        ) : null}
      </ul>
      )}
      {draggedChapter && dragPos ? (
        <div
          className="hw-sm-drag-ghost"
          style={{ left: `${dragPos.x + 14}px`, top: `${dragPos.y - 16}px` }}
          aria-hidden="true"
        >
          <strong>{draggedChapter.title || "Untitled chapter"}</strong>
          {hintLabel ? <span>{hintLabel}</span> : null}
        </div>
      ) : null}
      {onAddVolume ? (
        <div className="hw-sm-tree-insert">
          <InlineAdd label="Add volume" verb="Add" placeholder="Volume title" onAdd={onAddVolume} />
        </div>
      ) : null}
      {!outline && !showRelease ? (
        <div className="hw-sm-tree-foot">
          <InlineAdd label="Add chapter" verb="Add" placeholder="Chapter title" onAdd={(title) => onAddChapter(title, null)} />
        </div>
      ) : null}
    </div>
  );
}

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
  return (
    <form
      className="hw-sm-tree-schedule-panel"
      onSubmit={(event) => {
        event.preventDefault();
        if (published) return;
        if (!when) return;
        onSchedule(row.id, when);
      }}
    >
      <p className="hw-sm-tree-schedule-lead">
        {published
          ? (row.released_at ? `Released ${scheduleLabel(row.released_at)}.` : "This chapter is already published.")
          : "Choose when this chapter should release."}
      </p>
      {!published ? (
        <>
          <label className="hw-sm-tree-schedule-field">
            <span>Release on</span>
            <input
              type="datetime-local"
              value={when}
              aria-label={`Release time for ${row.title || "chapter"}`}
              onChange={(event) => setWhen(event.target.value)}
            />
          </label>
          <div className="hw-sm-tree-schedule-actions">
            <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={!when}>
              Save date
            </button>
            {row.scheduled || row.status === "future" ? (
              <button type="button" className="hw-sm-textbtn" onClick={() => onClearSchedule(row.id)}>
                Clear
              </button>
            ) : null}
            <button type="button" className="hw-sm-textbtn" onClick={onClose}>
              Cancel
            </button>
          </div>
        </>
      ) : (
        <button type="button" className="hw-sm-textbtn" onClick={onClose}>
          Close
        </button>
      )}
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

export function StructureTree({ tree, variant, currentId, onOpen, onMove, onAddChapter, onAddVolume, onAddArc, onRename, scheduleEditId = null, onEditSchedule, onSchedule, onClearSchedule }: StructureTreeProps) {
  const flat = flattenChapters(tree);
  const [collapsed, setCollapsed] = useState<Record<string, boolean>>(() => {
    try {
      return JSON.parse(window.localStorage.getItem(collapsedKey(variant)) || "{}") as Record<string, boolean>;
    } catch {
      return {};
    }
  });
  const [dragId, setDragId] = useState<number | null>(null);
  const [hint, setHintState] = useState<Hint>(null);
  const hintRef = useRef<Hint>(null);
  const setHint = (next: Hint) => {
    hintRef.current = next;
    setHintState(next);
  };
  const outline = variant === "outline";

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
    const rows = Array.from(document.querySelectorAll<HTMLElement>("[data-chapter-row]"));
    let best: { id: number; pos: "before" | "after"; score: number } | null = null;
    for (const row of rows) {
      const id = Number(row.dataset.chapterRow || 0);
      if (!id) continue;
      const box = row.getBoundingClientRect();
      if (x < box.left - 48 || x > box.right + 48) continue;
      const mid = box.top + box.height / 2;
      const pos: "before" | "after" = y < mid ? "before" : "after";
      const inside = y >= box.top - 10 && y <= box.bottom + 10;
      const edge = pos === "before" ? box.top : box.bottom;
      const score = inside ? Math.abs(y - mid) * 0.15 : Math.abs(y - edge);
      if (!best || score < best.score) best = { id, pos, score };
    }
    if (best && best.score < 96) return { id: best.id, pos: best.pos };
    const el = document.elementFromPoint(x, y) as HTMLElement | null;
    const group = el?.closest<HTMLElement>("[data-slot]");
    if (group?.dataset.slot) return { slot: group.dataset.slot };
    return null;
  }

  function startDrag(event: PointerEvent<HTMLSpanElement>, id: number) {
    if (event.button !== 0) return;
    event.preventDefault();
    const handle = event.currentTarget;
    handle.setPointerCapture(event.pointerId);
    setDragId(id);
    const move = (ev: globalThis.PointerEvent) => {
      const next = hintAt(ev.clientX, ev.clientY);
      if (next && "id" in next && next.id === id) setHint(null);
      else setHint(next);
    };
    const end = () => {
      handle.removeEventListener("pointermove", move);
      handle.removeEventListener("pointerup", end);
      handle.removeEventListener("pointercancel", cancel);
      const last = hintRef.current;
      setDragId(null);
      setHint(null);
      if (!last) return;
      if ("id" in last) onMove(id, last.pos === "before" ? { beforeId: last.id } : { afterId: last.id });
      else {
        const [volumeId, arcId] = last.slot.split(":").map(Number);
        onMove(id, { slot: { volumeId, arcId } });
      }
    };
    const cancel = () => {
      handle.removeEventListener("pointermove", move);
      handle.removeEventListener("pointerup", end);
      handle.removeEventListener("pointercancel", cancel);
      setDragId(null);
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
    const showSchedule = outline && !!onEditSchedule;
    return (
      <li key={row.id} className={classes} data-chapter-row={row.id}>
        <div className="hw-sm-tree-chapter-main">
          <span
            className="hw-sm-tree-grip"
            aria-hidden="true"
            title="Drag to move"
            onPointerDown={(event) => startDrag(event, row.id)}
          />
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
            {outline ? (
              <span className="hw-sm-tree-meta">
                {chapterStatusLabel(row.status)}
                {row.word_count ? ` · ${row.word_count.toLocaleString()} words` : ""}
              </span>
            ) : row.status !== "publish" ? (
              <span className="hw-sm-tree-meta">{chapterStatusLabel(row.status)}</span>
            ) : null}
          </button>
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
          ) : outline ? (
            <span className="hw-sm-tree-release is-static">{release}</span>
          ) : null}
        </div>
        {outline && row.summary ? <p className="hw-sm-tree-summary">{row.summary}</p> : null}
        {showSchedule && scheduleEditId === row.id && onSchedule && onClearSchedule ? (
          <ChapterSchedulePanel row={row} onSchedule={onSchedule} onClearSchedule={onClearSchedule} onClose={() => onEditSchedule?.(row.id)} />
        ) : null}
      </li>
    );
  }

  function chapterList(rows: ChapterRow[], slot: Slot) {
    const key = slotKey(slot);
    const hinted = hint && "slot" in hint && hint.slot === key;
    return (
      <ul className={`hw-sm-tree-chapters${hinted ? " is-drop-end" : ""}`} data-slot={key}>
        {rows.map(chapterRow)}
        {outline ? (
          <li className="hw-sm-tree-insert">
            <InlineAdd label="Add chapter here" verb="Add" placeholder="Chapter title" onAdd={(title) => onAddChapter(title, slot)} />
          </li>
        ) : null}
      </ul>
    );
  }

  function group(key: string, label: string, kind: "volume" | "arc", id: number, body: ReactNode, count: number) {
    const closed = !!collapsed[key];
    return (
      <li className={`hw-sm-tree-group hw-sm-tree-group--${kind}${closed ? " is-collapsed" : ""}`} key={key}>
        <div className="hw-sm-tree-head" data-slot={kind === "arc" ? key.replace("arc-", "") : `${id}:0`}>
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

  return (
    <div className={`hw-sm-tree hw-sm-tree--${variant}${dragId ? " is-dragging" : ""}`}>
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
              {outline && onAddArc ? (
                <li className="hw-sm-tree-insert">
                  <InlineAdd label="Add arc" verb="Add" placeholder="Arc title" onAdd={(title) => onAddArc(volume.id, title)} />
                </li>
              ) : null}
            </ul>
          );
          return group(`vol-${volume.id}`, volumeTitle, "volume", volume.id, body, count);
        })}
        {ungrouped.length || !volumes.length ? (
          <li className="hw-sm-tree-loose">{chapterList(ungrouped, { volumeId: 0, arcId: 0 })}</li>
        ) : null}
      </ul>
      {outline && onAddVolume ? (
        <div className="hw-sm-tree-insert">
          <InlineAdd label="Add volume" verb="Add" placeholder="Volume title" onAdd={onAddVolume} />
        </div>
      ) : null}
      {!outline ? (
        <div className="hw-sm-tree-foot">
          <InlineAdd label="Add chapter" verb="Add" placeholder="Chapter title" onAdd={(title) => onAddChapter(title, null)} />
        </div>
      ) : null}
    </div>
  );
}

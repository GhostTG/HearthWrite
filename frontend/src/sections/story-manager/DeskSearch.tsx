import { useEffect, useMemo, useState } from "react";
import { CommandPalette, type CommandItem } from "../../shared/h3/CommandPalette";
import { postManager } from "./api";
import { useDesk } from "./deskContext";
import { focusDeskHref } from "./deskUrl";
import { flattenChapters } from "./format";
import type { SearchHit, StoryLink } from "./types";

function readHits(data: Record<string, unknown>): SearchHit[] {
  if (!Array.isArray(data.results)) return [];
  const hits: SearchHit[] = [];
  data.results.forEach((row) => {
    if (!row || typeof row !== "object") return;
    const hit = row as Record<string, unknown>;
    const id = Number(hit.id || 0);
    const kind = String(hit.kind || "");
    if (!id || !kind) return;
    hits.push({ kind, id, title: String(hit.title || "Untitled"), snippet: String(hit.snippet || "") });
  });
  return hits;
}

function sectionFor(kind: string) {
  if (kind === "chapter") return "Chapters";
  if (kind === "character") return "Characters";
  if (kind === "location") return "Places";
  if (kind === "plot_thread") return "Threads";
  if (kind === "world_entry") return "Lore";
  if (kind === "note") return "Notes";
  if (kind === "timeline_event") return "Timeline";
  if (kind === "map" || kind === "map_marker") return "Maps";
  if (kind === "outline_item" || kind === "outline_stage") return "Outline";
  return "Codex";
}

function rememberPalette() {
  const raw = document.documentElement.getAttribute("data-hw-palette") || "";
  const site = raw === "light" || raw === "sepia" ? "light" : "dark";
  try {
    window.localStorage.setItem("hw:sitePalette", site);
  } catch {
    /* storage blocked */
  }
}

function noteChapter(links: StoryLink[], id: number) {
  for (const link of links) {
    if (link.from_kind === "note" && link.from_id === id && link.to_kind === "chapter") return link.to_id;
    if (link.to_kind === "note" && link.to_id === id && link.from_kind === "chapter") return link.from_id;
  }
  return 0;
}

export function DeskSearch({
  onOpenShortcuts,
  placeholder = "Search chapters and codex",
  label = "Search chapters and codex",
  quiet = false,
}: {
  onOpenShortcuts: () => void;
  placeholder?: string;
  label?: string;
  quiet?: boolean;
}) {
  const desk = useDesk();
  const [query, setQuery] = useState("");
  const [remote, setRemote] = useState<SearchHit[]>([]);
  const storyId = desk.boot.storyId;
  const chapterId = desk.chapterId;
  const focusUrl = desk.boot.focusUrl || desk.payload.exits.focus || "";

  useEffect(() => {
    const q = query.trim();
    if (q.length < 2) return;
    let cancel = false;
    const timer = window.setTimeout(() => {
      void postManager(desk.boot, "hw_story_manager_search", { q })
        .then((data) => {
          if (!cancel) setRemote(readHits(data));
        })
        .catch(() => {
          if (!cancel) setRemote([]);
        });
    }, 200);
    return () => {
      cancel = true;
      window.clearTimeout(timer);
    };
  }, [desk.boot, query, storyId]);

  const items = useMemo(() => {
    const local: CommandItem[] = [];
    const seen = new Set<string>();
    const push = (kind: string, id: number, title: string, extra = "") => {
      const key = `${kind}:${id}`;
      if (seen.has(key)) {
        const existing = local.find((item) => item.id === key);
        if (existing && extra) existing.keywords = `${existing.keywords || ""} ${extra}`;
        return;
      }
      seen.add(key);
      local.push({
        id: key,
        label: title || "Untitled",
        section: sectionFor(kind),
        keywords: `${title} ${extra}`,
      });
    };
    flattenChapters(desk.payload.tree).forEach((row) => push("chapter", row.id, row.title, `${row.summary || ""} ${row.purpose || ""}`));
    desk.payload.entities.forEach((row) => {
      if (row.attrs?.kind === "axis_scale") return;
      push(row.entity_type, row.id, row.name, row.summary || "");
    });
    desk.payload.notes.forEach((row) => push("note", row.id, row.title, row.body || ""));
    const hits = query.trim().length < 2 ? [] : remote;
    hits.forEach((hit) => push(hit.kind, hit.id, hit.title, hit.snippet));
    return local;
  }, [desk.payload, query, remote]);

  function openHere(kind: string, id: number) {
    if (kind === "chapter") void desk.openChapter(id).catch(desk.fail);
    else if (kind === "timeline_event") {
      desk.openRecord(kind, id);
      desk.patch({ mode: "timeline", utility: null, zen: false });
    } else if (kind === "map" || kind === "map_marker") {
      desk.goMode("map", { entityId: id, railTab: "codex" });
    } else desk.openRecord(kind, id);
  }

  function pick(item: CommandItem) {
    if (item.id === "cmd-shortcuts") {
      onOpenShortcuts();
      return;
    }
    const [kind, raw] = item.id.split(":");
    const id = Number(raw || 0);
    if (!kind || !id) return;
    const embedded = (desk.boot.shell || "embedded") !== "focus";
    if (embedded && focusUrl) {
      rememberPalette();
      if (kind === "note") {
        const home = noteChapter(desk.payload.links, id) || chapterId;
        const href = focusDeskHref(focusUrl, { mode: "write", chapterId: home, entryId: null, utility: null });
        if (href) window.location.assign(`${href}&note=${id}`);
        return;
      }
      const mode = kind === "map" || kind === "map_marker" ? "map" : kind === "timeline_event" ? "timeline" : "write";
      const href = focusDeskHref(focusUrl, {
        mode,
        chapterId: kind === "chapter" ? id : chapterId,
        entryId: kind === "chapter" ? null : id,
        utility: null,
      });
      if (href) window.location.assign(href);
      return;
    }
    openHere(kind, id);
  }

  return (
    <CommandPalette
      quiet={quiet}
      label={label}
      placeholder={placeholder}
      items={items}
      onQuery={(next) => {
        setQuery(next);
        if (next.trim().length < 2) setRemote([]);
      }}
      onPick={pick}
    />
  );
}

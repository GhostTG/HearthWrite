import { useEffect, useMemo, useState } from "react";
import { CommandPalette, type CommandItem } from "../../shared/h3/CommandPalette";
import { postManager } from "./api";
import { useDesk } from "./deskContext";
import { flattenChapters } from "./format";
import type { DeskMode, SearchHit } from "./types";

const MODES: DeskMode[] = ["overview", "write", "outline", "timeline", "map"];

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

function named(query: string, label: string, fallback: string) {
  const name = query.trim();
  return { label: name ? `${label} ${name}` : label, name: name || fallback };
}

export function DeskSearch({
  onOpenShortcuts,
  placeholder = "Search",
  label = "Search chapters, codex, and commands",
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
  const manageUrl = desk.boot.manageUrl || desk.payload.exits.manage || "";
  const isFocus = (desk.boot.shell || "embedded") === "focus";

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
    const q = query.trim();
    const chapter = named(q, "New chapter", "Untitled chapter");
    const character = named(q, "New character", "Untitled character");
    const place = named(q, "New place", "Untitled place");
    const thread = named(q, "New thread", "Untitled thread");
    const note = named(q, "New note", "Untitled note");
    const commands: CommandItem[] = [
      { id: "go-overview", label: "Home", section: "Commands", keywords: "mode overview" },
      { id: "go-write", label: "Write", section: "Commands", keywords: "mode" },
      { id: "go-outline", label: "Outline", section: "Commands", keywords: "mode board" },
      { id: "go-timeline", label: "Timeline", section: "Commands", keywords: "mode board" },
      { id: "go-map", label: "Map", section: "Commands", keywords: "mode board" },
      { id: "add-chapter", label: chapter.label, section: "Commands", keywords: `add create chapter ${chapter.name}` },
      { id: "add-character", label: character.label, section: "Commands", keywords: `add create character ${character.name}` },
      { id: "add-location", label: place.label, section: "Commands", keywords: `add create location place ${place.name}` },
      { id: "add-thread", label: thread.label, section: "Commands", keywords: `add create thread plot ${thread.name}` },
      { id: "cmd-details", label: "Story details", section: "Commands", keywords: "settings" },
      { id: "cmd-publishing", label: "Release rhythm", section: "Commands", keywords: "cadence publishing" },
      { id: "cmd-import", label: "Import chapters", section: "Commands", keywords: "import" },
      { id: "cmd-shortcuts", label: "Shortcuts", section: "Commands", keywords: "keyboard" },
    ];
    if (chapterId) commands.push({ id: "add-note", label: note.label, section: "Commands", keywords: `add create note ${note.name}` });
    if (desk.payload.exits.public) commands.push({ id: "go-public", label: "View story", section: "Commands", keywords: "public" });
    if (!isFocus && desk.boot.focusEnabled !== false && focusUrl) commands.push({ id: "go-focus", label: "Full-screen desk", section: "Commands", keywords: "focus" });
    if (isFocus && manageUrl) commands.push({ id: "go-studio", label: "Exit to Studio", section: "Commands", keywords: "exit studio" });
    if (desk.payload.exits.stories) commands.push({ id: "go-stories", label: "My stories", section: "Commands", keywords: "stories" });
    if (!q) return commands;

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
    const hits = q.length < 2 ? [] : remote;
    hits.forEach((hit) => push(hit.kind, hit.id, hit.title, hit.snippet));
    return [...local, ...commands];
  }, [chapterId, desk.boot.focusEnabled, desk.payload, focusUrl, isFocus, manageUrl, query, remote]);

  function go(url: string) {
    if (url) window.location.assign(url);
  }

  function pick(item: CommandItem) {
    const name = query.trim();
    if (item.id.startsWith("go-") && MODES.some((mode) => item.id === `go-${mode}`)) {
      desk.goMode(item.id.slice(3) as DeskMode);
      return;
    }
    if (item.id === "add-chapter") {
      void desk.addChapter(name || "Untitled chapter", null).catch(desk.fail);
      return;
    }
    if (item.id === "add-character" || item.id === "add-location" || item.id === "add-thread") {
      const entityType = item.id === "add-character" ? "character" : item.id === "add-location" ? "location" : "plot_thread";
      const fallback = item.id === "add-character" ? "Untitled character" : item.id === "add-location" ? "Untitled place" : "Untitled thread";
      void desk.saveEntity({
        entity_type: entityType,
        name: name || fallback,
        summary: "",
        status: entityType === "plot_thread" ? "open" : "",
      }, true).catch(desk.fail);
      return;
    }
    if (item.id === "add-note" && chapterId) {
      void desk.saveChapterNote({ title: name || "Untitled note", body: "" }, chapterId)
        .then((saved) => {
          if (saved) desk.openRecord("note", saved.id);
        })
        .catch(desk.fail);
      return;
    }
    if (item.id === "cmd-details") {
      desk.patch({ utility: "details", zen: false });
      return;
    }
    if (item.id === "cmd-publishing") {
      desk.goMode("overview");
      window.setTimeout(() => document.getElementById("hw-sm-release-days")?.focus(), 0);
      return;
    }
    if (item.id === "cmd-import") {
      desk.patch({ utility: "import", zen: false });
      return;
    }
    if (item.id === "cmd-shortcuts") {
      onOpenShortcuts();
      return;
    }
    if (item.id === "go-public") go(desk.payload.exits.public);
    else if (item.id === "go-focus") go(focusUrl);
    else if (item.id === "go-studio") go(manageUrl);
    else if (item.id === "go-stories") go(desk.payload.exits.stories);
    else {
      const [kind, raw] = item.id.split(":");
      const id = Number(raw || 0);
      if (!kind || !id) return;
      if (kind === "chapter") void desk.openChapter(id).catch(desk.fail);
      else if (kind === "timeline_event") {
        desk.openRecord(kind, id);
        desk.patch({ mode: "timeline", utility: null, zen: false });
      } else if (kind === "map" || kind === "map_marker") {
        desk.goMode("map", { entityId: id, railTab: "codex" });
      } else desk.openRecord(kind, id);
    }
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

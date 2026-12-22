import { lazy, Suspense, useMemo, useState } from "react";
import { flattenChapters, kindLabel, noteChapterId, noteTitle, publicationLabel, relativeTime } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow, NoteRow } from "../types";
import { FeatureTag } from "./FeatureTag";
import { ComponentDossier } from "./ComponentDossier";
import NoteBody, { type NoteFormat } from "./NoteBody";
import "./story-pieces.css";

const RelationshipWeb = lazy(() => import("../bible/RelationshipWeb").then((m) => ({ default: m.RelationshipWeb })));
const CrossRefAudit = lazy(() => import("../bible/CrossRefAudit").then((m) => ({ default: m.CrossRefAudit })));

type PieceKind = "chapter" | "note" | "entity";

type Piece = {
  key: string;
  kind: PieceKind;
  id: number;
  title: string;
  blurb: string;
  typeLabel: string;
  groupId: string;
  folderId: number;
  mediaUrl?: string;
  attrs?: Record<string, string>;
  note?: NoteRow;
  entity?: EntityRow;
};

type Group = { id: string; label: string; items: Piece[] };

type BrowseLocation =
  | { kind: "root" }
  | { kind: "group"; groupId: string }
  | { kind: "folder"; folderId: number };

type Crumb = {
  id: string;
  label: string;
  target?: BrowseLocation;
};

const HIDDEN = new Set(["timeline_event", "map", "map_marker", "piece_folder"]);
const noteFormatting: NoteFormat[] = ["B", "I", "H2", "List", "Quote"];

function initialsFor(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return "?";
  return parts.slice(0, 2).map((part) => part[0]?.toUpperCase() || "").join("");
}

function FolderGlyph({ custom }: { custom?: boolean }) {
  return (
    <svg
      className={`hw-sm-folder-icon${custom ? " is-custom" : ""}`}
      viewBox="0 0 24 24"
      width="22"
      height="22"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <path d="M3 6.5A1.5 1.5 0 0 1 4.5 5h4.3a1.5 1.5 0 0 1 1.15.54l1.1 1.32a1.5 1.5 0 0 0 1.15.54h7.3A1.5 1.5 0 0 1 21 8.9v8.6a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Z" />
    </svg>
  );
}

function chapterPiece(row: { id: number; title: string; summary?: string; purpose?: string; status: string; word_count?: number }): Piece {
  const words = row.word_count ? `${row.word_count.toLocaleString()} words` : "";
  return {
    key: `chapter:${row.id}`,
    kind: "chapter",
    id: row.id,
    title: row.title || "Untitled chapter",
    blurb: [publicationLabel(row.status), words, row.summary || row.purpose || ""].filter(Boolean).join(" · "),
    typeLabel: "Chapter",
    groupId: "chapter",
    folderId: 0,
  };
}

function notePiece(row: NoteRow): Piece {
  const preview = document.createElement("template");
  preview.innerHTML = row.body;
  preview.content.querySelectorAll("script, style").forEach((node) => node.remove());
  return {
    key: `note:${row.id}`,
    kind: "note",
    id: row.id,
    title: noteTitle(row),
    blurb: preview.content.textContent?.trim().slice(0, 140) || "Empty note",
    typeLabel: "Note",
    groupId: "note",
    folderId: 0,
    note: row,
  };
}

function entityGroupId(row: EntityRow, knownCategories: Set<string>): string {
  if (row.entity_type === "character" || row.entity_type === "location" || row.entity_type === "plot_thread") {
    return row.entity_type;
  }
  if (row.entity_type === "world_entry") {
    const cat = row.attrs?.category || "";
    return knownCategories.has(cat) ? `world:${cat}` : "world:other";
  }
  if (row.entity_type === "outline_item" || row.entity_type === "outline_stage") {
    return "outline";
  }
  return row.entity_type;
}

function entityPiece(row: EntityRow, knownCategories: Set<string>): Piece {
  const parsedFolder = Number(row.attrs?.folder_id || 0);
  return {
    key: `entity:${row.id}`,
    kind: "entity",
    id: row.id,
    title: row.name || "Untitled",
    blurb: [row.summary, row.body].filter(Boolean).join(" ").trim(),
    typeLabel: row.entity_type === "world_entry" && row.attrs?.category ? row.attrs.category : kindLabel(row.entity_type),
    groupId: entityGroupId(row, knownCategories),
    folderId: Number.isFinite(parsedFolder) && parsedFolder > 0 ? parsedFolder : 0,
    mediaUrl: row.media_url,
    attrs: row.attrs,
    entity: row,
  };
}

function matches(piece: Piece, query: string) {
  if (!query) return true;
  return `${piece.title} ${piece.typeLabel} ${piece.attrs?.feature_tag || ""} ${piece.blurb}`.toLowerCase().includes(query);
}

function buildFolderChain(folderId: number, folderMap: Map<number, EntityRow>): EntityRow[] {
  const chain: EntityRow[] = [];
  const seen = new Set<number>();
  let cursor = folderMap.get(folderId);
  while (cursor && !seen.has(cursor.id)) {
    seen.add(cursor.id);
    chain.unshift(cursor);
    cursor = cursor.parent_id ? folderMap.get(cursor.parent_id) : undefined;
  }
  return chain;
}

function countFolderRecursive(
  folderId: number,
  childFolders: Map<number, EntityRow[]>,
  piecesByFolder: Map<number, Piece[]>,
  seen = new Set<number>(),
): number {
  if (seen.has(folderId)) return 0;
  seen.add(folderId);
  let total = (piecesByFolder.get(folderId) || []).length;
  for (const child of childFolders.get(folderId) || []) {
    total += countFolderRecursive(child.id, childFolders, piecesByFolder, seen);
  }
  return total;
}

export function StoryPieces({ onNewComponent }: { onNewComponent: () => void }) {
  const desk = useDesk();
  const { payload, categories, chapterHtml, loadedChapter, notesFocusId, entityId } = desk;
  const [query, setQuery] = useState("");
  const [view, setView] = useState<"list" | "web" | "audit">("list");
  const [location, setLocation] = useState<BrowseLocation>({ kind: "root" });
  const [openKey, setOpenKey] = useState("");
  const [creatingFolder, setCreatingFolder] = useState(false);
  const [folderDraft, setFolderDraft] = useState("");
  const [renamingFolder, setRenamingFolder] = useState(false);
  const [renameDraft, setRenameDraft] = useState("");
  const [folderBusy, setFolderBusy] = useState(false);
  const pinKey = `hw-sm-note-pins:${desk.boot.storyId}`;
  const [pinned, setPinned] = useState(() => {
    try {
      return new Set((window.localStorage.getItem(pinKey) || "").split(",").filter(Boolean).map(Number));
    } catch (error) {
      console.warn("Story Manager could not load note pins.", error);
      return new Set<number>();
    }
  });
  const chapters = useMemo(() => flattenChapters(payload.tree), [payload.tree]);

  function togglePin(id: number) {
    const next = new Set(pinned);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    try {
      window.localStorage.setItem(pinKey, [...next].join(","));
      setPinned(next);
    } catch (error) {
      desk.fail(error);
    }
  }

  const customFolders = useMemo(
    () => payload.entities
      .filter((row) => row.entity_type === "piece_folder")
      .slice()
      .sort((a, b) => a.name.localeCompare(b.name)),
    [payload.entities],
  );

  const folderMap = useMemo(() => {
    const map = new Map<number, EntityRow>();
    customFolders.forEach((folder) => map.set(folder.id, folder));
    return map;
  }, [customFolders]);

  const childFolders = useMemo(() => {
    const map = new Map<number, EntityRow[]>();
    customFolders.forEach((folder) => {
      const parent = folder.parent_id && folderMap.has(folder.parent_id) ? folder.parent_id : 0;
      const list = map.get(parent) || [];
      list.push(folder);
      map.set(parent, list);
    });
    return map;
  }, [customFolders, folderMap]);

  const groups = useMemo(() => {
    const known = new Set(categories);
    const entities = payload.entities.filter((row) => row.attrs?.kind !== "axis_scale" && !HIDDEN.has(row.entity_type));
    const byType = (type: string) => entities.filter((row) => row.entity_type === type).map((row) => entityPiece(row, known));
    const rows: Group[] = [
      { id: "character", label: "Characters", items: byType("character") },
      { id: "location", label: "Places", items: byType("location") },
      { id: "note", label: "Notes", items: payload.notes.slice().sort((a, b) => b.updated_at.localeCompare(a.updated_at)).map(notePiece) },
      { id: "chapter", label: "Chapters", items: chapters.map(chapterPiece) },
      ...(byType("plot_thread").length ? [{ id: "plot_thread", label: "Threads", items: byType("plot_thread") }] : []),
    ];
    for (const category of payload.index_categories || []) {
      const items = rows.find((row) => row.id === category.feature_type)?.items || [];
      const memberIds = new Set(category.items);
      rows.push({ id: `index:${category.id}`, label: category.name, items: items.filter((item) => memberIds.has(item.id)) });
    }
    categories.forEach((name) => {
      rows.push({
        id: `world:${name}`,
        label: name,
        items: entities.filter((row) => row.entity_type === "world_entry" && (row.attrs?.category || "") === name).map((row) => entityPiece(row, known)),
      });
    });
    const looseLore = entities.filter((row) => row.entity_type === "world_entry" && !known.has(row.attrs?.category || ""));
    if (looseLore.length) rows.push({ id: "world:other", label: "Other entries", items: looseLore.map((row) => entityPiece(row, known)) });
    const outline = entities.filter((row) => row.entity_type === "outline_item" || row.entity_type === "outline_stage");
    if (outline.length) rows.push({ id: "outline", label: "Outline", items: outline.map((row) => entityPiece(row, known)) });
    const used = new Set(["character", "location", "plot_thread", "world_entry", "outline_item", "outline_stage"]);
    const extras = new Map<string, EntityRow[]>();
    entities.forEach((row) => {
      if (used.has(row.entity_type)) return;
      const list = extras.get(row.entity_type) || [];
      list.push(row);
      extras.set(row.entity_type, list);
    });
    extras.forEach((list, type) => rows.push({ id: type, label: kindLabel(type), items: list.map((row) => entityPiece(row, known)) }));
    return rows;
  }, [categories, chapters, payload.entities, payload.index_categories, payload.notes]);

  const allPieces = useMemo(
    () => groups.filter((group) => !group.id.startsWith("index:")).flatMap((group) => group.items),
    [groups],
  );

  const piecesByFolder = useMemo(() => {
    const map = new Map<number, Piece[]>();
    allPieces.forEach((piece) => {
      if (!piece.folderId || !folderMap.has(piece.folderId)) return;
      const list = map.get(piece.folderId) || [];
      list.push(piece);
      map.set(piece.folderId, list);
    });
    return map;
  }, [allPieces, folderMap]);

  const activeLocation: BrowseLocation = useMemo(() => {
    if (location.kind === "folder" && !folderMap.has(location.folderId)) return { kind: "root" };
    if (location.kind === "group" && !groups.some((group) => group.id === location.groupId)) return { kind: "root" };
    return location;
  }, [folderMap, groups, location]);

  const selectedKey = entityId ? `entity:${entityId}` : notesFocusId ? `note:${notesFocusId}` : openKey;
  const open = allPieces.find((item) => item.key === selectedKey) || null;
  const entity = open?.kind === "entity" ? payload.entities.find((row) => row.id === open.id) : undefined;
  const activeCustomFolder = activeLocation.kind === "folder" ? folderMap.get(activeLocation.folderId) : undefined;

  const folderOptions = useMemo(
    () => customFolders.map((folder) => ({
      id: folder.id,
      label: buildFolderChain(folder.id, folderMap).map((row) => row.name).join(" / "),
    })),
    [customFolders, folderMap],
  );

  function navigateTo(next: BrowseLocation) {
    setOpenKey("");
    setLocation(next);
    setRenamingFolder(false);
    desk.patch({ entityId: null, notesFocusId: null });
  }

  function choose(item: Piece) {
    setOpenKey(item.key);
    if (item.kind !== "note") desk.patch({ notesFocusId: null });
    if (item.kind === "chapter") {
      desk.openRecord("chapter", item.id);
      return;
    }
    if (item.kind === "note") {
      desk.openRecord("note", item.id);
      return;
    }
    const row = payload.entities.find((entry) => entry.id === item.id);
    if (row) desk.openRecord(row.entity_type, row.id, row);
  }

  async function createFolder() {
    const name = folderDraft.trim();
    if (!name || folderBusy) return;
    setFolderBusy(true);
    try {
      const parentId = activeCustomFolder ? activeCustomFolder.id : 0;
      await desk.saveEntity({
        entity_type: "piece_folder",
        name,
        parent_id: parentId,
      }, false);
      setFolderDraft("");
      setCreatingFolder(false);
    } catch (error) {
      desk.fail(error);
    } finally {
      setFolderBusy(false);
    }
  }

  async function renameCurrentFolder() {
    const name = renameDraft.trim();
    if (!activeCustomFolder || !name || folderBusy) return;
    setFolderBusy(true);
    try {
      await desk.saveEntity({ ...activeCustomFolder, name }, false);
      setRenamingFolder(false);
    } catch (error) {
      desk.fail(error);
    } finally {
      setFolderBusy(false);
    }
  }

  async function deleteCurrentFolder() {
    if (!activeCustomFolder || folderBusy) return;
    const directChildren = childFolders.get(activeCustomFolder.id) || [];
    const directPieces = (piecesByFolder.get(activeCustomFolder.id) || []).map((piece) => piece.entity).filter((row): row is EntityRow => !!row);
    const parentTarget = activeCustomFolder.parent_id && folderMap.has(activeCustomFolder.parent_id) ? activeCustomFolder.parent_id : 0;
    const prompt = directChildren.length || directPieces.length
      ? `Delete folder "${activeCustomFolder.name}"? Items inside will stay in your story.`
      : `Delete folder "${activeCustomFolder.name}"?`;
    if (!window.confirm(prompt)) return;
    setFolderBusy(true);
    try {
      const updates: Array<Partial<EntityRow> & { entity_type: string; name: string }> = [
        ...directChildren.map((child) => ({ ...child, parent_id: parentTarget })),
        ...directPieces.map((entry) => ({
          ...entry,
          attrs: { ...entry.attrs, folder_id: parentTarget ? String(parentTarget) : "" },
        })),
      ];
      if (updates.length) await desk.saveEntities(updates);
      await desk.deleteEntity(activeCustomFolder.id);
      navigateTo(parentTarget ? { kind: "folder", folderId: parentTarget } : { kind: "root" });
    } catch (error) {
      desk.fail(error);
    } finally {
      setFolderBusy(false);
    }
  }

  async function assignEntityFolder(targetEntity: EntityRow, folderId: number) {
    if (folderBusy) return;
    setFolderBusy(true);
    try {
      await desk.saveEntity({
        ...targetEntity,
        attrs: { ...targetEntity.attrs, folder_id: folderId ? String(folderId) : "" },
      }, false);
    } catch (error) {
      desk.fail(error);
    } finally {
      setFolderBusy(false);
    }
  }

  const crumbs = useMemo<Crumb[]>(() => {
    const trail: Crumb[] = [{ id: "root", label: "Pieces", target: { kind: "root" } }];
    if (open) {
      if (activeLocation.kind === "folder" && activeCustomFolder) {
        buildFolderChain(activeCustomFolder.id, folderMap).forEach((folder) => {
          trail.push({ id: `folder:${folder.id}`, label: folder.name, target: { kind: "folder", folderId: folder.id } });
        });
      } else if (activeLocation.kind === "group") {
        const group = groups.find((row) => row.id === activeLocation.groupId);
        if (group) trail.push({ id: `group:${group.id}`, label: group.label, target: { kind: "group", groupId: group.id } });
      } else if (open.folderId && folderMap.has(open.folderId)) {
        buildFolderChain(open.folderId, folderMap).forEach((folder) => {
          trail.push({ id: `folder:${folder.id}`, label: folder.name, target: { kind: "folder", folderId: folder.id } });
        });
      } else {
        const group = groups.find((row) => row.id === open.groupId);
        if (group) trail.push({ id: `group:${group.id}`, label: group.label, target: { kind: "group", groupId: group.id } });
      }
      trail.push({ id: open.key, label: open.title });
      return trail;
    }
    if (activeLocation.kind === "folder" && activeCustomFolder) {
      const chain = buildFolderChain(activeCustomFolder.id, folderMap);
      chain.forEach((folder, index) => {
        trail.push({
          id: `folder:${folder.id}`,
          label: folder.name,
          target: index < chain.length - 1 ? { kind: "folder", folderId: folder.id } : undefined,
        });
      });
    } else if (activeLocation.kind === "group") {
      const group = groups.find((row) => row.id === activeLocation.groupId);
      if (group) trail.push({ id: `group:${group.id}`, label: group.label });
    }
    return trail;
  }, [activeCustomFolder, activeLocation, folderMap, groups, open]);

  const backTarget = crumbs.length > 1 ? crumbs[crumbs.length - 2]?.target : undefined;

  const needle = query.trim().toLowerCase();

  const visibleCustomFolders = useMemo(() => {
    if (needle) {
      return customFolders.filter((folder) => folder.name.toLowerCase().includes(needle));
    }
    if (activeLocation.kind === "root") return childFolders.get(0) || [];
    if (activeLocation.kind === "folder") return childFolders.get(activeLocation.folderId) || [];
    return [];
  }, [activeLocation, childFolders, customFolders, needle]);

  const visibleGroupFolders = useMemo(() => {
    if (activeLocation.kind !== "root" && !needle) return [];
    const base = groups.filter((group) => group.items.length > 0 || group.id.startsWith("world:"));
    if (!needle) return base;
    return base.filter((group) => group.label.toLowerCase().includes(needle));
  }, [activeLocation.kind, groups, needle]);

  const visiblePieces = useMemo(() => {
    if (needle) {
      return allPieces.filter((piece) => matches(piece, needle));
    }
    if (activeLocation.kind === "root") {
      return allPieces;
    }
    if (activeLocation.kind === "group") {
      const group = groups.find((row) => row.id === activeLocation.groupId);
      if (!group) return [];
      if (group.id === "note") {
        return [
          ...group.items.filter((item) => pinned.has(item.id)),
          ...group.items.filter((item) => !pinned.has(item.id)),
        ];
      }
      return group.items;
    }
    return piecesByFolder.get(activeLocation.folderId) || [];
  }, [activeLocation, allPieces, groups, needle, piecesByFolder, pinned]);

  const assignableEntities = useMemo(() => {
    if (!activeCustomFolder) return [];
    return payload.entities
      .filter((row) => row.attrs?.kind !== "axis_scale" && !HIDDEN.has(row.entity_type) && Number(row.attrs?.folder_id || 0) !== activeCustomFolder.id)
      .sort((a, b) => a.name.localeCompare(b.name));
  }, [activeCustomFolder, payload.entities]);

  const totalFolders = visibleCustomFolders.length + visibleGroupFolders.length;

  return (
    <div className="hw-sm-pieces">
      <header className="hw-sm-pieces-head">
        <div className="hw-sm-pieces-line">
          <h2>Pieces</h2>
          <div className="seg" role="tablist" aria-label="Pieces view">
            {([["list", "Entries"], ["web", "Relationship web"], ["audit", "Audit"]] as const).map(([id, label]) => (
              <button
                key={id}
                type="button"
                role="tab"
                aria-selected={view === id}
                className={view === id ? "on" : undefined}
                onClick={() => setView(id)}
              >
                {label}
              </button>
            ))}
          </div>
          <div className="hw-sm-pieces-actions">
            {view === "list" && (
              <>
                <input
                  type="search"
                  value={query}
                  placeholder="Search pieces"
                  aria-label="Search pieces"
                  onChange={(event) => setQuery(event.target.value)}
                />
                <button
                  type="button"
                  className="hw-sm-btn"
                  aria-expanded={creatingFolder}
                  onClick={() => {
                    setCreatingFolder((prev) => !prev);
                    setRenamingFolder(false);
                  }}
                >
                  + New folder
                </button>
              </>
            )}
            <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onNewComponent}>+ New component</button>
          </div>
        </div>

        {view === "list" && crumbs.length > 1 && (
          <div className="hw-sm-pieces-dirbar">
            <nav className="hw-sm-pieces-crumbs" aria-label="Directory">
              {backTarget && (
                <button
                  type="button"
                  className="hw-sm-crumb-back"
                  onClick={() => navigateTo(backTarget)}
                  aria-label={`Back to ${crumbs[crumbs.length - 2]?.label || "Pieces"}`}
                >
                  ←
                </button>
              )}
              <ol>
                {crumbs.map((crumb, index) => {
                  const isLast = index === crumbs.length - 1;
                  return (
                    <li key={crumb.id}>
                      {index > 0 && <span className="hw-sm-crumb-sep" aria-hidden="true">/</span>}
                      {crumb.target && !isLast ? (
                        <button type="button" className="hw-sm-crumb-link" onClick={() => navigateTo(crumb.target!)}>
                          {crumb.label}
                        </button>
                      ) : (
                        <span className="hw-sm-crumb-current" aria-current="page">{crumb.label}</span>
                      )}
                    </li>
                  );
                })}
              </ol>
            </nav>

            <div className="hw-sm-pieces-dirtools">
              {entity && customFolders.length > 0 && (
                <label className="hw-sm-folder-select">
                  <span>Folder</span>
                  <select
                    aria-label="Assign folder"
                    disabled={folderBusy}
                    value={Number(entity.attrs?.folder_id || 0) || ""}
                    onChange={(event) => void assignEntityFolder(entity, Number(event.target.value || 0))}
                  >
                    <option value="">None</option>
                    {folderOptions.map((opt) => (
                      <option key={opt.id} value={opt.id}>{opt.label}</option>
                    ))}
                  </select>
                </label>
              )}
              {!open && activeCustomFolder && (
                <>
                  {assignableEntities.length > 0 && (
                    <select
                      className="hw-sm-folder-add"
                      aria-label="Add component to folder"
                      disabled={folderBusy}
                      value=""
                      onChange={(event) => {
                        const target = assignableEntities.find((row) => row.id === Number(event.target.value));
                        if (target) void assignEntityFolder(target, activeCustomFolder.id);
                      }}
                    >
                      <option value="">+ Add to folder…</option>
                      {assignableEntities.map((row) => (
                        <option key={row.id} value={row.id}>{row.name}</option>
                      ))}
                    </select>
                  )}
                  <button
                    type="button"
                    className="hw-sm-textbtn"
                    onClick={() => {
                      setRenameDraft(activeCustomFolder.name);
                      setRenamingFolder((prev) => !prev);
                      setCreatingFolder(false);
                    }}
                  >
                    Rename
                  </button>
                  <button type="button" className="hw-sm-textbtn" disabled={folderBusy} onClick={() => void deleteCurrentFolder()}>
                    Delete
                  </button>
                </>
              )}
            </div>
          </div>
        )}

        {view === "list" && creatingFolder && (
          <form
            className="hw-sm-folder-form"
            onSubmit={(event) => {
              event.preventDefault();
              void createFolder();
            }}
          >
            <input
              type="text"
              autoFocus
              maxLength={80}
              value={folderDraft}
              placeholder={activeCustomFolder ? `New subfolder in ${activeCustomFolder.name}` : "Folder name"}
              aria-label="Folder name"
              disabled={folderBusy}
              onChange={(event) => setFolderDraft(event.target.value)}
            />
            <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={folderBusy || !folderDraft.trim()}>
              {folderBusy ? "Creating…" : "Create"}
            </button>
            <button type="button" className="hw-sm-btn" disabled={folderBusy} onClick={() => { setCreatingFolder(false); setFolderDraft(""); }}>
              Cancel
            </button>
          </form>
        )}

        {view === "list" && renamingFolder && activeCustomFolder && (
          <form
            className="hw-sm-folder-form"
            onSubmit={(event) => {
              event.preventDefault();
              void renameCurrentFolder();
            }}
          >
            <input
              type="text"
              autoFocus
              maxLength={80}
              value={renameDraft}
              placeholder="Folder name"
              aria-label="Rename folder"
              disabled={folderBusy}
              onChange={(event) => setRenameDraft(event.target.value)}
            />
            <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={folderBusy || !renameDraft.trim()}>
              {folderBusy ? "Saving…" : "Save"}
            </button>
            <button type="button" className="hw-sm-btn" disabled={folderBusy} onClick={() => setRenamingFolder(false)}>
              Cancel
            </button>
          </form>
        )}
      </header>

      {view === "web" ? (
        <Suspense fallback={<p className="hw-sm-pieces-empty" role="status">Loading relationship web…</p>}>
          <RelationshipWeb
            onOpenEntity={(kind, id) => {
              setView("list");
              setOpenKey(`entity:${id}`);
              desk.openRecord(kind, id);
            }}
          />
        </Suspense>
      ) : view === "audit" ? (
        <Suspense fallback={<p className="hw-sm-pieces-empty" role="status">Running cross-reference audit…</p>}>
          <CrossRefAudit
            onOpenEntity={(kind, id) => {
              setView("list");
              setOpenKey(`entity:${id}`);
              desk.openRecord(kind, id);
            }}
          />
        </Suspense>
      ) : (
        <div className="hw-sm-pieces-stage">
          {entity ? (
            <ComponentDossier key={entity.id} entity={entity} />
          ) : open?.note ? (
            <NoteReader key={open.key} note={open.note} pinned={pinned.has(open.id)} onPin={() => togglePin(open.id)} />
          ) : open ? (
            <PieceReader
              key={open.key}
              piece={open}
              chapterHtml={open.kind === "chapter" && loadedChapter === open.id ? chapterHtml : ""}
              chapterReady={open.kind === "chapter" && loadedChapter === open.id}
            />
          ) : (
            <div className="hw-sm-pieces-browser" aria-label="Pieces browser">
              {totalFolders > 0 && (
                <section className="hw-sm-pieces-section" aria-label="Folders">
                  <div className="hw-sm-pieces-section-head">
                    <h3>Folders</h3>
                    <span>{totalFolders}</span>
                  </div>
                  <div className="hw-sm-pieces-folders">
                    {visibleCustomFolders.map((folder) => {
                      const count = countFolderRecursive(folder.id, childFolders, piecesByFolder);
                      return (
                        <button
                          key={`folder:${folder.id}`}
                          type="button"
                          className="hw-sm-folder-card is-custom"
                          onClick={() => navigateTo({ kind: "folder", folderId: folder.id })}
                        >
                          <FolderGlyph custom />
                          <span className="hw-sm-folder-copy">
                            <strong>{folder.name}</strong>
                            <small>{count === 1 ? "1 item" : `${count} items`}</small>
                          </span>
                        </button>
                      );
                    })}
                    {visibleGroupFolders.map((group) => (
                      <button
                        key={`group:${group.id}`}
                        type="button"
                        className="hw-sm-folder-card"
                        onClick={() => navigateTo({ kind: "group", groupId: group.id })}
                      >
                        <FolderGlyph />
                        <span className="hw-sm-folder-copy">
                          <strong>{group.label}</strong>
                          <small>{group.items.length === 1 ? "1 item" : `${group.items.length} items`}</small>
                        </span>
                      </button>
                    ))}
                  </div>
                </section>
              )}

              <section className="hw-sm-pieces-section" aria-label="Components">
                <div className="hw-sm-pieces-section-head">
                  <h3>{activeLocation.kind === "root" && !needle ? "All components" : "Components"}</h3>
                  <span>{visiblePieces.length}</span>
                </div>
                {visiblePieces.length === 0 ? (
                  <p className="hw-sm-pieces-empty">
                    {needle ? "Nothing matches." : "No components here yet."}
                  </p>
                ) : (
                  <div className="hw-sm-pieces-grid">
                    {visiblePieces.map((item) => {
                      const attached = item.note ? chapters.find((chapter) => chapter.id === noteChapterId(payload.links, item.id)) : undefined;
                      const isPinned = item.kind === "note" && pinned.has(item.id);
                      const folderName = item.folderId ? folderMap.get(item.folderId)?.name : undefined;
                      return (
                        <button
                          key={item.key}
                          type="button"
                          className="hw-sm-piece-card"
                          onClick={() => choose(item)}
                        >
                          <div className="hw-sm-piece-card-top">
                            <span className={`hw-sm-piece-badge${item.mediaUrl ? " has-img" : ""}`} aria-hidden="true">
                              {item.mediaUrl ? <img src={item.mediaUrl} alt="" /> : initialsFor(item.title)}
                            </span>
                            <div className="hw-sm-piece-card-head">
                              <strong>{item.title}</strong>
                              <span className="hw-sm-piece-card-meta">
                                <span>{item.typeLabel}</span>
                                {folderName && activeLocation.kind !== "folder" && <span>· {folderName}</span>}
                                {isPinned && <span>· Pinned</span>}
                                {item.note?.updated_at && <span>· {relativeTime(item.note.updated_at)}</span>}
                              </span>
                            </div>
                          </div>
                          {item.attrs?.feature_tag && (
                            <div className="hw-sm-piece-card-tags">
                              <FeatureTag attrs={item.attrs} />
                            </div>
                          )}
                          {item.blurb && <p className="hw-sm-pieces-excerpt">{item.blurb}</p>}
                          {attached && <small className="hw-sm-piece-card-foot">{attached.title || "Untitled chapter"}</small>}
                        </button>
                      );
                    })}
                  </div>
                )}
              </section>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

function PieceReader({
  piece,
  chapterHtml,
  chapterReady,
}: {
  piece: Piece | null;
  chapterHtml: string;
  chapterReady: boolean;
}) {
  const desk = useDesk();
  if (!piece) return null;
  if (piece.kind === "chapter") {
    const row = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === piece.id);
    return (
      <article className="hw-sm-pieces-read">
        <header className="hw-sm-chapter-sheet-head">
          <div className="hw-sm-chapter-sheet-copy">
            <h2>{row?.title || piece.title}</h2>
            <p className="hw-sm-pieces-meta">{row ? chapterPiece(row).blurb : piece.blurb}</p>
          </div>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => desk.goMode("write")}>Edit Chapter</button>
        </header>
        <label className="hw-sm-field">
          <span>Summary</span>
          <textarea
            key={`${piece.id}:${row?.summary || ""}`}
            defaultValue={row?.summary || ""}
            aria-label="Chapter summary"
            onBlur={(event) => {
              if (!row || event.target.value === (row.summary || "")) return;
              void desk.saveChapterMeta(piece.id, event.target.value).catch(desk.fail);
            }}
          />
        </label>
        {chapterReady ? (
          <div className="hw-sm-page-preview">
            <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: chapterHtml || "<p>This chapter is empty.</p>" }} />
          </div>
        ) : <p className="hw-sm-pieces-empty">Opening the chapter…</p>}
      </article>
    );
  }
  return null;
}

function NoteReader({ note, pinned, onPin }: { note: NoteRow; pinned: boolean; onPin: () => void }) {
  const desk = useDesk();
  const [draft, setDraft] = useState(note);
  const [busy, setBusy] = useState(false);
  const [command, setCommand] = useState<{ format: NoteFormat }>();
  const attached = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === noteChapterId(desk.payload.links, note.id));
  async function save() {
    setBusy(true);
    try {
      const saved = await desk.saveChapterNote(draft);
      if (!saved) throw new Error("The saved note could not be loaded.");
      setDraft(saved);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="hw-sm-pieces-read hw-sm-note-studio" onSubmit={(event) => { event.preventDefault(); void save(); }}>
      <div className="hw-sm-pieces-line hw-sm-note-bar">
        <div className="hw-sm-pieces-segments" role="group" aria-label="Note formatting">
          {noteFormatting.map((format) => (
            <button key={format} type="button" disabled={busy} aria-label={format === "B" ? "Bold" : format === "I" ? "Italic" : format === "H2" ? "Heading" : format}
              onMouseDown={(event) => event.preventDefault()} onClick={() => setCommand({ format })}>{format}</button>
          ))}
        </div>
        <div className="hw-sm-pieces-actions">
          <button type="button" className="hw-sm-btn" aria-pressed={pinned} onClick={onPin}>{pinned ? "Unpin" : "Pin"}</button>
          <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => desk.deleteNote(note)}>Delete</button>
          <button className="hw-sm-btn" disabled={busy || (draft.title === note.title && draft.body === note.body)}>{busy ? "Saving…" : "Save"}</button>
        </div>
      </div>
      <input className="hw-sm-pieces-title" aria-label="Note title" placeholder="Untitled note" readOnly={busy} value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
      <div className="hw-sm-pieces-meta">
        {attached && <span>{attached.title || "Untitled chapter"} · </span>}
        {note.updated_at && <span>Edited {relativeTime(note.updated_at)}</span>}
      </div>
      <div inert={busy}><NoteBody body={draft.body} command={command} onChange={(body) => setDraft((current) => ({ ...current, body }))} /></div>
    </form>
  );
}

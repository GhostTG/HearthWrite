import { lazy, Suspense, useMemo, useState } from "react";
import { flattenChapters, kindLabel, noteChapterId, relativeTime } from "../format";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { FeatureTag } from "./FeatureTag";
import { ComponentDossier } from "./ComponentDossier";
import "./story-pieces.css";

const RelationshipWeb = lazy(() => import("../bible/RelationshipWeb").then((m) => ({ default: m.RelationshipWeb })));
const CrossRefAudit = lazy(() => import("../bible/CrossRefAudit").then((m) => ({ default: m.CrossRefAudit })));

import { buildFolderChain, chapterPiece, countFolderRecursive, entityPiece, HIDDEN, initialsFor, matches, notePiece, type BrowseLocation, type Crumb, type Group, type Piece } from "./storyPiecesData";
import { FolderGlyph, NoteReader, PieceReader } from "./StoryPiecesReaders";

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

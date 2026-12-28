import { kindLabel, noteTitle, publicationLabel } from "../format";
import type { EntityRow, NoteRow } from "../types";

type PieceKind = "chapter" | "note" | "entity";

export type Piece = {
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

export type Group = { id: string; label: string; items: Piece[] };

export type BrowseLocation =
  | { kind: "root" }
  | { kind: "group"; groupId: string }
  | { kind: "folder"; folderId: number };

export type Crumb = {
  id: string;
  label: string;
  target?: BrowseLocation;
};

export const HIDDEN = new Set(["timeline_event", "map", "map_marker", "piece_folder"]);

export function initialsFor(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return "?";
  return parts.slice(0, 2).map((part) => part[0]?.toUpperCase() || "").join("");
}

export function chapterPiece(row: { id: number; title: string; summary?: string; purpose?: string; status: string; word_count?: number }): Piece {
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

export function notePiece(row: NoteRow): Piece {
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

export function entityPiece(row: EntityRow, knownCategories: Set<string>): Piece {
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

export function matches(piece: Piece, query: string) {
  if (!query) return true;
  return `${piece.title} ${piece.typeLabel} ${piece.attrs?.feature_tag || ""} ${piece.blurb}`.toLowerCase().includes(query);
}

export function buildFolderChain(folderId: number, folderMap: Map<number, EntityRow>): EntityRow[] {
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

export function countFolderRecursive(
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



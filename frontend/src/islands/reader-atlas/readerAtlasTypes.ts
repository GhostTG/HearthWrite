import type { MapPoint } from "../../sections/story-manager/views/mapMarkers";

export interface ReaderAtlasOpenIntent {
  mapId?: number;
  spoilerSafe?: boolean;
  chapterOrder?: number;
  markerId?: number;
  pinSlug?: string;
}

export interface ReaderAtlasBootstrap {
  storyId: number;
  ajaxUrl: string;
  nonce: string;
  maxPublished: number;
  readerProgress: number;
  initialIntent?: ReaderAtlasOpenIntent;
}

export interface ReaderAtlasChapter {
  id: number;
  order: number;
  title: string;
  url: string;
}

export interface ReaderAtlasLocation {
  id: number;
  name: string;
  summary: string;
}

export interface ReaderAtlasMarkerAttrs {
  icon?: string;
  color?: string;
  swatch?: string;
  curve?: string;
  line_style?: string;
  font_size?: string;
  font_style?: string;
  rotation?: number | string;
  label_curve?: number | string;
  label?: string;
}

export interface ReaderAtlasMarker {
  id: number;
  slug?: string;
  name: string;
  summary?: string;
  kind: "pin" | "region" | "route" | "label";
  x: number;
  y: number;
  points: MapPoint[];
  attrs: ReaderAtlasMarkerAttrs;
  location: ReaderAtlasLocation | null;
  chapters: ReaderAtlasChapter[];
}

export interface ReaderAtlasMapAttrs {
  base?: string;
  preset?: string;
  seed?: string;
  map_style?: string;
  map_setting?: string;
  map_lighting?: string;
  map_theme?: string;
  climate?: string;
  sea_level?: string;
  floor?: number | string;
  floor_level?: number | string;
  scale_km?: number;
  scaleKm?: number;
  portal_id?: number | string;
  image_url?: string;
  layers?: unknown;
  features?: unknown;
  sculpt_ops?: unknown;
  sketch?: unknown;
  temporal_enabled?: boolean;
}

export interface ReaderAtlasMap {
  id: number;
  parent_id: number;
  name: string;
  summary: string;
  media_url: string;
  sort_order: number;
  attrs: ReaderAtlasMapAttrs;
  markers: ReaderAtlasMarker[];
}

export interface ReaderAtlasPayload {
  story_id: number;
  max_published_chapter: number;
  reader_max_chapter: number;
  effective_max_chapter: number;
  chapters: ReaderAtlasChapter[];
  maps: ReaderAtlasMap[];
}

export type ReaderMarkerKindFilter = "all" | "pin" | "region" | "route";

/** Walk `parent_id` links from `active` up to the root map (cycle-safe). */
export function buildReaderMapBreadcrumb(
  maps: readonly ReaderAtlasMap[],
  active: ReaderAtlasMap | null,
): ReaderAtlasMap[] {
  if (!active) return [];
  const byId = new Map(maps.map((m) => [m.id, m]));
  const chain: ReaderAtlasMap[] = [];
  const seen = new Set<number>();
  let cur: ReaderAtlasMap | undefined = active;
  while (cur && !seen.has(cur.id)) {
    chain.unshift(cur);
    seen.add(cur.id);
    cur = cur.parent_id > 0 ? byId.get(cur.parent_id) : undefined;
  }
  return chain;
}

/** Find a shared child submap linked to a specific portal marker ID on a parent map. */
export function findPortalChildMap(
  maps: readonly ReaderAtlasMap[],
  parentMapId: number,
  markerId: number,
): ReaderAtlasMap | null {
  for (const m of maps) {
    if (m.parent_id !== parentMapId) continue;
    const pid = Number(m.attrs?.portal_id ?? 0);
    if (pid > 0 && pid === markerId) return m;
  }
  return null;
}

/** Search across all shared maps by marker/location name or summary. */
export function searchReaderMarkers(
  maps: readonly ReaderAtlasMap[],
  query: string,
  kindFilter: ReaderMarkerKindFilter,
): Array<{ map: ReaderAtlasMap; marker: ReaderAtlasMarker }> {
  const q = query.trim().toLowerCase();
  const hits: Array<{ map: ReaderAtlasMap; marker: ReaderAtlasMarker }> = [];
  for (const map of maps) {
    for (const marker of map.markers) {
      if (kindFilter !== "all" && marker.kind !== kindFilter) continue;
      if (q) {
        const hay = `${marker.name} ${marker.summary ?? ""} ${marker.attrs?.label ?? ""} ${marker.location?.name ?? ""} ${marker.location?.summary ?? ""} ${map.name}`.toLowerCase();
        if (!hay.includes(q)) continue;
      }
      hits.push({ map, marker });
      if (hits.length >= 24) return hits;
    }
  }
  return hits;
}

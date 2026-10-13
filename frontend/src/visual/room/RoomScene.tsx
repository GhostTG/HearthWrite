import { RoomDefs, useHwRoomFlag } from "./RoomDefs";
import "./room-scene.css";
import sceneHome from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/scene-home.svg?raw";
import sceneHomePhone from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/scene-home-phone.svg?raw";
import manifestRaw from "../../../../wp-content/themes/kadence-child/assets/room/dist/manifest.json?raw";

export type RoomSceneId = "home" | "home-phone";

export type RoomSceneRect = {
  id: string;
  x: number;
  y: number;
  w: number;
  h: number;
};

export type RoomSceneProps = {
  scene: RoomSceneId;
  layers?: readonly string[];
  reserved?: readonly RoomSceneRect[];
};

const SOURCES: Record<RoomSceneId, string> = {
  home: sceneHome,
  "home-phone": sceneHomePhone,
};

const FLAME_FROM = '<g filter="url(#hw-f-blur1)"><path';
const FLAME_TO = '<g class="hw-room-flame" filter="url(#hw-f-blur1)"><path';

type PreparedScene = {
  svg: string;
  w: number;
  h: number;
  reserved: RoomSceneRect[];
};

function isRect(row: unknown): row is RoomSceneRect {
  if (!row || typeof row !== "object") return false;
  const item = row as Record<string, unknown>;
  if (typeof item.id !== "string" || !/^[a-z0-9-]+$/.test(item.id)) return false;
  return (["x", "y", "w", "h"] as const).every((key) => {
    const n = item[key];
    return typeof n === "number" && Number.isFinite(n) && n >= 0 && n <= 10000;
  }) && (item.w as number) >= 1 && (item.h as number) >= 1;
}

function manifestReserved(scene: RoomSceneId): RoomSceneRect[] {
  try {
    const data = JSON.parse(manifestRaw) as { reserved?: Record<string, unknown> };
    const rows = data.reserved?.[`scene-${scene}`];
    if (!Array.isArray(rows)) return [];
    return rows.filter(isRect);
  } catch {
    return [];
  }
}

function elementEnd(svg: string, open: number): number {
  const tagEnd = svg.indexOf(">", open);
  if (tagEnd < 0) return svg.length;
  if (svg[tagEnd - 1] === "/") return tagEnd + 1;
  let depth = 1;
  let i = tagEnd + 1;
  while (i < svg.length && depth > 0) {
    const nextOpen = svg.indexOf("<g", i);
    const nextClose = svg.indexOf("</g>", i);
    if (nextClose < 0) return svg.length;
    const ch = nextOpen >= 0 ? svg[nextOpen + 2] : "";
    const isGroup = nextOpen >= 0 && nextOpen < nextClose && (ch === " " || ch === ">" || ch === "/" || ch === "\n" || ch === "\r" || ch === "\t");
    if (isGroup) {
      depth += 1;
      i = nextOpen + 2;
      continue;
    }
    depth -= 1;
    i = nextClose + 4;
  }
  return i;
}

function keepLayers(svg: string, allow: ReadonlySet<string>): string {
  const needle = 'data-hw-layer="';
  let out = "";
  let cursor = 0;
  let attr = svg.indexOf(needle, cursor);
  while (attr !== -1) {
    const start = svg.lastIndexOf("<g", attr);
    if (start < cursor || start < 0) break;
    if (svg.slice(start, attr).includes(">")) {
      cursor = attr + needle.length;
      attr = svg.indexOf(needle, cursor);
      continue;
    }
    const quote = svg.indexOf('"', attr + needle.length);
    if (quote < 0) break;
    const name = svg.slice(attr + needle.length, quote);
    const end = elementEnd(svg, start);
    out += svg.slice(cursor, start);
    if (allow.has(name)) out += svg.slice(start, end);
    cursor = end;
    attr = svg.indexOf(needle, cursor);
  }
  return out + svg.slice(cursor);
}

function prepareScene(scene: RoomSceneId, layers: readonly string[] | undefined): PreparedScene | null {
  let svg = SOURCES[scene];
  if (!svg.includes("<svg")) return null;
  if (layers) {
    const allow = new Set(layers.filter((name) => /^[a-z0-9-]+$/.test(name)));
    svg = keepLayers(svg, allow);
  }
  svg = svg.replaceAll(FLAME_FROM, FLAME_TO);
  const box = /viewBox="0 0 (\d+) (\d+)"/.exec(svg);
  if (!box) return null;
  return {
    svg,
    w: Number(box[1]),
    h: Number(box[2]),
    reserved: manifestReserved(scene),
  };
}

/**
 * One built scene, static first. The flame is the only motion, and it stops
 * when fx is lite or off, or when the reader asks for reduced motion.
 * Flag off renders nothing.
 */
export function RoomScene({ scene, layers, reserved }: RoomSceneProps) {
  const on = useHwRoomFlag();
  if (!on) return null;
  const prepared = prepareScene(scene, layers);
  if (!prepared) return null;
  const slots = reserved ?? prepared.reserved;
  return (
    <div className="hw-room-scene" data-hw-scene={scene} style={{ aspectRatio: `${prepared.w} / ${prepared.h}` }}>
      <RoomDefs />
      <div className="hw-room-scene__art" aria-hidden="true" dangerouslySetInnerHTML={{ __html: prepared.svg }} />
      {slots.length > 0 ? (
        <div className="hw-room-scene__slots" aria-hidden="true">
          {slots.map((rect) => (
            <div
              key={rect.id}
              className="hw-room-scene__slot"
              data-hw-reserved={rect.id}
              data-hw-box={`${rect.x},${rect.y},${rect.w},${rect.h}`}
              style={{
                left: `${(rect.x / prepared.w) * 100}%`,
                top: `${(rect.y / prepared.h) * 100}%`,
                width: `${(rect.w / prepared.w) * 100}%`,
                height: `${(rect.h / prepared.h) * 100}%`,
              }}
            />
          ))}
        </div>
      ) : null}
    </div>
  );
}

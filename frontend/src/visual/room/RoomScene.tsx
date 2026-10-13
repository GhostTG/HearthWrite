import type { CSSProperties } from "react";
import { RoomDefs, useHwRoomFlag } from "./RoomDefs";
import "./room-scene.css";
import sceneHome from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/scene-home.svg?raw";
import sceneHomePhone from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/scene-home-phone.svg?raw";
import bookstackSvg from "../../../../wp-content/themes/kadence-child/assets/room/dist/partials/prop-bookstack.svg?raw";
import manifestRaw from "../../../../wp-content/themes/kadence-child/assets/room/dist/manifest.json?raw";

const bookstackRasterUrls = import.meta.glob(
  "../../../../wp-content/themes/kadence-child/assets/room/dist/props/bookstack.{webp,avif}",
  { eager: true, query: "?url", import: "default" },
) as Record<string, string>;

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

type BookstackBox = { x: number; y: number; w: number; h: number };

type BookstackRaster = BookstackBox & {
  webp: string;
  avif: string;
  width: number;
  height: number;
};

type BookstackProp = {
  scene: string;
  layer: string;
  svg: BookstackBox;
  raster: BookstackRaster | null;
};

function isBox(row: unknown): row is BookstackBox {
  if (!row || typeof row !== "object") return false;
  const item = row as Record<string, unknown>;
  return (["x", "y", "w", "h"] as const).every((key) => {
    const n = item[key];
    return typeof n === "number" && Number.isFinite(n) && n >= 0 && n <= 10000;
  }) && (item.w as number) >= 1 && (item.h as number) >= 1;
}

function scenePct(part: number, whole: number): string {
  if (whole <= 0) return "0";
  const text = ((part / whole) * 100).toFixed(4).replace(/0+$/, "").replace(/\.$/, "");
  return text === "" ? "0" : text;
}

function boxStyle(box: BookstackBox, sceneW: number, sceneH: number): CSSProperties {
  return {
    position: "absolute",
    left: `${scenePct(box.x, sceneW)}%`,
    top: `${scenePct(box.y, sceneH)}%`,
    width: `${scenePct(box.w, sceneW)}%`,
    height: `${scenePct(box.h, sceneH)}%`,
    pointerEvents: "none",
  };
}

function bookstackRasterSrc(kind: "webp" | "avif"): string {
  const suffix = `bookstack.${kind}`;
  for (const [key, url] of Object.entries(bookstackRasterUrls)) {
    if (key.endsWith(suffix) && typeof url === "string" && url !== "") return url;
  }
  return "";
}

function manifestBookstack(): BookstackProp | null {
  try {
    const data = JSON.parse(manifestRaw) as { props?: { bookstack?: unknown } };
    const row = data.props?.bookstack;
    if (!row || typeof row !== "object") return null;
    const item = row as Record<string, unknown>;
    if (item.scene !== "home" || item.layer !== "desk" || !isBox(item.svg)) return null;
    let raster: BookstackRaster | null = null;
    if (item.raster && typeof item.raster === "object") {
      const file = item.raster as Record<string, unknown>;
      if (
        typeof file.x === "number" &&
        typeof file.y === "number" &&
        typeof file.w === "number" &&
        typeof file.h === "number" &&
        typeof file.webp === "string" &&
        typeof file.avif === "string" &&
        typeof file.width === "number" &&
        typeof file.height === "number" &&
        file.w >= 1 &&
        file.h >= 1 &&
        file.width >= 1 &&
        file.height >= 1 &&
        file.width <= 640 &&
        file.height <= 640 &&
        file.x >= 0 &&
        file.y >= 0 &&
        file.x <= 10000 &&
        file.y <= 10000 &&
        file.w <= 10000 &&
        file.h <= 10000
      ) {
        raster = {
          x: file.x,
          y: file.y,
          w: file.w,
          h: file.h,
          webp: file.webp,
          avif: file.avif,
          width: file.width,
          height: file.height,
        };
      }
    }
    return { scene: "home", layer: "desk", svg: item.svg, raster };
  } catch {
    return null;
  }
}

function bookstackMarkup(svg: string): string {
  if (!svg.includes("<svg") || svg.includes("<script") || /javascript:/i.test(svg)) return "";
  return svg;
}

function RoomBookstack({ sceneW, sceneH }: { sceneW: number; sceneH: number }) {
  const prop = manifestBookstack();
  const svg = bookstackMarkup(bookstackSvg);
  if (!prop || svg === "") return null;
  const webp = prop.raster ? bookstackRasterSrc("webp") : "";
  const avif = prop.raster ? bookstackRasterSrc("avif") : "";
  if (prop.raster && webp !== "") {
    return (
      <div className="hw-room-scene__prop" data-hw-prop="bookstack" aria-hidden="true" style={{ position: "absolute", inset: 0, pointerEvents: "none" }}>
        <picture className="hw-room-scene__prop-raster" style={boxStyle(prop.raster, sceneW, sceneH)}>
          {avif !== "" ? <source type="image/avif" srcSet={avif} /> : null}
          <img src={webp} width={prop.raster.width} height={prop.raster.height} alt="" decoding="async" />
        </picture>
        <div className="hw-room-scene__prop-fallback" style={boxStyle(prop.svg, sceneW, sceneH)} dangerouslySetInnerHTML={{ __html: svg }} />
      </div>
    );
  }
  return (
    <div
      className="hw-room-scene__prop hw-room-scene__prop-fallback"
      data-hw-prop="bookstack"
      data-hw-prop-kind="svg"
      aria-hidden="true"
      style={boxStyle(prop.svg, sceneW, sceneH)}
      dangerouslySetInnerHTML={{ __html: svg }}
    />
  );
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
  const showBooks = scene === "home" && (!layers || layers.includes("desk"));
  return (
    <div className="hw-room-scene" data-hw-scene={scene} style={{ aspectRatio: `${prepared.w} / ${prepared.h}` }}>
      <RoomDefs />
      <div className="hw-room-scene__art" aria-hidden="true" dangerouslySetInnerHTML={{ __html: prepared.svg }} />
      {showBooks ? <RoomBookstack sceneW={prepared.w} sceneH={prepared.h} /> : null}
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
